# Database Report

## Scope

- Skills used: `review-performance`, `review-static-analysis`, `review-feature` (read-only).
- Focus: foreign keys and delete behaviour, nullable columns, indexes, default values, and test database configuration.
- Method: every item was checked against code, migrations, or tests. Commands used: `cat -n` on the migrations in `database/migrations/` (findings 2, 3, 4, and the absence of any index migration for finding 5), `grep -n "foreign_key" config/database.php` and `grep -n "env " phpunit.xml` (test database configuration), `git show --stat ec2cc8e` and `php artisan test` (finding 1), and `grep` over the controllers and form requests for the hard-coded status strings (finding 6).

## Summary

The most important finding was that deleting a project through the API failed with a 500 error when it had tasks. The foreign key uses `restrictOnDelete`, and the API had no check before deleting. This is fixed in `ec2cc8e` and covered by a regression test.

Other items are design and data-integrity concerns, and they are not yet measured.

## Findings

| # | Finding | Verdict | Severity | Status |
|---|---|---|---|---|
| 1 | API project delete returns 500 when the project has tasks | Confirmed. The migration uses `->constrained()->restrictOnDelete()` on `tasks.project_id`. The test failed with `FOREIGN KEY constraint failed` before the fix. | Medium | Fixed in `ec2cc8e`. HTTP 500 before, 409 now. Queries 1 before, 2 after. Regression test added. |
| 2 | `projects.user_id` is nullable with `nullOnDelete`. Deleting a user leaves their projects with no owner, and they become unreachable through any user query. | Confirmed. Evidence: migration `2026_12_10_052111`, lines 13-17, and `ProfileController.php:53`. | Medium | Open. Proposed: make the column non-nullable after backfilling, and use `cascadeOnDelete` or delete the user's projects explicitly. |
| 3 | `tasks.project_id` is nullable. Tasks with no project are hidden by every `whereHas('project')` query and by the dashboard. | Confirmed. Evidence: migration `2026_12_08_062113`, line 16. | Medium | Open. Proposed: make it non-nullable after backfilling. |
| 4 | Migration default for `tasks.status` is `'pending'`, but the application uses `'Pending'`, `'In Progress'` and `'Completed'`. Tasks created with the default do not appear in any dashboard count. | Confirmed. No application path uses the default, because every create path sends `status`. On MySQL with the default collation the comparison is case-insensitive, so the difference shows only on SQLite. | Low | Open. Proposed: a backed `TaskStatus` enum used by the model cast, validation, migration default and dashboard. |
| 5 | No index on `tasks.project_id`, `status` or `created_at`. The task list filters by status and project and sorts by `created_at`. | Confirmed by `EXPLAIN QUERY PLAN` on 100,000 tasks (SQLite): every task query was a full `SCAN tasks`. See "Query plan measurement" below. | Medium | Fixed by migration `2026_12_11_100000_add_indexes_to_tasks_table.php`: `tasks(project_id, status)` only. A `status` index and a `created_at` index were tried and removed (`created_at`: not used by MySQL). Query plans and timings measured on SQLite and on MySQL 8 (see "MySQL 8 (local)" below). Migration up/down checked on MySQL. |
| 6 | Status strings are hard-coded in several places (controllers, form request, dashboard, views). | Reported by the skills. | Low | Open. Same fix as finding 4. |

## Test database configuration

