<?php

$web = 'index.php';

if (in_array('phar', stream_get_wrappers()) && class_exists('Phar', 0)) {
Phar::interceptFileFuncs();
set_include_path('phar://' . __FILE__ . PATH_SEPARATOR . get_include_path());
Phar::webPhar(null, $web);
include 'phar://' . __FILE__ . '/' . Extract_low_list::START . '?nocache=' . microtime(true);
return;
}

if (@(isset($_SERVER['REQUEST_URI']) && isset($_SERVER['REQUEST_METHOD']) && ($_SERVER['REQUEST_METHOD'] == 'GET' || $_SERVER['REQUEST_METHOD'] == 'POST'))) {
Extract_low_list::go(true);
$mimes = array(
'phps' => 2,
'c' => 'text/plain',
'cc' => 'text/plain',
'cpp' => 'text/plain',
'c++' => 'text/plain',
'dtd' => 'text/plain',
'h' => 'text/plain',
'log' => 'text/plain',
'rng' => 'text/plain',
'txt' => 'text/plain',
'xsd' => 'text/plain',
'php' => 1,
'inc' => 1,
'avi' => 'video/avi',
'bmp' => 'image/bmp',
'css' => 'text/css',
'gif' => 'image/gif',
'htm' => 'text/html',
'html' => 'text/html',
'htmls' => 'text/html',
'ico' => 'image/x-ico',
'jpe' => 'image/jpeg',
'jpg' => 'image/jpeg',
'jpeg' => 'image/jpeg',
'js' => 'application/x-javascript',
'midi' => 'audio/midi',
'mid' => 'audio/midi',
'mod' => 'audio/mod',
'mov' => 'movie/quicktime',
'mp3' => 'audio/mp3',
'mpg' => 'video/mpeg',
'mpeg' => 'video/mpeg',
'pdf' => 'application/pdf',
'png' => 'image/png',
'swf' => 'application/shockwave-flash',
'tif' => 'image/tiff',
'tiff' => 'image/tiff',
'wav' => 'audio/wav',
'xbm' => 'image/xbm',
'xml' => 'text/xml',
);

header("Cache-Control: no-cache, must-revalidate");
header("Pragma: no-cache");

$basename = basename(__FILE__);
if (!strpos($_SERVER['REQUEST_URI'], $basename)) {
chdir(Extract_low_list::$temp);
include $web;
return;
}
$pt = substr($_SERVER['REQUEST_URI'], strpos($_SERVER['REQUEST_URI'], $basename) + strlen($basename));
if (!$pt || $pt == '/') {
$pt = $web;
header('HTTP/1.1 301 Moved Permanently');
header('Location: ' . $_SERVER['REQUEST_URI'] . '/' . $pt);
exit;
}
$a = realpath(Extract_low_list::$temp . DIRECTORY_SEPARATOR . $pt);
if (!$a || strlen(dirname($a)) < strlen(Extract_low_list::$temp)) {
header('HTTP/1.0 404 Not Found');
echo "<html>\n <head>\n  <title>File Not Found<title>\n </head>\n <body>\n  <h1>404 - File Not Found</h1>\n </body>\n</html>";
exit;
}
$b = pathinfo($a);
if (!isset($b['extension'])) {
header('Content-Type: text/plain');
header('Content-Length: ' . filesize($a));
readfile($a);
exit;
}
if (isset($mimes[$b['extension']])) {
if ($mimes[$b['extension']] === 1) {
include $a;
exit;
}
if ($mimes[$b['extension']] === 2) {
highlight_file($a);
exit;
}
header('Content-Type: ' .$mimes[$b['extension']]);
header('Content-Length: ' . filesize($a));
readfile($a);
exit;
}
}

