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
 * \file    class/siteaudit.class.php
 * \ingroup doliagency
 * \brief   This file is a CRUD class file for SiteAudit (Create/Read/Update/Delete)
 */

// Load Saturne libraries
dol_include_once('/saturne/class/saturneobject.class.php');

// Load DoliAgency libraries
dol_include_once('/doliagency/class/siteauditor.class.php');

/**
 * Class for SiteAudit: the audit of one website, and the opportunity it brings
 */
class SiteAudit extends SaturneObject
{
    /**
     * @var string Module name
     */
    public $module = 'doliagency';

    /**
     * @var string Element type of object
     */
    public $element = 'siteaudit';

    /**
     * @var string Name of table without prefix where object is stored. This is also the key used for extrafields management
     */
    public $table_element = 'doliagency_siteaudit';

    /**
     * @var int Does this object support multicompany module ?
     */
    public $ismultientitymanaged = 1;

    /**
     * @var int Does object support extrafields ? 0 = No, 1 = Yes
     */
    public $isextrafieldmanaged = 0;

    /**
     * @var int<0,1> Does object support category module ? 0 = No, 1 = Yes
     */
    public int $isCategoryManaged = 0;

    /**
     * @var string Name of icon for siteaudit
     */
    public string $picto = 'fontawesome_fa-search_fas_#263c5c';

    public const STATUS_DELETED     = -1;
    public const STATUS_PENDING     = 0;
    public const STATUS_DONE        = 1;
    public const STATUS_UNREACHABLE = 2;
    public const STATUS_RUNNING     = 3;

    /**
     * @var int Minutes after which an audit still running is considered stopped (browser closed, timeout)
     */
    public const RUNNING_TIMEOUT = 15;

    /**
     * @var string Kept in email_error while a mass sending is on its way: what is left to read if it never came to its end
     */
    public const EMAIL_INTERRUPTED = 'AuditEmailInterrupted';

    /**
     * @var int Minutes after which a mail of a mass sending may be taken over
     */
    public const EMAIL_TIMEOUT = 5;

    /**
     * @var int Mails of a batch of the mass sending, when the EMailing module sets no number of its own
     */
    public const EMAILS_PER_BATCH = 200;

    /**
     * @var int Audits run by one execution of the scheduled job
     */
    public const AUDITS_PER_CRON_RUN = 5;

    /**
     * @var array Array with all fields and their property. Do not use it as a static var. It may be modified by constructor
     */
    public $fields = [
        'rowid'         => ['type' => 'integer',      'label' => 'TechnicalID',      'enabled' => 1, 'position' => 1,   'notnull' => 1, 'visible' => 0, 'noteditable' => 1, 'index' => 1, 'comment' => 'Id'],
        'ref'           => ['type' => 'varchar(128)', 'label' => 'Ref',              'enabled' => 1, 'position' => 10,  'notnull' => 1, 'visible' => 4, 'noteditable' => 1, 'default' => '(PROV)', 'index' => 1, 'searchall' => 1, 'showoncombobox' => 1, 'validate' => 1, 'comment' => 'Reference of object'],
        'ref_ext'       => ['type' => 'varchar(128)', 'label' => 'RefExt',           'enabled' => 1, 'position' => 20,  'notnull' => 0, 'visible' => 0],
        'entity'        => ['type' => 'integer',      'label' => 'Entity',           'enabled' => 1, 'position' => 30,  'notnull' => 1, 'visible' => 0, 'index' => 1],
        'date_creation' => ['type' => 'datetime',     'label' => 'DateCreation',     'enabled' => 1, 'position' => 40,  'notnull' => 1, 'visible' => -2],
        'tms'           => ['type' => 'timestamp',    'label' => 'DateModification', 'enabled' => 1, 'position' => 50,  'notnull' => 0, 'visible' => 0],
        'import_key'    => ['type' => 'varchar(14)',  'label' => 'ImportId',         'enabled' => 1, 'position' => 60,  'notnull' => 0, 'visible' => 0],
        'status'        => ['type' => 'smallint',     'label' => 'Status',           'enabled' => 1, 'position' => 200, 'notnull' => 1, 'visible' => 2, 'default' => 0, 'index' => 1, 'arrayofkeyval' => [0 => 'AuditPending', 3 => 'AuditRunning', 1 => 'AuditDone', 2 => 'AuditUnreachable'], 'css' => 'minwidth100 maxwidth200'],
        'label'         => ['type' => 'varchar(255)', 'label' => 'AuditCompanyName', 'enabled' => 1, 'position' => 70,  'notnull' => 0, 'visible' => 1, 'searchall' => 1, 'showoncombobox' => 2, 'css' => 'minwidth300 maxwidth500 widthcentpercentminusx', 'csslist' => 'tdoverflowmax200', 'autofocusoncreate' => 1],
        'url'           => ['type' => 'url',          'label' => 'AuditWebsite',     'enabled' => 1, 'position' => 80,  'notnull' => 1, 'visible' => 1, 'searchall' => 1, 'css' => 'minwidth300 maxwidth500 widthcentpercentminusx', 'csslist' => 'tdoverflowmax200'],
        'domain'        => ['type' => 'varchar(255)', 'label' => 'AuditDomain',      'enabled' => 1, 'position' => 85,  'notnull' => 0, 'visible' => 0, 'noteditable' => 1, 'index' => 1],
        'firstname'     => ['type' => 'varchar(50)',  'label' => 'Firstname',        'enabled' => 1, 'position' => 87,  'notnull' => 0, 'visible' => -1, 'searchall' => 1, 'css' => 'minwidth300 maxwidth500 widthcentpercentminusx', 'csslist' => 'tdoverflowmax150'],
        'lastname'      => ['type' => 'varchar(50)',  'label' => 'Lastname',         'enabled' => 1, 'position' => 88,  'notnull' => 0, 'visible' => -1, 'searchall' => 1, 'css' => 'minwidth300 maxwidth500 widthcentpercentminusx', 'csslist' => 'tdoverflowmax150'],
        'email'         => ['type' => 'mail',         'label' => 'Email',            'enabled' => 1, 'position' => 90,  'notnull' => 0, 'visible' => 1, 'searchall' => 1, 'css' => 'minwidth300 maxwidth500 widthcentpercentminusx', 'csslist' => 'tdoverflowmax200'],
        'campaign'      => ['type' => 'varchar(128)', 'label' => 'AuditCampaign',    'enabled' => 1, 'position' => 100, 'notnull' => 0, 'visible' => 1, 'searchall' => 1, 'css' => 'minwidth300 maxwidth500 widthcentpercentminusx', 'csslist' => 'tdoverflowmax150'],
        'date_audit'    => ['type' => 'datetime',     'label' => 'AuditDate',        'enabled' => 1, 'position' => 110, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1],
        'date_email'    => ['type' => 'datetime',     'label' => 'AuditEmailSending', 'enabled' => 1, 'position' => 95, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'csslist' => 'center nowraponall'],
        'email_error'   => ['type' => 'text',         'label' => 'AuditEmailError',  'enabled' => 1, 'position' => 96, 'notnull' => 0, 'visible' => 0, 'noteditable' => 1],
        'score'         => ['type' => 'integer',      'label' => 'AuditScore',       'enabled' => 1, 'position' => 120, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'csslist' => 'center'],
        'nb_crit'       => ['type' => 'integer',      'label' => 'AuditCriticalPoints', 'enabled' => 1, 'position' => 130, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'csslist' => 'center'],
        'nb_warn'       => ['type' => 'integer',      'label' => 'AuditPointsToImprove', 'enabled' => 1, 'position' => 140, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'csslist' => 'center'],
        'cms'           => ['type' => 'varchar(64)',  'label' => 'AuditCms',         'enabled' => 1, 'position' => 150, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1],
        'nb_pages'      => ['type' => 'integer',      'label' => 'AuditMenuSections', 'enabled' => 1, 'position' => 160, 'notnull' => 0, 'visible' => -5, 'noteditable' => 1, 'csslist' => 'center'],
        'offer'         => ['type' => 'select',       'label' => 'AuditRecommendedOffer', 'enabled' => 1, 'position' => 170, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'arrayofkeyval' => ['landing' => 'DoliAgencyOfferLanding', 'vitrine' => 'DoliAgencyOfferVitrine', 'illimite' => 'DoliAgencyOfferIllimite']],
        'error'         => ['type' => 'text',         'label' => 'AuditError',       'enabled' => 1, 'position' => 180, 'notnull' => 0, 'visible' => 0, 'noteditable' => 1],
        'result'        => ['type' => 'text',         'label' => 'AuditResult',      'enabled' => 1, 'position' => 190, 'notnull' => 0, 'visible' => 0, 'noteditable' => 1],
        'fk_soc'        => ['type' => 'integer:Societe:societe/class/societe.class.php:1', 'label' => 'ThirdParty', 'picto' => 'company', 'enabled' => 1, 'position' => 210, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'index' => 1, 'css' => 'maxwidth500 widthcentpercentminusxx', 'csslist' => 'tdoverflowmax150'],
        'fk_project'    => ['type' => 'integer:Project:projet/class/project.class.php:1', 'label' => 'AuditOpportunity', 'picto' => 'project', 'enabled' => 1, 'position' => 220, 'notnull' => 0, 'visible' => 5, 'noteditable' => 1, 'index' => 1, 'css' => 'maxwidth500 widthcentpercentminusxx', 'csslist' => 'tdoverflowmax150'],
        'fk_user_creat' => ['type' => 'integer:User:user/class/user.class.php', 'label' => 'UserAuthor', 'picto' => 'user', 'enabled' => 1, 'position' => 230, 'notnull' => 1, 'visible' => 0, 'foreignkey' => 'user.rowid'],
        'fk_user_modif' => ['type' => 'integer:User:user/class/user.class.php', 'label' => 'UserModif',  'picto' => 'user', 'enabled' => 1, 'position' => 240, 'notnull' => 0, 'visible' => 0, 'foreignkey' => 'user.rowid'],
    ];

