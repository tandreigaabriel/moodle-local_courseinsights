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
 * PHPUnit tests for report_service.
 *
 * @package    local_courseinsights
 * @copyright  2026 TAG Digital Solutions Ltd <https://tandreig.com>
 * @author     Andrei Toma
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_courseinsights;

/**
 * Tests consistent enrolment counts.
 *
 * @covers \local_courseinsights\report_service
 */
final class enrolment_count_test extends \advanced_testcase {
    public function test_enrolment_status_population(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $users = [];
        for ($i = 0; $i < 7; $i++) {
            $users[] = $generator->create_user(['suspended' => $i === 5 ? 1 : 0]);
            $generator->enrol_user($users[$i]->id, $course->id, 'student');
        }
        $manual = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $self = $DB->insert_record('enrol', (object)[
            'courseid' => $course->id, 'enrol' => 'self', 'status' => 0,
        ]);
        $DB->set_field('user_enrolments', 'enrolid', $self, ['enrolid' => $manual->id, 'userid' => $users[1]->id]);
        $DB->set_field('user_enrolments', 'timestart', time() + 600, ['enrolid' => $self, 'userid' => $users[1]->id]);
        $DB->insert_record('course_completions', (object)[
            'course' => $course->id, 'userid' => $users[2]->id, 'timecompleted' => time(),
        ]);
        $DB->set_field('user_enrolments', 'status', 1, ['enrolid' => $manual->id, 'userid' => $users[2]->id]);
        $DB->set_field('user_enrolments', 'timeend', time() - 60, ['enrolid' => $manual->id, 'userid' => $users[4]->id]);
        $disabled = $DB->insert_record('enrol', (object)[
            'courseid' => $course->id, 'enrol' => 'self', 'status' => 1,
        ]);
        $DB->set_field('user_enrolments', 'enrolid', $disabled, ['enrolid' => $manual->id, 'userid' => $users[3]->id]);
        $DB->insert_record('user_enrolments', (object)[
            'enrolid' => $disabled, 'userid' => $users[6]->id, 'status' => 0,
        ]);
        $hidden = $generator->create_course(['visible' => 0]);
        $generator->enrol_user($users[0]->id, $hidden->id, 'student');
        $kpis = report_service::get_site_kpis();
        $this->assertSame(3, $kpis['kpi_enrolments_active']);
        $this->assertSame(4, $kpis['kpi_enrolments_inactive']);
        foreach (['all' => 6, 'active' => 2, 'inactive' => 4] as $status => $expected) {
            $rows = report_service::get_course_overview([
                'courseid' => $course->id, 'studentstatus' => 'all', 'enrolmentstatus' => $status,
            ], 0, 0);
            $row = reset($rows);
            $this->assertEquals($expected, $row->enrolledstudents, $status);
            $this->assertEquals($expected, report_service::get_course_detail($course->id, $status)->enrolledstudents);
            $top = report_service::get_top_courses_by_enrolment(10, $status);
            $this->assertEquals($expected, $top[0]['count']);
        }
    }
}