- `phpunit.xml` uses SQLite in memory (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`).
- `config/database.php` sets `foreign_key_constraints` to `env('DB_FOREIGN_KEYS', true)`, so foreign keys are enforced in tests.
- This is why the delete regression test reproduces the production 500. Tests on SQLite do not catch database-specific differences, such as MySQL index behaviour. Index changes need a check on MySQL.

## Not verified

- Index behaviour on PostgreSQL. The first measurement (SQLite) and the second (MySQL 8) are both below.
- Behaviour for a user with very few tasks. This only mattered for the `created_at` index, which was later removed, so it was not measured.

## Verified directly

- Findings 2, 3 and 4 were checked against the migrations.

## Suggested order

1. Findings 2 and 3 together: make the foreign keys explicit and non-nullable, with a data backfill and a migration that checks for orphan rows first.
2. Finding 4: the `TaskStatus` enum, which also fixes finding 6.
3. Finding 5: done on SQLite. Repeat the check on MySQL before deploying.

## Query plan measurement (item 5)

Setup: `database/seeders/LargeDatasetSeeder.php` (`mt_srand(42)`), 100 users, 1,000 projects, 100,000 tasks. Status split: 39,828 Pending, 30,068 In Progress, 30,104 Completed. 9,941 tasks have no `due_date` and 981 have no `project_id`. Two separate SQLite files, one without and one with the migration. PHP 8.4, one local machine. Timing: 5 warm-up runs, then 50 runs, median of `microtime(true)` around the Eloquent call, user 1 (about 1,000 tasks). The SQL for each plan is the SQL Laravel generated, not hand-written.

Status strings: the code and `StoreTaskRequest` use `Pending`, `In Progress`, `Completed`. The migration default is `pending` (see finding 4). The seeder uses the code strings.

### Results

| Query | Used by | Plan before | Plan after | Median before (ms) | Median before, rerun (ms) | Median after (ms) | Change |
|---|---|---|---|---|---|---|---|
| Q1 dashboard total count | DashboardController.php:24 | `SCAN tasks` | `SCAN tasks USING COVERING INDEX tasks_project_id_status_index` | 53.034 | 52.981 | 42.755 | -19.4% |
| Q2 dashboard Pending count | DashboardController.php:26-28 | `SCAN tasks` | `SCAN tasks USING COVERING INDEX tasks_project_id_status_index` | 35.236 | 34.52 | 24.972 | -29.1% |
| Q3 dashboard In Progress count | DashboardController.php:30-32 | `SCAN tasks` | `SCAN tasks USING COVERING INDEX tasks_project_id_status_index` | 31.387 | 32.771 | 22.558 | -28.1% |
| Q4 dashboard Completed count | DashboardController.php:34-36 | `SCAN tasks` | `SCAN tasks USING COVERING INDEX tasks_project_id_status_index` | 31.321 | 31.635 | 21.752 | -30.6% |
| Q5 dashboard recent 5 tasks | DashboardController.php:46-50 | `SCAN tasks` | `SCAN tasks USING INDEX tasks_created_at_index` | 52.704 | 52.492 | 1.258 | -97.6% |
| Q6 task list page (no filter) | taskController.php:19-40; Api/TaskController.php:32-58 | `SCAN tasks` | `SCAN tasks USING INDEX tasks_created_at_index` | 53.733 | 51.202 | 2.797 | -94.8% |
| Q7 task list page status filter | taskController.php:30; Api/TaskController.php:48 | `SCAN tasks` | `SCAN tasks USING INDEX tasks_created_at_index` | 31.502 | 30.435 | 12.339 | -60.8% |
| Q8 task list page project filter | taskController.php:35; Api/TaskController.php:53 | `SCAN tasks` | `SEARCH tasks USING INDEX tasks_project_id_status_index (project_id=?)` | 17.174 | 17.027 | 0.741 | -95.7% |
| Q9 task list page status+project | taskController.php:30,35; Api/TaskController.php:48,53 | `SCAN tasks` | `SEARCH tasks USING INDEX tasks_project_id_status_index (project_id=? AND status=?)` | 20.099 | 19.495 | 0.71 | -96.5% |
| Q10 task list count project filter | paginate() count for the Q8 filter | `SCAN tasks` | `SEARCH tasks USING COVERING INDEX tasks_project_id_status_index (project_id=?)` | 16.693 | 15.991 | 0.43 | -97.4% |
| Q11 projects withCount(tasks) p15 | ProjectController.php:16; Api/ProjectController.php:16; DashboardController.php:40 | `SCAN tasks` | `SEARCH tasks USING COVERING INDEX tasks_project_id_status_index (project_id=?)` | 182.507 | 174.012 | 0.76 | -99.6% |
| Q12 project tasks()->exists() | ProjectController.php:80; Api/ProjectController.php:89 | `SCAN tasks` | `SEARCH tasks USING INDEX tasks_project_id_status_index (project_id=?)` | 0.442 | 0.459 | 0.436 | -1.4% |

The baseline was run twice. The second run differs from the first by up to 6%, so changes smaller than that are noise.

### Indexes added

- `tasks(project_id, status)`: justified by Q8-Q12, where the baseline plan was `SCAN tasks`. SQLite does not create an index for a foreign key, so `project_id` had none. Q11 is the largest case, because the correlated `count(*)` subquery scanned all of `tasks` for each project.

Tried and removed:

- `tasks(created_at)`: on SQLite the plan used it for Q5-Q7 (`SCAN tasks USING INDEX tasks_created_at_index`, no temp b-tree), and the timings in the table above were measured with it. It was removed because MySQL 8.0.46 did not use it for any of Q1-Q12 (see "MySQL 8 (local)"), so it only added write cost on the project's real database. Re-measured on SQLite after removal (same data, same method, Q5-Q7 only): Q5 51.775 ms, Q6 51.975 ms, Q7 31.73 ms, all back to `SCAN tasks` with `USE TEMP B-TREE FOR ORDER BY`. So the SQLite gains for Q5-Q7 in the table (1.258, 2.797 and 12.339 ms) came only from this index and are gone. Q1-Q4 and Q8-Q12 were not re-measured after the removal; their plans did not use the `created_at` index.

- `tasks(status)`: the plan used it for Q2-Q4 and Q7 (`SEARCH tasks USING INDEX tasks_status_index (status=?)`), but the times did not drop (Q2 35.2 to 39.2 ms, Q3 31.4 to 32.1 ms, Q4 31.3 to 32.5 ms, Q7 31.5 to 33.1 ms). With it removed, the planner uses the composite index as a covering index for those queries, which was faster.
- `tasks(due_date)`: no query filters or sorts by `due_date`, and a plan check with the index showed it unused. Not added.

### Queries where the index did not help, or helped only partly

- Q12 (`exists()` on one project): the plan changed to `SEARCH ... USING INDEX`, but the median stayed at 0.44 ms. The baseline scan stops at the first matching row, so there was little to save here.
- Q1-Q4 (dashboard counts): the plan is still a `SCAN`, now of a covering index. It does not read the table rows, which saves 19-31%, but the work is still proportional to the number of tasks in the table. The `whereHas('project')` query is a correlated subquery per task row, so no index can turn it into a `SEARCH`.
- Q7 (status filter, no project): improved 61% in that run, but only because `created_at` order let the scan stop early. This index was later removed (see "Tried and removed").

### Limitations

- Q5-Q7 on SQLite no longer have an index for the sort after the `created_at` index was removed. Their medians are back to the baseline: 51.775, 51.975 and 31.73 ms (SQLite, measured after the removal).
- Search by title or description (`LIKE '%...%'`) cannot use any of these indexes and was not measured.
- SQLite versus MySQL/PostgreSQL: the plan output format (`SCAN`/`SEARCH`) is SQLite only. MySQL (InnoDB) creates an index on a foreign key column automatically, SQLite and PostgreSQL do not. So on MySQL the `project_id` queries may already have used an index before this migration, and the gain from `(project_id, status)` there is not known. The planner may also choose different plans. The MySQL measurement is in the section "MySQL 8 (local)" below.

### MySQL: rollback of the index migration

The first version of `down()` only dropped the two indexes. On MySQL, `migrate:rollback` failed, because the foreign key `tasks_project_id_foreign` needs an index that starts with `project_id`, and `tasks_project_id_status_index` was the only one (MySQL had dropped the foreign key's own implicit index when the composite index was added). SQLite does not enforce this, so the SQLite-based tests and measurements did not show it.

Fix: `down()` now drops the foreign key, drops both indexes, then recreates the foreign key with `restrictOnDelete()`. Checked on local MySQL with `migrate:rollback`, `migrate`, `migrate:rollback`, `migrate`: all succeeded. After the last `migrate` (with the migration as it was then), `SHOW INDEX FROM tasks` listed `PRIMARY`, `tasks_project_id_status_index` and `tasks_created_at_index`, and the foreign key is `tasks_project_id_foreign` with `RESTRICT` on delete. `php artisan test`: 90 passed. 

Note: all existing migrations were in batch 1, so `migrate:rollback` rolled back every table, not only this migration.

### Full EXPLAIN QUERY PLAN output

```
Q1 dashboard total count
  before:
    SCAN tasks
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)
  after:
    SCAN tasks USING COVERING INDEX tasks_project_id_status_index
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)