    /**
     * @var int ID
     */
    public int $rowid;

    /**
     * @var string Ref
     */
    public $ref;

    /**
     * @var string Ref ext
     */
    public $ref_ext;

    /**
     * @var int Entity
     */
    public $entity;

    /**
     * @var int|string Creation date
     */
    public $date_creation;

    /**
     * @var int|string Timestamp
     */
    public $tms;

    /**
     * @var string Import key
     */
    public $import_key;

    /**
     * @var int Status
     */
    public $status;

    /**
     * @var string|null Company name
     */
    public $label;

    /**
     * @var string Website address
     */
    public $url = '';

    /**
     * @var string|null Domain, without www.
     */
    public $domain;

    /**
     * @var string|null Contact email of the company
     */
    public $email;

    /**
     * @var string|null First name of the contact at the company
     */
    public $firstname;

    /**
     * @var string|null Last name of the contact at the company
     */
    public $lastname;

    /**
     * @var string|null Campaign: list of sites audited together
     */
    public $campaign;

    /**
     * @var int|string|null Date of the last audit
     */
    public $date_audit;

    /**
     * @var int|string|null Date the proposed mail was sent
     */
    public $date_email;

    /**
     * @var string|null Why the last sending of the proposed mail failed
     */
    public $email_error;

    /**
     * @var int|null Score out of 100
     */
    public $score;

    /**
     * @var int|null Critical findings
     */
    public $nb_crit;

    /**
     * @var int|null Findings to improve
     */
    public $nb_warn;

    /**
     * @var string|null CMS or technology of the site
     */
    public $cms;

    /**
     * @var int|null Sections of the main menu
     */
    public $nb_pages;

    /**
     * @var string|null Recommended offer code
     */
    public $offer;

    /**
     * @var string|null Why the site could not be audited
     */
    public $error;

    /**
     * @var string|null Full result of the audit, JSON
     */
    public $result;

    /**
     * @var int|string|null Third party (prospect)
     */
    public $fk_soc;

    /**
     * @var int|string|null Project used as opportunity
     */
    public $fk_project;

    /**
     * @var int User ID
     */
    public $fk_user_creat;

    /**
     * @var int|null User ID
     */
    public $fk_user_modif;

    /**
     * @var string Output of the scheduled job
     */
    public $output = '';

    /**
     * Constructor
     *
     * @param  DoliDB    $db Database handler
     * @throws Exception
     */
    public function __construct(DoliDB $db)
    {
        parent::__construct($db, $this->module, $this->element);

        // The list of Saturne edits in place every column it can, noteditable or not: what the audit measured stays read-only
        foreach ($this->fields as $key => $field) {
            if (!empty($field['noteditable'])) {
                $this->fields[$key]['noedit'] = 1;
            }
        }
    }

    /**
     * Create object into database: reference and domain are set from the address
     *
     * @param  User     $user      User that creates
     * @param  int<0,1> $noTrigger 0 = launch triggers after, 1 = disable triggers
     * @return int                 Return integer 0 < if KO, ID of created object if OK
     */
    public function create(User $user, int $noTrigger = 0): int
    {
        $this->url    = SiteAuditor::normalizeUrl((string) $this->url);
        $this->domain = SiteAuditor::getDomain($this->url);
        if (empty($this->ref) || $this->ref == '(PROV)') {
            $this->ref = $this->getNextNumRef();
        }
        if ($this->status === null || $this->status === '') {
            $this->status = self::STATUS_PENDING;
        }

        return parent::create($user, $noTrigger);
    }

    /**
     * Update object into database, domain kept in line with the address
     *
     * @param  User     $user      User that modifies
     * @param  int<0,1> $noTrigger 0 = launch triggers after, 1 = disable triggers
     * @return int                 Return integer 0 < if KO, > 0 if OK
     */
    public function update(User $user, int $noTrigger = 0): int
    {
        $this->url    = SiteAuditor::normalizeUrl((string) $this->url);
        $this->domain = SiteAuditor::getDomain($this->url);

        return parent::update($user, $noTrigger);
    }

