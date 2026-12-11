<?php

/* Copyright (C) 2026 Eoxia <dev@eoxia.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    admin/setup.php
 * \ingroup doliagency
 * \brief   DoliAgency setup page
 */

// Load DoliAgency environment
if (file_exists('../doliagency.main.inc.php')) {
    require_once __DIR__ . '/../doliagency.main.inc.php';
} elseif (file_exists('../../doliagency.main.inc.php')) {
    require_once __DIR__ . '/../../doliagency.main.inc.php';
} else {
    die('Include of doliagency main fails');
}

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';

// Load DoliAgency libraries
dol_include_once('/doliagency/lib/doliagency.lib.php');
dol_include_once('/doliagency/lib/doliagency_siteaudit.lib.php');
dol_include_once('/doliagency/class/doliagencymailer.class.php');

// Global variables definitions
global $conf, $db, $langs, $user;

// Load translation files required by the page
saturne_load_langs(['admin']);

// Security check - Protection if external user
$permissionToRead = $user->hasRight('doliagency', 'adminpage', 'read');
saturne_check_access($permissionToRead);

// Initialize view objects
$form = new Form($db);

// People with a page of online booking in DoliCal
$bookingPeople = doliagency_siteaudit_booking_people();

/*
 * Actions
 */

$action  = GETPOST('action', 'aZ09');
$senders = (new DoliAgencyMailer($db))->senders($user);

