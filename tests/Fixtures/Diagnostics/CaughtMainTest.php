<?php

final class CaughtMainTest extends \LowListTests\TestCase
{
    /**
     * Keep a caught suppressed callback red in the actual checked test context.
     *
     * @return void
     */
    public function testCaught(): void
    {
        try {
            @trigger_error('low-list-caught-main', E_USER_DEPRECATED);
        } catch (\ErrorException $error) {
        }
        $this->assertTrue(true);
    }
}