    /**
     * Return the status
     *
     * @param  int    $status ID status
     * @param  int    $mode   0 = long label, 1 = short label, 2 = Picto + short label, 3 = Picto, 4 = Picto + long label, 5 = Short label + Picto, 6 = Long label + Picto
     * @return string         Label of status
     */
    public function LibStatut(int $status, int $mode = 0): string
    {
        global $langs;

        $labels = [
            self::STATUS_DELETED     => ['Deleted', 'status9'],
            self::STATUS_PENDING     => ['AuditPending', 'status0'],
            self::STATUS_RUNNING     => ['AuditRunning', 'status3'],
            self::STATUS_DONE        => ['AuditDone', 'status4'],
            self::STATUS_UNREACHABLE => ['AuditUnreachable', 'status8'],
        ];
        [$label, $statusType] = $labels[$status] ?? $labels[self::STATUS_PENDING];
        $label = $langs->transnoentitiesnoconv($label);

        return dolGetStatus($label, $label, '', $statusType, $mode);
    }

    /**
     * Full result of the last audit
     *
     * @return array<string, mixed> Result, empty if the site was never audited
     */
    public function getResult(): array
    {
        $result = json_decode((string) $this->result, true);

        return is_array($result) ? $result : [];
    }

    /**
     * Offer the last audit recommended, whatever was chosen since
     *
     * @return string Offer code, empty if the site was never audited
     */
    public function getRecommendedOffer(): string
    {
        return (string) ($this->getResult()['offer'] ?? '');
    }

    /**
     * The offer was chosen by hand, not the one the audit recommended
     *
     * @return bool True when the offer differs from the recommended one
     */
    public function isOfferChosen(): bool
    {
        $recommended = $this->getRecommendedOffer();

        return !empty($this->offer) && $recommended !== '' && $this->offer !== $recommended;
    }

    /**
     * Change the offer proposed to the prospect, and the amount of its opportunity unless it was changed by hand
     *
     * @param  User   $user  User changing the offer
     * @param  string $offer Offer code, one of SiteAuditor::OFFERS
     * @return int           > 0 if OK, < 0 if KO
     */
    public function setOffer(User $user, string $offer): int
    {
        global $langs;

        if (!isset(SiteAuditor::OFFERS[$offer])) {
            $this->error = $langs->trans('ErrorBadValueForParameter', $offer, 'offer');
            return -1;
        }
        if ($offer === $this->offer) {
            return 1;
        }

        $previousAmount = isset(SiteAuditor::OFFERS[(string) $this->offer]) ? SiteAuditor::OFFERS[(string) $this->offer]['monthly'] * SiteAuditor::OFFER_COMMITMENT_MONTHS : null;

        $this->db->begin();

        $this->offer = $offer;
        if ($this->update($user, 1) < 0) {
            $this->db->rollback();
            return -1;
        }

        if (!empty($this->fk_project)) {
            require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
            $project = new Project($this->db);
            // An amount typed on the opportunity is the user's: only the one the audit set follows the offer
            if ($project->fetch((int) $this->fk_project) > 0 && ($previousAmount === null || (float) $project->opp_amount == $previousAmount)) {
                $project->opp_amount = SiteAuditor::OFFERS[$offer]['monthly'] * SiteAuditor::OFFER_COMMITMENT_MONTHS;
                if ($project->update($user, 1) < 0) {
                    $this->db->rollback();
                    $this->error  = $project->error;
                    $this->errors = $project->errors;
                    return -1;
                }
            }
        }

        $this->db->commit();

        // The report already made shows the former offer, and it is the one the proposed mail would join
        if ($this->getReportPath($user, false) !== '' && $this->generateReport($user) === '') {
            dol_syslog(__METHOD__ . ' report not made again: ' . $this->error, LOG_WARNING);
        }

        return 1;
    }

    /**
     * Put audits back in the queue: the page of the campaign, else the scheduled job, audits them again
     *
     * @param  int[] $ids IDs of the audits
     * @return int[]      IDs queued, without the audits running right now
     */
    public function queueAudits(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (empty($ids)) {
            return [];
        }

        $sql  = 'UPDATE ' . $this->db->prefix() . $this->table_element . ' SET status = ' . self::STATUS_PENDING;
        $sql .= ' WHERE rowid IN (' . $this->db->sanitize(implode(',', $ids)) . ')';
        $sql .= ' AND entity IN (' . getEntity($this->element) . ')';
        $sql .= ' AND status <> ' . self::STATUS_RUNNING;
        if (!$this->db->query($sql)) {
            $this->error = $this->db->lasterror();
            return [];
        }

        $queued = [];
        $sql    = 'SELECT rowid FROM ' . $this->db->prefix() . $this->table_element;
        $sql   .= ' WHERE rowid IN (' . $this->db->sanitize(implode(',', $ids)) . ')';
        $sql   .= ' AND entity IN (' . getEntity($this->element) . ')';
        $sql   .= ' AND status = ' . self::STATUS_PENDING;
        $resql  = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $queued[] = (int) $obj->rowid;
        }

