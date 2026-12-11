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
 * \file    class/doliagencydashboard.class.php
 * \ingroup doliagency
 * \brief   Dashboard of the module DoliAgency, drawn by SaturneDashboard on the home page of the module
 */

/**
 * Class for DoliAgencyDashboard: counters of the audits and of the prospection they lead to, and their charts
 */
class DoliAgencyDashboard
{
    /**
     * @var string Color of a single series (bars of one series)
     */
    private const SERIES_1 = '#257de0';

    /**
     * @var string Color of the second series, next to the first one
     */
    private const SERIES_2 = '#f47230';

    /**
     * @var int Findings shown in the chart of the most frequent ones
     */
    private const TOP_FINDINGS = 8;

    /**
     * @var int Last audits read for the most frequent findings (each one holds its whole result)
     */
    private const FINDINGS_SAMPLE = 500;

    /**
     * @var int Months of the activity chart, the current one included
     */
    private const ACTIVITY_MONTHS = 6;

    /**
     * @var DoliDB Database handler
     */
    public DoliDB $db;

    /**
     * @var array<int, object> Audits of the entity: id => row
     */
    private array $audits = [];

    /**
     * @var array<int, object> Opportunities of the audits: id => row
     */
    private array $projects = [];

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
     * Load dashboard info
     *
     * @param  array|null $moreParams Parameters for load dashboard info
     * @return array                  Widgets and graphs, by group
     */
    public function load_dashboard(?array $moreParams = []): array
    {
        global $langs, $user;

        dol_include_once('/doliagency/class/siteaudit.class.php');
        dol_include_once('/doliagency/lib/doliagency_siteaudit.lib.php');
        $langs->loadLangs(['projects']);

        $this->loadData();

        $dashboardConfig = json_decode($user->conf->DOLIAGENCY_DASHBOARD_CONFIG ?? '');
        $array           = ['widgets' => $this->widgets(), 'graphs' => [], 'disabledGraphs' => []];

        $graphs = [
            'DoliAgencyScoreRepartition'    => ['getScoreRepartition', 'AuditDashboardScoreRepartition'],
            'DoliAgencyOfferRepartition'    => ['getOfferRepartition', 'AuditDashboardOfferRepartition'],
            'DoliAgencyOpportunityPipeline' => ['getOpportunityPipeline', 'AuditDashboardPipeline'],
            'DoliAgencyMonthlyActivity'     => ['getMonthlyActivity', 'AuditDashboardActivity'],
            'DoliAgencyFrequentFindings'    => ['getFrequentFindings', 'AuditDashboardFrequentFindings'],
        ];
        foreach ($graphs as $name => [$method, $title]) {
            if (empty($dashboardConfig->graphs->$name->hide)) {
                $array['graphs'][] = $this->$method();
            } else {
                $array['disabledGraphs'][$name] = $langs->transnoentities($title);
            }
        }

        return ['siteaudit' => $array];
    }

    /**
     * Audits of the entity, without their full result, and the opportunities they opened
     *
     * @return void
     */
    private function loadData(): void
    {
        $sql  = 'SELECT t.rowid, t.status, t.score, t.offer, t.email, t.date_audit, t.date_email, t.email_error, t.fk_project, s.email AS thirdparty_email';
        $sql .= ' FROM ' . $this->db->prefix() . 'doliagency_siteaudit AS t';
        $sql .= ' LEFT JOIN ' . $this->db->prefix() . 'societe AS s ON s.rowid = t.fk_soc';
        $sql .= ' WHERE t.entity IN (' . getEntity('siteaudit') . ') AND t.status >= 0';
        $resql = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $obj->date_audit           = $this->db->jdate($obj->date_audit);
            $obj->date_email           = $this->db->jdate($obj->date_email);
            $this->audits[(int) $obj->rowid] = $obj;
        }

