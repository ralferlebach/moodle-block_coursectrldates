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

namespace block_coursectrldates\local;

/**
 * One instance of this block in a course: the only way requests reach its configuration.
 *
 * @package    block_coursectrldates
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class block_instance {
    /**
     * Context of an instance named in a request.
     *
     * Object binding (#15): the instance must exist, be a CourseCtrl Dates block and sit directly on
     * this course's page. Any other block of the same course, which the caller may well be allowed to
     * see or edit, is refused before anything is read or written.
     *
     * @param int $instanceid Block instance id.
     * @param int $courseid Course id.
     * @return \context_block
     */
    public static function require_context(int $instanceid, int $courseid): \context_block {
        global $DB;
        $instance = $DB->get_record('block_instances', ['id' => $instanceid], 'id, blockname, parentcontextid', IGNORE_MISSING);
        if (!$instance || $instance->blockname !== 'coursectrldates') {
            throw new \moodle_exception('invalidblockinstance', 'error', '', 'coursectrldates');
        }
        $context = \context_block::instance($instanceid, MUST_EXIST);
        $coursecontext = $context->get_course_context(false);
        if (
            !$coursecontext
            || (int) $coursecontext->instanceid !== $courseid
            || (int) $instance->parentcontextid !== (int) $coursecontext->id
        ) {
            throw new \moodle_exception('invalidcourseid');
        }
        return $context;
    }

    /**
     * Switch the assistant on or off for everybody in the course.
     *
     * Writes directly to block_instances.configdata so the change takes effect on the next page load
     * without requiring a form submission.
     *
     * @param int $instanceid Block instance id, already checked by require_context().
     * @param bool $enable True to enable the assistant.
     */
    public static function set_show_help(int $instanceid, bool $enable): void {
        global $DB;
        $where = ['id' => $instanceid, 'blockname' => 'coursectrldates'];
        $configdata = $DB->get_field('block_instances', 'configdata', $where, MUST_EXIST);
        // phpcs:disable moodle.PHP.ForbiddenFunctions.Found -- Block configdata is written by Moodle, not user input.
        $config = !empty($configdata)
            ? unserialize(base64_decode($configdata), ['allowed_classes' => [\stdClass::class]])
            : null;
        // phpcs:enable moodle.PHP.ForbiddenFunctions.Found
        if (!is_object($config)) {
            $config = new \stdClass();
        }
        $config->show_help = $enable ? '1' : '0';
        $DB->set_field('block_instances', 'configdata', base64_encode(serialize($config)), $where);
    }
}
