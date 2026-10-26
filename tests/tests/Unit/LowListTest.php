<?php

namespace LowListTests;

final class StringableListParameter
{
    public static $calls = array();
    private $name;
    private $value;
    private $error;

    /**
     * Retain a native conversion result and optional exception identity.
     *
     * @param string $name
     * @param string $value
     * @param \Throwable|null $error
     * @return void
     */
    public function __construct($name, $value, $error = null)
    {
        $this->name = $name;
        $this->value = $value;
        $this->error = $error;
    }

    /**
     * Record exactly when the native string boundary invokes the value.
     *
     * @return string
     * @throws \Throwable When the owned conversion is configured to fail.
     */
    public function __toString(): string
    {
        self::$calls[] = $this->name;
        if ($this->error !== null) {
            throw $this->error;
        }
        return $this->value;
    }
}

class LowListTest extends TestCase
{
    use NativeProbe;

    /**
     * Preserve ordering, delimiters, variable names and renderer arguments.
     *
     * @dataProvider eachVectors
     * @param array $params
     * @param array $rows
     * @return void
     */
    public function testEachPassesExactRowsToTemplate(array $params, array $rows): void
    {
        ee()->TMPL->tagparams = $params;
        ee()->TMPL->tagdata = '[{key}={val}]';
        $plugin = new \Low_list();
        $expected = ee()->TMPL->parse_variables(ee()->TMPL->tagdata, $rows);
        ee()->TMPL->parsed = array();

        $this->assertSame($expected, $plugin->each());
        $this->assertSame(array(array('[{key}={val}]', $rows)), ee()->TMPL->parsed);
        $this->assertSame($expected, $plugin->each());
        $this->assertCount(2, ee()->TMPL->parsed);
    }

    /**
     * Supply ordinary, boundary and legacy template vectors.
     *
     * @return array
     */
    public static function eachVectors(): array
    {
        $one = PHP_VERSION_ID >= 80300 ? '1' : 1;
        $two = PHP_VERSION_ID >= 80300 ? '2' : 2;
        $three = PHP_VERSION_ID >= 80300 ? '3' : 3;

        return array(
            'null separator uses native template default' => array(array('items' => 'first|second', 'sep' => null), array(array('key' => 'first', 'val' => 'first'), array('key' => 'second', 'val' => 'second'))),
            'defaults retain empty item' => array(array(), array(array('key' => '', 'val' => ''))),
            'trim items preserve key value whitespace' => array(array('items' => ' a | b:c | :d | e: | f:g:h '), array(
                array('key' => 'a', 'val' => 'a'), array('key' => 'b', 'val' => 'c'),
                array('key' => '', 'val' => 'd'), array('key' => 'e', 'val' => ''), array('key' => 'f', 'val' => 'g:h'),
            )),
            'custom separator' => array(array('items' => ' a <> b ', 'sep' => '<>'), array(array('key' => 'a', 'val' => 'a'), array('key' => 'b', 'val' => 'b'))),
            'single variable uses value' => array(array('items' => 'a:b|c', 'as' => 'item'), array(array('item' => 'b'), array('item' => 'c'))),
            'custom names split only once' => array(array('items' => 'x:y', 'as' => 'one:two:three'), array(array('one' => 'x', 'two:three' => 'y'))),
            'empty variable names' => array(array('items' => 'x:y', 'as' => ':'), array(array('' => 'y'))),
            'empty and zero items' => array(array('items' => '|0||0.5|'), array(array('key' => '', 'val' => ''), array('key' => '0', 'val' => '0'), array('key' => '', 'val' => ''), array('key' => '0.5', 'val' => '0.5'), array('key' => '', 'val' => ''))),
            'ascending range' => array(array('items' => '1|3', 'range' => 'yes'), array(array('key' => $one, 'val' => $one), array('key' => $two, 'val' => $two), array('key' => $three, 'val' => $three))),
            'descending range legacy yes alias' => array(array('items' => '3|1', 'range' => 'on'), array(array('key' => $three, 'val' => $three), array('key' => $two, 'val' => $two), array('key' => $one, 'val' => $one))),
            'alphabetic range' => array(array('items' => 'a|c', 'range' => 'yes'), array(array('key' => 'a', 'val' => 'a'), array('key' => 'b', 'val' => 'b'), array('key' => 'c', 'val' => 'c'))),
            'range requires two values' => array(array('items' => '1|2|3', 'range' => 'yes'), array(array('key' => '1', 'val' => '1'), array('key' => '2', 'val' => '2'), array('key' => '3', 'val' => '3'))),
            'range with one item' => array(array('items' => '1', 'range' => 'yes'), array(array('key' => '1', 'val' => '1'))),
            'range disabled' => array(array('items' => '1|3', 'range' => 'off'), array(array('key' => '1', 'val' => '1'), array('key' => '3', 'val' => '3'))),
        );
    }

