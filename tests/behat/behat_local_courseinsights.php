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
 * Behat steps for access control.
 *
 * @package    local_courseinsights
 * @copyright  2026 TAG Digital Solutions Ltd <https://tandreig.com>
 * @author     Andrei Toma
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Access control steps.
 */
class behat_local_courseinsights extends behat_base {
    /**
     * Verify an expected fatal error and leave its page in the same step.
     *
     * @Then /^visiting "([^"\\]*)" reports error "([^"\\]*)"$/
     * @param string $path Local path.
     * @param string $message Expected error message.
     */
    public function visiting_reports_error(string $path, string $message): void {
        $this->getSession()->visit($this->locate_path($path));
        $page = $this->getSession()->getPage();
        if (!$page->find('css', '[data-rel="fatalerror"]') || strpos($page->getText(), $message) === false) {
            throw new Exception('Expected Moodle error was not displayed: ' . $message);
        }
        $this->getSession()->visit($this->locate_path('/'));
    }
}
