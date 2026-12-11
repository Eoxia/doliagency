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
 * \file    ajax/siteaudit_send.php
 * \ingroup doliagency
 * \brief   Send the proposed mail of one audit of a mass sending, and answer the state of its row
 */

if (!defined('NOTOKENRENEWAL')) {
    define('NOTOKENRENEWAL', 1);
}
if (!defined('NOREQUIREMENU')) {
    define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
    define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
    define('NOREQUIREAJAX', '1');
}

// Load DoliAgency environment
if (file_exists('../doliagency.main.inc.php')) {
    require_once __DIR__ . '/../doliagency.main.inc.php';
} elseif (file_exists('../../doliagency.main.inc.php')) {
    require_once __DIR__ . '/../../doliagency.main.inc.php';
} else {
    die('Include of doliagency main fails');
}

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';

// Load DoliAgency libraries
dol_include_once('/doliagency/class/siteaudit.class.php');
dol_include_once('/doliagency/lib/doliagency_siteaudit.lib.php');

// Global variables definitions
global $conf, $db, $langs, $user;

saturne_load_langs();

top_httphead('application/json');

if (!$user->hasRight('doliagency', 'siteaudit', 'write') || $_SERVER['REQUEST_METHOD'] != 'POST') {
    http_response_code(403);
    print json_encode(['error' => 'Forbidden']);
    exit;
}

// Generating the report then sending takes seconds: the other pages of the user must not wait for it
session_write_close();
@set_time_limit(180);

$object = new SiteAudit($db);
if ($object->fetch(GETPOSTINT('id')) <= 0) {
    http_response_code(404);
    print json_encode(['error' => 'Not found']);
    exit;
}

$senderKey = GETPOST('sender', 'alphanohtml');
$result    = $object->sendEmailOfBatch($user, $senderKey);
$error     = $result < 0 ? (string) $object->error : '';

if ($result > 0 && getDolUserString('DOLIAGENCY_SENDER') !== $senderKey) {
    dol_set_user_param($db, $conf, $user, ['DOLIAGENCY_SENDER' => $senderKey]);
}

$object->fetch($object->id);

print json_encode([
    'sent'       => $result > 0,
    'failed'     => $result < 0,
    'error'      => $error,
    'statusHtml' => doliagency_siteaudit_email_badge($object),
]);
