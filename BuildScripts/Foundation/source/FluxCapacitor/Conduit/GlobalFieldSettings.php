<?php

namespace LowList\FluxCapacitor\Conduit;

use LowList\FluxCapacitor\FluxCapacitor;

class GlobalFieldSettings
{
    public $flux;
    public $fieldtype_name;
    public function __construct($fieldtype_name=null)
    {
        $this->flux = new FluxCapacitor;
        $this->fieldtype_name = $fieldtype_name ?: $this->flux->shortname;
    }

    /**
     * Read native offsets while retaining caller-owned ArrayAccess dispatch.
     *
     * @param mixed $name Caller-owned array, string or object offset.
     * @return mixed Stored value or the nullable missing-offset result.
     * @throws \Throwable When a caller-owned offset getter fails.
     */
    public function getSetting($name)
    {
        $ftSettings = $this->getSettings();
        if ($ftSettings instanceof \ArrayAccess) {
            return @$ftSettings[$name];
        }
        if (\is_array($ftSettings)) {
            if ($name === null) {
                $name = '';
            }
            if (\is_float($name)) {
                // Preserve native PHP 7.4 keys without an out-of-range cast.
                $name = \is_finite($name) ? \fmod($name, 2.0 ** (\PHP_INT_SIZE * 8)) : 0.0;
                $width = 2.0 ** (\PHP_INT_SIZE * 8);
                if ($name >= $width / 2) {
                    $name -= $width;
                }
                if ($name < -$width / 2) {
                    $name += $width;
                }
                $name = (int) $name;
            }
            return isset($ftSettings[$name]) ? $ftSettings[$name] : null;
        }
        if (\is_string($ftSettings)) {
            $integerOffset = \is_int($name) && $name < \PHP_INT_MAX;
            if (\is_string($name)) {
                $pattern = \PHP_VERSION_ID < 80000
                    ? '/^[\x09-\x0d ]*[+-]?[0-9]+$/D'
                    : '/^[\x09-\x0d ]*[+-]?[0-9]+[\x09-\x0d ]*$/D';
                $integerOffset = \preg_match($pattern, $name) && $name >= \PHP_INT_MIN && $name < \PHP_INT_MAX;
            }
            return $integerOffset && isset($ftSettings[$name]) ? $ftSettings[$name] : null;
        }
        return null;
    }

    /**
     * Read native settings after preserving the original caller's decoder hooks.
     *
     * @return mixed Native stored value or the original empty/missing fallback.
     * @throws \Throwable When a decoder hook or stored callback fails.
     */
    public function getSettings()
    {
        $ftSettingsQuery = ee()->db->select('settings')
            ->where('name', $this->fieldtype_name)
            ->get('fieldtypes');

        if (!(bool) $ftSettingsQuery->num_rows()) {
            return null;
        }
        // Native callees bind before row access and remain bound for inherited callers.
        $parserHook = \function_exists(__NAMESPACE__ . '\\unserialize');
        $base64Hook = \function_exists(__NAMESPACE__ . '\\base64_decode');
        $parserHook = SerializedData::hasCallerHook(__METHOD__, 'unserialize', $parserHook);
        $base64Hook = SerializedData::hasCallerHook(__METHOD__, 'base64_decode', $base64Hook);
        // Keep native argument temporaries out of the hydration scope, including unwinding.
        if ($parserHook) {
            $ftSettings = @unserialize($base64Hook ? @base64_decode($ftSettingsQuery->row('settings'))
                : @SerializedData::decodeCarrier($ftSettingsQuery->row('settings')));
        } else {
            $ftSettings = @SerializedData::decodeArgument($base64Hook
                ? @base64_decode($ftSettingsQuery->row('settings'))
                : @SerializedData::decodeCarrier($ftSettingsQuery->row('settings')));
        }

        if (\is_float($ftSettings) && \is_nan($ftSettings)) {
            return $ftSettings;
        }

        return $ftSettings ?: array();
    }

    /**
     * Write native settings offsets without replacing other stored values.
     *
     * @param mixed $key Caller-owned array, string or object offset.
     * @param mixed $value Value passed to the native writable offset.
     * @return bool Whether the stored root supports the requested update.
     * @throws \Throwable When native conversion, serialization or a hook fails.
     */
    public function updateSetting($key, $value)
    {
        $ftSettings = $this->getSettings();
        // Extra object owners would change native argument and root cleanup order.
        $stringByte = null;
        $arrayKey = null;
        if (\is_string($ftSettings)) {
            $integerOffset = \is_int($key) && $key < \PHP_INT_MAX;
            if (\is_string($key)) {
                $pattern = \PHP_VERSION_ID < 80000
                    ? '/^[\x09-\x0d ]*[+-]?[0-9]+$/D'
                    : '/^[\x09-\x0d ]*[+-]?[0-9]+[\x09-\x0d ]*$/D';
                $integerOffset = \preg_match($pattern, $key) && $key >= \PHP_INT_MIN && $key < \PHP_INT_MAX;
            }
            if (!$integerOffset || $key < -\strlen($ftSettings)) {
                return false;
            }
            if (\is_scalar($value) || \is_resource($value) || \gettype($value) === 'resource (closed)'
                || (\is_object($value) && \method_exists($value, '__toString'))) {
                $text = \is_float($value) && \is_nan($value) ? 'NAN' : (string) $value;
                $stringByte = \strlen($text) > 1 ? $text[0] : $text;
            }
        }
        if (!\is_array($ftSettings) && !($ftSettings instanceof \ArrayAccess) && !\is_string($ftSettings)) {
            return false;
        }
        if (\is_array($ftSettings) && $key === null) {
            $arrayKey = '';
        }
        if (\is_array($ftSettings) && \is_float($key)) {
            $arrayKey = \is_finite($key) ? \fmod($key, 2.0 ** (\PHP_INT_SIZE * 8)) : 0.0;
            $width = 2.0 ** (\PHP_INT_SIZE * 8);
            if ($arrayKey >= $width / 2) {
                $arrayKey -= $width;
            }
            if ($arrayKey < -$width / 2) {
                $arrayKey += $width;
            }
            $arrayKey = (int) $arrayKey;
        }

        $ftSettings[$arrayKey === null ? $key : $arrayKey] = $stringByte === null ? $value : $stringByte;
        $settingsForDb = array('settings' => base64_encode(serialize($ftSettings)));
        ee()->db->where('name', $this->fieldtype_name)
            ->update('fieldtypes', $settingsForDb);

        return true;
    }
}
