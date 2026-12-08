<?php

/* Copyright (C) 2026 Eoxia <dev@eoxia.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 *  \defgroup doliagency     Module DoliAgency
 *  \brief    DoliAgency module descriptor
 *
 *  \file     core/modules/modDoliAgency.class.php
 *  \ingroup  doliagency
 *  \brief    Description and activation file for module DoliAgency
 */

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/modules/DolibarrModules.class.php';

/**
 * Description and activation class for module DoliAgency
 */
class modDoliAgency extends DolibarrModules
{
    /**
     * @var int[] Minimum version of Saturne required by module, same format as need_dolibarr_version: checked by init() and by the Saturne index page
     */
    public $need_saturne_version = [23, 6];

    /**
     * Constructor. Define names, constants, directories, boxes, permissions
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        global $langs, $conf;
        $this->db = $db;

        if (file_exists(dol_buildpath('/saturne/lib/saturne_functions.lib.php'))) {
            dol_include_once('/saturne/lib/saturne_functions.lib.php');
            saturne_load_langs(['doliagency@doliagency']);
        } else {
            $this->error++;
            $this->errors[] = $langs->trans('activateModuleDependNotSatisfied', 'DoliAgency', 'Saturne');
        }

        // ID for module (must be unique)
        $this->numero = 436390;

        // Key text used to identify module (for permissions, menus, etc...)
        $this->rights_class = 'doliagency';

        $this->family          = '';
        $this->module_position = '';
        $this->familyinfo      = ['Eoxia' => ['position' => '01', 'label' => 'Eoxia']];

        // Module label (no space allowed), used if translation string 'ModuleDoliAgencyName' not found
        $this->name = preg_replace('/^mod/i', '', get_class($this));

        $this->description     = $langs->trans('DoliAgencyDescription');
        $this->descriptionlong = $langs->trans('DoliAgencyDescriptionLong');

        $this->editor_name = 'Eoxia';
        $this->editor_url  = 'https://eoxia.com';

        $this->version = '1.2.0';

        $this->const_name = 'MAIN_MODULE_' . strtoupper($this->name);

        $this->picto = 'doliagency_color@doliagency';

        $this->module_parts = [
            'triggers'          => 0,
            'login'             => 0,
            'substitutions'     => 0,
            'menus'             => 0,
            'tpl'               => 0,
            'barcode'           => 0,
            'models'            => 1,
            'printing'          => 0,
            'theme'             => 0,
            'css'               => [],
            'js'                => [],
            // elementproperties: the inline edit of the Saturne list finds the class of the site audits
            'hooks'             => ['siteauditlist', 'elementproperties'],
            'moduleforexternal' => 0
        ];

        // Data directories to create when module is enabled
        $this->dirs = ['/doliagency/temp'];

        // Config pages
        $this->config_page_url = ['setup.php@doliagency'];

        $this->hidden = false;

        // The audit creates prospects and opportunities: third parties and projects must be on
        $this->depends      = ['modSaturne', 'modSociete', 'modProjet'];
        $this->requiredby   = [];
        $this->conflictwith = [];

        $this->langfiles = ['doliagency@doliagency'];

        $this->phpmin                = [7, 4];
        $this->need_dolibarr_version = [20, 0];
        $this->max_dolibarr_version  = [24, 0];

        $this->warnings_activation     = [];
        $this->warnings_activation_ext = [];

        $i = 0;
        $this->const = [
            // CONST MODULE
            $i++ => ['DOLIAGENCY_VERSION', 'chaine', $this->version, '', 0, 'current'],
            $i++ => ['DOLIAGENCY_DB_VERSION', 'chaine', $this->version, '', 0, 'current'],
            $i++ => ['DOLIAGENCY_SHOW_PATCH_NOTE', 'integer', 1, '', 0, 'current'],

            // CONST SITE AUDIT
            $i++ => ['DOLIAGENCY_SITEAUDIT_ADDON', 'chaine', 'mod_siteaudit_standard', '', 0, 'current'],

            // CONST SITE AUDIT DOCUMENT : the report of the audit, as a PDF
            $i++ => ['DOLIAGENCY_SITEAUDITDOCUMENT_ADDON', 'chaine', 'mod_siteauditdocument_standard', '', 0, 'current'],
            $i++ => ['DOLIAGENCY_SITEAUDITDOCUMENT_DEFAULT_MODEL', 'chaine', 'siteauditdocument', '', 0, 'current'],

            // CONST DOLIBARR : an opportunity is a project that uses the opportunity fields
            $i   => ['PROJECT_USE_OPPORTUNITIES', 'integer', 1, '', 0, 'current']
        ];

        if (!isset($conf->doliagency) || !isset($conf->doliagency->enabled)) {
            $conf->doliagency = new stdClass();
            $conf->doliagency->enabled = 0;
        }

        $this->tabs = [];

        $this->dictionaries = [];

        $this->boxes = [];

        // Audits left pending (browser closed during a campaign) are finished in the background
        $this->cronjobs = [
            0 => [
                'label'         => 'DoliAgencyRunPendingAudits',
                'jobtype'       => 'method',
                'class'         => '/doliagency/class/siteaudit.class.php',
                'objectname'    => 'SiteAudit',
                'method'        => 'runPendingAudits',
                'parameters'    => '',
                'comment'       => 'DoliAgencyRunPendingAuditsComment',
                'frequency'     => 10,
                'unitfrequency' => 60,
                'status'        => 1,
                'test'          => 'isModEnabled(\'doliagency\')',
                'priority'      => 50
            ]
        ];

        // Permissions provided by this module
        $this->rights = [];
        $r = 0;

        /* DOLIAGENCY PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->trans('LireModule', 'DoliAgency');
        $this->rights[$r][4] = 'lire';
        $this->rights[$r][5] = 1;
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->trans('ReadModule', 'DoliAgency');
        $this->rights[$r][4] = 'read';
        $this->rights[$r][5] = 1;
        $r++;

        /* SITE AUDIT PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadObjects', $langs->transnoentities('SiteAudits'));
        $this->rights[$r][4] = 'siteaudit';
        $this->rights[$r][5] = 'read';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('CreateObjects', $langs->transnoentities('SiteAudits'));
        $this->rights[$r][4] = 'siteaudit';
        $this->rights[$r][5] = 'write';
        $r++;
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('DeleteObjects', $langs->transnoentities('SiteAudits'));
        $this->rights[$r][4] = 'siteaudit';
        $this->rights[$r][5] = 'delete';
        $r++;

        /* ADMINPAGE PANEL ACCESS PERMISSIONS */
        $this->rights[$r][0] = $this->numero . sprintf('%02d', $r + 1);
        $this->rights[$r][1] = $langs->transnoentities('ReadAdminPage', 'DoliAgency');
        $this->rights[$r][4] = 'adminpage';
        $this->rights[$r][5] = 'read';

