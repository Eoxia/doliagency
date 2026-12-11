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
 * \file    view/siteaudit/siteaudit_card.php
 * \ingroup doliagency
 * \brief   Page to create/edit/view a site audit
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
dol_include_once('/doliagency/class/doliagencydocuments/siteauditdocument.class.php');
dol_include_once('/doliagency/lib/doliagency_siteaudit.lib.php');

// Global variables definitions
global $conf, $db, $hookmanager, $langs, $user;

// Load translation files required by the page
saturne_load_langs();

// Get parameters
$id                  = GETPOSTINT('id');
$ref                 = GETPOST('ref', 'alpha');
$action              = GETPOST('action', 'aZ09');
$confirm             = GETPOST('confirm', 'alpha');
$cancel              = GETPOST('cancel', 'aZ09');
$contextpage         = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'siteauditcard';
$backtopage          = GETPOST('backtopage', 'alpha');
$backtopageforcancel = GETPOST('backtopageforcancel', 'alpha');

// Initialize technical objects
$object      = new SiteAudit($db);
$document    = new SiteAuditDocument($db);
$extrafields = new ExtraFields($db);

// Reports of the audits (PDF), used by the files box of Saturne
$upload_dir = $conf->doliagency->multidir_output[$conf->entity] ?? '';

// Initialize view objects
$form = new Form($db);

$hookmanager->initHooks(['siteauditcard', 'globalcard']);

$extrafields->fetch_name_optionals_label($object->table_element);

if (empty($action) && empty($id) && empty($ref)) {
    $action = 'view';
}

// Load object
include DOL_DOCUMENT_ROOT . '/core/actions_fetchobject.inc.php';

// Security check - Protection if external user
$permissiontoread   = $user->hasRight('doliagency', 'siteaudit', 'read');
$permissiontoadd    = $user->hasRight('doliagency', 'siteaudit', 'write');
$permissiontodelete = $user->hasRight('doliagency', 'siteaudit', 'delete');
saturne_check_access($permissiontoread, $object);

/*
 * Actions
 */

$parameters = ['id' => $id];
$resHook    = $hookmanager->executeHooks('doActions', $parameters, $object, $action);
if ($resHook < 0) {
    setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($resHook)) {
    $error = 0;

    $backurlforlist = dol_buildpath('/doliagency/view/siteaudit/siteaudit_list.php', 1);
    $cardUrl        = dol_buildpath('/doliagency/view/siteaudit/siteaudit_card.php', 1);

    if (empty($backtopage) || ($cancel && empty($id))) {
        if (empty($backtopage) || ($cancel && strpos($backtopage, '__ID__'))) {
            if (empty($id) && (($action != 'add' && $action != 'create') || $cancel)) {
                $backtopage = $backurlforlist;
            } else {
                $backtopage = $cardUrl . '?id=' . ($id > 0 ? $id : '__ID__');
            }
        }
    }

    // A site added by hand is audited right away
    if ($action == 'add' && !$cancel && $permissiontoadd) {
        $backtopage = $cardUrl . '?id=__ID__&action=update_audit&token=' . newToken();
    }

    if ($action == 'update_audit' && $permissiontoadd && $object->id > 0) {
        $result = $object->runAudit($user);
        if ($result == 0) {
            setEventMessages($langs->trans('AuditAlreadyRunning'), [], 'warnings');
        } elseif ($result < 0) {
            setEventMessages($object->error, $object->errors, 'errors');
        } elseif ((int) $object->status === SiteAudit::STATUS_UNREACHABLE) {
            setEventMessages($langs->trans('AuditRunUnreachable', $object->error), [], 'warnings');
        } else {
            setEventMessages($langs->trans('AuditRunSuccess', $object->score), []);
        }
        header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id);
        exit;
    }

    // The proposed mail, read and maybe changed by the user, sent from the mailbox he chose
    $postedEmail = [];
    if ($action == 'send_email' && $permissiontoadd && $object->id > 0) {
        $postedEmail = [
            'sender'  => GETPOST('email_sender', 'alphanohtml'),
            'to'      => trim(GETPOST('email_to', 'alphanohtml')),
            'subject' => GETPOST('email_subject', 'restricthtml'),
            'body'    => GETPOST('email_body', 'restricthtml'),
        ];
        if ($object->sendProposedEmail($user, $postedEmail['sender'], $postedEmail['to'], $postedEmail['subject'], $postedEmail['body'], GETPOSTINT('attach_report') > 0) > 0) {
            require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';
            dol_set_user_param($db, $conf, $user, ['DOLIAGENCY_SENDER' => $postedEmail['sender']]);
            $senders = (new DoliAgencyMailer($db))->senders($user);
            setEventMessages($langs->trans('AuditEmailSent', $postedEmail['to'], $senders[$postedEmail['sender']]['email'] ?? ''), []);
            header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id);
            exit;
        }
        setEventMessages($object->error, $object->errors, 'errors');
        $action = '';
    }

    if ($action == 'add_opportunity' && $permissiontoadd && $object->id > 0) {
        $projectId = $object->createOpportunity($user);
        if ($projectId > 0) {
            require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
            $project = new Project($db);
            $project->fetch($projectId);
            setEventMessages($langs->trans('AuditOpportunityCreated', $project->ref), []);
        } else {
            setEventMessages($object->error, $object->errors, 'errors');
        }
        header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $object->id);
        exit;
    }

    // Actions cancel, add, update, confirm_delete
    require_once DOL_DOCUMENT_ROOT . '/core/actions_addupdatedelete.inc.php';

    // Actions builddoc, forcebuilddoc, remove_file: the report of the audit
    require_once dol_buildpath('/saturne/core/tpl/documents/documents_action.tpl.php');
}

