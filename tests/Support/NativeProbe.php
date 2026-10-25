<?php

namespace LowListTests;

trait NativeProbe
{
    /**
     * Start a child using this suite's explicit PHP binary and local settings.
     *
     * @param array $arguments
     * @param float $timeoutSeconds
     * @param string|null $entryFile
     * @param array|null $control Explicit ownership of an authored failing support control.
     * @return array
     * @throws \RuntimeException
     * @throws NativeProbeTimeout
     */
    private function probe(array $arguments, $timeoutSeconds = 10.0, $entryFile = null, $control = null)
    {
        $command = array(PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', '-d', 'display_startup_errors=1', $entryFile === null ? __DIR__ . '/native-probe.php' : $entryFile);
        if ($entryFile === null || $control === null) {
            array_splice($command, 1, 0, array('-d', 'auto_prepend_file=' . dirname(__DIR__) . '/strict.php'));
        }
        $environment = getenv();
        $environment['LOW_LIST_NATIVE_MODE'] = $arguments[0];
        $environment['LOW_LIST_NATIVE_CASE'] = isset($arguments[1]) ? $arguments[1] : '';
        if ($arguments[0] === 'loader-opcache') {
            array_splice($command, 1, 0, array('-d', 'opcache.enable_cli=1', '-d', 'opcache.validate_permission=1'));
        }
        if ($entryFile === null && getenv('LOW_LIST_XDEBUG_EXTENSION')) {
            $prepend = array_search('auto_prepend_file=' . dirname(__DIR__) . '/strict.php', $command, true);
            $command[$prepend] = 'auto_prepend_file=' . dirname(__DIR__) . '/coverage-prepend.php';
            array_splice($command, 1, 0, array('-d', 'zend_extension=' . getenv('LOW_LIST_XDEBUG_EXTENSION')));
            $environment['LOW_LIST_COVERAGE_FILE'] = getenv('LOW_LIST_COVERAGE_DIRECTORY') . '/native-' . $arguments[0] . '-' . bin2hex(random_bytes(8)) . '.json';
        }
        if (!is_dir(PATH_CACHE)) {
            mkdir(PATH_CACHE, 0700, true);
        }
        array_splice($command, 1, 0, array('-d', 'sys_temp_dir=' . PATH_CACHE));
        $environment['TMPDIR'] = PATH_CACHE;
        if ($control !== null) {
            $fixtures = array($entryFile === null ? __DIR__ . '/native-probe.php' : $entryFile,
                __DIR__ . '/Environment.php', __DIR__ . '/Collaborators.php');
            if ($entryFile !== null) {
                $fixtures[] = dirname($entryFile) . '/dependency.php';
            }
            $control['files'] = array();
            foreach ($fixtures as $fixture) {
                $control['files'][$fixture] = hash_file('sha256', $fixture);
            }
        }
        $captureIndex = \LowListDiagnostics::planNative(array_merge($command, $arguments),
            array('probe' => $arguments, 'control' => $control));
        $outputPath = null;
        $errorPath = null;
        $process = null;
        $status = null;
        $expired = false;
        $pid = null;
        try {
            $outputPath = tempnam(PATH_CACHE, 'native-out-');
            $errorPath = tempnam(PATH_CACHE, 'native-err-');
            $process = proc_open(array_merge($command, $arguments), array(1 => array('file', $outputPath, 'w'), 2 => array('file', $errorPath, 'w')), $pipes, null, $environment);
            if (!is_resource($process)) {
                throw new \RuntimeException('Unable to start native source probe.');
            }
            $deadline = hrtime(true) + $timeoutSeconds * 1000000000;
            while (true) {
                $information = proc_get_status($process);
                $pid = $information['pid'];
                if (!$information['running']) {
                    $status = $information['exitcode'];
                    break;
                }
                if (hrtime(true) >= $deadline) {
                    $expired = true;
                    break;
                }
                usleep(10000);
            }
        } finally {
            if (is_resource($process)) {
                $information = proc_get_status($process);
                if ($information['running']) {
                    proc_terminate($process, 9);
                }
                $closedStatus = proc_close($process);
                if ($status === null || $status < 0) {
                    $status = $closedStatus;
                }
            }
            $output = $outputPath === null ? '' : file_get_contents($outputPath);
            $errors = $errorPath === null ? '' : file_get_contents($errorPath);
            if ($outputPath !== null) {
                unlink($outputPath);
            }
            if ($errorPath !== null) {
                unlink($errorPath);
            }
        }
        $after = array();
        if ($control !== null) {
            foreach ($control['files'] as $fixture => $hash) {
                $after[$fixture] = hash_file('sha256', $fixture);
            }
        }
        \LowListDiagnostics::captureNative($captureIndex, array('pid' => $pid, 'status' => $status,
            'expired' => $expired, 'command' => array_merge($command, $arguments),
            'arguments' => $arguments, 'control' => $control, 'control_files_after' => $after,
            'stdout_base64' => base64_encode($output), 'stderr_base64' => base64_encode($errors)));
        $events = 0;
        $bootCount = 0;
        $cleanErrors = '';
        foreach (preg_split('/(?<=\n)/', $errors) as $line) {
            if (strpos($line, 'LOW_LIST_BOOT ') === 0) {
                $boot = json_decode(substr($line, strlen('LOW_LIST_BOOT ')), true, 512, JSON_THROW_ON_ERROR);
                if ($boot['pid'] !== $pid || $boot['binary'] !== PHP_BINARY || $boot['reporting'] !== -1
                    || $boot['display_errors'] !== 'stderr' || $boot['display_startup_errors'] !== '1') {
                    throw new \RuntimeException('Native strict startup settings differ.');
                }
                $bootCount++;
                continue;
            }
            if (strpos($line, 'LOW_LIST_DIAGNOSTIC ') === 0) {
                $event = json_decode(substr($line, strlen('LOW_LIST_DIAGNOSTIC ')), true, 512, JSON_THROW_ON_ERROR);
                if ($event['pid'] !== $pid || $event['sequence'] !== ++$events) {
                    throw new \RuntimeException('Native diagnostic identity differs.');
                }
            }
            if (trim($line) !== '') {
                $cleanErrors .= $line;
            }
        }
        if ($bootCount !== 1 || ($control === null && ($events || $status !== 0 || $cleanErrors !== ''))) {
            throw new \RuntimeException('Retained native diagnostics cannot certify a successful exit.');
        }
        $errors = $cleanErrors;
        if ($expired) {
            throw new NativeProbeTimeout($pid, $output, $errors);
        }

        return array($status, $output, $errors);
    }

    /**
     * Run a finite owned harness fault whose outcome the checked parent verifies separately.
     *
     * @param array $arguments Authored support mode and case.
     * @param float $timeoutSeconds Owned child deadline.
     * @param string|null $entryFile Private copied startup entry, when applicable.
     * @return array Child status, output and retained diagnostics.
     * @throws \RuntimeException When evidence or startup is invalid.
     * @throws NativeProbeTimeout When the owned deadline control expires.
     */
    private function probeControl(array $arguments, $timeoutSeconds = 10.0, $entryFile = null)
    {
        return $this->probe($arguments, $timeoutSeconds, $entryFile,
            array('class' => get_class($this), 'method' => $this->getName(false)));
    }
}


class NativeProbeTimeout extends \RuntimeException
{
    public $pid;
    public $output;
    public $errors;

    /**
     * Preserve the timed-out child's identity and captured diagnostics after cleanup.
     *
     * @param int $pid
     * @param string $output
     * @param string $errors
     * @return void
     */
    public function __construct($pid, $output, $errors)
    {
        parent::__construct('The owned native source probe exceeded its deadline.');
        $this->pid = $pid;
        $this->output = $output;
        $this->errors = $errors;
    }
}
