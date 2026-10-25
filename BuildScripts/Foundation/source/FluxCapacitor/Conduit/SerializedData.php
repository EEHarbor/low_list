<?php

namespace LowList\FluxCapacitor\Conduit;

final class SerializedData
{
    /**
     * Retain the original lexical callsite binding across later hook registration.
     *
     * @param string $callsite Original caller method, shared by inherited instances.
     * @param string $function Fully qualified namespace hook name.
     * @param bool $present Hook presence captured before support-class autoloading.
     * @return bool Whether the hook existed when this callsite first resolved it.
     */
    public static function hasCallerHook($callsite, $function, $present)
    {
        static $hooks = array();
        $key = $callsite . ':' . $function;
        if (!isset($hooks[$key])) {
            $hooks[$key] = $present;
        }

        return $hooks[$key];
    }

    /**
     * Consume a native carrier without retaining its temporary through hydration.
     *
     * @param mixed $value Original fieldtype row operand.
     * @return string|false Decoded bytes or the unsupported-carrier fallback.
     * @throws \Throwable When native string conversion or destruction fails.
     */
    public static function decodeCarrier($value)
    {
        if (!\is_scalar($value) && $value !== null
            && !(\is_object($value) && \method_exists($value, '__toString'))) {
            return false;
        }
        if ($value === null) {
            $value = '';
        }
        if (\is_float($value) && \is_nan($value)) {
            $value = 'NAN';
        }

        return \base64_decode($value);
    }

    /**
     * Keep opaque operands inside native parsing without extending their ownership.
     *
     * @param mixed $value Original decoded operand.
     * @return mixed Native decoded value or the stored string fallback.
     * @throws \Throwable When native conversion, parsing, hydration or destruction fails.
     */
    public static function decodeArgument($value)
    {
        if (\is_string($value)) {
            return self::decode($value);
        }

        // Native owns the sole temporary during conversion and exception unwinding.
        $arguments = array($value);
        unset($value);

        return \unserialize(\array_shift($arguments));
    }

    /**
     * Decode native stored values while retaining deferred hydration and valid prefixes.
     *
     * @param mixed $value Serialized PHP bytes.
     * @param bool $quietStorage Preserve the original suppressed settings parser/range warnings.
     * @return mixed Native decoded value, or false for damaged serialization.
     * @throws \Throwable When hydration or the previous diagnostic handler fails.
     */
    public static function decode($value, $quietStorage = true)
    {
        if (!\is_string($value) || $value === '') {
            return false;
        }
        if (\strpos($value, 'S:') !== false) {
            $value = self::normalizeEscapedStrings($value);
        }

        $valid = true;
        $parse_line = 0;
        $previous = null;
        $previous = \set_error_handler(static function ($severity, $message, $file, $line) use (&$previous, &$parse_line, &$valid, $quietStorage) {
            if ($quietStorage && $file === __FILE__ && $line === $parse_line && \in_array($severity, array(\E_NOTICE, \E_WARNING), true)
                && \preg_match('/^(?:unserialize\(\): (?:Error at offset [0-9]+ of [0-9]+ bytes|Unexpected end of serialized data|Maximum depth of [0-9]+ exceeded.*)|Insufficient data for unserializing - -?[0-9]+ required, [0-9]+ present)$/D', $message)) {
                // Native failure cleanup must still run queued object callbacks.
                $valid = false;
                return true;
            }
            if ($file === __FILE__ && $line === $parse_line && \in_array($severity, array(\E_NOTICE, \E_WARNING), true)
                && (($quietStorage && $message === 'unserialize(): Numerical result out of range')
                    || \preg_match('/^unserialize\(\): Extra data starting at offset [0-9]+ of [0-9]+ bytes$/D', $message))) {
                // Keep the original settings-only range policy distinct from raw cache reads.
                return true;
            }

            return $previous === null ? false : $previous(...\func_get_args());
        });

        try {
            $parse_line = __LINE__ + 1;
            $decoded = \unserialize($value);

            return $valid ? $decoded : false;
        } finally {
            \restore_error_handler();
        }
    }

    /**
     * Rewrite escaped tokens and leave unrecognized remainders for native callback cleanup.
     *
     * @param string $value Serialized native settings.
     * @return string Normalized bytes with any unrecognized remainder unchanged.
     */
    public static function normalizeEscapedStrings($value)
    {
        $length = \strlen($value);
        $position = 0;
        $result = '';
        $depth = 0;

        while ($position < $length) {
            $start = $position;
            $type = $value[$position];
            if ($type === '}') {
                $result .= '}';
                $position++;
                $depth--;
                if ($depth <= 0) {
                    return $result . \substr($value, $position);
                }
                continue;
            }
            if (\preg_match('/\G(?:N;|[bidrR]:[^;]*;|a:[0-9]+:\{)/', $value, $match, 0, $position)) {
                $result .= $match[0];
                $position += \strlen($match[0]);
                if (\substr($match[0], -1) === '{') {
                    $depth++;
                }
                if ($depth === 0) {
                    return $result . \substr($value, $position);
                }
                continue;
            }
            if (!\preg_match('/\G([sSEOC]):([0-9]+):"/', $value, $match, 0, $position)) {
                return $result . \substr($value, $start);
            }

            $position += \strlen($match[0]);
            if ($match[2] > $length - $position) {
                return $result . \substr($value, $start);
            }
            $size = (int) $match[2];
            $contents = '';
            if ($type === 'S') {
                for ($i = 0; $i < $size; $i++) {
                    if ($position >= $length) {
                        return $result . \substr($value, $start);
                    }
                    $byte = $value[$position++];
                    if ($byte === '\\') {
                        $hex = \substr($value, $position, 2);
                        if (\strlen($hex) !== 2 || \strspn($hex, '0123456789abcdefABCDEF') !== 2) {
                            return $result . \substr($value, $start);
                        }
                        $byte = \chr(\hexdec($hex));
                        $position += 2;
                    }
                    $contents .= $byte;
                }
            } else {
                $position += $size;
            }

            if ($type === 'O' || $type === 'C') {
                if (!\preg_match('/\G":([+-]?[0-9]+):\{/', $value, $tail, 0, $position)) {
                    return $result . \substr($value, $start);
                }
                $position += \strlen($tail[0]);
                if ($type === 'C') {
                    if ($tail[1] < 0 || $tail[1] >= $length - $position) {
                        return $result . \substr($value, $start);
                    }
                    $payload_length = (int) $tail[1];
                    if ($value[$position + $payload_length] !== '}') {
                        return $result . \substr($value, $start);
                    }
                    $position += $payload_length + 1;
                }
                $result .= \substr($value, $start, $position - $start);
                if ($type === 'O') {
                    $depth++;
                }
                if ($depth === 0) {
                    return $result . \substr($value, $position);
                }
                continue;
            }
            if (\substr($value, $position, 2) !== '";') {
                return $result . \substr($value, $start);
            }
            $position += 2;
            $result .= $type === 'S' ? 's:' . \strlen($contents) . ':"' . $contents . '";' : \substr($value, $start, $position - $start);
            if ($depth === 0) {
                return $result . \substr($value, $position);
            }
        }

        return $result;
    }
}
