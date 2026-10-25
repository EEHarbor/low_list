<?php

require_once dirname(__DIR__) . '/strict.php';
LowListDiagnostics::install();

$mode = $argv[1];
$archive = isset($argv[2]) ? $argv[2] : dirname(__DIR__, 2) . '/low_list/low_list.phar';
$GLOBALS['setter_mode'] = $mode;
$GLOBALS['setter_trace'] = array();
$GLOBALS['setter_conversion_error'] = new RuntimeException('Owned setter conversion.');
$GLOBALS['setter_database_error'] = new RuntimeException('Owned setter database.');
$GLOBALS['setter_destructor_error'] = new RuntimeException('Owned setter destructor.');

final class SetterLifetimeValue
{
    /**
     * Supply one byte without a native truncation diagnostic.
     *
     * @return string
     * @throws RuntimeException When the owned conversion callback is selected.
     */
    public function __toString()
    {
        $GLOBALS['setter_trace'][] = 'convert';
        if ($GLOBALS['setter_mode'] === 'conversion' || $GLOBALS['setter_mode'] === 'conversion-destructor') {
            throw $GLOBALS['setter_conversion_error'];
        }

        return 'l';
    }

    /**
     * Observe release relative to the database operation, including unwinding.
     *
     * @return void
     * @throws RuntimeException When the owned destructor callback is selected.
     */
    public function __destruct()
    {
        $GLOBALS['setter_trace'][] = 'destroy';
        if (in_array($GLOBALS['setter_mode'], array('destructor', 'both', 'conversion-destructor'), true)) {
            throw $GLOBALS['setter_destructor_error'];
        }
    }
}

final class SetterLifetimeDatabase
{
    public $stored;
    public $calls = 0;
    public $writes = 0;

    /**
     * Expose the narrow Active Record read used by the real settings API.
     *
     * @param string $method Active Record operation.
     * @param array $arguments Original operands.
     * @return mixed Query, row count or stored bytes.
     * @throws LogicException When an unsupported operation is requested.
     */
    public function __call($method, $arguments)
    {
        if (in_array($method, array('select', 'where', 'get'), true)) {
            return $this;
        }
        if ($method === 'num_rows') {
            return 1;
        }
        if ($method === 'row') {
            return $this->stored;
        }

        throw new LogicException('Unexpected setter database operation: ' . $method);
    }

    /**
     * Record the actual write before exercising the owned database exception.
     *
     * @param string $table Fieldtype table.
     * @param array $values Serialized settings payload.
     * @return bool
     * @throws RuntimeException When the owned database failure is selected.
     */
    public function update($table, $values)
    {
        $this->calls++;
        $GLOBALS['setter_trace'][] = 'database';
        if ($GLOBALS['setter_mode'] === 'database' || $GLOBALS['setter_mode'] === 'both') {
            throw $GLOBALS['setter_database_error'];
        }
        $this->stored = $values['settings'];
        $this->writes++;

        return true;
    }
}

$GLOBALS['setter_app'] = (object) array('db' => new SetterLifetimeDatabase());
$GLOBALS['setter_app']->db->stored = base64_encode(serialize('abc'));

/**
 * Return this process's explicit Active Record collaborator.
 *
 * @return object
 */
function ee()
{
    return $GLOBALS['setter_app'];
}

$helper = 'phar://' . $archive . '/FluxCapacitor/Conduit/SerializedData.php';
if (is_file($helper)) {
    require $helper;
}
require 'phar://' . $archive . '/FluxCapacitor/Conduit/GlobalFieldSettings.php';
$settings = (new ReflectionClass('LowList\FluxCapacitor\Conduit\GlobalFieldSettings'))->newInstanceWithoutConstructor();
$settings->fieldtype_name = 'owned';
$result = null;
$error = null;
$previous = null;
$borrowed = null;
if ($mode === 'borrowed') {
    $borrowed = new SetterLifetimeValue();
}
try {
    $result = $settings->updateSetting(1, $borrowed === null ? new SetterLifetimeValue() : $borrowed);
} catch (RuntimeException $exception) {
    foreach (array('conversion', 'database', 'destructor') as $kind) {
        if ($exception === $GLOBALS['setter_' . $kind . '_error']) {
            $error = $kind;
        }
        if ($exception->getPrevious() === $GLOBALS['setter_' . $kind . '_error']) {
            $previous = $kind;
        }
    }
}
$observed = array('trace' => $GLOBALS['setter_trace'], 'return' => $result, 'error' => $error,
    'previous' => $previous, 'calls' => ee()->db->calls, 'writes' => ee()->db->writes,
    'wire' => base64_decode(ee()->db->stored));
unset($borrowed);
echo json_encode($observed);
