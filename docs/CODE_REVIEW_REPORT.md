# Code Review Report

## Scope

- Skills used: `laravel-best-practices` and `review-static-analysis` (read-only), plus `review-feature` for architecture and maintainability.
- Focus: architecture, naming and conventions, authorization structure, validation placement, response shape, and code consistency.
- Method: code reading of controllers, form requests, models and routes, checked against the current code at the base commit. Items marked "reported" come from a skill report and were not all rechecked line by line.

## Tooling status

- Static analysis: PHPStan with Larastan is installed as a dev dependency (`composer.json`). There is no `phpstan.neon` in the repo; the runs used a temporary config covering `app`, `routes` and `database`.
- The `review-feature` run for this report was done from the code without the skill installed in that environment. Treat its findings as a manual review.

## Findings

| # | Finding | Verdict | Severity | Status |
|---|---|---|---|---|
| 1 | Class and file are named `taskController` (lowercase). Naming convention only. The current file, class, and import are consistent, so nothing fails on Linux. | Confirmed in the code | Low | Open. Rename to `TaskController` and update the route import. |
| 2 | Ownership is enforced by hand-written queries (`whereHas`, `findOrFail`) in every controller, with no Policies. `authorize()` returns `true` in the form requests. | Confirmed in the code. Design concern, no current bypass. | Medium | Open. Proposed: `ProjectPolicy` and `TaskPolicy`, then remove the duplicated `findOwnedTask` helper. |
| 3 | The web task index reads `status`, `project_id` and `search` from the request without validation. The API validates the same filters. | Confirmed in the code | Low | Open. Proposed: an index request class shared by the web and API. |
| 4 | `create()` reads `project_id` with the global `request()` helper instead of the injected `$request`. The selected value is not checked against the user's projects. | Confirmed in the code. Only affects the form's default selection. | Low | Open. |
| 5 | The API controllers validate inline. These rules duplicate the form requests, and the status list is repeated in several places. | Confirmed in the code | Low | Open. Proposed: shared form requests and a `TaskStatus` enum. |
| 6 | Status values are magic strings, and the migration default (`'pending'`) differs in case from the values the application uses. | Confirmed; see `DATABASE_REPORT.md` item 4. | Low | Open. |
| 7 | The API returns raw Eloquent models through `response()->json()`, with no API Resources and no versioning. The login response returns the whole user. | Confirmed in the code | Low | Open. Proposed: `ProjectResource` and `TaskResource`. |
| 8 | API controller methods have no return types. | Confirmed in the code | Info | Open. |
| 9 | Lazy loading is not guarded in `AppServiceProvider`. | Confirmed in the code | Info | Open. Covered in `PERFORMANCE_REPORT.md`. |
| 10 | The API project delete skipped the "has tasks" check that the web controller performs. | Confirmed and reproduced by a test | Medium | Fixed in `ec2cc8e`. |
| 11 | Leading blank line before `<?php` in the route files. | Confirmed with `od -c` | Low | Fixed in `37bbadf`. |
| 12 | A stray empty file named `get(['id'` was committed in the root directory. | Confirmed with `git log` | Low | Fixed in `d2895ef`. |
| 13 | The migration `2026_12_10_052111_add_user_id_to_projects_table.php` has a blank line before `<?php`. Same defect as item 11. Blade files were excluded because they are not PHP headers. | Confirmed in the code | Low | Open. |
| 14 | `User` used the `MustVerifyEmail` trait (inherited from the framework base class) but did not implement the `Illuminate\Contracts\Auth\MustVerifyEmail` interface. PHPStan flagged `VerifyEmailController.php:22` because `Verified` documents that interface. Type-level issue only: the `Verified` constructor parameter is untyped, so no `TypeError` occurs. The route `verification.verify` is registered and covered by `EmailVerificationTest`. No route uses the `verified` middleware. | Confirmed by reading the code and `Verified.php` | Info | Fixed: `User` now implements the interface. PHPStan level 5 dropped from 9 to 8 errors; tests unchanged. |

## Checked, no issue found

- Web controllers use form requests for create and update, and use `validated()` for writes.
- Mass assignment is guarded with `$fillable`. Projects and tasks are created through their relations.
- Lists use pagination and eager loading for the main lists. The project show page loads all tasks (`ProjectController.php:47`), and the project dropdowns are unbounded.

## Not verified

- PHPStan with Larastan ran at levels 5, 6 and 7. Level 5: 9 errors before, 8 after. Level 6: 28 before, 27 after. Level 7: 28 before, 27 after. Remaining errors are mostly missing generics on model relations (which produce undefined-method reports on `tasks()`), missing return types on API controllers, untyped arrays, three `env()` calls in `LargeDatasetSeeder`, and `ScopeAuthorizable::revoke()` in `Api/AuthController`. Only the first five level-5 errors were checked against the code; the other four were not. The test suite (90 tests) passed before and after the change.

## Priority

1. Item 2 (Policies), because it removes the ownership logic duplicated across controllers.
2. Item 6 (status enum), which also fixes the data mismatch in `DATABASE_REPORT.md`.
3. Items 1, 3 and 4 (naming and validation consistency).
4. Items 5, 7 and 8 (convention work), after the above.