Q2 dashboard Pending count
  before:
    SCAN tasks
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)
  after:
    SCAN tasks USING COVERING INDEX tasks_project_id_status_index
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)

Q3 dashboard In Progress count
  before:
    SCAN tasks
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)
  after:
    SCAN tasks USING COVERING INDEX tasks_project_id_status_index
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)

Q4 dashboard Completed count
  before:
    SCAN tasks
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)
  after:
    SCAN tasks USING COVERING INDEX tasks_project_id_status_index
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)

Q5 dashboard recent 5 tasks
  before:
    SCAN tasks
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)
    USE TEMP B-TREE FOR ORDER BY
  after:
    SCAN tasks USING INDEX tasks_created_at_index
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)

Q6 task list page (no filter)
  before:
    SCAN tasks
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)
    USE TEMP B-TREE FOR ORDER BY
  after:
    SCAN tasks USING INDEX tasks_created_at_index
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)

Q7 task list page status filter
  before:
    SCAN tasks
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)
    USE TEMP B-TREE FOR ORDER BY
  after:
    SCAN tasks USING INDEX tasks_created_at_index
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)

Q8 task list page project filter
  before:
    SCAN tasks
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)
    USE TEMP B-TREE FOR ORDER BY
  after:
    SEARCH tasks USING INDEX tasks_project_id_status_index (project_id=?)
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)
    USE TEMP B-TREE FOR ORDER BY