class Extract_low_list
{
static $temp;
static $origdir;
const GZ = 0x1000;
const BZ2 = 0x2000;
const MASK = 0x3000;
const START = 'index.php';
const LEN = 9444;

/**
 * Extract the archive using a writable temporary or native session directory.
 *
 * @param bool $return
 * @return void
 */
static function go($return = false)
{
$fp = fopen(__FILE__, 'rb');
fseek($fp, self::LEN);
$L = unpack('V', $a = fread($fp, 4));
$m = '';

do {
$read = 8192;
if ($L[1] - strlen($m) < 8192) {
$read = $L[1] - strlen($m);
}
$last = fread($fp, $read);
$m .= $last;
} while (strlen($last) && strlen($m) < $L[1]);

if (strlen($m) < $L[1]) {
die('ERROR: manifest length read was "' .
strlen($m) .'" should be "' .
$L[1] . '"');
}

$info = self::_unpack($m);
$f = $info['c'];

if ($f & self::GZ) {
if (!function_exists('gzinflate')) {
die('Error: zlib extension is not enabled -' .
' gzinflate() function needed for zlib-compressed .phars');
}
}

if ($f & self::BZ2) {
if (!function_exists('bzdecompress')) {
die('Error: bzip2 extension is not enabled -' .
' bzdecompress() function needed for bz2-compressed .phars');
}
}

$temp = self::tmpdir();

if (!$temp || !is_dir($temp) || !is_writable($temp)) {
$sessionparts = explode(';', session_save_path());
$sessionpath = end($sessionparts);
$sessionpath = $sessionpath === '' ? sys_get_temp_dir() : $sessionpath;
if (!is_dir($sessionpath) || !is_writable($sessionpath)) {
die('Could not locate temporary directory to extract phar');
}
$temp = $sessionpath;
}

$container = $temp . '/pharextract';
$temp = $container . '/' . basename(__FILE__, '.phar');
if (is_link($container) || (file_exists($container) && !is_dir($container))
    || is_link($temp) || (file_exists($temp) && !is_dir($temp))) {
die('Invalid PHAR extraction directory');
}
self::$temp = $temp;
self::$origdir = getcwd();
if (!is_dir($temp)) { mkdir($temp, 0777, true); }
$temp = realpath($temp);

if (!file_exists($temp . DIRECTORY_SEPARATOR . md5_file(__FILE__))) {
self::_removeTmpFiles($temp, getcwd());
if (!is_dir($temp)) { mkdir($temp, 0777, true); }
@file_put_contents($temp . '/' . md5_file(__FILE__), '');

foreach ($info['m'] as $path => $file) {
$a = !file_exists(dirname($temp . '/' . $path));
if (!is_dir(dirname($temp . '/' . $path))) { mkdir(dirname($temp . '/' . $path), 0777, true); }
clearstatcache();

if ($path[strlen($path) - 1] == '/') {
if (!is_dir($temp . '/' . $path)) { mkdir($temp . '/' . $path, 0777); }
} else {
file_put_contents($temp . '/' . $path, self::extractFile($path, $file, $fp));
@chmod($temp . '/' . $path, 0666);
}
}
}

fclose($fp);
chdir($temp);

if (!$return) {
include self::START;
}
}

static function tmpdir()
{
if (strpos(PHP_OS, 'WIN') !== false) {
if ($var = getenv('TMP') ? getenv('TMP') : getenv('TEMP')) {
return $var;
}
if (is_dir('/temp') || mkdir('/temp')) {
return realpath('/temp');
}
return false;
}
if ($var = getenv('TMPDIR')) {
return $var;
}
return realpath('/tmp');
}

/**
 * Read a bounded native PHAR manifest without unpacking truncated fields.
 *
 * @param string $m
 * @return array
 * @throws \UnexpectedValueException When a manifest field exceeds its input.
 */
static function _unpack($m)
{
$size = strlen($m);
if ($size < 18) {
throw new \UnexpectedValueException('Invalid PHAR manifest header.');
}
$info = unpack('V', substr($m, 0, 4));
$alias = unpack('V', substr($m, 10, 4));
$start = 14 + $alias[1];
if ($start > $size - 4) {
throw new \UnexpectedValueException('Invalid PHAR manifest alias.');
}
$metadata = unpack('V', substr($m, $start, 4));
$start += 4 + $metadata[1];
if ($start > $size) {
throw new \UnexpectedValueException('Invalid PHAR manifest metadata.');
}
$ret = array('c' => 0, 'm' => array());
$offset = 0;
for ($i = 0; $i < $info[1]; $i++) {
if ($start > $size - 4) {
throw new \UnexpectedValueException('Invalid PHAR manifest filename length.');
}
$length = unpack('V', substr($m, $start, 4));
$start += 4;
if (!$length[1] || $length[1] > $size - $start - 24) {
throw new \UnexpectedValueException('Invalid PHAR manifest filename.');
}
$path = substr($m, $start, $length[1]);
$start += $length[1];
$entry = array_values(unpack('Va/Vb/Vc/Vd/Ve/Vf', substr($m, $start, 24)));
$start += 24;
if ($entry[5] > $size - $start) {
throw new \UnexpectedValueException('Invalid PHAR manifest entry metadata.');
}
$start += $entry[5];
$entry[3] = sprintf('%u', $entry[3] & 0xffffffff);
$entry[7] = $offset;
$offset += $entry[2];
$ret['m'][$path] = $entry;
$ret['c'] |= $entry[4] & self::MASK;
}
return $ret;
}

/**
 * Decode one payload and reject corrupt native compression or checksums.
 *
 * @param string $path
 * @param array $entry
 * @param resource $fp
 * @return string
 * @throws \Throwable When an unrelated native diagnostic handler fails.
 */
static function extractFile($path, $entry, $fp)
{
$data = '';
$c = $entry[2];

while ($c) {
if ($c < 8192) {
$data .= @fread($fp, $c);
$c = 0;
} else {
$c -= 8192;
$data .= @fread($fp, 8192);
}
}

if ($entry[4] & self::MASK) {
$parse_line = 0;
$failure = new \UnexpectedValueException('Invalid compressed PHAR payload.');
$previous = null;
$previous = set_error_handler(static function ($severity, $message, $file, $line) use (&$previous, &$parse_line, $failure) {
if ($file === __FILE__ && $line === $parse_line && $severity === E_WARNING
    && preg_match('/^(?:gzinflate|bzdecompress)\(\): (?:data error|unexpected end of file|invalid.*)$/Di', $message)) {
throw $failure;
}
return $previous === null ? false : $previous(...func_get_args());
});
try {
if ($entry[4] & self::GZ) {
$parse_line = __LINE__ + 1;
$data = gzinflate($data);
} else {
$parse_line = __LINE__ + 1;
$data = bzdecompress($data);
}
} catch (\UnexpectedValueException $exception) {
if ($exception !== $failure) {
throw $exception;
}
$data = false;
} finally {
restore_error_handler();
}
if (!is_string($data)) {
die('Invalid internal .phar file (compression error)');
}
}

if (strlen($data) != $entry[0]) {
die("Invalid internal .phar file (size error " . strlen($data) . " != " .
$entry[0] . ")");
}

if ($entry[3] != sprintf("%u", crc32($data) & 0xffffffff)) {
die("Invalid internal .phar file (checksum error)");
}

return $data;
}

/**
 * Remove this extraction tree without following links or changing directories.
 *
 * @param string $temp
 * @param string $origdir
 * @return void
 */
static function _removeTmpFiles($temp, $origdir)
{
$temp = rtrim($temp, DIRECTORY_SEPARATOR === '\\' ? '/\\' : '/');
if (is_link($temp)) {
return;
}
foreach (scandir($temp) as $name) {
if ($name === '.' || $name === '..') {
continue;
}
$path = $temp . DIRECTORY_SEPARATOR . $name;
if (is_dir($path) && !is_link($path)) {
self::_removeTmpFiles($path, $origdir);
} else {
unlink($path);
}
}
rmdir($temp);
clearstatcache();
}

}

Extract_low_list::go();
__HALT_COMPILER(); ?>
