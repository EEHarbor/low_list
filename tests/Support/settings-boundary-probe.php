<?php

require_once dirname(__DIR__) . '/strict.php';
LowListDiagnostics::install();

$mode = $argv[1];
$context = $argv[2];
$GLOBALS['boundary_calls'] = array();
$GLOBALS['boundary_text_calls'] = 0;
$namespace = $context === 'settings' ? 'LowList\\FluxCapacitor\\Conduit' : 'LowList\\FluxCapacitor\\Bridge';

/**
 * Register caller hooks after an original lexical callsite has already resolved.
 *
 * @param string $namespace Original caller namespace.
 * @return void
 */
function registerBoundaryHooks($namespace)
{
    if (!function_exists($namespace . '\\base64_decode')) {
        eval('namespace ' . $namespace . '; function base64_decode($value) { $GLOBALS["boundary_calls"][] = "late-base64"; return \\serialize(array("keep" => "wrong")); }');
    }
    if (!function_exists($namespace . '\\unserialize')) {
        eval('namespace ' . $namespace . '; function unserialize($value) { $GLOBALS["boundary_calls"][] = "late-parser"; return array("keep" => "wrong"); }');
    }
}
if ($mode === 'base64-null') {
    eval('namespace ' . $namespace . '; function base64_decode($value) { $GLOBALS["boundary_calls"][] = array("base64", $value); return \\serialize(array("keep" => 7)); }');
}
if ($mode === 'unserialize-wire' || $mode === 'parser-null') {
    eval('namespace ' . $namespace . '; function unserialize($value) { $GLOBALS["boundary_calls"][] = array("unserialize", $value); return array("keep" => 7); }');
}
if ($mode === 'decoded-carrier') {
    eval('namespace ' . $namespace . '; function base64_decode($value) { $GLOBALS["boundary_calls"][] = array("base64", $value); return new \DecodedBoundaryValue(); }');
}
if ($mode === 'inner-registers-outer') {
    eval('namespace ' . $namespace . '; function base64_decode($value) { $GLOBALS["boundary_calls"][] = "early-base64"; \\registerBoundaryHooks(__NAMESPACE__); return \\base64_decode($value); }');
}
if ($mode === 'globals') {
    eval('namespace LowList\\FluxCapacitor\\Conduit; const PHP_INT_SIZE = 1; const E_NOTICE = 0; const E_WARNING = 0; function fmod($a, $b) { throw new \\RuntimeException("Unexpected namespaced fmod."); } function strlen($value) { return 0; } function set_error_handler($callback) { throw new \\RuntimeException("Unexpected namespaced handler."); }');
}
if ($mode === 'cache-carrier') {
    eval('namespace LowList\\FluxCapacitor\\Conduit; function read_file($path) { return new \\DecodedBoundaryValue(); }');
}
if ($mode === 'updater-unreadable') {
    $third = sys_get_temp_dir() . '/updater-boundary-' . bin2hex(random_bytes(8));
    mkdir($third, 0700);
    mkdir($third . '/low_list', 0700);
    $optional = $third . '/low_list/ext.low_list.php';
    file_put_contents($optional, '<?php');
    chmod($optional, 0000);
    define('PATH_THIRD', $third . '/');
    require 'phar://' . dirname(__DIR__, 2) . '/low_list/low_list.phar/FluxCapacitor/Base/Upd.php';
    try {
        $updater = (new ReflectionClass('LowList\\FluxCapacitor\\Base\\Upd'))->newInstanceWithoutConstructor();
        $updater->module_name = 'OwnedAbsentBoundary';
        $updater->version = '2.0.0';
        if ($updater->update('1.0.0') !== true) {
            throw new RuntimeException('The optional extension fallback changed.');
        }
    } finally {
        chmod($optional, 0600);
        unlink($optional);
        rmdir($third . '/low_list');
        rmdir($third);
    }
    echo json_encode(array('value' => 'native'));
    exit(0);
}
foreach (array('Environment', 'Url', 'Collaborators', 'FieldtypeCollaborators', 'AdapterCollaborators', 'SchemaForge', 'Encryption') as $helper) {
    require __DIR__ . '/' . $helper . '.php';
}
define('BASEPATH', __DIR__);
define('PATH_THIRD', dirname(__DIR__, 2) . '/');
define('APP_VER', '7.5.0');
define('REQ', 'PAGE');
define('PATH_CACHE', sys_get_temp_dir() . '/settings-boundary/');
define('DIR_WRITE_MODE', 0700);
define('FILE_WRITE_MODE', 0600);
require PATH_THIRD . 'low_list/autoload.php';
$GLOBALS['low_list_ee'] = new \LowListTests\Environment();