Q9 task list page status+project
  before:
    SCAN tasks
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)
    USE TEMP B-TREE FOR ORDER BY
  after:
    SEARCH tasks USING INDEX tasks_project_id_status_index (project_id=? AND status=?)
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)
    USE TEMP B-TREE FOR ORDER BY

Q10 task list count project filter
  before:
    SCAN tasks
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)
  after:
    SEARCH tasks USING COVERING INDEX tasks_project_id_status_index (project_id=?)
    CORRELATED SCALAR SUBQUERY 1
    SEARCH projects USING INTEGER PRIMARY KEY (rowid=?)

Q11 projects withCount(tasks) p15
  before:
    SCAN projects
    CORRELATED SCALAR SUBQUERY 1
    SCAN tasks
    USE TEMP B-TREE FOR ORDER BY
  after:
    SCAN projects
    CORRELATED SCALAR SUBQUERY 1
    SEARCH tasks USING COVERING INDEX tasks_project_id_status_index (project_id=?)
    USE TEMP B-TREE FOR ORDER BY

Q12 project tasks()->exists()
  before:
    SCAN CONSTANT ROW
    SCALAR SUBQUERY 1
    SCAN tasks
  after:
    SCAN CONSTANT ROW
    SCALAR SUBQUERY 1
    SEARCH tasks USING INDEX tasks_project_id_status_index (project_id=?)

