<?php

namespace LowList\FluxCapacitor\Conduit;

use LowList\FluxCapacitor\Conduit\StaticCache;

// Based on CI DB caching function
class PersistentCache
{
    private static $cache_path = PATH_CACHE;
    private static $module_cache_path = PATH_CACHE . 'low_list/';

    /**
     * Read the stored value, preserving false-like data.
     *
     * @param string|array $key
     * @return mixed
     */
    public static function get($key)
    {
        // Check to see if we have this stored in our StaticCache first.
        $key = self::createKey($key);
        if (StaticCache::has($key, true)) {
            return StaticCache::get($key, true);
        }

        if (! self::checkPath()) {
            return false;
        }

        ee()->load->helper('file');

        if (!is_file(self::$module_cache_path . $key)
            || false === ($cache_data = read_file(self::$module_cache_path . $key))) {
            ee()->load->library('logger');
            ee()->logger->developer('Low List: Write Cache enabled but could not find cache for: ' . self::$module_cache_path . $key);
            return false;
        }

        // Store the cache data in the StaticCache so we don't have
        // to read it off the disk again during this execution loop.
        $cache_data = self::serveCacheData($cache_data);
        StaticCache::set($key, $cache_data, true);

        return $cache_data;
    }

     /**
     * Store a serialized value and its decoded request copy.
     *
     * @param string|array $key
     * @param mixed $value
     * @return bool
     */
    public static function set($key, $value)
    {
        if (!self::checkPath()) {
            return false;
        }

        ee()->load->helper('file');

        $key = self::createKey($key);
        $cache_data = self::prepCacheData($value);

        if (is_dir(self::$module_cache_path . $key)
            || write_file(self::$module_cache_path . $key, $cache_data) === false) {
            ee()->load->library('logger');
            ee()->logger->developer('Low List: Write Cache enabled but could not write cache file: ' . self::$module_cache_path . $key);

            return false;
        }

        // Try to change the folder permissions to EE's default write mode.
        @chmod(self::$module_cache_path . $key, FILE_WRITE_MODE);

        // Store the cache data in the StaticCache so we don't have
        // to read it off the disk again during this execution loop.
        // We use $value here because we don't need it in file format.
        StaticCache::set($key, $value, true);

        return true;
    }

    /**
     * Delete the cached file for a specific key for this module.
     * @return bool  Indicates if the key was successfully deleted.
     */
    public static function delete($key)
    {
        if (!self::checkPath()) {
            return false;
        }

        $key = self::createKey($key);

        if (is_file(self::$module_cache_path . $key)) {
            @unlink(self::$module_cache_path . $key);
        }

        // Remove any StaticCache we have for this key as well.
        StaticCache::delete($key, true);

        return true;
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
        $key = $key_processed ? $key : self::createKey($key);
        return is_file(self::$module_cache_path . $key);
    }

    /**
     * Remove stored files and their request copies, preserving directories.
     *
     * @return bool
     */
    public static function clear()
    {
        if (!self::checkPath()) {
            return false;
        }

        foreach (glob(self::$module_cache_path . '*') as $key) {
            if (is_file($key)) {
                unlink($key);
            } else {
                continue;
            }

            // Remove any StaticCache we have for this key as well.
            // We don't want to clear the StaticCache globally as
            // we may only be looking to clear the persistent cache
            // and leave the other things in the StaticCache alone.
            StaticCache::delete(pathinfo($key, PATHINFO_FILENAME), true);
        }

        return true;
    }


    /************************************************************
    PRIVATE FUNCTIONS
    ************************************************************/

    /**
     * Hash key components while retaining numeric zero identifiers.
     *
     * @param string|array $key
     * @return string
     */
    private static function createKey($key)
    {
        if (!is_array($key)) {
            $key = array($key);
        }

        return sha1(implode(':', array_filter($key, static function ($part) {
            return $part === 0 || $part === '0' || (bool) $part;
        })));
    }

    /**
     * Prep the data to be stored in the cache. Making this it's own
     * method so we can add to it if needed.
     * @param  array|object  $value Data to store in cache
     * @return string        Serialized string of values
     */
    private static function prepCacheData($value)
    {
        return serialize($value);
    }

