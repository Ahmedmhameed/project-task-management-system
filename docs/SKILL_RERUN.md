# Skill re-run results

## Commit used

- Run on commit `deac93e`. Base for reference: `057eb0f`.

## Method

- All five runs were done in separate conversations, read-only, on the current tree.
- Only file reads and greps were used. No migration, database command, edit or commit was run during any run.
- `review-static-analysis` ran PHPStan at **level 8**. That level was chosen by the skill, not by the project.
- `laravel-best-practices` read only the headings of most of its rule files. It did not read the test or view bodies (see correction 5).

## Summary

| Skill | Total findings | Medium or higher |
|---|---|---|
| laravel-best-practices | 19 | 1 |
| review-static-analysis (level 8) | 70 | 0 |
| review-feature | 20 | 4 (before correction) |
| review-security | 10 | 0 |
| review-performance | 9 | 2 |

The counts above are as reported by the runs. After the corrections below, review-feature has 19 valid findings (#16 is a false positive) and 2 rated Medium or higher (#1, #2; #3 is downgraded to Low). Those two figures are derived from the correction, not from a new run.

## Per-skill findings

The finding tables for laravel-best-practices, review-static-analysis, review-security and review-performance were produced in separate conversations. They were not available when this file was written, so they are not reproduced here. Only the counts in the summary are recorded, and no per-finding detail is invented. Add those tables from the original run outputs.

### review-feature (20 findings, 4 Medium or higher before correction)

Verified = the cited line was read. "Grep only" = confirmed absent by grep or test-name list, line not read.

| # | Finding | File | Line | Severity | Evidence | Verified |
|---|---|---|---|---|---|---|
| 1 | No tests for API `login` and `logout` (success, 401, validation, throttle, token revocation). | tests/Feature/Api/ (absent); app/Http/Controllers/Api/AuthController.php | 12, 37 | Medium | grep for `api/login`, `api/logout` in tests: nothing | Grep only |
| 2 | No test that unauthenticated API requests are rejected. | tests/Feature/Api/ProjectApiTest.php; TaskApiTest.php | 22; 29 | Medium | `Passport::actingAs($this->user, ['*']);` | Yes |
| 3 | `User` implements `MustVerifyEmail` but no route uses `verified`. | routes/web.php; app/Models/User.php | 7; 18 | Medium (see correction 3) | `Route::middleware('auth')->group(` / `implements MustVerifyEmail` | Yes |
| 4 | API task update and index validation paths untested (invalid status, due_date, project_id on update). | tests/Feature/Api/TaskApiTest.php; Api/TaskController.php | 86; 113-129 | Low | only `test_task_creation_requires_a_title` | Grep only |
| 5 | API project update validation untested. | tests/Feature/Api/ProjectApiTest.php | 66 | Low | `test_project_creation_requires_a_name` | Yes |
| 6 | Web task store has no success-path test; `test_task_belongs_to_a_project` is a model-level check. | tests/Feature/TaskTest.php | 150 | Low | `test_task_belongs_to_a_project` | Grep only |
| 7 | Migration default `'pending'` does not match `'Pending'`. | database/migrations/2026_12_07_050523_create_tasks_table.php | 18 | Low | `->default('pending')` | Yes |
| 8 | Authorization by query scoping, no Policy; both `authorize()` return `true`. | app/Http/Requests/StoreProjectRequest.php; StoreTaskRequest.php | 11; 12 | Low | `return true;` | Yes |
| 9 | `findOwnedTask` duplicated in web and API task controllers. | app/Http/Controllers/taskController.php; Api/TaskController.php | 128; 163 | Low | `private function findOwnedTask(` | Yes |
| 10 | Class and file named `taskController` (not StudlyCase). | app/Http/Controllers/taskController.php | 12 | Low | `class taskController extends Controller` | Yes |
| 11 | `LIKE` search does not escape `%` and `_`; no validation of the search input. | app/Http/Controllers/ProjectController.php; taskController.php | 19; 25 | Low | `'like', '%' . $request->search . '%'` | Yes |
| 12 | Web task index filters `status` and `project_id` are not validated. | app/Http/Controllers/taskController.php | 29-36 | Low | `$query->where('status', $request->status);` | Yes |
| 13 | Web `StoreTaskRequest` does not check `project_id` as an integer. | app/Http/Requests/StoreTaskRequest.php | 24 | Low | `'required',` | Yes |
| 14 | API controllers validate inline; rules and status list duplicated. | app/Http/Controllers/Api/TaskController.php | 17, 73, 119 | Low | `Rule::in(['Pending', 'In Progress', 'Completed'])` | Yes |
| 15 | API returns raw models; login returns the whole `$user`. | app/Http/Controllers/Api/AuthController.php; ProjectController.php | 33; 21 | Low | `'user' => $user,` | Yes |
| 16 | `ProfileController::destroy` deletes the user while projects exist and would throw a foreign-key error. | app/Http/Controllers/ProfileController.php; database/migrations/2026_12_11_100000_add_indexes_to_tasks_table.php | 53; 23 | Medium | `$user->delete();` / `->restrictOnDelete()` | Not verified in the run. **False positive**, see correction 1 |
| 17 | `api/user` closure route returns the whole user; no test. | routes/api.php | 24-26 | Low | `return $request->user();` | Yes |
| 18 | Placeholder tests give no real coverage; no unit tests for models, requests or logic. | tests/Unit/ExampleTest.php | 12 | Low | `test_that_true_is_true` | Yes |
| 19 | `request()` helper used instead of the injected `$request`. | app/Http/Controllers/taskController.php | 56 | Low | `request()->query('project_id')` | Yes |
| 20 | `Project` and `Task` use `$fillable`; `User` uses `#[Fillable]`. Inconsistent. | app/Models/Project.php; Task.php | 11; 10 | Low | `protected $fillable = [` | Yes |

Test files found in that run: ProjectTest, TaskTest, DashboardTest, SearchFilterPaginationTest, ProfileTest, Api/ProjectApiTest, Api/TaskApiTest, six files under Auth/, and the two placeholder ExampleTest files.

## Corrections

1. **review-feature #16 (ProfileController destroy): false positive.** `projects.user_id` is created in `2026_12_10_052111_add_user_id_to_projects_table.php` with `->nullable()->constrained()->nullOnDelete()` (lines 13-17). Deleting a user sets `projects.user_id` to null and does not raise a foreign-key error. The `restrictOnDelete()` the finding cited (line 23 of the index migration) is on `tasks.project_id`, which a user delete does not touch. `$user->delete()` is at `ProfileController.php:53`, as cited. Not a Medium finding. A side effect worth knowing: deleting an account leaves its projects with a null owner, so they become unreachable through the owner-scoped queries. That is orphaned data, not a crash, and it is a separate matter from the finding.
2. **Severity conflict on dashboard counts and project page loads.** review-performance rated them Medium. `docs/PERFORMANCE_REPORT.md` rates them Low (rows 2 and 3). The rating chosen is **Low**. The dashboard issues 8 queries (measured), and the five status counts are different queries. The project page's `load('tasks')` was not measured. Neither has a measured cost at the current data size. The one Medium item that was measured, the unpaginated API list, is already fixed. The review-feature run recorded in this file has no finding on either item, so there is no review-feature rating to reconcile.
3. **review-security #3 (unverified users have full access).** The skill rated it Medium. It is recorded here as **Low (Info)**. No feature depends on a verified email: there is no email-based notification, invitation or sharing, and every record is scoped to its owner. Nothing is exposed by skipping verification. The same issue appeared as review-feature #3 and gets the same rating. Revisit if a feature that relies on a verified address is added.
4. **review-static-analysis counts are at level 8.** They are not comparable to the level 5, 6 and 7 counts in `docs/CODE_REVIEW_REPORT.md`. Higher levels report more, so a count of 70 at level 8 is not a regression against a lower level.
5. **laravel-best-practices read only the headings of most rule files.** It also did not read the test or view bodies. Its 19 findings, and the absence of findings in those areas, should be read with that limit.
