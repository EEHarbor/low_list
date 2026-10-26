<?php

if ($argv[1] === 'replace') {
    $path = ini_get('error_log');
    rename($path, $path . '.moved');
    file_put_contents($path, '');
    chmod($path, 0600);
    exit(0);
}

ini_set('display_errors', 'stdout');
ini_set('html_errors', $argv[1] === 'html' ? '1' : '0');
set_error_handler(static function () { return false; });
file_get_contents(__DIR__ . '/owned-absent-engine-input');
restore_error_handler();