    /**
     * Decode raw cache storage while retaining its original parser diagnostics.
     *
     * @param mixed $value Original read_file hook result.
     * @return mixed
     * @throws \Throwable When a native parser diagnostic or callback is rejected.
     */
    private static function serveCacheData($value)
    {
        $parserHook = \function_exists(__NAMESPACE__ . '\\unserialize');
        if (SerializedData::hasCallerHook(__METHOD__, 'unserialize', $parserHook)) {
            return unserialize($value);
        }
        if (!\is_string($value)) {
            return \unserialize($value === null ? '' : $value);
        }
        return SerializedData::decode($value, false);
    }

    /**
     * Verify writable, searchable cache directories before filesystem operations.
     *
     * @return bool
     */
    private static function checkPath()
    {
        $canCreatePath = static function ($path) {
            $separators = \DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/';
            $path = \rtrim($path, $separators);
            $parent = \realpath(\dirname($path));

            if ($parent === false) {
                return false;
            }

            $path = $parent . \DIRECTORY_SEPARATOR . \basename($path);

            if (\is_link($path)) {
                $target = \readlink($path);

                if ($target === false) {
                    return false;
                }

                $absolute = \substr($target, 0, 1) === '/'
                    || (\DIRECTORY_SEPARATOR === '\\' && \preg_match('~^(?:[A-Za-z]:)?[\\\\/]~', $target));
                $path = \rtrim($absolute ? $target : $parent . \DIRECTORY_SEPARATOR . $target, $separators);
                $parent = \realpath(\dirname($path));

                if ($parent === false) {
                    return false;
                }

                $path = $parent . \DIRECTORY_SEPARATOR . \basename($path);
            }

            // The held availability guard remains conservative pending native callback support.
            return !\file_exists($path) && !\is_link($path)
                && \is_dir($parent) && \is_writable($parent)
                && (\DIRECTORY_SEPARATOR === '\\' || \is_executable($parent));
        };

        // Add a trailing slash to the path if needed
        self::$cache_path = preg_replace("/(.+?)\/*$/", "\\1/", self::$cache_path);

        // If the generic cache folder doesn't exist, try to create it.
        if (!is_dir(self::$cache_path)) {
            if (!$canCreatePath(self::$cache_path) || !@mkdir(self::$cache_path, DIR_WRITE_MODE)) {
                ee()->load->library('logger');
                ee()->logger->developer('Low List: Write Cache enabled but could not create cache folder: ' . self::$cache_path);
                return false;
            }

            // Try to change the folder permissions to EE's default write mode.
            @chmod(self::$cache_path, DIR_WRITE_MODE);
        }

        // Make sure the generic cache folder is writable.
        if (!is_writable(self::$cache_path)
            || (\DIRECTORY_SEPARATOR === '/' && !\is_executable(self::$cache_path))) {
            ee()->load->library('logger');
            ee()->logger->developer('Low List: Write Cache enabled but cache path not writable: ' . self::$cache_path);
            return false;
        }

        // If the module-specific cache folder doesn't exist, try to create it.
        if (!is_dir(self::$module_cache_path)) {
            if (!$canCreatePath(self::$module_cache_path) || !@mkdir(self::$module_cache_path, DIR_WRITE_MODE)) {
                ee()->load->library('logger');
                ee()->logger->developer('Low List: Write Cache enabled but could not create module cache folder: ' . self::$module_cache_path);
                return false;
            }

            // Try to change the folder permissions to EE's default write mode.
            @chmod(self::$module_cache_path, DIR_WRITE_MODE);
        }

        // Make sure the module-specific cache folder is writable.
        if (!is_writable(self::$module_cache_path)
            || (\DIRECTORY_SEPARATOR === '/' && !\is_executable(self::$module_cache_path))) {
            // If the path is wrong we'll turn off caching
            ee()->load->library('logger');
            ee()->logger->developer('Low List: Write Cache enabled but module cache path not writable: ' . self::$module_cache_path);
            return false;
        }

        return true;
    }
}
