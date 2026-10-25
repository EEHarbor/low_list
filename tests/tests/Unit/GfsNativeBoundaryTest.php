<?php

namespace LowListTests;

use LowList\FluxCapacitor\Conduit\GlobalFieldSettings;

final class GfsNativeBoundaryTest extends TestCase
{
    use NativeProbe;

    /**
     * Preserve native PHP 7.4 array-key reads and exact stored writes.
     *
     * @dataProvider nativeArrayKeys
     * @param string $kind
     * @param int|string $integer
     * @return void
     */
    public function testNativeArrayKeys($kind, $integer): void
    {
        $width = 2.0 ** (PHP_INT_SIZE * 8);
        $keys = array('positive' => 1.9, 'negative' => -1.9, 'infinity' => INF,
            'negative-infinity' => -INF, 'nan' => NAN, 'huge' => 1e100,
            'negative-huge' => -1e100, 'boundary' => $width / 2,
            'wrapped' => $width + 4096.0, 'negative-wrapped' => -$width - 4096.0,
            'null' => null);
        $key = $keys[$kind];
        $values = array($integer => 'native', 'keep' => 7);
        ee()->db->rows = array(array('settings' => base64_encode(serialize($values))));
        $settings = new GlobalFieldSettings();
        self::assertSame('native', $settings->getSetting($key));
        self::assertTrue($settings->updateSetting($key, 'changed'));
        $values[$integer] = 'changed';
        self::assertSame(array('update', array('fieldtypes', array('settings' => base64_encode(serialize($values))))), end(ee()->db->calls));
    }

    /**
     * Include fractional, nonfinite, wrapping and native empty-string keys.
     *
     * @return array
     */
    public static function nativeArrayKeys(): array
    {
        return array(array('positive', 1), array('negative', -1), array('infinity', 0),
            array('negative-infinity', 0), array('nan', 0), array('huge', 0),
            array('negative-huge', 0), array('boundary', PHP_INT_MIN),
            array('wrapped', 4096), array('negative-wrapped', -4096), array('null', ''));
    }

    /**
     * Coerce accepted values once and retain the native first byte.
     *
     * @dataProvider nativeByteValues
     * @param string $kind
     * @param string $byte
     * @return void
     */
    public function testNativeByteValues($kind, $byte): void
    {
        ee()->db->rows = array(array('settings' => base64_encode(serialize('abc'))));
        GfsNativeText::$calls = 0;
        $values = array('text' => 'long', 'integer' => 100, 'float' => 12.5, 'nan' => NAN,
            'infinity' => INF, 'negative-infinity' => -INF, 'true' => true,
            'utf8' => "\xc3\xa9", 'nul' => "\0tail", 'stringable' => new GfsNativeText());
        $resource = null;
        if ($kind === 'resource' || $kind === 'closed-resource') {
            $resource = tmpfile();
            if ($kind === 'closed-resource') {
                fclose($resource);
            }
        }
        $value = $resource === null ? $values[$kind] : $resource;
        try {
            self::assertTrue((new GlobalFieldSettings())->updateSetting(1, $value));
            self::assertSame(array('update', array('fieldtypes', array('settings' => base64_encode(serialize('a' . $byte . 'c'))))), end(ee()->db->calls));
            self::assertSame($kind === 'stringable' ? 1 : 0, GfsNativeText::$calls);
        } finally {
            if (is_resource($resource)) {
                fclose($resource);
            }
        }
    }

    /**
     * Include primitive, resource and caller-owned text conversions.
     *
     * @return array
     */
    public static function nativeByteValues(): array
    {
        return array(array('text', 'l'), array('integer', '1'), array('float', '1'), array('nan', 'N'),
            array('infinity', 'I'), array('negative-infinity', '-'), array('true', '1'),
            array('utf8', "\xc3"), array('nul', "\0"), array('resource', 'R'),
            array('closed-resource', 'R'), array('stringable', 'l'));
    }

