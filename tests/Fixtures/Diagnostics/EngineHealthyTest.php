<?php

namespace LowListTests;

/** Ordinary warning-shaped content is not a native engine event. */
final class EngineHealthyTest extends TestCase
{
    use NativeProbe;

    /**
     * Accept literal child output while retaining its full raw stream.
     *
     * @return void
     */
    public function testLiteralChildWarningText(): void
    {
        list($status, $output, $errors) = $this->probe(array('literal'), 10.0, __DIR__ . '/engine-healthy.php');
        self::assertSame(0, $status);
        self::assertSame('Warning: ordinary content in /owned/example.php on line 12', $output);
        self::assertSame('', $errors);
    }

    /**
     * Accept consumed ordinary text without inventing a diagnostic from its spelling.
     *
     * @return void
     */
    public function testLiteralMainWarningText(): void
    {
        $this->expectOutputString('Warning: ordinary content in /owned/example.php on line 12');
        echo 'Warning: ordinary content in /owned/example.php on line 12';
    }
}
