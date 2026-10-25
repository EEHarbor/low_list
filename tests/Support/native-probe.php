<?php

error_reporting(E_ALL);
set_error_handler(static function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
}, E_ALL);
ini_set('display_errors', 'stderr');

require_once dirname(__DIR__) . '/strict.php';
LowListDiagnostics::install();

if ($argv[1] === 'caught-diagnostic' || $argv[1] === 'caught-diagnostic-exit-zero') {
    if ($argv[1] === 'caught-diagnostic-exit-zero') {
        $GLOBALS['low_list_control_exit'] = new class {
            /**
             * Override only this owned negative control's exit status.
             *
             * @return void
             */
            public function __destruct()
            {
                exit(0);
            }
        };
    }
    try {
        @trigger_error('low-list-caught-native', E_USER_DEPRECATED);
    } catch (ErrorException $error) {
        echo 'caught';
    }
    exit(0);
}

if ($argv[1] === 'diagnostic') {
    @trigger_error('suppressed diagnostic probe', E_USER_DEPRECATED);
    exit(1);
}
if ($argv[1] === 'stall') {
    echo "STALL_READY\n";
    fwrite(STDERR, "STALL_STDERR\n");
    while (true) {
        usleep(100000);
    }
}
if ($argv[1] === 'validation-abnormal-exit') {
    echo 'Invalid internal .phar file (checksum error)';
    exit(23);
}

$root = dirname(__DIR__, 2);
if ($argv[1] === 'contract-negative') {
    foreach (array('Environment', 'Url', 'Collaborators', 'FieldtypeCollaborators', 'AdapterCollaborators', 'SchemaForge', 'Encryption') as $helper) {
        require __DIR__ . '/' . $helper . '.php';
    }
    define('BASEPATH', __DIR__);
    define('PATH_THIRD', $root . '/');
    define('APP_VER', '7.5.0');
    define('REQ', 'PAGE');
    define('BASE', 'https://admin.example.test/index.php?');
    define('AMP', '&amp;');
    define('SYSPATH', dirname(__DIR__) . '/Fixtures/');
    define('APPPATH', SYSPATH . 'ee/legacy/');
    define('PATH_CACHE', sys_get_temp_dir() . '/low-list-contract-' . bin2hex(random_bytes(8)) . '/');
    define('DIR_WRITE_MODE', 0700);
    define('FILE_WRITE_MODE', 0600);
    require $root . '/low_list/autoload.php';
    require $root . '/low_list/pi.low_list.php';
    $GLOBALS['low_list_ee'] = new \LowListTests\Environment();
    mkdir(PATH_CACHE, DIR_WRITE_MODE);
    $result = array();
    try {
        if ($argv[2] === 'read-directory') {
            read_file(PATH_CACHE);
        }
        if ($argv[2] === 'write-directory') {
            write_file(PATH_CACHE, 'data');
        }
        if ($argv[2] === 'settings-arrayaccess') {
            class LowListOwnedArrayAccess extends ArrayObject
            {
                /**
                 * Emit an owned callback fault without accepting a production diagnostic.
                 *
                 * @param mixed $key
                 * @return mixed
                 * @throws ErrorException
                 */
                #[\ReturnTypeWillChange]
                public function offsetGet($key)
                {
                    @trigger_error('owned ArrayAccess callback diagnostic', E_USER_WARNING);
                }
            }
            ee()->db->rows = array(array('settings' => base64_encode(serialize(new LowListOwnedArrayAccess()))));
            (new \LowList\FluxCapacitor\Conduit\GlobalFieldSettings())->getSetting('missing');
        }
        if (strpos($argv[2], 'serialized-') === 0) {
            class LowListSerializationCallback
            {
                /**
                 * Emit an owned negative callback during native hydration.
                 *
                 * @return void
                 */
                public function __wakeup()
                {
                    $ownedContextMarker = 'retained';
                    if ($GLOBALS['argv'][2] === 'serialized-malformed-exception') {
                        throw new RuntimeException('owned deferred callback exception');
                    }
                    if ($GLOBALS['argv'][2] === 'serialized-parser-callback') {
                        unserialize('nested malformed callback');
                    }
                    @trigger_error('owned serialized callback diagnostic', E_USER_WARNING);
                }
            }
            $wire = serialize(new LowListSerializationCallback());
            if (strpos($argv[2], 'serialized-malformed-') === 0) {
                $wire = 'a:2:{i:0;' . $wire . 'i:1;s:9:"bad";}';
            }
            if ($argv[2] === 'serialized-malformed-escaped') {
                $wire = 'a:3:{i:0;S:1:"\\41";i:1;' . serialize(new LowListSerializationCallback()) . 'i:2;s:9:"bad";}';
            }
            if ($argv[2] === 'serialized-malformed-negative-c') {
                $wire = 'a:3:{i:0;S:1:"\\41";i:1;' . serialize(new LowListSerializationCallback()) . 'i:2;C:8:"stdClass":-1:{}}';
            }
            if ($argv[2] === 'serialized-context') {
                set_error_handler(static function ($severity, $message, $file, $line) use (&$result) {
                    $arguments = func_get_args();
                    $result['handler_arguments'] = count($arguments);
                    $result['handler_context'] = isset($arguments[4]['ownedContextMarker']) ? $arguments[4]['ownedContextMarker'] : null;
                    LowListDiagnostics::handle($severity, $message, $file, $line);
                });
            }
            \LowList\FluxCapacitor\Conduit\SerializedData::decode($wire);
        }
        if ($argv[2] === 'null-index') {
            $result['value'] = (new \LowListTests\Input())->post(null);
        }
    } catch (Throwable $error) {
        $result['class'] = get_class($error);
        $result['message'] = $error->getMessage();
    } finally {
        $result['writes'] = array_values(array_filter(ee()->db->calls, static function ($call) {
            return in_array($call[0], array('insert', 'update', 'delete'), true);
        }));
        rmdir(PATH_CACHE);
    }
    echo json_encode($result, JSON_THROW_ON_ERROR);
    exit(isset($result['class']) ? 23 : 0);
}

