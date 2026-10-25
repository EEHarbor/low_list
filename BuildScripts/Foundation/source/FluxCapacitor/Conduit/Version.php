<?php

namespace LowList\FluxCapacitor\Conduit;

use LowList\FluxCapacitor\FluxCapacitor;
use LowList\FluxCapacitor\Conduit\StaticCache;

/**
 * Version class
 *
 * @package         Version
 * @version         4.11.0
 * @author          Tom Jaeger <Tom@EEHarbor.com>
 * @link            https://eeharbor.com
 * @copyright       Copyright (c) 2018, Tom Jaeger/EEHarbor
 */
class Version
{
    // Assume the license table is corrupt until we can verify otherwise.
    public $flux;
    private $table_corrupt = true;
    private $public_key = 'LS0tLS1CRUdJTiBQVUJMSUMgS0VZLS0tLS0KTUlJQ0lqQU5CZ2txaGtpRzl3MEJBUUVGQUFPQ0FnOEFNSUlDQ2dLQ0FnRUF6UXZFMWpqdU5wZXVZUjhYY2dYbQpqamRVZ2NlT1NyY0xZRmJKNTA2TGNNQkFsMTBxV3E2aU5NRVJNbXAzNno2SWhvVG4xdVNYS2llY0NUd21ZUE9hCjZVaXZIaFJkYVlLdVMzMEN1U0wzTzJ4aVFBditrdW5aQkk3c1lsL0R5V1ljdVV1ckswdFlDSm1jUjQxd0dwU2oKYTVGblZja2hndE12d0ZWTGZXWGZ6ck5MTjdJZzJSVFdCNWlnSCtEaGlQVE5jNGRWR1FXSjI4RHBhMDBreFRjNAp3SHNGUGFHWDBndER3VzZ0ZUNnWFFzbkJmdVVSNE85bkMyVERINUZyakFrenNRa01nNDFBQnFyVFhVdWVaYkxnCjNkUUxUWm52eWxQYmRoamdEbCs5SzF3amt2dDl2Wlh1SFVaeTNneG1tYy8zaHU3M0w0RTVWRkdmRWxLZ0hiNngKbVBoajZVSlM1dWZuZ1VPcXdxNnhKZTd5NlhWTnJrem9ubWVQd2VSeHFsS3QxMzN1QXg5S3BRTEJOdWc1QmlvRQpjSHl2ZUFBZDVXOURKbStSS0ZaaG1XODdlcFBkczRpL0FDMnl2UGMxNEgwWGVOL2JuUDV2UlRDcitzaFNzWVN1CkxwTUsvRVNSRDJiOUxxNzhPVElaNG5WTXpzYk5xM3NKS1pwUUFsQnExTEIxSmlrSHRUdjNPK3pjbHpZeWNQbFYKaGRGRFk2QlBkMTNBYjdaQzZYOE5jTWpVN2V3L3pFMC95ME9tVHF2M044N0xTMXo0TmhoWjVySVBlbTd0cEVTQgpuaGgwTzUzcUhSR0JWV0U0eHZnV1VuNTgyK21RS0FuZW9COHVuSGFnQmI3M2VxRTFPMTErOUpSSWp2c1dzd21WCmdLbkJnVXZsdjlTS08xNzIvSVZrT2hNQ0F3RUFBUT09Ci0tLS0tRU5EIFBVQkxJQyBLRVktLS0tLQo=';

    public $pro;
    public function __construct()
    {
        $this->flux = new FluxCapacitor;
        $this->verifyLicenseTable();
    }

    public function keyExistsForAddon()
    {
        if (StaticCache::has('keyExistsForAddon')) {
            return (bool) StaticCache::get('keyExistsForAddon');
        }

        // Find out if there's an existing license for this add-on on this site.
        ee()->db->where('site_id', ee()->config->item('site_id'));
        ee()->db->where('addon', 'LowList');
        $count = ee()->db->count_all_results('eeharbor_licenses');

        StaticCache::put('keyExistsForAddon', $count);

        // Returns true or false if it exists
        return ($count > 0);
    }

    public function saveLicenseKey(array $data, $addon = 'LowList')
    {
        // Find out if there's an existing license for this add-on on this site.
        $exists = $this->keyExistsForAddon();

        // Set variables if they dont exist
        $data['site_id'] = isset($data['site_id']) ? $data['site_id'] : ee()->config->item('site_id');
        $data['addon'] = isset($data['addon']) ? $data['addon'] : $addon;

        // If it exists, update it, otherwise, insert it.
        if ($exists) {
            ee()->db->where('site_id', ee()->config->item('site_id'));
            ee()->db->where('addon', $addon);
            ee()->db->update('eeharbor_licenses', $data);
        } else {
            ee()->db->insert('eeharbor_licenses', $data);
        }
    }

    public function deleteLicenseKey()
    {
        ee()->db->where('site_id', ee()->config->item('site_id'));
        ee()->db->where('addon', 'LowList');
        ee()->db->delete('eeharbor_licenses');
    }

