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
 * \file    core/tpl/siteaudit/siteaudit_import_form.tpl.php
 * \ingroup doliagency
 * \brief   Form of a new audit campaign: a CSV file or pasted addresses
 *
 * Rendered by view/siteaudit/siteaudit_import.php (inherits its scope).
 * Expects: $title, $campaign, $siteList, $langs
 */

print load_fiche_titre($title, '', 'fa-list-ul');
?>

<form method="POST" action="<?php echo $_SERVER['PHP_SELF']; ?>" enctype="multipart/form-data" class="doliagency-campaign-form">
    <input type="hidden" name="token" value="<?php echo newToken(); ?>">
    <input type="hidden" name="action" value="add_campaign">

    <p class="opacitymedium"><?php echo $langs->trans('AuditImportHelp'); ?></p>

    <div class="doliagency-campaign-form__field">
        <label for="campaign"><?php echo $langs->trans('AuditCampaignTitle'); ?></label>
        <input type="text" id="campaign" name="campaign" class="minwidth300 maxwidth500 widthcentpercentminusx" maxlength="120" value="<?php echo dol_escape_htmltag($campaign); ?>">
    </div>

    <div class="doliagency-campaign-form__field">
        <label for="site_file"><?php echo $langs->trans('AuditImportFile'); ?></label>
        <input type="file" id="site_file" name="site_file" accept=".csv,.txt,text/csv,text/plain">
    </div>

    <div class="doliagency-campaign-form__field">
        <label for="site_list"><?php echo $langs->trans('AuditImportList'); ?></label>
        <textarea id="site_list" name="site_list" rows="8" class="centpercent" placeholder="<?php echo dol_escape_htmltag($langs->trans('AuditImportListPlaceholder')); ?>"><?php echo dol_escape_htmltag($siteList, 0, 1); ?></textarea>
    </div>

    <div class="center">
        <button type="submit" class="button button-save"><i class="fas fa-search pictofixedwidth"></i><?php echo $langs->trans('AuditLaunch'); ?></button>
    </div>
</form>
