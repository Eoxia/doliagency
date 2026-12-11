<?php

/* Copyright (C) 2026 Eoxia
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
 * \file    view/siteaudit/siteaudit_send.php
 * \ingroup doliagency
 * \brief   Mass sending of the proposed mails, batch after batch: the checked audits of the list, or the ones of a campaign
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
dol_include_once('/doliagency/class/doliagencymailer.class.php');
dol_include_once('/doliagency/lib/doliagency_siteaudit.lib.php');

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $user;

// Load translation files required by the page
saturne_load_langs();

// Get parameters: links without action, a GET action needs a token from CSRF protection level 3
$campaign = GETPOST('campaign', 'alphanohtml');
$audits   = array_values(array_filter(array_map('intval', explode(',', GETPOST('audits', 'alphanohtml')))));

// Initialize technical objects
$object = new SiteAudit($db);

$hookmanager->initHooks(['siteauditsend']);

// Security check
$permissiontoadd = $user->hasRight('doliagency', 'siteaudit', 'write');
saturne_check_access($permissiontoadd);

/*
 * Actions
 */

$action     = GETPOST('action', 'aZ09');
$parameters = [];
$resHook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

/*
 * View
 */

$title = $langs->trans('AuditSendEmails');
saturne_header(0, '', $title, '', '', 0, 0, [], [], '', 'mod-' . $object->module . '-' . $object->element);

// The mails left to send, and the batch shown
$toSend     = $object->getEmailsToSend($audits, empty($audits) ? $campaign : '');
$batchSize  = SiteAudit::getEmailsPerBatch();
$batchIds   = array_slice($toSend, 0, $batchSize);
$siteAudits = [];
foreach ($batchIds as $batchId) {
    $siteAudit = new SiteAudit($db);
    if ($siteAudit->fetch($batchId) > 0) {
        $siteAudits[] = $siteAudit;
    }
}
$remaining = count($toSend) - count($siteAudits);
$skipped   = !empty($audits) ? count($audits) - count($toSend) : 0;
$campaigns = empty($audits) ? $object->getCampaigns() : [];
// A campaign that does not exist (the list filters on a part of the name) must not read as all of them
if (empty($audits) && $campaign !== '' && !in_array($campaign, $campaigns, true)) {
    array_unshift($campaigns, $campaign);
}

$senders   = (new DoliAgencyMailer($db))->senders($user);
$senderKey = DoliAgencyMailer::defaultSender($senders, true);

// Seconds between two mails: the pause of the EMailing module when it sets one
$pause = getDolGlobalString('MAILING_DELAY') !== '' ? (float) getDolGlobalString('MAILING_DELAY') : 1;

$pageUrl = $_SERVER['PHP_SELF'];
$nextUrl = $pageUrl . (!empty($audits) ? '?audits=' . implode(',', $audits) : ($campaign !== '' ? '?campaign=' . urlencode($campaign) : ''));
$listUrl = dol_buildpath('/doliagency/view/siteaudit/siteaudit_list.php', 1) . ($campaign !== '' ? '?search_campaign=' . urlencode($campaign) : '');

require_once __DIR__ . '/../../core/tpl/siteaudit/siteaudit_send.tpl.php';

// End of page
llxFooter();
$db->close();