    /**
     * Match membership results and tag-pair truthiness without mutating items.
     *
     * @dataProvider membershipVectors
     * @param mixed $value
     * @param mixed $tagdata
     * @param mixed $has
     * @param mixed $hasNot
     * @return void
     */
    public function testMembership($value, $tagdata, $has, $hasNot): void
    {
        ee()->TMPL->tagparams = array('items' => 'foo| 0 |bar', 'value' => $value);
        ee()->TMPL->tagdata = $tagdata;
        $plugin = new \Low_list();

        $this->assertSame($has, $plugin->has());
        $this->assertSame($hasNot, $plugin->has_not());
        $this->assertSame($has, $plugin->has());
        $this->assertSame(array(), ee()->TMPL->parsed);
    }

    /**
     * Supply missing, false, zero, case and tag-pair branches.
     *
     * @return array
     */
    public static function membershipVectors(): array
    {
        return array(
            array('foo', '', 'TRUE', 'FALSE'), array('missing', '', 'FALSE', 'TRUE'),
            array('foo', 'matched', 'matched', ''), array('missing', 'matched', '', 'matched'),
            array('FOO', '', 'FALSE', 'TRUE'), array('0', '', 'TRUE', 'FALSE'),
            array('', '', null, null), array(false, 'body', null, null),
            array(null, 'body', null, null), array('foo', '0', 'TRUE', 'FALSE'),
        );
    }

    /**
     * Reject structured items before invoking the native string boundary.
     *
     * @return void
     */
    public function testStructuredItemsAreRejected(): void
    {
        ee()->TMPL->tagparams = array('items' => array('not', 'a', 'string'));
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Low List items must be a string-compatible value.');
        new \Low_list();
    }

    /**
     * Preserve literal markup for the EE renderer to interpret.
     *
     * @return void
     */
    public function testItemsAreNotExecutedOrPreescaped(): void
    {
        ee()->TMPL->tagparams['items'] = '<script>x</script>|{tag}';
        ee()->TMPL->tagdata = '{val}';

        $this->assertSame('<script>x</script>{tag}', (new \Low_list())->each());
    }

    /**
     * Reject an empty delimiter through explicit source validation.
     *
     * @return void
     */
    public function testEmptySeparatorIsRejected(): void
    {
        ee()->TMPL->tagparams = array('items' => 'a|b', 'sep' => '');
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Low List separator must be a nonempty string-compatible value.');
        new \Low_list();
    }

    /**
     * Preserve single native separator-then-items conversion for template objects.
     *
     * @return void
     */
    public function testStringableParametersPreserveNativeConversionOrder(): void
    {
        StringableListParameter::$calls = array();
        ee()->TMPL->tagparams = array('items' => new StringableListParameter('items', ' a | b '),
            'sep' => new StringableListParameter('separator', '|'));
        try {
            $plugin = new \Low_list();
            $plugin->each();
            $this->assertSame(array(array('key' => 'a', 'val' => 'a'), array('key' => 'b', 'val' => 'b')),
                ee()->TMPL->parsed[0][1]);
            $this->assertSame(array('separator', 'items'), StringableListParameter::$calls);
        } finally {
            StringableListParameter::$calls = array();
        }
    }

    /**
     * Keep a consumed separator alive while items and public rows are rendered.
     *
     * @return void
     */
    public function testSeparatorOwnershipSurvivesCallerReferenceRelease(): void
    {
        $state = (object) array('alive' => true, 'events' => array());
        ee()->TMPL->tagparams = array('sep' => new RetainedListSeparator($state),
            'items' => new SeparatorAwareListItems($state));
        ee()->TMPL->tagdata = '{val}|';
        $plugin = new \Low_list();
        $this->assertSame('first|second|', $plugin->each());
        $this->assertSame(array('separator', 'items'), $state->events);
        unset($plugin);
        $this->assertSame(array('separator', 'items', 'released'), $state->events);
        $this->assertFalse($state->alive);
    }

