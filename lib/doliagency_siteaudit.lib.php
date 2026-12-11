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
 * \file    lib/doliagency_siteaudit.lib.php
 * \ingroup doliagency
 * \brief   Library files with common functions for SiteAudit
 */

// Load Saturne libraries
dol_include_once('/saturne/lib/object.lib.php');

// Load DoliAgency libraries
dol_include_once('/doliagency/class/siteauditor.class.php');

/**
 * Prepare siteaudit pages header
 *
 * @param  SiteAudit $object SiteAudit
 * @return array             Array of tabs
 * @throws Exception
 */
function siteaudit_prepare_head(SiteAudit $object): array
{
    return saturne_object_prepare_head($object, [], [], false, false, false, false);
}

/**
 * Name of an offer
 *
 * @param  string $code Offer code (landing, vitrine, illimite)
 * @return string       Name
 */
function doliagency_siteaudit_offer_label(string $code): string
{
    global $langs;

    return $code === '' ? '' : $langs->transnoentities('DoliAgencyOffer' . ucfirst($code));
}

/**
 * Translate the parameters of a finding: a list of lang keys becomes the list of their translations
 *
 * @param  array<int, mixed> $params Parameters
 * @return array<int, mixed>         Parameters ready for trans()
 */
function doliagency_siteaudit_translate_params(array $params): array
{
    global $langs;

    foreach ($params as $index => $param) {
        if (is_array($param)) {
            $params[$index] = implode(', ', array_map(function ($key) use ($langs) {
                return $langs->transnoentities($key);
            }, $param));
        }
    }

    return array_pad($params, 4, '');
}

/**
 * Title, detail and solution of a finding, in the language of the reader
 *
 * @param  array<string, mixed> $finding Finding stored by SiteAuditor
 * @return array<string, string>         title, detail, solution (plain text, empty when the finding has none)
 */
function doliagency_siteaudit_finding_texts(array $finding): array
{
    global $langs;

    $key          = 'Audit' . $finding['code'];
    $titleParams  = doliagency_siteaudit_translate_params($finding['tp'] ?? []);
    $detailParams = doliagency_siteaudit_translate_params($finding['dp'] ?? []);

    $detail   = $langs->transnoentities($key . 'Detail', $detailParams[0], $detailParams[1], $detailParams[2], $detailParams[3]);
    $solution = $langs->transnoentities($key . 'Solution');

    return [
        'title'    => $langs->transnoentities($key, $titleParams[0], $titleParams[1], $titleParams[2], $titleParams[3]),
        'detail'   => $detail === $key . 'Detail' ? '' : $detail,
        'solution' => $solution === $key . 'Solution' ? '' : $solution,
    ];
}

/**
 * Name of a finding without the figures of one site, for the statistics: « 12 image(s) out of 17 without description »
 * becomes « Images without description »
 *
 * @param  string $code Finding code
 * @return string       Name
 */
function doliagency_siteaudit_finding_label(string $code): string
{
    global $langs;

    $generic = $langs->transnoentities('AuditStat' . $code);

    return $generic !== 'AuditStat' . $code ? $generic : $langs->transnoentities('Audit' . $code);
}

/**
 * Findings of an audit, the most serious first
 *
 * @param  array<string, mixed>             $result Result of the audit
 * @return array<int, array<string, mixed>>         Findings
 */
function doliagency_siteaudit_sorted_findings(array $result): array
{
    $order    = [SiteAuditor::CRIT => 0, SiteAuditor::WARN => 1, SiteAuditor::INFO => 2, SiteAuditor::OK => 3];
    $findings = $result['findings'] ?? [];
    usort($findings, function ($first, $second) use ($order) {
        return ($order[$first['level']] ?? 9) <=> ($order[$second['level']] ?? 9);
    });

    return $findings;
}

/**
 * Synthesis by domain: the worst level found and the finding that sums it up
 *
 * @param  array<string, mixed>                $result Result of the audit
 * @return array<string, array<string, mixed>>         Per category: level, title, findings
 */
