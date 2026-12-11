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
 * \file    core/tpl/siteaudit/siteaudit_report.tpl.php
 * \ingroup doliagency
 * \brief   Report of the audit: summary by domain, detailed findings, proposed e-mail
 *
 * Rendered by view/siteaudit/siteaudit_card.php (inherits its scope).
 * Expects: $object (SiteAudit), $synthesis (array), $findings (array), $captures (array: URL by screen), $captureError (string),
 *          $email (array, empty when no e-mail), $levels (array),
 *          $senders (array, DoliAgencyMailer::senders()), $senderKey (string), $inboxComposeUrl (string), $bookingIncluded (bool),
 *          $permissiontoadd, $langs
 */

if (empty($findings) || (int) $object->status !== SiteAudit::STATUS_DONE) {
    return;
}
?>

<div class="doliagency-report">
    <?php print load_fiche_titre($langs->trans('AuditSynthesis'), '', 'fa-th-large'); ?>
    <div class="doliagency-synthesis">
        <?php foreach ($synthesis as $category => $domain) : ?>
            <div class="doliagency-synthesis__item doliagency-level--<?php echo $domain['level']; ?>">
                <i class="fas <?php echo $domain['icon']; ?> doliagency-synthesis__icon"></i>
                <div class="doliagency-synthesis__text">
                    <div class="doliagency-synthesis__label"><?php echo dol_escape_htmltag($domain['label']); ?></div>
                    <div class="doliagency-synthesis__finding"><?php echo dol_escape_htmltag($domain['title']); ?></div>
                </div>
                <span class="doliagency-level-badge doliagency-level-badge--<?php echo $domain['level']; ?>"><?php echo $langs->trans($levels[$domain['level']]); ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($captures)) : ?>
        <?php print load_fiche_titre($langs->trans('AuditCaptures'), '', 'fa-desktop'); ?>
        <div class="doliagency-captures">
            <?php foreach ($captures as $screen => $captureUrl) : ?>
                <figure class="doliagency-captures__item doliagency-captures__item--<?php echo in_array($screen, ['mobile', 'tablet']) ? $screen : 'desktop'; ?>">
                    <a href="<?php echo dol_escape_htmltag($captureUrl); ?>" target="_blank" rel="noopener noreferrer" class="doliagency-captures__frame">
                        <img src="<?php echo dol_escape_htmltag($captureUrl); ?>" alt="<?php echo dol_escape_htmltag($langs->trans('AuditCapture' . ucfirst($screen))); ?>" loading="lazy">
                    </a>
                    <figcaption class="doliagency-captures__label"><?php echo $langs->trans('AuditCapture' . ucfirst($screen)); ?></figcaption>
                </figure>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($captureError)) : ?>
        <div class="doliagency-captures__error opacitymedium"><i class="fas fa-exclamation-triangle pictofixedwidth"></i><?php echo dol_escape_htmltag($langs->transnoentities('AuditCapturesIncomplete', $captureError)); ?></div>
    <?php endif; ?>

    <?php print load_fiche_titre($langs->trans('AuditFindings'), '', 'fa-list'); ?>
    <div class="doliagency-findings">
        <?php foreach ($findings as $finding) :
            $texts = doliagency_siteaudit_finding_texts($finding); ?>
            <div class="doliagency-finding doliagency-level--<?php echo $finding['level']; ?>">
                <span class="doliagency-level-badge doliagency-level-badge--<?php echo $finding['level']; ?>"><?php echo $langs->trans($levels[$finding['level']]); ?></span>
                <div class="doliagency-finding__body">
                    <div class="doliagency-finding__title">
                        <?php echo dol_escape_htmltag($texts['title']); ?>
                        <span class="doliagency-finding__category"><?php echo dol_escape_htmltag($synthesis[$finding['cat']]['label'] ?? ''); ?></span>
                    </div>
                    <?php if ($texts['detail'] !== '') : ?>
                        <div class="doliagency-finding__detail"><?php echo dol_escape_htmltag($texts['detail']); ?></div>
                    <?php endif; ?>
                    <?php if ($texts['solution'] !== '' && in_array($finding['level'], [SiteAuditor::CRIT, SiteAuditor::WARN, SiteAuditor::INFO])) : ?>
                        <div class="doliagency-finding__solution"><i class="fas fa-wrench pictofixedwidth"></i><?php echo dol_escape_htmltag($texts['solution']); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($email)) :
        $canSend = !empty($permissiontoadd) && !empty($senders); ?>
        <?php print load_fiche_titre($langs->trans('AuditProposedEmail'), '', 'fa-envelope'); ?>
        <form class="doliagency-email" method="POST" action="<?php echo $_SERVER['PHP_SELF'] . '?id=' . $object->id; ?>">
            <input type="hidden" name="token" value="<?php echo newToken(); ?>">
            <input type="hidden" name="action" value="send_email">
            <?php if (!empty($object->date_email)) : ?>
                <div class="doliagency-email__sent"><i class="fas fa-check-circle pictofixedwidth"></i><?php echo $langs->trans('AuditEmailAlreadySent', dol_print_date($object->date_email, 'dayhour', 'tzuserrel')); ?></div>
            <?php elseif (!empty($object->email_error)) : ?>
                <div class="doliagency-email__failed"><i class="fas fa-exclamation-triangle pictofixedwidth"></i><?php echo dol_escape_htmltag($langs->transnoentities('AuditEmailFailedBecause', doliagency_siteaudit_email_error($object))); ?></div>
            <?php endif; ?>
            <div class="doliagency-email__row">
                <label class="doliagency-email__label" for="email_sender"><?php echo $langs->trans('AuditEmailFrom'); ?></label>
                <div class="doliagency-email__field">
                    <?php if (!empty($senders)) : ?>
                        <select id="email_sender" name="email_sender" class="doliagency-email__input doliagency-sender-select">
                            <?php foreach ($senders as $key => $sender) : ?>
                                <option value="<?php echo dol_escape_htmltag($key); ?>" data-help="<?php echo dol_escape_htmltag($langs->trans('AuditEmailVia' . ucfirst($sender['via']))); ?>"<?php echo $key === $senderKey ? ' selected' : ''; ?>><?php echo dol_escape_htmltag(DoliAgencyMailer::senderLabel($sender)); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="doliagency-email__help doliagency-sender-help opacitymedium"><?php echo $langs->trans('AuditEmailVia' . ucfirst($senders[$senderKey]['via'])); ?></div>
                    <?php else : ?>
                        <span class="opacitymedium"><?php echo $langs->trans('AuditEmailNoSender'); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="doliagency-email__row">
                <label class="doliagency-email__label" for="email_to"><?php echo $langs->trans('AuditEmailTo'); ?></label>
                <div class="doliagency-email__field">
                    <input type="email" id="email_to" name="email_to" class="doliagency-email__input" value="<?php echo dol_escape_htmltag($email['to']); ?>" required>
                    <?php if (!empty($email['to_thirdparty'])) : ?>
                        <div class="doliagency-email__help opacitymedium"><?php echo $langs->trans('AuditEmailToThirdparty'); ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="doliagency-email__row">
                <label class="doliagency-email__label" for="email_subject"><?php echo $langs->trans('AuditEmailSubjectLabel'); ?></label>
                <div class="doliagency-email__field"><input type="text" id="email_subject" name="email_subject" class="doliagency-email__input doliagency-email__subject" value="<?php echo dol_escape_htmltag($email['subject']); ?>" required></div>
            </div>
            <textarea id="email_body" name="email_body" class="doliagency-email__body" rows="18" required><?php echo dol_escape_htmltag($email['body'], 0, 1); ?></textarea>
            <label class="doliagency-email__attach">
                <input type="checkbox" name="attach_report" value="1" checked>
                <i class="fas fa-file-pdf pictofixedwidth"></i><?php echo $langs->trans('AuditEmailAttachReport', 'audit-' . dol_escape_htmltag(dol_sanitizeFileName((string) $object->domain)) . '.pdf'); ?>
                <span class="opacitymedium"> · <?php echo $langs->trans('AuditEmailAttachReportHelp'); ?></span>
            </label>
            <?php if (!empty($bookingIncluded)) : ?>
                <div class="doliagency-email__help opacitymedium"><i class="fas fa-calendar-check pictofixedwidth"></i><?php echo $langs->trans('AuditEmailBookingIncluded'); ?></div>
            <?php endif; ?>
            <div class="doliagency-email__actions">
                <button type="submit" class="wpeo-button <?php echo $canSend ? 'button-blue' : 'button-disable'; ?>"<?php echo $canSend ? '' : ' disabled'; ?>>
                    <i class="fas fa-paper-plane button-icon"></i><span><?php echo $langs->trans('AuditEmailSend'); ?></span>
                </button>
                <button type="button" class="wpeo-button button-grey no-load doliagency-copy" data-copy-target="#email_body" data-copied="<?php echo dol_escape_htmltag($langs->trans('AuditCopied')); ?>">
                    <i class="fas fa-copy button-icon"></i><span class="doliagency-copy__label"><?php echo $langs->trans('AuditCopy'); ?></span>
                </button>
                <?php if (!empty($inboxComposeUrl)) : ?>
                    <button type="button" class="wpeo-button button-grey no-load doliagency-open-link" data-href="<?php echo dol_escape_htmltag($inboxComposeUrl); ?>">
                        <i class="fas fa-inbox button-icon"></i><span><?php echo $langs->trans('AuditOpenInInbox'); ?></span>
                    </button>
                <?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</div>
