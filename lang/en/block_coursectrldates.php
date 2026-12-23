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
 * English language strings for block_coursectrldates.
 *
 * @package    block_coursectrldates
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['action_error_generic'] = 'The change could not be saved. Nothing was changed; please try again.';
$string['action_error_network'] = 'There is no connection to the server. Nothing was changed; check your connection and try again.';
$string['action_error_permission'] = 'You are not allowed to make this change, or your session has expired. Reload the page and try again.';
$string['action_error_timeout'] = 'The server did not answer in time. The change may not have been saved; please try again.';
$string['block_unavailable'] = 'The course dates cannot be shown right now. The course itself is not affected; please reload the page later.';
$string['calendar_day'] = '{$a->date}: {$a->count} dates';
$string['calendar_day_one'] = '{$a->date}: 1 date';
$string['calendar_unavailable'] = 'The calendar cannot be shown right now. The dates below are complete.';
$string['config_calendar_header'] = 'Calendar';
$string['config_calendar_weeks'] = 'Number of weeks';
$string['config_events_header'] = 'Event list';
$string['config_help_header'] = 'Scheduling Assistant';
$string['config_help_trigger_new'] = 'Course newly created or imported';
$string['config_help_trigger_reset'] = 'Course was reset';
$string['config_help_trigger_timedeps'] = 'Activities with time constraints imported';
$string['config_help_window_weeks'] = 'Time window (weeks)';
$string['config_list_count'] = 'Number of events';
$string['config_list_mode'] = 'Display mode';
$string['config_list_weeks'] = 'Time window (weeks)';
$string['config_mode_count'] = 'Fixed number of events';
$string['config_mode_timewindow'] = 'Time window';
$string['config_reset_help'] = 'Show Scheduling Assistant now';
$string['config_show_calendar'] = 'Show calendar';
$string['config_show_help'] = 'Enable Scheduling Assistant';
$string['coursectrldates:addinstance'] = 'Add Course Dates block';
$string['coursectrldates:myaddinstance'] = 'Add Course Dates block to Dashboard';
$string['coursectrldates:view'] = 'View course date overview';
$string['disable_confirm'] = 'The Scheduling Assistant is turned off in this block for all teachers of the course. You can turn it on again at any time in the block settings with "Enable Scheduling Assistant".';
$string['disable_confirm_title'] = 'Switch off the Scheduling Assistant for this course?';
$string['entry_unreachable'] = 'This activity is no longer in the course, or you cannot reach it.';
$string['help_later'] = 'Later';
$string['help_later_hint'] = '"Check dates now" opens the Course Control Hub, after that this message no longer appears for you. "Later" only hides it until you reload the page.';
$string['help_no'] = 'Switch off for this course';
$string['help_question'] = 'You appear to have imported new content into this course. We offer you the opportunity to shift and adjust these dates.';
$string['help_question2'] = 'Would you like to set up all new dates in the Course Control Hub now?';
$string['help_yes'] = 'Check dates now';
$string['link_settings'] = 'Settings';
$string['link_view'] = 'Open activity';
$string['no_events'] = 'No course dates found in the next {$a} weeks.';
$string['no_events_count'] = 'No upcoming course dates found.';
$string['open_timeline'] = 'Open timeline';
$string['pluginname'] = 'Course dates';
$string['privacy:metadata'] = 'The Course Dates block does not store any personal data of its own. The display state of the Scheduling Assistant is managed via Moodle\'s central user preferences API.';
$string['privacy:metadata:preference:force_show'] = 'Stores whether the Scheduling Assistant should be force-shown on the next page load for a specific block instance.';
$string['privacy:metadata:preference:splash_dismissed'] = 'Stores whether the Scheduling Assistant has been permanently dismissed for a specific block instance.';
$string['shift_entry'] = 'Shift this date';
$string['shift_following'] = 'Shift following dates';
$string['shift_group'] = 'Shift the dates at {$a}';
$string['shift_slot'] = 'Shift this time slot';
$string['splash_title'] = 'Scheduling Assistant';
$string['view_all_in_timeline'] = 'View all in timeline';
