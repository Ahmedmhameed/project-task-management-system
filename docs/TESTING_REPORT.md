# Testing Report

## Scope

- Skill used: `review-feature` (test coverage section) and `debug-failing-tests` was not used because it modifies code.
- Focus: what the test suite covers, what it does not cover, and how the suite was used to verify the findings.
- Method: the test list from `php artisan test` output, and reading of the test files cited in the findings. Gap claims below are based on the test names that actually ran.

## Test suite baseline

| Run | Result |
|---|---|
| Before any changes (`37bbadf`) | 88 passed, 204 assertions, 3.4 s |
| `37bbadf` with the new delete test, before the fix | 88 passed, 1 failed; failed run assertion count not recorded |
| After the API delete fix (`ec2cc8e`), with its regression test | 89 passed, 206 assertions |
| After the API project pagination fix code (`a0e627d`) | 89 passed, 206 assertions |
| After the pagination regression test (`3209711`) | 90 passed, 214 assertions |
| Current code (`41ca3dc`), SQLite in memory | 90 passed, 214 assertions |

The suite uses SQLite in memory. Foreign-key enforcement is on by default in `config/database.php`, which is why the delete regression test reproduces the production error.

## Coverage by area

| Area | Test files | Tests | Notes |
|---|---|---|---|
| Web authentication (login, registration, password reset, confirmation, verification) | `Auth/*` | 18 | Covers the web flows only. |
| Web projects | `ProjectTest` | 12 | Includes deletion blocked when the project has tasks. |
| Web tasks | `TaskTest` | 15 | Includes cross-user denial and status validation. |
| API projects | `Api/ProjectApiTest` | 11 (9 + 2 added) | Includes cross-user denial, delete blocked with tasks (added), pagination (added). |
| API tasks | `Api/TaskApiTest` | 14 | Includes cross-user denial and filters. |
| Search, filters and pagination (web) | `SearchFilterPaginationTest` | 9 | |
| Dashboard | `DashboardTest` | 4 | Checks counts and that only the user's data appears. |
| Profile | `ProfileTest` | 5 | Includes the email verification reset and the unchanged case. |
| Unit and example | `Unit/ExampleTest`, `Feature/ExampleTest` | 2 | Placeholder tests from the Laravel skeleton. |

## Gaps confirmed from the test list

- **API authentication:** no tests for API login or logout. The `Auth/*` tests cover the web flows only.
- **Unauthenticated access:** only one route is checked (`ExampleTest`: guests are redirected to login). No test sends an unauthenticated request to the API routes or to the other web routes.
- **API task validation:** only "task creation requires a title" is tested. The status rule is tested for the web, not for the API.
- **Login timing and throttling:** no test covers the 5-per-minute throttle or the response time for unknown emails.
- **Search edge cases:** no tests for `%` or `_` in the search value, or for whitespace input.
- **Invalid `due_date` values:** confirmed real gap.
- **Dashboard with the default status:** confirmed real gap. `DashboardTest.php` has four tests, and none cover it.

## Gaps reported by the skill, found false

- **Partial updates (`PATCH` with a single field) on the API:** false positive. `TaskApiTest.php:148-149`, `174` and `190` send `status` only.

## Test data

- Factories exist only for `User`. `Project` and `Task` are created in tests by relation calls. A `ProjectFactory` and a `TaskFactory` would make new tests shorter.

## Recommendations

1. An `AuthApiTest` covering login success, wrong password, unknown email, validation errors, and token revocation on logout.
2. A data-provider test that sends an unauthenticated request to every API route and every protected web route.
3. Validation tests for the API task store and update, using `assertJsonValidationErrors`.
4. Factories for `Project` and `Task`.
5. Escape-aware search tests, after the LIKE fix is applied.

## Not verified

- Only the three skill-reported gaps above were checked against the test files. The rest of the skill's test-gap list was not.
- No code coverage report was generated, so the coverage percentage is unknown.