function doliagency_siteaudit_synthesis(array $result): array
{
    global $langs;

    $synthesis = [];
    foreach (SiteAuditor::CATEGORIES as $category => $icon) {
        $findings = array_values(array_filter(doliagency_siteaudit_sorted_findings($result), function ($finding) use ($category) {
            return $finding['cat'] == $category;
        }));
        $levels = array_column($findings, 'level');
        if (in_array(SiteAuditor::CRIT, $levels)) {
            $level = SiteAuditor::CRIT;
        } elseif (in_array(SiteAuditor::WARN, $levels)) {
            $level = SiteAuditor::WARN;
        } elseif (!empty($levels)) {
            $level = SiteAuditor::OK;
        } else {
            $level = SiteAuditor::INFO;
        }

        // The finding that sums the domain up: the most serious one, an ok one before an information
        $main = null;
        foreach ([SiteAuditor::CRIT, SiteAuditor::WARN, SiteAuditor::OK, SiteAuditor::INFO] as $wantedLevel) {
            foreach ($findings as $finding) {
                if ($finding['level'] == $wantedLevel) {
                    $main = $finding;
                    break 2;
                }
            }
        }

        $synthesis[$category] = [
            'icon'     => $icon,
            'label'    => $langs->transnoentities('AuditCategory' . ucfirst($category)),
            'level'    => $level,
            'title'    => $main ? doliagency_siteaudit_finding_texts($main)['title'] : $langs->transnoentities('AuditNotChecked'),
            'findings' => $findings,
        ];
    }

    return $synthesis;
}

/**
 * Titles of the critical findings, then of the findings to improve
 *
 * @param  array<string, mixed> $result Result of the audit
 * @param  int                  $max    Number of titles
 * @return string[]                     Titles
 */
function doliagency_siteaudit_main_points(array $result, int $max): array
{
    $points = [];
    foreach (doliagency_siteaudit_sorted_findings($result) as $finding) {
        if (in_array($finding['level'], [SiteAuditor::CRIT, SiteAuditor::WARN])) {
            $points[] = doliagency_siteaudit_finding_texts($finding)['title'];
        }
    }

    return array_slice($points, 0, $max);
}

/**
 * Number of critical findings and findings to improve
 *
 * @param  array<string, mixed> $result Result of the audit
 * @return int                          Count
 */
function doliagency_siteaudit_count_points(array $result): int
{
    return count(array_filter($result['findings'] ?? [], function ($finding) {
        return in_array($finding['level'], [SiteAuditor::CRIT, SiteAuditor::WARN]);
    }));
}

/**
 * Why the recommended offer fits the site
 *
 * @param  array<string, mixed> $result Result of the audit
 * @param  string               $offer  Offer proposed, when it may have been chosen by hand
 * @return string                       Sentence, empty when the offer proposed is not the recommended one
 */
function doliagency_siteaudit_offer_reason(array $result, string $offer = ''): string
{
    global $langs;

    // The reason argues for the recommended offer: it would contradict an offer chosen by hand
    if ($offer !== '' && $offer !== ($result['offer'] ?? '')) {
        return '';
    }

    $pages = (int) ($result['nb_pages'] ?? 1);
    switch ($result['offer'] ?? '') {
        case 'landing':
            return $langs->transnoentities('AuditOfferReasonLanding');
        case 'vitrine':
            return $langs->transnoentities($pages <= 5 ? 'AuditOfferReasonVitrine' : 'AuditOfferReasonVitrineGroup', $pages);
        case 'illimite':
            return $langs->transnoentities(!empty($result['blog']) ? 'AuditOfferReasonIllimiteBlog' : 'AuditOfferReasonIllimite', $pages);
        default:
            return '';
    }
}

/**
 * Score level: green from 80, orange from 50, red below
 *
 * @param  int|null $score Score out of 100
 * @return string          good, average or bad
 */
