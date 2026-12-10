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
 * PHPUnit tests for the block_action external service.
 *
 * @package    block_coursectrldates
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_coursectrldates\external;

use advanced_testcase;
use block_coursectrldates\local\splash_state;

#[\PHPUnit\Framework\Attributes\CoversClass(\block_coursectrldates\external\block_action::class)]
/**
 * Tests for block_action.
 *
 * @covers \block_coursectrldates\external\block_action
 */
final class block_action_test extends advanced_testcase {
    /**
     * Create a course with an editing teacher and a coursectrldates block instance.
     *
     * @param \stdClass|null $config Optional block configuration to store.
     * @return array{course: \stdClass, user: \stdClass, instanceid: int}
     */
    private function create_fixture(?\stdClass $config = null): array {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $record = [
            'blockname' => 'coursectrldates',
            'parentcontextid' => \context_course::instance($course->id)->id,
            'showinsubcontexts' => 0,
            'pagetypepattern' => 'course-view-*',
            'defaultregion' => 'side-pre',
            'defaultweight' => 0,
            'configdata' => $config ? base64_encode(serialize($config)) : '',
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $instanceid = (int) $DB->insert_record('block_instances', (object) $record);
        \context_block::instance($instanceid);
        return ['course' => $course, 'user' => $user, 'instanceid' => $instanceid];
    }

    /**
     * Read and decode the configdata of a block instance.
     *
     * @param int $instanceid Block instance id.
     * @return \stdClass
     */
    private function read_config(int $instanceid): \stdClass {
        global $DB;
        $raw = $DB->get_field('block_instances', 'configdata', ['id' => $instanceid]);
        // phpcs:disable moodle.PHP.ForbiddenFunctions.Found -- Test reads back Moodle-written configdata.
        $config = unserialize(base64_decode($raw), ['allowed_classes' => [\stdClass::class]]);
        // phpcs:enable moodle.PHP.ForbiddenFunctions.Found
        $this->assertInstanceOf(\stdClass::class, $config);
        return $config;
    }

    /**
     * Snapshot of everything a block action could write: every block instance and every user preference.
     *
     * @return array
     */
    private function state(): array {
        global $DB;
        return [
            'blocks' => $DB->get_records('block_instances', null, 'id', 'id, blockname, parentcontextid, configdata, timemodified'),
            'preferences' => $DB->get_records('user_preferences', null, 'id', 'id, userid, name, value'),
        ];
    }

    /**
     * Run a block action that must be refused and assert that nothing changed (Dates #15, AK4).
     *
     * @param int $instanceid Block instance id passed to the service.
     * @param int $courseid Course id passed to the service.
     * @param string $action Action.
     * @param string $exception Expected exception class.
     * @param string|null $errorcode Expected error code, if any.
     */
    private function assert_refused_unchanged(
        int $instanceid,
        int $courseid,
        string $action,
        string $exception,
        ?string $errorcode = null
    ): void {
        $before = $this->state();
        try {
            block_action::execute($instanceid, $courseid, $action);
            $this->fail("The action '$action' must be refused");
        } catch (\moodle_exception $e) {
            $this->assertInstanceOf($exception, $e);
            if ($errorcode !== null) {
                $this->assertSame($errorcode, $e->errorcode);
            }
        }
        $this->assertEquals($before, $this->state(), 'A refused block action must not write anything');
    }

    /**
     * Disabling the help keeps existing settings and stores show_help = 0.
     */
    public function test_disable_help_updates_existing_config(): void {
        $this->resetAfterTest();
        $config = (object) ['show_help' => '1', 'list_weeks' => 6];
        $fixture = $this->create_fixture($config);
        $this->setUser($fixture['user']);

        $result = block_action::execute($fixture['instanceid'], (int) $fixture['course']->id, 'disable_help');

        $this->assertTrue($result);
        $stored = $this->read_config($fixture['instanceid']);
        $this->assertSame('0', $stored->show_help);
        $this->assertSame(6, $stored->list_weeks);
        $state = new splash_state($fixture['instanceid'], (int) $fixture['user']->id);
        $this->assertTrue($state->is_dismissed());
    }

    /**
     * Disabling the help works when the instance has no configuration yet.
     */
    public function test_disable_help_without_existing_config(): void {
        $this->resetAfterTest();
        $fixture = $this->create_fixture();
        $this->setUser($fixture['user']);

        block_action::execute($fixture['instanceid'], (int) $fixture['course']->id, 'disable_help');

        $this->assertSame('0', $this->read_config($fixture['instanceid'])->show_help);
    }

    /**
     * Dismissing the help only stores a user preference.
     */
    public function test_dismiss_help_sets_preference_only(): void {
        global $DB;
        $this->resetAfterTest();
        $fixture = $this->create_fixture();
        $this->setUser($fixture['user']);

        block_action::execute($fixture['instanceid'], (int) $fixture['course']->id, 'dismiss_help');

        $state = new splash_state($fixture['instanceid'], (int) $fixture['user']->id);
        $this->assertTrue($state->is_dismissed());
        $this->assertSame('', $DB->get_field('block_instances', 'configdata', ['id' => $fixture['instanceid']]));
    }

    /**
     * A course id that does not own the block instance is rejected.
     */
    public function test_rejects_foreign_course(): void {
        $this->resetAfterTest();
        $fixture = $this->create_fixture();
        $other = $this->getDataGenerator()->create_course();
        $this->setUser($fixture['user']);
        foreach (['dismiss_help', 'disable_help'] as $action) {
            $this->assert_refused_unchanged(
                $fixture['instanceid'],
                (int) $other->id,
                $action,
                \moodle_exception::class,
                'invalidcourseid'
            );
        }
    }

    /**
     * Unknown actions are rejected.
     */
    public function test_rejects_unknown_action(): void {
        $this->resetAfterTest();
        $fixture = $this->create_fixture();
        $this->setUser($fixture['user']);
        $this->assert_refused_unchanged(
            $fixture['instanceid'],
            (int) $fixture['course']->id,
            'explode',
            \moodle_exception::class,
            'invalidaction'
        );
    }

    /**
     * Another block type in the same course is refused; its configuration stays untouched (#15).
     *
     * @dataProvider action_provider
     * @param string $action Action.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('action_provider')]
    public function test_rejects_other_block_type_in_same_course(string $action): void {
        global $DB;
        $this->resetAfterTest();
        $fixture = $this->create_fixture();
        $coursecontext = \context_course::instance($fixture['course']->id);
        $foreignconfig = (object) ['title' => 'Keep me', 'show_help' => '1'];
        $foreignid = (int) $DB->insert_record('block_instances', (object) [
            'blockname' => 'html',
            'parentcontextid' => $coursecontext->id,
            'showinsubcontexts' => 0,
            'pagetypepattern' => 'course-view-*',
            'defaultregion' => 'side-pre',
            'defaultweight' => 0,
            'configdata' => base64_encode(serialize($foreignconfig)),
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        \context_block::instance($foreignid);
        $before = $DB->get_field('block_instances', 'configdata', ['id' => $foreignid]);
        $this->setUser($fixture['user']);

        $this->assert_refused_unchanged(
            $foreignid,
            (int) $fixture['course']->id,
            $action,
            \moodle_exception::class,
            'invalidblockinstance'
        );
        $this->assertSame($before, $DB->get_field('block_instances', 'configdata', ['id' => $foreignid]));
        $this->assertNull(get_user_preferences(
            \block_coursectrldates\local\splash_state::PREF_PREFIX . $foreignid,
            null,
            (int) $fixture['user']->id
        ));
    }

    /**
     * A non-existent instance id is refused without side effects.
     */
    public function test_rejects_missing_instance(): void {
        $this->resetAfterTest();
        $fixture = $this->create_fixture();
        $this->setUser($fixture['user']);
        foreach (['dismiss_help', 'disable_help'] as $action) {
            $this->assert_refused_unchanged(
                999999,
                (int) $fixture['course']->id,
                $action,
                \moodle_exception::class,
                'invalidblockinstance'
            );
        }
    }

    /**
     * A CourseCtrl Dates block placed in a sub-context of the course (not on the course page) is refused.
     */
    public function test_rejects_instance_outside_the_course_page(): void {
        global $DB;
        $this->resetAfterTest();
        $fixture = $this->create_fixture();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $fixture['course']->id]);
        $modcontext = \context_module::instance((int) $page->cmid);
        $nestedid = (int) $DB->insert_record('block_instances', (object) [
            'blockname' => 'coursectrldates',
            'parentcontextid' => $modcontext->id,
            'showinsubcontexts' => 0,
            'pagetypepattern' => 'mod-page-*',
            'defaultregion' => 'side-pre',
            'defaultweight' => 0,
            'configdata' => '',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        \context_block::instance($nestedid);
        $this->setUser($fixture['user']);
        foreach (['dismiss_help', 'disable_help'] as $action) {
            $this->assert_refused_unchanged(
                $nestedid,
                (int) $fixture['course']->id,
                $action,
                \moodle_exception::class,
                'invalidcourseid'
            );
        }
    }

    /**
     * API contract through the registered web service with a real block context (Dates #15, DoD3).
     *
     * Goes through external_api::call_external_function(), i.e. db/services.php, parameter
     * validation and the AJAX-style error envelope.
     */
    public function test_api_contract_through_service_registry(): void {
        global $DB;
        $this->resetAfterTest();
        $fixture = $this->create_fixture((object) ['show_help' => 1, 'list_count' => 7]);
        $this->setUser($fixture['user']);
        $courseid = (int) $fixture['course']->id;

        $info = \core_external\external_api::external_function_info('block_coursectrldates_block_action');
        $this->assertSame('write', $info->type);
        $this->assertTrue((bool) $info->allowed_from_ajax);
        $this->assertTrue((bool) $info->loginrequired);

        // AJAX calls need the session key.
        $nokey = \core_external\external_api::call_external_function(
            'block_coursectrldates_block_action',
            ['instanceid' => $fixture['instanceid'], 'courseid' => $courseid, 'action' => 'disable_help'],
            true
        );
        $this->assertTrue($nokey['error']);
        $this->assertSame(1, (int) $this->read_config($fixture['instanceid'])->show_help);
        $_POST['sesskey'] = sesskey();

        $ok = \core_external\external_api::call_external_function(
            'block_coursectrldates_block_action',
            ['instanceid' => $fixture['instanceid'], 'courseid' => $courseid, 'action' => 'disable_help'],
            true
        );
        $this->assertFalse($ok['error'], json_encode($ok));
        $this->assertTrue($ok['data']);
        $config = $this->read_config($fixture['instanceid']);
        $this->assertSame(0, (int) $config->show_help);
        $this->assertSame(7, (int) $config->list_count);

        // Another block type in the same course: refused through the same entry point.
        $html = $this->getDataGenerator()->create_block('html', ['parentcontextid' => \context_course::instance($courseid)->id]);
        $before = $DB->get_field('block_instances', 'configdata', ['id' => $html->id]);
        $refused = \core_external\external_api::call_external_function(
            'block_coursectrldates_block_action',
            ['instanceid' => (int) $html->id, 'courseid' => $courseid, 'action' => 'disable_help'],
            true
        );
        $this->assertTrue($refused['error']);
        $this->assertSame('invalidblockinstance', $refused['exception']->errorcode);
        $this->assertSame($before, $DB->get_field('block_instances', 'configdata', ['id' => $html->id]));

        // Malformed parameters are rejected by the declared parameter types.
        $bad = \core_external\external_api::call_external_function(
            'block_coursectrldates_block_action',
            ['instanceid' => 'x', 'courseid' => $courseid, 'action' => 'disable_help'],
            true
        );
        $this->assertTrue($bad['error']);
    }

    /**
     * A non-editing teacher may dismiss the assistant for themselves but not disable it.
     */
    public function test_non_editing_teacher_cannot_disable(): void {
        $this->resetAfterTest();
        $fixture = $this->create_fixture();
        $teacher = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'teacher');
        $this->setUser($teacher);
        $this->assertTrue(block_action::execute($fixture['instanceid'], (int) $fixture['course']->id, 'dismiss_help'));
        $this->assert_refused_unchanged(
            $fixture['instanceid'],
            (int) $fixture['course']->id,
            'disable_help',
            \required_capability_exception::class
        );
    }

    /**
     * A student cannot use the block actions at all.
     *
     * @dataProvider action_provider
     * @param string $action Action.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('action_provider')]
    public function test_student_cannot_act(string $action): void {
        $this->resetAfterTest();
        $fixture = $this->create_fixture();
        $student = $this->getDataGenerator()->create_and_enrol($fixture['course'], 'student');
        $this->setUser($student);
        $this->assert_refused_unchanged(
            $fixture['instanceid'],
            (int) $fixture['course']->id,
            $action,
            \required_capability_exception::class
        );
    }

    /**
     * Both actions.
     *
     * @return array
     */
    public static function action_provider(): array {
        return ['dismiss' => ['dismiss_help'], 'disable' => ['disable_help']];
    }
}
