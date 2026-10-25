<?php

namespace LowListTests;

use LowList\FluxCapacitor\Conduit\GlobalFieldSettings;

/**
 * Supply a stable callback identity installed during native object hydration.
 *
 * @param int $severity
 * @param string $message
 * @param string $file
 * @param int $line
 * @return bool
 */
function low_list_owned_installed_handler($severity, $message, $file, $line)
{
    return false;
}

final class StoredInstallingHandler
{
    /**
     * Retain the caller-owned handler as native hydration normally permits.
     *
     * @return void
     */
    public function __wakeup()
    {
        set_error_handler(__NAMESPACE__ . '\low_list_owned_installed_handler', E_USER_NOTICE);
    }
}

final class StoredWarningCallback
{
    /**
     * Exercise native severity-mask dispatch under the original suppressed decoder.
     *
     * @return void
     */
    public function __wakeup()
    {
        @trigger_error('owned stored callback warning', E_USER_WARNING);
    }
}

final class StoredHandlerContractTest extends TestCase
{
    /**
     * Preserve the handler deliberately installed by a stored object's native callback.
     *
     * @return void
     */
    public function testHydrationKeepsItsInstalledHandler(): void
    {
        set_error_handler(static function () { return false; });
        try {
            ee()->db->rows = array(array('settings' => base64_encode(serialize(new StoredInstallingHandler()))));
            $value = (new GlobalFieldSettings())->getSettings();
            $active = set_error_handler(static function () { return false; });
            restore_error_handler();
            $this->assertInstanceOf(StoredInstallingHandler::class, $value);
            $this->assertSame(__NAMESPACE__ . '\low_list_owned_installed_handler', $active);
        } finally {
            restore_error_handler();
            restore_error_handler();
        }
    }

    /**
     * Keep warning callbacks outside a caller's notice-only native handler registration.
     *
     * @return void
     * @throws \RuntimeException When the decoder changes native mask dispatch.
     */
    public function testHydrationPreservesThePreviousSeverityMask(): void
    {
        set_error_handler(static function ($severity, $message, $file, $line) {
            throw new \RuntimeException('A notice-only handler received an unregistered severity: ' . $severity);
        }, E_USER_NOTICE);
        try {
            ee()->db->rows = array(array('settings' => base64_encode(serialize(new StoredWarningCallback()))));
            $this->assertInstanceOf(StoredWarningCallback::class, (new GlobalFieldSettings())->getSettings());
        } finally {
            restore_error_handler();
        }
    }
}
