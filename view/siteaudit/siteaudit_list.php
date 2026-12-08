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
 * \file    view/siteaudit/siteaudit_list.php
 * \ingroup doliagency
 * \brief   List page for site audits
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
$action     = GETPOSTISSET('action') ? GETPOST('action', 'aZ09') : 'view';
$massaction = GETPOST('massaction', 'alpha');

// Get list parameters
$toselect                                   = [];
[$confirm, $contextpage, $optioncss, $mode] = ['', '', '', ''];
$listParameters                             = saturne_load_list_parameters(basename(dirname(__FILE__)));
foreach ($listParameters as $listParameterKey => $listParameter) {
    $$listParameterKey = $listParameter;
}

// Get pagination parameters
[$limit, $page, $offset] = [0, 0, 0];
[$sortfield, $sortorder] = ['', ''];
$paginationParameters    = saturne_load_pagination_parameters();
foreach ($paginationParameters as $paginationParameterKey => $paginationParameter) {
    $$paginationParameterKey = $paginationParameter;
}

// Initialize technical objects
$object      = new SiteAudit($db);
$extrafields = new ExtraFields($db);

// Initialize view objects
$form = new Form($db);

$hookmanager->initHooks([$contextpage, 'siteauditlist']);

$extrafields->fetch_name_optionals_label($object->table_element);
$search_array_options = $extrafields->getOptionalsFromPost($object->table_element, '', 'search_');

// Default sort order: the last audits first
if (!$sortfield) {
    $sortfield = 't.date_creation';
}
if (!$sortorder) {
    $sortorder = 'DESC';
}

// Initialize array of search criterias
$searchAll = trim(GETPOST('search_all'));
$search    = [];
foreach ($object->fields as $key => $val) {
    if (GETPOST('search_' . $key, 'alpha') !== '') {
        $search[$key] = GETPOST('search_' . $key, 'alpha');
    }
    if (isset($val['type']) && in_array($val['type'], ['date', 'datetime', 'timestamp'])) {
        $search[$key . '_dtstart'] = dol_mktime(0, 0, 0, GETPOSTINT('search_' . $key . '_dtstartmonth'), GETPOSTINT('search_' . $key . '_dtstartday'), GETPOSTINT('search_' . $key . '_dtstartyear'));
        $search[$key . '_dtend']   = dol_mktime(23, 59, 59, GETPOSTINT('search_' . $key . '_dtendmonth'), GETPOSTINT('search_' . $key . '_dtendday'), GETPOSTINT('search_' . $key . '_dtendyear'));
    }
}

// List of fields to search into when doing a "search in all"
$fieldsToSearchAll = [];
foreach ($object->fields as $key => $val) {
    if (!empty($val['searchall'])) {
        $fieldsToSearchAll['t.' . $key] = $val['label'];
    }
}

// Definition of array of fields for columns
$arrayfields = [];
foreach ($object->fields as $key => $val) {
    if (!empty($val['visible'])) {
        $visible = (int) dol_eval($val['visible']);
        $arrayfields['t.' . $key] = [
            'label'    => $val['label'],
            'checked'  => (($visible < 0) ? 0 : 1),
            'enabled'  => ($visible != 3 && dol_eval($val['enabled'])),
            'position' => $val['position'],
            'help'     => $val['help'] ?? '',
        ];
    }
}

// Extra fields
require_once DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_list_array_fields.tpl.php';

$object->fields = dol_sort_array($object->fields, 'position');
$arrayfields    = dol_sort_array($arrayfields, 'position');

// Permissions
$permissiontoread   = $user->hasRight('doliagency', 'siteaudit', 'read');
$permissiontoadd    = $user->hasRight('doliagency', 'siteaudit', 'write');
$permissiontodelete = $user->hasRight('doliagency', 'siteaudit', 'delete');

// Security check
saturne_check_access($permissiontoread, $object);

/*
 * Actions
 */

