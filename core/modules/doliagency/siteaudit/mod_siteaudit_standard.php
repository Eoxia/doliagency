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
 * \file    core/modules/doliagency/siteaudit/mod_siteaudit_standard.php
 * \ingroup doliagency
 * \brief   File of class to manage siteaudit numbering rules standard
 */

// Load Saturne libraries
dol_include_once('/saturne/core/modules/saturne/modules_saturne.php');

/**
 * Class to manage siteaudit numbering rules standard
 */
class mod_siteaudit_standard extends ModeleNumRefSaturne
{
    /**
     * @var string Numbering module ref prefix
     */
    public string $prefix = 'AUD';

    /**
     * @var string Name
     */
    public string $name = 'Argos';
}
