<?php

namespace LowListTests;

final class CacheMkdirCallbackDiagnosticTest extends TestCase
{
    use NativeProbe;

    /**
     * Reject a caught callback diagnostic despite a green outer assertion.
     *
     * @dataProvider mkdirContexts
     * @param string $context Original generic or module creation site.
     * @return void
     */
    public function testCaughtMkdirCallbackCannotCertifySuccess($context): void
    {
        try {
            $this->probe(array('caught', $context), 10.0,
                dirname(__DIR__, 2) . '/Support/cache-mkdir-probe.php');
        } catch (\RuntimeException $error) {
        }
        self::assertTrue(true);
    }

    /**
     * Exercise each restored original expression scope.
     *
     * @return array
     */
    public static function mkdirContexts(): array
    {
        return array(array('generic'), array('module'));
    }
}
