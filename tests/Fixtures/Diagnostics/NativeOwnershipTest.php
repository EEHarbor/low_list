<?php

namespace LowListTests;

final class NativeOwnershipTest extends TestCase
{
    use NativeProbe;

    /**
     * Keep failed native execution red independently of the calling assertion path.
     *
     * @return void
     */
    public function testInvalidNativeCannotBeIgnored(): void
    {
        $mode = getenv('LOW_LIST_OWNERSHIP_CONTROL');
        $this->assertContains($mode, array('ignored', 'caught', 'expected', 'exit-zero',
            'nonzero', 'stderr', 'startup', 'timeout'));
        $arguments = array($mode === 'exit-zero' ? 'caught-diagnostic-exit-zero' : 'caught-diagnostic');
        $entry = null;
        $timeout = 10.0;
        if (in_array($mode, array('nonzero', 'stderr', 'startup'), true)) {
            $arguments = array($mode);
            $entry = __DIR__ . '/native-ownership.php' . ($mode === 'startup' ? '.invalid' : '');
        }
        if ($mode === 'timeout') {
            $arguments = array('stall');
            $timeout = 0.25;
        }
        if ($mode === 'expected') {
            $this->expectException(\RuntimeException::class);
            $this->probe($arguments, $timeout, $entry);
            throw new \RuntimeException('Owned assertion after ignored child.');
        }
        if ($mode === 'ignored') {
            $this->probe($arguments, $timeout, $entry);
            $this->assertTrue(true);
            return;
        }
        try {
            $this->probe($arguments, $timeout, $entry);
        } catch (\RuntimeException $error) {
        }
        $this->assertTrue(true);
    }
}