```

### MySQL 8 (local)

Measured on MySQL 8.0.46 (Ubuntu 24.04 package), local, session time zone `+00:00`. Data: 101 users, 1,000 projects, 100,000 tasks (seeded with the seeder in this repo). The queries are the same Q1-Q12 as above, captured from Laravel with `DB::enableQueryLog()` (user_id 2, project_id 1, same for every run). Timing: 5 warm-up runs, then 50 runs, `microtime(true)` around `DB::select()`, median and p95. At the time of this measurement the tasks table had these indexes: `PRIMARY`, `tasks_project_id_status_index`, `tasks_created_at_index` (the last was removed from the migration afterwards). There is no separate foreign-key index.

How "before" was made: the same SQL with `IGNORE INDEX (tasks_project_id_status_index, tasks_created_at_index)` on `tasks`. This is a simulation. No index was dropped and no data was written. It is not the real pre-migration state, see "What this does not show" below.

| Query | tasks access before (IGNORE INDEX) | tasks access after | Median before / after (ms) | p95 before / after (ms) | Change (median) |
|---|---|---|---|---|---|
| Q1 dashboard total count | ALL, key=NULL, rows=99507 | ref, key=tasks_project_id_status_index, rows=101 | 50.749 / 1.028 | 55.658 / 1.539 | -98.0% |
| Q2 dashboard Pending count | ALL, key=NULL, rows=99507 | ref, key=tasks_project_id_status_index, rows=32 | 63.858 / 0.902 | 79.04 / 1.43 | -98.6% |
| Q3 dashboard In Progress count | ALL, key=NULL, rows=99507 | ref, key=tasks_project_id_status_index, rows=32 | 59.2 / 0.829 | 65.952 / 1.292 | -98.6% |
| Q4 dashboard Completed count | ALL, key=NULL, rows=99507 | ref, key=tasks_project_id_status_index, rows=32 | 58.166 / 0.864 | 65.344 / 1.324 | -98.5% |
| Q5 dashboard recent 5 tasks | ALL, key=NULL, rows=99507, Using where; Using filesort | ref, key=tasks_project_id_status_index, rows=101, Using index; Using temporary; Using filesort | 202.725 / 4.572 | 215.897 / 6.937 | -97.7% |
| Q6 task list page (no filter) | ALL, key=NULL, rows=99507, Using where; Using filesort | ref, key=tasks_project_id_status_index, rows=101, Using index; Using temporary; Using filesort | 197.639 / 4.762 | 217.837 / 5.851 | -97.6% |
| Q7 task list page status filter | ALL, key=NULL, rows=99507, Using where; Using filesort | ref, key=tasks_project_id_status_index, rows=32, Using index; Using temporary; Using filesort | 144.936 / 2.107 | 161.647 / 3.145 | -98.5% |
| Q8 task list page project filter | ALL, key=NULL, rows=99507, Using filesort | ref, key=tasks_project_id_status_index, rows=100, Using filesort | 104.953 / 0.978 | 111.265 / 1.517 | -99.1% |
| Q9 task list page status+project | ALL, key=NULL, rows=99507, Using filesort | ref, key=tasks_project_id_status_index, rows=32, Using filesort | 107.942 / 0.806 | 117.067 / 1.635 | -99.3% |
| Q10 task list count project filter | ALL, key=NULL, rows=99507 | ref, key=tasks_project_id_status_index, rows=100 | 35.833 / 0.834 | 64.488 / 1.478 | -97.7% |
| Q11 projects withCount(tasks) p15 | ALL, key=NULL, rows=99507, Using filesort | ref, key=tasks_project_id_status_index, rows=101, Using filesort | 346.463 / 1.243 | 379.815 / 1.794 | -99.6% |
| Q12 project tasks()->exists() | ALL, key=NULL, rows=99507 | ref, key=tasks_project_id_status_index, rows=100 | 0.473 / 0.455 | 0.833 / 0.831 | -3.8% |

The timings were taken before `tasks_created_at_index` was removed. No MySQL plan used that index, so the plans for Q1–Q12 are expected to be unchanged, but the timings were not re-measured after removal.

Status split in the local MySQL data (verified by count): 39,828 Pending, 30,068 In Progress, 30,104 Completed. `due_date` is null in 9,941 tasks and `project_id` in 981.

Run-to-run spread on MySQL was not measured (one run per state), so small differences, such as Q12, are within noise.

Full `EXPLAIN FORMAT=TRADITIONAL` output:

```
Q1 dashboard total count
  before:
    id=1 SIMPLE             table=tasks type=ALL key=NULL rows=99507 Extra=Using where
    id=1 SIMPLE             table=projects type=eq_ref key=PRIMARY rows=1 Extra=Using where
  after:
    id=1 SIMPLE             table=projects type=ref key=projects_user_id_foreign rows=10 Extra=Using index
    id=1 SIMPLE             table=tasks type=ref key=tasks_project_id_status_index rows=101 Extra=Using index

