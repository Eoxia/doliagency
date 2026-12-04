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
 * \file    js/modules/siteaudit.js
 * \ingroup doliagency
 * \brief   JavaScript file for the site audits: copy of the proposed e-mail, audits of a campaign
 */

/**
 * Init siteaudit JS
 *
 * @type {Object}
 */
window.doliagency.siteaudit = {};

/**
 * Audits of a campaign run at the same time
 *
 * @type {Number}
 */
window.doliagency.siteaudit.parallelAudits = 3;

/**
 * Siteaudit init
 *
 * @returns {void}
 */
window.doliagency.siteaudit.init = function() {
  window.doliagency.siteaudit.event();
  window.doliagency.siteaudit.runCampaign();
  window.doliagency.siteaudit.reloadWhileRunning();
};

/**
 * Siteaudit events
 *
 * @returns {void}
 */
window.doliagency.siteaudit.event = function() {
  $(document).on('click', '.doliagency-copy', window.doliagency.siteaudit.copyText);
  $(document).on('click', '.doliagency-open-link', window.doliagency.siteaudit.openLink);
};

/**
 * Open the mail in the editor of Inbox, in a new tab
 *
 * @returns {void}
 */
window.doliagency.siteaudit.openLink = function() {
  window.open($(this).data('href'), '_blank', 'noopener');
};

/**
 * Copy the proposed e-mail to the clipboard
 *
 * @returns {void}
 */
window.doliagency.siteaudit.copyText = function() {
  const button = $(this);
  const text   = $(button.data('copy-target')).val();
  const label  = button.find('.doliagency-copy__label');
  const done   = function() {
    const previous = label.text();
    label.text(button.data('copied'));
    setTimeout(function() {
      label.text(previous);
    }, 1500);
  };

  if (navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(text).then(done);
  } else {
    $(button.data('copy-target')).trigger('select');
    document.execCommand('copy');
    done();
  }
};

/**
 * Run the pending audits of the campaign page, a few at a time
 *
 * @returns {void}
 */
window.doliagency.siteaudit.runCampaign = function() {
  const campaign = $('.doliagency-campaign');
  if (!campaign.length) {
    return;
  }

  const queue = campaign.find('.doliagency-campaign__row[data-pending="1"]').toArray();
  let running = 0;
  let next;

  const finished = function() {
    running--;
    window.doliagency.siteaudit.updateProgress(campaign);
    next();
  };

  next = function() {
    while (running < window.doliagency.siteaudit.parallelAudits && queue.length) {
      running++;
      window.doliagency.siteaudit.runAudit(campaign, $(queue.shift())).always(finished);
    }
  };

  next();
};

/**
 * Run the audit of one row of the campaign
 *
 * @param   {jQuery} campaign Campaign block
 * @param   {jQuery} row      Row of the site
 * @returns {jqXHR}           Request
 */
window.doliagency.siteaudit.runAudit = function(campaign, row) {
  row.find('.doliagency-campaign__status').html(campaign.data('running'));

  return $.ajax({
    url: campaign.data('run-url'),
    type: 'POST',
    data: {id: row.data('id'), token: campaign.data('token')},
    dataType: 'json'
  }).done(function(response) {
    row.attr('data-pending', response.status === 0 || response.status === 3 ? 1 : 0);
    row.find('.doliagency-campaign__status').html(response.statusHtml);
    row.find('.doliagency-campaign__score').html(response.scoreHtml);
    row.find('.doliagency-campaign__offer').text(response.offer);
    row.find('.doliagency-campaign__opportunity').html(response.projectHtml);
  }).fail(function() {
    // Left to the scheduled job, which takes the audits stopped on the way back
    row.attr('data-pending', 0);
    row.find('.doliagency-campaign__status').text(campaign.data('error'));
  });
};

/**
 * Reload the card of an audit running in another process, to show its result
 *
 * @returns {void}
 */
window.doliagency.siteaudit.reloadWhileRunning = function() {
  if ($('.doliagency-notice--running').length) {
    setTimeout(function() {
      window.location.reload();
    }, 15000);
  }
};

/**
 * Counter and progress bar of the campaign
 *
 * @param   {jQuery} campaign Campaign block
 * @returns {void}
 */
window.doliagency.siteaudit.updateProgress = function(campaign) {
  const counter = campaign.find('.doliagency-campaign__count');
  const total   = parseInt(counter.data('total'), 10);
  const pending = campaign.find('.doliagency-campaign__row[data-pending="1"]').length;
  const done    = total - pending;

  counter.text(String(counter.data('label')).replace('%done%', done).replace('%total%', total));
  campaign.find('.doliagency-campaign__bar').val(done);
  if (pending === 0) {
    campaign.find('.doliagency-campaign__help').addClass('hideobject');
    campaign.find('.doliagency-campaign__done').removeClass('hideobject');
  }
};