$parameters = ['arrayfields' => &$arrayfields];
$resHook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($resHook)) {
    // Selection of new fields
    require_once DOL_DOCUMENT_ROOT . '/core/actions_changeselectedfields.inc.php';

    // Purge search criteria
    if (GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')) {
        foreach ($object->fields as $key => $val) {
            $search[$key] = '';
            if (isset($val['type']) && in_array($val['type'], ['date', 'datetime', 'timestamp'])) {
                $search[$key . '_dtstart'] = '';
                $search[$key . '_dtend']   = '';
            }
        }
        $searchAll            = '';
        $toselect             = [];
        $search_array_options = [];
    }
    if (
        GETPOST('button_removefilter_x', 'alpha') || GETPOST('button_removefilter.x', 'alpha') || GETPOST('button_removefilter', 'alpha')
        || GETPOST('button_search_x', 'alpha') || GETPOST('button_search.x', 'alpha') || GETPOST('button_search', 'alpha')
    ) {
        $massaction = '';
    }

    if (!GETPOST('confirmmassaction', 'alpha') && $massaction != 'presend' && $massaction != 'confirm_presend') {
        $massaction = '';
    }

    // Audit the checked sites again: back in the queue, then run from the page of progress (else by the scheduled job)
    if ($massaction == 'rerun_audits' && $permissiontoadd && !empty($toselect)) {
        $queued = $object->queueAudits($toselect);
        setEventMessages($langs->trans('AuditRerunQueued', count($queued)), [], !empty($queued) ? 'mesgs' : 'warnings');
        header('Location: ' . dol_buildpath('/doliagency/view/siteaudit/siteaudit_import.php', 1) . '?audits=' . implode(',', array_map('intval', $toselect)));
        exit;
    }

    // Mass sending of the proposed mails: only the audits done, with an address, and not sent yet
    if ($action == 'send_audit_emails' && $confirm == 'yes' && $permissiontoadd && !empty($toselect)) {
        $senderKey = GETPOST('doliagency_sender', 'alphanohtml');
        $sent      = 0;
        $skipped   = 0;
        $failures  = [];
        foreach ($toselect as $toselectId) {
            $siteAudit = new SiteAudit($db);
            if ($siteAudit->fetch((int) $toselectId) <= 0 || (int) $siteAudit->status !== SiteAudit::STATUS_DONE || $siteAudit->getRecipientEmail() === '' || !empty($siteAudit->date_email)) {
                $skipped++;
                continue;
            }
            $proposed = doliagency_siteaudit_proposed_email($siteAudit, $user);
            if ($siteAudit->sendProposedEmail($user, $senderKey, $proposed['to'], $proposed['subject'], $proposed['body']) > 0) {
                $sent++;
            } else {
                $failures[] = $siteAudit->ref . ' : ' . $siteAudit->error;
            }
        }
        if ($sent > 0) {
            require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';
            dol_set_user_param($db, $conf, $user, ['DOLIAGENCY_SENDER' => $senderKey]);
        }
        setEventMessages($langs->trans('AuditMassEmailResult', $sent, $skipped), [], $sent > 0 ? 'mesgs' : 'warnings');
        if (!empty($failures)) {
            setEventMessages($langs->trans('AuditMassEmailErrors', count($failures), ''), $failures, 'errors');
        }
        $toselect   = [];
        $action     = '';
        $massaction = '';
    }

    // Mass actions
    $objectclass = 'SiteAudit';
    $objectlabel = 'SiteAudit';
    $uploaddir   = $conf->doliagency->dir_output;

    require_once DOL_DOCUMENT_ROOT . '/core/actions_massactions.inc.php';

    // Mass actions archive
    require_once dol_buildpath('/saturne/core/tpl/actions/list_massactions.tpl.php');
}

/*
 * View
 */

$title      = $langs->trans('SiteAudits');
$createUrl  = dol_buildpath('/doliagency/view/siteaudit/siteaudit_card.php', 1) . '?action=create';
$cardButton = dolGetButtonTitle($langs->trans('NewAuditCampaign'), '', 'fa fa-list-ul', dol_buildpath('/doliagency/view/siteaudit/siteaudit_import.php', 1), '', $permissiontoadd);
saturne_header(0, '', $title, '', '', 0, 0, [], [], '', 'mod-' . $object->module . '-' . $object->element . ' page-list bodyforlist');

require_once dol_buildpath('/saturne/core/tpl/list/objectfields_list_build_sql_select.tpl.php');
require_once dol_buildpath('/saturne/core/tpl/list/objectfields_list_header.tpl.php');
require_once dol_buildpath('/saturne/core/tpl/list/objectfields_list_search_input.tpl.php');
require_once dol_buildpath('/saturne/core/tpl/list/objectfields_list_search_title.tpl.php');
require_once dol_buildpath('/saturne/core/tpl/list/objectfields_list_loop_object.tpl.php');
require_once dol_buildpath('/saturne/core/tpl/list/objectfields_list_footer.tpl.php');

// End of page
llxFooter();
$db->close();
