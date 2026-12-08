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
 * \file    core/tpl/siteaudit/siteaudit_import_progress.tpl.php
 * \ingroup doliagency
 * \brief   Progress of an audit campaign: the audits still pending are run from the page, a few at a time
 *
 * Rendered by view/siteaudit/siteaudit_import.php (inherits its scope).
 * Expects: $campaign, $siteAudits (SiteAudit[]), $done (int), $runningStatus (string), $langs
 */

$listUrl = dol_buildpath('/doliagency/view/siteaudit/siteaudit_list.php', 1) . '?search_campaign=' . urlencode($campaign);
$total   = count($siteAudits);

print load_fiche_titre(dol_escape_htmltag($campaign), '<a class="button smallpaddingimp" href="' . $listUrl . '">' . $langs->trans('AuditSeeList') . '</a>', 'fa-list-ul');
?>

<div class="doliagency-campaign" data-run-url="<?php echo dol_buildpath('/doliagency/ajax/siteaudit_run.php', 1); ?>" data-token="<?php echo newToken(); ?>" data-running="<?php echo dol_escape_htmltag($runningStatus); ?>" data-error="<?php echo dol_escape_htmltag($langs->trans('Error')); ?>">
    <div class="doliagency-campaign__progress">
        <span class="doliagency-campaign__count" data-total="<?php echo $total; ?>" data-label="<?php echo dol_escape_htmltag($langs->trans('AuditProgress', '%done%', '%total%')); ?>"><?php echo $langs->trans('AuditProgress', $done, $total); ?></span>
        <progress class="doliagency-campaign__bar" max="<?php echo max(1, $total); ?>" value="<?php echo $done; ?>"></progress>
        <span class="doliagency-campaign__help opacitymedium<?php echo $done == $total ? ' hideobject' : ''; ?>"><?php echo $langs->trans('AuditProgressHelp'); ?></span>
        <span class="doliagency-campaign__done<?php echo $done == $total ? '' : ' hideobject'; ?>"><i class="fas fa-check-circle pictofixedwidth"></i><?php echo $langs->trans('AuditProgressDone'); ?></span>
    </div>

    <div class="div-table-responsive">
        <table class="tagtable liste">
            <tr class="liste_titre">
                <th><?php echo $langs->trans('Ref'); ?></th>
                <th><?php echo $langs->trans('AuditCompanyName'); ?></th>
                <th><?php echo $langs->trans('AuditContact'); ?></th>
                <th><?php echo $langs->trans('AuditWebsite'); ?></th>
                <th class="center"><?php echo $langs->trans('AuditScore'); ?></th>
                <th><?php echo $langs->trans('AuditRecommendedOffer'); ?></th>
                <th><?php echo $langs->trans('AuditOpportunity'); ?></th>
                <th class="right"><?php echo $langs->trans('Status'); ?></th>
            </tr>
            <?php foreach ($siteAudits as $siteAudit) :
                $pending = in_array((int) $siteAudit->status, [SiteAudit::STATUS_PENDING, SiteAudit::STATUS_RUNNING]); ?>
                <tr class="oddeven doliagency-campaign__row" data-id="<?php echo $siteAudit->id; ?>" data-pending="<?php echo $pending ? 1 : 0; ?>">
                    <td class="nowraponall"><?php echo $siteAudit->getNomUrl(1); ?></td>
                    <td class="tdoverflowmax200"><?php echo dol_escape_htmltag($siteAudit->label); ?></td>
                    <td class="tdoverflowmax150"><?php echo dol_escape_htmltag(dolGetFirstLastname((string) $siteAudit->firstname, (string) $siteAudit->lastname)); ?></td>
                    <td class="tdoverflowmax200"><?php echo dol_print_url($siteAudit->url, '_blank', 40); ?></td>
                    <td class="center doliagency-campaign__score"><?php echo doliagency_siteaudit_score_badge($siteAudit->score); ?></td>
                    <td class="doliagency-campaign__offer"><?php echo dol_escape_htmltag(doliagency_siteaudit_offer_label((string) $siteAudit->offer)); ?></td>
                    <td class="tdoverflowmax200 doliagency-campaign__opportunity"><?php echo doliagency_siteaudit_project_link($siteAudit->fk_project); ?></td>
                    <td class="right nowraponall doliagency-campaign__status"><?php echo $siteAudit->getLibStatut(5); ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>
