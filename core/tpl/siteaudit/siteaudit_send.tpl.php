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
 * \file    core/tpl/siteaudit/siteaudit_send.tpl.php
 * \ingroup doliagency
 * \brief   Mass sending of the proposed mails: the batch to send, sent from the page one mail after the other
 *
 * Rendered by view/siteaudit/siteaudit_send.php (inherits its scope).
 * Expects: $title (string), $siteAudits (SiteAudit[]: the batch), $remaining (int: mails after the batch), $skipped (int),
 *          $audits (int[]), $campaign (string), $campaigns (string[]), $senders (array), $senderKey (string),
 *          $pause (float, seconds), $pageUrl, $nextUrl, $listUrl (string), $langs
 */

$total = count($siteAudits);

print load_fiche_titre($title, '<a class="button smallpaddingimp" href="' . $listUrl . '">' . $langs->trans('AuditSeeList') . '</a>', 'fa-paper-plane');
?>

<div class="doliagency-sending" data-send-url="<?php echo dol_buildpath('/doliagency/ajax/siteaudit_send.php', 1); ?>" data-token="<?php echo newToken(); ?>" data-pause="<?php echo (int) round($pause * 1000); ?>" data-sending="<?php echo dol_escape_htmltag($langs->trans('AuditEmailBeingSent')); ?>" data-error="<?php echo dol_escape_htmltag($langs->trans('AuditEmailFailed')); ?>" data-stopped="<?php echo dol_escape_htmltag($langs->trans('AuditSendStopped')); ?>" data-refused="<?php echo dol_escape_htmltag($langs->trans('AuditSendRefused', '%error%')); ?>" data-resume="<?php echo dol_escape_htmltag($langs->trans('AuditSendResume', '%left%')); ?>">
    <div class="doliagency-email doliagency-sending__panel">
        <?php if (!empty($campaigns)) : ?>
            <form class="doliagency-email__row" method="GET" action="<?php echo $pageUrl; ?>">
                <label class="doliagency-email__label" for="campaign"><?php echo $langs->trans('AuditCampaign'); ?></label>
                <div class="doliagency-email__field">
                    <select id="campaign" name="campaign" class="doliagency-email__input doliagency-sending__campaign">
                        <option value=""><?php echo $langs->trans('AuditAllCampaigns'); ?></option>
                        <?php foreach ($campaigns as $name) : ?>
                            <option value="<?php echo dol_escape_htmltag($name); ?>"<?php echo $name === $campaign ? ' selected' : ''; ?>><?php echo dol_escape_htmltag($name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        <?php endif; ?>
        <div class="doliagency-email__row">
            <label class="doliagency-email__label" for="email_sender"><?php echo $langs->trans('AuditEmailFrom'); ?></label>
            <div class="doliagency-email__field">
                <?php if (!empty($senders)) : ?>
                    <select id="email_sender" class="doliagency-email__input doliagency-sender-select">
                        <?php foreach ($senders as $key => $sender) : ?>
                            <option value="<?php echo dol_escape_htmltag($key); ?>" data-help="<?php echo dol_escape_htmltag($langs->trans('AuditMassEmailVia' . ucfirst($sender['via']))); ?>"<?php echo $key === $senderKey ? ' selected' : ''; ?>><?php echo dol_escape_htmltag(DoliAgencyMailer::senderLabel($sender)); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="doliagency-email__help doliagency-sender-help opacitymedium"><?php echo $langs->trans('AuditMassEmailVia' . ucfirst($senders[$senderKey]['via'])); ?></div>
                <?php else : ?>
                    <span class="opacitymedium"><?php echo $langs->trans('AuditEmailNoSender'); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="doliagency-email__actions">
            <?php if ($total > 0) : ?>
                <button type="button" class="wpeo-button no-load doliagency-sending__start <?php echo !empty($senders) ? 'button-blue' : 'button-disable'; ?>"<?php echo !empty($senders) ? '' : ' disabled'; ?>>
                    <i class="fas fa-paper-plane button-icon"></i><span><?php echo $langs->trans('AuditSendBatch', $total); ?></span>
                </button>
                <button type="button" class="wpeo-button button-grey no-load doliagency-sending__stop hideobject">
                    <i class="fas fa-stop button-icon"></i><span><?php echo $langs->trans('AuditSendStop'); ?></span>
                </button>
                <button type="button" class="wpeo-button button-blue no-load doliagency-sending__next hideobject" data-href="<?php echo dol_escape_htmltag($nextUrl); ?>">
                    <i class="fas fa-redo button-icon"></i><span><?php echo $langs->trans($remaining > 0 ? 'AuditSendNextBatch' : 'AuditSendRefresh'); ?></span>
                </button>
            <?php endif; ?>
            <span class="doliagency-sending__summary">
                <?php
                if ($total === 0) {
                    echo $langs->trans('AuditSendNothing');
                } elseif ($remaining > 0) {
                    echo $langs->trans('AuditSendRemaining', $remaining);
                }
                if ($skipped > 0) {
                    echo ' <span class="opacitymedium">' . $langs->trans('AuditSendSkipped', $skipped) . '</span>';
                }
                ?>
            </span>
        </div>

        <div class="doliagency-sending__progress hideobject" role="status" aria-live="polite">
            <progress class="doliagency-sending__bar" max="<?php echo max(1, $total); ?>" value="0"></progress>
            <span class="doliagency-sending__count" data-label="<?php echo dol_escape_htmltag($langs->trans('AuditSendProgress', '%done%', $total)); ?>"></span>
            <span class="doliagency-sending__failures" data-label="<?php echo dol_escape_htmltag($langs->trans('AuditSendFailures', '%failed%')); ?>"></span>
            <div class="doliagency-sending__help opacitymedium"><?php echo $langs->trans('AuditSendHelp'); ?></div>
            <div class="doliagency-sending__message"></div>
        </div>
    </div>

    <?php if ($total > 0) : ?>
        <div class="div-table-responsive">
            <table class="tagtable liste">
                <tr class="liste_titre">
                    <th><?php echo $langs->trans('Ref'); ?></th>
                    <th><?php echo $langs->trans('AuditCompanyName'); ?></th>
                    <th><?php echo $langs->trans('AuditWebsite'); ?></th>
                    <th><?php echo $langs->trans('AuditEmailTo'); ?></th>
                    <th><?php echo $langs->trans('AuditCampaign'); ?></th>
                    <th class="center"><?php echo $langs->trans('AuditScore'); ?></th>
                    <th class="center"><?php echo $langs->trans('AuditEmailSending'); ?></th>
                </tr>
                <?php foreach ($siteAudits as $siteAudit) : ?>
                    <tr class="oddeven doliagency-sending__row" data-id="<?php echo $siteAudit->id; ?>">
                        <td class="nowraponall"><?php echo $siteAudit->getNomUrl(1); ?></td>
                        <td class="tdoverflowmax200"><?php echo dol_escape_htmltag($siteAudit->label); ?></td>
                        <td class="tdoverflowmax200"><?php echo dol_print_url($siteAudit->url, '_blank', 40); ?></td>
                        <td class="tdoverflowmax200"><?php echo dol_escape_htmltag($siteAudit->getRecipientEmail()); ?></td>
                        <td class="tdoverflowmax150"><?php echo dol_escape_htmltag($siteAudit->campaign); ?></td>
                        <td class="center"><?php echo doliagency_siteaudit_score_badge($siteAudit->score); ?></td>
                        <td class="center nowraponall doliagency-sending__status"><?php echo doliagency_siteaudit_email_badge($siteAudit); ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endif; ?>
</div>
