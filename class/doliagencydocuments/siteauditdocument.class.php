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
 * \file    class/doliagencydocuments/siteauditdocument.class.php
 * \ingroup doliagency
 * \brief   This file is a class file for SiteAuditDocument: the report of a site audit, as a PDF
 */

// Load Saturne libraries
dol_include_once('/saturne/class/saturnedocuments.class.php');

/**
 * Class for SiteAuditDocument
 */
class SiteAuditDocument extends SaturneDocuments
{
    /**
     * @var string Module name
     */
    public $module = 'doliagency';

    /**
     * @var string Element type of object
     */
    public $element = 'siteauditdocument';

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        parent::__construct($db, $this->module, $this->element);
    }
}