if ($argv[1] === 'cache-missing-parent') {
    require __DIR__ . '/Environment.php';
    $GLOBALS['low_list_ee'] = new \LowListTests\Environment();
    $owned = sys_get_temp_dir() . '/low-list-cache-parent-' . bin2hex(random_bytes(8));
    mkdir($owned, 0700);
    define('PATH_CACHE', $owned . '/missing/');
    define('DIR_WRITE_MODE', 0700);
    define('FILE_WRITE_MODE', 0600);
    require 'phar://' . $root . '/low_list/low_list.phar/FluxCapacitor/Conduit/StaticCache.php';
    require 'phar://' . $root . '/low_list/low_list.phar/FluxCapacitor/Conduit/PersistentCache.php';
    try {
        chmod($owned, 0500);
        clearstatcache();
        if (is_writable($owned)) {
            throw new RuntimeException('The owned missing-parent permission guard is unavailable.');
        }
        $value = \LowList\FluxCapacitor\Conduit\PersistentCache::set('entry', 'value');
        echo json_encode(array('value' => $value, 'missing' => !file_exists(PATH_CACHE),
            'messages' => ee()->logger->messages), JSON_THROW_ON_ERROR);
    } finally {
        chmod($owned, 0700);
        rmdir($owned);
    }
    exit(0);
}
if ($argv[1] === 'phar-direct-cleanup') {
    $owned = sys_get_temp_dir() . '/low-list-cleanup-link-' . bin2hex(random_bytes(8));
    mkdir($owned, 0700);
    $original = getcwd();
    $results = array();
    require $root . '/low_list/low_list.phar';
    try {
        foreach (array('', '/', '//') as $suffix) {
            foreach (array(false, true) as $dangling) {
                $outside = $owned . '/outside';
                if (!$dangling) {
                    mkdir($outside, 0700);
                    file_put_contents($outside . '/.sentinel', 'hidden');
                    file_put_contents($outside . '/sentinel', 'ordinary');
                }
                symlink($outside, $owned . '/link');
                try {
                    Extract_low_list::_removeTmpFiles($owned . '/link' . $suffix, $original);
                    $results[] = array('suffix' => $suffix, 'dangling' => $dangling,
                        'outside' => $dangling ? !file_exists($outside) : is_dir($outside),
                        'hidden' => $dangling ? null : file_get_contents($outside . '/.sentinel'),
                        'ordinary' => $dangling ? null : file_get_contents($outside . '/sentinel'),
                        'link' => is_link($owned . '/link'), 'cwd' => getcwd() === $original);
                } finally {
                    if (is_link($owned . '/link')) {
                        unlink($owned . '/link');
                    }
                    foreach (array('/.sentinel', '/sentinel') as $file) {
                        if (is_file($outside . $file)) {
                            unlink($outside . $file);
                        }
                    }
                    if (is_dir($outside)) {
                        rmdir($outside);
                    }
                }
            }
        }
        if (DIRECTORY_SEPARATOR === '/') {
            mkdir($owned . '/plain');
            file_put_contents($owned . '/plain/.sentinel', 'outside');
            mkdir($owned . '/plain\\');
            file_put_contents($owned . '/plain\\/.sentinel', 'owned');
            Extract_low_list::_removeTmpFiles($owned . '/plain\\/', $original);
            $results[] = array('backslash_outside' => file_get_contents($owned . '/plain/.sentinel'),
                'owned_removed' => !file_exists($owned . '/plain\\'), 'cwd' => getcwd() === $original);
            unlink($owned . '/plain/.sentinel');
            rmdir($owned . '/plain');
        }
        echo json_encode($results, JSON_THROW_ON_ERROR);
    } finally {
        rmdir($owned);
    }
    exit(0);
}
if ($argv[1] === 'phar-root') {
    require __DIR__ . '/phar-root-probe.php';
    \LowListTests\PharRootProbe::run($root, $argv[2]);
    exit(0);
}
if ($argv[1] === 'phar-session') {
    require __DIR__ . '/phar-session-probe.php';
    \LowListTests\PharSessionProbe::run($root, $argv[2]);
    exit(0);
}
if ($argv[1] === 'bootstrap' || $argv[1] === 'fieldtype-loading') {
    require __DIR__ . '/loading-probe.php';
    echo json_encode(\LowListTests\LoadingProbe::run($root, $argv[1], $argv[2]), JSON_UNESCAPED_SLASHES);
    exit(0);
}
if ($argv[1] === 'controller-loading') {
    require __DIR__ . '/controller-loading-probe.php';
    echo json_encode(\LowListTests\ControllerLoadingProbe::run($root, $argv[2]), JSON_UNESCAPED_SLASHES);
    exit(0);
}
if ($argv[1] === 'control-panel') {
    require __DIR__ . '/control-panel-probe.php';
    echo json_encode(\LowListTests\ControlPanelProbe::run($root, $argv[2]), JSON_UNESCAPED_SLASHES);
    exit(0);
}
if ($argv[1] === 'fieldtype') {
    require __DIR__ . '/fieldtype-probe.php';
    echo json_encode(\LowListTests\FieldtypeProbe::run($root, $argv[2]), JSON_UNESCAPED_SLASHES);
    exit(0);
}
if ($argv[1] === 'legacy-bridge') {
    require __DIR__ . '/legacy-bridge-probe.php';
    echo json_encode(\LowListTests\LegacyBridgeProbe::run($root, $argv[2]), JSON_UNESCAPED_SLASHES);
    exit(0);
}
if ($argv[1] === 'navigation') {
    require __DIR__ . '/navigation-probe.php';
    echo json_encode(\LowListTests\NavigationProbe::run($root, $argv[2]), JSON_UNESCAPED_SLASHES);
    exit(0);
}
if ($argv[1] === 'direct') {
    require $root . '/low_list/pi.low_list.php';
    exit(1);
}
require __DIR__ . '/Environment.php';
$GLOBALS['low_list_ee'] = new \LowListTests\Environment();
define('BASEPATH', __DIR__);
define('PATH_THIRD', $argv[1] === 'loader-missing-archive' ? sys_get_temp_dir() . '/absent-install/' : $root . '/');
define('APP_VER', isset($argv[3]) ? $argv[3] : '7.5.0');
define('REQ', 'PAGE');
define('SYSPATH', dirname(__DIR__) . '/Fixtures/');
define('APPPATH', SYSPATH . 'ee/legacy/');
define('PATH_CACHE', sys_get_temp_dir() . '/low-list-native-' . getmypid() . '/');
require $root . '/low_list/autoload.php';