function doliagency_siteaudit_score_level(?int $score): string
{
    if ($score === null) {
        return 'none';
    }

    return $score >= 80 ? 'good' : ($score >= 50 ? 'average' : 'bad');
}

/**
 * Score as a colored badge
 *
 * @param  int|string|null $score Score out of 100, empty when the site was not audited
 * @return string                 HTML, empty when there is no score
 */
function doliagency_siteaudit_score_badge($score): string
{
    if ($score === null || $score === '') {
        return '';
    }

    return '<span class="doliagency-score-badge doliagency-score-badge--' . doliagency_siteaudit_score_level((int) $score) . '">' . ((int) $score) . '</span>';
}

/**
 * Offer of an audit in the list: a menu to change it once the audit has proposed one
 *
 * @param  SiteAudit $audit    Site audit
 * @param  bool      $canWrite The user may change it
 * @return string              HTML, empty while no offer is proposed
 */
function doliagency_siteaudit_offer_select(SiteAudit $audit, bool $canWrite): string
{
    global $langs;

    $current = (string) $audit->offer;
    if ($current === '' || !isset(SiteAuditor::OFFERS[$current])) {
        return '';
    }
    if (!$canWrite) {
        return dol_escape_htmltag(doliagency_siteaudit_offer_label($current));
    }

    $out = '<select class="doliagency-offer-select" data-id="' . ((int) $audit->id) . '" data-url="' . dol_buildpath('/doliagency/ajax/siteaudit_offer.php', 1) . '" aria-label="' . dol_escape_htmltag($langs->trans('AuditChangeOffer')) . '">';
    foreach (array_keys(SiteAuditor::OFFERS) as $code) {
        $out .= '<option value="' . dol_escape_htmltag($code) . '"' . ($code === $current ? ' selected' : '') . '>' . dol_escape_htmltag(doliagency_siteaudit_offer_label($code)) . '</option>';
    }
    $out .= '</select>';

    return $out;
}

/**
 * Where the proposed mail stands: sent (with its date), failed (with why), to send, or no address to send it to
 *
 * @param  SiteAudit $audit Site audit
 * @return string           HTML badge, empty while the site is not audited
 */
function doliagency_siteaudit_email_badge(SiteAudit $audit): string
{
    global $langs;

    if (!empty($audit->date_email)) {
        $date = is_numeric($audit->date_email) ? (int) $audit->date_email : $audit->db->jdate($audit->date_email);
        return '<span class="doliagency-level-badge doliagency-level-badge--ok classfortooltip" title="' . dol_escape_htmltag($langs->transnoentities('AuditEmailSentOn', dol_print_date($date, 'dayhour', 'tzuserrel'))) . '">'
            . '<i class="fas fa-check pictofixedwidth"></i>' . $langs->trans('AuditEmailSentShort', dol_print_date($date, 'day', 'tzuserrel')) . '</span>';
    }
    if (!empty($audit->email_error)) {
        return '<span class="doliagency-level-badge doliagency-level-badge--crit classfortooltip" title="' . dol_escape_htmltag(doliagency_siteaudit_email_error($audit)) . '">'
            . '<i class="fas fa-exclamation-triangle pictofixedwidth"></i>' . $langs->trans('AuditEmailFailed') . '</span>';
    }
    if ((int) $audit->status !== SiteAudit::STATUS_DONE) {
        return '';
    }
    $to = $audit->getRecipientEmail();
    if ($to === '') {
        return '<span class="doliagency-level-badge doliagency-level-badge--none">' . $langs->trans('AuditEmailNoAddress') . '</span>';
    }
    $title = $langs->transnoentities($audit->getOwnEmail() !== '' ? 'AuditEmailToSendTo' : 'AuditEmailToSendToThirdparty', $to);

    return '<span class="doliagency-level-badge doliagency-level-badge--info classfortooltip" title="' . dol_escape_htmltag($title) . '">' . $langs->trans('AuditEmailToSend') . '</span>';
}

