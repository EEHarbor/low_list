<?php

namespace LowListTests;

use LowList\FluxCapacitor\Conduit\GlobalFieldSettings;

class GfsStoredNanTest extends TestCase
{
    /**
     * Preserve a valid stored NAN without coercing it through the empty fallback.
     *
     * @return void
     */
    public function testStoredNanRetainsNativeRoot(): void
    {
        ee()->db->rows = array(array('settings' => base64_encode('d:NAN;')));

        $this->assertTrue(\is_nan((new GlobalFieldSettings())->getSettings()));
    }
}
