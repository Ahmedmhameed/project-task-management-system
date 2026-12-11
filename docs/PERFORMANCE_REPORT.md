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

## Not verified

- Index impact on query plans (needs seed data and `EXPLAIN`; see `DATABASE_REPORT.md`).
- The time of the open items (2, 4 and 6).

## Suggested order for the next changes

1. Dashboard grouped count, with a query-count measurement before and after.
2. Paginate the tasks on the project detail page, with a test for more than 10 tasks.
3. Enable `preventLazyLoading` outside production, and run the test suite to confirm it does not break existing pages.
