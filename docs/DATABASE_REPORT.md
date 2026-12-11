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
| 5 | No index on `tasks.status` or `created_at`. The task list filters by status and sorts by `created_at`. | Reported by the skill. Not measured. | Low | Open. Needs seed data and `EXPLAIN` before and after. Proposed: composite indexes such as `tasks(project_id, status)` and `tasks(project_id, created_at)`. |
| 6 | Status strings are hard-coded in several places (controllers, form request, dashboard, views). | Reported by the skills. | Low | Open. Same fix as finding 4. |

## Test database configuration

- `phpunit.xml` uses SQLite in memory (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`).
- `config/database.php` sets `foreign_key_constraints` to `env('DB_FOREIGN_KEYS', true)`, so foreign keys are enforced in tests.
- This is why the delete regression test reproduces the production 500. Tests on SQLite do not catch database-specific differences, such as MySQL index behaviour. Index changes need a check on MySQL.

## Not verified

- The index impact on query plans (no `EXPLAIN` run on realistic data).

## Verified directly

- Findings 2, 3 and 4 were checked against the migrations.

## Suggested order

1. Findings 2 and 3 together: make the foreign keys explicit and non-nullable, with a data backfill and a migration that checks for orphan rows first.
2. Finding 4: the `TaskStatus` enum, which also fixes finding 6.
3. Finding 5: indexes, measured with `EXPLAIN` on seed data of at least tens of thousands of rows.
