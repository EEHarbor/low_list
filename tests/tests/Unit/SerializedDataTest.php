<?php

namespace LowListTests;

use LowList\FluxCapacitor\Conduit\SerializedData;

class SerializedDataTest extends TestCase
{
    use NativeProbe;

    /**
     * Retain native types, objects, references and noncanonical stored tokens.
     *
     * @dataProvider validValues
     * @param string $serialized
     * @return void
     */
    public function testNativeSemantics($serialized): void
    {
        $expected = unserialize($serialized);
        $actual = SerializedData::decode($serialized);
        $this->assertSame(gettype($expected), gettype($actual));
        $this->assertSame(serialize($expected), serialize($actual));
        $previous = set_error_handler(static function () { return false; });
        restore_error_handler();
        $this->assertSame(array(\LowListDiagnostics::class, 'handle'), $previous);
    }

    /**
     * Include legacy native numeric tokens and reference-bearing object graphs.
     *
     * @return array
     */
    public static function validValues(): array
    {
        return array(
            array('N;'), array('b:0;'), array('i:+01;'), array('d:+1.5;'),
            array(serialize("a\0\xffb")),
            array('a:2:{i:0;s:5:"first";i:0;s:4:"last";}'),
            array('a:2:{i:0;s:5:"value";i:1;R:2;}'),
            array('a:1:{i:0;R:1;}'),
            array('O:8:"stdClass":2:{s:2:"id";i:7;s:4:"null";N;}'),
            array('a:2:{i:0;O:8:"stdClass":0:{}i:1;r:2;}'),
        );
    }

    /**
     * Map malformed stored input to the existing false fallback.
     *
     * @dataProvider malformedValues
     * @param mixed $serialized
     * @return void
     */
    public function testMalformedStorage($serialized): void
    {
        $this->assertFalse(SerializedData::decode($serialized));
        $previous = set_error_handler(static function () { return false; });
        restore_error_handler();
        $this->assertSame(array(\LowListDiagnostics::class, 'handle'), $previous);
    }

    /**
     * Supply empty, truncated, invalid-length and invalid-reference payloads.
     *
     * @return array
     */
    public static function malformedValues(): array
    {
        return array(array(null), array(''), array('invalid'), array('a:1:{'),
            array('s:99:"short";'), array('R:99;'), array('O:8:"stdClass":1:{'));
    }

    /**
     * Leave impossible wire lengths for native cleanup without integer-cast warnings.
     *
     * @dataProvider oversizedTails
     * @param string $tail
     * @return void
     */
    public function testOversizedLengthsPreserveDeferredHydration($tail): void
    {
        SerializationDeferredHydration::$calls = 0;
        $wire = 'a:2:{i:0;' . serialize(new SerializationDeferredHydration()) . 'i:1;' . $tail . '}';
        try {
            $this->assertFalse(SerializedData::decode($wire));
            $this->assertSame(1, SerializationDeferredHydration::$calls);
        } finally {
            SerializationDeferredHydration::$calls = 0;
        }
    }

    /**
     * Cover string, class-name and signed opaque-payload lengths before any cast.
     *
     * @return array
     */
    public static function oversizedTails(): array
    {
        $huge = '999999999999999999999999999999';
        return array(array('S:' . $huge . ':"x";'), array('s:' . $huge . ':"S:";'),
            array('O:' . $huge . ':"S:":0:{}'), array('C:' . $huge . ':"S:":0:{}'),
            array('E:' . $huge . ':"S:";'), array('C:1:"X":' . $huge . ':{S:}'),
            array('C:1:"X":-' . $huge . ':{S:}'));
    }

    /**
     * Preserve business exceptions raised during oversized-tail native cleanup.
     *
     * @return void
     */
    public function testOversizedTailRetainsHydrationException(): void
    {
        $wire = 'a:2:{i:0;' . serialize(new SerializationBusinessException())
            . 'i:1;S:999999999999999999999999999999:"x";}';
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Malformed serialized data.');
        SerializedData::decode($wire);
    }


    /**
     * Upgrade legacy escaped-string tokens without changing native graph structure.
     *
     * @dataProvider escapedValues
     * @param string $wire
     * @param string $canonical
     * @return void
     */
    public function testLegacyEscapedValues($wire, $canonical): void
    {
        $this->assertSame(serialize(unserialize($canonical)), serialize(SerializedData::decode($wire)));
    }

