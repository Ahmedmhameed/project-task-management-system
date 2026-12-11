# Improvements

Measurements are taken from the test suite and the local environment (SQLite in-memory for tests). Each entry lists what was measured before and after the change.

## Fixed

| # | Issue | Commit | Before | After | Verification |
|---|---|---|---|---|---|
| 1 | API project delete returns 500 when the project has tasks (FK `restrictOnDelete`) | ec2cc8e | HTTP 500, `FOREIGN KEY constraint failed`; 1 query | HTTP 409 with a JSON message; 2 queries | `test_api_cannot_delete_project_with_tasks` fails before and passes after |
| 2 | API project list is unpaginated | a0e627d (code), 3209711 (test) | 50 rows, 9387 bytes; median 10.05 ms; peak memory 133,400 B; 1 query | 15 rows, 2872 bytes (-69.4%); median 4.36 ms (-56.6%); peak memory 62,720 B (-53.0%); 2 queries | `test_api_project_list_is_paginated` (added in 3209711, not in a0e627d) and the full suite |
| 3 | Stray empty file `get(['id'` committed by mistake | d2895ef | File tracked in the repo | Removed | `git ls-files` no longer lists it |
| 4 | Leading blank line before `<?php` in route files | 37bbadf | First byte is `\n` | First bytes are `<?php` | `od -c` check and full suite |

## Not yet addressed

- Dashboard issues five different count queries (`DashboardController.php:21-36`). 8 queries measured in total. Not fixed.
- Missing index on `tasks(project_id, status)` (needs seed data and `EXPLAIN` before and after).
- API login timing difference for unknown emails. Confirmed (Low) as SEC-5 in `SECURITY_REPORT.md`. Timing measured with `BCRYPT_ROUNDS=12` forced: unknown email 1.73 ms versus known email with a wrong password 326.73 ms (median of 30). Not fixed.
- Authorization is enforced through query scoping and no policies exist (design concern, no current bypass found).

## Test suite

- Before fix 1 (`37bbadf`): 88 passed, 204 assertions. With the new delete test added, 88 passed and 1 failed.
- After fix 1 (`ec2cc8e`): 89 passed, 206 assertions.
- After fix 2 code (`a0e627d`): 89 passed, 206 assertions.
- After the pagination test (`3209711`): 90 passed, 214 assertions.

Response sizes, response times, memory and query counts come from the test environment (SQLite in memory) and may differ on other machines or in production.