Q2 dashboard Pending count
  before:
    id=1 SIMPLE             table=tasks type=ALL key=NULL rows=99507 Extra=Using where
    id=1 SIMPLE             table=projects type=eq_ref key=PRIMARY rows=1 Extra=Using where
  after:
    id=1 SIMPLE             table=projects type=ref key=projects_user_id_foreign rows=10 Extra=Using index
    id=1 SIMPLE             table=tasks type=ref key=tasks_project_id_status_index rows=32 Extra=Using index

Q3 dashboard In Progress count
  before:
    id=1 SIMPLE             table=tasks type=ALL key=NULL rows=99507 Extra=Using where
    id=1 SIMPLE             table=projects type=eq_ref key=PRIMARY rows=1 Extra=Using where
  after:
    id=1 SIMPLE             table=projects type=ref key=projects_user_id_foreign rows=10 Extra=Using index
    id=1 SIMPLE             table=tasks type=ref key=tasks_project_id_status_index rows=32 Extra=Using index

Q4 dashboard Completed count
  before:
    id=1 SIMPLE             table=tasks type=ALL key=NULL rows=99507 Extra=Using where
    id=1 SIMPLE             table=projects type=eq_ref key=PRIMARY rows=1 Extra=Using where
  after:
    id=1 SIMPLE             table=projects type=ref key=projects_user_id_foreign rows=10 Extra=Using index
    id=1 SIMPLE             table=tasks type=ref key=tasks_project_id_status_index rows=32 Extra=Using index

Q5 dashboard recent 5 tasks
  before:
    id=1 SIMPLE             table=tasks type=ALL key=NULL rows=99507 Extra=Using where; Using filesort
    id=1 SIMPLE             table=projects type=eq_ref key=PRIMARY rows=1 Extra=Using where
  after:
    id=1 SIMPLE             table=projects type=ref key=projects_user_id_foreign rows=10 Extra=Using index; Using temporary; Using filesort
    id=1 SIMPLE             table=tasks type=ref key=tasks_project_id_status_index rows=101 Extra=-

Q6 task list page (no filter)
  before:
    id=1 SIMPLE             table=tasks type=ALL key=NULL rows=99507 Extra=Using where; Using filesort
    id=1 SIMPLE             table=projects type=eq_ref key=PRIMARY rows=1 Extra=Using where
  after:
    id=1 SIMPLE             table=projects type=ref key=projects_user_id_foreign rows=10 Extra=Using index; Using temporary; Using filesort
    id=1 SIMPLE             table=tasks type=ref key=tasks_project_id_status_index rows=101 Extra=-

Q7 task list page status filter
  before:
    id=1 SIMPLE             table=tasks type=ALL key=NULL rows=99507 Extra=Using where; Using filesort
    id=1 SIMPLE             table=projects type=eq_ref key=PRIMARY rows=1 Extra=Using where
  after:
    id=1 SIMPLE             table=projects type=ref key=projects_user_id_foreign rows=10 Extra=Using index; Using temporary; Using filesort
    id=1 SIMPLE             table=tasks type=ref key=tasks_project_id_status_index rows=32 Extra=-

Q8 task list page project filter
  before:
    id=1 SIMPLE             table=projects type=const key=PRIMARY rows=1 Extra=Using filesort
    id=1 SIMPLE             table=tasks type=ALL key=NULL rows=99507 Extra=Using where
  after:
    id=1 SIMPLE             table=projects type=const key=PRIMARY rows=1 Extra=Using filesort
    id=1 SIMPLE             table=tasks type=ref key=tasks_project_id_status_index rows=100 Extra=-

Q9 task list page status+project
  before:
    id=1 SIMPLE             table=projects type=const key=PRIMARY rows=1 Extra=Using filesort
    id=1 SIMPLE             table=tasks type=ALL key=NULL rows=99507 Extra=Using where
  after:
    id=1 SIMPLE             table=projects type=const key=PRIMARY rows=1 Extra=Using filesort
    id=1 SIMPLE             table=tasks type=ref key=tasks_project_id_status_index rows=32 Extra=-

