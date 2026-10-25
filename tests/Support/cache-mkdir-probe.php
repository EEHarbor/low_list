<?php

namespace {
    require_once dirname(__DIR__) . '/strict.php';
    \LowListDiagnostics::install();

    $mode = $argv[1];
    $context = $argv[2];
    $archive = isset($argv[3]) ? $argv[3] : dirname(__DIR__, 2) . '/low_list/low_list.phar';
    $GLOBALS['cache_mkdir_mode'] = $mode;
    $GLOBALS['cache_mkdir_reporting'] = array();
    $GLOBALS['cache_mkdir_arguments'] = array();
    $GLOBALS['cache_mkdir_logs'] = 0;
}

namespace LowList\FluxCapacitor\Conduit {
    /**
     * Observe the original namespace hook without changing the filesystem.
     *
     * @param string $path Configured cache directory.
     * @param int $mode Original directory permissions.
     * @return bool The owned clean failure result.
     */
    function mkdir($path, $mode)
    {
        $GLOBALS['cache_mkdir_reporting'][] = \error_reporting();
        $GLOBALS['cache_mkdir_arguments'][] = $path === \PATH_CACHE && $mode === \DIR_WRITE_MODE;
        if ($GLOBALS['cache_mkdir_mode'] === 'caught') {
            try {
                @\trigger_error('Owned caught cache mkdir callback diagnostic.', \E_USER_DEPRECATED);
            } catch (\ErrorException $error) {
            }
        }

        return false;
    }
}

namespace {
    final class CacheMkdirServices
    {
        /**
         * Accept only the logger used by the actual cache failure path.
         *
         * @param string $name Requested library.
         * @return void
         * @throws LogicException When an unrelated service is requested.
         */
        public function library($name)
        {
            if ($name !== 'logger') {
                throw new \LogicException('Unexpected cache library: ' . $name);
            }
        }

        /**
         * Count the original developer-log fallback.
         *
         * @param string $message Cache failure explanation.
         * @return void
         */
        public function developer($message)
        {
            $GLOBALS['cache_mkdir_logs']++;
        }
    }

    $services = new CacheMkdirServices();
    $GLOBALS['cache_mkdir_app'] = (object) array('load' => $services, 'logger' => $services);

    /**
     * Return the owned services for the real cache API.
     *
     * @return object
     */
    function ee()
    {
        return $GLOBALS['cache_mkdir_app'];
    }

    $root = sys_get_temp_dir() . '/mkdir-scope-' . bin2hex(random_bytes(8));
    mkdir($root, 0700);
    define('PATH_CACHE', $root . '/absent/');
    define('DIR_WRITE_MODE', 0700);
    define('FILE_WRITE_MODE', 0600);
    require 'phar://' . $archive . '/FluxCapacitor/Conduit/PersistentCache.php';
    $class = new ReflectionClass('LowList\FluxCapacitor\Conduit\PersistentCache');
    if ($context === 'module') {
        foreach (array('cache_path' => $root . '/', 'module_cache_path' => PATH_CACHE) as $name => $value) {
            $property = $class->getProperty($name);
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, $value);
        }
    }
    try {
        $result = \LowList\FluxCapacitor\Conduit\PersistentCache::set('owned', 7);
    } finally {
        rmdir($root);
    }
    echo json_encode(array('return' => $result, 'reporting' => $GLOBALS['cache_mkdir_reporting'],
        'arguments' => $GLOBALS['cache_mkdir_arguments'], 'logs' => $GLOBALS['cache_mkdir_logs']));
}
