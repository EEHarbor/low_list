<?php

namespace LowListTests;

use LowList\FluxCapacitor\Conduit\GlobalFieldSettings;

class GlobalFieldSettingsTest extends TestCase
{
    use NativeProbe;
    /**
     * Default the fieldtype name and read base64-serialized settings.
     *
     * @return void
     */
    public function testSettingsLifecycle(): void
    {
        $settings = new GlobalFieldSettings();
        $this->assertSame('low_list', $settings->fieldtype_name);
        $this->assertNull($settings->getSettings());
        $this->assertNull($settings->getSetting('missing'));
        $this->assertFalse($settings->updateSetting('key', 'value'));
        ee()->db->rows = array(array('settings' => base64_encode(serialize(array('key' => 'value', 'nullable' => null)))));
        $this->assertSame('value', $settings->getSetting('key'));
        $this->assertNull($settings->getSetting('nullable'));
        $this->assertTrue($settings->updateSetting('zero', 0));
        $this->assertSame(array('update', array('fieldtypes', array('settings' => base64_encode(serialize(array('key' => 'value', 'nullable' => null, 'zero' => 0)))))), end(ee()->db->calls));
    }

    /**
     * Preserve custom names and valid serialized empty settings.
     *
     * @return void
     */
    public function testCustomAndEmptySettings(): void
    {
        $settings = new GlobalFieldSettings('other_field');
        ee()->db->rows = array(array('settings' => base64_encode(serialize(array()))));

        $this->assertSame('other_field', $settings->fieldtype_name);
        $this->assertSame(array(), $settings->getSettings());
        $this->assertTrue($settings->updateSetting('enabled', false));
    }

    /**
     * A missing setting is an ordinary lookup and must not emit a diagnostic.
     *
     * @return void
     */
    public function testMissingKeyIsSafe(): void
    {
        ee()->db->rows = array(array('settings' => base64_encode(serialize(array('other' => true)))));

        $this->assertNull((new GlobalFieldSettings())->getSetting('missing'));
    }

    /**
     * Legacy malformed storage must be handled without suppressed diagnostics.
     *
     * @return void
     */
    public function testMalformedLegacySettingsAreSafe(): void
    {
        ee()->db->rows = array(array('settings' => base64_encode('malformed serialized data')));

        $this->assertSame(array(), (new GlobalFieldSettings())->getSettings());
    }
    /**
     * Preserve native decoded shapes while refusing unsafe setting mutations.
     *
     * @dataProvider nonArrayValues
     * @param mixed $value
     * @return void
     */
    public function testNonArraySettingsArePreservedWithoutWrites($value): void
    {
        ee()->db->rows = array(array('settings' => base64_encode(serialize($value))));
        $settings = new GlobalFieldSettings();
        $this->assertSame(serialize($value), serialize($settings->getSettings()));
        $this->assertNull($settings->getSetting('missing'));
        $this->assertFalse($settings->updateSetting('key', 'new'));
        $this->assertSame(array(), array_values(array_filter(ee()->db->calls, static function ($call) {
            return $call[0] === 'update';
        })));
    }

    /**
     * Supply valid native values outside the mutable settings-array contract.
     *
     * @return array
     */
    public static function nonArrayValues(): array
    {
        return array(array((object) array('key' => 'preserve')), array('legacy scalar'), array(7));
    }

    /**
     * Preserve native string reads and writes, including negative and padded offsets.
     *
     * @return void
     */
    public function testStringSettingsRetainNativeOffsetReadsAndWrites(): void
    {
        $settings = new GlobalFieldSettings();
        ee()->db->rows = array(array('settings' => base64_encode(serialize('text'))));
        foreach (array(array(0, 't'), array('0', 't'), array(-1, 't'), array('-1', 't'),
            array(1, 'e'), array('+1', 'e'), array('01', 'e'), array(' 1', 'e')) as $vector) {
            $this->assertSame($vector[1], $settings->getSetting($vector[0]));
        }
        if (PHP_VERSION_ID >= 80000) {
            $this->assertSame('e', $settings->getSetting('1 '));
            $this->assertTrue($settings->updateSetting('1 ', 'Z'));
            $this->assertSame(array('update', array('fieldtypes', array('settings' => base64_encode(serialize('tZxt'))))),
                end(ee()->db->calls));
        }
        foreach (array(array(0, 'Zext'), array(-1, 'texZ'), array(5, 'text Z'),
            array('05', 'text Z'), array('+1', 'tZxt'), array(' 1', 'tZxt')) as $vector) {
            $this->assertTrue($settings->updateSetting($vector[0], 'Z'));
            $this->assertSame(array('update', array('fieldtypes', array('settings' => base64_encode(serialize($vector[1]))))),
                end(ee()->db->calls));
        }
    }

