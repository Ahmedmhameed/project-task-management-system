# Performance Report

## Scope

- Skill used: `review-performance` (read-only; no files modified during the review).
- Focus: query count and N+1, eager loading, pagination, response size, indexes, caching and rendering.
- Method: code reading, plus measurement for the one change that was implemented (API project list pagination).
- Database-level items (indexes, foreign keys, nullable columns) are covered in `DATABASE_REPORT.md`.

## Summary

No N+1 queries were found in the list views. Eager loading (`with('project')`) and `withCount('tasks')` are used where needed. The main real issue was an unpaginated API project list, which is fixed and measured.

Query counts in this report come from reading the code. They were not measured with `DB::listen`, except where stated.

## Findings

| # | Finding | Verdict | Severity | Status |
|---|---|---|---|---|
| 1 | API project list (`Api/ProjectController@index`) returned every project in one response | Confirmed and measured | Medium | Fixed in `a0e627d` (code). Regression test `test_api_project_list_is_paginated` added in `3209711`. Test environment: 50 rows and 9387 bytes before, 15 rows and 2872 bytes after (-69.4%). Median response time 10.05 ms before, 4.36 ms after (-56.6%). Peak memory 133,400 B before, 62,720 B after (-53.0%). Queries 1 before, 2 after. |
| 2 | The project detail page loads every task with `load('tasks')` and renders them all | Reported by the skill, from code reading | Low | Open. Proposed: paginate the tasks on the project page. Not measured. |
| 3 | The dashboard issues several separate count queries for the same user's tasks, plus the recent lists | Reported by the skill. 8 queries measured. The five counts are different queries, not the same one. | Low | Open. No fix was applied. Proposed: one grouped query (`selectRaw('status, count(*)')->groupBy('status')`). |
| 4 | Project dropdowns on task pages load all of the user's projects with no limit | Reported by the skill, from code reading | Info | Open. Acceptable unless a user has many projects. Proposed: select only `id` and `name`. |
| 5 | Project show, edit, update and destroy run a second `findOrFail` after route model binding already loaded the project | Reported by the skill, from code reading. Measured: `projects.show` runs 3 queries (binding, `findOrFail`, `load`). | Info | Open. Small saving per request. |
| 6 | Leading-wildcard `LIKE '%…%'` search cannot use an index and scans the user's rows | Reported by the skill, from code reading | Low | Accepted at the current data size. Revisit if the data grows. |
| 7 | Lazy loading is not guarded (`Model::preventLazyLoading()` is not set) | Reported by the skill | Info | Open. Proposed: enable it outside production, so future N+1 queries fail in development. |

## Checked, no issue found

- **N+1 in list views:** `tasks/index` eager loads `project`. The dashboard's recent tasks do the same. `projects/index` uses `withCount`, not a per-row count.
- **Pagination:** the web project and task lists and the API task list use `paginate(10)` with `withQueryString()`.

## HTTP load test (local, GET /api/projects)

This section is separate from the PHPUnit measurements in finding 1 (10.05 ms, 133,400 B, 9,387 B). Those numbers come from a test environment and are not part of this table.

Setup:

- Localhost only (127.0.0.1), `php artisan serve` with `PHP_CLI_SERVER_WORKERS=4`, SQLite file database, one user with N projects, no tasks.
- Before = commit `a0e627d^` (no pagination). After = commit `a0e627d` (15 per page).
- Load tool: `hey`. Each cell is the median of 3 runs of 30 s, after a 5 s warm-up.
- Every response was HTTP 200 (0 non-200 in all 12 cells).
- Latency values are in ms.
- Raw output was kept outside the repo and is not committed.

