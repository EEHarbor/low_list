<?php

namespace LowListTests;

class LicenseSchemaTest extends TestCase
{
    /**
     * Return native forge cache outcomes, including its first-index append quirk.
     *
     * @return array
     */
    public static function configuredForgeCaches(): array
    {
        return array(
            'unset' => array(null, array('exp_other', 'exp_records')),
            'empty' => array(array(), array('exp_records')),
            'missing' => array(array('exp_other'), array('exp_other', 'exp_records')),
            'first' => array(array('exp_records', 'exp_other'), array('exp_records', 'exp_other', 'exp_records')),
            'later' => array(array('exp_other', 'exp_records'), array('exp_other', 'exp_records')),
        );
    }

    /**
     * Preserve native configured-cache semantics while publishing a successful table.
     *
     * @dataProvider configuredForgeCaches
     * @param array|null $cache
     * @param array $expected
     * @return void
     */
    public function testForgeConfiguredTableCache($cache, array $expected): void
    {
        $metadata = array('unrelated' => array('keep'));
        if ($cache !== null) {
            $metadata['table_names'] = $cache;
        }
        $GLOBALS['low_list_ee'] = new Environment($metadata);
        ee()->db->tables = array('other');
        ee()->load->dbforge();
        $forge = ee()->dbforge;
        $forge->add_field(array('id' => array('type' => 'int(11)')));
        $forge->add_key('id', true);

        $this->assertTrue($forge->create_table('records'));
        $this->assertSame($expected, $forge->db->data_cache['table_names']);
        $this->assertSame(array('keep'), $forge->db->data_cache['unrelated']);
        $this->assertSame($metadata, ee()->db->data_cache);
        $this->assertSame(array('other', 'records'), ee()->db->tables);
        $this->assertTrue(ee('db')->field_exists('id', 'records'));
        $this->assertNotSame(ee()->db, $forge->db);
    }

    /**
     * Keep an already installed native schema builder when the loader is reused.
     *
     * @return void
     */
    public function testSchemaLoaderRetainsLoadedBuilder(): void
    {
        ee()->load->dbforge();
        $forge = ee()->dbforge;
        ee()->load->dbforge();

        $this->assertInstanceOf(SchemaForge::class, $forge);
        $this->assertNotSame(ee()->db, $forge->db);
        $this->assertSame($forge, ee()->dbforge);
        $this->assertSame($forge, ee()->get('dbforge'));
        $this->assertSame(array(), $forge->calls);
        $this->assertSame(array(array('dbforge'), array('dbforge')), ee()->load->calls);
    }

    /**
     * Match native metadata caching and schema-builder invalidation boundaries.
     *
     * @return void
     */
    public function testDatabaseMetadataCacheAndColumnInvalidation(): void
    {
        ee()->db->tables = array('eeharbor_licenses');
        ee()->db->fields['eeharbor_licenses'] = array('license_key');
        ee()->db->data_cache['table_names'] = array('exp_stale');
        $this->assertFalse(ee()->db->table_exists('eeharbor_licenses'));
        unset(ee()->db->data_cache['table_names']);
        $this->assertTrue(ee()->db->table_exists('eeharbor_licenses'));
        $this->assertSame(array('exp_eeharbor_licenses'), ee()->db->data_cache['table_names']);
        $this->assertFalse(ee()->db->field_exists('ignore_site', 'eeharbor_licenses'));
        $this->assertSame(array('license_key'), ee()->db->data_cache['field_names']['eeharbor_licenses']);
        ee()->load->dbforge();
        ee()->dbforge->db->data_cache['field_names']['eeharbor_licenses'] = array('license_key');
        ee()->dbforge->add_column('eeharbor_licenses', array('ignore_site' => array('type' => 'int(1)')));
        $this->assertFalse(isset(ee()->dbforge->db->data_cache['field_names']['eeharbor_licenses']));
        $this->assertFalse(ee()->db->field_exists('ignore_site', 'eeharbor_licenses'));
        unset(ee()->db->data_cache['field_names']['eeharbor_licenses']);
        $this->assertTrue(ee()->db->field_exists('ignore_site', 'eeharbor_licenses'));
        $this->assertSame(array('license_key', 'ignore_site'), ee()->db->data_cache['field_names']['eeharbor_licenses']);
    }

    /**
     * Share live schema changes without sharing query-builder metadata caches.
     *
     * @return void
     */
    public function testExistingQueryObservesNewSchema(): void
    {
        $query = ee('db');
        ee()->load->dbforge();
        ee()->dbforge->add_field(array('id' => array('type' => 'int(11)')));
        ee()->dbforge->add_key('id', true);
        $this->assertTrue(ee()->dbforge->create_table('records'));

        $this->assertTrue($query->table_exists('records'));
        $this->assertTrue($query->field_exists('id', 'records'));
        $this->assertSame(array('exp_records'), $query->data_cache['table_names']);
        $query->data_cache['table_names'] = array('exp_stale');
        $this->assertFalse($query->table_exists('records'));
        $this->assertFalse(isset(ee()->db->data_cache['table_names']));
        $this->assertSame(array('exp_records'), ee()->dbforge->db->data_cache['table_names']);
        unset($query->data_cache['table_names']);
        $this->assertTrue($query->table_exists('records'));
    }
}
