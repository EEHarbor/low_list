<?php

final class CaughtProviderTest extends \LowListTests\TestCase
{
    /**
     * Emit a caught callback before test setup can take its diagnostic snapshot.
     *
     * @return array
     */
    public static function rows(): array
    {
        try {
            @trigger_error('low-list-caught-provider', E_USER_DEPRECATED);
        } catch (\ErrorException $error) {
        }

        return array(array(1));
    }

    /**
     * Complete an otherwise passing provider-backed test.
     *
     * @dataProvider rows
     * @param int $row
     * @return void
     */
    public function testCaught($row): void
    {
        $this->assertSame(1, $row);
    }
}
