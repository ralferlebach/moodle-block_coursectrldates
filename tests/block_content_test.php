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
 * PHPUnit tests for the block content and its error isolation.
 *
 * @package    block_coursectrldates
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_coursectrldates;

use advanced_testcase;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/blocks/moodleblock.class.php');
require_once($CFG->dirroot . '/blocks/coursectrldates/block_coursectrldates.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\block_coursectrldates::class)]
/**
 * Tests for block_coursectrldates::get_content().
 *
 * A failure while collecting dates, building the calendar or rendering must not
 * break the course page (Dates #13): the block shows a notice instead.
 *
 * @covers \block_coursectrldates
 */
final class block_content_test extends advanced_testcase {
    /**
     * Create a course with one dated assignment and a dates block on its page.
     *
     * @return array Course, block instance record and a prepared page.
     */
    private function setup_course(): array {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['startdate' => time() - WEEKSECS]);
        $this->getDataGenerator()->create_module('assign', [
            'course'  => $course->id,
            'name'    => 'Dated assignment',
            'duedate' => time() + 2 * DAYSECS,
        ]);
        $coursecontext = \context_course::instance($course->id);
        $record = $this->getDataGenerator()->create_block('coursectrldates', [
            'parentcontextid' => $coursecontext->id,
            'pagetypepattern' => 'course-view-*',
        ]);
        $record = $GLOBALS['DB']->get_record('block_instances', ['id' => $record->id], '*', MUST_EXIST);

        $page = new \moodle_page();
        $page->set_course($course);
        $page->set_context($coursecontext);
        $page->set_pagetype('course-view-topics');
        $page->set_url(new \moodle_url('/course/view.php', ['id' => $course->id]));

        return [$course, $record, $page];
    }

    /**
     * Positive smoke test: a healthy course renders the event list.
     */
    public function test_renders_upcoming_dates(): void {
        [, $record, $page] = $this->setup_course();

        $block = block_instance('coursectrldates', $record, $page);
        $content = $block->get_content();

        $this->assertStringContainsString('Dated assignment', $content->text);
        $this->assertStringNotContainsString('block-coursectrldates-unavailable', $content->text);
    }

    /**
     * Provide the failures that are injected into the date collection.
     *
     * @return array
     */
    public static function failure_provider(): array {
        return [
            'exception' => [new \moodle_exception('generalexceptionmessage', 'error', '', 'inventory failed')],
            'php error' => [new \TypeError('inventory returned garbage')],
        ];
    }

    /**
     * A failing date collection shows a notice instead of breaking the page.
     *
     * @dataProvider failure_provider
     * @param \Throwable $failure The failure thrown by the date collection.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('failure_provider')]
    public function test_failure_is_isolated(\Throwable $failure): void {
        [, $record, $page] = $this->setup_course();

        $block = new class ($failure) extends \block_coursectrldates {
            /** @var \Throwable Failure to throw. */
            private \Throwable $failure;

            /**
             * Constructor.
             *
             * @param \Throwable $failure Failure to throw.
             */
            public function __construct(\Throwable $failure) {
                $this->failure = $failure;
                parent::__construct();
            }

            /**
             * Simulate a broken inventory.
             *
             * @param int $courseid Course id.
             * @return array Never returns.
             */
            protected function collect_dates(int $courseid): array {
                throw $this->failure;
            }
        };
        $block->_load_instance($record, $page);

        $content = $block->get_content();

        $this->assertDebuggingCalled();
        $this->assertStringContainsString('block-coursectrldates-unavailable', $content->text);
        $this->assertStringContainsString('role="status"', $content->text);
        $this->assertStringContainsString(
            s(get_string('block_unavailable', 'block_coursectrldates')),
            $content->text
        );
        // The failure detail must not leak into the page.
        $this->assertStringNotContainsString('inventory', $content->text);
        $this->assertStringNotContainsString('Dated assignment', $content->text);
    }

    /**
     * A failing calendar keeps the event list and says so (Dates #13, AK1/AK3).
     */
    public function test_calendar_failure_keeps_event_list(): void {
        [, $record, $page] = $this->setup_course();
        $block = new class extends \block_coursectrldates {
            /**
             * Simulate a broken calendar.
             *
             * @param int $from First timestamp.
             * @param int $to Last timestamp.
             * @param array $entries Entries.
             * @param int $now Now.
             * @return array Never returns.
             */
            protected function build_calendar(int $from, int $to, array $entries, int $now): array {
                throw new \moodle_exception('cannotreadfile', 'error', '', 'calendar cache');
            }
        };
        $block->_load_instance($record, $page);

        $text = $block->get_content()->text;

        $this->assertDebuggingCalled();
        $this->assertStringContainsString('Dated assignment', $text);
        $this->assertStringContainsString('coursectrldates-calendar-unavailable', $text);
        $this->assertStringNotContainsString('block-coursectrldates-unavailable', $text);
    }

    /**
     * A failing holiday provider is contained by the calendar manager: the block renders.
     */
    public function test_failing_provider_keeps_block(): void {
        [, $record, $page] = $this->setup_course();
        $block = new class extends \block_coursectrldates {
            /**
             * Calendar with one provider that fails.
             *
             * @param int $from First timestamp.
             * @param int $to Last timestamp.
             * @param array $entries Entries.
             * @param int $now Now.
             * @return array
             */
            protected function build_calendar(int $from, int $to, array $entries, int $now): array {
                $manager = new \local_coursectrl\manager\calendar_manager();
                $provider = new class implements \local_coursectrl\local\contract\calendar_provider {
                    /**
                     * Fail.
                     *
                     * @param int $year Year.
                     * @param int $month Month.
                     * @return array Never returns.
                     */
                    public function get_day_info(int $year, int $month): array {
                        throw new \moodle_exception('cannotdownloadcomponents', 'error');
                    }

                    /**
                     * Enabled.
                     *
                     * @return bool
                     */
                    public function is_enabled(): bool {
                        return true;
                    }

                    /**
                     * Available.
                     *
                     * @return bool
                     */
                    public function is_available(): bool {
                        return true;
                    }

                    /**
                     * Component.
                     *
                     * @return string
                     */
                    public static function component(): string {
                        return 'coursectrlcal_broken';
                    }

                    /**
                     * Categories.
                     *
                     * @return string[]
                     */
                    public function get_supported_categories(): array {
                        return ['public_holiday'];
                    }
                };
                $reflection = new \ReflectionClass($manager);
                $reflection->getProperty('providers')->setValue($manager, [$provider]);
                $reflection->getProperty('discovered')->setValue($manager, true);
                return (new \local_coursectrl\local\analysis\calendar_grid_builder())->build($from, $to, $entries, $now, $manager);
            }
        };
        $block->_load_instance($record, $page);

        $text = $block->get_content()->text;

        $this->assertDebuggingCalled();
        $this->assertStringContainsString('Dated assignment', $text);
        $this->assertStringNotContainsString('coursectrldates-calendar-unavailable', $text);
        $this->assertStringNotContainsString('block-coursectrldates-unavailable', $text);
    }

    /**
     * An empty course renders the "no dates" message, not the fallback.
     */
    public function test_empty_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $record = $this->getDataGenerator()->create_block('coursectrldates', [
            'parentcontextid' => $context->id,
            'pagetypepattern' => 'course-view-*',
        ]);
        $record = $GLOBALS['DB']->get_record('block_instances', ['id' => $record->id], '*', MUST_EXIST);
        $page = new \moodle_page();
        $page->set_course($course);
        $page->set_context($context);
        $page->set_pagetype('course-view-topics');
        $page->set_url(new \moodle_url('/course/view.php', ['id' => $course->id]));

        $text = block_instance('coursectrldates', $record, $page)->get_content()->text;

        $this->assertStringNotContainsString('block-coursectrldates-unavailable', $text);
        $this->assertStringNotContainsString('coursectrldates-calendar-unavailable', $text);
    }

    /**
     * Provide errors that must propagate.
     *
     * @return array
     */
    public static function critical_provider(): array {
        $context = \context_system::instance();
        return [
            'missing capability' => [new \required_capability_exception($context, 'moodle/course:view', 'nopermissions', '')],
            'login required' => [new \require_login_exception('test')],
            'failed write' => [new \dml_write_exception('write failed')],
            'access denied' => [new \moodle_exception('accessdenied', 'admin')],
        ];
    }

    /**
     * Access and integrity errors are not hidden behind the fallback (Dates #13, AK2).
     *
     * @dataProvider critical_provider
     * @param \Throwable $failure Error thrown by the date collection.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('critical_provider')]
    public function test_critical_errors_propagate(\Throwable $failure): void {
        [, $record, $page] = $this->setup_course();
        $this->assertTrue(\block_coursectrldates::is_critical_error($failure));
        $block = $this->failing_block($failure);
        $block->_load_instance($record, $page);

        $this->expectException(get_class($failure));
        $block->get_content();
    }

    /**
     * Optional data errors are not classified as critical.
     */
    public function test_optional_errors_are_not_critical(): void {
        $this->assertFalse(\block_coursectrldates::is_critical_error(new \coding_exception('x')));
        $this->assertFalse(\block_coursectrldates::is_critical_error(new \dml_read_exception('x')));
        $this->assertFalse(\block_coursectrldates::is_critical_error(new \moodle_exception('cannotreadfile', 'error')));
        $this->assertFalse(\block_coursectrldates::is_critical_error(new \TypeError('x')));
    }

    /**
     * Days with dates are links: to the list when it contains the day, otherwise to the timeline (#7).
     *
     * @dataProvider timezone_provider
     * @param string $timezone Time zone of the viewer.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('timezone_provider')]
    public function test_calendar_days_lead_to_their_dates(string $timezone): void {
        global $DB, $USER;
        [$course, $record, $page] = $this->setup_course();
        $USER->timezone = $timezone;
        $late = $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'name' => 'Second',
            'duedate' => time() + 4 * DAYSECS]);
        $record->configdata = base64_encode(serialize((object) ['list_mode' => 'count', 'list_count' => 1, 'show_help' => 0,
            'show_calendar' => 1, 'calendar_weeks' => 4]));
        $html = block_instance('coursectrldates', $record, $page)->get_content()->text;
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $xpath = new \DOMXPath($dom);
        $hrefs = [];
        foreach ($dom->getElementsByTagName('a') as $link) {
            if ($link->getAttribute('class') !== 'block-coursectrldates-day') {
                continue;
            }
            $hrefs[] = $link->getAttribute('href');
            $this->assertStringContainsString('1 date', $link->getAttribute('aria-label'));
        }
        $duedate = (int) $DB->get_field('assign', 'duedate', ['id' => $late->id]);
        $listed = 'ccd-' . $record->id . '-day-' . userdate($duedate - 2 * DAYSECS, '%Y-%m-%d', 99, false);
        $this->assertSame('#' . $listed, $hrefs[0]);
        $this->assertSame(1, $xpath->query('//*[@id="' . $listed . '"]')->length, 'The target exists');
        $this->assertStringContainsString('focus_day=' . userdate($duedate, '%Y-%m-%d', 99, false), $hrefs[1]);
        $this->assertSame(1, $xpath->query('//*[@aria-current="date"]')->length, 'Today is marked once');
    }

    /**
     * Time zones of viewers.
     *
     * @return array[]
     */
    public static function timezone_provider(): array {
        return ['server' => ['99'], 'west' => ['Pacific/Honolulu'], 'east' => ['Pacific/Auckland']];
    }

    /**
     * Several instances on one page build the inventory once (Dates #13, AK5).
     */
    public function test_instances_share_the_inventory(): void {
        global $DB;
        [$course, $record, $page] = $this->setup_course();
        $second = $this->getDataGenerator()->create_block('coursectrldates', [
            'parentcontextid' => $record->parentcontextid,
            'pagetypepattern' => 'course-view-*',
        ]);
        $second = $DB->get_record('block_instances', ['id' => $second->id], '*', MUST_EXIST);

        $before = $DB->perf_get_queries();
        block_instance('coursectrldates', $record, $page)->get_content();
        $first = $DB->perf_get_queries() - $before;

        $before = $DB->perf_get_queries();
        $text = block_instance('coursectrldates', $second, $page)->get_content()->text;
        $again = $DB->perf_get_queries() - $before;

        $this->assertStringContainsString('Dated assignment', $text);
        $this->assertLessThan($first, $again, "first render $first queries, second instance $again");

        // A changed course is not served from the shared result.
        $this->getDataGenerator()->create_module('assign', ['course' => $course->id, 'name' => 'Added later',
            'duedate' => time() + DAYSECS]);
        $third = $this->getDataGenerator()->create_block('coursectrldates', [
            'parentcontextid' => $record->parentcontextid,
            'pagetypepattern' => 'course-view-*',
        ]);
        $third = $DB->get_record('block_instances', ['id' => $third->id], '*', MUST_EXIST);
        $text = block_instance('coursectrldates', $third, $page)->get_content()->text;
        $this->assertStringContainsString('Added later', $text);
    }

    /**
     * A block whose date collection throws the given error.
     *
     * @param \Throwable $failure Error.
     * @return \block_coursectrldates
     */
    private function failing_block(\Throwable $failure): \block_coursectrldates {
        return new class ($failure) extends \block_coursectrldates {
            /** @var \Throwable Failure to throw. */
            private \Throwable $failure;

            /**
             * Constructor.
             *
             * @param \Throwable $failure Failure to throw.
             */
            public function __construct(\Throwable $failure) {
                $this->failure = $failure;
                parent::__construct();
            }

            /**
             * Fail.
             *
             * @param int $courseid Course id.
             * @return array Never returns.
             */
            protected function collect_dates(int $courseid): array {
                throw $this->failure;
            }
        };
    }
}
