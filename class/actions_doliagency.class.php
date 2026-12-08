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
 * \file    class/actions_doliagency.class.php
 * \ingroup doliagency
 * \brief   DoliAgency hook overload
 */

/**
 * Class ActionsDoliAgency
 */
class ActionsDoliAgency
{
    /**
     * @var DoliDB Database handler
     */
    public DoliDB $db;

    // Not typed: HookManager writes null in them between two hooks

    /**
     * @var string|null Error code (or message)
     */
    public $error = '';

    /**
     * @var array|null Errors
     */
    public $errors = [];

    /**
     * @var array|null Hook results. Propagated to $hookmanager->resArray for later reuse
     */
    public $results = [];

    /**
     * @var string|null String displayed by executeHook() immediately after return
     */
    public $resprints = '';

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    /**
     * Cells of the site audit list: the score as a colored badge, the offer as a menu to change it
     *
     * @param  array  $parameters Hook metadata (context, key, val, obj...)
     * @param  object $object     Site audit of the row
     * @return int                0 < on error, 0 on success, 1 to replace standard code
     */
    public function saturnePrintFieldListLoopObject(array $parameters, object $object): int
    {
        global $user;

        if (preg_match('/\bsiteauditlist\b/', $parameters['context']) && in_array($parameters['key'], ['score', 'date_email', 'offer'])) {
            dol_include_once('/doliagency/lib/doliagency_siteaudit.lib.php');

            if ($parameters['key'] == 'score') {
                $this->results = ['score' => doliagency_siteaudit_score_badge($object->score)];
            } elseif ($parameters['key'] == 'offer') {
                $this->results = ['offer' => doliagency_siteaudit_offer_select($object, $user->hasRight('doliagency', 'siteaudit', 'write'))];
            } else {
                $this->results = ['date_email' => doliagency_siteaudit_email_badge($object)];
            }
        }

        return 0;
    }

    /**
     * Class of the site audits, for the core functions that load an object from its type (fetchObjectByElement):
     * the inline edit of the Saturne list goes through them
     *
     * @param  array $parameters Hook metadata (elementType...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function getElementProperties(array $parameters): int
    {
        if (in_array($parameters['elementType'] ?? '', ['siteaudit', 'siteaudit@doliagency'], true)) {
            $this->results = [
                'module'        => 'doliagency',
                'element'       => 'siteaudit',
                'table_element' => 'doliagency_siteaudit',
                'subelement'    => 'siteaudit',
                'classpath'     => 'doliagency/class',
                'classfile'     => 'siteaudit',
                'classname'     => 'SiteAudit',
            ];
        }

        return 0;
    }

    /**
     * Mass actions of the site audit list: audit the checked sites again, send the proposed mail of each checked audit
     *
     * @param  array $parameters Hook metadata (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function addMoreMassActions($parameters): int
    {
        global $langs, $user;

        if (preg_match('/\bsiteauditlist\b/', $parameters['context']) && $user->hasRight('doliagency', 'siteaudit', 'write')) {
            $rerunLabel      = '<span class="fas fa-redo paddingrightonly"></span>' . $langs->trans('AuditRerun');
            $label           = '<span class="fas fa-paper-plane paddingrightonly"></span>' . $langs->trans('AuditSendProposedEmails');
            $this->resprints = '<option value="rerun_audits" data-html="' . dol_escape_htmltag($rerunLabel) . '">' . $rerunLabel . '</option>';
            $this->resprints .= '<option value="presend_audit_email" data-html="' . dol_escape_htmltag($label) . '">' . $label . '</option>';
        }

        return 0;
    }

    /**
     * Confirmation of the mass sending, with the mailbox that sends
     *
     * @param  array $parameters Hook metadata (context, massaction, toselect...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function doPreMassActions($parameters): int
    {
        global $langs, $user;

        if (!preg_match('/\bsiteauditlist\b/', $parameters['context']) || ($parameters['massaction'] ?? '') != 'presend_audit_email') {
            return 0;
        }

        dol_include_once('/doliagency/class/doliagencymailer.class.php');
        $senders = (new DoliAgencyMailer($this->db))->senders($user);
        if (empty($senders)) {
            setEventMessages($langs->trans('AuditEmailNoSender'), [], 'errors');
            return 0;
        }
        $choices = [];
        foreach ($senders as $key => $sender) {
            $choices[$key] = ($sender['name'] !== '' ? $sender['name'] . ' · ' : '') . $sender['email'];
        }
        $default  = getDolUserString('DOLIAGENCY_SENDER');
        $question = [['type' => 'select', 'name' => 'doliagency_sender', 'label' => $langs->trans('AuditEmailFrom'), 'values' => $choices, 'default' => isset($choices[$default]) ? $default : (string) array_key_first($choices), 'select_show_empty' => 0]];

        $form            = new Form($this->db);
        $selected        = is_array($parameters['toselect'] ?? null) ? count($parameters['toselect']) : 0;
        $this->resprints = $form->formconfirm($_SERVER['PHP_SELF'], $langs->trans('AuditSendProposedEmails'), $langs->trans('AuditSendProposedEmailsQuestion', $selected), 'send_audit_emails', $question, '', 0, 250, 600, 1);

        return 0;
    }
}
