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
 * \file    view/siteaudit/siteaudit_import.php
 * \ingroup doliagency
 * \brief   Audit campaign: a list of sites to audit, then the progress of their audits
 */

// Load DoliAgency environment
if (file_exists('../../doliagency.main.inc.php')) {
    require_once __DIR__ . '/../../doliagency.main.inc.php';
} elseif (file_exists('../../../doliagency.main.inc.php')) {
    require_once __DIR__ . '/../../../doliagency.main.inc.php';
} else {
    die('Include of doliagency main fails');
}

// Load DoliAgency libraries
dol_include_once('/doliagency/class/siteaudit.class.php');
dol_include_once('/doliagency/lib/doliagency_siteaudit.lib.php');

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $user;

// Load translation files required by the page
saturne_load_langs();

// Get parameters
$action   = GETPOST('action', 'aZ09');
$campaign = GETPOST('campaign', 'alphanohtml');
$siteList = GETPOST('site_list', 'restricthtml');
// The progress of a campaign is a plain link, without action: a GET action needs a token from CSRF protection level 3
$shownCampaign = GETPOST('campaign', 'alphanohtml', 1);
// Or the progress of audits run again from the list
$shownAudits = array_values(array_filter(array_map('intval', explode(',', GETPOST('audits', 'alphanohtml', 1)))));

// Initialize technical objects
$object = new SiteAudit($db);

$hookmanager->initHooks(['siteauditimport']);

// Security check
$permissiontoadd = $user->hasRight('doliagency', 'siteaudit', 'write');
saturne_check_access($permissiontoadd);

/*
 * Actions
 */

$parameters = [];
$resHook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($resHook) && $action == 'add_campaign') {
    $text     = '';
    $fileName = '';
    if (!empty($_FILES['site_file']['tmp_name']) && is_uploaded_file($_FILES['site_file']['tmp_name'])) {
        $fileName = dol_sanitizeFileName($_FILES['site_file']['name']);
        $raw      = (string) file_get_contents($_FILES['site_file']['tmp_name']);
        // Excel exports are often in Windows-1252
        $text = mb_check_encoding($raw, 'UTF-8') ? $raw : mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }
    $sites = SiteAudit::parseSiteList($text . "\n" . $siteList);

    if (empty($sites)) {
        setEventMessages($langs->trans('AuditImportNoSite'), [], 'errors');
        $action = '';
    } else {
        $campaign = trim($campaign) !== '' ? $campaign : trim(($fileName !== '' ? $fileName . ' - ' : '') . dol_print_date(dol_now(), 'dayhour', 'tzuser'));
        $campaign = dol_trunc($campaign, 120, 'right', 'UTF-8', 1);

        $error = 0;
        $db->begin();
        foreach ($sites as $site) {
            $siteAudit            = new SiteAudit($db);
            $siteAudit->url       = $site['url'];
            $siteAudit->label     = $site['label'];
            $siteAudit->firstname = $site['firstname'];
            $siteAudit->lastname  = $site['lastname'];
            $siteAudit->email     = $site['email'];
            $siteAudit->campaign  = $campaign;
            $siteAudit->status    = SiteAudit::STATUS_PENDING;
            if ($siteAudit->create($user) <= 0) {
                setEventMessages($siteAudit->error, $siteAudit->errors, 'errors');
                $error++;
                break;
            }
        }
        if ($error) {
            $db->rollback();
            $action = '';
        } else {
            $db->commit();
            setEventMessages($langs->trans('AuditImportCreated', count($sites)), []);
            header('Location: ' . $_SERVER['PHP_SELF'] . '?campaign=' . urlencode($campaign));
            exit;
        }
    }
}

/*
 * View
 */

$title = $langs->trans('NewAuditCampaign');
saturne_header(0, '', $title, '', '', 0, 0, [], [], '', 'mod-' . $object->module . '-' . $object->element);

if ($shownCampaign !== '' || !empty($shownAudits)) {
    if (!empty($shownAudits)) {
        $progressTitle = $langs->trans('AuditRerunTitle', count($shownAudits));
        $listUrl       = dol_buildpath('/doliagency/view/siteaudit/siteaudit_list.php', 1);
        $filter        = 't.rowid IN (' . $db->sanitize(implode(',', $shownAudits)) . ')';
    } else {
        $progressTitle = $shownCampaign;
        $listUrl       = dol_buildpath('/doliagency/view/siteaudit/siteaudit_list.php', 1) . '?search_campaign=' . urlencode($shownCampaign);
        $filter        = "t.campaign = '" . $db->escape($shownCampaign) . "'";
    }
    $siteAudits = $object->fetchAll('ASC', 'rowid', 0, 0, ['customsql' => $filter . ' AND t.status >= 0']);
    $siteAudits = is_array($siteAudits) ? $siteAudits : [];

    $done = 0;
    foreach ($siteAudits as $siteAudit) {
        if (in_array((int) $siteAudit->status, [SiteAudit::STATUS_DONE, SiteAudit::STATUS_UNREACHABLE])) {
            $done++;
        }
    }
    $runningStatus = (new SiteAudit($db))->LibStatut(SiteAudit::STATUS_RUNNING, 5);

    require_once __DIR__ . '/../../core/tpl/siteaudit/siteaudit_import_progress.tpl.php';
} else {
    require_once __DIR__ . '/../../core/tpl/siteaudit/siteaudit_import_form.tpl.php';
}

// End of page
llxFooter();
$db->close();