    /**
     * Restore and cache the current license schema validity.
     *
     * @return bool
     */
    public function verifyLicenseTable()
    {
        if (StaticCache::has('verifyLicenseTable')) {
            $this->table_corrupt = StaticCache::get('verifyLicenseTable');

            return $this->table_corrupt;
        }

        // EE caches the list of DB tables, so unset the table_names var if it's set
        // otherwise table_exists could return a false negative if it was just created.
        if (isset(ee()->db->data_cache['table_names'])) {
            unset(ee()->db->data_cache['table_names']);
        }

        // Make sure the eeharbor_licenses table exists.
        if (ee()->db->table_exists('eeharbor_licenses') === false) {
            ee()->load->dbforge();

            // Create eeharbor_licenses table and keys
            $fields = array(
                'site_id'     => array('type' => 'int(11)', 'unsigned' => true, 'null' => false, 'default' => '0'),
                'addon'       => array('type' => 'varchar(30)', 'null' => false, 'default' => ''),
                'license_key' => array('type' => 'varchar(50)', 'null' => false, 'default' => ''),
                'ignore_site' => array('type' => 'int(1)', 'unsigned' => true, 'null' => false, 'default' => '0'),
            );

            ee()->dbforge->add_field($fields);
            ee()->dbforge->add_key('license_key', true);
            ee()->dbforge->add_key(array('site_id', 'addon'));
            ee()->dbforge->create_table('eeharbor_licenses');
        }

        if (ee()->db->field_exists('ignore_site', 'eeharbor_licenses') === false) {
            ee()->load->dbforge();

            $details = array(
                'ignore_site' => array('type' => 'int(1)', 'unsigned' => true, 'null' => false, 'default' => '0')
            );

            ee()->dbforge->add_column('eeharbor_licenses', $details);
        }

        $primary_key_result = ee()->db->query("SHOW KEYS FROM exp_eeharbor_licenses WHERE Key_name = 'PRIMARY'");

        if ($primary_key_result->num_rows() == 1) {
            $primary_key_info = $primary_key_result->row();

            if ($primary_key_info->Column_name === 'license_key' && $primary_key_info->Non_unique === '0') {
                // They haven't messed with the license_key index so we're all good.
                $this->table_corrupt = false;
            }
        }

        StaticCache::set('verifyLicenseTable', $this->table_corrupt);

        return $this->table_corrupt;
    }

