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
 * Cache definitions for local_courseinsights.
 *
 * @package    local_courseinsights
 * @copyright  2026 TAG Digital Solutions Ltd <https://tandreig.com>
 * @author     Andrei Toma
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$definitions = [
    'dashboard' => [
        'mode' => cache_store::MODE_APPLICATION,
        'ttl' => 300,
        'simplekeys' => true,
    ],
    'dropdown_options' => [
        'mode'       => cache_store::MODE_APPLICATION,
        'ttl'        => 300,
        'simplekeys' => true,
    ],
    'site_kpis' => [
        'mode'       => cache_store::MODE_APPLICATION,
        'ttl'        => 1800,
        'simplekeys' => true,
    ],
];
