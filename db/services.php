<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Web service for mod externalassignment
 * @package    mod_externalassignment
 * @subpackage db
 * @copyright   2026 Marcel Suter and Kevin Maurizi
 * @author      2026 Marcel Suter <marcel.suter+ea@bzz.ch>
 * @author      2026 Kevin Maurizi <kevin.maurizi@bzz.ch>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();
$functions = [
    // The name of your web service function, as discussed above.
    'mod_externalassignment_update_grade' => [
        // The name of the namespaced class that the function is located in.
        'classname' => 'mod_externalassignment\external\update_grade',

        // A brief, human-readable, description of the web service function.
        'description' => 'Updates the grade of an assignment from an external source',

        // Options include read, and write.
        'type' => 'write',

        // Whether the service is available for use in AJAX calls from the web.
        'ajax' => false,

        // The capability the caller needs in the module context (checked in execute()).
        'capabilities' => 'mod/externalassignment:updateexternalgrade',

        // An optional list of services where the function will be included.
        'services' => [],
    ],
    'mod_externalassignment_read_students' => [
        // The name of the namespaced class that the function is located in.
        'classname' => 'mod_externalassignment\external\read_students',

        // A brief, human-readable, description of the web service function.
        'description' => 'Reads the students of an external assignment, sorted and optionally filtered by status',

        // Options include read, and write.
        'type' => 'read',

        // Whether the service is available for use in AJAX calls from the web.
        'ajax' => true,

        // An optional list of services where the function will be included.
        'services' => [],
    ],
];
