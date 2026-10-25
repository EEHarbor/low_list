<?php

namespace LowListTests;

use LowList\FluxCapacitor\Conduit\GlobalFieldSettings;

final class CaughtGetterTest extends TestCase
{
    /**
     * Keep a caught callback diagnostic visible to the checked parent.
     *
     * @return void
     */
    public function testCaughtGetterCannotCertifyGreen(): void
    {
        ee()->db->rows = array(array('settings' => base64_encode(serialize(new CaughtSettingsOffset()))));

        $this->assertSame('kept', (new GlobalFieldSettings())->getSetting('computed'));
    }
}

final class CaughtSettingsOffset extends \ArrayObject
{
    /**
     * Return a healthy value after an owned synthetic diagnostic was caught.
     *
     * @param mixed $key Caller-owned offset.
     * @return string Value retained after the owned fault.
     */
    #[\ReturnTypeWillChange]
    public function offsetGet($key)
    {
        try {
            @trigger_error('low-list-owned-caught-getter', E_USER_DEPRECATED);
        } catch (\ErrorException $error) {
        }
        return 'kept';
    }
}
