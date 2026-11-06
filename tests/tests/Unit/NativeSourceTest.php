<?php

namespace LowListTests;

class NativeSourceTest extends TestCase
{
    use NativeProbe;

    /**
     * Load loose add-on code in a fresh native runtime with strict E_ALL diagnostics.
     *
     * @dataProvider sourceFiles
     * @param string $mode
     * @param string $path
     * @return void
     */
    public function testNativeLoad($mode, $path): void
    {
        list($status, $output, $errors) = $this->probe(array($mode, $path));

        $this->assertSame(0, $status, $errors);
        $this->assertSame('', $errors);
        $this->assertSame('OK', $output);
    }

    /**
     * Verify that @ cannot hide a deprecation from the child diagnostic gate.
     *
     * @return void
     */
    public function testDiagnosticHarnessDetectsSuppression(): void
    {
        list($status, $output, $errors) = $this->probeControl(array('diagnostic'));

        $this->assertNotSame(0, $status);
        $this->assertSame('', $output);
        $this->assertStringContainsString('suppressed diagnostic probe', $errors);
    }

    /**
     * Direct access stops before any EE collaborator or autoloader is needed.
     *
     * @return void
     */
    public function testDirectAccessGuard(): void
    {
        list($status, $output, $errors) = $this->probe(array('direct'));

        $this->assertSame(0, $status, $errors);
        $this->assertSame('No direct script access allowed', $output);
        $this->assertSame('', $errors);
    }

    /**
     * Reject an abnormal child exit even when it prints the exact validation text.
     *
     * @return void
     */
    public function testValidationOracleRejectsAbnormalExit(): void
    {
        $result = $this->probeControl(array('validation-abnormal-exit'));
        $this->assertSame(23, $result[0]);
        $this->assertSame('Invalid internal .phar file (checksum error)', $result[1]);
        $this->assertSame('', $result[2]);
        $this->expectException(\PHPUnit\Framework\ExpectationFailedException::class);

        $this->assertArchiveValidation($result, 'Invalid internal .phar file (checksum error)');
    }

    /**
     * Terminate a stalled owned child, retain diagnostics and remove transient stream files.
     *
     * @return void
     */
    public function testNativeProbeDeadline(): void
    {
        $before = (array) glob(PATH_CACHE . 'native-*');
        $started = hrtime(true);
        try {
            $this->probeControl(array('stall'), 1.0);
            $this->fail('A stalled native child must reach its deadline.');
        } catch (NativeProbeTimeout $exception) {
            $elapsed = (hrtime(true) - $started) / 1000000000;
            $this->assertGreaterThanOrEqual(1.0, $elapsed);
            $this->assertLessThan(5.0, $elapsed);
            $this->assertSame("STALL_READY\n", $exception->output);
            $this->assertSame("STALL_STDERR\n", $exception->errors);
            $this->assertFalse(posix_kill($exception->pid, 0));
        }
        $this->assertSame($before, (array) glob(PATH_CACHE . 'native-*'));
    }

    /**
     * Enumerate non-view loose add-on source for native compilation.
     *
     * @return array
     */
    public static function sourceFiles(): array
    {
        $root = dirname(__DIR__, 3);
        $inventory = json_decode(file_get_contents($root . '/tests/source-inventory.json'), true);
        $files = array();
        foreach ($inventory['files'] as $path => $entry) {
            if (strpos($path, '/Views/') !== false || strpos($path, '/views/') !== false) {
                continue;
            }
            if (strpos($path, 'low_list/low_list.phar') === 0) {
                continue;
            }
            $files[$path] = array('loose', $path);
        }

        return $files;
    }

    /**
     * Accept only controlled validation termination with no native diagnostics.
     *
     * @param array $result
     * @param string $message
     * @return void
     */
    private function assertArchiveValidation(array $result, $message)
    {
        list($status, $output, $errors) = $result;
        $this->assertSame(0, $status, $errors);
        $this->assertSame('', $errors);
        $this->assertStringContainsString($message, $output);
        $this->assertStringNotContainsString('UNEXPECTED_RETURN', $output);
    }
}
