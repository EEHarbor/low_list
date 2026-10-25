<?php

namespace {
    require_once dirname(__DIR__) . '/strict.php';
    \LowListDiagnostics::install();
    $mode = $argv[1];
    $archive = isset($argv[2]) ? $argv[2] : dirname(__DIR__, 2) . '/low_list/low_list.phar';
    $GLOBALS['settings_key_arguments'] = array();
}

namespace LowList\FluxCapacitor\Conduit {
    /**
     * Observe the original public operands at an existing serialization hook.
     *
     * @param mixed $value Settings root prepared for persistence.
     * @return string Native serialized bytes.
     */
    function serialize($value)
    {
        foreach (\debug_backtrace(0, 2) as $frame) {
            if ($frame['function'] === 'updateSetting') {
                $arguments = $frame['args'];
                $GLOBALS['settings_key_arguments'] = array(\gettype($arguments[0]), $arguments[0],
                    \gettype($arguments[1]), $arguments[1]);
            }
        }

        return \serialize($value);
    }
}

namespace {
    final class SettingsKeyDatabase
    {
        public $stored;
        public $writes = 0;

        /**
         * Record the narrow Active Record read and write used by settings.
         *
         * @param string $method Original query-builder operation.
         * @param array $arguments Original operands.
         * @return mixed Query, row count, stored bytes or write result.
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
            if ($method === 'update') {
                $this->stored = $arguments[1]['settings'];
                $this->writes++;

                return true;
            }

            throw new \LogicException('Unexpected settings key operation: ' . $method);
        }
    }

    $GLOBALS['settings_key_app'] = (object) array('db' => new SettingsKeyDatabase());
    $GLOBALS['settings_key_app']->db->stored = base64_encode(serialize(array('keep' => 7)));

    /**
     * Return the owned Active Record collaborator.
     *
     * @return object
     */
    function ee()
    {
        return $GLOBALS['settings_key_app'];
    }

    $helper = 'phar://' . $archive . '/FluxCapacitor/Conduit/SerializedData.php';
    if (is_file($helper)) {
        require $helper;
    }
    require 'phar://' . $archive . '/FluxCapacitor/Conduit/GlobalFieldSettings.php';
    $settings = (new ReflectionClass('LowList\FluxCapacitor\Conduit\GlobalFieldSettings'))->newInstanceWithoutConstructor();
    $settings->fieldtype_name = 'owned';
    $result = $settings->updateSetting($mode === 'float' ? 1.9 : null, 'value');
    echo json_encode(array('return' => $result, 'arguments' => $GLOBALS['settings_key_arguments'],
        'stored' => unserialize(base64_decode(ee()->db->stored)), 'writes' => ee()->db->writes));
}
