<?php

require_once dirname(__DIR__) . '/strict.php';
LowListDiagnostics::install();

$context = $argv[1];
$stage = $argv[2];
$scenario = $argv[3];
$archive = isset($argv[4]) ? $argv[4] : dirname(__DIR__, 2) . '/low_list/low_list.phar';
$GLOBALS['lifetime_trace'] = array();
$GLOBALS['lifetime_ready'] = false;
$GLOBALS['lifetime_reporting'] = array();
$GLOBALS['lifetime_exception'] = new RuntimeException('Owned conversion or hydration exception.');
$GLOBALS['lifetime_destructor_exception'] = new RuntimeException('Owned carrier destructor exception.');

foreach (array('Environment', 'Url', 'Collaborators', 'FieldtypeCollaborators', 'AdapterCollaborators', 'SchemaForge', 'Encryption') as $helper) {
    require __DIR__ . '/' . $helper . '.php';
}
define('BASEPATH', __DIR__);
define('PATH_THIRD', dirname(__DIR__, 2) . '/');
define('APP_VER', '7.5.0');
define('REQ', 'PAGE');
define('PATH_CACHE', sys_get_temp_dir() . '/lifetime-boundary/');
define('DIR_WRITE_MODE', 0700);
define('FILE_WRITE_MODE', 0600);
spl_autoload_register(static function ($class) use ($archive) {
    $prefix = 'LowList\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }
    $file = 'phar://' . $archive . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

final class LifetimeHydratedValue
{
    public $ready;

    /**
     * Observe whether native argument destruction preceded object hydration.
     *
     * @return void
     * @throws RuntimeException When the owned hydration callback is selected.
     */
    public function __wakeup()
    {
        $GLOBALS['lifetime_trace'][] = 'wake';
        if ($GLOBALS['scenario'] === 'caught-hydration') {
            try {
                @trigger_error('Owned suppressed hydration diagnostic.', E_USER_DEPRECATED);
            } catch (ErrorException $error) {
            }
        }
        if ($GLOBALS['scenario'] === 'reporting-mask') {
            $GLOBALS['lifetime_reporting'][] = array('wake', error_reporting());
        }
        $this->ready = $GLOBALS['lifetime_ready'];
        if ($GLOBALS['scenario'] === 'hydration-throw') {
            throw $GLOBALS['lifetime_exception'];
        }
    }
}

final class LifetimeCarrier
{
    private $encoded;

    /**
     * Select the original native argument boundary under observation.
     *
     * @param bool $encoded Whether the operand precedes Base64 decoding.
     * @return void
     */
    public function __construct($encoded)
    {
        $this->encoded = $encoded;
    }

    /**
     * Supply a native serialized value or the caller-owned conversion exception.
     *
     * @return string
     * @throws RuntimeException When the owned conversion callback is selected.
     */
    public function __toString()
    {
        $GLOBALS['lifetime_trace'][] = 'convert';
        if ($GLOBALS['scenario'] === 'caught-diagnostic') {
            try {
                @trigger_error('Owned suppressed conversion diagnostic.', E_USER_DEPRECATED);
            } catch (ErrorException $error) {
            }
        }
        if ($GLOBALS['scenario'] === 'reporting-mask') {
            $GLOBALS['lifetime_reporting'][] = array('convert', error_reporting());
        }
        if (strpos($GLOBALS['scenario'], 'conversion-throw') === 0) {
            throw $GLOBALS['lifetime_exception'];
        }
        $frame = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
        if (strpos($GLOBALS['scenario'], 'wire-') === 0) {
            if ($frame[1]['function'] !== 'unserialize') {
                return serialize(array('keep' => 'moved'));
            }
            $wire = $GLOBALS['scenario'] === 'wire-prefix'
                ? 'a:1:{s:4:"keep";s:3:"abc";}' : 'a:1:{s:4:"keep";S:3:"abc";}';

            return $GLOBALS['scenario'] === 'wire-S' ? $wire : $wire . 'tail';
        }
        $value = array('item' => new LifetimeHydratedValue());
        if ($GLOBALS['scenario'] === 'native-frame') {
            $expected = $this->encoded ? 'base64_decode' : 'unserialize';
            $value['frame'] = $frame[1]['function'] === $expected ? 'native' : 'moved';
        }
        $wire = serialize($value);

        return $this->encoded ? base64_encode($wire) : $wire;
    }

    /**
     * Expose temporary ownership before hydration and query unwinding.
     *
     * @return void
     * @throws RuntimeException When the owned failing destructor is selected.
     */
    public function __destruct()
    {
        $GLOBALS['lifetime_trace'][] = 'destroy';
        if ($GLOBALS['scenario'] === 'reporting-mask') {
            $GLOBALS['lifetime_reporting'][] = array('destroy', error_reporting());
        }
        $GLOBALS['lifetime_ready'] = true;
        if ($GLOBALS['scenario'] === 'conversion-throw-destructor') {
            throw $GLOBALS['lifetime_destructor_exception'];
        }
    }
}

final class LifetimeQuery
{
    /**
     * Reach the original native composed decoder expression.
     *
     * @return int
     */
    public function num_rows() { return 1; }

    /**
     * Return a temporary or caller-owned carrier without retaining it on the query.
     *
     * @param string $field Native field selection.
     * @return string|LifetimeCarrier
     */
    public function row($field)
    {
        if ($GLOBALS['scenario'] === 'reporting-mask') {
            $GLOBALS['lifetime_reporting'][] = array('row', error_reporting());
        }
        if ($GLOBALS['stage'] === 'decoded') {
            return 'owned encoded operand';
        }

        return $GLOBALS['scenario'] === 'borrowed' ? $GLOBALS['lifetime_borrowed'] : new LifetimeCarrier(true);
    }

    /**
     * Record cleanup of the owned result separately from its native argument.
     *
     * @return void
     */
    public function __destruct()
    {
        $GLOBALS['lifetime_trace'][] = 'query';
        if ($GLOBALS['scenario'] === 'reporting-mask') {
            $GLOBALS['lifetime_reporting'][] = array('query', error_reporting());
        }
    }
}

final class LifetimeDatabase
{
    public $data_cache = array();

    /**
     * Retain the original fieldtypes projection.
     *
     * @param string $field Selected field.
     * @return self
     */
    public function select($field) { return $this; }

    /**
     * Accept the original fieldtype-name predicate.
     *
     * @param string $key Predicate key.
     * @param mixed $value Predicate value.
     * @return self
     */
    public function where($key, $value) { return $this; }

    /**
     * Give each public settings read a fresh query result it alone owns.
     *
     * @param string $table Original table name.
     * @return LifetimeQuery
     */
    public function get($table) { return new LifetimeQuery(); }

    /**
     * Keep the unrelated module-settings table absent.
     *
     * @param string $table Original table name.
     * @return bool
     */
    public function table_exists($table) { return false; }
}

$GLOBALS['low_list_ee'] = new class extends \LowListTests\Environment {
    /**
     * Give the Bridge its original independent query builder.
     *
     * @return LifetimeDatabase
     */
    public function newDatabaseQuery() { return new LifetimeDatabase(); }
};
ee()->db = new LifetimeDatabase();
if ($scenario === 'borrowed') {
    $GLOBALS['lifetime_borrowed'] = new LifetimeCarrier($stage === 'encoded');
}
if ($stage === 'decoded') {
    $namespace = $context === 'settings' ? 'LowList\\FluxCapacitor\\Conduit' : 'LowList\\FluxCapacitor\\Bridge';
    eval('namespace ' . $namespace . '; function base64_decode($value) { if ($GLOBALS["scenario"] === "reporting-mask") { $GLOBALS["lifetime_reporting"][] = array("carrier", \\error_reporting()); } return $GLOBALS["scenario"] === "borrowed" ? $GLOBALS["lifetime_borrowed"] : new \\LifetimeCarrier(false); }');
}
$caught = null;
$ready = null;
try {
    if ($context === 'settings') {
        $settings = (new ReflectionClass('LowList\\FluxCapacitor\\Conduit\\GlobalFieldSettings'))->newInstanceWithoutConstructor();
        $settings->fieldtype_name = 'low_list';
        $value = $settings->getSettings();
    } else {
        $class = 'LowList\\FluxCapacitor\\Bridge\\EE' . $context;
        $settings = new $class(array('module' => 'low_list', 'module_name' => 'Low List'));
        $value = $settings->getSettings(true);
    }
    if (strpos($scenario, 'wire-') !== 0) {
        $ready = $value['item']->ready;
    }
} catch (RuntimeException $error) {
    $caught = $error === $GLOBALS['lifetime_exception'] ? 'callback' : ($error === $GLOBALS['lifetime_destructor_exception'] ? 'destructor' : 'unexpected');
}
$result = array('trace' => $GLOBALS['lifetime_trace'], 'ready' => $ready, 'caught' => $caught);
if ($scenario === 'native-frame') {
    $result['frame'] = $value['frame'];
}
if ($scenario === 'reporting-mask') {
    $result['reporting'] = $GLOBALS['lifetime_reporting'];
}
if (strpos($scenario, 'wire-') === 0) {
    $result = array('value' => $value['keep']);
}
if ($scenario === 'borrowed') {
    unset($GLOBALS['lifetime_borrowed']);
}
echo json_encode($result);
