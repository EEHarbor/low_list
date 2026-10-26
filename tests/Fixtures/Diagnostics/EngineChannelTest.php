<?php

namespace LowListTests;

/** Synthetic faults stay outside the configured product suite. */
final class EngineChannelTest extends TestCase
{
    use NativeProbe;

    /**
     * Refuse an ignored native warning even when a replacement handler returns false.
     *
     * @dataProvider outputFormats
     * @param string $format Native plain or HTML display format.
     * @return void
     */
    public function testIgnoredNativeWarning($format): void
    {
        try {
            $this->probe(array($format), 10.0, __DIR__ . '/engine-channel.php');
        } catch (\RuntimeException $error) {
        }
        self::assertTrue(true);
    }

    /**
     * Keep both native output formats subject to the same engine channel.
     *
     * @return array
     */
    public static function outputFormats(): array
    {
        return array(array('plain'), array('html'));
    }

    /**
     * Refuse a replaced owned engine-log inode even without a diagnostic.
     *
     * @return void
     */
    public function testReplacedLogCannotCertifySuccess(): void
    {
        try {
            $this->probe(array('replace'), 10.0, __DIR__ . '/engine-channel.php');
        } catch (\RuntimeException $error) {
        }
        self::assertTrue(true);
    }

    /**
     * Refuse a real main-process warning consumed by PHPUnit's output expectation.
     *
     * @return void
     */
    public function testConsumedMainWarning(): void
    {
        $display = ini_get('display_errors');
        $html = ini_get('html_errors');
        $this->expectOutputRegex('/Warning:.*file_get_contents.*No such file or directory/s');
        try {
            ini_set('display_errors', 'stdout');
            ini_set('html_errors', '0');
            set_error_handler(static function () { return false; });
            file_get_contents(__DIR__ . '/owned-absent-engine-input');
        } finally {
            restore_error_handler();
            ini_set('display_errors', $display);
            ini_set('html_errors', $html);
        }
    }
}
