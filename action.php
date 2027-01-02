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
 * Action endpoint for block_coursectrldates.
 *
 * Handles the reset_help action triggered from the block configuration form.
 * All AJAX-style splash actions (dismiss_help, disable_help) are handled by
 * the external service block_coursectrldates_block_action instead.
 *
 * @package    block_coursectrldates
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

// Globals set up by config.php, declared for static analysis.
global $USER;

$instanceid = required_param('instanceid', PARAM_INT);
$courseid   = required_param('courseid', PARAM_INT);

require_sesskey();

$blockcontext = block_coursectrldates\local\block_instance::require_context($instanceid, $courseid);

$course = get_course($courseid);
require_login($course, false, null, false, true);
require_capability('block/coursectrldates:addinstance', $blockcontext);

// Re-enable show_help in block configdata and set force-show preference.
block_coursectrldates\local\block_instance::set_show_help($instanceid, true);
$state = new block_coursectrldates\local\splash_state($instanceid, $USER->id);
$state->reset();
$state->force();

$redirectparam = optional_param('returnurl', '', PARAM_LOCALURL);
$returnurl = $redirectparam
    ? new moodle_url($redirectparam)
    : new moodle_url('/course/view.php', ['id' => $courseid]);
redirect($returnurl);
