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
