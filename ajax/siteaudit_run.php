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
 * \file    ajax/siteaudit_run.php
 * \ingroup doliagency
 * \brief   Run the audit of one site of a campaign, and answer the cells of its row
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

// Load DoliAgency libraries
dol_include_once('/doliagency/class/siteaudit.class.php');
dol_include_once('/doliagency/lib/doliagency_siteaudit.lib.php');

// Global variables definitions
global $db, $langs, $user;

saturne_load_langs();

top_httphead('application/json');

if (!$user->hasRight('doliagency', 'siteaudit', 'write') || $_SERVER['REQUEST_METHOD'] != 'POST') {
    http_response_code(403);
    print json_encode(['error' => 'Forbidden']);
    exit;
}

// The audits of a campaign run side by side: the PHP session must not keep them waiting for one another
session_write_close();

$object = new SiteAudit($db);
if ($object->fetch(GETPOSTINT('id')) <= 0) {
    http_response_code(404);
    print json_encode(['error' => 'Not found']);
    exit;
}

$result = $object->runAudit($user);
if ($result < 0) {
    http_response_code(500);
    print json_encode(['error' => $object->error]);
    exit;
}

$object->fetch($object->id);

print json_encode([
    'status'      => (int) $object->status,
    'statusHtml'  => $object->getLibStatut(5),
    'scoreHtml'   => doliagency_siteaudit_score_badge($object->score),
    'offer'       => doliagency_siteaudit_offer_label((string) $object->offer),
    'projectHtml' => doliagency_siteaudit_project_link($object->fk_project),
]);
