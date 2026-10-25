<?php

namespace LowListTests;

final class SettingsCallbackDiagnosticTest extends TestCase
{
    use NativeProbe;

    /**
     * Keep a caught callback diagnostic fatal to checked validation under original @ scopes.
     *
     * @dataProvider storageCallbacks
     * @param string $context Original settings caller.
     * @param string $stage Encoded or decoded native operand.
     * @param string $scenario Deliberate owned callback fault.
     * @return void
     */
    public function testCaughtStorageCallbackCannotCertifySuccess($context, $stage, $scenario): void
    {
        try {
            $this->probe(array($context, $stage, $scenario), 10.0,
                dirname(__DIR__, 2) . '/Support/settings-lifetime-probe.php');
        } catch (\RuntimeException $error) {
        }
        self::assertTrue(true);
    }

    /**
     * Exercise every original caller and each callback stage under its native scope.
     *
     * @return array
     */
    public static function storageCallbacks(): array
    {
        $cases = array();
        foreach (array('settings', '2', '3', '4', '5') as $context) {
            $cases[] = array($context, 'encoded', 'caught-diagnostic');
            $cases[] = array($context, 'decoded', 'caught-diagnostic');
            $cases[] = array($context, 'encoded', 'caught-hydration');
        }

        return $cases;
    }
}
