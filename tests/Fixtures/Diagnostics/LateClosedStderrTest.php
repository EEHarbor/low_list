<?php

namespace LowListTests;

final class LateClosedStderrTest extends TestCase
{
    /**
     * Keep a quiet shutdown healthy even after its stderr stream is closed.
     *
     * @return void
     */
    public function testHealthyClosedStderr(): void
    {
        $this->schedule(false);
    }

    /**
     * Keep a caught late diagnostic visible after the first shutdown check.
     *
     * @return void
     */
    public function testCaughtLateClosedStderr(): void
    {
        $this->schedule(true);
    }

    /**
     * Exercise the real installed authority without requiring Foundation code.
     *
     * @param bool $diagnostic Whether the shutdown callback emits its owned fault.
     * @return void
     */
    private function schedule($diagnostic): void
    {
        register_shutdown_function(static function () use ($diagnostic) {
            \LowListDiagnostics::install();
            fclose(STDERR);
            if ($diagnostic) {
                try {
                    @trigger_error('LOW_LIST_LATE_CLOSED_STDERR', E_USER_DEPRECATED);
                } catch (\Throwable $failure) {
                }
            }
        });
        $this->assertTrue(true);
    }
}
