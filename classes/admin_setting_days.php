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
 * Empty or positive inactivity threshold setting.
 *
 * @package local_courseinsights
 * @copyright 2026 TAG Digital Solutions Ltd
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseinsights;

/**
 * Setting which preserves empty values and accepts positive whole days.
 */
class admin_setting_days extends \admin_setting_configtext {
    /**
     * Validate and store the submitted value.
     *
     * @param string $data Submitted value.
     * @return string Empty on success, otherwise an error.
     */
    public function write_setting($data) {
        $data = trim((string) $data);
        if ($data !== '') {
            if (!preg_match('/^[0-9]+$/', $data) || (int) $data < 1 || (int) $data > 3650) {
                return get_string('inactivitydays_invalid', 'local_courseinsights');
            }
            $data = (string) (int) $data;
        }
        return parent::write_setting($data);
    }
}
