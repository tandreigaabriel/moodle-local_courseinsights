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
 * Course access tests.
 *
 * @covers \local_courseinsights\report_service
 */
final class access_test extends \advanced_testcase {
    public function test_course_scope(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $a = $generator->create_course();
        $b = $generator->create_course();
        $teacher = $generator->create_user();
        $generator->enrol_user($teacher->id, $a->id, 'editingteacher');
        $this->setUser($teacher);
        $this->assertEquals([$a->id], report_service::allowed_courseids($teacher->id));
        $rows = report_service::get_course_overview([], 0, 1);
        $this->assertEquals([$a->id], array_keys($rows));
        $this->assertSame(1, report_service::get_last_total_count());
        $this->assertArrayNotHasKey($b->id, report_service::get_course_overview([], 0, 0));
    }
}
