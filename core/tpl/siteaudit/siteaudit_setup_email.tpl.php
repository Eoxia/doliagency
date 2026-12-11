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
 * \file    core/tpl/siteaudit/siteaudit_setup_email.tpl.php
 * \ingroup doliagency
 * \brief   Setup of the proposed mail: its sender and its text
 *
 * Rendered by admin/setup.php (inherits its scope).
 * Expects: $senders (array, DoliAgencyMailer::senders()), $emailTemplate (array: subject, body), $emailVariables (array),
 *          $emailIsStandard (bool), $langs
 */

print load_fiche_titre($langs->trans('DoliAgencyEmail'), '', '');
?>

<form class="doliagency-email" method="POST" action="<?php echo $_SERVER['PHP_SELF']; ?>">
    <input type="hidden" name="token" value="<?php echo newToken(); ?>">
    <input type="hidden" name="action" value="set_email">

    <div class="doliagency-email__row">
        <label class="doliagency-email__label" for="default_sender"><?php echo $langs->trans('AuditEmailFrom'); ?></label>
        <div class="doliagency-email__field">
            <select id="default_sender" name="default_sender" class="doliagency-email__input">
                <option value=""><?php echo $langs->trans(DoliAgencyMailer::emailingAvailable() ? 'DoliAgencyEmailSenderAutoEmailing' : 'DoliAgencyEmailSenderAuto'); ?></option>
                <?php foreach ($senders as $key => $sender) : ?>
                    <option value="<?php echo dol_escape_htmltag($key); ?>"<?php echo $key === getDolGlobalString('DOLIAGENCY_DEFAULT_SENDER') ? ' selected' : ''; ?>><?php echo dol_escape_htmltag(DoliAgencyMailer::senderLabel($sender)); ?></option>
                <?php endforeach; ?>
                <?php if (getDolGlobalString('DOLIAGENCY_DEFAULT_SENDER') !== '' && !isset($senders[getDolGlobalString('DOLIAGENCY_DEFAULT_SENDER')])) : ?>
                    <option value="<?php echo dol_escape_htmltag(getDolGlobalString('DOLIAGENCY_DEFAULT_SENDER')); ?>" selected><?php echo $langs->trans('DoliAgencyEmailSenderOther'); ?></option>
                <?php endif; ?>
            </select>
            <div class="doliagency-email__help opacitymedium">
                <?php if (DoliAgencyMailer::emailingAvailable()) : ?>
                    <i class="fas fa-check-circle pictofixedwidth doliagency-setup__found"></i><?php echo $langs->trans('DoliAgencyEmailingFound', dol_escape_htmltag(getDolGlobalString('MAIN_MAIL_SMTP_SERVER_EMAILING', getDolGlobalString('MAIN_MAIL_SENDMODE_EMAILING')))); ?>
                <?php else : ?>
                    <i class="fas fa-exclamation-triangle pictofixedwidth"></i><?php echo $langs->trans('DoliAgencyEmailingMissing'); ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="doliagency-email__row">
        <label class="doliagency-email__label" for="email_subject"><?php echo $langs->trans('AuditEmailSubjectLabel'); ?></label>
        <div class="doliagency-email__field"><input type="text" id="email_subject" name="email_subject" class="doliagency-email__input doliagency-email__subject doliagency-variable-target" value="<?php echo dol_escape_htmltag($emailTemplate['subject']); ?>"></div>
    </div>
    <textarea id="email_body" name="email_body" class="doliagency-email__body doliagency-variable-target" rows="20"><?php echo dol_escape_htmltag($emailTemplate['body'], 0, 1); ?></textarea>

    <div class="doliagency-variables">
        <span class="opacitymedium"><?php echo $langs->trans('DoliAgencyEmailVariables'); ?></span>
        <?php foreach ($emailVariables as $variable => $label) : ?>
            <button type="button" class="doliagency-variable" data-variable="<?php echo dol_escape_htmltag($variable); ?>" title="<?php echo dol_escape_htmltag($variable); ?>"><?php echo dol_escape_htmltag($label); ?></button>
        <?php endforeach; ?>
    </div>

    <div class="doliagency-email__actions">
        <button type="submit" class="wpeo-button button-blue">
            <i class="fas fa-save button-icon"></i><span><?php echo $langs->trans('Save'); ?></span>
        </button>
        <?php if (!$emailIsStandard) : ?>
            <button type="submit" name="reset_email" value="1" class="wpeo-button button-grey">
                <i class="fas fa-undo button-icon"></i><span><?php echo $langs->trans('DoliAgencyEmailReset'); ?></span>
            </button>
        <?php endif; ?>
    </div>
</form>