if ($mode === 'method') {
    $class = $context === 'settings' ? 'GlobalFieldSettings' : 'PersistentCache';
    $method = $context === 'settings' ? 'isStringOffset' : 'canCreatePath';
    eval('class LegacyBoundaryChild extends \\LowList\\FluxCapacitor\\Conduit\\' . $class . ' { protected function ' . $method . '() { return "native"; } public function value() { return $this->' . $method . '(); } }');
    $child = (new ReflectionClass('LegacyBoundaryChild'))->newInstanceWithoutConstructor();
    if ($child->value() !== 'native') {
        throw new RuntimeException('Existing child method changed.');
    }
    echo json_encode(array('value' => 'native'));
    exit(0);
}
class EncodedBoundaryValue
{
    /**
     * Retain the original native decoder's once-only operand conversion.
     *
     * @return string
     */
    public function __toString()
    {
        $GLOBALS['boundary_text_calls']++;
        return base64_encode(serialize(array('keep' => 7)));
    }
}
class DecodedBoundaryValue
{
    /**
     * Preserve native conversion of a value returned by an existing decoder hook.
     *
     * @return string
     */
    public function __toString()
    {
        $GLOBALS['boundary_text_calls']++;
        return serialize(array('keep' => 7));
    }
}
if ($mode === 'cache-carrier' || $mode === 'cache-late-hook') {
    $cache = sys_get_temp_dir() . '/raw-carrier-' . bin2hex(random_bytes(8));
    mkdir($cache, 0700);
    mkdir($cache . '/low_list', 0700);
    $file = $cache . '/low_list/' . sha1('carrier');
    file_put_contents($file, serialize(array('keep' => 7)));
    foreach (array('cache_path' => $cache . '/', 'module_cache_path' => $cache . '/low_list/') as $property => $path) {
        $reflection = new ReflectionProperty('LowList\\FluxCapacitor\\Conduit\\PersistentCache', $property);
        if (PHP_VERSION_ID < 80100) {
            $reflection->setAccessible(true);
        }
        $reflection->setValue(null, $path);
    }
    try {
        $value = \LowList\FluxCapacitor\Conduit\PersistentCache::get('carrier');
        if ($value !== array('keep' => 7) || $GLOBALS['boundary_text_calls'] !== ($mode === 'cache-carrier' ? 1 : 0)) {
            throw new RuntimeException('The original raw-reader operand conversion changed.');
        }
        if ($mode === 'cache-late-hook') {
            registerBoundaryHooks('LowList\\FluxCapacitor\\Conduit');
            \LowList\FluxCapacitor\Conduit\StaticCache::clear();
            if (\LowList\FluxCapacitor\Conduit\PersistentCache::get('carrier') !== array('keep' => 7)
                || $GLOBALS['boundary_calls'] !== array()) {
                throw new RuntimeException('A late hook changed the original raw-cache decoder binding.');
            }
        }
    } finally {
        unlink($file);
        rmdir($cache . '/low_list');
        rmdir($cache);
    }
    echo json_encode(array('value' => 'native'));
    exit(0);
}
$wire = in_array($mode, array('late-between', 'late-inherited', 'inner-registers-outer'), true)
    ? serialize(array('keep' => 7)) : 'S:3:"abc";';
$encoded = $mode === 'base64-null' || $mode === 'parser-null' ? null : base64_encode($wire);
if ($mode === 'encoded-stringable') {
    $encoded = new EncodedBoundaryValue();
}
ee()->db->rows = array(array('settings' => $encoded));
if ($mode === 'late-row') {
    $GLOBALS['boundary_namespace'] = $namespace;
    $GLOBALS['low_list_ee'] = new class extends \LowListTests\Environment {
        /**
         * Give each original Bridge call an independent query over this owned row.
         *
         * @return object
         */
        public function newDatabaseQuery()
        {
            return clone $this->db;
        }
    };
    ee()->db = new class {
        public $data_cache = array();
        private $registered = false;

        /**
         * Keep the optional module table absent in this fieldtypes-row contract.
         *
         * @param string $table
         * @return bool
         */
        public function table_exists($table) { return false; }

        /**
         * Retain the fieldtypes projection.
         *
         * @param string $field
         * @return self
         */
        public function select($field) { return $this; }

        /**
         * Accept the original fieldtype-name predicate.
         *
         * @param string $key
         * @param mixed $value
         * @return self
         */
        public function where($key, $value) { return $this; }

        /**
         * Materialize the owned fieldtypes row.
         *
         * @param string $table
         * @return self
         */
        public function get($table) { return $this; }

        /**
         * Reach the original nested decoder expression.
         *
         * @return int
         */
        public function num_rows() { return 1; }
        /**
         * Register new functions only after the original decoder callees resolve.
         *
         * @param string $field
         * @return string
         */
        public function row($field)
        {
            if (!$this->registered) {
                $this->registered = true;
                registerBoundaryHooks($GLOBALS['boundary_namespace']);
            }
            return base64_encode(serialize(array('keep' => 7)));
        }
    };
}