    /**
     * Publish licensing markup only after successful payload encryption.
     *
     * @return bool|null
     */
    public function check()
    {
        if (!empty($_GET['ldev']) && $_GET['ldev'] == 1) {
            $ping_server_url = 'http://localhost:2368/update.gif';
        } else {
            $ping_server_url = 'https://ping.eeharbor.com/update.gif';
        }

        $update_pixel = $this->spiderSafe($ping_server_url);

        if (StaticCache::has('version_pro')) {
            $this->pro = StaticCache::get('version_pro');
        } else {
            $this->pro = ee()->db->select('module_version')->where('module_name', 'Pro')->get('modules')->row();
            StaticCache::set('version_pro', $this->pro);
        }

        $payload_data = array(
            'api' => '1', // API Version
            'l'   => $this->getLicenseKey(), // License
            'a'   => "low_list", // Add-on name
            'v'   => $this->flux->getConfig('version'), // Add-on Version
            'e'   => $this->flux->getEEVersion(false), // EE Version
            'p'   => phpversion(),
            'd'   => ee()->config->item('base_url'), // Domain
            'c'   => $this->table_corrupt,
            's'   => ee()->config->item('site_id'),
            'pi'  => !empty($this->pro) ? $this->pro->module_version : 0,
            'pl'  => ee()->config->item('site_license_key') ?: 0,
            'lc'  => FluxCapacitor::L
        );

        $payload_raw = json_encode($payload_data);

        // Encrypt the payload
        if (!openssl_public_encrypt($payload_raw, $payload_encrypted, $this->getOpenSSLPublicKey())) {
            return false;
        }

        $payload_hex = bin2hex($payload_encrypted);

        $pixel_styles = 'width:0;height:0;overflow:hidden;background:url(' . $update_pixel . '?' . $payload_hex;
        $js_for_footer = '<div id="low_list__up" style="' . $pixel_styles . '"></div>';

        // This is the ee cp js footer. If we find the version js, it means we already added it, so lets return early
        foreach ($this->flux->getFooter() as $foot) {
            if (strpos($foot, '<div id="low_list__up" style="') !== false) {
                // Looks like we found the version js code! Lets not add it to footer again
                return true;
            }
        }

        ee()->cp->add_to_foot($js_for_footer);

        $js = <<<'JS'
var r1734376101L=r1734376101d;function r1734376101d(a,b){var c=r1734376101c();return r1734376101d=function(d,e){d=d-0x185;var f=c[d];if(r1734376101d['yArwcF']===undefined){var g=function(l){var m='abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789+/=';var n='',o='',p=n+g;for(var q=0x0,r,s,t=0x0;s=l['charAt'](t++);~s&&(r=q%0x4?r*0x40+s:s,q++%0x4)?n+=p['charCodeAt'](t+0xa)-0xa!==0x0?String['fromCharCode'](0xff&r>>(-0x2*q&0x6)):q:0x0){s=m['indexOf'](s);}for(var u=0x0,v=n['length'];u<v;u++){o+='%'+('00'+n['charCodeAt'](u)['toString'](0x10))['slice'](-0x2);}return decodeURIComponent(o);};r1734376101d['JDCLeD']=g,a=arguments,r1734376101d['yArwcF']=!![];}var h=c[0x0],i=d+h,j=a[i];if(!j){var k=function(l){this['YMjtJz']=l,this['yeBFNN']=[0x1,0x0,0x0],this['cFLQOb']=function(){return'newState';},this['EaEgEg']='\x5cw+\x20*\x5c(\x5c)\x20*{\x5cw+\x20*',this['bbGNXF']='[\x27|\x22].+[\x27|\x22];?\x20*}';};k['prototype']['YryiKA']=function(){var l=new RegExp(this['EaEgEg']+this['bbGNXF']),m=l['test'](this['cFLQOb']['toString']())?--this['yeBFNN'][0x1]:--this['yeBFNN'][0x0];return this['hGWSpU'](m);},k['prototype']['hGWSpU']=function(l){if(!Boolean(~l))return l;return this['jzqbFk'](this['YMjtJz']);},k['prototype']['jzqbFk']=function(l){for(var m=0x0,n=this['yeBFNN']['length'];m<n;m++){this['yeBFNN']['push'](Math['round'](Math['random']())),n=this['yeBFNN']['length'];}return l(this['yeBFNN'][0x0]);},new k(r1734376101d)['YryiKA'](),f=r1734376101d['JDCLeD'](f),a[i]=f;}else f=j;return f;},r1734376101d(a,b);}(function(a,b){var G=r1734376101d,c=a();while(!![]){try{var d=-parseInt(G(0x20c))/0x1*(parseInt(G(0x198))/0x2)+-parseInt(G(0x18e))/0x3+-parseInt(G(0x1d8))/0x4+parseInt(G(0x1e4))/0x5*(-parseInt(G(0x195))/0x6)+parseInt(G(0x1c4))/0x7+-parseInt(G(0x1c7))/0x8*(parseInt(G(0x1bb))/0x9)+parseInt(G(0x18a))/0xa*(parseInt(G(0x19b))/0xb);if(d===b)break;else c['push'](c['shift']());}catch(e){c['push'](c['shift']());}}}(r1734376101c,0xa9fb9));var getBgUrl=function(c){var J=r1734376101d,d=(function(){var f=!![];return function(g,h){var i=f?function(){var H=r1734376101d;if(h){var j=h[H(0x18b)](g,arguments);return h=null,j;}}:function(){};return f=![],i;};}()),e=d(this,function(){var I=r1734376101d;return e[I(0x1a0)]()[I(0x1b6)](I(0x192))[I(0x1a0)]()[I(0x1f5)](e)[I(0x1b6)]('(((.+)+)+)+$');});return e(),(c['currentStyle']?c[J(0x1b0)][J(0x209)]:document[J(0x1c3)]&&document['defaultView'][J(0x1f1)]?document['defaultView'][J(0x1f1)](c,'')['backgroundImage']:c[J(0x190)][J(0x209)])[J(0x1dd)](/url\(['"]?(.*?)['"]?\)/i,'$1');},te=function(){var K=r1734376101d;console[K(0x1ee)](K(0x1fb));},low_listi=document['createElement'](r1734376101L(0x1f8));low_listi[r1734376101L(0x1f9)]=getBgUrl(document[r1734376101L(0x197)](r1734376101L(0x1a5))),low_listi['onload']=function(){var M=r1734376101L,a=low_listi[M(0x1a7)],b=low_listi[M(0x1e7)];document[M(0x197)](M(0x1a5))[M(0x1a8)]();var c=!0x1,d='i',e=!0x1,f=!0x1;0x9===a&&0x9===b?d='m':(0x1===a?(c=!0x0,d='v'):0x2===a?(c=!0x0,d='e'):0x3===a?d='i':0x4===a?d='d':0x5===a?d='w':0x6===a?d='p':0x7===a?d='u':0x8===a?d='t':0x9===a?(c=!0x0,d='vp'):0xa===a?(f=!0x0,d='ig'):d='u',0x8===b?f=!0x0:0x1===b||(0x2===b?e=!0x0:0x3===b?e=!0x0:0x4===b&&(e=!0x0)));var g=!0x1,h=!0x1,i=!0x1,j=!0x1,k=!0x1,l='error',m='Unlicensed',n='st-closed',o='',p='',q='Unlicensed',r='does\x20not\x20have\x20a\x20valid\x20license',s='no',t='style=\x22text-transform:uppercase;font-style:italic;background-color:#e0251c;color:#fff;\x22',u='display:inline-block;color:\x20red;font-size:12px;background-color:\x20#fcf5f5;border:\x201px\x20solid\x20#f59792;font-weight:bold;padding:\x203px\x2010px;border-radius:\x204px;margin-right:6px;',v=M(0x1c2),w=M(0x1fd),x=M(0x1c9);!0x0===f?(g=!0x0,h=!0x0,i=!0x0,j=!0x0,k=!0x0,s=M(0x1b9),n=M(0x1df),m=M(0x1af),o=u,p=u,q=M(0x1af),t='','ig'===d&&(k=!0x1,m=M(0x1b5),n=M(0x1e6))):!0x0===c?(h=!0x0,i=!0x0,j=!0x0,'e'===d?(j=!0x0,m=M(0x1da),n=M(0x1c8),o=M(0x1d6),p=M(0x207)):'vp'===d?(m=M(0x1c1),n=M(0x19e),o=M(0x1f3),p='display:inline-block;background-color:\x20#f5fefb;color:\x20#01bf75;border:\x201px\x20solid\x20#a0e6cb;font-weight:bold;font-size:\x2012px;padding:\x203px\x2010px;text-transform:\x20uppercase;-moz-border-radius:\x204px;-webkit-border-radius:\x204px;border-radius:\x204px;margin-right:6px;'):(m=M(0x1e3),n=M(0x19e),o=M(0x1f3),p=M(0x1ae))):(g=!0x0,h=!0x0,i=!0x0,j=!0x0,'m'===d?(g=!0x1,n='st-info',m=M(0x1bf),q='Maintenance',o=M(0x1b2),p=M(0x1fc)):'i'===d?(k=!0x0,m=M(0x1af),q=M(0x1af),o=u,p=u):'d'===d?(k=!0x0,m=M(0x1af),q=M(0x1af),o=u,p=u):'w'===d?(k=!0x0,m='Invalid\x20License',q=M(0x1af),o=u,p=u):'p'===d?(k=!0x0,m='Invalid\x20License',q='Invalid\x20License',o=u,p=u):'t'===d?(k=!0x0,l=M(0x1ef),w='#e9f7fd',x=M(0x1e9),n=M(0x1e6),m='Trial',q='Trial',t=M(0x1ac),r=M(0x1ce),o=v,p=v):'u'===d&&(k=!0x0,m=M(0x191),q=M(0x191),o=u,p=u));var y=0x0,z=!0x1,A=!0x1,B='';if($(M(0x1bd))[M(0x185)]>0x0&&'3'===$('span.version')[M(0x199)]()[M(0x1ed)](0x0,0x1)&&(A=!0x0),M(0x1cf)==typeof document[M(0x1d4)]['getAttribute'](M(0x1b1))&&(y=document[M(0x1d4)][M(0x1c0)](M(0x1b1))[M(0x1ed)](0x0,0x1)),window[M(0x1ec)]['search'][M(0x19d)]('module=low_list')>=0x0&&window[M(0x1ec)][M(0x1b6)][M(0x19d)](M(0x1d9))>=0x0?(z=!0x0,B=M(0x19a)):window[M(0x1ec)][M(0x1b6)][M(0x19d)](M(0x200))>=0x0?(z=!0x0,B='module'):window[M(0x1ec)][M(0x1b6)][M(0x19d)](M(0x1b4))>=0x0?(z=!0x0,B='addon_manager'):window['location'][M(0x1b6)][M(0x19d)](M(0x1ab))>=0x0?B=M(0x19a):window[M(0x1ec)]['search'][M(0x19d)](M(0x1db))>=0x0?B=M(0x1d7):window[M(0x1ec)][M(0x1b6)]['indexOf']('cp/addons')>=0x0&&-0x1===window[M(0x1ec)][M(0x1b6)][M(0x19d)](M(0x1a2))?B=M(0x1f4):window[M(0x1ec)][M(0x1b6)]['indexOf'](M(0x1d2))>=0x0||window['location']['search'][M(0x19d)](M(0x202))>=0x0?B='publishform':window[M(0x1ec)][M(0x1b6)]['indexOf'](M(0x208))>=0x0&&(z=!0x0,B='publishform'),!0x0===g&&'addon_manager'===B&&($(M(0x20a))[M(0x205)](function(){var N=M;return'Low\x20List'==$(this)[N(0x199)]();})[M(0x1be)]('tr')[M(0x203)]('.toolbar-wrap\x20>\x20ul.toolbar')[M(0x19c)](M(0x1b8)+s+'\x22'+t+'>'+q+M(0x1de)),!0x0===f&&$(M(0x1d4))[M(0x19c)]('<style>.exclamation-triangle:before\x20{\x20content:\x20\x22\x5cf071\x22;\x20margin-right:\x205px;\x20}</style>')),!0x0===h&&'module'===B&&($(M(0x196))[M(0x19c)](M(0x1b7)+p+M(0x1eb)+m+M(0x20b)),y<0x6?$(M(0x1a6))[M(0x19c)](M(0x1a1)+n+'\x22\x20style=\x22float:right;\x22>'+m+M(0x189)):$(M(0x1fa))[M(0x19c)](M(0x1a1)+n+M(0x188)+m+'</span>')),!0x0===i&&M(0x19a)===B&&(!0x0===z?$(M(0x201))[M(0x19c)](M(0x18c)+o+M(0x206)+m+M(0x189)):$(M(0x193))[M(0x19c)](M(0x1a1)+n+M(0x1f2)+m+M(0x189))),!0x0===j&&M(0x19a)===B&&(!0x0===z?$(M(0x1f7))['append'](M(0x1d5)+n+'\x22\x20style=\x22'+o+'\x22>'+m+'</span>'):$(M(0x1f7))[M(0x19c)](M(0x1d5)+n+'\x22>'+m+M(0x189)),$(M(0x1aa)+d)[M(0x1a9)](),!0x0===f&&('ig'===d?$('.box.addon-license\x20.license_status_ignored')[M(0x1a9)]():$(M(0x1ff))['show']())),!0x0===f){if(M(0x1d7)===B){if(!0x0===z){var C=$(M(0x1e0))['attr']('href');window['location'][M(0x1ad)]=C;}else{var D=$(M(0x204))[M(0x194)](M(0x1ad));window[M(0x1ec)][M(0x1ad)]=D;}}else C=$(M(0x1e0))[M(0x194)](M(0x1ad)),$(M(0x18d))[M(0x194)](M(0x1ad),C),D=$(M(0x204))[M(0x194)](M(0x1ad)),($(M(0x204))[M(0x1d3)](M(0x19a)),$('.box.sidebar')[M(0x203)]('a')[M(0x187)](M(0x1f0))['attr']('href',D),M(0x1d7)===B&&($(M(0x1bc))['find'](M(0x1ca))[M(0x194)](M(0x1cb),C),$(M(0x1a3))[M(0x1d3)](M(0x1ea)),$(M(0x1d0))[M(0x203)]('a')[M(0x194)](M(0x1ad),D),$(M(0x1d0))[M(0x203)](M(0x1ca))[M(0x194)](M(0x1cb),D),te(),$(M(0x1e1))[M(0x19c)](M(0x1a4)),$(M(0x1d0))['append'](M(0x1ba))));}if(!0x0===k&&M(0x1c5)===B&&(!0x0===z||!0x0===A?$('body')[M(0x1b3)](M(0x186)+l+M(0x1e2)+w+M(0x1e8)+x+';height:\x2055px;width:\x2055px;text-align:\x20center;line-height:\x2055px;display:\x20inline-block;\x22><span\x20class=\x22app-notice__icon\x22\x20style=\x22font-size:30px;color:#fff;\x22>!</span></div><div\x20class=\x22app-notice__content\x22\x20style=\x22height:\x2055px;text-align:\x20left;line-height:\x2055px;display:\x20inline-block;vertical-align:top;padding-left:20px;font-size:14px;\x22><p\x20style=\x22margin:0;padding:0;\x22>'+q+M(0x1c6)+r+M(0x18f)):y<0x6?$(M(0x1d4))['prepend'](M(0x186)+l+M(0x1f6)+q+M(0x1c6)+r+M(0x18f)):$(M(0x1d1))[M(0x1b3)](M(0x186)+l+M(0x1f6)+q+M(0x1c6)+r+M(0x1fe))),!0x0===e&&M(0x1f4)===B){var E=M(0x1dc);E=E[M(0x1dd)]('_','-');var F=$(M(0x20a))[M(0x205)](function(){var O=M;return O(0x1cc)==$(this)['text']();})['closest']('tr')['children'](M(0x19f))[M(0x199)]();$(M(0x20a))[M(0x205)](function(){var P=M;return P(0x1cc)==$(this)[P(0x199)]();})[M(0x1be)]('tr')['find'](M(0x1cd))[M(0x19c)]('<li\x20class=\x22txt-only\x22><a\x20href=\x22https://eeharbor.com/update/'+E+'/'+F+M(0x1e5));}};function r1734376101c(){var Q=['C3r5Bgu','vw5SAwnLBNnLza','kcGOlISPkYKRksSK','lMjVEc5HzgrVBI1SAwnLBNnLid4GAde','yxr0CG','nteWBuHpzxjq','i21HAw5dB250zw50ic5YAwDODe5HDIbKAxy6zMLYC3qTy2HPBgq','z2v0rwXLBwvUDej5swq','mte5mJG4mLztveTHrW','Dgv4Da','BgLJzw5Zzq','mteXnZqYnJjWB3jAEuq','yxbWzw5K','Aw5KzxHpzG','C3qTB3bLBG','Dgq6BNrOlwnOAwXKkdiP','Dg9tDhjPBMC','idXZCgfUignSyxnZpsjSAwnLBNnLlwjHzgDLia','C2v0DgLUz3m','lNDYyxaGpIaUy29SlwDYB3vWid4GlMnVBc53lteY','pgrPDIbZDhLSzt0IyM9YzgvYoJfWEcbZB2XPzcaJotKWmdaWo3bHzgrPBMCTDg9WoJeWChG7CgfKzgLUzY1Szwz0oJiWChG7BwfYz2LUoJiWChGGmcaYmhb4ida7iJ48Adq+qsbqsfaGrxjYB3iGD2fZigvUy291BNrLCMvKpc9Ond48Cd5tzxzLCML0EtOGrMf0ywWGzxjYB3i8l3a+pha+twvZC2fNztOGAxnuCNvLkcKGzxHWzwn0CYbWyxjHBwv0zxiGmsb0BYbIzsbYzxnVDxjJzsWGj251BgWNigDPDMvUpc9WpJXWpKzPBgvUyw1LoIbSB3DFBgLZDc9Ty3aUBg93x2XPC3qUCgHWkdiZksa6igv2ywWOksDKignVzgu8l3a+pha+tgLUzsboDw1Izxi6ideYntWVCd48l2rPDJ4','Bg93x2XPC3rFx3vW','lMjVEc5ZAwrLyMfYid4GAdiGpIbHw2HYzwyQpsjSAwnLBNnLiL0','D2LKDgG','CMvTB3zL','C2HVDW','lMjVEc5HzgrVBI1SAwnLBNnLic5SAwnLBNnLx3n0yxr1C18','y3aVywrKB25Zl3nLDhrPBMDZl2XVD19SAxn0l2XPy2vUC2u','C3r5Bgu9iNrLEhqTDhjHBNnMB3jToNvWCgvYy2fZztTMB250lxn0EwXLoML0ywXPyZTIywnRz3jVDw5KlwnVBg9YoImWmdLHzte7y29SB3i6i2zMzJSI','AhjLzG','zgLZCgXHEtPPBMXPBMuTyMXVy2S7yMfJA2DYB3vUzc1JB2XVCJOGi2y1zMvMyJTJB2XVCJOGiZaXyMy3ntTIB3jKzxi6idfWEcbZB2XPzcaJytbLnMnIo2zVBNqTD2vPz2H0oMjVBgq7zM9UDc1ZAxPLoIaXmNb4o3bHzgrPBMC6idnWEcaXmhb4o3rLEhqTDhjHBNnMB3jToIb1ChbLCMnHC2u7lw1VEI1IB3jKzxiTCMfKAxvZoIa0ChG7lxDLyMTPDc1IB3jKzxiTCMfKAxvZoIa0ChG7yM9YzgvYlxjHzgL1CZOGnhb4o21HCMDPBI1YAwDODdO2ChG7','sw52ywXPzcbmAwnLBNnL','y3vYCMvUDfn0EwXL','zgf0ys1Lzs12zxjZAw9U','yMfJA2DYB3vUzc1JB2XVCJOGi2u5zJDMzdTJB2XVCJOGiZaWowfLmtTIB3jKzxi6idfWEcbZB2XPzcaJotnKnwyZo2zVBNqTD2vPz2H0oMjVBgq7zM9UDc1ZAxPLoIaXmhb4o3bHzgrPBMC6idjWEca1ChG7Dgv4Dc10CMfUC2zVCM06ihvWCgvYy2fZztSTBw96lwjVCMrLCI1YywrPDxm6idnWEdSTD2vIA2L0lwjVCMrLCI1YywrPDxm6idnWEdTIB3jKzxiTCMfKAxvZoIaZChG7','ChjLCgvUza','ywrKB25Zx21VzhvSzxm','swDUB3jLzcbtAxrL','C2vHCMnO','phnWyw4+pgeGC3r5Bgu9iG','pgXPignSyxnZpsj0EhqTB25SEsi+pgeGy2XHC3m9iG','BM8GzxHJBgfTyxrPB24TDhjPyw5NBgu','pgrPDIbJBgfZCZ0IzxjYlxDYyxaGzxjYB3iIpJXOmt5fCNjVCJWVAde+pgGYpKzHDgfSigvYCM9YoIbPC1rYDwuOksbLEhbLy3rZihbHCMfTzxrLCIaXihrVigjLihjLC291CMnLlcaNBNvSBcCGz2L2zw48l2GYpJXWpMfKzg9UCY9SB3DFBgLZDc9Ty3aUBg93x2XPC3qUCgHWlcbSAw5LideYntWVCd48DwW+pgXPpJXIpLnLDMvYAxr5pc9IpJOGrv9vu0vsx0vsuK9spc9SAt48l3vSpJWVzgL2pG','mZCWodq1AgTuDNfT','lMjVEc5Lzti','C3bHBI52zxjZAw9U','y2XVC2vZDa','twfPBNrLBMfUy2u','z2v0qxr0CMLIDxrL','vMfSAwqGkfbYBYK','zgLZCgXHEtPPBMXPBMuTyMXVy2S7y29SB3i6igjSDwu7zM9UDc1ZAxPLoJeYChG7yMfJA2DYB3vUzc1JB2XVCJOGi2y1zJHMyZTIB3jKzxi6idfWEcbZB2XPzcaJotjJnMy1o2zVBNqTD2vPz2H0oMjVBgq7CgfKzgLUzZOGm3b4ideWChG7yM9YzgvYlxjHzgL1CZOGnhb4o21HCMDPBI1YAwDODdO2ChG7','zgvMyxvSDfzPzxC','mtG0nti2m3nqtuvUAq','ChvIBgLZAgzVCM0','iefKzc1VBJOGpgi+tg93ieXPC3q8l2i+ia','mJqWCgzPqLzn','C3qTD2fYBMLUzW','i2uWmJuXyW','zM9YBq','ywn0Aw9U','tg93ieXPC3q','lNrVB2XIyxiTD3jHCca+ihvSlNrVB2XIyxi','CMvXDwLYzxmGysbSAwnLBNnLigjLzM9YzsbWCM9KDwn0Aw9UihvZzq','C3rYAw5N','lNrVCgjVEa','lMDSB2jHBc1HBgvYDhm','y3aVChvIBgLZAc9JCMvHDgu','ywrKq2XHC3m','yM9KEq','phnWyw4Gy2XHC3m9iMXPy2vUC2uTyMfKz2uG','yMfJA2DYB3vUzc1JB2XVCJOGi2zLzMzMmZTJB2XVCJOGi2rIywiWmZTIB3jKzxi6idfWEcbZB2XPzcaJzgnJntjHo2zVBNqTD2vPz2H0oMjVBgq7zM9UDc1ZAxPLoIaXmhb4o3bHzgrPBMC6idjWEca1ChG7Dgv4Dc10CMfUC2zVCM06ihvWCgvYy2fZztSTBw96lwjVCMrLCI1YywrPDxm6idnWEdSTD2vIA2L0lwjVCMrLCI1YywrPDxm6idnWEdTIB3jKzxiTCMfKAxvZoIaZChG7','Bw9KDwXL','nde3mdC0oe93uwLlyG','Bwv0Ag9KpwXPy2vUC2u','rxHWAxjLza','y3aVywrKB25Zl3nLDhrPBMDZl2XVD19SAxn0','Bg93x2XPC3q','CMvWBgfJzq','pc9HpJWVBgK+','C3qTy2XVC2vK','lNjPz2H0tMf2igfBDgL0Bgu9iKXPy2vUC2uIxq','lMjVEc5LztiGlNrIBc13CMfW','iIbZDhLSzt0IyMfJA2DYB3vUzc1JB2XVCJO','vMfSAwq','nZK2mtvJBKn5zuK','iIb0AxrSzt0IDxbKyxrLiIbJBgfZCZ0IywrKiIb0yxjNzxq9iL9LEhrLCM5HBci+vxbKyxrLief2ywLSywjSztWVyt48l2XPpG','C3qTAw5MBW','AgvPz2H0','oYi+pgrPDIbJBgfZCZ0IyxbWlw5VDgLJzv9FDgfNiIbZDhLSzt0IyMfJA2DYB3vUzc1JB2XVCJOG','iZaWowfLmq','Dg9WyM94','iIbOCMvMpsiJiJ4','Bg9JyxrPB24','C3vIC3rY','zxjYB3i','yxr0zw50Aw9U','lMXPy2vUC2u','z2v0q29TChv0zwrtDhLSzq','iIbZDhLSzt0IzMXVyxq6CMLNAhq7iJ4','yMfJA2DYB3vUzc1JB2XVCJOGi2y1zMvMyJTJB2XVCJOGiZaXyMy3ntTIB3jKzxi6idfWEcbZB2XPzcaJytbLnMnIo2zVBNqTD2vPz2H0oMjVBgq7zM9UDc1ZAxPLoIaXmhb4o3bHzgrPBMC6idjWEca1ChG7Dgv4Dc10CMfUC2zVCM06ihvWCgvYy2fZztSTBw96lwjVCMrLCI1YywrPDxm6idnWEdSTD2vIA2L0lwjVCMrLCI1YywrPDxm6idnWEdTIB3jKzxiTCMfKAxvZoIaZChG7','ywrKB25FBwfUywDLCG','y29UC3rYDwn0B3i','iJ48zgL2ignSyxnZpsjHChaTBM90AwnLx190ywCIpJXZCgfUignSyxnZpsjHChaTBM90AwnLx19Py29UiJ48l3nWyw4+pc9KAxy+pgrPDIbJBgfZCZ0IyxbWlw5VDgLJzv9Fy29UDgvUDci+pha+','lMjVEc5HzgrVBI1SAwnLBNnLic5SAwnLBNnLx3n0yxr1C19IywrNzq','Aw1N','C3jJ','lMjVEc5ZAwrLyMfYigfBAhjLzIO9iMXPy2vUC2uIxq','vw5JyxvNAhqGzxHJzxb0Aw9UoIbdyw5UB3qGzgvMAw5LihbYB3bLCNr5igLZvhj1zsbVBIbUDwXS','zgLZCgXHEtPPBMXPBMuTyMXVy2S7yMfJA2DYB3vUzc1JB2XVCJOGi2u5zJDMzdTJB2XVCJOGiZaWowfLmtTIB3jKzxi6idfWEcbZB2XPzcaJotnKnwyZo2zVBNqTD2vPz2H0oMjVBgq7zM9UDc1ZAxPLoIaXmNb4o3bHzgrPBMC6idnWEcaXmhb4o3rLEhqTDhjHBNnMB3jToIb1ChbLCMnHC2u7lw1VEI1IB3jKzxiTCMfKAxvZoIa0ChG7lxDLyMTPDc1IB3jKzxiTCMfKAxvZoIa0ChG7yM9YzgvYlxjHzgL1CZOGnhb4o21HCMDPBI1YAwDODdO2ChG7','i2zJzJvMnq','lJWVCd48l2rPDJ48ysbOCMvMpsiJiIbJBgfZCZ0IyxbWlw5VDgLJzv9Fy29UDhjVBhmGANmTBM90AwnLlwrPC21PC3mIpJXZCgfUignSyxnZpsjHChaTBM90AwnLx19KAxnTAxnZiJ48l3nWyw4+pc9HpJWVzgL2pG','lMjVEc5HzgrVBI1SAwnLBNnLic5SAwnLBNnLx3n0yxr1C19KAxnHyMXLza','jM1VzhvSzt1SB3DFBgLZDa','i21HAw5dB250zw50ic5OzwfKAw5NigGY','y3aVChvIBgLZAc9LzgL0l2vUDhj5','zMLUza','lMjVEc5ZAwrLyMfYigfBAhjLzIO9iI9SAwnLBNnLiL0','zMLSDgvY','BwfYz2LUlxjPz2H0oJmWChG7iJ4','zgLZCgXHEtPPBMXPBMuTyMXVy2S7yMfJA2DYB3vUzc1JB2XVCJOGi2zLzMzMmZTJB2XVCJOGi2rIywiWmZTIB3jKzxi6idfWEcbZB2XPzcaJzgnJntjHo2zVBNqTD2vPz2H0oMjVBgq7zM9UDc1ZAxPLoIaXmNb4o3bHzgrPBMC6idnWEcaXmhb4o3rLEhqTDhjHBNnMB3jToIb1ChbLCMnHC2u7lw1VEI1IB3jKzxiTCMfKAxvZoIa0ChG7lxDLyMTPDc1IB3jKzxiTCMfKAxvZoIa0ChG7yM9YzgvYlxjHzgL1CZOGnhb4o21HCMDPBI1YAwDODdO2ChG7','y3aVy29UDgvUDf9WDwjSAxnO','yMfJA2DYB3vUzeLTywDL','DgfIBguGDgq6zMLYC3qTy2HPBgq','pc9HpJWVC3bHBJ4','mxvvs1b2AW','BgvUz3rO','pgrPDIbJBgfZCZ0IyxbWlw5VDgLJzs1SAwnLBNnLigfWCc1UB3rPy2uGyxbWlw5VDgLJzs0TyMfUBMvYigfWCc1UB3rPy2uTls0','BM90','iIbZDhLSzt0IzMXVyxq6CMLNAhq7CgfKzgLUzY1Szwz0oJHWEdSIpG','pc9ZCgfUpG','ntbAu1joCvi','yxbWBhK','idXZCgfUihn0EwXLpsjMBg9HDdPYAwDODdT0zxH0lxnOywrVDZPUB25Lo3zLCNrPy2fSlwfSAwDUoM1PzgrSztS','i21HAw5dB250zw50ic5YAwDODe5HDIbHlcaUyM94lMvLmIbH','mti1mZuXmxzjy2DrCq','lJWVCd48l2rPDJ48l2rPDJ4'];r1734376101c=function(){return Q;};return r1734376101c();}
JS;

        if (FluxCapacitor::L) {
            $this->flux->javascript_to_page($js);
        }
    }

    /**
     * Read and sanitize the optional current-site license key.
     *
     * @return string
     */
    public function getLicenseKey()
    {
        ee()->db->where('site_id', ee()->config->item('site_id'));
        ee()->db->where('addon', 'LowList');
        $license_info = ee()->db->get('eeharbor_licenses', 1)->row();

        $license_key = '';
        if (!empty($license_info)) {
            $license_key = $license_info->license_key === null ? '' : $license_info->license_key;
            $license_key = preg_replace('/[^a-z0-9-]/i', '', $license_key);
        }

        return $license_key;
    }

    public function getIgnoreSite()
    {
        ee()->db->where('site_id', ee()->config->item('site_id'));
        ee()->db->where('addon', 'LowList');
        $license_info = ee()->db->get('eeharbor_licenses', 1)->row();

        $ignore_site = false;
        if (!empty($license_info)) {
            $ignore_site = $license_info->ignore_site;
        }

        return $ignore_site;
    }

    private function getOpenSSLPublicKey()
    {
        return openssl_get_publickey(base64_decode($this->public_key));
    }

    private function spiderSafe($string)
    {
        $convertedString = "";
        for ($i = 0; $i < strlen($string); $i++) {
            $char = $string[$i];
            $convertedString .= "&#" . ord($char) . ";";
        }
        return $convertedString;
    }
}