/**
 * Why the last sending of the proposed mail failed
 *
 * @param  SiteAudit $audit Site audit
 * @return string           Reason, empty when it did not fail
 */
function doliagency_siteaudit_email_error(SiteAudit $audit): string
{
    global $langs;

    $error = (string) $audit->email_error;

    return $error === SiteAudit::EMAIL_INTERRUPTED ? $langs->transnoentities($error) : $error;
}

/**
 * Standard text of the proposed mail, used until the setup of the module has one of its own
 *
 * @return array{subject: string, body: string} Text, with its variables
 */
function doliagency_siteaudit_standard_email(): array
{
    global $langs;

    return [
        'subject' => $langs->transnoentitiesnoconv('AuditEmailSubject', '{domain}', '{critical}'),
        'body'    => str_replace('\n', "\n", $langs->transnoentitiesnoconv('AuditEmailBody')),
    ];
}

/**
 * Text of the proposed mail: the one of the setup of the module, else the standard one
 *
 * @return array{subject: string, body: string} Text, with its variables
 */
function doliagency_siteaudit_email_template(): array
{
    $standard = doliagency_siteaudit_standard_email();

    return [
        'subject' => getDolGlobalString('DOLIAGENCY_EMAIL_SUBJECT', $standard['subject']),
        'body'    => getDolGlobalString('DOLIAGENCY_EMAIL_BODY', $standard['body']),
    ];
}

/**
 * Variables of the proposed mail
 *
 * @return array<string, string> Variable => what it is replaced by
 */
function doliagency_siteaudit_email_variables(): array
{
    global $langs;

    $variables = [];
    foreach (['firstname', 'domain', 'name', 'score', 'critical', 'points', 'attachment', 'offer', 'price', 'creation', 'reason', 'booking', 'signature', 'agency', 'phone', 'email', 'website'] as $variable) {
        $variables['{' . $variable . '}'] = $langs->transnoentities('AuditEmailVariable' . ucfirst($variable));
    }

    return $variables;
}

/**
 * Link to the opportunity of an audit
 *
 * @param  int|string|null $projectId ID of the project
 * @return string                     HTML, empty when there is no opportunity
 */
function doliagency_siteaudit_project_link($projectId): string
{
    global $db;

    if (empty($projectId)) {
        return '';
    }

    require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';

    $project = new Project($db);
    if ($project->fetch((int) $projectId) <= 0) {
        return '';
    }

    return $project->getNomUrl(1, '', 1);
}

/**
 * People who have a page of online booking in DoliCal, when its online booking is open
 *
 * DoliCal is optional and its functions are checked one by one: another version may lack one
 *
 * @return int[] Ids of the users
 */
function doliagency_siteaudit_booking_people(): array
{
    if (!isModEnabled('dolical')) {
        return [];
    }
    if (!function_exists('dolical_booking_public_url')) {
        dol_include_once('/dolical/lib/dolical.lib.php');
        dol_include_once('/dolical/lib/dolical_booking.lib.php');
    }
    if (!function_exists('dolical_booking_enabled') || !function_exists('dolical_booking_user_ids') || !function_exists('dolical_booking_public_url') || !dolical_booking_enabled()) {
        return [];
    }

    return array_map('intval', dolical_booking_user_ids());
}

/**
 * Link of the online booking of DoliCal offered in the mail: the page of the sender when he has one, else the page of the
 * person chosen in the setup. The short link of Saturne when DoliCal can make it
 *
 * @param  User   $sender User who signs the mail
 * @return string         Link, empty when nobody has a page
 */