if ($context === 'settings') {
    $settings = (new ReflectionClass('LowList\\FluxCapacitor\\Conduit\\GlobalFieldSettings'))->newInstanceWithoutConstructor();
    $settings->fieldtype_name = 'low_list';
    $value = $settings->getSettings();
} else {
    $class = '\\LowList\\FluxCapacitor\\Bridge\\EE' . $context;
    $settings = new $class(array('module' => 'low_list', 'module_name' => 'Low List'));
    $value = $settings->getSettings(true);
}
if (in_array($mode, array('late-row', 'late-between', 'late-inherited', 'inner-registers-outer'), true)) {
    if ($mode === 'late-between' || $mode === 'late-inherited') {
        registerBoundaryHooks($namespace);
    }
    if ($mode === 'late-inherited') {
        eval('class InheritedSettingsBoundary extends \\LowList\\FluxCapacitor\\Conduit\\GlobalFieldSettings {}');
    }
    for ($call = 0; $call < 2; $call++) {
        \LowList\FluxCapacitor\Conduit\StaticCache::clear();
        if ($context === 'settings') {
            $class = $mode === 'late-inherited' ? 'InheritedSettingsBoundary' : 'LowList\\FluxCapacitor\\Conduit\\GlobalFieldSettings';
            $settings = (new ReflectionClass($class))->newInstanceWithoutConstructor();
            $settings->fieldtype_name = 'low_list';
            $next = $settings->getSettings();
        } else {
            $class = '\\LowList\\FluxCapacitor\\Bridge\\EE' . $context;
            $settings = new $class(array('module' => 'low_list', 'module_name' => 'Low List'));
            $next = $settings->getSettings(true);
        }
        if (!is_array($next) || !isset($next['keep']) || $next['keep'] !== 7) {
            throw new RuntimeException('A later invocation changed the native decoder binding: ' . json_encode($next) . ' hooks=' . json_encode($GLOBALS['boundary_calls']));
        }
    }
}
if ($mode === 'globals') {
    if ($value !== 'abc') {
        throw new RuntimeException('The native escaped-string lexer was redirected.');
    }
    ee()->db->rows = array(array('settings' => base64_encode(serialize(array(1000 => 'native', 0 => 'wrong')))));
    if ($settings->getSetting(1000.9) !== 'native') {
        throw new RuntimeException('The native array key was redirected.');
    }
} else {
    if (!is_array($value) || !isset($value['keep']) || $value['keep'] !== 7) {
        throw new RuntimeException('The original caller decoder lost its value.');
    }
    if ($mode === 'base64-null' && $GLOBALS['boundary_calls'] !== array(array('base64', null))) {
        throw new RuntimeException('The original Base64 hook operand changed.');
    }
    if ($mode === 'unserialize-wire' && $GLOBALS['boundary_calls'] !== array(array('unserialize', $wire))) {
        throw new RuntimeException('The original parser hook operand changed.');
    }
    if ($mode === 'parser-null' && $GLOBALS['boundary_calls'] !== array(array('unserialize', ''))) {
        throw new RuntimeException('The original null-row parser operand changed.');
    }
    if (in_array($mode, array('late-row', 'late-between', 'late-inherited'), true) && $GLOBALS['boundary_calls'] !== array()) {
        throw new RuntimeException('A later hook changed an already resolved decoder call.');
    }
    if ($mode === 'inner-registers-outer' && $GLOBALS['boundary_calls'] !== array('early-base64', 'early-base64', 'early-base64')) {
        throw new RuntimeException('An inner decoder replaced an already bound outer parser.');
    }
    if (($mode === 'encoded-stringable' || $mode === 'decoded-carrier') && $GLOBALS['boundary_text_calls'] !== 1) {
        throw new RuntimeException('The native encoded operand conversion changed.');
    }
}
echo json_encode(array('value' => 'native'));
