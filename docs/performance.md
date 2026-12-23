# Cost of the block (Dates #9)

Measured on 23 December 2026: Moodle 4.5.17, PHP 8.3, PostgreSQL 16, two cores, PHP's built-in server.
Times are for comparison on the same machine; the numbers of queries do not depend on the machine.

## Course page with and without the block

Time to the first byte of `course/view.php` for an editing teacher, milliseconds p50 / p95, 30 warm and 7
cold requests. Courses with pages, assignments and quizzes in turn, one date per day. Cold: course cache and
calendar cache emptied before each request.

| Activities | Without, warm | With, warm | Without, cold | With, cold |
|---|---|---|---|---|
| 20 | 172 / 176 | 203 / 213 | 183 / 194 | 208 / 221 |
| 100 | 175 / 179 | 226 / 235 | 199 / 206 | 249 / 253 |
| 300 | 189 / 194 | 279 / 290 | 241 / 248 | 325 / 346 |

## Rendering the block alone

| Activities | Queries, cold | Queries, warm | Limit in the test, cold / warm |
|---|---|---|---|
| 20 | 109 | 44 | 135 / 53 |
| 100 | 327 | 103 | 393 / 124 |
| 300 | 860 | 235 | 1031 / 282 |

`tests/performance_test.php` repeats this measurement, prints the times and fails above the limits. Several
blocks on a page share one reading of the dates.

## Calendar sources

Holidays come from the cache of `local_coursectrl`, which a scheduled task fills. A page never waits for an
external service. When a source has no answer or fails, the event list stays complete and a sentence says that
the calendar cannot be shown. The cache holds no data of persons or courses; the same test checks this with
two teachers in two courses.