    /**
     * Treat missing or unsupported string offsets as absent without storage writes.
     *
     * @return void
     */
    public function testInvalidStringSettingOffsetsDoNotWrite(): void
    {
        $settings = new GlobalFieldSettings();
        ee()->db->rows = array(array('settings' => base64_encode(serialize('text'))));
        foreach (array('missing', '1.5', '1e0', -5, PHP_INT_MAX, str_repeat('9', 30), false, null, array(), new \stdClass()) as $key) {
            $this->assertNull($settings->getSetting($key));
            $this->assertFalse($settings->updateSetting($key, 'Z'));
        }
        $this->assertSame(array(), array_values(array_filter(ee()->db->calls, static function ($call) {
            return $call[0] === 'update';
        })));
    }

    /**
     * Preserve the original native ArrayAccess settings read and write contract.
     *
     * @return void
     */
    public function testArrayAccessSettingsRetainNativeReadsAndWrites(): void
    {
        $value = new \ArrayObject(array('key' => 'preserve', 'zero' => 0));
        ee()->db->rows = array(array('settings' => base64_encode(serialize($value))));
        $settings = new GlobalFieldSettings();
        $this->assertSame('preserve', $settings->getSetting('key'));
        $this->assertSame(0, $settings->getSetting('zero'));
        $this->assertTrue($settings->updateSetting('zero', false));
        $writes = array_values(array_filter(ee()->db->calls, static function ($call) {
            return $call[0] === 'update';
        }));
        $this->assertCount(1, $writes);
        $stored = unserialize(base64_decode($writes[0][1][1]['settings']));
        $this->assertInstanceOf(\ArrayObject::class, $stored);
        $this->assertSame('preserve', $stored['key']);
        $this->assertFalse($stored['zero']);
    }

    /**
     * Keep the original offset expression's reporting scope inside a computed getter.
     *
     * @return void
     */
    public function testArrayAccessGetterRetainsNativeReportingScope(): void
    {
        $value = new ReportingSettingsOffset();
        ee()->db->rows = array(array('settings' => base64_encode(serialize($value))));

        $this->assertSame(PHP_VERSION_ID < 80000 ? 0 : 4437,
            (new GlobalFieldSettings())->getSetting('computed'));
    }

    /**
     * Forward native ArrayAccess offset diagnostics through the checked child.
     *
     * @return void
     */
    public function testArrayAccessOffsetDiagnosticRemainsVisible(): void
    {
        list($status, $output, $errors) = $this->probeControl(array('contract-negative', 'settings-arrayaccess'));
        $result = json_decode($output, true);
        $this->assertNotSame(0, $status);
        $this->assertSame(\ErrorException::class, $result['class']);
        $this->assertStringContainsString('LOW_LIST_DIAGNOSTIC ', $errors);
    }

    /**
     * Retain complete stored prefixes and escaped legacy strings during an update.
     *
     * @dataProvider storedNativePrefixes
     * @param string $wire
     * @param mixed $expected
     * @return void
     */
    public function testStoredNativePrefixSurvivesUpdate($wire, $expected): void
    {
        ee()->db->rows = array(array('settings' => base64_encode($wire)));
        $settings = new GlobalFieldSettings();
        $this->assertSame(array('keep' => $expected), $settings->getSettings());
        $this->assertTrue($settings->updateSetting('new', 1));
        $writes = array_values(array_filter(ee()->db->calls, static function ($call) {
            return $call[0] === 'update';
        }));
        $this->assertSame(array('keep' => $expected, 'new' => 1),
            unserialize(base64_decode($writes[0][1][1]['settings'])));
    }

    /**
     * Preserve historically accepted stored prefixes on every supported runtime.
     *
     * @return array
     */
    public static function storedNativePrefixes(): array
    {
        return array(array('a:1:{s:4:"keep";i:7;}trailing', 7),
            array('a:1:{s:4:"keep";S:1:"\\41";}', 'A'),
            array('a:1:{s:4:"keep";i:99999999999999999999999999999;}', PHP_INT_MAX),
            array('a:1:{s:4:"keep";i:-99999999999999999999999999999;}', PHP_INT_MIN));
    }

}

final class ReportingSettingsOffset extends \ArrayObject
{
    /**
     * Return the native reporting scope observed by an offset callback.
     *
     * @param mixed $key Caller-owned offset.
     * @return int Native callback reporting mask.
     */
    #[\ReturnTypeWillChange]
    public function offsetGet($key)
    {
        return error_reporting();
    }
}