    /**
     * Preserve native conversion exceptions without retrying either object.
     *
     * @return void
     */
    public function testStringableConversionExceptionsRetainIdentity(): void
    {
        foreach (array('separator', 'items') as $failing) {
            StringableListParameter::$calls = array();
            $error = new \RuntimeException('owned ' . $failing . ' conversion');
            ee()->TMPL->tagparams = array(
                'items' => new StringableListParameter('items', 'a|b', $failing === 'items' ? $error : null),
                'sep' => new StringableListParameter('separator', '|', $failing === 'separator' ? $error : null),
            );
            try {
                new \Low_list();
                $this->fail('The native conversion exception was lost.');
            } catch (\RuntimeException $actual) {
                $this->assertSame($error, $actual);
                $this->assertSame($failing === 'separator' ? array('separator') : array('separator', 'items'),
                    StringableListParameter::$calls);
            } finally {
                StringableListParameter::$calls = array();
            }
        }
    }

    /**
     * Convert supported separators inside the original native explode frame.
     *
     * @return void
     */
    public function testStringableSeparatorUsesNativeExplodeFrame(): void
    {
        $state = (object) array('frames' => array());
        ee()->TMPL->tagparams = array('items' => 'first|second',
            'sep' => new NativeFrameListSeparator($state));
        (new \Low_list())->each();
        $this->assertSame(array(array('key' => 'first', 'val' => 'first'), array('key' => 'second', 'val' => 'second')),
            ee()->TMPL->parsed[0][1]);
        $this->assertSame(array('explode'), $state->frames);
    }

    /**
     * Preserve every item and decimal-looking string in a large ordinary list.
     *
     * @return void
     */
    public function testLargeListPreservesOrderingAndFractionalValues(): void
    {
        $items = array_fill(0, 1024, '1.5');
        $items[0] = 'first';
        $items[1023] = 'last';
        ee()->TMPL->tagparams = array('items' => implode('|', $items));
        (new \Low_list())->each();
        $rows = ee()->TMPL->parsed[0][1];

        $this->assertCount(1024, $rows);
        $this->assertSame(array('key' => 'first', 'val' => 'first'), $rows[0]);
        $this->assertSame(array('key' => '1.5', 'val' => '1.5'), $rows[1]);
        $this->assertSame(array('key' => 'last', 'val' => 'last'), $rows[1023]);
    }
}

/**
 * Observe the lifetime of the original template separator, without holding it.
 */
final class RetainedListSeparator
{
    private $state;

    /**
     * Bind observations to the caller's independent state object.
     *
     * @param object $state Lifetime and conversion observations.
     * @return void
     */
    public function __construct($state)
    {
        $this->state = $state;
    }

    /**
     * Release the caller's reference while returning a valid delimiter once.
     *
     * @return string Native-compatible separator.
     */
    public function __toString(): string
    {
        $this->state->events[] = 'separator';
        unset(ee()->TMPL->tagparams['sep']);

        return '|';
    }

    /**
     * Expose whether the public plugin still owns its original argument.
     *
     * @return void
     */
    public function __destruct()
    {
        $this->state->events[] = 'released';
        $this->state->alive = false;
    }
}

final class SeparatorAwareListItems
{
    private $state;

    /**
     * Keep only observations, never a separator reference.
     *
     * @param object $state Lifetime and conversion observations.
     * @return void
     */
    public function __construct($state)
    {
        $this->state = $state;
    }

    /**
     * Return the supported item text according to the actual argument lifetime.
     *
     * @return string Delimited public template items.
     */
    public function __toString(): string
    {
        $this->state->events[] = 'items';

        return $this->state->alive ? 'first|second' : 'changed';
    }
}

/**
 * Return a valid delimiter from PHP's native conversion frame.
 */
final class NativeFrameListSeparator
{
    private $state;

    /**
     * Keep frame observations without changing the template operands.
     *
     * @param object $state Shared observations.
     * @return void
     */
    public function __construct($state)
    {
        $this->state = $state;
    }

    /**
     * Select the native delimiter while recording its immediate caller.
     *
     * @return string Supported separator.
     */
    public function __toString(): string
    {
        $frames = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        $caller = $frames[1]['function'];
        $this->state->frames[] = $caller;
        return $caller === 'explode' ? '|' : '~';
    }
}
