<?php

error_reporting(E_ALL);
set_error_handler(static function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
}, E_ALL);

require_once __DIR__ . '/strict.php';
LowListDiagnostics::install();

require_once __DIR__ . '/Support/Environment.php';
require_once __DIR__ . '/Support/Url.php';
require_once __DIR__ . '/Support/Collaborators.php';
require_once __DIR__ . '/Support/FieldtypeCollaborators.php';
require_once __DIR__ . '/Support/AdapterCollaborators.php';
require_once __DIR__ . '/Support/SchemaForge.php';
require_once __DIR__ . '/Support/Encryption.php';
require_once __DIR__ . '/Support/NativeProbe.php';

define('BASEPATH', __DIR__);
define('PATH_THIRD', dirname(__DIR__) . '/');
define('APP_VER', '7.5.0');
define('REQ', 'PAGE');
define('BASE', 'https://admin.example.test/index.php?');
define('AMP', '&amp;');
define('SYSPATH', __DIR__ . '/Fixtures/');
define('APPPATH', __DIR__ . '/Fixtures/ee/legacy/');
$cachePath = tempnam(sys_get_temp_dir(), 'low-list-tests-');
unlink($cachePath);
define('PATH_CACHE', $cachePath . '/');
define('DIR_WRITE_MODE', 0700);
define('FILE_WRITE_MODE', 0600);

require_once PATH_THIRD . 'low_list/autoload.php';
require_once PATH_THIRD . 'low_list/pi.low_list.php';
require_once __DIR__ . '/Support/Fieldtype.php';
require_once __DIR__ . '/Support/TestCase.php';