    /**
     * Cover top-level, nested, object-count and malformed remainder boundaries.
     *
     * @return array
     */
    public static function escapedValues(): array
    {
        return array(
            array('S:1:"\\41";', 's:1:"A";'),
            array('a:1:{S:1:"\\6b";S:1:"\\41";}', 'a:1:{s:1:"k";s:1:"A";}'),
            array('O:8:"stdClass":+1:{s:1:"k";S:1:"\\41";}', 'O:8:"stdClass":1:{s:1:"k";s:1:"A";}'),
            array('a:2:{i:0;S:1:"\\41";i:1;s:99:"bad";}', 'b:0;')
        );
    }

    /**
     * Keep deferred callback exceptions visible after native malformed-input cleanup.
     *
     * @return void
     */
    public function testDeferredCallbackExceptionRemainsVisible(): void
    {
        list($status, $output) = $this->probeControl(array('contract-negative', 'serialized-malformed-exception'));
        $result = json_decode($output, true);
        $this->assertNotSame(0, $status);
        $this->assertSame(\RuntimeException::class, $result['class']);
        $this->assertSame('owned deferred callback exception', $result['message']);
    }

    /**
     * Forward the entire native handler argument vector, including PHP7 context.
     *
     * @return void
     */
    public function testPreviousHandlerRetainsNativeArguments(): void
    {
        list($status, $output, $errors) = $this->probeControl(array('contract-negative', 'serialized-context'));
        $result = json_decode($output, true);
        $this->assertNotSame(0, $status);
        $this->assertSame(PHP_MAJOR_VERSION === 7 ? 5 : 4, $result['handler_arguments']);
        $this->assertSame(PHP_MAJOR_VERSION === 7 ? 'retained' : null, $result['handler_context']);
        $this->assertSame(\ErrorException::class, $result['class']);
        $this->assertStringContainsString('LOW_LIST_DIAGNOSTIC ', $errors);
    }


    /**
     * Retain native clamped integers instead of replacing accepted data with false.
     *
     * @dataProvider numericLimits
     * @param string $wire
     * @param int $expected
     * @return void
     */
    public function testNativeClampedIntegers($wire, $expected): void
    {
        $this->assertSame($expected, SerializedData::decode($wire));
    }

    /**
     * Supply accepted native integer overflow forms on the pinned 64-bit runtimes.
     *
     * @return array
     */
    public static function numericLimits(): array
    {
        return array(array('i:99999999999999999999999999999;', PHP_INT_MAX),
            array('i:-99999999999999999999999999999;', PHP_INT_MIN));
    }

    /**
     * Forward a hydration exception even when its text matches the parser fallback.
     *
     * @return void
     */
    public function testHydrationExceptionRetainsIdentityAndHandler(): void
    {
        $exception = null;
        try {
            SerializedData::decode(serialize(new SerializationBusinessException()));
        } catch (\UnexpectedValueException $error) {
            $exception = $error;
        }
        $this->assertInstanceOf(\UnexpectedValueException::class, $exception);
        $this->assertSame('Malformed serialized data.', $exception->getMessage());
        $previous = set_error_handler(static function () { return false; });
        restore_error_handler();
        $this->assertSame(array(\LowListDiagnostics::class, 'handle'), $previous);
    }

    /**
     * Keep hydration diagnostics visible to the actual native process checker.
     *
     * @dataProvider callbacks
     * @param string $callback
     * @return void
     */
    public function testCallbackDiagnosticsRemainVisible($callback): void
    {
        list($status, $output, $errors) = $this->probeControl(array('contract-negative', $callback));
        $result = json_decode($output, true);
        $this->assertNotSame(0, $status);
        $this->assertSame(\ErrorException::class, $result['class']);
        $this->assertStringContainsString('LOW_LIST_DIAGNOSTIC ', $errors);
    }

    /**
     * Exercise user and nested native parser diagnostics in object callbacks.
     *
     * @return array
     */
    public static function callbacks(): array
    {
        return array(array('serialized-user-callback'), array('serialized-parser-callback'),
            array('serialized-malformed-diagnostic'), array('serialized-malformed-escaped'),
            array('serialized-malformed-negative-c'));
    }
}

final class SerializationDeferredHydration
{
    public static $calls = 0;

    /**
     * Record the native parser's deferred hydration cleanup.
     *
     * @return void
     */
    public function __wakeup()
    {
        self::$calls++;
    }
}

final class SerializationBusinessException
{
    /**
     * Model an object hydration failure owned by the application.
     *
     * @return void
     * @throws \UnexpectedValueException
     */
    public function __wakeup()
    {
        throw new \UnexpectedValueException('Malformed serialized data.');
    }
}
