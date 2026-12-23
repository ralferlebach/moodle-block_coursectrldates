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
 * Block class for block_coursectrldates.
 *
 * @package    block_coursectrldates
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Course dates block.
 *
 * Renders a mini calendar and a chronological list of upcoming activity
 * dates. A single call to local_coursectrl's inventory and date-collector
 * services feeds both sections so the DB is hit only once per page load.
 *
 * The course ID is resolved via $this->page->context so the block works
 * both on the course view page and on local_coursectrl management pages
 * (timeline, manage, shift, etc.) that set $PAGE->context = context_course.
 */
class block_coursectrldates extends block_base {
    /** @var string Marker of faults injected by Behat scenarios. */
    private const BEHAT_FAULT_MARKER = 'Fault injected by Behat';

    /** @var \WeakMap|null Collected dates per page and course revision (shared by instances). */
    private static ?\WeakMap $datememo = null;

    /**
     * Initialise the block title.
     *
     * @return void
     */
    public function init(): void {
        $this->title = get_string('pluginname', 'block_coursectrldates');
    }

    /**
     * Return false – no site-level configuration form.
     *
     * @return bool
     */
    public function has_config(): bool {
        return false;
    }

    /**
     * Return true – per-instance configuration is supported.
     *
     * @return bool
     */
    public function instance_allow_config(): bool {
        return true;
    }

    /**
     * Return the page formats on which this block may appear.
     *
     * @return array
     */
    public function applicable_formats(): array {
        return [
            'course-view'        => true,
            'local-coursectrl-*' => true,
            'site'               => false,
            'my'                 => false,
        ];
    }


    /**
     * Produce the block content.
     *
     * The course ID is derived from $this->page->context so the block
     * works correctly on both course-view pages and CCH pages (which call
     * $PAGE->set_context with the course context and $PAGE->set_pagetype
     * to course-view-* so the block instance is matched).
     *
     * @return stdClass|null
     */
    public function get_content(): ?stdClass {
        if ($this->content !== null) {
            return $this->content;
        }

        $this->content = new stdClass();
        $this->content->footer = '';

        // Resolve course context via $this->page (Moodle-approved in blocks).
        $coursecontext = $this->page->context;
        if ($coursecontext->contextlevel !== CONTEXT_COURSE) {
            $coursecontext = $coursecontext->get_course_context(false);
        }
        if (!$coursecontext) {
            $this->content->text = '';
            return $this->content;
        }

        if (!has_capability('block/coursectrldates:view', $this->context)) {
            $this->content->text = '';
            return $this->content;
        }

        // The block is optional on the course page: a failure in the date inventory or the
        // template must not break that page, so it shows a notice instead (Dates #13).
        // Access and data-integrity errors are not optional data errors: they propagate.
        try {
            $this->content->text = $this->render_block($coursecontext);
        } catch (\Throwable $e) {
            if (self::is_critical_error($e)) {
                throw $e;
            }
            $this->report('rendering', $e);
            $this->content->text = \html_writer::div(
                s(get_string('block_unavailable', 'block_coursectrldates')),
                'alert alert-warning block-coursectrldates-unavailable mb-0',
                ['role' => 'status']
            );
        }

        return $this->content;
    }

    /**
     * Whether an error must propagate instead of being turned into the block fallback.
     *
     * Missing permissions, an expired login or session key and failed database writes or
     * transactions are not optional data errors; hiding them would mask access-control or
     * integrity problems (Dates #13, AK2).
     *
     * @param \Throwable $e Error.
     * @return bool
     */
    public static function is_critical_error(\Throwable $e): bool {
        if (
            $e instanceof \required_capability_exception
            || $e instanceof \require_login_exception
            || $e instanceof \dml_write_exception
            || $e instanceof \dml_transaction_exception
        ) {
            return true;
        }
        return $e instanceof \moodle_exception
            && in_array($e->errorcode, ['accessdenied', 'nopermissions', 'requireloginerror', 'invalidsesskey'], true);
    }