// The mail proposed for every audit: who sends it, and its text. A text left as the standard one is not stored, so that it
// keeps following the module and the language
if ($action == 'set_email') {
    $defaultSender = GETPOST('default_sender', 'alphanohtml');
    if ($defaultSender === '') {
        dolibarr_del_const($db, 'DOLIAGENCY_DEFAULT_SENDER', $conf->entity);
    } elseif (isset($senders[$defaultSender])) {
        dolibarr_set_const($db, 'DOLIAGENCY_DEFAULT_SENDER', $defaultSender, 'chaine', 0, '', $conf->entity);
    }

    $standardEmail = doliagency_siteaudit_standard_email();
    foreach (['subject', 'body'] as $part) {
        $text = trim(str_replace("\r", '', GETPOST('email_' . $part, 'restricthtml')));
        if ($text === '' || $text === trim($standardEmail[$part]) || GETPOSTISSET('reset_email')) {
            dolibarr_del_const($db, 'DOLIAGENCY_EMAIL_' . strtoupper($part), $conf->entity);
        } else {
            dolibarr_set_const($db, 'DOLIAGENCY_EMAIL_' . strtoupper($part), $text, 'chaine', 0, '', $conf->entity);
        }
    }
    setEventMessages($langs->trans('SetupSaved'), []);
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($action == 'set_booking_user') {
    $bookingUser = GETPOSTINT('booking_user');
    if ($bookingUser > 0 && in_array($bookingUser, $bookingPeople, true)) {
        dolibarr_set_const($db, 'DOLIAGENCY_BOOKING_USER', $bookingUser, 'chaine', 0, '', $conf->entity);
    } else {
        dolibarr_del_const($db, 'DOLIAGENCY_BOOKING_USER', $conf->entity);
    }
    setEventMessages($langs->trans('SetupSaved'), []);
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// The browser is a program run by the server: only an administrator chooses it, among Chrome, Chromium and Edge
if ($action == 'set_browser' && $user->admin) {
    $browserPath = trim(GETPOST('browser_path', 'alphanohtml'));
    if ($browserPath === '') {
        dolibarr_del_const($db, 'DOLIAGENCY_BROWSER_PATH', $conf->entity);
        setEventMessages($langs->trans('SetupSaved'), []);
    } elseif (SiteAuditBrowser::isAcceptedProgram($browserPath)) {
        dolibarr_set_const($db, 'DOLIAGENCY_BROWSER_PATH', $browserPath, 'chaine', 0, '', $conf->entity);
        setEventMessages($langs->trans('SetupSaved'), []);
    } else {
        setEventMessages($langs->trans('DoliAgencyBrowserRefused'), [], 'errors');
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Key of Google PageSpeed: the screenshots of a server without a browser. A secret of the company, set by an administrator
if ($action == 'set_pagespeed_key' && $user->admin) {
    $pageSpeedKey = trim(GETPOST('pagespeed_key', 'alphanohtml'));
    if ($pageSpeedKey === '') {
        dolibarr_del_const($db, 'DOLIAGENCY_PAGESPEED_API_KEY', $conf->entity);
    } else {
        dolibarr_set_const($db, 'DOLIAGENCY_PAGESPEED_API_KEY', $pageSpeedKey, 'chaine', 0, '', $conf->entity);
    }
    setEventMessages($langs->trans('SetupSaved'), []);
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

/*
 * View
 */

$title = $langs->trans('DoliAgencySetup');

saturne_header(0, '', $title);

$linkback = '<a href="' . DOL_URL_ROOT . '/admin/modules.php?restore_lastsearch_values=1">' . $langs->trans('BackToModuleList') . '</a>';
print load_fiche_titre($title, $linkback, 'title_setup');

$head = doliagency_admin_prepare_head();
print dol_get_fiche_head($head, 'settings', $title, -1, 'doliagency_color@doliagency');

$emailTemplate   = doliagency_siteaudit_email_template();
$emailVariables  = doliagency_siteaudit_email_variables();
$emailIsStandard = getDolGlobalString('DOLIAGENCY_EMAIL_SUBJECT') === '' && getDolGlobalString('DOLIAGENCY_EMAIL_BODY') === '';
require_once __DIR__ . '/../core/tpl/siteaudit/siteaudit_setup_email.tpl.php';

print load_fiche_titre($langs->trans('DoliAgencyOffers'), '', '');
print '<p class="opacitymedium">' . $langs->trans('DoliAgencyOffersHelp', SiteAuditor::OFFER_COMMITMENT_MONTHS) . '</p>';

print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>' . $langs->trans('Name') . '</td>';
print '<td>' . $langs->trans('AuditMenuSections') . '</td>';
print '<td class="right">' . $langs->trans('DoliAgencyOfferMonthly') . '</td>';
print '<td class="right">' . $langs->trans('DoliAgencyOfferCreation') . '</td>';
print '<td class="right">' . $langs->trans('AuditOpportunity') . '</td>';
print '</tr>';
foreach (SiteAuditor::OFFERS as $code => $offer) {
    print '<tr class="oddeven">';
    print '<td>' . dol_escape_htmltag(doliagency_siteaudit_offer_label($code)) . '</td>';
    print '<td>' . ($offer['max_sections'] >= 10000 ? $langs->trans('DoliAgencyOfferNoLimit') : $langs->trans('DoliAgencyOfferMaxSections', $offer['max_sections'])) . '</td>';
    print '<td class="right">' . price($offer['monthly'], 0, $langs, 1, 0, 0, $conf->currency) . '</td>';
    print '<td class="right">' . price($offer['creation'], 0, $langs, 1, 0, 0, $conf->currency) . '</td>';
    print '<td class="right">' . price($offer['monthly'] * SiteAuditor::OFFER_COMMITMENT_MONTHS, 0, $langs, 1, 0, 0, $conf->currency) . '</td>';
    print '</tr>';
}
print '</table>';
print '</div>';

// Browser of the screenshots of the report
$browserProgram = SiteAuditBrowser::findProgram();
print load_fiche_titre($langs->trans('DoliAgencyBrowser'), '', '');
print '<p class="opacitymedium">' . $langs->trans('DoliAgencyBrowserHelp') . '</p>';
if ($browserProgram !== '') {
    print '<p><i class="fas fa-check-circle pictofixedwidth doliagency-setup__found"></i>' . $langs->trans('DoliAgencyBrowserFound', dol_escape_htmltag($browserProgram)) . '</p>';
} else {
    print '<p class="warning"><i class="fas fa-exclamation-triangle pictofixedwidth"></i>' . $langs->trans('DoliAgencyBrowserNotFound') . '</p>';
}
if ($user->admin) {
    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="set_browser">';
    print '<input type="text" name="browser_path" class="minwidth500" value="' . dol_escape_htmltag(getDolGlobalString('DOLIAGENCY_BROWSER_PATH')) . '" placeholder="' . dol_escape_htmltag($browserProgram) . '">';
    print ' <input type="submit" class="button button-save smallpaddingimp" value="' . dol_escape_htmltag($langs->trans('Save')) . '">';
    print '</form>';
}

// Screenshots without a browser: Google PageSpeed, used only when no browser is found
print load_fiche_titre($langs->trans('DoliAgencyPageSpeed'), '', '');
print '<p class="opacitymedium">' . $langs->trans('DoliAgencyPageSpeedHelp') . '</p>';
if ($browserProgram !== '') {
    print '<p class="opacitymedium"><i class="fas fa-info-circle pictofixedwidth"></i>' . $langs->trans('DoliAgencyPageSpeedUnused') . '</p>';
} elseif (SiteAuditPageSpeed::isAvailable()) {
    print '<p><i class="fas fa-check-circle pictofixedwidth doliagency-setup__found"></i>' . $langs->trans('DoliAgencyPageSpeedUsed') . '</p>';
} else {
    print '<p class="warning"><i class="fas fa-exclamation-triangle pictofixedwidth"></i>' . $langs->trans('DoliAgencyPageSpeedMissing') . '</p>';
}
if ($user->admin) {
    print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
    print '<input type="hidden" name="token" value="' . newToken() . '">';
    print '<input type="hidden" name="action" value="set_pagespeed_key">';
    print '<input type="password" name="pagespeed_key" class="minwidth500" autocomplete="off" value="' . dol_escape_htmltag(SiteAuditPageSpeed::getApiKey()) . '" placeholder="' . dol_escape_htmltag($langs->trans('DoliAgencyPageSpeedKey')) . '">';
    print ' <input type="submit" class="button button-save smallpaddingimp" value="' . dol_escape_htmltag($langs->trans('Save')) . '">';
    print '</form>';
}

if (isModEnabled('dolical')) {
    print load_fiche_titre($langs->trans('DoliAgencyBookingUser'), '', '');
    if (empty($bookingPeople)) {
        print '<p class="opacitymedium">' . $langs->trans('DoliAgencyBookingDisabled') . '</p>';
    } else {
        $choices = [0 => $langs->trans('DoliAgencyBookingSenderOnly')];
        foreach ($bookingPeople as $bookingPersonId) {
            $bookingPerson = new User($db);
            if ($bookingPerson->fetch($bookingPersonId) > 0) {
                $choices[$bookingPersonId] = $bookingPerson->getFullName($langs);
            }
        }
        print '<form method="POST" action="' . $_SERVER['PHP_SELF'] . '">';
        print '<input type="hidden" name="token" value="' . newToken() . '">';
        print '<input type="hidden" name="action" value="set_booking_user">';
        print '<p class="opacitymedium">' . $langs->trans('DoliAgencyBookingUserHelp') . '</p>';
        print $form->selectarray('booking_user', $choices, getDolGlobalInt('DOLIAGENCY_BOOKING_USER'), 0, 0, 0, '', 0, 0, 0, '', 'minwidth300');
        print ' <input type="submit" class="button button-save smallpaddingimp" value="' . dol_escape_htmltag($langs->trans('Save')) . '">';
        print '</form>';
    }
}

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