    /**
     * Refuse unsupported offsets before invoking caller-owned text conversions.
     *
     * @return void
     */
    public function testRejectedOffsetsDoNotConvertValues(): void
    {
        ee()->db->rows = array(array('settings' => base64_encode(serialize('abc'))));
        GfsNativeText::$calls = 0;
        foreach (array('bad', "\x851", array(), new \stdClass(), -4) as $key) {
            self::assertFalse((new GlobalFieldSettings())->updateSetting($key, new GfsNativeText()));
        }
        self::assertSame(0, GfsNativeText::$calls);
        self::assertSame(array(), array_filter(ee()->db->calls, static function ($call) {
            return $call[0] === 'update';
        }));
    }

    /**
     * Retain the caller's temporary value through persistence and exception unwinding.
     *
     * @dataProvider nativeSetterLifetimes
     * @param string $mode Owned value and database callback scenario.
     * @param array $expected Original observable order and stored result.
     * @return void
     */
    public function testNativeSetterLifetime($mode, array $expected): void
    {
        list($status, $output, $errors) = $this->probe(array($mode), 10.0,
            dirname(__DIR__, 2) . '/Support/settings-setter-probe.php');
        self::assertSame(0, $status);
        self::assertSame('', $errors);
        self::assertSame($expected, json_decode($output, true));
    }

    /**
     * Cover owned and borrowed values, successful writes and both callback failures.
     *
     * @return array
     */
    public static function nativeSetterLifetimes(): array
    {
        $cases = array();
        foreach (array('happy', 'borrowed', 'conversion', 'database', 'destructor', 'both', 'conversion-destructor') as $mode) {
            $converted = $mode === 'conversion' || $mode === 'conversion-destructor';
            $write = !$converted && $mode !== 'database' && $mode !== 'both';
            $trace = $converted ? array('convert', 'destroy') : array('convert', 'database', 'destroy');
            if ($mode === 'borrowed') {
                $trace = array('convert', 'database');
            }
            $error = null;
            if ($mode === 'conversion') {
                $error = 'conversion';
            }
            if ($mode === 'database') {
                $error = 'database';
            }
            if (in_array($mode, array('destructor', 'both', 'conversion-destructor'), true)) {
                $error = 'destructor';
            }
            $cases[] = array($mode, array('trace' => $trace, 'return' => $error === null ? true : null,
                'error' => $error, 'previous' => $mode === 'both' ? 'database' : ($mode === 'conversion-destructor' ? 'conversion' : null),
                'calls' => $converted ? 0 : 1, 'writes' => $write ? 1 : 0,
                'wire' => serialize($write ? 'alc' : 'abc')));
        }

        return $cases;
    }

    /**
     * Keep original public arguments visible to an existing serialization hook.
     *
     * @dataProvider nativeSettingKeyArguments
     * @param string $mode Fractional or null native array offset.
     * @param mixed $key Original public key.
     * @param int|string $offset Native storage offset.
     * @return void
     */
    public function testNativeSettingKeyArguments($mode, $key, $offset): void
    {
        list($status, $output, $errors) = $this->probe(array($mode), 10.0,
            dirname(__DIR__, 2) . '/Support/settings-key-probe.php');
        self::assertSame(0, $status);
        self::assertSame('', $errors);
        self::assertSame(array('return' => true, 'arguments' => array(gettype($key), $key, 'string', 'value'),
            'stored' => array('keep' => 7, $offset => 'value'), 'writes' => 1), json_decode($output, true));
    }

    /**
     * Preserve raw operands separately from their normalized assignment offsets.
     *
     * @return array
     */
    public static function nativeSettingKeyArguments(): array
    {
        return array(array('float', 1.9, 1), array('null', null, ''));
    }