        return $queued;
    }

    /**
     * Mark the audit as running, unless another process already is on it
     *
     * @return bool True when this process may run the audit
     */
    public function claim(): bool
    {
        // tms is set too: a stale run taken over keeps status 3, and MySQL counts only the rows that change
        $sql  = 'UPDATE ' . $this->db->prefix() . $this->table_element . ' SET status = ' . self::STATUS_RUNNING;
        $sql .= ", tms = '" . $this->db->idate(dol_now()) . "'";
        $sql .= ' WHERE rowid = ' . ((int) $this->id);
        $sql .= ' AND (status <> ' . self::STATUS_RUNNING . " OR tms < '" . $this->db->idate(dol_now() - self::RUNNING_TIMEOUT * 60) . "')";
        $resql = $this->db->query($sql);
        if (!$resql || $this->db->affected_rows($resql) < 1) {
            return false;
        }
        $this->status = self::STATUS_RUNNING;

        return true;
    }

    /**
     * Audit the site, then open the opportunity of the prospect if it does not exist yet
     *
     * @param  User $user User running the audit
     * @return int        > 0 if OK, 0 if another process is already auditing it, < 0 if KO
     */
    public function runAudit(User $user): int
    {
        if (!$this->claim()) {
            return 0;
        }

        @set_time_limit(300);

        // The screenshots of a former audit are replaced
        $captureDir = $this->getCaptureDir();
        if (is_dir($captureDir)) {
            dol_delete_dir_recursive($captureDir);
        }

        // An offer chosen by hand is kept by the new audit
        $chosenOffer = $this->isOfferChosen() ? $this->offer : null;

        $auditor = new SiteAuditor();
        $result  = $auditor->audit((string) $this->url, $captureDir);

        $unreachable      = !empty($result['error']);
        $this->date_audit = dol_now();
        $this->error      = $unreachable ? $result['error'] : null;
        $this->result     = json_encode($result);
        $this->cms        = $unreachable ? null : ($result['cms'] ?? null);
        $this->nb_pages   = $unreachable ? null : ($result['nb_pages'] ?? null);
        $this->score      = $unreachable ? null : $result['score'];
        $this->nb_crit    = $unreachable ? null : $result['nb_crit'];
        $this->nb_warn    = $unreachable ? null : $result['nb_warn'];
        $this->offer      = $chosenOffer ?? ($unreachable ? null : $result['offer']);
        $this->status     = $unreachable ? self::STATUS_UNREACHABLE : self::STATUS_DONE;

        if ($this->update($user, 1) < 0) {
            return -1;
        }

        if (empty($this->fk_project) && $this->createOpportunity($user) < 0) {
            return -1;
        }

        return 1;
    }

    /**
     * Audits left pending, run by the scheduled job
     *
     * @return int 0 if OK, < 0 if KO (scheduled job convention)
     */
    public function runPendingAudits(): int
    {
        global $user;

        $sql  = 'SELECT rowid FROM ' . $this->db->prefix() . $this->table_element;
        $sql .= ' WHERE entity IN (' . getEntity($this->element) . ')';
        $sql .= ' AND (status = ' . self::STATUS_PENDING;
        $sql .= ' OR (status = ' . self::STATUS_RUNNING . " AND tms < '" . $this->db->idate(dol_now() - self::RUNNING_TIMEOUT * 60) . "'))";
        $sql .= ' ORDER BY rowid ASC';
        $sql .= $this->db->plimit(self::AUDITS_PER_CRON_RUN);

        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            return -1;
        }

        $ids = [];
        while ($obj = $this->db->fetch_object($resql)) {
            $ids[] = (int) $obj->rowid;
        }

        $done = 0;
        foreach ($ids as $id) {
            $siteAudit = new self($this->db);
            if ($siteAudit->fetch($id) > 0 && $siteAudit->runAudit($user) > 0) {
                $done++;
            }
        }
        $this->output = $done . ' / ' . count($ids);

        return 0;
    }

    /**
     * Prospect and opportunity of the audited company
     *
     * The third party is looked for by website then by name, the opportunity of a previous audit of the same
     * site is reused: auditing a list twice must not double the pipeline
     *
     * @param  User $user User creating the opportunity
     * @return int        ID of the project, < 0 if KO
     */
    public function createOpportunity(User $user): int
    {
        global $langs, $mysoc;

        if (!empty($this->fk_project)) {
            return (int) $this->fk_project;
        }

        require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
        require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
        require_once DOL_DOCUMENT_ROOT . '/core/class/extrafields.class.php';

        $this->db->begin();

        $thirdparty = new Societe($this->db);
        $socid      = !empty($this->fk_soc) ? (int) $this->fk_soc : $this->findThirdParty();
        if ($socid > 0) {
            $thirdparty->fetch($socid);
        } else {
            $thirdparty->name        = !empty($this->label) ? $this->label : $this->domain;
            $thirdparty->client      = 2;
            $thirdparty->code_client = -1;
            $thirdparty->status      = 1;
            $thirdparty->url         = $this->url;
            $thirdparty->country_id  = $mysoc->country_id;
            if ($this->getOwnEmail() !== '') {
                $thirdparty->email = $this->getOwnEmail();
            }
            $socid = $thirdparty->create($user);
            // A third party refused by the setup (mandatory fields) does not block the opportunity
            if ($socid <= 0) {
                dol_syslog(__METHOD__ . ' third party not created: ' . $thirdparty->error, LOG_WARNING);
                $socid = 0;
            }
        }

        $contactId = $this->findOrCreateContact($user, $socid);

        $projectId = $this->findOpportunity();
        if ($projectId <= 0) {
            $project = new Project($this->db);

            $project->ref               = $this->getNextProjectRef($thirdparty, $project);
            $project->socid             = $socid > 0 ? $socid : null;
            $project->title             = dol_trunc($langs->transnoentities('AuditOpportunityTitle', !empty($this->label) ? $this->label : $this->domain), 250, 'right', 'UTF-8', 1);
            $project->description       = $this->getOpportunityDescription();
            $project->usage_opportunity = 1;
            $project->usage_task        = 1;
            $project->date_c            = dol_now();
            $project->date_start        = dol_now();
            $project->status            = getDolGlobalString('PROJECT_CREATE_NO_DRAFT') ? Project::STATUS_VALIDATED : Project::STATUS_DRAFT;

            [$project->opp_status, $project->opp_percent] = $this->getFirstLeadStatus();
            if (!empty($this->offer) && isset(SiteAuditor::OFFERS[$this->offer])) {
                $project->opp_amount = SiteAuditor::OFFERS[$this->offer]['monthly'] * SiteAuditor::OFFER_COMMITMENT_MONTHS;
            }

            // Opportunity fields of ReedCRM, when it is there
            $extraFields = new ExtraFields($this->db);
            $extraFields->fetch_name_optionals_label($project->table_element);
            $projectExtraFields = $extraFields->attributes[$project->table_element]['label'] ?? [];
            if (isset($projectExtraFields['reedcrm_website'])) {
                $project->array_options['options_reedcrm_website'] = $this->url;
            }
            if (isset($projectExtraFields['reedcrm_email']) && !empty($this->email)) {
                $project->array_options['options_reedcrm_email'] = $this->getOwnEmail() ?: $this->email;
            }

            $projectId = $project->create($user);
            if ($projectId <= 0) {
                $this->db->rollback();
                $this->error  = $project->error;
                $this->errors = $project->errors;
                return -1;
            }
            $project->add_contact($user->id, 'PROJECTLEADER', 'internal');
            // The contact of an opportunity in ReedCRM, else the project leader on the customer side (core types)
            if ($contactId > 0 && $project->add_contact($contactId, 'PROJECTADDRESS', 'external') < 0) {
                $project->add_contact($contactId, 'PROJECTLEADER', 'external');
            }
        }

        $this->fk_soc     = $socid > 0 ? $socid : null;
        $this->fk_project = $projectId;
        if ($this->update($user, 1) < 0) {
            $this->db->rollback();
            return -1;
        }

        $this->db->commit();

        return $projectId;
    }

    /**
     * Third party whose website is the audited site, or with the same name
     *
     * @return int ID of the third party, 0 if none
     */
    private function findThirdParty(): int
    {
        if (empty($this->domain)) {
            return 0;
        }

        $sql  = 'SELECT rowid, url FROM ' . $this->db->prefix() . 'societe';
        $sql .= ' WHERE entity IN (' . getEntity('societe') . ')';
        $sql .= " AND url LIKE '%" . $this->db->escape($this->db->escapeforlike($this->domain)) . "%'";
        $sql .= ' ORDER BY rowid ASC';
        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                if (SiteAuditor::getDomain((string) $obj->url) === $this->domain) {
                    return (int) $obj->rowid;
                }
            }
        }

        if (!empty($this->label)) {
            $sql  = 'SELECT rowid FROM ' . $this->db->prefix() . 'societe';
            $sql .= ' WHERE entity IN (' . getEntity('societe') . ')';
            $sql .= " AND nom = '" . $this->db->escape($this->label) . "'";
            $sql .= ' ORDER BY rowid ASC';
            $sql .= $this->db->plimit(1);
            $resql = $this->db->query($sql);
            if ($resql && ($obj = $this->db->fetch_object($resql))) {
                return (int) $obj->rowid;
            }
        }

        return 0;
    }

    /**
     * Contact named by the list of sites, at the prospect: the same person is not added twice
     *
     * @param  User $user  User creating the contact
     * @param  int  $socid ID of the prospect, 0 if it could not be created
     * @return int         ID of the contact, 0 when the list names nobody or the contact is refused
     */
    private function findOrCreateContact(User $user, int $socid): int
    {
        $firstname = trim((string) $this->firstname);
        $lastname  = trim((string) $this->lastname);
        if ($firstname === '' && $lastname === '') {
            return 0;
        }
        $email = $this->getOwnEmail();

        if ($socid > 0) {
            $sameName = "LOWER(firstname) = '" . $this->db->escape(mb_strtolower($firstname)) . "' AND LOWER(lastname) = '" . $this->db->escape(mb_strtolower($lastname)) . "'";
            $sql      = 'SELECT rowid FROM ' . $this->db->prefix() . 'socpeople';
            $sql     .= ' WHERE entity IN (' . getEntity('contact') . ')';
            $sql     .= ' AND fk_soc = ' . $socid;
            $sql     .= ' AND (' . ($email !== '' ? "email = '" . $this->db->escape($email) . "' OR " : '') . '(' . $sameName . '))';
            $sql     .= ' ORDER BY rowid ASC';
            $sql     .= $this->db->plimit(1);
            $resql = $this->db->query($sql);
            if ($resql && ($obj = $this->db->fetch_object($resql))) {
                return (int) $obj->rowid;
            }
        }

        require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';

        $contact             = new Contact($this->db);
        $contact->socid      = $socid;
        $contact->firstname  = $firstname;
        $contact->lastname   = $lastname;
        $contact->name_alias = '';
        $contact->email      = $email;
        $contact->status     = 1;
        $contactId = $contact->create($user);
        // A contact refused by the setup (mandatory fields) does not block the opportunity
        if ($contactId <= 0) {
            dol_syslog(__METHOD__ . ' contact not created: ' . $contact->error, LOG_WARNING);
            return 0;
        }

        return (int) $contactId;
    }

    /**
     * Opportunity opened by a previous audit of the same site
     *
     * @return int ID of the project, 0 if none
     */
    private function findOpportunity(): int
    {
        if (empty($this->domain)) {
            return 0;
        }

        $sql  = 'SELECT a.fk_project FROM ' . $this->db->prefix() . $this->table_element . ' as a';
        $sql .= ' INNER JOIN ' . $this->db->prefix() . 'projet as p ON p.rowid = a.fk_project';
        $sql .= ' WHERE a.entity IN (' . getEntity($this->element) . ')';
        $sql .= " AND a.domain = '" . $this->db->escape($this->domain) . "'";
        $sql .= ' AND a.rowid <> ' . ((int) $this->id);
        $sql .= ' ORDER BY a.rowid DESC';
        $sql .= $this->db->plimit(1);
        $resql = $this->db->query($sql);
        if ($resql && ($obj = $this->db->fetch_object($resql))) {
            return (int) $obj->fk_project;
        }

        return 0;
    }

    /**
     * First active status of the opportunity pipeline (Prospection)
     *
     * @return array{0: int|null, 1: float|null} ID and percentage of the status
     */
    private function getFirstLeadStatus(): array
    {
        $sql  = 'SELECT rowid, percent FROM ' . $this->db->prefix() . 'c_lead_status';
        $sql .= ' WHERE active = 1';
        $sql .= " ORDER BY (code = 'PROSP') DESC, position ASC";
        $sql .= $this->db->plimit(1);
        $resql = $this->db->query($sql);
        if ($resql && ($obj = $this->db->fetch_object($resql))) {
            return [(int) $obj->rowid, (float) $obj->percent];
        }

        return [null, null];
    }

    /**
     * Next reference of a project, from the numbering module chosen in the project setup
     *
     * @param  Societe $thirdparty Third party of the project
     * @param  Project $project    Project
     * @return string              Reference
     */
    private function getNextProjectRef(Societe $thirdparty, Project $project): string
    {
        global $conf;

        $moduleName = getDolGlobalString('PROJECT_ADDON', 'mod_project_simple');
        $dirModels  = array_merge(['/'], (array) $conf->modules_parts['models']);
        foreach ($dirModels as $relativeDir) {
            $file = dol_buildpath($relativeDir . 'core/modules/project/' . $moduleName . '.php', 0);
            if (file_exists($file)) {
                require_once $file;
                $numbering = new $moduleName();
                return (string) $numbering->getNextValue($thirdparty, $project);
            }
        }

        return '';
    }

    /**
     * Description of the opportunity: what the audit found and the offer to present
     *
     * @return string Plain text
     */
    public function getOpportunityDescription(): string
    {
        global $conf, $langs;

        dol_include_once('/doliagency/lib/doliagency_siteaudit.lib.php');

        $lines = [];
        if ((int) $this->status === self::STATUS_UNREACHABLE) {
            $lines[] = $langs->transnoentities('AuditOpportunityUnreachable', $this->url, dol_print_date($this->date_audit, 'day'), $this->error);
            return implode("\n", $lines);
        }

        $lines[] = $langs->transnoentities('AuditOpportunitySummary', $this->url, dol_print_date($this->date_audit, 'day'), $this->score);
        $lines[] = $langs->transnoentities('AuditOpportunityPoints', $this->nb_crit, $this->nb_warn);
        if (!empty($this->offer) && isset(SiteAuditor::OFFERS[$this->offer])) {
            $offer   = SiteAuditor::OFFERS[$this->offer];
            $lines[] = $langs->transnoentities('AuditOpportunityOffer', doliagency_siteaudit_offer_label($this->offer), price($offer['monthly'], 0, $langs, 1, 0, 0, $conf->currency), SiteAuditor::OFFER_COMMITMENT_MONTHS);
        }
        $lines[] = $langs->transnoentities('AuditOpportunityReference', $this->ref);

        $points = doliagency_siteaudit_main_points($this->getResult(), 6);
        if (!empty($points)) {
            $lines[] = '';
            $lines[] = $langs->transnoentities('AuditMainPoints');
            foreach ($points as $point) {
                $lines[] = '- ' . $point;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * First valid address of a text: a list of sites often gives several of them for a company, "contact@site.fr, info@site.fr"
     *
     * @param  string|null $text Address, or addresses separated by a comma, a semicolon, a slash or a space
     * @return string            Address, empty when there is no valid one
     */
    public static function firstEmail(?string $text): string
    {
        foreach (preg_split('~[\s,;/|]+~', (string) $text, -1, PREG_SPLIT_NO_EMPTY) as $address) {
            $address = trim($address, '<>()"\'.');
            if (isValidEmail($address)) {
                return $address;
            }
        }

        return '';
    }

    /**
     * Address of the audit itself
     *
     * @return string Address, empty when it has no valid one
     */
    public function getOwnEmail(): string
    {
        return self::firstEmail($this->email);
    }

    /**
     * Address the proposed mail goes to: the one of the audit (list of sites, typed), else the one of its third party
     *
     * @return string Address, empty when neither has a valid one
     */
    public function getRecipientEmail(): string
    {
        // One query per third party, a list asks for many audits of the same prospects
        static $thirdpartyEmails = [];

        $email = $this->getOwnEmail();
        if ($email !== '') {
            return $email;
        }
        $socid = (int) $this->fk_soc;
        if ($socid <= 0) {
            return '';
        }
        if (!array_key_exists($socid, $thirdpartyEmails)) {
            $obj                        = $this->db->getRow('SELECT email FROM ' . $this->db->prefix() . 'societe WHERE rowid = ' . $socid);
            $thirdpartyEmails[$socid] = is_object($obj) ? self::firstEmail($obj->email) : '';
        }

        return $thirdpartyEmails[$socid];
    }

    /**
     * Folder of the screenshots of the site taken by the last audit
     *
     * @return string Full path
     */
    public function getCaptureDir(): string
    {
        global $conf;

        $entity = !empty($this->entity) ? (int) $this->entity : (int) $conf->entity;

        return ($conf->doliagency->multidir_output[$entity] ?? $conf->doliagency->dir_output) . '/siteaudit/' . dol_sanitizeFileName((string) $this->ref) . '/captures';
    }

    /**
     * Screenshots of the site taken by the last audit
     *
     * @return array<string, string> Full path by screen (desktop, mobile, tablet), only the ones on disk
     */
    public function getCaptures(): array
    {
        $captures = [];
        foreach (($this->getResult()['captures'] ?? []) as $screen => $file) {
            $path = $this->getCaptureDir() . '/' . basename((string) $file);
            if (is_file($path)) {
                $captures[(string) $screen] = $path;
            }
        }

        return $captures;
    }

    /**
     * Report of the audit as a PDF: the last one generated, a new one when there is none or when it is older than the
     * last audit of the site
     *
     * @param  User   $user     User asking (author of a new report)
     * @param  bool   $generate Generate a report when there is none up to date
     * @return string           Full path of the PDF, empty when there is none (error in $this->error)
     */
    public function getReportPath(User $user, bool $generate = true): string
    {
        global $conf, $langs;

        require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

        $dir   = ($conf->doliagency->multidir_output[$conf->entity] ?? '') . '/siteauditdocument/' . dol_sanitizeFileName((string) $this->ref);
        $files = is_dir($dir) ? dol_dir_list($dir, 'files', 0, '\.pdf$', '', 'date', SORT_DESC, 1) : [];
        if (!empty($files) && (int) $files[0]['date'] >= (int) $this->date_audit) {
            return $files[0]['fullname'];
        }
        if (!$generate) {
            return '';
        }

        return $this->generateReport($user);
    }

    /**
     * Generate a new report of the audit (PDF)
     *
     * @param  User   $user User asking (author of the report)
     * @return string       Full path of the PDF, empty when it could not be made (error in $this->error)
     */
    public function generateReport(User $user): string
    {
        global $conf, $langs;

        require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

        $dir = ($conf->doliagency->multidir_output[$conf->entity] ?? '') . '/siteauditdocument/' . dol_sanitizeFileName((string) $this->ref);

        dol_include_once('/doliagency/class/doliagencydocuments/siteauditdocument.class.php');
        $document = new SiteAuditDocument($this->db);
        $moreParams = ['object' => $this, 'user' => $user, 'zone' => 'private', 'specimen' => 0];
        if ($document->generateDocument('siteauditdocument', $langs, 0, 0, 0, $moreParams) <= 0) {
            $this->error  = $document->error ?: $langs->transnoentities('AuditReportNotGenerated');
            $this->errors = $document->errors;
            return '';
        }
        $files = dol_dir_list($dir, 'files', 0, '\.pdf$', '', 'date', SORT_DESC, 1);

        return !empty($files) ? $files[0]['fullname'] : '';
    }

    /**
     * Send the proposed mail to the prospect, then keep the trace: date on the audit, event on the prospect and the opportunity
     *
     * @param  User   $user      User sending
     * @param  string $senderKey Sender (key of DoliAgencyMailer::senders())
     * @param  string $to        Recipient
     * @param  string $subject   Subject
     * @param  string $body         Plain text
     * @param  bool   $attachReport Attach the report of the audit (PDF), generated when needed
     * @return int                  > 0 if sent, < 0 if KO (error in $this->error)
     */
    public function sendProposedEmail(User $user, string $senderKey, string $to, string $subject, string $body, bool $attachReport = true): int
    {
        global $langs;

        dol_include_once('/doliagency/class/doliagencymailer.class.php');
        require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';

        $to = trim($to);
        if (!isValidEmail($to)) {
            $this->error = $langs->transnoentities('AuditEmailMissingTo');
            return -1;
        }
        if (trim($subject) === '' || trim($body) === '') {
            $this->error = $langs->transnoentities('AuditEmailMissingFields');
            return -1;
        }

        // The report leaves with the mail, under a name the prospect reads: audit-<site>.pdf
        $attachments = [];
        if ($attachReport) {
            $report = $this->getReportPath($user);
            if ($report === '') {
                return -1;
            }
            $attachments[] = ['path' => $report, 'name' => 'audit-' . dol_sanitizeFileName((string) $this->domain) . '.pdf', 'mime' => 'application/pdf'];
        }

        $mailer  = new DoliAgencyMailer($this->db);
        $senders = $mailer->senders($user);
        if (!$mailer->send($user, $senderKey, $to, $subject, DoliAgencyMailer::textToHtml($body), $attachments)) {
            // Kept on the audit: the list shows which mails did not leave, and why
            $this->error       = $mailer->error !== '' ? $mailer->error : $langs->transnoentities('DoliAgencyMailRefused');
            $this->email_error = dol_trunc($this->error, 500, 'right', 'UTF-8', 1);
            $this->update($user, 1);
            return -1;
        }
        $from = $senders[$senderKey];

        $this->date_email  = dol_now();
        $this->email_error = null;
        if (empty($this->email)) {
            $this->email = $to;
        }
        $this->update($user, 1);

        // The mail in the events of the prospect and of the opportunity, where the follow-up of the sale happens
        $event                = new ActionComm($this->db);
        $event->type_code     = 'AC_EMAIL';
        $event->code          = 'AC_DOLIAGENCY_SENTBYMAIL';
        $event->label         = dol_trunc($langs->transnoentities('AuditEmailEventLabel', $this->ref), 120, 'right', 'UTF-8', 1);
        $event->note_private  = $langs->transnoentities('AuditEmailFrom') . ' : ' . $from['email'] . "\n" . $langs->transnoentities('AuditEmailTo') . ' : ' . $to . "\n" . $langs->transnoentities('AuditEmailSubjectLabel') . ' : ' . $subject . "\n";
        if (!empty($attachments)) {
            $event->note_private .= $langs->transnoentities('AuditEmailAttachment') . ' : ' . $attachments[0]['name'] . "\n";
        }
        $event->note_private .= "\n" . $body;
        $event->datep         = $this->date_email;
        $event->datef         = $this->date_email;
        $event->percentage    = -1;
        $event->userownerid   = $user->id;
        $event->socid         = (int) $this->fk_soc;
        $event->fk_project    = (int) $this->fk_project;
        $event->fk_element    = $this->id;
        $event->elementtype   = $this->element . '@' . $this->module;
        $event->email_from    = $from['email'];
        $event->email_to      = $to;
        $event->email_subject = $subject;
        $event->email_msgid   = $mailer->messageId;
        if ($event->create($user) <= 0) {
            dol_syslog(__METHOD__ . ' event not recorded: ' . $event->error, LOG_WARNING);
        }

        return 1;
    }

    /**
     * Audits whose proposed mail is still to send: done, with an address, not sent yet. The ones that failed come last
     *
     * @param  int[]  $ids      Among these audits only, all of them when empty
     * @param  string $campaign Of this campaign only, all of them when empty
     * @return int[]            IDs
     */
    public function getEmailsToSend(array $ids = [], string $campaign = ''): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));

        $sql  = 'SELECT t.rowid, t.email, s.email AS thirdparty_email';
        $sql .= ' FROM ' . $this->db->prefix() . $this->table_element . ' AS t';
        $sql .= ' LEFT JOIN ' . $this->db->prefix() . 'societe AS s ON s.rowid = t.fk_soc';
        $sql .= ' WHERE t.entity IN (' . getEntity($this->element) . ')';
        $sql .= ' AND t.status = ' . self::STATUS_DONE;
        $sql .= ' AND t.date_email IS NULL';
        if (!empty($ids)) {
            $sql .= ' AND t.rowid IN (' . $this->db->sanitize(implode(',', $ids)) . ')';
        }
        if ($campaign !== '') {
            $sql .= " AND t.campaign = '" . $this->db->escape($campaign) . "'";
        }
        $sql  .= ' ORDER BY CASE WHEN t.email_error IS NULL THEN 0 ELSE 1 END ASC, t.rowid ASC';
        $resql = $this->db->query($sql);
        if (!$resql) {
            $this->error = $this->db->lasterror();
            return [];
        }

        $toSend = [];
        while ($obj = $this->db->fetch_object($resql)) {
            if (self::firstEmail($obj->email) !== '' || self::firstEmail($obj->thirdparty_email) !== '') {
                $toSend[] = (int) $obj->rowid;
            }
        }

        return $toSend;
    }

    /**
     * Campaigns, the last one first
     *
     * @return string[] Names
     */
    public function getCampaigns(): array
    {
        $campaigns = [];

        $sql   = 'SELECT t.campaign, MAX(t.rowid) AS lastid FROM ' . $this->db->prefix() . $this->table_element . ' AS t';
        $sql  .= ' WHERE t.entity IN (' . getEntity($this->element) . ")";
        $sql  .= " AND t.campaign IS NOT NULL AND t.campaign <> ''";
        $sql  .= ' GROUP BY t.campaign ORDER BY lastid DESC';
        $resql = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $campaigns[] = (string) $obj->campaign;
        }

        return $campaigns;
    }

    /**
     * Mails of a batch of the mass sending: the number of the EMailing module when it sets one
     *
     * @return int Mails
     */
    public static function getEmailsPerBatch(): int
    {
        $limit = getDolGlobalInt('MAILING_LIMIT_SENDBYWEB');

        return $limit > 0 ? $limit : self::EMAILS_PER_BATCH;
    }

    /**
     * Take the mail of the audit, so that two people sending the same list never write twice to a prospect
     *
     * @return bool True when this process may send it
     */
    private function claimEmail(): bool
    {
        $sql  = 'UPDATE ' . $this->db->prefix() . $this->table_element . " SET email_error = '" . self::EMAIL_INTERRUPTED . "'";
        $sql .= ", tms = '" . $this->db->idate(dol_now()) . "'";
        $sql .= ' WHERE rowid = ' . ((int) $this->id);
        $sql .= ' AND status = ' . self::STATUS_DONE;
        $sql .= ' AND date_email IS NULL';
        $sql .= " AND (email_error IS NULL OR email_error <> '" . self::EMAIL_INTERRUPTED . "' OR tms < '" . $this->db->idate(dol_now() - self::EMAIL_TIMEOUT * 60) . "')";
        $resql = $this->db->query($sql);

        return $resql && $this->db->affected_rows($resql) > 0;
    }

    /**
     * Send the proposed mail as it is, with the report: one mail of a mass sending
     *
     * @param  User   $user      User sending
     * @param  string $senderKey Sender (key of DoliAgencyMailer::senders())
     * @return int               > 0 if sent, 0 if there is nothing to send (already sent, or on its way), < 0 if KO (error in $this->error)
     */
    public function sendEmailOfBatch(User $user, string $senderKey): int
    {
        global $langs;

        dol_include_once('/doliagency/lib/doliagency_siteaudit.lib.php');

        if ($this->getRecipientEmail() === '' || !$this->claimEmail()) {
            return 0;
        }

        $proposed = doliagency_siteaudit_proposed_email($this, $user);
        if ($this->sendProposedEmail($user, $senderKey, $proposed['to'], $proposed['subject'], $proposed['body']) > 0) {
            return 1;
        }

        // Whatever stopped it (report not generated, server...), the list says why
        $this->error       = (string) $this->error !== '' ? $this->error : $langs->transnoentities('DoliAgencyMailRefused');
        $this->email_error = dol_trunc($this->error, 500, 'right', 'UTF-8', 1);
        $this->update($user, 1);

        return -1;
    }

    /**
     * Read a list of sites: a CSV (comma, semicolon or tab, with or without header) or one address per line
     *
     * @param  string                                              $text Text of the file and of the pasted list
     * @return array<int, array{url: string, label: string, firstname: string, lastname: string, email: string}> Sites, without duplicates
     */
    public static function parseSiteList(string $text): array
    {
        $text = trim(preg_replace('~^\xEF\xBB\xBF~', '', $text));
        if ($text === '') {
            return [];
        }

        $rawLines   = preg_split('~\r\n|\r|\n~', $text);
        $delimiter  = '';
        $bestCount  = 0;
        $firstLines = array_slice(array_filter($rawLines, 'trim'), 0, 5);
        foreach ([';', ',', "\t"] as $candidate) {
            $counts = array_map(function ($line) use ($candidate) {
                return substr_count($line, $candidate);
            }, $firstLines);
            if (!empty($counts) && min($counts) > $bestCount) {
                $bestCount = min($counts);
                $delimiter = $candidate;
            }
        }

        $lines = [];
        foreach ($rawLines as $rawLine) {
            if (trim($rawLine) === '') {
                continue;
            }
            $cells   = $delimiter === '' ? [$rawLine] : str_getcsv($rawLine, $delimiter, '"', '\\');
            $cells   = array_map(function ($cell) {
                return trim((string) $cell);
            }, $cells);
            if (implode('', $cells) !== '') {
                $lines[] = $cells;
            }
        }
        if (empty($lines)) {
            return [];
        }

        $columns = self::headerColumns($lines[0]);
        if ($columns['url'] !== null) {
            array_shift($lines);
        } else {
            // No header recognized: each column is guessed from its content
            [$columns['url'], $columns['company'], $columns['email']] = self::guessColumns($lines);
            if ($columns['url'] === null) {
                return [];
            }
            if (!self::looksLikeSite($lines[0][$columns['url']] ?? '')) {
                array_shift($lines);
            }
        }

        $cell = function (array $cells, string $key, int $maxLength) use ($columns): string {
            return $columns[$key] !== null ? dol_trunc($cells[$columns[$key]] ?? '', $maxLength, 'right', 'UTF-8', 1) : '';
        };

        $sites = [];
        foreach ($lines as $cells) {
            $raw = $cells[$columns['url']] ?? '';
            if (!self::looksLikeSite($raw)) {
                continue;
            }
            $url = SiteAuditor::normalizeUrl($raw);
            if ($url === '' || isset($sites[$url])) {
                continue;
            }
            $email = preg_replace('~^mailto:~i', '', $cell($cells, 'email', 255));

            $sites[$url] = [
                'url'       => $url,
                'label'     => $cell($cells, 'company', 255),
                'firstname' => $cell($cells, 'firstname', 50),
                'lastname'  => $cell($cells, 'lastname', 50),
                'email'     => strpos($email, '@') !== false ? $email : '',
            ];
        }

        return array_values($sites);
    }

    /**
     * Columns named by the first line of a list
     *
     * A "nom" column is the last name of the contact when the list also has a first name or a company, the name of the
     * company otherwise: "email;site;prenom;nom;societe" and "url;nom" are both lists in use
     *
     * @param  string[]                                                                     $headers Cells of the first line
     * @return array{url: ?int, company: ?int, firstname: ?int, lastname: ?int, email: ?int}         Index of each column, null if absent
     */
    private static function headerColumns(array $headers): array
    {
        $names = array_map(function ($header) {
            return trim(preg_replace('~[\s_.\'-]+~', ' ', mb_strtolower(dol_string_unaccent((string) $header))));
        }, $headers);

        // Candidates by order of preference: "adresse" is a website only when no column says so more clearly
        $candidates = [
            'url'       => ['url', 'site', 'site web', 'site internet', 'website', 'web', 'domaine', 'domain', 'adresse'],
            'company'   => ['societe', 'entreprise', 'raison sociale', 'nom de la societe', 'nom de l entreprise', 'nom entreprise', 'company', 'organisation', 'organization', 'structure', 'etablissement', 'client'],
            'firstname' => ['prenom', 'first name', 'firstname'],
            'lastname'  => ['nom de famille', 'last name', 'lastname', 'surname'],
            'email'     => ['email', 'e mail', 'mail', 'courriel', 'adresse email', 'adresse e mail', 'adresse mail'],
            'name'      => ['nom', 'name'],
        ];

        $columns = [];
        foreach ($candidates as $key => $list) {
            $columns[$key] = null;
            foreach ($list as $candidate) {
                $index = array_search($candidate, $names, true);
                if ($index !== false && !in_array($index, $columns, true)) {
                    $columns[$key] = $index;
                    break;
                }
            }
        }

        if ($columns['name'] !== null) {
            if ($columns['lastname'] === null && ($columns['firstname'] !== null || $columns['company'] !== null)) {
                $columns['lastname'] = $columns['name'];
            } elseif ($columns['company'] === null) {
                $columns['company'] = $columns['name'];
            }
        }
        unset($columns['name']);

        return $columns;
    }

    /**
     * Columns of a list without header: the site is the column holding the most web addresses (never the e-mails)
     *
     * @param  array<int, string[]>             $lines Lines of cells
     * @return array{0: ?int, 1: ?int, 2: ?int}        URL, name and e-mail columns
     */
    private static function guessColumns(array $lines): array
    {
        $columns = max(array_map('count', $lines));
        $sample  = array_slice($lines, 0, 50);
        $share   = function (int $column, callable $test) use ($sample): float {
            $values = [];
            foreach ($sample as $cells) {
                if (isset($cells[$column]) && $cells[$column] !== '') {
                    $values[] = $cells[$column];
                }
            }
            return empty($values) ? 0 : count(array_filter($values, $test)) / count($values);
        };

        $siteShares  = [];
        $emailShares = [];
        for ($column = 0; $column < $columns; $column++) {
            $siteShares[$column]  = $share($column, [self::class, 'looksLikeSite']);
            $emailShares[$column] = $share($column, [self::class, 'looksLikeEmail']);
        }
        $urlColumn   = max($siteShares) > 0 ? array_search(max($siteShares), $siteShares) : null;
        $emailColumn = max($emailShares) > 0.5 ? array_search(max($emailShares), $emailShares) : null;
        $nameColumn  = null;
        $looksLikeName = function ($cell) {
            return !self::looksLikeSite($cell) && !self::looksLikeEmail($cell);
        };
        for ($column = 0; $column < $columns; $column++) {
            if ($column !== $urlColumn && $column !== $emailColumn && $share($column, $looksLikeName) > 0.5) {
                $nameColumn = $column;
                break;
            }
        }

        return [$urlColumn === false ? null : $urlColumn, $nameColumn, $emailColumn === false ? null : $emailColumn];
    }

    /**
     * Cell holding a web address
     *
     * @param  string $cell Cell
     * @return bool         True if it looks like a site
     */
    public static function looksLikeSite(string $cell): bool
    {
        $cell = trim($cell);

        return $cell !== '' && strpos($cell, '@') === false && strpos($cell, ' ') === false && preg_match('~\w\.\w{2,}|localhost~u', $cell);
    }

    /**
     * Cell holding an e-mail address
     *
     * @param  string $cell Cell
     * @return bool         True if it looks like an e-mail
     */
    public static function looksLikeEmail(string $cell): bool
    {
        return (bool) preg_match('~^\s*(mailto:)?[^@\s]+@[^@\s]+\.\w{2,}\s*$~iu', $cell);
    }
}
