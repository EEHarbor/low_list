<?php

require_once dirname(__DIR__) . '/strict.php';
LowListDiagnostics::install();
$kind = $argv[1];
$failure = $argv[2];
$archive = isset($argv[3]) ? $argv[3] : dirname(__DIR__, 2) . '/low_list/low_list.phar';
$GLOBALS['object_setter_trace'] = array();
$GLOBALS['object_setter_failure'] = $failure;
$GLOBALS['object_setter_exception'] = new RuntimeException('Owned ArrayAccess database failure.');

final class ObjectSetterKey
{
    /**
     * Observe release of the original temporary key.
     *
     * @return void
     */
    public function __destruct()
    {
        $GLOBALS['object_setter_trace'][] = 'key-destroy';
    }
}

final class ObjectSetterValue
{
    /**
     * Observe release of the original temporary value.
     *
     * @return void
     */
    public function __destruct()
    {
        $GLOBALS['object_setter_trace'][] = 'value-destroy';
    }
}

final class ObjectSetterRoot implements ArrayAccess
{
    /**
     * Keep the unrelated existence path absent.
     *
     * @param mixed $key Caller offset.
     * @return bool
     */
    public function offsetExists($key): bool { return false; }

    /**
     * Keep the unrelated read path empty.
     *
     * @param mixed $key Caller offset.
     * @return mixed
     */
    #[ReturnTypeWillChange]
    public function offsetGet($key) { return null; }

    /**
     * Accept raw native operands without retaining either caller object.
     *
     * @param mixed $key Original offset.
     * @param mixed $value Original value.
     * @return void
     */
    public function offsetSet($key, $value): void
    {
        $GLOBALS['object_setter_trace'][] = 'assign';
    }

    /**
     * Keep the unrelated removal path inert.
     *
     * @param mixed $key Caller offset.
     * @return void
     */
    public function offsetUnset($key): void {}

    /**
     * Observe root cleanup relative to the original public arguments.
     *
     * @return void
     */
    public function __destruct()
    {
        $GLOBALS['object_setter_trace'][] = 'root-destroy';
    }
}

final class ObjectSetterDatabase
{
    public $wire;
    public $writes = 0;

    /**
     * Supply one stored root and the actual Active Record update seam.
     *
     * @param string $method Original database operation.
     * @param array $arguments Original query operands.
     * @return mixed Query, row count, stored bytes or write result.
     * @throws RuntimeException When the owned database callback is selected.
     * @throws LogicException When an unrelated operation is requested.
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
            return $this->wire;
        }
        if ($method === 'update') {
            $GLOBALS['object_setter_trace'][] = 'database';
            if ($GLOBALS['object_setter_failure'] === 'database') {
                throw $GLOBALS['object_setter_exception'];
            }
            $this->writes++;

            return true;
        }

        throw new LogicException('Unexpected object setter operation: ' . $method);
    }
}

$GLOBALS['object_setter_app'] = (object) array('db' => new ObjectSetterDatabase());
$GLOBALS['object_setter_app']->db->wire = base64_encode(serialize(new ObjectSetterRoot()));

/**
 * Return the owned Active Record collaborator.
 *
 * @return object
 */
function ee()
{
    return $GLOBALS['object_setter_app'];
}

$helper = 'phar://' . $archive . '/FluxCapacitor/Conduit/SerializedData.php';
if (is_file($helper)) {
    require $helper;
}
require 'phar://' . $archive . '/FluxCapacitor/Conduit/GlobalFieldSettings.php';
$settings = (new ReflectionClass('LowList\FluxCapacitor\Conduit\GlobalFieldSettings'))->newInstanceWithoutConstructor();
$settings->fieldtype_name = 'owned';
$GLOBALS['object_setter_trace'] = array();
$result = null;
$caught = false;
try {
    if ($kind === 'both') {
        $result = $settings->updateSetting(new ObjectSetterKey(), new ObjectSetterValue());
    }
    if ($kind === 'key') {
        $result = $settings->updateSetting(new ObjectSetterKey(), 'value');
    }
    if ($kind === 'value') {
        $result = $settings->updateSetting('key', new ObjectSetterValue());
    }
    if ($kind === 'borrowed') {
        $borrowedKey = new ObjectSetterKey();
        $borrowedValue = new ObjectSetterValue();
        $result = $settings->updateSetting($borrowedKey, $borrowedValue);
    }
} catch (RuntimeException $exception) {
    $caught = $exception === $GLOBALS['object_setter_exception'];
}
$observed = array('trace' => $GLOBALS['object_setter_trace'], 'return' => $result,
    'caught_database' => $caught, 'writes' => ee()->db->writes);
unset($borrowedKey, $borrowedValue);
echo json_encode($observed);