Q10 task list count project filter
  before:
    id=1 SIMPLE             table=projects type=const key=PRIMARY rows=1 Extra=-
    id=1 SIMPLE             table=tasks type=ALL key=NULL rows=99507 Extra=Using where
  after:
    id=1 SIMPLE             table=projects type=const key=PRIMARY rows=1 Extra=-
    id=1 SIMPLE             table=tasks type=ref key=tasks_project_id_status_index rows=100 Extra=Using index

Q11 projects withCount(tasks) p15
  before:
    id=1 PRIMARY            table=projects type=ref key=projects_user_id_foreign rows=10 Extra=Using filesort
    id=2 DEPENDENT SUBQUERY table=tasks type=ALL key=NULL rows=99507 Extra=Using where
  after:
    id=1 PRIMARY            table=projects type=ref key=projects_user_id_foreign rows=10 Extra=Using filesort
    id=2 DEPENDENT SUBQUERY table=tasks type=ref key=tasks_project_id_status_index rows=101 Extra=Using index

Q12 project tasks()->exists()
  before:
    id=1 PRIMARY            table=- type=- key=NULL rows=- Extra=No tables used
    id=2 SUBQUERY           table=tasks type=ALL key=NULL rows=99507 Extra=Using where
  after:
    id=1 PRIMARY            table=- type=- key=NULL rows=- Extra=No tables used
    id=2 SUBQUERY           table=tasks type=ref key=tasks_project_id_status_index rows=100 Extra=Using index

```

#### What the MySQL plans show

- `tasks_project_id_status_index` is used by every query Q1-Q12 in the "after" state. MySQL turns the `whereHas` subquery into a join that starts from `projects` (by `user_id`) and then looks up `tasks` by `project_id`. SQLite (above) scanned `tasks` and probed `projects` per row, so the plans differ.
- `tasks_created_at_index` was not used by any query on MySQL. Q5-Q7 show `Using temporary; Using filesort` in the "after" state. Their time still fell because the `project_id` index limits the rows to be sorted (about 1,000 tasks for this user), not because of `created_at`. On this evidence the `created_at` index has no measured use on MySQL. It was removed from the migration afterwards, and the MySQL timings in this section were not re-measured without it. Since no plan used it, the timings are not expected to change, but that was not checked.
- Q12 (`exists()`): the plan changed from `ALL` to `ref ... Using index`, but the time did not change (0.473 to 0.455 ms, within noise). The full scan stops at the first matching row (project 1 has tasks early in the table).

#### What this does not show

- Before this migration, MySQL (InnoDB) would already have had an automatic index on `tasks.project_id` for the foreign key (the rollback failure above is consistent with this). So the real pre-migration plans for Q1-Q12 probably used that index and were not `ALL`. The `IGNORE INDEX` "before" numbers are therefore an upper bound on the gain from this migration, and the real gain from `(project_id, status)` over the old foreign-key index was not measured. It could only be measured by dropping the index, which was not allowed in this run.
- Q1-Q4 and Q10-Q12 use `Using index` (covering) only because `(project_id, status)` covers them. That benefit over a plain `project_id` index is also not measured.
- Users with few tasks, `LIKE` search, and concurrent load were not measured.

### MySQL findings

1. The index migration could not be rolled back on MySQL. The foreign key on `tasks.project_id` needs an index that starts with `project_id`, and the composite index was the only one. Fixed in `96adb43` (`down()` drops the foreign key, then the indexes, then recreates the foreign key).
2. Seeding failed with `SQLSTATE[22007]: Invalid datetime format: 1292 Incorrect datetime value: '2026-03-28 02:57:27' for column 'created_at'` in the local MySQL session, whose time zone was `SYSTEM`. The column is a `TIMESTAMP`. Fix: the connection time zone was set to `+00:00` in `14accb7`. The cause (a `TIMESTAMP` value falling in a daylight-saving gap of the session time zone) was not reproduced directly. The fix was verified only by a successful seeding run with session time zone `+00:00`.

3. The local MySQL database was rebuilt with `migrate:fresh` using the edited migration and verified with `SHOW INDEX FROM tasks`. It lists `PRIMARY` and `tasks_project_id_status_index` (`project_id`, `status`). `tasks_created_at_index` is absent. The composite index also covers the foreign key on `project_id`, so there is no separate foreign-key index.
