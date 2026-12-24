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

Measured with the real services on 24 December 2026 (same machine, all months of 2027, milliseconds p50 / p95):

| Source | Months answered | Days with entries | Service, per month | Cache, per month |
|---|---|---|---|---|
| OpenHolidays (DE-NW) | 12 of 12 | 96 | 777.0 / 1176.9 | 0.1 / 0.5 |
| Nager.Date (DE) | 12 of 12 | 19 | 0.1 / 120.9 (one request for the year) | 0.1 / 0.1 |

Rendering the block, one due date per day:

| Dates in the course | Sources switched off | Sources in the cache | Cache empty, no service asked |
|---|---|---|---|
| 20 | 42.4 / 54.7 | 42.5 / 50.9 | 43.8 / 57.2 |
| 100 | 63.1 / 79.0 | 60.7 / 71.6 | 58.1 / 70.0 |
| 300 | 70.4 / 84.2 | 72.9 / 82.3 | 72.9 / 81.4 |

The sources make no measurable difference to the page. Asking OpenHolidays while a page is built would cost
about a second per month shown; that is why only the task does it.

`tests/performance/calendar_sources.php` repeats this measurement; the CI runs it against the real services and
keeps the table as an artifact.