$target = $argv[2];
if ($argv[1] === 'loader-fallback-context') {
    $owned = sys_get_temp_dir() . '/low-list-loader-' . bin2hex(random_bytes(8));
    mkdir($owned, 0700);
    $temporary = $owned . '/temporary';
    $sessions = $owned . '/sessions';
    mkdir($temporary, 0700);
    mkdir($sessions, 0700);
    session_save_path('2;0600;' . $sessions);
    $original = getcwd();
    try {
        if ($target === 'session') {
            chmod($temporary, 0500);
        }
        putenv('TMPDIR=' . $temporary);
        stream_wrapper_unregister('phar');
        $loaded = class_exists('LowList\\FluxCapacitor\\Conduit\\StaticCache');
        $cwd = getcwd() === $original;
        $expected = ($target === 'session' ? $sessions : $temporary) . '/pharextract/low_list';
        $source = (new ReflectionClass('LowList\\FluxCapacitor\\Conduit\\StaticCache'))->getFileName();
        $missing = false;
        try {
            class_exists('LowList\\FluxCapacitor\\Missing');
        } catch (Exception $error) {
            $missing = $error->getMessage() === 'Class at location ' . $expected . '/FluxCapacitor/Missing.php not found.';
        }
        echo json_encode(array('loaded' => $loaded, 'cwd' => $cwd, 'missing_cwd' => getcwd() === $original,
            'source' => $source === $expected . '/FluxCapacitor/Conduit/StaticCache.php', 'missing' => $missing), JSON_THROW_ON_ERROR);
    } finally {
        chmod($temporary, 0700);
        chdir($original);
    }
    exit(0);
}
if (strpos($argv[1], 'loader-') === 0) {
    if ($argv[1] === 'loader-opcache') {
        if (function_exists('opcache_get_configuration')) {
            $configuration = opcache_get_configuration();
            if ($configuration['directives']['opcache.validate_permission'] !== true) {
                throw new RuntimeException('The child opcache configuration was not inherited.');
            }
        }
        if (!class_exists('LowList\\FluxCapacitor\\Conduit\\StaticCache')) {
            throw new RuntimeException('The original loader did not load an existing class.');
        }
        echo 'OK';
        exit(0);
    }
    $expected = $argv[1] === 'loader-missing-archive'
        ? 'Add-on PHAR file at location ' . PATH_THIRD . 'low_list/low_list.phar not found.'
        : 'Class at location phar://' . PATH_THIRD . 'low_list/low_list.phar/FluxCapacitor/Missing.php not found.';
    try {
        class_exists('LowList\\FluxCapacitor\\Missing');
        throw new RuntimeException('The missing loader resource was not rejected.');
    } catch (Exception $exception) {
        if ($exception->getMessage() !== $expected) {
            throw $exception;
        }
    }
    echo 'OK';
    exit(0);
}
if ($argv[1] === 'stub-manifest') {
    require $root . '/low_list/low_list.phar';
    $source = fopen($root . '/low_list/low_list.phar', 'rb');
    fseek($source, Extract_low_list::LEN);
    $length = unpack('V', fread($source, 4));
    $manifest = fread($source, $length[1]);
    fclose($source);
    try {
        Extract_low_list::_unpack($target === 'empty' ? '' : substr($manifest, 0, 18));
    } catch (ErrorException $exception) {
        throw $exception;
    } catch (Exception $exception) {
        if (stripos($exception->getMessage(), 'manifest') === false) {
            throw $exception;
        }
        echo 'REJECTED';
        exit(0);
    }
    echo 'UNEXPECTED_RETURN';
    exit(1);
}
if ($argv[1] === 'stub-extract') {
    require $root . '/low_list/low_list.phar';
    $contents = 'payload';
    $encoded = $contents;
    $flags = 0;
    $size = strlen($contents);
    $checksum = sprintf('%u', crc32($contents));
    if ($target === 'size') {
        $size++;
    }
    if ($target === 'checksum') {
        $checksum = sprintf('%u', crc32($contents) ^ 1);
    }
    if ($target === 'gzip') {
        $flags = Extract_low_list::GZ;
        $encoded = 'invalid-gzip-payload';
    }
    if ($target === 'bzip2') {
        $flags = Extract_low_list::BZ2;
        $encoded = 'invalid-bzip2-payload';
    }
    $stream = fopen('php://temp', 'w+b');
    fwrite($stream, $encoded);
    rewind($stream);
    Extract_low_list::extractFile('fixture.bin', array($size, 0, strlen($encoded), $checksum, $flags), $stream);
    echo 'UNEXPECTED_RETURN';
    exit(1);
}
if ($argv[1] === 'fallback') {
    stream_wrapper_unregister('phar');
}
if ($argv[1] === 'archive' || $argv[1] === 'bridge') {
    require 'phar://' . $root . '/low_list/low_list.phar/' . $target;
} else {
    require $root . '/' . $target;
}
if ($argv[1] === 'bridge') {
    $flux = new \LowList\FluxCapacitor\FluxCapacitor();
    $major = substr(APP_VER, 0, 1);
    $expected = '\\LowList\\FluxCapacitor\\Bridge\\EE' . (in_array($major, array('2', '3', '4', '5'), true) ? $major : '6');
    if (!is_a($flux, $expected) || $flux->getEEVersion() !== $major) {
        throw new RuntimeException('Wrong native EE bridge selected.');
    }
}
echo 'OK';
