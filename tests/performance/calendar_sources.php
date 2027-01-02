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
 * Measure the real calendar services and the block with and without their data (Dates #9).
 *
 * Usage: php calendar_sources.php [<report.md>]
 *
 * Asks OpenHolidays and Nager.Date for the twelve months of the next year as the scheduled task of
 * local_coursectrl does, reads them again from the cache, and renders the block of a new course with
 * empty, filled and unreachable sources. Only for a test site: it creates courses and changes the
 * calendar settings while it runs. Exit status 1 when a rendering waits for a service or a
 * provider breaks; a service that does not answer is reported, not hidden, and is no error of the plugin.
 *
 * @package    block_coursectrldates
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');

global $CFG, $DB;
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->libdir . '/blocklib.php');
require_once($CFG->libdir . '/filelib.php');

if (!debugging('', DEBUG_DEVELOPER) && !getenv('CI')) {
    cli_error('Only for test sites (developer debugging).');
}
$CFG->debugdisplay = 0;
$CFG->noemailever = true;
\core\session\manager::set_user(get_admin());

$settings = ['calopenholidays_enabled' => 1, 'calopenholidays_countryisocode' => 'DE', 'calopenholidays_languageisocode' => 'DE',
    'calopenholidays_regioncode' => 'DE-NW', 'calopenholidays_categories' => 'public_holiday,school_holiday',
    'calnager_enabled' => 1, 'calnager_countrycode' => 'DE'];
$before = [];
foreach ($settings as $name => $value) {
    $before[$name] = get_config('local_coursectrl', $name);
    set_config($name, $value, 'local_coursectrl');
}
$cache = cache::make('local_coursectrl', 'caldata');
// Also after an error the site keeps its own settings.
core_shutdown_manager::register_function(function () use ($before): void {
    foreach ($before as $name => $value) {
        if ($value === false) {
            unset_config($name, 'local_coursectrl');
        } else {
            set_config($name, $value, 'local_coursectrl');
        }
    }
    cache::make('local_coursectrl', 'caldata')->purge();
});
$stats = function (array $times): string {
    sort($times);
    return sprintf(
        '%.1f / %.1f',
        $times[(int) floor(0.5 * (count($times) - 1))],
        $times[(int) ceil(0.95 * (count($times) - 1))]
    );
};
$year = (int) date('Y') + 1;
$broken = false;
$out = ['Measured ' . gmdate('Y-m-d H:i') . ' UTC, Moodle ' . $CFG->release . ', PHP ' . PHP_VERSION . '.',
    'Milliseconds p50 / p95.', ''];

$out[] = '| Source | Months answered | Days with entries | Service, per month | Cache, per month |';
$out[] = '|---|---|---|---|---|';
foreach (['OpenHolidays (DE-NW)' => 'openholidays', 'Nager.Date (DE)' => 'nager'] as $label => $name) {
    $class = '\\coursectrlcal_' . $name . '\\provider';
    $cache->purge();
    $live = [];
    $cached = [];
    $answered = 0;
    $days = 0;
    foreach ([true, false] as $http) {
        $class::set_allow_http($http);
        for ($month = 1; $month <= 12; $month++) {
            $provider = new $class();
            $failed = false;
            $start = microtime(true);
            try {
                $info = $provider->get_day_info($year, $month);
            } catch (Throwable $e) {
                $info = [];
                $failed = true;
                fwrite(STDERR, $name . ' ' . $month . ': ' . get_class($e) . ' ' . $e->getMessage() . PHP_EOL);
            }
            $ms = (microtime(true) - $start) * 1000;
            $broken = $broken || $failed;
            if ($http) {
                $live[] = $ms;
                $ok = !$failed && !$provider->take_unanswered();
                $answered += $ok;
                $days += $ok ? count($info) : 0;
            } else {
                $cached[] = $ms;
            }
        }
    }
    $out[] = "| $label | $answered of 12 | $days | " . $stats($live) . ' | ' . $stats($cached) . ' |';
}

// The block: a course with one date per day, rendered as on the course page.
$gen = new testing_data_generator();
$rows = [];
$waited = false;
foreach ([20, 100, 300] as $count) {
    $course = $gen->create_course(['startdate' => time() - WEEKSECS, 'fullname' => 'Calendar measurement ' . $count,
        'shortname' => 'CAL' . $count . '-' . uniqid()]);
    for ($i = 0; $i < $count; $i++) {
        $gen->create_module('assign', ['course' => $course->id, 'duedate' => time() + ($i + 1) * DAYSECS]);
    }
    $id = $DB->insert_record('block_instances', (object) ['blockname' => 'coursectrldates',
        'parentcontextid' => context_course::instance($course->id)->id, 'showinsubcontexts' => 0,
        'pagetypepattern' => 'course-view-*', 'subpagepattern' => null, 'defaultregion' => 'side-pre', 'defaultweight' => 0,
        'configdata' => '', 'timecreated' => time(), 'timemodified' => time()]);
    $record = $DB->get_record('block_instances', ['id' => $id]);
    $render = function () use ($course, $record): float {
        $page = new moodle_page();
        $page->set_course($course);
        $page->set_context(context_course::instance($course->id));
        $page->set_pagetype('course-view-topics');
        $page->set_url(new moodle_url('/course/view.php', ['id' => $course->id]));
        $start = microtime(true);
        $text = block_instance('coursectrldates', $record, $page)->get_content()->text;
        if (!str_contains($text, 'coursectrldates-eventlist')) {
            cli_error('The block shows no dates.');
        }
        return (microtime(true) - $start) * 1000;
    };
    $render();
    $class = '\\local_coursectrl\\local\\contract\\abstract_calendar_provider';
    $times = [];
    foreach (['filled', 'empty', 'off'] as $state) {
        foreach (['calopenholidays_enabled', 'calnager_enabled'] as $name) {
            set_config($name, $state === 'off' ? 0 : 1, 'local_coursectrl');
        }
        $cache->purge();
        if ($state === 'filled') {
            $class::set_allow_http(true);
            (new \local_coursectrl\manager\calendar_manager())->get_holidays_for_range(time(), time() + 60 * DAYSECS);
            $class::set_allow_http(false);
        }
        for ($run = 0; $run < 15; $run++) {
            if ($state === 'empty') {
                $cache->purge();
            }
            $times[$state][] = $render();
        }
    }
    $rows[] = "| $count | " . implode(' | ', array_map($stats, [$times['off'], $times['filled'], $times['empty']])) . ' |';
    // Without data the block must not wait: connecting alone would take longer than this.
    $waited = $waited || max($times['empty']) > 4000;
}
$out[] = '';
$out[] = '| Dates in the course | Sources switched off | Sources in the cache | Cache empty, no service asked |';
$out[] = '|---|---|---|---|';
$out = array_merge($out, $rows);

$report = implode("\n", $out) . "\n";
echo $report;
if (!empty($argv[1])) {
    file_put_contents($argv[1], $report);
}
exit($waited || $broken ? 1 : 0);
