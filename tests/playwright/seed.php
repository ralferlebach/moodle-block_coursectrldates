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

/**
 * CLI seed for the block_coursectrldates Playwright user stories.
 *
 * Creates two courses with the Course dates block: one with upcoming dates and the
 * Scheduling Assistant switched off, one freshly set up (the assistant is offered), plus a
 * teacher. Prints shell "export" lines. Disposable test sites only.
 *
 * @package    block_coursectrldates
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
// Moodle 5.1+ keeps plugins below public/, where public/config.php is the entry point.
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/testing/generator/lib.php');

// The output is sourced by a shell: no debugging output, and no welcome emails to fake addresses.
$CFG->debug = 0;
$CFG->debugdisplay = 0;
$CFG->debugdeveloper = false;
$CFG->noemailever = true;

$gen = new testing_data_generator();
$suffix = substr(md5(uniqid('', true)), 0, 6);
$password = 'Test-' . $suffix . '!1';
$teacher = $gen->create_user(['username' => 'cdteacher' . $suffix, 'password' => $password, 'firstname' => 'Tina',
    'lastname' => 'Teacher']);

/**
 * Add the Course dates block to a course.
 *
 * @param stdClass $course Course.
 * @param bool $showhelp Whether the Scheduling Assistant may be offered.
 */
function seed_add_block(stdClass $course, bool $showhelp): void {
    global $DB;
    $config = (object) ['show_help' => $showhelp ? '1' : '0'];
    $DB->insert_record('block_instances', (object) [
        'blockname' => 'coursectrldates',
        'parentcontextid' => context_course::instance($course->id)->id,
        'showinsubcontexts' => 0,
        'pagetypepattern' => 'course-view-*',
        'subpagepattern' => null,
        'defaultregion' => 'side-pre',
        'defaultweight' => 0,
        'configdata' => base64_encode(serialize($config)),
        'timecreated' => time(),
        'timemodified' => time(),
    ]);
}

$dated = $gen->create_course(['fullname' => 'Dated course ' . $suffix, 'shortname' => 'CDPW' . $suffix,
    'startdate' => time() - 30 * DAYSECS]);
$gen->enrol_user($teacher->id, $dated->id, 'editingteacher');
$gen->create_module('assign', ['course' => $dated->id, 'name' => 'Essay due soon', 'duedate' => time() + 3 * DAYSECS,
    'allowsubmissionsfromdate' => time() - DAYSECS]);
$gen->create_module('quiz', ['course' => $dated->id, 'timeclose' => time() + 4 * DAYSECS,
    'name' => 'Quiz closing soon with a name that is much longer than the block is wide']);
seed_add_block($dated, false);
// Assistants teach but do not edit: names and activities, no settings and no shift actions.
$assistant = $gen->create_user(['username' => 'cdassistant' . $suffix, 'password' => $password, 'firstname' => 'Alex',
    'lastname' => 'Assistant']);
$gen->enrol_user($assistant->id, $dated->id, 'teacher');
rebuild_course_cache((int) $dated->id, true);

$fresh = $gen->create_course(['fullname' => 'New course ' . $suffix, 'shortname' => 'CDNW' . $suffix]);
$gen->enrol_user($teacher->id, $fresh->id, 'editingteacher');
$student = $gen->create_user(['username' => 'cdstudent' . $suffix, 'password' => $password, 'firstname' => 'Sam',
    'lastname' => 'Student']);
$gen->enrol_user($student->id, $fresh->id, 'student');
seed_add_block($fresh, true);
rebuild_course_cache((int) $fresh->id, true);

// A second new course for the story that really turns the assistant off.
$off = $gen->create_course(['fullname' => 'Second new course ' . $suffix, 'shortname' => 'CDOF' . $suffix]);
$gen->enrol_user($teacher->id, $off->id, 'editingteacher');
seed_add_block($off, true);
rebuild_course_cache((int) $off->id, true);

// Two blocks on one page, one with the assistant (possible with a site-wide instance).
$twin = $gen->create_course(['fullname' => 'Course with two blocks ' . $suffix, 'shortname' => 'CDTW' . $suffix]);
$gen->enrol_user($teacher->id, $twin->id, 'editingteacher');
$gen->create_module('assign', ['course' => $twin->id, 'name' => 'Twin essay', 'duedate' => time() + 2 * DAYSECS]);
seed_add_block($twin, true);
seed_add_block($twin, false);
rebuild_course_cache((int) $twin->id, true);

// Stories in the Classic theme choose it by URL.
set_config('allowthemechangeonurl', 1);

// Stable screens: no user tours over the page, and the block drawer open for the teacher.
$DB->set_field('tool_usertours_tours', 'enabled', 0);
set_user_preference('drawer-open-block', 1, $teacher);
set_user_preference('drawer-open-block', 1, $student);
set_user_preference('drawer-open-block', 1, $assistant);
cache_helper::purge_by_definition('tool_usertours', 'tourdata');

$themes = core_component::get_plugin_list('theme');
$exports = [
    // Classic is part of Moodle up to 5.2.
    'COURSECTRL_THEMES' => implode(',', array_intersect(['boost', 'classic'], array_keys($themes))),
    'COURSECTRL_BASE_URL' => $CFG->wwwroot,
    'COURSECTRLDATES_COURSEID' => (string) $dated->id,
    'COURSECTRLDATES_NEWCOURSEID' => (string) $fresh->id,
    'COURSECTRLDATES_OFFCOURSEID' => (string) $off->id,
    'COURSECTRLDATES_TWINCOURSEID' => (string) $twin->id,
    'COURSECTRLDATES_ASSISTANT' => $assistant->username,
    'COURSECTRL_TEACHER' => $teacher->username,
    'COURSECTRLDATES_STUDENT' => $student->username,
    'COURSECTRL_PASSWORD' => $password,
];
foreach ($exports as $name => $value) {
    echo 'export ' . $name . "='" . str_replace("'", "'\\''", $value) . "'\n";
}