    /**
     * Release raw ArrayAccess arguments and their root in the original native order.
     *
     * @dataProvider nativeObjectSetterLifetimes
     * @param string $kind Temporary key, value, both or caller-owned operands.
     * @param string $failure Successful persistence or an owned database exception.
     * @return void
     */
    public function testNativeObjectSetterLifetime($kind, $failure): void
    {
        list($status, $output, $errors) = $this->probe(array($kind, $failure), 10.0,
            dirname(__DIR__, 2) . '/Support/settings-object-setter-probe.php');
        self::assertSame(0, $status);
        self::assertSame('', $errors);
        $trace = array('assign', 'database');
        if ($kind === 'key' || $kind === 'both') {
            $trace[] = 'key-destroy';
        }
        if ($kind === 'value' || $kind === 'both') {
            $trace[] = 'value-destroy';
        }
        $trace[] = 'root-destroy';
        self::assertSame(array('trace' => $trace, 'return' => $failure === 'database' ? null : true,
            'caught_database' => $failure === 'database', 'writes' => $failure === 'database' ? 0 : 1), json_decode($output, true));
    }

    /**
     * Include temporary and borrowed owners during normal and exceptional completion.
     *
     * @return array
     */
    public static function nativeObjectSetterLifetimes(): array
    {
        return array(array('both', 'success'), array('key', 'success'), array('value', 'success'),
            array('borrowed', 'success'), array('both', 'database'), array('key', 'database'), array('value', 'database'));
    }

    /**
     * Preserve existing class names and caller decoder scopes in isolated processes.
     *
     * @dataProvider nativeSourceBoundaries
     * @param string $mode
     * @param string $context
     * @return void
     */
    public function testNativeSourceBoundary($mode, $context): void
    {
        list($status, $output, $errors) = $this->probe(array($mode, $context), 10.0, dirname(__DIR__, 2) . '/Support/settings-boundary-probe.php');
        self::assertSame(0, $status);
        self::assertSame('', $errors);
        self::assertSame(array('value' => 'native'), json_decode($output, true));
    }

    /**
     * Keep native declarations and hooks isolated from the ordinary PHPUnit process.
     *
     * @return array
     */
    public static function nativeSourceBoundaries(): array
    {
        $cases = array(array('method', 'settings'), array('method', 'cache'), array('globals', 'settings'), array('updater-unreadable', 'settings'), array('late-inherited', 'settings'), array('cache-carrier', 'cache'), array('cache-late-hook', 'cache'));
        foreach (array('settings', '2', '3', '4', '5') as $context) {
            $cases[] = array('base64-null', $context);
            $cases[] = array('unserialize-wire', $context);
            $cases[] = array('parser-null', $context);
            $cases[] = array('decoded-carrier', $context);
            $cases[] = array('late-row', $context);
            $cases[] = array('late-between', $context);
            $cases[] = array('inner-registers-outer', $context);
            $cases[] = array('encoded-stringable', $context);
        }
        return $cases;
    }

    /**
     * Release temporary arguments before hydration and before query unwinding.
     *
     * @dataProvider nativeArgumentLifetimes
     * @param string $context Original caller scope.
     * @param string $stage Encoded or decoded native argument.
     * @param string $scenario Owned temporary, borrowed or throwing callback.
     * @return void
     */
    public function testNativeArgumentLifetime($context, $stage, $scenario): void
    {
        list($status, $output, $errors) = $this->probe(array($context, $stage, $scenario), 10.0,
            dirname(__DIR__, 2) . '/Support/settings-lifetime-probe.php');
        self::assertSame(0, $status);
        self::assertSame('', $errors);
        $trace = array('convert', 'destroy', 'query');
        $caught = 'callback';
        $ready = null;
        if ($scenario === 'temporary' || $scenario === 'hydration-throw') {
            $trace = array('convert', 'destroy', 'wake', 'query');
        }
        if ($scenario === 'temporary') {
            $caught = null;
            $ready = true;
        }
        if ($scenario === 'borrowed') {
            $trace = array('convert', 'wake', 'query');
            $caught = null;
            $ready = false;
        }
        if ($scenario === 'conversion-throw-destructor') {
            $caught = 'destructor';
        }
        self::assertSame(array('trace' => $trace, 'ready' => $ready, 'caught' => $caught), json_decode($output, true));
    }