        $projectIds = array_unique(array_filter(array_map(function ($audit) {
            return (int) $audit->fk_project;
        }, $this->audits)));
        if (!empty($projectIds)) {
            $sql  = 'SELECT p.rowid, p.fk_statut, p.fk_opp_status, p.opp_amount, ls.code AS opp_code';
            $sql .= ' FROM ' . $this->db->prefix() . 'projet AS p';
            $sql .= ' LEFT JOIN ' . $this->db->prefix() . 'c_lead_status AS ls ON ls.rowid = p.fk_opp_status';
            $sql .= ' WHERE p.rowid IN (' . implode(',', $projectIds) . ')';
            $resql = $this->db->query($sql);
            while ($resql && ($obj = $this->db->fetch_object($resql))) {
                $this->projects[(int) $obj->rowid] = $obj;
            }
        }
    }

    /**
     * Counters: the audits, then the prospection (mails and opportunities)
     *
     * @return array<string, array<string, mixed>> Widgets
     */
    private function widgets(): array
    {
        global $conf, $langs;

        $counts = ['done' => 0, 'pending' => 0, 'unreachable' => 0, 'sent' => 0, 'toSend' => 0, 'noAddress' => 0, 'failed' => 0];
        $scores = [];
        foreach ($this->audits as $audit) {
            $status = (int) $audit->status;
            if ($status === SiteAudit::STATUS_DONE) {
                $counts['done']++;
                if ($audit->score !== null) {
                    $scores[] = (int) $audit->score;
                }
            } elseif ($status === SiteAudit::STATUS_UNREACHABLE) {
                $counts['unreachable']++;
            } else {
                $counts['pending']++;
            }
            if (!empty($audit->date_email)) {
                $counts['sent']++;
            } elseif (!empty($audit->email_error)) {
                $counts['failed']++;
            } elseif ($status === SiteAudit::STATUS_DONE) {
                // Without an address of its own, the mail goes to the third party of the audit
                $counts[SiteAudit::firstEmail($audit->email) !== '' || SiteAudit::firstEmail($audit->thirdparty_email) !== '' ? 'toSend' : 'noAddress']++;
            }
        }

        $open   = 0;
        $won    = 0;
        $amount = 0.0;
        foreach ($this->projects as $project) {
            if ($project->opp_code === 'WON') {
                $won++;
            } elseif ($project->opp_code !== 'LOST' && (int) $project->fk_statut !== 2) {
                $open++;
                $amount += (float) $project->opp_amount;
            }
        }

        return [
            'doliagencyaudits' => [
                'title'      => $langs->transnoentities('SiteAudits'),
                'picto'      => 'fas fa-search',
                'pictoColor' => self::SERIES_1,
                'label'      => [
                    $langs->transnoentities('AuditDashboardAudited'),
                    $langs->transnoentities('AuditDashboardPending'),
                    $langs->transnoentities('AuditDashboardUnreachable'),
                    $langs->transnoentities('AuditDashboardAverageScore'),
                ],
                'content'    => [$counts['done'], $counts['pending'], $counts['unreachable'], empty($scores) ? '-' : round(array_sum($scores) / count($scores)) . ' / 100'],
                'widgetName' => $langs->transnoentities('SiteAudits'),
            ],
            'doliagencyprospection' => [
                'title'      => $langs->transnoentities('AuditDashboardProspection'),
                'picto'      => 'fas fa-paper-plane',
                'pictoColor' => self::SERIES_2,
                'label'      => [
                    $langs->transnoentities('AuditDashboardEmailsSent'),
                    $langs->transnoentities('AuditDashboardEmailsToSend'),
                    $langs->transnoentities('AuditDashboardNoAddress'),
                    $langs->transnoentities('AuditDashboardEmailsFailed'),
                    $langs->transnoentities('AuditDashboardOpenOpportunities'),
                    $langs->transnoentities('AuditDashboardPotentialAmount'),
                    $langs->transnoentities('AuditDashboardWonOpportunities'),
                ],
                'content'    => [$counts['sent'], $counts['toSend'], $counts['noAddress'], $counts['failed'], $open, price($amount, 0, $langs, 1, 0, 0, $conf->currency), $won],
                'widgetName' => $langs->transnoentities('AuditDashboardProspection'),
            ],
        ];
    }

    /**
     * Frame of a chart of one series of bars: the title names the series, no legend
     *
     * @param  string $name  Name of the graph (hidden graphs are stored by it)
     * @param  string $title Lang key of the title
     * @param  string $type  bars or horizontalbars
     * @return array         Graph without its labels and data
     */
    private function barChart(string $name, string $title, string $type = 'bars'): array
    {
        global $langs;

        return [
            'title'      => $langs->transnoentities($title),
            'name'       => $name,
            'picto'      => 'fontawesome_fa-chart-bar_fas_' . self::SERIES_1,
            'width'      => '100%',
            'height'     => 400,
            'type'       => $type,
            'showlegend' => 0,
            'dataset'    => 1,
            'labels'     => [],
            'data'       => [],
        ];
    }

    /**
     * Audited sites by score: below 50, 50 to 79, 80 and above
     *
     * @return array Graph
     */
    public function getScoreRepartition(): array
    {
        global $langs;

        $graph = $this->barChart('DoliAgencyScoreRepartition', 'AuditDashboardScoreRepartition');
        foreach (['bad' => 'AuditDashboardScoreBad', 'average' => 'AuditDashboardScoreAverage', 'good' => 'AuditDashboardScoreGood'] as $level => $label) {
            $graph['labels'][$level] = ['label' => $langs->transnoentities($label), 'color' => self::SERIES_1];
            $graph['data'][$level]   = 0;
        }
        foreach ($this->audits as $audit) {
            if ((int) $audit->status === SiteAudit::STATUS_DONE && $audit->score !== null) {
                $graph['data'][doliagency_siteaudit_score_level((int) $audit->score)]++;
            }
        }

        return $graph;
    }

    /**
     * Audited sites by recommended offer
     *
     * @return array Graph
     */
    public function getOfferRepartition(): array
    {
        $graph = $this->barChart('DoliAgencyOfferRepartition', 'AuditDashboardOfferRepartition');
        foreach (array_keys(SiteAuditor::OFFERS) as $offer) {
            $graph['labels'][$offer] = ['label' => doliagency_siteaudit_offer_label($offer), 'color' => self::SERIES_1];
            $graph['data'][$offer]   = 0;
        }
        foreach ($this->audits as $audit) {
            if (isset($graph['data'][$audit->offer])) {
                $graph['data'][$audit->offer]++;
            }
        }

        return $graph;
    }

    /**
     * Opportunities opened by the audits, by step of the pipeline, in the order of the pipeline
     *
     * @return array Graph
     */
    public function getOpportunityPipeline(): array
    {
        global $langs;

        $graph = $this->barChart('DoliAgencyOpportunityPipeline', 'AuditDashboardPipeline');
        $sql   = 'SELECT rowid, code, label FROM ' . $this->db->prefix() . 'c_lead_status WHERE active = 1 ORDER BY position ASC';
        $resql = $this->db->query($sql);
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $translated                           = $langs->transnoentities('OppStatus' . $obj->code);
            $graph['labels'][(int) $obj->rowid] = ['label' => $translated !== 'OppStatus' . $obj->code ? $translated : $obj->label, 'color' => self::SERIES_1];
            $graph['data'][(int) $obj->rowid]   = 0;
        }
        foreach ($this->projects as $project) {
            if (isset($graph['data'][(int) $project->fk_opp_status])) {
                $graph['data'][(int) $project->fk_opp_status]++;
            }
        }

        return $graph;
    }

    /**
     * Sites audited and mails sent, month by month
     *
     * @return array Graph of two series side by side, with their legend
     */
    public function getMonthlyActivity(): array
    {
        global $langs;

        $graph = [
            'title'      => $langs->transnoentities('AuditDashboardActivity'),
            'name'       => 'DoliAgencyMonthlyActivity',
            'picto'      => 'fontawesome_fa-chart-bar_fas_' . self::SERIES_1,
            'width'      => '100%',
            'height'     => 400,
            'type'       => 'bars',
            'showlegend' => 1,
            'dataset'    => 2,
            'labels'     => [
                'audits' => ['label' => $langs->transnoentities('AuditDashboardActivityAudits'), 'color' => self::SERIES_1],
                'emails' => ['label' => $langs->transnoentities('AuditDashboardActivityEmails'), 'color' => self::SERIES_2],
            ],
            'data'       => [],
        ];

        $months = [];
        $now    = dol_getdate(dol_now());
        for ($i = self::ACTIVITY_MONTHS - 1; $i >= 0; $i--) {
            $time  = dol_time_plus_duree(dol_mktime(0, 0, 0, $now['mon'], 1, $now['year']), -$i, 'm');
            $key   = dol_print_date($time, '%Y-%m');
            $label = $langs->transnoentitiesnoconv('MonthShort' . dol_print_date($time, '%m')) . ' ' . dol_print_date($time, '%y');
            $months[$key] = [$label, 0, 0];
        }
        foreach ($this->audits as $audit) {
            if (!empty($audit->date_audit) && isset($months[dol_print_date($audit->date_audit, '%Y-%m')])) {
                $months[dol_print_date($audit->date_audit, '%Y-%m')][1]++;
            }
            if (!empty($audit->date_email) && isset($months[dol_print_date($audit->date_email, '%Y-%m')])) {
                $months[dol_print_date($audit->date_email, '%Y-%m')][2]++;
            }
        }
        $graph['data'] = array_values($months);

        return $graph;
    }

    /**
     * Problems found on the most sites (critical or to improve), on the last audits
     *
     * @return array Graph of horizontal bars, one per finding
     */
    public function getFrequentFindings(): array
    {
        $graph = $this->barChart('DoliAgencyFrequentFindings', 'AuditDashboardFrequentFindings', 'horizontalbars');

        $sql  = 'SELECT t.result FROM ' . $this->db->prefix() . 'doliagency_siteaudit AS t';
        $sql .= ' WHERE t.entity IN (' . getEntity('siteaudit') . ') AND t.status = ' . SiteAudit::STATUS_DONE;
        $sql .= ' ORDER BY t.rowid DESC';
        $sql .= $this->db->plimit(self::FINDINGS_SAMPLE);
        $resql = $this->db->query($sql);

        $counts = [];
        while ($resql && ($obj = $this->db->fetch_object($resql))) {
            $result = json_decode((string) $obj->result, true);
            $codes  = [];
            foreach ($result['findings'] ?? [] as $finding) {
                if (in_array($finding['level'] ?? '', [SiteAuditor::CRIT, SiteAuditor::WARN])) {
                    $codes[$finding['code']] = true;
                }
            }
            foreach (array_keys($codes) as $code) {
                $counts[$code] = ($counts[$code] ?? 0) + 1;
            }
        }
        arsort($counts);
        foreach (array_slice($counts, 0, self::TOP_FINDINGS, true) as $code => $count) {
            $graph['labels'][$code] = ['label' => doliagency_siteaudit_finding_label($code), 'color' => self::SERIES_1];
            $graph['data'][$code]   = $count;
        }

        return $graph;
    }
}
