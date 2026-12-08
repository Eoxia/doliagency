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
 * \file    core/tpl/siteaudit/siteaudit_run_progress.tpl.php
 * \ingroup doliagency
 * \brief   Bar shown while one site is audited, from its card or from the form of a new audit
 *
 * Rendered by view/siteaudit/siteaudit_card.php (inherits its scope). Hidden until the audit is launched: the script
 * advances the bar on the usual length of an audit, the server telling nothing before the end.
 * Expects: $langs
 */
?>

<div class="doliagency-run-progress hideobject" role="status" aria-live="polite" data-run-url="<?php echo dol_buildpath('/doliagency/ajax/siteaudit_run.php', 1); ?>" data-token="<?php echo newToken(); ?>" data-error="<?php echo dol_escape_htmltag($langs->trans('AuditRunFailed')); ?>">
    <div class="doliagency-run-progress__head">
        <i class="fas fa-spinner fa-spin pictofixedwidth"></i>
        <span class="doliagency-run-progress__label"><?php echo $langs->trans('AuditRunInProgress'); ?></span>
        <span class="doliagency-run-progress__elapsed opacitymedium"></span>
    </div>
    <progress class="doliagency-run-progress__bar" max="100" value="0"></progress>
    <div class="doliagency-run-progress__help opacitymedium"><?php echo $langs->trans('AuditRunInProgressHelp'); ?></div>
</div>
