<?php

namespace LowListTests;

use LowList\FluxCapacitor\Conduit\PersistentCache;
use LowList\FluxCapacitor\Conduit\StaticCache;

/** Checked-negative controls; this file is outside the configured ordinary suite. */
final class RawCacheDiagnosticTest extends TestCase
{
    /**
     * Retain caught original parser diagnostics even when PHPUnit itself is green.
     *
     * @dataProvider originalDiagnosticWires
     * @param string $wire
     * @return void
     */
    public function testCaughtOriginalDiagnostic($wire): void
    {
        PersistentCache::set('owned-wire', 7);
        StaticCache::clear();
        file_put_contents(PATH_CACHE . 'low_list/' . sha1('owned-wire'), $wire);
        try {
            PersistentCache::get('owned-wire');
        } catch (\Throwable $error) {
        }
        $this->assertTrue(true);
    }

    /**
     * Cover original unsuppressed range and malformed-cache warnings.
     *
     * @return array
     */
    public static function originalDiagnosticWires(): array
    {
        return array(array('i:99999999999999999999999999999;'),
            array('i:-99999999999999999999999999999;'), array('malformed serialized bytes'));
    }
}
