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
 * \file    js/doliagency.js
 * \ingroup doliagency
 * \brief   JavaScript file for module DoliAgency
 */

if (!window.doliagency) {
  /**
   * Init DoliAgency JS
   *
   * @type {Object}
   */
  window.doliagency = {};

  /**
   * Init scriptsLoaded DoliAgency
   *
   * @type {Boolean}
   */
  window.doliagency.scriptsLoaded = false;
}

if (!window.doliagency.scriptsLoaded) {
  /**
   * DoliAgency init
   *
   * @returns {void}
   */
  window.doliagency.init = function() {
    window.doliagency.load_list_script();
  };

  /**
   * Load all modules' init
   *
   * @returns {void}
   */
  window.doliagency.load_list_script = function() {
    if (!window.doliagency.scriptsLoaded) {
      let key;
      for (key in window.doliagency) {
        if (window.doliagency[key] && window.doliagency[key].init) {
          window.doliagency[key].init();
        }
      }
      window.doliagency.scriptsLoaded = true;
    }
  };

  $(document).ready(window.doliagency.init);
}