    /**
     * Collect the course modules and their dates for the course.
     *
     * The result is shared by all instances of this block on the same page, so several
     * instances do not build the inventory several times (Dates #13, AK5). It is keyed by
     * the course's cache revision, which changes whenever its modules change.
     *
     * @param int $courseid Course id.
     * @return array Two elements: the inventory snapshot and the list of date entries.
     */
    protected function collect_dates(int $courseid): array {
        if (self::$datememo === null) {
            self::$datememo = new \WeakMap();
        }
        self::behat_fault('inventory');
        $key = $courseid . ':' . (int) get_fast_modinfo($courseid)->get_course()->cacherev;
        $perpage = self::$datememo[$this->page] ?? [];
        if (!isset($perpage[$key])) {
            $snapshot = (new \local_coursectrl\local\inventory\inventory_service())
                ->build_for_course($courseid);
            $entries = (new \local_coursectrl\local\analysis\date_collector())
                ->collect($snapshot->cms);
            $perpage[$key] = [$snapshot, $entries];
            self::$datememo[$this->page] = $perpage;
        }
        return $perpage[$key];
    }

    /**
     * Build the calendar months shown by the block.
     *
     * @param int $from First timestamp.
     * @param int $to Last timestamp.
     * @param array $entries Date entries.
     * @param int $now Current time.
     * @return array Calendar months.
     */
    protected function build_calendar(int $from, int $to, array $entries, int $now): array {
        self::behat_fault('calendar');
        return (new \local_coursectrl\local\analysis\calendar_grid_builder())->build(
            $from,
            $to,
            $entries,
            $now,
            new \local_coursectrl\manager\calendar_manager()
        );
    }

    /**
     * Fault injection for the Behat regression of the fallbacks (Dates #13, AK4).
     *
     * Only active on a Behat test site, where the step "the course dates ... fails for
     * testing" sets the config value; never on a production site.
     *
     * @param string $part inventory or calendar.
     */
    private static function behat_fault(string $part): void {
        if (defined('BEHAT_SITE_RUNNING') && get_config('block_coursectrldates', 'behat_fault') === $part) {
            throw new \coding_exception(self::BEHAT_FAULT_MARKER . ': ' . $part);
        }
    }

    /**
     * Report an optional part that failed, or rethrow a critical error.
     *
     * @param string $part Name of the part.
     * @param \Throwable $e Error.
     */
    private function optional_part_failed(string $part, \Throwable $e): void {
        if (self::is_critical_error($e)) {
            throw $e;
        }
        $this->report($part, $e);
    }

    /**
     * Diagnose an optional failure: part, block instance, error class and code, no message.
     *
     * A fault injected by a Behat scenario is not reported: Behat fails every page that shows a
     * debugging message, and the diagnosis itself is covered by PHPUnit.
     *
     * @param string $part Name of the part.
     * @param \Throwable $e Error.
     */
    private function report(string $part, \Throwable $e): void {
        if (
            defined('BEHAT_SITE_RUNNING') && $e instanceof \coding_exception
            && strpos($e->getMessage(), self::BEHAT_FAULT_MARKER) !== false
        ) {
            return;
        }
        debugging(
            'block_coursectrldates: ' . $part . ' failed for block instance ' . (int) ($this->instance->id ?? 0)
                . ': ' . get_class($e) . ($e instanceof \moodle_exception ? ' (' . $e->errorcode . ')' : ''),
            DEBUG_DEVELOPER
        );
    }

