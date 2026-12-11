# Security Report

## Scope

- Skill used: `review-security` (read-only; no files modified during the review).
- Focus: authorization, validation and mass assignment, SQL injection, XSS, CSRF, configuration.
- Method: code reading of routes, controllers, form requests, models and migrations, then verification of each finding against the code and the test suite.
- Line numbers refer to the code at commit `057eb0f` (the base of this repository). Check them against your local copy.

## Summary

No high-severity security issues were found. Every query on user-owned data is scoped to the logged-in user, and the test suite contains denial tests for cross-user access on both the web and API routes.

The findings below are hardening or design concerns, with one low-severity item (API login timing).

## Verified findings

| # | Finding | Verdict | Severity | Evidence |
|---|---|---|---|---|
| 1 | `project_id` is in `Task::$fillable` | Partially confirmed. Latent weakness, not exploitable today. | Info | `app/Models/Task.php`. Every write path validates the project against the current user (`StoreTaskRequest`, API rule). Tests `test_user_cannot_create_task_under_another_users_project` and `test_user_cannot_move_task_to_another_users_project` pass. |
| 2 | Web task update passes `project_id` to `update()` without `unset`, unlike `store()` and the API | Partially confirmed. Inconsistent, not exploitable. | Info | `app/Http/Controllers/taskController.php`. The validated rule has already confirmed ownership. |
| 3 | `search` values are not escaped for LIKE wildcards (`%`, `_`) | Partially confirmed. Not SQL injection (values are bound). No cross-user exposure, because the ownership scope is ANDed. | Info | `taskController.php:25` and `ProjectController.php:19` (web controllers). The API `ProjectController@index` has no search. |
| 4 | No Policies; `authorize()` returns `true` in the form requests | Partially confirmed. Design concern. Every action checked is scoped by query (`findOwnedTask`, `user->projects()->findOrFail`). | Info | No `app/Policies` directory. Denial tests exist for view, edit, update and delete on both web and API. |
| 5 | API login returns early for unknown emails, and the throttle is per IP only | Confirmed (Low). Measured: unknown email 1.73 ms versus known email with a wrong password 326.73 ms (median of 30 runs, `BCRYPT_ROUNDS=12`). Same 401 status and same body. | Low | `Api/AuthController@login` and `routes/api.php`, `throttle:5,1`. `BCRYPT_ROUNDS=12` was forced from outside `phpunit.xml` for this measurement; the test configuration itself uses 4. |
| 6 | Profile update resets `email_verified_at` when the email changes | Confirmed. The `User` model implements `MustVerifyEmail` as of `024b518`. No route uses the `verified` middleware. The reset logic is unchanged and still covered by `ProfileTest`. | None | `ProfileController`, `User` model. `ProfileTest` asserts both the reset and the unchanged case. |

## Checked, no issue found

- **Mass assignment:** `Project` fills only `name` and `description`. `User` fills `name`, `email`, `password`. Controllers use `validated()`, not `$request->all()`.
- **SQL injection:** no `DB::raw`, `whereRaw` or `orderByRaw` in the application code. All filters use bindings.
- **Ownership on the API:** both resources sit behind `auth:api`. Every action re-fetches through the user's relation.

## XSS and CSRF

- **XSS:** Confirmed. There is no `{!! !!}` in `resources/views`.
- **CSRF:** Confirmed. Every form has `@csrf`.

## Configuration

- Local `.env` has `APP_DEBUG=true`. The file is gitignored and not committed. Production should set `APP_DEBUG=false`.
- `.env.example:4` (committed) also has `APP_DEBUG=true`.

## Security issue count

Definition: verified findings with severity Low or higher.

| | Count | IDs |
|---|---|---|
| Before the fixes | 1 | SEC-5 |
| After the fixes | 1 | SEC-5 |
| Change | 0% | |

## Tests supporting these conclusions

- 90 passed in the full suite.
- Denial tests: cross-user access to projects and tasks on both web and API (view, edit, update, delete, create under another user's project, move task to another user's project, filter by another user's project).

## Priority

1. Finding 5 (Low): always run a hash check, and throttle per email as well as per IP. Not fixed yet; needs measurement before and after.
2. Findings 1, 2, 4 (Info): hardening. Consider Policies and removing `project_id` from `$fillable`.
3. Finding 3 (Info): escape LIKE wildcards and add `max:255` to search.
4. Finding 6 (None): remove the dead reset logic only if email verification is not planned.
