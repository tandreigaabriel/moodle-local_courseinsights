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
    /**
     * Open a course detail filtered by cohort idnumber.
     *
     * @When /^I open course "([^"\\]*)" for cohort "([^"\\]*)"$/
     * @param string $course Course shortname.
     * @param string $cohort Cohort idnumber.
     */
    public function open_course_for_cohort(string $course, string $cohort): void {
        global $DB;
        $courseid = $DB->get_field('course', 'id', ['shortname' => $course], MUST_EXIST);
        $cohortid = $DB->get_field('cohort', 'id', ['idnumber' => $cohort], MUST_EXIST);
        $this->getSession()->visit($this->locate_path('/local/courseinsights/course_detail.php?courseid=' .
            $courseid . '&cohortid=' . $cohortid));
    }
    /**
     * Mark a student as recently active in a course.
     *
     * @Given /^student "([^"\\]*)" recently accessed course "([^"\\]*)"$/
     * @param string $username Username.
     * @param string $course Course shortname.
     */
    public function student_recently_accessed(string $username, string $course): void {
        global $DB;
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $courseid = $DB->get_field('course', 'id', ['shortname' => $course], MUST_EXIST);
        $DB->insert_record('user_lastaccess', (object)[
            'userid' => $userid, 'courseid' => $courseid, 'timeaccess' => time(),
        ]);
    }

    /**
     * Open the inactive-only course report.
     *
     * @When /^I open the inactive report for course "([^"\\]*)"$/
     * @param string $course Course shortname.
     */
    public function open_inactive_report(string $course): void {
        global $DB;
        $courseid = $DB->get_field('course', 'id', ['shortname' => $course], MUST_EXIST);
        $this->getSession()->visit($this->locate_path('/local/courseinsights/course_detail.php?courseid=' .
            $courseid . '&inactiveonly=1'));
    }
}