function doliagency_siteaudit_booking_url(User $sender): string
{
    $people = doliagency_siteaudit_booking_people();
    $person = in_array((int) $sender->id, $people, true) ? (int) $sender->id : getDolGlobalInt('DOLIAGENCY_BOOKING_USER');
    if ($person <= 0 || !in_array($person, $people, true)) {
        return '';
    }
    if (function_exists('dolical_booking_short_url')) {
        $short = dolical_booking_short_url($person, $sender);
        if ($short !== '') {
            return $short;
        }
    }

    return dolical_booking_public_url($person);
}

/**
 * E-mail proposed to the prospect: its main problems and the recommended offer
 *
 * @param  SiteAudit                     $object Site audit
 * @param  User                          $sender User who signs the message
 * @return array{subject: string, body: string, to: string} Message
 */
function doliagency_siteaudit_proposed_email(SiteAudit $object, User $sender): array
{
    global $conf, $langs, $mysoc;

    $result   = $object->getResult();
    $domain   = $object->domain ?: SiteAuditor::getDomain((string) $object->url);
    $maxItems = 4;

    $points = doliagency_siteaudit_main_points($result, $maxItems);
    $total  = doliagency_siteaudit_count_points($result);
    $lines  = array_map(function ($point) {
        return '- ' . $point;
    }, $points);
    if ($total > $maxItems) {
        $lines[] = '- ' . $langs->transnoentities('AuditEmailMorePoints', $total - $maxItems);
    }
    if (empty($lines)) {
        $lines[] = '- ' . $langs->transnoentities('AuditEmailNoBlockingPoint');
    }

    $offerCode = !empty($object->offer) && isset(SiteAuditor::OFFERS[$object->offer]) ? $object->offer : array_key_first(SiteAuditor::OFFERS);
    $offer     = SiteAuditor::OFFERS[$offerCode];
    // No reason for an offer chosen by hand: the sentence carries its own space so that none is left alone
    $reason = doliagency_siteaudit_offer_reason($result, $offerCode);

    $replacements = [
        '{firstname}' => trim((string) $object->firstname) !== '' ? ' ' . trim((string) $object->firstname) : '',
        '{domain}'    => $domain,
        '{name}'      => !empty($object->label) ? ' (' . $object->label . ')' : '',
        '{score}'     => (string) $object->score,
        '{critical}'  => (string) ((int) $object->nb_crit),
        '{points}'    => implode("\n", $lines),
        '{offer}'     => doliagency_siteaudit_offer_label($offerCode),
        '{price}'     => price($offer['monthly'], 0, $langs, 1, 0, 0, $conf->currency),
        '{creation}'  => price($offer['creation'], 0, $langs, 1, 0, 0, $conf->currency),
        '{reason}'    => $reason !== '' ? $reason . ' ' : '',
        '{signature}' => trim($sender->getFullName($langs)),
        '{agency}'    => $mysoc->name,
        '{phone}'     => $mysoc->phone,
        '{email}'     => $mysoc->email,
        '{website}'   => $mysoc->url,
    ];

    $bookingUrl                    = doliagency_siteaudit_booking_url($sender);
    $replacements['{booking}']    = $bookingUrl !== '' ? "\n\n" . $langs->transnoentities('AuditEmailBooking', $bookingUrl) : '';
    $replacements['{attachment}'] = "\n\n" . $langs->transnoentities('AuditEmailAttachmentSentence');

    // A subject counting the critical points makes no sense for a site without any
    $template = doliagency_siteaudit_email_template();
    $subject  = empty($object->nb_crit) && strpos($template['subject'], '{critical}') !== false ? $langs->transnoentities('AuditEmailSubjectNoCritical', $domain) : strtr($template['subject'], $replacements);
    $subject  = trim(preg_replace('~\s+~u', ' ', $subject));
    $body     = strtr($template['body'], $replacements);

    $to = $object->getRecipientEmail();

    return [
        'subject'       => $subject,
        'body'          => preg_replace("~\n{3,}~", "\n\n", trim($body)) . "\n",
        'to'            => $to,
        'to_thirdparty' => $to !== '' && $object->getOwnEmail() === '',
    ];
}
