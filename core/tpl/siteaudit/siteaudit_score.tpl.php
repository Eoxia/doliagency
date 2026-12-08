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
 * \file    core/tpl/siteaudit/siteaudit_score.tpl.php
 * \ingroup doliagency
 * \brief   Score of the audit and recommended offer, right part of the card
 *
 * Rendered by view/siteaudit/siteaudit_card.php (inherits its scope).
 * Expects: $object (SiteAudit), $offer (array, empty when none), $offerReason (string), $offerChosen (bool), $recommendedOffer (string),
 *          $offerChoices (array, empty when the offer cannot be changed), $scoreLevel (string), $conf, $langs
 */

if ((int) $object->status === SiteAudit::STATUS_RUNNING) : ?>
    <div class="wpeo-notice notice-info doliagency-notice doliagency-notice--running">
        <div class="notice-content"><div class="notice-subtitle"><i class="fas fa-spinner fa-spin pictofixedwidth"></i><?php echo $langs->trans('AuditRunningNotice'); ?></div></div>
    </div>
<?php elseif ((int) $object->status === SiteAudit::STATUS_UNREACHABLE) : ?>
    <div class="wpeo-notice notice-warning doliagency-notice">
        <div class="notice-content"><div class="notice-subtitle"><?php echo dol_escape_htmltag($langs->trans('AuditUnreachableNotice', $object->error)); ?></div></div>
    </div>
<?php elseif (empty($object->date_audit)) : ?>
    <div class="wpeo-notice notice-info doliagency-notice">
        <div class="notice-content"><div class="notice-subtitle"><?php echo $langs->trans('AuditNotRunYet'); ?></div></div>
    </div>
<?php else : ?>
    <div class="doliagency-score doliagency-score--<?php echo $scoreLevel; ?>">
        <div class="doliagency-score__value">
            <span class="doliagency-score__number"><?php echo (int) $object->score; ?></span>
            <span class="doliagency-score__max"><?php echo $langs->trans('AuditScoreOutOf'); ?></span>
        </div>
        <div class="doliagency-score__points">
            <span class="doliagency-level-badge doliagency-level-badge--crit"><?php echo (int) $object->nb_crit . ' ' . dol_strtolower($langs->trans('AuditLevelCrit')); ?></span>
            <span class="doliagency-level-badge doliagency-level-badge--warn"><?php echo (int) $object->nb_warn . ' ' . dol_strtolower($langs->trans('AuditLevelWarn')); ?></span>
        </div>
        <?php if (!empty($offer)) : ?>
            <div class="doliagency-offer">
                <div class="doliagency-offer__label"><?php echo $langs->trans($offerChosen ? 'AuditChosenOffer' : 'AuditRecommendedOffer'); ?></div>
                <?php if (!empty($offerChoices)) : ?>
                    <select class="doliagency-offer__name doliagency-offer-select" data-id="<?php echo $object->id; ?>" data-url="<?php echo dol_buildpath('/doliagency/ajax/siteaudit_offer.php', 1); ?>" data-reload="1" aria-label="<?php echo dol_escape_htmltag($langs->trans('AuditChangeOffer')); ?>">
                        <?php foreach ($offerChoices as $offerCode => $offerLabel) : ?>
                            <option value="<?php echo dol_escape_htmltag($offerCode); ?>"<?php echo $offerCode === $object->offer ? ' selected' : ''; ?>><?php echo dol_escape_htmltag($offerLabel); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else : ?>
                    <div class="doliagency-offer__name"><?php echo dol_escape_htmltag(doliagency_siteaudit_offer_label($object->offer)); ?></div>
                <?php endif; ?>
                <div class="doliagency-offer__price"><?php echo $langs->trans('AuditOfferPerMonth', price($offer['monthly'], 0, $langs, 1, 0, 0, $conf->currency)); ?></div>
                <div class="doliagency-offer__meta">
                    <?php echo $langs->trans('AuditOfferCreationWaived', price($offer['creation'], 0, $langs, 1, 0, 0, $conf->currency)) . ' · ' . $langs->trans('AuditOfferCommitment', SiteAuditor::OFFER_COMMITMENT_MONTHS); ?>
                </div>
                <?php if ($offerReason !== '') : ?>
                    <div class="doliagency-offer__reason"><?php echo dol_escape_htmltag($offerReason); ?></div>
                <?php elseif ($offerChosen) : ?>
                    <div class="doliagency-offer__reason"><?php echo dol_escape_htmltag($langs->trans('AuditOfferRecommendedWas', doliagency_siteaudit_offer_label($recommendedOffer))); ?></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif;