/*
 * View
 */

$title   = $langs->trans('SiteAudit');
$helpUrl = '';

saturne_header(0, '', $title, $helpUrl);

// Part to create
if ($action == 'create') {
    if (empty($permissiontoadd)) {
        accessforbidden($langs->trans('NotEnoughPermissions'), 0);
    }

    print load_fiche_titre($langs->trans('NewSiteAudit'), '', 'object_' . $object->picto);

    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '" class="doliagency-audit-form">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="add">';
    if ($backtopageforcancel) {
        print '<input type="hidden" name="backtopageforcancel" value="' . dol_escape_htmltag($backtopageforcancel) . '">';
    }

    print dol_get_fiche_head();

    print '<table class="border centpercent tableforfieldcreate">';

    require_once DOL_DOCUMENT_ROOT . '/core/tpl/commonfields_add.tpl.php';

    print '</table>';

    print dol_get_fiche_end();

    print $form->buttonsSaveCancel('AuditRun');

    print '</form>';

    require_once __DIR__ . '/../../core/tpl/siteaudit/siteaudit_run_progress.tpl.php';
}

// Part to edit record
if (($id || $ref) && $action == 'edit') {
    print load_fiche_titre($langs->trans('Modify') . ' ' . $object->ref, '', 'object_' . $object->picto);

    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="update">';
    print '<input type="hidden" name="id" value="' . $object->id . '">';
    if ($backtopage) {
        print '<input type="hidden" name="backtopage" value="' . dol_escape_htmltag($backtopage) . '">';
    }

    print dol_get_fiche_head();

    print '<table class="border centpercent tableforfieldedit">';

    require_once DOL_DOCUMENT_ROOT . '/core/tpl/commonfields_edit.tpl.php';

    print '</table>';

    print dol_get_fiche_end();

    print $form->buttonsSaveCancel();

    print '</form>';
}

