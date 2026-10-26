<?php

final class LowListDiagnostics
{
    private static $events = array();
    private static $native = array();
    private static $indexStream;
    private static $indexSize = 0;

    /**
     * Retain diagnostics before application code can catch their exceptions.
     *
     * @param int $severity
     * @param string $message
     * @param string $file
     * @param int $line
     * @return void
     * @throws ErrorException
     */
    public static function handle($severity, $message, $file, $line)
    {
        $record = array('pid' => getmypid(), 'sequence' => count(self::$events) + 1,
            'severity' => $severity, 'message_base64' => base64_encode($message),
            'file_base64' => base64_encode($file), 'line' => $line);
        self::$events[] = $record;
        $payload = "\nLOW_LIST_DIAGNOSTIC " . json_encode($record, JSON_THROW_ON_ERROR) . "\n";
        try {
            $emitted = is_resource(STDERR) && fwrite(STDERR, $payload) === strlen($payload) && fflush(STDERR);
        } catch (Throwable $failure) {
            $emitted = false;
        }
        if (!$emitted) {
            // The checked owner also rejects this private engine log after shutdown.
            error_log($payload);
            exit(70);
        }
        throw new ErrorException($message, 0, $severity, $file, $line);
    }

    /**
     * Restore the strict process-local handler without clearing its ledger.
     *
     * @return void
     */
    public static function install()
    {
        error_reporting(-1);
        set_error_handler(array(self::class, 'handle'), E_ALL);
    }

    /**
     * Count retained callbacks without exposing mutable ledger state.
     *
     * @return int
     */
    public static function count()
    {
        return count(self::$events);
    }

    /**
     * Prevent caught callbacks from yielding a successful terminal status.
     *
     * @return void
     */
    public static function finish()
    {
        if (self::$events) {
            exit(2);
        }
    }

    /**
     * Flush the complete planned native index before starting another child.
     *
     * @param array $command
     * @param array $arguments
     * @return int
     * @throws RuntimeException When the reserved index cannot be persisted safely.
     */
    public static function planNative(array $command, array $arguments)
    {
        $directory = getenv('LOW_LIST_COMPAT_RUN');
        if (!$directory || realpath($directory) !== $directory || !is_dir($directory)) {
            throw new RuntimeException('Native captures require the checked launcher report directory.');
        }
        $path = $directory . '/native-index.json';
        if (self::$indexStream === null) {
            self::$indexStream = fopen($path, 'x+b');
        }
        self::checkIndex($path);
        $number = count(self::$native) + 1;
        self::$native[] = array('index' => $number, 'command' => $command, 'arguments' => $arguments);
        $payload = json_encode(self::$native, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        if (!ftruncate(self::$indexStream, 0) || fseek(self::$indexStream, 0) !== 0
            || fwrite(self::$indexStream, $payload) !== strlen($payload) || !fflush(self::$indexStream)) {
            throw new RuntimeException('Cannot flush the native capture index.');
        }
        self::$indexSize = strlen($payload);
        self::checkIndex($path);
        return $number;
    }

    /**
     * Refuse replaced names, aliases or foreign data before modifying the index.
     *
     * @param string $path
     * @return void
     * @throws RuntimeException When the original reserved file differs.
     */
    private static function checkIndex($path)
    {
        clearstatcache(true, $path);
        $opened = fstat(self::$indexStream);
        $named = lstat($path);
        if (($opened['mode'] & 0170000) !== 0100000 || ($named['mode'] & 0170000) !== 0100000
            || $opened['dev'] !== $named['dev'] || $opened['ino'] !== $named['ino']
            || $opened['nlink'] !== 1 || $named['nlink'] !== 1
            || $opened['size'] !== self::$indexSize || $named['size'] !== self::$indexSize
            || $opened['uid'] !== $named['uid'] || (function_exists('posix_geteuid') && $opened['uid'] !== posix_geteuid())) {
            throw new RuntimeException('Native index ownership changed.');
        }
    }

    /**
     * Preserve actual child bytes before the probe interprets its outcome.
     *
     * @param int $number
     * @param array $record
     * @return void
     * @throws RuntimeException When a fresh capture cannot be retained.
     */
    public static function captureNative($number, array $record)
    {
        $path = getenv('LOW_LIST_COMPAT_RUN') . '/native-' . sprintf('%04d', $number) . '.json';
        $stream = fopen($path, 'x');
        $payload = json_encode($record, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        if (fwrite($stream, $payload) !== strlen($payload) || !fflush($stream)) {
            throw new RuntimeException('Cannot retain the native capture.');
        }
        fclose($stream);
    }
}

$lowListEngine = getenv('LOW_LIST_ENGINE_LOG');
$lowListCaptureRoot = getenv('LOW_LIST_COMPAT_RUN');
$lowListEngineStat = $lowListEngine && file_exists($lowListEngine) ? lstat($lowListEngine) : false;
if (!$lowListEngine || !$lowListCaptureRoot || dirname($lowListEngine) !== $lowListCaptureRoot
    || realpath($lowListCaptureRoot) !== $lowListCaptureRoot || !$lowListEngineStat
    || ($lowListEngineStat['mode'] & 0177777) !== 0100600 || $lowListEngineStat['nlink'] !== 1
    || $lowListEngineStat['uid'] !== posix_geteuid() || ini_get('log_errors') !== '1'
    || ini_get('error_log') !== $lowListEngine) {
    fwrite(STDERR, "LOW_LIST_ENGINE_CONFIGURATION_REFUSED\n");
    exit(70);
}

$lowListBoot = array('pid' => getmypid(), 'binary' => PHP_BINARY, 'php' => PHP_VERSION,
    'reporting' => error_reporting(), 'display_errors' => ini_get('display_errors'),
    'display_startup_errors' => ini_get('display_startup_errors'),
    'log_errors' => ini_get('log_errors'), 'error_log' => ini_get('error_log'));
$lowListBootPayload = "LOW_LIST_BOOT " . json_encode($lowListBoot, JSON_THROW_ON_ERROR) . "\n";
if (fwrite(STDERR, $lowListBootPayload) !== strlen($lowListBootPayload) || !fflush(STDERR)) {
    exit(70);
}
unset($lowListBoot, $lowListBootPayload, $lowListEngine, $lowListCaptureRoot, $lowListEngineStat);
register_shutdown_function(array('LowListDiagnostics', 'finish'));
LowListDiagnostics::install();
