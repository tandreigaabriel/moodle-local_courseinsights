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
 * Tests for \local_courseinsights\report_service.
 *
 * @covers \local_courseinsights\report_service
 */
final class report_service_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Only visible cohorts are selectable in the report.
     */
    public function test_cohort_selectable(): void {
        $this->setAdminUser();
        $visible = $this->getDataGenerator()->create_cohort(['visible' => 1]);
        $hidden = $this->getDataGenerator()->create_cohort(['visible' => 0]);
        $this->assertTrue(report_service::is_cohort_selectable($visible->id));
        $this->assertFalse(report_service::is_cohort_selectable($hidden->id));
        $this->assertFalse(report_service::is_cohort_selectable(0));
    }

    /**
     * Request filters use current cohort visibility even when dropdown options are cached.
     */
    public function test_request_cohort_visibility(): void {
        global $DB;
        $this->setAdminUser();
        $visible = $this->getDataGenerator()->create_cohort(['visible' => 1]);
        $hidden = $this->getDataGenerator()->create_cohort(['visible' => 0]);
        report_service::get_cohort_options();
        $new = $this->getDataGenerator()->create_cohort(['visible' => 1]);
        $DB->set_field('cohort', 'visible', 0, ['id' => $visible->id]);
        $originalget = $_GET;
        $originalpost = $_POST;
        try {
            $_POST = [];
            foreach ([$hidden->id => 0, $visible->id => 0, $new->id => $new->id, 99999999 => 0] as $id => $expected) {
                $_GET['cohortid'] = $id;
                $this->assertEquals($expected, report_service::get_filters_from_request()['cohortid']);
            }
        } finally {
            $_GET = $originalget;
            $_POST = $originalpost;
        }
    }

    /**
     * Site status labels are present in the language pack.
     */
    public function test_site_enrolment_status_strings(): void {
        foreach (['all' => 'All', 'active' => 'Active', 'inactive' => 'Inactive'] as $key => $label) {
            $this->assertSame($label, get_string('enrolmentstatus_' . $key, 'local_courseinsights'));
        }
    }

    /**
     * Course capability results are cached until explicitly reset.
     */
    public function test_allowed_courses_request_cache(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $role = create_role('Course reader', 'course_reader', '');
        assign_capability('local/courseinsights:view', CAP_ALLOW, $role, \context_system::instance());
        $this->assertSame([], report_service::allowed_courseids($user->id));
        role_assign($role, $user->id, \context_course::instance($course->id));
        $this->assertSame([], report_service::allowed_courseids($user->id));
        report_service::reset_request_caches();
        $this->assertEquals([$course->id], report_service::allowed_courseids($user->id));
    }

    /**
     * Hidden course details are available to administrators.
     */
    public function test_hidden_course_detail(): void {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['visible' => 0]);
        $detail = report_service::get_course_detail($course->id);
        $this->assertNotNull($detail);
        $this->assertFalse((bool) $detail->visible);
    }

    /**
     * An empty cohort has zero period completions.
     */
    public function test_empty_cohort_course_detail(): void {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $cohort = $this->getDataGenerator()->create_cohort();
        $detail = report_service::get_course_detail($course->id, 'all', $cohort->id);
        $this->assertSame(0, $detail->completedinperiod);
    }

    /**
     * Site aggregates and snapshots must respect hidden course access.
     */
    public function test_site_snapshot_respects_hidden_course_access(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $student = $generator->create_user();
        $manager = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $role = create_role('Site reader', 'site_reader', '');
        assign_capability('local/courseinsights:view', CAP_ALLOW, $role, \context_system::instance());
        role_assign($role, $manager->id, \context_system::instance());
        $DB->insert_record('course_completions', (object)[
            'course' => $course->id, 'userid' => $student->id, 'timecompleted' => time(),
        ]);
        $this->setAdminUser();
        ob_start();
        try {
            report_service::rebuild_summary_cache();
            report_service::rebuild_site_kpis_cache();
        } finally {
            ob_end_clean();
        }
        $this->setUser($manager);
        $this->assertCount(1, report_service::get_cached_course_overview($course->id));
        course_change_visibility($course->id, false);
        $this->assertCount(0, report_service::get_cached_course_overview($course->id));
        ob_start();
        try {
            report_service::rebuild_site_kpis_cache();
        } finally {
            ob_end_clean();
        }
        $DB->insert_record('local_courseinsights_atrisk', (object)[
            'userid' => $student->id, 'courseid' => $course->id, 'threshold' => 14,
            'lastaccess' => 0, 'daysinactive' => 20, 'timemodified' => time(),
        ]);
        $snapshot = report_service::get_site_overview_snapshot(14);
        $this->assertEquals(0, $snapshot['kpis']['kpi_coursecompletions']);
        $this->assertEquals(0, report_service::get_site_kpis()['kpi_coursecompletions']);
        $this->assertCount(0, $snapshot['topenrol']['all']);
        $this->assertCount(0, $snapshot['topcompl']);
        $this->assertCount(0, report_service::get_atrisk_students_from_snapshot(14));
        $hiddenrole = create_role('Hidden course reader', 'hidden_reader', '');
        assign_capability('moodle/course:viewhiddencourses', CAP_ALLOW, $hiddenrole, \context_system::instance());
        role_assign($hiddenrole, $manager->id, \context_course::instance($course->id));
        report_service::reset_request_caches();
        $this->assertCount(1, report_service::get_cached_course_overview($course->id));
        $snapshot = report_service::get_site_overview_snapshot(14);
        $this->assertEquals(0, $snapshot['kpis']['kpi_coursecompletions']);
        $this->assertCount(1, $snapshot['topenrol']['all']);
        $this->assertCount(1, $snapshot['topcompl']);
        $this->assertCount(1, report_service::get_atrisk_students_from_snapshot(14));
        role_unassign($hiddenrole, $manager->id, \context_course::instance($course->id)->id);
        report_service::reset_request_caches();
        $this->assertCount(0, report_service::get_cached_course_overview($course->id));
    }

    /**
     * Snapshot rankings are filtered before the ten-row limit and old payloads are rejected.
     */
    public function test_site_snapshot_filters_rankings_and_rejects_old_payload(): void {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        for ($i = 0; $i < 12; $i++) {
            $course = $generator->create_course(['visible' => $i < 2 ? 0 : 1]);
            $student = $generator->create_user();
            $generator->enrol_user($student->id, $course->id, 'student');
        }
        ob_start();
        try {
            report_service::rebuild_site_kpis_cache();
        } finally {
            ob_end_clean();
        }
        $reader = $generator->create_user();
        $role = create_role('Site reader', 'snapshot_reader', '');
        assign_capability('local/courseinsights:view', CAP_ALLOW, $role, \context_system::instance());
        role_assign($role, $reader->id, \context_system::instance());
        $this->setUser($reader);
        $snapshot = report_service::get_site_overview_snapshot(14);
        $this->assertCount(10, $snapshot['topenrol']['all']);
        $this->assertSame(10, $snapshot['topenrol']['all'][9]['rank']);
        $cache = \cache::make('local_courseinsights', 'site_kpis');
        $cache->set('site_overview_14', ['topenrol' => []]);
        $this->assertNull(report_service::get_site_overview_snapshot(14));
        $this->assertFalse($cache->get('site_overview_14'));
    }

    /**
     * A rebuilt snapshot remains stable when underlying completion data changes.
     */
    public function test_site_snapshot_does_not_recalculate_on_read(): void {
        global $DB;
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_user();
        ob_start();
        try {
            report_service::rebuild_site_kpis_cache();
        } finally {
            ob_end_clean();
        }
        $before = report_service::get_site_overview_snapshot(14);
        $DB->insert_record('course_completions', (object)[
            'course' => $course->id, 'userid' => $student->id, 'timecompleted' => time(),
        ]);
        $this->assertSame($before, report_service::get_site_overview_snapshot(14));
        $this->assertSame($before, report_service::get_site_overview_snapshot(14));
    }

    /**
     * Period completions and course inactivity are independent of all-time completion rate.
     */
    public function test_period_completion_and_inactivity(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $users = [];
        foreach ([40, 5, 0] as $days) {
            $user = $generator->create_user();
            $generator->enrol_user($user->id, $course->id, 'student');
            $users[] = $user;
            if ($days) {
                $DB->insert_record('course_completions', (object)[
                    'course' => $course->id, 'userid' => $user->id, 'timecompleted' => time() - $days * DAYSECS,
                ]);
            }
        }
        foreach ([2, 20] as $i => $days) {
            $DB->insert_record('user_lastaccess', (object)[
                'courseid' => $course->id, 'userid' => $users[$i]->id, 'timeaccess' => time() - $days * DAYSECS,
            ]);
        }
        $start = userdate(time() - 10 * DAYSECS, '%Y-%m-%d');
        foreach (['' => 2, $start => 1] as $date => $expected) {
            $overview = report_service::get_course_overview(['courseid' => $course->id, 'startdate' => $date], 0, 0);
            $this->assertEquals($expected, $overview[$course->id]->completedinperiod);
            $this->assertEquals(66.7, $overview[$course->id]->completionrate);
            $detail = report_service::get_course_detail($course->id, 'all', 0, $date);
            $this->assertEquals($expected, $detail->completedinperiod);
            $this->assertEquals(66.7, $detail->completionrate);
        }
        set_config('inactivitydays', 7, 'local_courseinsights');
        $rows = array_column(report_service::get_student_activity_table($course->id), null, 'userid');
        $this->assertFalse($rows[$users[0]->id]['inactive']);
        $this->assertTrue($rows[$users[1]->id]['inactive']);
        $this->assertTrue($rows[$users[2]->id]['inactive']);
        $DB->set_field('user_lastaccess', 'timeaccess', time() - 10 * DAYSECS, ['userid' => $users[1]->id]);
        set_config('inactivitydays', '', 'local_courseinsights');
        $rows = array_column(report_service::get_student_activity_table($course->id), null, 'userid');
        $this->assertFalse($rows[$users[1]->id]['inactive']);
        $inactive = array_column(report_service::get_student_activity_table($course->id, 0, true), null, 'userid');
        $this->assertArrayNotHasKey($users[0]->id, $inactive);
        $this->assertArrayNotHasKey($users[1]->id, $inactive);
        $this->assertArrayHasKey($users[2]->id, $inactive);
        set_config('inactivitydays', '7', 'local_courseinsights');
        $inactive = array_column(report_service::get_student_activity_table($course->id, 0, true), null, 'userid');
        $this->assertArrayHasKey($users[1]->id, $inactive);
        $url = report_service::get_export_url(['startdate' => '2026-01-01', 'cohortid' => 7, 'inactiveonly' => 1]);
        $this->assertStringContainsString('startdate=2026-01-01', $url->out(false));
        $this->assertStringContainsString('cohortid=7', $url->out(false));
    }

    /**
     * Both endpoints of the chosen dates are inclusive.
     */
    public function test_period_completion_boundaries(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $start = strtotime('2026-01-01 00:00:00');
        $end = strtotime('2026-01-02 23:59:59');
        foreach ([$start, $end, $end + 1] as $timestamp) {
            $user = $this->getDataGenerator()->create_user();
            $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
            $DB->insert_record('course_completions', (object)[
                'course' => $course->id, 'userid' => $user->id, 'timecompleted' => $timestamp,
            ]);
        }
        $rows = report_service::get_course_overview([
            'courseid' => $course->id, 'startdate' => '2026-01-01', 'enddate' => '2026-01-02',
        ], 0, 0);
        $this->assertEquals(2, $rows[$course->id]->completedinperiod);
    }

    /**
     * The same population and period produce matching detail and overview values.
     */
    public function test_detail_matches_overview_for_inactive_cohort(): void {
        global $DB;
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $cohort = $generator->create_cohort();
        foreach ([true, false] as $member) {
            $user = $generator->create_user();
            $generator->enrol_user($user->id, $course->id, 'student');
            if ($member) {
                cohort_add_member($cohort->id, $user->id);
                $DB->set_field('user_enrolments', 'status', 1, ['userid' => $user->id]);
                $DB->insert_record('course_completions', (object)[
                    'course' => $course->id, 'userid' => $user->id, 'timecompleted' => time(),
                ]);
            }
        }
        foreach (['', userdate(time() - DAYSECS, '%Y-%m-%d')] as $start) {
            $filters = ['courseid' => $course->id, 'cohortid' => $cohort->id,
                'enrolmentstatus' => 'inactive', 'startdate' => $start];
            $overview = report_service::get_course_overview($filters, 0, 0)[$course->id];
            $detail = report_service::get_course_detail($course->id, 'inactive', $cohort->id, $start);
            $fields = ['enrolledstudents', 'completionrate', 'completedinperiod', 'submittedassignments', 'quizattempts'];
            foreach ($fields as $field) {
                $this->assertEquals($overview->$field, $detail->$field, $field);
            }
            $this->assertEquals(1, $detail->enrolledstudents);
        }
    }

    /**
     * The admin setting keeps an empty value and rejects invalid thresholds.
     */
    public function test_inactivity_setting_preserves_empty(): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $setting = new \local_courseinsights\admin_setting_days(
            'local_courseinsights/inactivitydays',
            'Days',
            '',
            14,
            PARAM_RAW_TRIMMED
        );
        $this->assertSame('', $setting->write_setting(''));
        $this->assertSame('', get_config('local_courseinsights', 'inactivitydays'));
        $this->assertNotSame('', $setting->write_setting('0'));
        $this->assertNotSame('', $setting->write_setting('1.5'));
        $this->assertNotSame('', $setting->write_setting('99999999999999999999'));
        $this->assertSame('', $setting->write_setting('00014'));
        $this->assertEquals('14', get_config('local_courseinsights', 'inactivitydays'));
        $this->assertSame('', $setting->write_setting('7'));
        $this->assertEquals('7', get_config('local_courseinsights', 'inactivitydays'));
    }

    /**
     * Cohort heatmap counts daily events for enrolled members using bounded queries.
     */
    public function test_cohort_heatmap_aggregates_daily_events(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $cohort = $generator->create_cohort();
        $member = $generator->create_user();
        $outsider = $generator->create_user();
        $generator->enrol_user($member->id, $course->id);
        $generator->enrol_user($outsider->id, $course->id);
        cohort_add_member($cohort->id, $member->id);
        $day = (int) floor((time() - 2 * DAYSECS) / DAYSECS) * DAYSECS;
        $context = \context_course::instance($course->id);
        $events = [
            [$member->id, 3600], [$member->id, 7200], [$outsider->id, 10800],
            [$member->id, DAYSECS + 3600],
        ];
        foreach ($events as [$userid, $offset]) {
            $DB->insert_record('logstore_standard_log', (object)[
                'eventname' => 'test', 'component' => 'core', 'action' => 'viewed', 'target' => 'course',
                'crud' => 'r', 'edulevel' => 2, 'contextid' => $context->id, 'contextlevel' => CONTEXT_COURSE,
                'contextinstanceid' => $course->id, 'userid' => $userid, 'courseid' => $course->id,
                'timecreated' => $day + $offset,
            ]);
        }
        $reads = $DB->perf_get_reads();
        $weeks = report_service::get_engagement_heatmap($course->id, $cohort->id);
        $reads = $DB->perf_get_reads() - $reads;
        $cells = [];
        foreach ($weeks as $week) {
            foreach ($week['days'] as $cell) {
                $cells[$cell['date']] = $cell['count'];
            }
        }
        $this->assertSame(2, $cells[date('Y-m-d', $day)]);
        $this->assertSame(1, $cells[date('Y-m-d', $day + DAYSECS)]);
        // Three bounded date ranges cover the 364-day calendar without fetching raw events.
        $this->assertSame(3, $reads);
    }

    /**
     * Cohort metrics must count only enrolled members.
     */
    public function test_cohort_population_overview(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $cohort = $generator->create_cohort();
        $outsidecompleted = 0;
        for ($i = 0; $i < 10; $i++) {
            $user = $generator->create_user();
            $generator->enrol_user($user->id, $course->id, 'student');
            if ($i < 4) {
                cohort_add_member($cohort->id, $user->id);
            }
            if ($i < 2 || ($i >= 4 && $i < 7)) {
                $DB->insert_record('course_completions', (object)[
                    'course' => $course->id, 'userid' => $user->id, 'timecompleted' => time(),
                ]);
                if ($i === 4) {
                    $outsidecompleted = $user->id;
                }
            }
        }
        $all = report_service::get_course_overview(['courseid' => $course->id], 0, 0);
        $filtered = report_service::get_course_overview(['courseid' => $course->id, 'cohortid' => $cohort->id], 0, 0);
        $this->assertEquals(10, $all[$course->id]->enrolledstudents);
        $this->assertEquals(50, $all[$course->id]->completionrate);
        $this->assertEquals(4, $filtered[$course->id]->enrolledstudents);
        $this->assertEquals(50, $filtered[$course->id]->completionrate);
        // Distinguish the two populations even though both initially have a 50% completion rate.
        $DB->delete_records('course_completions', ['course' => $course->id, 'userid' => $outsidecompleted]);
        $all = report_service::get_course_overview(['courseid' => $course->id], 0, 0);
        $filtered = report_service::get_course_overview(['courseid' => $course->id, 'cohortid' => $cohort->id], 0, 0);
        $this->assertEquals(40, $all[$course->id]->completionrate);
        $this->assertEquals(50, $filtered[$course->id]->completionrate);
    }

    /**
     * Course detail uses the same cohort population as the overview.
     */
    public function test_cohort_filter_applies_to_course_detail(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $cohort = $generator->create_cohort();
        $members = [];
        for ($i = 0; $i < 10; $i++) {
            $user = $generator->create_user();
            $generator->enrol_user($user->id, $course->id, 'student');
            if ($i < 4) {
                cohort_add_member($cohort->id, $user->id);
                $members[] = (int) $user->id;
            }
            if ($i < 2 || ($i >= 4 && $i < 7)) {
                $DB->insert_record('course_completions', (object)[
                    'course' => $course->id, 'userid' => $user->id, 'timecompleted' => time(),
                ]);
            }
        }
        $generator->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $detail = report_service::get_course_detail($course->id, 'all', $cohort->id);
        $this->assertEquals(4, $detail->enrolledstudents);
        $this->assertEquals(50, $detail->completionrate);
        $table = report_service::get_student_activity_table($course->id, $cohort->id);
        $ids = array_column($table, 'userid');
        sort($ids);
        sort($members);
        $this->assertSame($members, $ids);
        $overview = report_service::get_course_overview(['courseid' => $course->id, 'cohortid' => $cohort->id], 0, 0);
        $this->assertEquals($detail->enrolledstudents, $overview[$course->id]->enrolledstudents);
        $funnel = report_service::get_module_completion_funnel($course->id, $cohort->id);
        $this->assertEquals(4, $funnel[0]['enrolled']);
        $this->assertSame([], report_service::get_top_students_by_grade($course->id, 20, $cohort->id));
        $this->assertSame([], report_service::get_grade_distribution($course->id, $cohort->id));
        $this->assertSame([], report_service::get_quiz_score_breakdown($course->id, $cohort->id));
        $this->assertSame([], report_service::get_submission_timeline($course->id, $cohort->id));
        $this->assertSame([], report_service::get_engagement_heatmap($course->id, $cohort->id));
        $this->assertEquals(0, report_service::get_course_trend($course->id, $cohort->id)['trend_active_curr']);
    }

    /**
     * Non-empty activity metrics distinguish cohort members from other students.
     */
    public function test_cohort_nonempty_activity_metrics(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        require_once($CFG->libdir . '/gradelib.php');
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => 1]);
        $cohort = $generator->create_cohort();
        $context = \context_course::instance($course->id);
        $assignment = $generator->create_module('assign', ['course' => $course->id]);
        $assign = new \assign(\context_module::instance($assignment->cmid), null, null);
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'grade' => 100, 'sumgrades' => 1]);
        $qgen = $generator->get_plugin_generator('core_question');
        $category = $qgen->create_question_category();
        $question = $qgen->create_question('shortanswer', null, ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);
        $page = $generator->create_module('page', ['course' => $course->id, 'completion' => COMPLETION_TRACKING_MANUAL]);
        $item = \grade_item::fetch_course_item($course->id);
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        get_log_manager(true);
        $eventtime = (int) floor(time() / DAYSECS) * DAYSECS - 2 * DAYSECS + 12 * HOURSECS;
        foreach ([true, false] as $member) {
            $user = $generator->create_user();
            $generator->enrol_user($user->id, $course->id, 'student');
            if ($member) {
                cohort_add_member($cohort->id, $user->id);
            }
            $item->update_final_grade($user->id, $member ? 70 : 90);
            $submission = $assign->get_user_submission($user->id, true);
            $submission->status = ASSIGN_SUBMISSION_STATUS_SUBMITTED;
            $submission->timemodified = $eventtime;
            $DB->update_record('assign_submission', $submission);
            $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $user->id);
            $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
            $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
            $attempt = quiz_create_attempt($quizobj, 1, false, $eventtime, false, $user->id);
            quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $eventtime);
            quiz_attempt_save_started($quizobj, $quba, $attempt);
            \mod_quiz\quiz_attempt::create($attempt->id)->process_finish($eventtime, false);
            $DB->insert_record('course_modules_completion', (object)[
                'coursemoduleid' => $page->cmid, 'userid' => $user->id,
                'completionstate' => COMPLETION_COMPLETE, 'timemodified' => $eventtime,
            ]);
            for ($i = 0; $i < 2; $i++) {
                \core\event\course_viewed::create(['context' => $context, 'userid' => $user->id])->trigger();
            }
            get_log_manager()->dispose();
            $DB->set_field(
                'logstore_standard_log',
                'timecreated',
                $eventtime,
                ['courseid' => $course->id, 'userid' => $user->id]
            );
            $lastlog = $DB->get_field_sql(
                'SELECT MAX(id) FROM {logstore_standard_log} WHERE courseid = ? AND userid = ?',
                [$course->id, $user->id]
            );
            $DB->set_field('logstore_standard_log', 'timecreated', $eventtime - 1, ['id' => $lastlog]);
        }
        // Exclude administrator activity generated during fixture setup.
        get_log_manager()->dispose();
        $DB->delete_records('logstore_standard_log', ['courseid' => $course->id, 'userid' => $USER->id]);
        $DB->insert_record('local_courseinsights_log_rollup', (object)[
            'courseid' => $course->id, 'logdate' => (int) floor($eventtime / DAYSECS), 'event_count' => 4,
        ]);
        foreach ([0 => 2, $cohort->id => 1] as $cohortid => $expected) {
            $grades = report_service::get_grade_distribution($course->id, $cohortid);
            $this->assertSame($expected, array_sum(array_column($grades, 'count')));
            $this->assertSame($expected, report_service::get_quiz_score_breakdown($course->id, $cohortid)[0]['attempts']);
            $timeline = report_service::get_submission_timeline($course->id, $cohortid);
            $this->assertSame($expected, array_sum(array_column($timeline, 'count')));
            $heat = report_service::get_engagement_heatmap($course->id, $cohortid);
            $count = 0;
            foreach ($heat as $week) {
                $count += array_sum(array_column($week['days'], 'count'));
            }
            $this->assertSame(2 * $expected, $count);
            $trend = report_service::get_course_trend($course->id, $cohortid);
            foreach (['trend_active_curr', 'trend_subs_curr', 'trend_quiz_curr'] as $key) {
                $this->assertSame($expected, $trend[$key], $key);
            }
            $this->assertCount($expected, report_service::get_top_students_by_grade($course->id, 20, $cohortid));
            $this->assertSame($expected, report_service::get_module_completion_funnel($course->id, $cohortid)[0]['completions']);
            $start = userdate($eventtime - DAYSECS, '%Y-%m-%d');
            $end = userdate($eventtime + DAYSECS, '%Y-%m-%d');
            $overview = report_service::get_course_overview(['courseid' => $course->id, 'cohortid' => $cohortid,
                'startdate' => $start, 'enddate' => $end], 0, 0)[$course->id];
            $detail = report_service::get_course_detail($course->id, 'all', $cohortid, $start, $end);
            foreach (['submittedassignments', 'quizattempts'] as $field) {
                $this->assertEquals($expected, $overview->$field, $field);
                $this->assertEquals($overview->$field, $detail->$field, $field);
            }
        }
    }

    /**
     * Enrolment status is independent of account status and deduplicates methods.
     */
    public function test_enrolment_status_population(): void {
        global $DB;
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
        foreach (['all' => 6, 'active' => 3, 'inactive' => 3] as $status => $expected) {
            $rows = report_service::get_course_overview([
                'courseid' => $course->id, 'studentstatus' => 'all', 'enrolmentstatus' => $status,
            ], 0, 0);
            $row = reset($rows);
            $this->assertEquals($expected, $row->enrolledstudents, $status);
            $this->assertEquals(['all' => 16.7, 'active' => 0, 'inactive' => 33.3][$status], $row->completionrate);
            $this->assertEquals($status === 'inactive' ? 0 : 3, $row->kpi_enrolments_active);
            $this->assertEquals($status === 'active' ? 0 : 3, $row->kpi_enrolments_inactive);
        }
        $kpis = report_service::get_site_kpis();
        $this->assertEquals(3, $kpis['kpi_enrolments_active']);
        $this->assertEquals(3, $kpis['kpi_enrolments_inactive']);
        $rows = report_service::get_course_overview([
            'courseid' => $course->id, 'studentstatus' => 'active', 'enrolmentstatus' => 'active',
        ], 0, 0);
        $this->assertEquals(3, reset($rows)->enrolledstudents);
    }

    /**
     * Insert a course-level grade_item row and return its id.
     *
     * @param int $courseid Course id.
     * @param float $grademax Maximum grade.
     * @return int Grade item id.
     */
    private function create_course_grade_item(int $courseid, float $grademax = 100.0): int {
        global $DB;
        return $DB->insert_record('grade_items', (object)[
            'courseid'       => $courseid,
            'itemtype'       => 'course',
            'itemname'       => 'Course total',
            'grademax'       => $grademax,
            'grademin'       => 0.0,
            'gradepass'      => 50.0,
            'sortorder'      => 1,
            'gradetype'      => 1,
            'display'        => 0,
            'hidden'         => 0,
            'locked'         => 0,
            'needsupdate'    => 0,
            'weightoverride' => 0,
            'timecreated'    => time(),
            'timemodified'   => time(),
        ]);
    }

    /**
     * Insert a grade_grades row for a student.
     *
     * @param int $itemid Grade item id.
     * @param int $userid Student id.
     * @param float $grade Final grade.
     * @param float $grademax Maximum grade.
     * @return void
     */
    private function set_grade(int $itemid, int $userid, float $grade, float $grademax = 100.0): void {
        global $DB;
        $DB->insert_record('grade_grades', (object)[
            'itemid'         => $itemid,
            'userid'         => $userid,
            'finalgrade'     => $grade,
            'rawgrade'       => $grade,
            'rawgrademax'    => $grademax,
            'rawgrademin'    => 0.0,
            'hidden'         => 0,
            'locked'         => 0,
            'exported'       => 0,
            'overridden'     => 0,
            'excluded'       => 0,
            'feedbackformat' => 0,
            'timecreated'    => time(),
            'timemodified'   => time(),
        ]);
    }

    /**
     * Returns empty array when course has no grade items.
     */
    public function test_get_top_students_by_grade_empty_no_grade_items(): void {
        $course = $this->getDataGenerator()->create_course();
        $result = \local_courseinsights\report_service::get_top_students_by_grade($course->id);
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    /**
     * Returns empty array when grade_item exists but no students have grades.
     */
    public function test_get_top_students_by_grade_empty_no_grades(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->create_course_grade_item($course->id);
        $result = \local_courseinsights\report_service::get_top_students_by_grade($course->id);
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    /**
     * Excludes users who have a grade but are not enrolled.
     */
    public function test_get_top_students_by_grade_excludes_unenrolled(): void {
        $course = $this->getDataGenerator()->create_course();
        $itemid = $this->create_course_grade_item($course->id);

        $user = $this->getDataGenerator()->create_user();
        // Give grade but do NOT enrol.
        $this->set_grade($itemid, $user->id, 95.0);

        $result = \local_courseinsights\report_service::get_top_students_by_grade($course->id);
        $this->assertEmpty($result, 'Unenrolled user with a grade must not appear in the leaderboard.');
    }

    /**
     * Returns enrolled students ranked by grade, highest first.
     */
    public function test_get_top_students_by_grade_ranked_highest_first(): void {
        $course  = $this->getDataGenerator()->create_course();
        $itemid  = $this->create_course_grade_item($course->id);
        $grades  = [70.0, 90.0, 80.0]; // Insert out of order deliberately.
        $students = [];

        foreach ($grades as $g) {
            $u = $this->getDataGenerator()->create_user();
            $this->getDataGenerator()->enrol_user($u->id, $course->id, 'student');
            $this->set_grade($itemid, $u->id, $g);
            $students[$g] = $u;
        }

        $result = \local_courseinsights\report_service::get_top_students_by_grade($course->id);
        $this->assertCount(3, $result);
        $this->assertEquals('90.00', $result[0]['finalgrade'], 'Highest grade should be rank 1.');
        $this->assertEquals('80.00', $result[1]['finalgrade']);
        $this->assertEquals('70.00', $result[2]['finalgrade']);
    }

    /**
     * Rank badges are gold / silver / bronze for top 3.
     */
    public function test_get_top_students_by_grade_rank_badges(): void {
        $course = $this->getDataGenerator()->create_course();
        $itemid = $this->create_course_grade_item($course->id);

        foreach ([90.0, 80.0, 70.0] as $g) {
            $u = $this->getDataGenerator()->create_user();
            $this->getDataGenerator()->enrol_user($u->id, $course->id, 'student');
            $this->set_grade($itemid, $u->id, $g);
        }

        $result = \local_courseinsights\report_service::get_top_students_by_grade($course->id);
        $this->assertEquals(1, $result[0]['rank']);
        $this->assertEquals('ci-rank--gold', $result[0]['rankbadgeclass']);
        $this->assertEquals('ci-rank--silver', $result[1]['rankbadgeclass']);
        $this->assertEquals('ci-rank--bronze', $result[2]['rankbadgeclass']);
    }

    /**
     * Respects the $limit parameter.
     */
    public function test_get_top_students_by_grade_respects_limit(): void {
        $course = $this->getDataGenerator()->create_course();
        $itemid = $this->create_course_grade_item($course->id);

        for ($i = 1; $i <= 5; $i++) {
            $u = $this->getDataGenerator()->create_user();
            $this->getDataGenerator()->enrol_user($u->id, $course->id, 'student');
            $this->set_grade($itemid, $u->id, (float)($i * 10));
        }

        $result = \local_courseinsights\report_service::get_top_students_by_grade($course->id, 3);
        $this->assertCount(3, $result, 'Limit parameter must be respected.');
    }

    /**
     * De-duplicates students with multiple enrolment records (manual + self-enrol).
     */
    public function test_get_top_students_by_grade_no_duplicates_multi_enrol(): void {
        global $DB;

        $course  = $this->getDataGenerator()->create_course();
        $itemid  = $this->create_course_grade_item($course->id);
        $student = $this->getDataGenerator()->create_user();

        // Enrol via manual method.
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student', 'manual');

        // Add a second active enrol record (simulates self-enrol alongside manual).
        $enrolid2 = $DB->insert_record('enrol', (object)[
            'courseid'  => $course->id,
            'enrol'     => 'self',
            'status'    => 0,
            'roleid'    => 5,
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);
        $DB->insert_record('user_enrolments', (object)[
            'enrolid'      => $enrolid2,
            'userid'       => $student->id,
            'status'       => 0,
            'timecreated'  => time(),
            'timemodified' => time(),
        ]);

        $this->set_grade($itemid, $student->id, 85.0);

        $result = \local_courseinsights\report_service::get_top_students_by_grade($course->id);
        $this->assertCount(1, $result, 'Student enrolled twice must appear only once in the leaderboard.');
    }

    /**
     * Score percentage calculation is correct.
     */
    public function test_get_top_students_by_grade_pct_calculation(): void {
        $course = $this->getDataGenerator()->create_course();
        $itemid = $this->create_course_grade_item($course->id, 200.0);

        $u = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($u->id, $course->id, 'student');
        $this->set_grade($itemid, $u->id, 150.0, 200.0);

        $result = \local_courseinsights\report_service::get_top_students_by_grade($course->id);
        $this->assertCount(1, $result);
        $this->assertEquals('75.0', $result[0]['pct'], 'Score percentage should be 150/200 = 75%.');
        $this->assertEquals(75, $result[0]['widthpct']);
    }

    /**
     * Returns empty array for a course with no activities.
     */
    public function test_get_module_completion_funnel_empty_no_activities(): void {
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $result = \local_courseinsights\report_service::get_module_completion_funnel($course->id);
        $this->assertIsArray($result);
        $this->assertEmpty($result);
    }

    /**
     * Returns only activities that have completion tracking enabled.
     */
    public function test_get_module_completion_funnel_only_tracked_activities(): void {
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');

        // Activity WITH completion tracking.
        $this->getDataGenerator()->create_module('page', [
            'course'     => $course->id,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        // Activity WITHOUT completion tracking.
        $this->getDataGenerator()->create_module('page', [
            'course'     => $course->id,
            'completion' => COMPLETION_TRACKING_NONE,
        ]);

        $result = \local_courseinsights\report_service::get_module_completion_funnel($course->id);
        $this->assertCount(1, $result, 'Only the activity with completion tracking should appear.');
    }

    /**
     * CSV rows protect text cells including course and teacher names.
     */
    public function test_csv_safe_row_protects_text(): void {
        $this->assertSame(
            ["'=Course", "'=Teacher", "'+Student", "'-Name", "'@Name", 12],
            \local_courseinsights\report_service::csv_safe_row(['=Course', '=Teacher', '+Student', '-Name', '@Name', 12])
        );
    }

    /**
     * Returns an array (even when empty) — guards against SQL errors.
     */
    public function test_get_top_courses_by_completion_returns_array(): void {
        $result = \local_courseinsights\report_service::get_top_courses_by_completion(10);
        $this->assertIsArray($result);
    }

    /**
     * Respects the limit parameter.
     */
    public function test_get_top_courses_by_completion_respects_limit(): void {
        for ($i = 0; $i < 5; $i++) {
            $this->getDataGenerator()->create_course();
        }
        $result = \local_courseinsights\report_service::get_top_courses_by_completion(3);
        $this->assertLessThanOrEqual(3, count($result));
    }

    /**
     * KPI tiles are built once for index.php and the AJAX fragment; a delta against an empty
     * comparison period is dropped instead of being shown as "No change".
     *
     * @covers \local_courseinsights\report_service::build_kpi_tiles
     */
    public function test_build_kpi_tiles_shared_and_drops_empty_comparison(): void {
        $stats = [
            'statcourses' => 3, 'statenrolled' => 12, 'statsubmissions' => 40, 'statattempts' => 7,
            'showstatsubmissions' => true, 'showstatattempts' => true,
        ];
        $withdata = ['hasdelta' => true, 'comparevalue' => 10, 'comparetext' => 'vs previous 10',
            'pct' => 300, 'isup' => true, 'isdown' => false, 'isneutral' => false];
        $nodata = ['hasdelta' => false, 'comparevalue' => 0, 'comparetext' => 'vs previous 0',
            'pct' => 0, 'isup' => false, 'isdown' => false, 'isneutral' => true];

        $tiles = report_service::build_kpi_tiles(25, $stats, $withdata, $nodata);
        $this->assertCount(4, $tiles);
        $this->assertSame('25', $tiles[0]['value']);
        $this->assertSame('primary', $tiles[0]['variant']);
        $this->assertSame('12', $tiles[1]['value']);
        $this->assertSame('40', $tiles[2]['value']);
        $this->assertSame('vs previous 10', $tiles[2]['delta']['text']);
        $this->assertTrue($tiles[2]['delta']['isup']);
        $this->assertSame('7', $tiles[3]['value']);
        $this->assertNull($tiles[3]['delta'], 'A comparison period with 0 attempts must not claim "No change".');

        // The fragment path passes no deltas and only the tiles allowed by the activity type.
        $stats['showstatattempts'] = false;
        $tiles = report_service::build_kpi_tiles(25, $stats);
        $this->assertCount(3, $tiles);
        $this->assertNull($tiles[2]['delta']);
    }

    /**
     * Singular/plural teacher label follows the number of teachers, not a comma in a name.
     *
     * @covers \local_courseinsights\report_service::build_course_cards
     */
    public function test_course_card_teacher_label_uses_count_not_comma(): void {
        set_config('fullnamedisplay', 'lastname, firstname');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user(['firstname' => 'Ana', 'lastname' => 'Popescu']);
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setAdminUser();

        $records = report_service::get_course_overview([
            'courseid' => $course->id, 'categoryid' => 0, 'cohortid' => 0, 'activitytype' => 'all',
            'startdate' => '', 'enddate' => '', 'sort' => 'fullname', 'dir' => 'ASC', 'usecache' => 0,
        ], 0);
        $this->assertNotEmpty($records);
        $record = reset($records);
        $this->assertSame(1, $record->teachercount);
        $this->assertStringContainsString(',', (string) $record->teachers);

        $cards = report_service::build_course_cards(array_values($records), 'all');
        $this->assertStringStartsWith(
            get_string('card_subtitle_teacher', 'local_courseinsights', ''),
            $cards[0]['teacherline']
        );
        $this->assertStringNotContainsString(
            rtrim(get_string('card_subtitle_teachers', 'local_courseinsights', '')),
            $cards[0]['teacherline']
        );
    }
}
