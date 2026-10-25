<?php

namespace LowList\FluxCapacitor\Conduit;

class StaticCache
{
    public static $cache_array = array();

    /**
     * Read the stored value, preserving false-like data.
     *
     * @param string|array $key
     * @param bool $key_processed
     * @return mixed
     */
    public static function get($key, $key_processed = false)
    {
        $key = self::createKey($key, $key_processed);

        return array_key_exists($key, self::$cache_array) ? self::$cache_array[$key] : false;
    }

    /**
     * DEPRECATED - Alias of `put`.
     * @param  string|array  $key            Either a string or array of items
     * @param  array|object  $value          The array or object to store in the cache.
     * @param  boolean       $key_processed  If true, bypasses `create_key`. Used when key has already be SHA1'd.
     * @return boolean                       Indicates whether the data was able to be saved
     */
    public static function set($key, $value, $key_processed = false)
    {
        self::put($key, $value, $key_processed);
    }

    /**
     * Set the data to be stored in the cache.
     * @param  string|array  $key            Either a string or array of items
     * @param  array|object  $value          The array or object to store in the cache.
     * @param  boolean       $key_processed  If true, bypasses `create_key`. Used when key has already be SHA1'd.
     * @return boolean                       Indicates whether the data was able to be saved
     */
    public static function put($key, $value, $key_processed = false)
    {
        self::$cache_array[ self::createKey($key, $key_processed) ] = $value;
    }

    /**
     * Delete a specific key from the static cache.
     * @param  string|array  $key            Either a string or an array if items
     * @param  boolean       $key_processed  If true, bypasses `create_key`. Used when key has already be SHA1'd.
     * @return boolean                       Whether the function succeeded.
     */
    public static function delete($key, $key_processed = false)
    {
        unset(self::$cache_array[ self::createKey($key, $key_processed) ]);

        return isset(self::$cache_array[ self::createKey($key, $key_processed) ]);
    }

    /**
     * Check whether the requested cache entry exists.
     *
     * @param string|array $key
     * @param bool $key_processed
     * @return bool
     */
    public static function has($key, $key_processed = false)
    {
        return array_key_exists(self::createKey($key, $key_processed), self::$cache_array);
    }

    /**
     * Return all of the cached items
     * @return array  An array of all the cached items
     */
    public static function all()
    {
        return self::$cache_array;
    }

    /**
     * Clear the entire cache.
     * @return boolean  True, always True.
     */
    public static function clear()
    {
        self::$cache_array = array();

        return true;
    }

    /**
     * Hash key components while retaining numeric zero identifiers.
     *
     * @param string|array $key
     * @param bool $key_processed
     * @return string
     */
    private static function createKey($key, $key_processed = false)
    {
        if ($key_processed !== false) {
            return $key;
        }

        if (!is_array($key)) {
            $key = array($key);
        }

        return sha1(implode(':', array_filter($key, static function ($part) {
            return $part === 0 || $part === '0' || (bool) $part;
        })));
    }
}
