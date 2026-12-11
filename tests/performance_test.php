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
 * Calendar block: query budget per course size, timing record, no user data in shared caches (Dates #9).
 *
 * @package    block_coursectrldates
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_coursectrldates;

#[\PHPUnit\Framework\Attributes\CoversClass(\block_coursectrldates::class)]
/**
 * Performance regression and cross-course privacy of the block.
 *
 * Fixtures follow the k6 seed of local_coursectrl (tests/performance/seed.php): pages,
 * assignments and quizzes in turn, a date per day from tomorrow on, every fifth activity
 * restricted to the previous one. The DB query count is deterministic and asserted against the
 * reference budget below; times depend on the machine and are only reported (MEASURE lines).
 *
 * @covers \block_coursectrldates
 */
final class performance_test extends \advanced_testcase {
    /**
     * Reference measurement (Moodle 4.5.17 and 5.3.2+, PostgreSQL, session 026), queries of one
     * rendering: cold 112 / 327 / 859 and warm 44 / 103 / 235 for 20 / 100 / 300 activities
     * (identical on both versions). The budgets add 20 %.
     *
     * @var array<int, int> Activities => query budget for a cold rendering.
     */
    private const BUDGET = [20 => 135, 100 => 393, 300 => 1031];

    /** @var array<int, int> Activities => query budget for a warm rendering. */
    private const WARM_BUDGET = [20 => 53, 100 => 124, 300 => 282];

    /**
     * Course with the dates block and $count activities.
     *
     * @param int $count Activities.
     * @return array [course, page, block record]
     */
    private function course(int $count): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1, 'startdate' => time() - WEEKSECS]);
        $cmids = [];
        $base = time() + DAYSECS;
        for ($i = 0; $i < $count; $i++) {
            $record = ['course' => $course->id, 'name' => 'A' . $i, 'completion' => COMPLETION_TRACKING_MANUAL];
            if ($i % 5 === 4 && $cmids) {
                $record['availability'] = json_encode(['op' => '&', 'showc' => [true],
                    'c' => [['type' => 'completion', 'cm' => end($cmids), 'e' => 1]]]);
            }
            $date = $base + $i * DAYSECS;
            $cm = match ($i % 3) {
                0 => $gen->create_module('page', $record),
                1 => $gen->create_module('assign', $record + ['duedate' => $date]),
                default => $gen->create_module('quiz', $record + ['timeclose' => $date]),
            };
            $cmids[] = (int) $cm->cmid;
        }
        $context = \context_course::instance($course->id);
        $block = $gen->create_block('coursectrldates', ['parentcontextid' => $context->id,
            'pagetypepattern' => 'course-view-*']);
        $record = $GLOBALS['DB']->get_record('block_instances', ['id' => $block->id], '*', MUST_EXIST);
        rebuild_course_cache((int) $course->id, true);
        return [$course, $record];
    }

    /**
     * Render the block once and return [queries, milliseconds, html].
     *
     * @param \stdClass $course Course.
     * @param \stdClass $record Block instance record.
     * @return array
     */
    private function render(\stdClass $course, \stdClass $record): array {
        global $DB;
        $page = new \moodle_page();
        $page->set_course($course);
        $page->set_context(\context_course::instance($course->id));
        $page->set_pagetype('course-view-topics');
        $page->set_url(new \moodle_url('/course/view.php', ['id' => $course->id]));
        $queries = $DB->perf_get_queries();
        $start = microtime(true);
        $html = block_instance('coursectrldates', $record, $page)->get_content()->text;
        return [$DB->perf_get_queries() - $queries, (microtime(true) - $start) * 1000, $html];
    }

    /**
     * Cold and warm renderings stay within the query budget; times are reported per size.
     *
     * @dataProvider size_provider
     * @param int $count Activities.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('size_provider')]
    public function test_query_budget_and_timing(int $count): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $record] = $this->course($count);

        \cache_helper::purge_all();
        [$cold, $coldms, $html] = $this->render($course, $record);
        $this->assertStringNotContainsString('block-coursectrldates-unavailable', $html);
        $times = [];
        $warm = 0;
        for ($run = 0; $run < 10; $run++) {
            [$warm, $ms] = $this->render($course, $record);
            $times[] = $ms;
        }
        sort($times);
        $p50 = $times[(int) floor(0.5 * (count($times) - 1))];
        $p95 = $times[(int) ceil(0.95 * (count($times) - 1))];
        fwrite(STDERR, sprintf("\nMEASURE dates block %d activities: cold %d queries %.1f ms; warm %d queries p50 %.1f ms"
            . " p95 %.1f ms\n", $count, $cold, $coldms, $warm, $p50, $p95));

        $this->assertLessThanOrEqual(self::BUDGET[$count], $cold, "cold queries for $count activities");
        $this->assertLessThanOrEqual(self::WARM_BUDGET[$count], $warm, "warm queries for $count activities");
        $this->assertLessThanOrEqual($cold, $warm, 'a warm rendering needs no more queries than a cold one');
    }

    /**
     * Course sizes.
     *
     * @return array
     */
    public static function size_provider(): array {
        return ['20' => [20], '100' => [100], '300' => [300]];
    }

    /**
     * Rendering the block for one user in one course leaves nothing of that course or user in the
     * application caches that another course or user could read.
     */
    public function test_no_user_or_course_data_shared_across_courses(): void {
        $this->resetAfterTest();
        [$coursea, $recorda] = $this->course(6);
        [$courseb, $recordb] = $this->course(6);
        $usera = $this->getDataGenerator()->create_and_enrol($coursea, 'editingteacher');
        $userb = $this->getDataGenerator()->create_and_enrol($courseb, 'editingteacher');
        $GLOBALS['DB']->set_field('course_modules', 'visible', 1, ['course' => $coursea->id]);
        $GLOBALS['DB']->execute("UPDATE {assign} SET name = 'SecretA' WHERE course = ?", [$coursea->id]);
        rebuild_course_cache((int) $coursea->id, true);

        \cache_helper::purge_all();
        $this->setUser($usera);
        [, , $htmla] = $this->render($coursea, $recorda);
        $this->setUser($userb);
        [, , $htmlb] = $this->render($courseb, $recordb);

        $this->assertStringContainsString('SecretA', $htmla);
        $this->assertStringNotContainsString('SecretA', $htmlb);
        foreach (['caldata', 'textscan'] as $definition) {
            $cache = \cache::make('local_coursectrl', $definition);
            foreach ([$coursea->id, $courseb->id, $usera->id, $userb->id] as $key) {
                $value = json_encode($cache->get($key));
                $this->assertStringNotContainsString('SecretA', $value, "$definition:$key");
                $this->assertStringNotContainsString('"userid"', $value, "$definition:$key");
            }
        }
    }
}
