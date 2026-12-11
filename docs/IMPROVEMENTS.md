# Improvements

Measurements are taken from the test suite (SQLite in memory) and, for the index work, from separate SQLite files and the local MySQL 8.0.46 database. Each entry lists what was measured before and after the change.

## Fixed

| # | Issue | Commit | Before | After | Verification |
|---|---|---|---|---|---|
| 1 | API project delete returns 500 when the project has tasks (FK `restrictOnDelete`) | ec2cc8e | HTTP 500, `FOREIGN KEY constraint failed`; 1 query | HTTP 409 with a JSON message; 2 queries | `test_api_cannot_delete_project_with_tasks` fails before and passes after |
| 2 | API project list is unpaginated | a0e627d (code), 3209711 (test) | 50 rows, 9387 bytes; median 10.05 ms; peak memory 133,400 B; 1 query | 15 rows, 2872 bytes (-69.4%); median 4.36 ms (-56.6%); peak memory 62,720 B (-53.0%); 2 queries | `test_api_project_list_is_paginated` (added in 3209711, not in a0e627d) and the full suite |
| 3 | Stray empty file `get(['id'` committed by mistake | d2895ef | File tracked in the repo | Removed | `git ls-files` no longer lists it |
| 4 | Leading blank line before `<?php` in route files | 37bbadf | First byte is `\n` | First bytes are `<?php` | `od -c` check and full suite |
| 5 | No way to generate realistic data for query plan measurement | c1667f8 | No large-data seeder | `LargeDatasetSeeder` (100 users, 1,000 projects, 100,000 tasks, `mt_srand(42)`). Not called by `DatabaseSeeder`, so the default seed and the tests are unchanged | Counts printed by the seeder. 90 tests pass |
| 6 | No index on `tasks.project_id` (SQLite) | 0f9e645 | Every task query was `SCAN tasks`. SQLite medians: Q8 17.174 ms, Q11 182.507 ms | Index `tasks(project_id, status)`, plus a `created_at` index that was removed later (row 11). SQLite medians with both indexes: Q8 0.741 ms, Q11 0.76 ms | `EXPLAIN QUERY PLAN` and 50-run medians in `DATABASE_REPORT.md` |
| 7 | The index migration could not be rolled back on MySQL | 96adb43 | `migrate:rollback` failed, because the foreign key on `tasks.project_id` needs an index that starts with `project_id` | `down()` drops the foreign key before the index, then re-adds it | `rollback`, `migrate`, `rollback`, `migrate` succeeded on local MySQL |
| 8 | Seeder timestamps | 519a5ae | `date()` with the PHP default time zone | One UTC helper (`Carbon::createFromTimestampUTC`). It did not fix the root cause on its own: the old code already produced valid strings (200,000 values checked under `UTC` and `Asia/Gaza`, 0 failures) | 100,000 values matched the datetime regex; SQLite `GLOB` count 0 |
| 9 | MySQL error 1292 on a `TIMESTAMP` column while seeding | 14accb7 | Session time zone `SYSTEM` | MySQL connection time zone `+00:00`. The cause is not fully proven (not reproduced directly) | Seeding succeeded with session time zone `+00:00` |
| 10 | No MySQL measurement of the indexes | 5919a48 (simulated baseline withdrawn and replaced in 0170bb6) | Not measured on MySQL | MySQL: a foreign-key index on `tasks.project_id` already existed before the change. The composite `(project_id, status)` index changes the plan for Q2–Q4 and Q7 (median down 41–67% in two runs). Other queries are within run-to-run spread (up to 30%). Q5–Q7 still use temporary table and filesort because no `created_at` index exists. The `IGNORE INDEX` simulation in `5919a48` (Q5 202.725 to 4.572 ms, Q11 346.463 to 1.243 ms, 98–99%) is withdrawn: it compared against a full scan that the real schema never had | Two separate MySQL databases, one with the last migration rolled back and one with the final migration; `EXPLAIN FORMAT=TRADITIONAL` and 50-run medians in `DATABASE_REPORT.md`, MySQL section |
| 11 | `tasks_created_at_index` unused on MySQL | 41ca3dc | Index present. No MySQL plan used it | Removed from the migration. On SQLite, Q5–Q7 go from 1.258, 2.797 and 12.339 ms back to 51.775, 51.975 and 31.73 ms. The MySQL timings in row 10 were taken on the final migration, without the `created_at` index | Local MySQL rebuilt with `migrate:fresh`; `SHOW INDEX FROM tasks` lists only `PRIMARY` and `tasks_project_id_status_index` |
| 12 | `User` did not implement `Illuminate\Contracts\Auth\MustVerifyEmail` (flagged by PHPStan at `VerifyEmailController.php:22`; type-level only) | 024b518 | PHPStan level 5: 9 errors; level 6: 28; level 7: 28 | PHPStan level 5: 8 errors; level 6: 27; level 7: 27. Test suite unchanged | `php artisan test` before and after; route `verification.verify` still registered |
| 13 | API project list cost under load (`GET /api/projects`, N = 1000 projects) | c2baf77 (measurement; code change is row 2) | Concurrency 1: p50 160.9 ms, 251,730 bytes per response | Concurrency 1: p50 23.3 ms, 3,889 bytes per response. Concurrency 10: p50 766.0 → 97.1 ms. Concurrency 50: p50 3,716.2 → 542.4 ms | Local `hey` runs, median of 3 × 30 s, all responses HTTP 200. Localhost, SQLite; see PERFORMANCE_REPORT.md, HTTP load test |

## Not yet addressed

- Dashboard issues five different count queries (`DashboardController.php:21-36`). 8 queries measured in total. Not fixed. Re-run: review-performance flagged it (the review-feature run had no finding on it).
- Project show page loads every task and counts them in PHP (`ProjectController.php:47`; `views/projects/show.blade.php`). Rated Medium by review-performance, Low in `PERFORMANCE_REPORT.md`. Not fixed.
- Response shape differs between list endpoints after row 2: `/api/projects` returns `projects` with `meta`, and `/api/tasks` returns the paginator object. Not fixed; decide whether to unify.
- API login timing difference for unknown emails. Confirmed (Low) as SEC-5 in `SECURITY_REPORT.md`. Timing measured with `BCRYPT_ROUNDS=12` forced: unknown email 1.73 ms versus known email with a wrong password 326.73 ms (median of 30). Not fixed.
- Authorization is enforced through query scoping and no policies exist (design concern, no current bypass found).

## Test suite

- Before fix 1 (`37bbadf`): 88 passed, 204 assertions. With the new delete test added, 88 passed and 1 failed.
- After fix 1 (`ec2cc8e`): 89 passed, 206 assertions.
- After fix 2 code (`a0e627d`): 89 passed, 206 assertions.
- After the pagination test (`3209711`): 90 passed, 214 assertions.
- Current code (`daca708`): 90 passed, 214 assertions (SQLite in memory), from a fresh `php artisan test` run.

Response sizes, response times, memory and query counts come from the test environment (SQLite in memory) and may differ on other machines or in production.