    /**
     * Build the block HTML for a course.
     *
     * @param \context $coursecontext Course context of the page.
     * @return string Rendered block body.
     */
    protected function render_block(\context $coursecontext): string {
        global $USER;

        $courseid = (int) $coursecontext->instanceid;
        $config   = new \block_coursectrldates\local\config_reader($this->config ?? null);
        $now      = time();

        // Single inventory pass shared by calendar and event list.
        [$snapshot, $allentries] = $this->collect_dates($courseid);

        // Calendar: configured number of weeks from today, not the full course range.
        // The calendar (holiday markers, providers, caches) is optional: when it fails, the
        // event list is still shown with a notice in place of the calendar.
        $months = [];
        $calendarfailed = false;
        if ($config->show_calendar()) {
            try {
                $months = $this->build_calendar($now, $now + ($config->calendar_weeks() * WEEKSECS), $allentries, $now);
            } catch (\Throwable $e) {
                $this->optional_part_failed('calendar', $e);
                $calendarfailed = true;
            }
        }

        // Event list: upcoming events only (timestamp >= now).
        if ($config->list_mode() === \block_coursectrldates\local\config_reader::MODE_COUNT) {
            $timeto = $now + (52 * WEEKSECS);
            $noeventsmessage = get_string('no_events_count', 'block_coursectrldates');
        } else {
            $weeks  = $config->list_weeks();
            $timeto = $now + ($weeks * WEEKSECS);
            $noeventsmessage = get_string('no_events', 'block_coursectrldates', $weeks);
        }

        $futureentries = [];
        foreach ($allentries as $entry) {
            $ts = (int) $entry['timestamp'];
            if ($ts >= $now && $ts < $timeto) {
                $futureentries[] = $entry;
            }
        }

        // Sort chronologically regardless of date_collector output order.
        usort(
            $futureentries,
            function (array $a, array $b): int {
                $bytime = ((int) $a['timestamp']) <=> ((int) $b['timestamp']);
                if ($bytime !== 0) {
                    return $bytime;
                }
                $bycmid = ((int) ($a['cmid'] ?? 0)) <=> ((int) ($b['cmid'] ?? 0));
                if ($bycmid !== 0) {
                    return $bycmid;
                }
                return strcmp((string) ($a['field'] ?? ''), (string) ($b['field'] ?? ''));
            }
        );

        $total = count($futureentries);
        if ($config->list_mode() === \block_coursectrldates\local\config_reader::MODE_COUNT) {
            $showentries = array_slice($futureentries, 0, $config->list_count());
        } else {
            $showentries = $futureentries;
        }

        $events = [];
        foreach ($showentries as $e) {
            $events[] = [
                'timestamp'  => (int) $e['timestamp'],
                'cmid'       => (int) $e['cmid'],
                'cmname'     => (string) $e['name'],
                'modname'    => (string) $e['modname'],
                'eventtype'  => (string) $e['field'],
                'eventlabel' => (string) $e['fieldlabel'],
            ];
        }

        $eventlist = new \block_coursectrldates\output\event_list(
            $events,
            $total,
            $courseid,
            $noeventsmessage
        );

        // Setup-help: evaluate triggers and dismissed state.
        $showhelp = false;
        $helpdata = null;
        // The assistant leads to the shift dialog: only offer it to users who may shift dates.
        $mayshift = has_capability('local/coursectrl:bulkaction', $coursecontext);
        if ($config->show_help() && $mayshift) {
            $splashstate = new \block_coursectrldates\local\splash_state(
                $this->instance->id,
                $USER->id
            );
            try {
                $wanthelp = !$splashstate->is_dismissed()
                    && (
                        $splashstate->is_forced()
                        || (new \block_coursectrldates\local\setup_help_detector())
                            ->should_show($courseid, $config, $snapshot->cms)
                    );
            } catch (\Throwable $e) {
                // The assistant is optional too: without it the dates are still shown.
                $this->optional_part_failed('setup help', $e);
                $wanthelp = false;
            }
            if ($wanthelp) {
                $showhelp = true;
                // Clear force flag so it is a one-shot display.
                $splashstate->clear_force();

                $managepageurl = new \moodle_url('/local/coursectrl/manage.php');
                $managepageurl->param('courseid', $courseid);
                $canmanage = has_capability(
                    'block/coursectrldates:addinstance',
                    $this->context
                );
                $helpdata = [
                    'splash_title' => get_string('splash_title', 'block_coursectrldates'),
                    'canmanage'    => $canmanage,
                    'question'     => get_string('help_question', 'block_coursectrldates'),
                    'question2'    => get_string('help_question2', 'block_coursectrldates'),
                    'managepageurl' => $managepageurl->out(false),
                    'instanceid'   => $this->instance->id,
                    'courseid'     => $courseid,
                    'label_yes'    => get_string('help_yes', 'block_coursectrldates'),
                    'label_later'  => get_string('help_later', 'block_coursectrldates'),
                    'label_no'     => get_string('help_no', 'block_coursectrldates'),
                ];
            }
        }

        // Shift buttons: only show for users with bulk-action capability in local_coursectrl.
        $canshift = has_capability('local/coursectrl:bulkaction', $coursecontext);

        // The page renderer, not the global $OUTPUT: blocks can render during page setup.
        $renderer = $this->page->get_renderer('core');
        $data = $eventlist->export_for_template($renderer);
        $data['instanceid']   = (int) $this->instance->id;
        // The timeline is a page of local_coursectrl with its own permission: no link that ends in an error.
        $mayopen = has_capability('local/coursectrl:view', $coursecontext);
        $data['timelineurl']  = $mayopen ? $data['timelineurl'] : '';
        $data['canshift']     = $canshift;
        $data['showhelp']      = $showhelp;
        $data['mainhiddenclass'] = $showhelp ? 'block-coursectrldates-hidden' : '';
        $data['helpdata']      = $helpdata;
        $data['showcalendar'] = $config->show_calendar() && !empty($months);
        $data['calendarfailed'] = $calendarfailed;
        $data['hascalendar']  = !empty($months);
        $data['months']       = $this->link_days(
            $months,
            array_column($data['days'], 'daykey'),
            $data['timelineurl'] !== '' ? $courseid : 0
        );

        return $renderer->render_from_template('block_coursectrldates/block', $data);
    }

