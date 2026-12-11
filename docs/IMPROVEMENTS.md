# Improvements

Measurements are taken from the test suite and the local environment (SQLite in-memory for tests). Each entry lists what was measured before and after the change.

## Fixed

| # | Issue | Commit | Before | After | Verification |
|---|---|---|---|---|---|
| 1 | API project delete returns 500 when the project has tasks (FK `restrictOnDelete`) | ec2cc8e | HTTP 500, `FOREIGN KEY constraint failed` | HTTP 409 with a JSON message | `test_api_cannot_delete_project_with_tasks` fails before and passes after |
| 2 | API project list is unpaginated | a0e627d | 50 rows, 9387 bytes | 15 rows, 2872 bytes (about 69% smaller) | `test_api_project_list_is_paginated` and the full suite |
| 3 | Stray empty file `get(['id'` committed by mistake | d2895ef | File tracked in the repo | Removed | `git ls-files` no longer lists it |
| 4 | Leading blank line before `<?php` in route files | 37bbadf | First byte is `\n` | First bytes are `<?php` | `od -c` check and full suite |

## Not yet addressed

- Dashboard issues the same count query repeatedly (not measured yet).
- Missing index on `tasks(project_id, status)` (needs seed data and `EXPLAIN` before and after).
- API login timing difference for unknown emails (not measured; the review estimate is unconfirmed).
- Authorization is enforced through query scoping and no policies exist (design concern, no current bypass found).

## Test suite

- Before fix 1: 88 passed, 1 failed (the new delete test).
- After fix 1: 89 passed.
- After fix 2: 90 passed (the pagination test added).

Response sizes in bytes come from the test environment and may differ slightly on other machines or in production.