    /**
     * Cover both composed arguments and all original settings caller scopes.
     *
     * @return array
     */
    public static function nativeArgumentLifetimes(): array
    {
        $cases = array();
        foreach (array('settings', '2', '3', '4', '5') as $context) {
            foreach (array('encoded', 'decoded') as $stage) {
                foreach (array('temporary', 'borrowed', 'conversion-throw', 'conversion-throw-destructor', 'hydration-throw') as $scenario) {
                    $cases[] = array($context, $stage, $scenario);
                }
            }
        }

        return $cases;
    }

    /**
     * Preserve native callback frames and the original composed-expression mask.
     *
     * @dataProvider nativeCallbackContexts
     * @param string $context Original caller scope.
     * @param string $stage Encoded or decoded argument.
     * @param string $scenario Native frame or reporting mask.
     * @return void
     */
    public function testNativeCallbackContext($context, $stage, $scenario): void
    {
        list($status, $output, $errors) = $this->probe(array($context, $stage, $scenario), 10.0,
            dirname(__DIR__, 2) . '/Support/settings-lifetime-probe.php');
        self::assertSame(0, $status);
        self::assertSame('', $errors);
        $expected = array('trace' => array('convert', 'destroy', 'wake', 'query'), 'ready' => true, 'caught' => null);
        if ($scenario === 'native-frame') {
            $expected['frame'] = 'native';
        }
        if ($scenario === 'reporting-mask') {
            $mask = PHP_VERSION_ID < 80000 ? 0 : 4437;
            $expected['reporting'] = array(array('row', $mask));
            if ($stage === 'decoded') {
                $expected['reporting'][] = array('carrier', $mask);
            }
            foreach (array('convert', 'destroy', 'wake') as $callback) {
                $expected['reporting'][] = array($callback, $mask);
            }
            $expected['reporting'][] = array('query', -1);
        }
        self::assertSame($expected, json_decode($output, true));
    }

    /**
     * Include both argument stages and every original storage caller.
     *
     * @return array
     */
    public static function nativeCallbackContexts(): array
    {
        $cases = array();
        foreach (array('settings', '2', '3', '4', '5') as $context) {
            foreach (array('encoded', 'decoded') as $stage) {
                $cases[] = array($context, $stage, 'native-frame');
                $cases[] = array($context, $stage, 'reporting-mask');
            }
        }

        return $cases;
    }

    /**
     * Retain native values whose legacy bytes appear only inside Stringable conversion.
     *
     * @dataProvider hiddenNativeWires
     * @param string $context Original caller scope.
     * @param string $kind Legacy escaped token or complete trailing prefix.
     * @return void
     */
    public function testNativeStringableWireBoundary($context, $kind): void
    {
        list($status, $output, $errors) = $this->probe(array($context, 'decoded', $kind), 10.0,
            dirname(__DIR__, 2) . '/Support/settings-lifetime-probe.php');
        self::assertSame(0, $status);
        self::assertSame('', $errors);
        self::assertSame(array('value' => 'abc'), json_decode($output, true));
    }

    /**
     * Keep hidden wire compatibility requirements positive even where native PHP fails.
     *
     * @return array
     */
    public static function hiddenNativeWires(): array
    {
        $cases = array();
        foreach (array('settings', '2', '3', '4', '5') as $context) {
            foreach (array('wire-S', 'wire-prefix', 'wire-S-prefix') as $kind) {
                $cases[] = array($context, $kind);
            }
        }

        return $cases;
    }
}

final class GfsNativeText
{
    public static $calls = 0;

    /**
     * Observe the once-only conversion at a native writable byte offset.
     *
     * @return string
     */
    public function __toString()
    {
        self::$calls++;
        return 'long';
    }
}