    /**
     * Give the days with dates a link and words: to the list below, or to the timeline for days
     * the list does not contain.
     *
     * @param array $months Calendar months.
     * @param string[] $listed Days of the list.
     * @param int $courseid Course for links to the timeline, 0 when the viewer cannot open it.
     * @return array Calendar months.
     */
    private function link_days(array $months, array $listed, int $courseid): array {
        $url = fn (string $day) => in_array($day, $listed, true)
            ? '#ccd-' . (int) $this->instance->id . '-day-' . $day
            : ($courseid ? (new \moodle_url(
                '/local/coursectrl/timeline.php',
                ['courseid' => $courseid, 'focus_day' => $day],
                'day-' . $day
            ))->out(false) : '');
        foreach ($months as $m => $month) {
            $months[$m]['firsturl'] = '';
            if ($month['hasfirstentry']) {
                $months[$m]['firsturl'] = $url($month['firstentrykey']);
                $months[$m]['firstlisted'] = in_array($month['firstentrykey'], $listed, true);
            }
            foreach ($month['weeks'] as $w => $week) {
                foreach ($week['days'] as $d => $day) {
                    // Explicit values: Mustache would otherwise look the names up in the block's context.
                    $extra = ['istoday' => !empty($day['istoday']), 'hasentries' => !empty($day['hasentries']),
                        'hasholidays' => !empty($day['hasholidays']), 'listed' => false, 'url' => '', 'label' => ''];
                    if ($extra['hasentries']) {
                        $extra['listed'] = in_array($day['daykey'], $listed, true);
                        $extra['url'] = $url($day['daykey']);
                        $key = $day['count'] == 1 ? 'calendar_day_one' : 'calendar_day';
                        $extra['label'] = get_string($key, 'block_coursectrldates', [
                            'date' => userdate($day['timestamp'], get_string('strftimedaydate', 'core_langconfig')),
                            'count' => $day['count'],
                        ]) . ($extra['istoday'] ? ' (' . get_string('today', 'core_calendar') . ')' : '');
                    }
                    $months[$m]['weeks'][$w]['days'][$d] = $extra + $day;
                }
            }
        }
        return $months;
    }

    /**
     * Remove per-user splash-dismissed preferences when the block instance is deleted.
     *
     * @return bool
     */
    public function instance_delete(): bool {
        global $DB;

        $prefkeys = [
            \block_coursectrldates\local\splash_state::PREF_PREFIX . $this->instance->id,
            \block_coursectrldates\local\splash_state::FORCE_PREFIX . $this->instance->id,
        ];
        foreach ($prefkeys as $prefkey) {
            $DB->delete_records('user_preferences', ['name' => $prefkey]);
        }

        return parent::instance_delete();
    }

    /**
     * Prevent multiple instances in one course.
     *
     * @return bool
     */
    public function instance_allow_multiple(): bool {
        return false;
    }
}
