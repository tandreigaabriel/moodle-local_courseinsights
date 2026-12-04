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
    /**
     * External course filtering ignores hidden cohorts and accepts visible cohorts.
     */
    public function test_external_cohort_visibility(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config(
            'license_token',
            json_encode(['key' => 'TEST', 'local' => true, 'expires_at' => time() + 86400]),
            'local_courseinsights'
        );
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $cohort = $generator->create_cohort(['visible' => 1]);
        $hidden = $generator->create_cohort(['visible' => 0]);
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        cohort_add_member($cohort->id, $student->id);
        $all = \local_courseinsights\external\get_courses::execute();
        $this->assertEquals($all, \local_courseinsights\external\get_courses::execute(0, $hidden->id));
        $this->assertEquals($all, \local_courseinsights\external\get_courses::execute(0, 99999999));
        $this->assertNotEmpty(\local_courseinsights\external\get_courses::execute(0, $cohort->id));
        $empty = $generator->create_cohort(['visible' => 1]);
        $this->assertSame([], \local_courseinsights\external\get_courses::execute(0, $empty->id));
    }

    public function test_teacher_interventions_scope(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $a = $generator->create_course();
        $b = $generator->create_course();
        $teacher = $generator->create_user();
        $student = $generator->create_user();
        $generator->enrol_user($teacher->id, $a->id, 'editingteacher');
        $generator->enrol_user($student->id, $a->id, 'student');
        $first = intervention_service::create($student->id, $a->id, 'A', null, null, $teacher->id);
        intervention_service::create($student->id, $b->id, 'B', null, null, $teacher->id);
        $this->setUser($teacher);
        $this->assertEquals([$a->id], report_service::allowed_courseids($teacher->id, 'local/courseinsights:createintervention'));
        $list = intervention_service::get_list('', 0, 25, null, [$a->id]);
        $this->assertSame(1, $list['total']);
        $this->assertEquals([$first], array_column($list['rows'], 'id'));
        $this->assertSame(0, intervention_service::get_list('', 0, 25, null, [])['total']);
        $this->setUser($student);
        $this->assertSame([], report_service::allowed_courseids($student->id, 'local/courseinsights:createintervention'));
    }

    public function test_teacher_without_system_capability_can_open_dashboard(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $a = $generator->create_course();
        $b = $generator->create_course();
        $teacher = $generator->create_user();
        $student = $generator->create_user();
        $generator->enrol_user($teacher->id, $a->id, 'editingteacher');
        $generator->enrol_user($student->id, $a->id, 'student');
        $this->setUser($teacher);
        $this->assertEquals([$a->id], report_service::allowed_courseids($teacher->id));
        $this->assertFalse(has_capability('local/courseinsights:view', \context_system::instance()));
        $this->assertTrue(has_capability('local/courseinsights:view', \context_course::instance($a->id)));
        $this->assertFalse(has_capability('local/courseinsights:view', \context_course::instance($b->id)));
        $this->setUser($student);
        $this->assertSame([], report_service::allowed_courseids($student->id));
    }

    public function test_teacher_scope_on_detail_export_and_external(): void {
        $this->resetAfterTest();
        set_config(
            'license_token',
            json_encode(['key' => 'TEST', 'local' => true, 'expires_at' => time() + 86400]),
            'local_courseinsights'
        );
        $generator = $this->getDataGenerator();
        $a = $generator->create_course(['fullname' => 'ScopeExample A']);
        $b = $generator->create_course(['fullname' => 'ScopeExample B']);
        $teacher = $generator->create_user();
        $s1 = $generator->create_user(['lastname' => 'ScopeStudentOne']);
        $s2 = $generator->create_user(['lastname' => 'ScopeStudentTwo']);
        $manager = $generator->create_user();
        $generator->enrol_user($teacher->id, $a->id, 'editingteacher');
        $generator->enrol_user($s1->id, $a->id, 'student');
        $generator->enrol_user($s1->id, $b->id, 'student');
        $generator->enrol_user($s2->id, $b->id, 'student');
        role_assign(
            $this->getDataGenerator()->create_role(['archetype' => 'manager']),
            $manager->id,
            \context_system::instance()->id
        );
        $this->setUser($teacher);
        $this->assertEquals([$a->id], report_service::allowed_courseids($teacher->id, 'local/courseinsights:export'));
        $this->assertEquals([$a->id], array_column(
            \local_courseinsights\external\search_courses::execute('ScopeExample'),
            'value'
        ));
        $users = array_column(\local_courseinsights\external\search_users::execute('ScopeStudent'), 'value');
        $this->assertContains((int)$s1->id, $users);
        $this->assertNotContains((int)$s2->id, $users);
        $this->assertEquals([$a->id], array_column(report_service::get_user_progress($s1->id, [$a->id]), 'courseid'));
        $this->assertSame([], report_service::get_user_progress($s1->id, []));
        $this->setUser($manager);
        $this->assertNull(report_service::allowed_courseids($manager->id));
        $this->assertEqualsCanonicalizing(
            [$a->id, $b->id],
            array_column(\local_courseinsights\external\search_courses::execute('ScopeExample'), 'value')
        );
        $this->setUser($s1);
        $this->expectException(\required_capability_exception::class);
        \local_courseinsights\external\search_courses::execute('ScopeExample');
    }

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
    public function test_hidden_course_visibility(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $a = $generator->create_course();
        $b = $generator->create_course(['visible' => 0]);
        $teacher = $generator->create_user();
        $manager = $generator->create_user();
        $generator->enrol_user($teacher->id, $a->id, 'editingteacher');
        $role = $generator->create_role(['archetype' => 'manager']);
        role_assign($role, $manager->id, \context_system::instance());
        $this->setAdminUser();
        $rows = report_service::get_course_overview([], 0, 0);
        $this->assertArrayHasKey($b->id, $rows);
        $rows[$b->id]->submittedassignments = 3;
        $rows[$b->id]->assignments = 7;
        $card = report_service::build_course_cards([$rows[$b->id]], 'all')[0];
        $this->assertTrue($card['ishidden']);
        $this->assertNotEmpty($card['healthlabel']);
        $this->assertNotEmpty($card['healtharia']);
        $this->assertNotEmpty($card['teacherline']);
        $this->assertCount(4, $card['meta_primary']);
        $this->assertSame('3', $card['meta_primary'][3]['value']);
        $this->assertCount(4, $card['meta_more']);
        $this->assertSame(count($rows), report_service::get_course_count([]));
        $this->assertSame(1, count(report_service::get_course_overview([], 0, 1)));
        $this->assertSame(2, report_service::get_last_total_count());
        $this->setUser($teacher);
        $rows = report_service::get_course_overview([], 0, 0);
        $this->assertEquals([$a->id], array_keys($rows));
        $this->assertSame(count($rows), report_service::get_course_count([]));
        $this->setUser($manager);
        $rows = report_service::get_course_overview([], 0, 0);
        $this->assertArrayHasKey($b->id, $rows);
        $this->assertSame(count($rows), report_service::get_course_count([]));
    }
    public function test_dashboard_cache_filters_reads_and_enrolment_invalidation(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablecache', 1, 'local_courseinsights');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $filters = ['usecache' => 1, 'courseid' => $course->id, 'enrolmentstatus' => 'all'];
        $all = report_service::get_course_overview($filters, 0, 0);
        $this->assertEquals(1, $all[$course->id]->enrolledstudents);
        $reads = $DB->perf_get_reads();
        report_service::get_course_overview($filters, 0, 0);
        $this->assertSame($reads, $DB->perf_get_reads());
        $filters['enrolmentstatus'] = 'inactive';
        $inactive = report_service::get_course_overview($filters, 0, 0);
        $this->assertEquals(0, $inactive[$course->id]->enrolledstudents);
        $student2 = $generator->create_user();
        $generator->enrol_user($student2->id, $course->id, 'student');
        $filters['enrolmentstatus'] = 'all';
        $updated = report_service::get_course_overview($filters, 0, 0);
        $this->assertEquals(2, $updated[$course->id]->enrolledstudents);
    }
}
