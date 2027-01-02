<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace block_coursectrldates;

use block_coursectrldates\local\block_instance;
use block_coursectrldates\local\splash_state;

#[\PHPUnit\Framework\Attributes\CoversClass(\block_coursectrldates\local\block_instance::class)]
/**
 * Requests reach the configuration of this block only, never that of another one.
 *
 * @package    block_coursectrldates
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \block_coursectrldates\local\block_instance
 */
final class block_instance_test extends \advanced_testcase {
    /**
     * Put a block on a page.
     *
     * @param \context $parent Context of the page.
     * @param string $name Block name.
     * @return int Block instance id.
     */
    private function add_block(\context $parent, string $name = 'coursectrldates'): int {
        global $DB;
        $id = (int) $DB->insert_record('block_instances', (object) ['blockname' => $name, 'parentcontextid' => $parent->id,
            'showinsubcontexts' => 0, 'pagetypepattern' => '*', 'defaultregion' => 'side-pre', 'defaultweight' => 0,
            'configdata' => base64_encode(serialize((object) ['title' => 'Kept'])), 'timecreated' => 1, 'timemodified' => 1]);
        \context_block::instance($id);
        return $id;
    }

    /**
     * The block of the course is accepted; everything else is refused.
     */
    public function test_only_this_block_of_this_course(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        [$course, $other] = [$generator->create_course(), $generator->create_course()];
        $context = \context_course::instance($course->id);
        $id = $this->add_block($context);
        $this->assertSame(\context_block::instance($id)->id, block_instance::require_context($id, (int) $course->id)->id);
        $module = \context_module::instance($generator->create_module('page', ['course' => $course->id])->cmid);
        $refused = [
            'another block of the same course' => [$this->add_block($context, 'html'), (int) $course->id, 'invalidblockinstance'],
            'the block of another course' => [$id, (int) $other->id, 'invalidcourseid'],
            'the block on the page of an activity' => [$this->add_block($module), (int) $course->id, 'invalidcourseid'],
            'the block outside of courses' => [$this->add_block(\context_system::instance()), (int) $course->id, 'invalidcourseid'],
            'no block' => [-1, (int) $course->id, 'invalidblockinstance'],
        ];
        foreach ($refused as $name => [$instanceid, $courseid, $code]) {
            try {
                block_instance::require_context($instanceid, $courseid);
                $this->fail($name . ' was accepted.');
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode, $name);
            }
        }
    }

    /**
     * The switch changes one value of this block, and never the configuration of another block.
     */
    public function test_switch_changes_only_this_block(): void {
        global $DB;
        $this->resetAfterTest();
        $context = \context_course::instance($this->getDataGenerator()->create_course()->id);
        [$id, $html] = [$this->add_block($context), $this->add_block($context, 'html')];
        $read = function (int $id): array {
            global $DB;
            // phpcs:disable moodle.PHP.ForbiddenFunctions.Found -- Test reads back configdata it wrote.
            return (array) unserialize(
                base64_decode($DB->get_field('block_instances', 'configdata', ['id' => $id])),
                ['allowed_classes' => [\stdClass::class]]
            );
            // phpcs:enable moodle.PHP.ForbiddenFunctions.Found
        };
        block_instance::set_show_help($id, false);
        $this->assertSame(['title' => 'Kept', 'show_help' => '0'], $read($id));
        block_instance::set_show_help($id, true);
        $this->assertSame(['title' => 'Kept', 'show_help' => '1'], $read($id));
        $before = $DB->get_field('block_instances', 'configdata', ['id' => $html]);
        try {
            block_instance::set_show_help($html, true);
            $this->fail('Another block was accepted.');
        } catch (\dml_missing_record_exception $e) {
            $this->assertSame($before, $DB->get_field('block_instances', 'configdata', ['id' => $html]));
        }
    }

    /**
     * Deleting a block takes the preferences about it along, and only those.
     */
    public function test_deleted_block_takes_its_preferences(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \context_course::instance($this->getDataGenerator()->create_course()->id);
        $user = $this->getDataGenerator()->create_user();
        [$deleted, $kept] = [$this->add_block($context), $this->add_block($context)];
        foreach ([$deleted, $kept] as $instanceid) {
            $state = new splash_state($instanceid, (int) $user->id);
            $state->dismiss();
            $state->force();
        }
        blocks_delete_instance($DB->get_record('block_instances', ['id' => $deleted]));
        $where = 'userid = ? AND name LIKE ?';
        $names = $DB->get_fieldset_select('user_preferences', 'name', $where, [$user->id, 'block_coursectrldates%']);
        sort($names);
        $this->assertSame([splash_state::FORCE_PREFIX . $kept, splash_state::PREF_PREFIX . $kept], $names);
    }
}