        // Main menu entries to add
        $this->menu = [];
        $r = 0;

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=doliagency',
            'type'     => 'top',
            'titre'    => $langs->trans('DoliAgency'),
            'prefix'   => '<i class="fas fa-globe pictofixedwidth"></i>',
            'mainmenu' => 'doliagency',
            'leftmenu' => '',
            'url'      => '/doliagency/doliagencyindex.php',
            'langs'    => 'doliagency@doliagency',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'doliagency\')',
            'perms'    => '$user->hasRight(\'doliagency\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=doliagency',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('SiteAudits'),
            'prefix'   => '<i class="fas fa-search pictofixedwidth"></i>',
            'mainmenu' => 'doliagency',
            'leftmenu' => 'siteaudit',
            'url'      => '/doliagency/view/siteaudit/siteaudit_list.php',
            'langs'    => 'doliagency@doliagency',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'doliagency\')',
            'perms'    => '$user->hasRight(\'doliagency\', \'siteaudit\', \'read\')',
            'target'   => '',
            'user'     => 0,
        ];

        $this->menu[$r++] = [
            'fk_menu'  => 'fk_mainmenu=doliagency,fk_leftmenu=siteaudit',
            'type'     => 'left',
            'titre'    => $langs->transnoentities('NewAuditCampaign'),
            'mainmenu' => 'doliagency',
            'leftmenu' => 'siteaudit_import',
            'url'      => '/doliagency/view/siteaudit/siteaudit_import.php',
            'langs'    => 'doliagency@doliagency',
            'position' => 1000 + $r,
            'enabled'  => 'isModEnabled(\'doliagency\')',
            'perms'    => '$user->hasRight(\'doliagency\', \'siteaudit\', \'write\')',
            'target'   => '',
            'user'     => 0,
        ];
    }

    /**
     * Function called when module is enabled
     * The init function add constants, boxes, permissions and menus (defined in constructor) into Dolibarr database
     * It also creates data directories
     *
     * @param  string     $options Options when enabling module ('', 'noboxes')
     * @return int                 1 if OK, 0 if KO
     * @throws Exception
     */
    public function init($options = ''): int
    {
        global $conf, $langs;

        // Saturne provides the functions used below : refuse the activation rather than a fatal error when it is missing
        if (!function_exists('saturne_load_langs')) {
            $this->error = $langs->trans('activateModuleDependNotSatisfied', $this->name, 'modSaturne', $this->name);
            return -1;
        }

        // Saturne ships separately: refuse one older than need_saturne_version, it lacks functions this release calls
        require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
        dol_include_once('/saturne/core/modules/modSaturne.class.php');
        $saturneVersion = class_exists('modSaturne') ? (new modSaturne($this->db))->version : '';
        if (versioncompare(explode('.', $saturneVersion), $this->need_saturne_version) < 0) {
            $langs->load('admin');
            $this->error = $langs->trans('activateModuleDependNotSatisfied', $this->name, 'modSaturne >= ' . versiontostring($this->need_saturne_version) . ' (' . ($saturneVersion ?: '-') . ')', $this->name);
            return -1;
        }

        $this->remove($options);

        $sql = [];

        $result = $this->_load_tables('/doliagency/sql/');
        if ($result < 0) {
            return -1;
        }

        dolibarr_set_const($this->db, 'DOLIAGENCY_VERSION', $this->version, 'chaine', 0, '', $conf->entity);
        dolibarr_set_const($this->db, 'DOLIAGENCY_DB_VERSION', $this->version, 'chaine', 0, '', $conf->entity);

        // Report of the audit: the PDF model offered by the files box of the card
        delDocumentModel('siteauditdocument', 'siteauditdocument');
        addDocumentModel('siteauditdocument', 'siteauditdocument', $langs->transnoentities('SiteAuditReport'));

        return $this->_init($sql, $options);
    }

    /**
     * Function called when module is disabled
     * Remove from database constants, boxes and permissions from Dolibarr database
     * Data directories are not deleted
     *
     * @param  string $options Options when enabling module ('', 'noboxes')
     * @return int             1 if OK, 0 if KO
     */
    public function remove($options = ''): int
    {
        $sql = [];
        return $this->_remove($sql, $options);
    }
}