| Projects (N) | Concurrency | Server | RPS | p50 | p95 | p99 | Bytes per response |
|---|---|---|---|---|---|---|---|
| 50 | 1 | before | 32.6 | 29.7 | 36.5 | 51.1 | 11956 |
| 50 | 1 | after | 39.4 | 24.7 | 30.5 | 38.0 | 3694 |
| 50 | 10 | before | 71.6 | 120.3 | 263.4 | 344.1 | 11956 |
| 50 | 10 | after | 97.8 | 92.3 | 166.1 | 193.8 | 3694 |
| 50 | 50 | before | 81.1 | 596.6 | 744.0 | 806.7 | 11956 |
| 50 | 50 | after | 98.8 | 490.1 | 610.6 | 716.7 | 3694 |
| 1000 | 1 | before | 6.2 | 160.9 | 175.8 | 223.7 | 251730 |
| 1000 | 1 | after | 41.8 | 23.3 | 26.6 | 37.3 | 3889 |
| 1000 | 10 | before | 13.2 | 766.0 | 1105.6 | 1304.5 | 251730 |
| 1000 | 10 | after | 94.3 | 97.1 | 176.0 | 197.3 | 3889 |
| 1000 | 50 | before | 13.3 | 3716.2 | 3989.9 | 4413.0 | 251730 |
| 1000 | 50 | after | 88.9 | 542.4 | 667.5 | 917.3 | 3889 |

### Change (after vs before)

Computed from the table above.

| Projects (N) | Concurrency | RPS | p50 | p95 | Bytes per response |
|---|---|---|---|---|---|
| 1000 | 1 | +574% | −85.5% | −84.9% | −98.5% |
| 1000 | 10 | +614% | −87.3% | −84.1% | −98.5% |
| 1000 | 50 | +568% | −85.4% | −83.3% | −98.5% |
| 50 | 1 | +20.9% | −16.8% | −16.4% | −69.1% |
| 50 | 10 | +36.6% | −23.3% | −36.9% | −69.1% |
| 50 | 50 | +21.8% | −17.9% | −17.9% | −69.1% |

### Limitations

- One local machine; load generator and server share the CPU; no network latency.
- SQLite, `APP_DEBUG=true` and `APP_ENV=local` from `.env.example`.
- Only the single-page request without `?page=`; zero tasks per project.
- Run-to-run spread, CPU and memory use during load were not measured.
- Other endpoints (dashboard, project show) were not measured.

## Not verified

- Index impact on query plans: measured on SQLite and on local MySQL 8.0.46 with 100,000 tasks (see `DATABASE_REPORT.md`, item 5). SQLite medians fell from 182.507 to 0.76 ms (projects list with task counts) and from 17.174 to 0.741 ms (project filter), measured with both indexes present. A `created_at` index gave SQLite large gains for the dashboard and task list (Q5 52.704 to 1.258 ms and Q6 53.733 to 2.797 ms; Q7 31.502 to 12.339 ms), but it was removed because MySQL did not use it; without it SQLite measured 51.775, 51.975 and 31.73 ms again for Q5, Q6 and Q7. On MySQL, with the two indexes then present ignored to simulate the old state, medians fell from 202.725 to 4.572 ms (dashboard recent tasks), 197.639 to 4.762 ms (task list), 104.953 to 0.978 ms (project filter) and 346.463 to 1.243 ms (projects list with task counts). The MySQL "before" is a simulation: MySQL already has an automatic foreign-key index on `project_id`, so the real gain from this migration is smaller and was not measured. The `created_at` index was not used by any query on MySQL and was removed afterwards; the MySQL timings were not re-measured without it. `exists()` on a project did not change. Not measured: PostgreSQL, users with few tasks, run-to-run spread on MySQL.

- Response time of open items 2 (project page loads all tasks), 4 (unbounded project dropdowns) and 6 (`LIKE '%…%'` search): not measured. The HTTP load test covered only `GET /api/projects`.

## Suggested order for the next changes

1. Dashboard grouped count, with a query-count measurement before and after.
2. Paginate the tasks on the project detail page, with a test for more than 10 tasks.
3. Enable `preventLazyLoading` outside production, and run the test suite to confirm it does not break existing pages.