// Part to show record
if ($object->id > 0 && (empty($action) || ($action != 'edit' && $action != 'create'))) {
    saturne_get_fiche_head($object, 'card', $title);
    saturne_banner_tab($object);

    $formConfirm = '';
    if ($action == 'delete') {
        $formConfirm = $form->formconfirm($_SERVER['PHP_SELF'] . '?id=' . $object->id, $langs->trans('DeleteObject', $langs->transnoentities('TheSiteaudit')), $langs->trans('ConfirmDeleteObject', $langs->transnoentities('TheSiteaudit')), 'confirm_delete', '', 'yes', 1);
    }

    $parameters = ['formConfirm' => $formConfirm];
    $resHook    = $hookmanager->executeHooks('formConfirm', $parameters, $object, $action);
    if (empty($resHook)) {
        $formConfirm .= $hookmanager->resPrint;
    } elseif ($resHook > 0) {
        $formConfirm = $hookmanager->resPrint;
    }
    print $formConfirm;

    // Data of the report, prepared here for the template
    $auditResult = $object->getResult();
    $synthesis   = !empty($auditResult) ? doliagency_siteaudit_synthesis($auditResult) : [];
    $findings    = !empty($auditResult) ? doliagency_siteaudit_sorted_findings($auditResult) : [];
    $captures    = [];
    foreach ($object->getCaptures() as $screen => $capturePath) {
        // The copyright framed is the bottom of the page again: shown in the report only
        if ($screen === 'copyright') {
            continue;
        }
        $captures[$screen] = DOL_URL_ROOT . '/viewimage.php?modulepart=doliagency&entity=' . ((int) $object->entity) . '&cache=' . filemtime($capturePath)
            . '&file=' . urlencode('siteaudit/' . dol_sanitizeFileName((string) $object->ref) . '/captures/' . basename($capturePath));
    }
    $captureError = (string) ($auditResult['captures_error'] ?? '');
    $offer       = (!empty($object->offer) && isset(SiteAuditor::OFFERS[$object->offer])) ? SiteAuditor::OFFERS[$object->offer] : [];
    $offerReason = !empty($auditResult) ? doliagency_siteaudit_offer_reason($auditResult, (string) $object->offer) : '';
    // The offer may be changed once the audit has proposed one: the panel says when it differs from the recommended one
    $offerChosen      = $object->isOfferChosen();
    $recommendedOffer = $object->getRecommendedOffer();
    $offerChoices     = [];
    if ($permissiontoadd && !empty($offer)) {
        foreach (array_keys(SiteAuditor::OFFERS) as $offerCode) {
            $offerChoices[$offerCode] = doliagency_siteaudit_offer_label($offerCode);
        }
    }
    $scoreLevel  = doliagency_siteaudit_score_level($object->score !== null && $object->score !== '' ? (int) $object->score : null);
    $email       = ((int) $object->status === SiteAudit::STATUS_DONE) ? doliagency_siteaudit_proposed_email($object, $user) : [];
    $levels      = [SiteAuditor::CRIT => 'AuditLevelCrit', SiteAuditor::WARN => 'AuditLevelWarn', SiteAuditor::INFO => 'AuditLevelInfo', SiteAuditor::OK => 'AuditLevelOk'];

    // Sending of the proposed mail: the mailboxes of Inbox of the user, the last one he used first
    $senders         = [];
    $senderKey       = '';
    $inboxComposeUrl = '';
    $bookingIncluded = false;
    if (!empty($email)) {
        $bookingIncluded = strpos(doliagency_siteaudit_email_template()['body'], '{booking}') !== false && doliagency_siteaudit_booking_url($user) !== '';
        if (!empty($postedEmail)) {
            $email = array_merge($email, array_intersect_key($postedEmail, ['to' => 1, 'subject' => 1, 'body' => 1]));
        }
        $senders   = (new DoliAgencyMailer($db))->senders($user);
        $senderKey = $postedEmail['sender'] ?? '';
        if (!isset($senders[$senderKey])) {
            $senderKey = DoliAgencyMailer::defaultSender($senders);
        }
        if (DoliAgencyMailer::inboxAvailable($user)) {
            $mailto          = 'mailto:' . rawurlencode($email['to']) . '?subject=' . rawurlencode($email['subject']) . '&body=' . rawurlencode($email['body']);
            $inboxComposeUrl = dol_buildpath('/inbox/index.php', 1) . '?mailto=' . rawurlencode($mailto);
        }
    }

    // The banner and the score panel show these values: they are not repeated in the table of fields
    foreach (['label', 'score', 'nb_crit', 'nb_warn', 'offer', 'fk_soc', 'fk_project'] as $fieldShownElsewhere) {
        unset($object->fields[$fieldShownElsewhere]);
    }

    print '<div class="fichecenter">';
    print '<div class="fichehalfleft">';
    print '<table class="border centpercent tableforfield">';
    require_once DOL_DOCUMENT_ROOT . '/core/tpl/commonfields_view.tpl.php';
    print '</table>';
    print '</div>';
    print '<div class="fichehalfright">';
    require_once __DIR__ . '/../../core/tpl/siteaudit/siteaudit_score.tpl.php';
    print '</div>';
    print '</div>';

    print '<div class="clearboth"></div>';

    print dol_get_fiche_end();

    require_once __DIR__ . '/../../core/tpl/siteaudit/siteaudit_run_progress.tpl.php';

    // Buttons for actions
    print '<div class="tabsAction">';
    $parameters = [];
    $resHook    = $hookmanager->executeHooks('addMoreActionsButtons', $parameters, $object, $action);
    if ($resHook < 0) {
        setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
    }
    if (empty($resHook)) {
        $isRunning = (int) $object->status === SiteAudit::STATUS_RUNNING;
        $runLabel  = '<i class="fas fa-search pictofixedwidth"></i>' . $langs->trans($object->date_audit ? 'AuditRerun' : 'AuditRun');
        print dolGetButtonAction($isRunning ? $langs->trans('AuditAlreadyRunning') : '', $runLabel, 'default', $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=update_audit&token=' . newToken(), 'doliagency-run-audit', $permissiontoadd && !$isRunning);

        if (empty($object->fk_project) && in_array((int) $object->status, [SiteAudit::STATUS_DONE, SiteAudit::STATUS_UNREACHABLE])) {
            print dolGetButtonAction('', '<i class="fas fa-handshake pictofixedwidth"></i>' . $langs->trans('AuditCreateOpportunity'), 'default', $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=add_opportunity&token=' . newToken(), '', $permissiontoadd);
        }

        print dolGetButtonAction('', '<i class="fas fa-edit pictofixedwidth"></i>' . $langs->trans('Modify'), 'default', $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=edit', '', $permissiontoadd);

        print dolGetButtonAction('', '<i class="fas fa-trash pictofixedwidth"></i>' . $langs->trans('Delete'), 'delete', $_SERVER['PHP_SELF'] . '?id=' . $object->id . '&action=delete&token=' . newToken(), '', $permissiontodelete);
    }
    print '</div>';

    // Report of the audit (PDF): generated once the site is audited, joined to the proposed mail
    $dirFiles  = 'siteauditdocument/' . dol_sanitizeFileName($object->ref);
    $fileDir   = $upload_dir . '/' . $dirFiles;
    $urlSource = $_SERVER['PHP_SELF'] . '?id=' . $object->id;
    print '<div class="fichecenter"><div class="fichehalfleft">';
    print saturne_show_documents('doliagency:SiteAuditDocument', $dirFiles, $fileDir, $urlSource, $permissiontoadd, $permissiontodelete, getDolGlobalString('DOLIAGENCY_SITEAUDITDOCUMENT_DEFAULT_MODEL'), 1, 0, 0, 0, '', '', '', $langs->defaultlang, '', $object, 0, 'remove_file', (int) ((int) $object->status === SiteAudit::STATUS_DONE), $langs->trans('AuditReportMustBeDone'));
    print '</div></div>';
    print '<div class="clearboth"></div>';

    require_once __DIR__ . '/../../core/tpl/siteaudit/siteaudit_report.tpl.php';
}

// End of page
llxFooter();
$db->close();
