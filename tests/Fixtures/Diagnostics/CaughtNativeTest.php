<?php

final class CaughtNativeTest extends \LowListTests\TestCase
{
    use \LowListTests\NativeProbe;

    /**
     * Refuse a caught child callback even when its destructor forces exit zero.
     *
     * @return void
     */
    public function testCaught(): void
    {
        list($status) = $this->probe(array('caught-diagnostic-exit-zero'));
        $this->assertSame(0, $status);
    }
}
