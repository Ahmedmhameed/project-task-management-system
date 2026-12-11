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

The tables for laravel-best-practices, review-static-analysis, review-security and review-performance are under "Full findings tables" at the end of this file. The review-feature table is below.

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
2. **Severity conflict on dashboard counts and project page loads.** The review-performance run rated both Medium. docs/PERFORMANCE_REPORT.md rates them Low. The run's rating is kept in the table; the reconciled rating is Low, because the project page load is bounded by the user's own project size. The dashboard issues 8 queries (measured), and the five status counts are different queries. The project page's `load('tasks')` was not measured. Neither has a measured cost at the current data size. The one Medium item that was measured, the unpaginated API list, is already fixed. The review-feature run recorded in this file has no finding on either item, so there is no review-feature rating to reconcile.
3. **review-security #3 (unverified users have full access).** The run rated it Low (kept in the review-security table). It is re-rated here as **Info**. No feature depends on a verified email: there is no email-based notification, invitation or sharing, and every record is scoped to its owner. Nothing is exposed by skipping verification. The same issue appeared as review-feature #3 and gets the same rating. Revisit if a feature that relies on a verified address is added.
4. **review-static-analysis counts are at level 8.** They are not comparable to the level 5, 6 and 7 counts in `docs/CODE_REVIEW_REPORT.md`. Higher levels report more, so a count of 70 at level 8 is not a regression against a lower level.
5. **laravel-best-practices read only the headings of most rule files.** It also did not read the test or view bodies. Its 19 findings, and the absence of findings in those areas, should be read with that limit.

## Full findings tables

### laravel-best-practices (19 findings)

| # | Finding | File | Line | Severity | Evidence | Verified |
|---|---|---|---|---|---|---|
| 1 | The project page loads every task and counts/filters them in PHP instead of in SQL | app/Http/Controllers/ProjectController.php; resources/views/projects/show.blade.php | 47; 48-63 | Medium | `$project->load('tasks');` and `$project->tasks->where('status', 'Pending')->count()` | Yes |
| 2 | Tasks migration defaults status to `pending`, but the app only accepts `Pending`, `In Progress` and `Completed` | database/migrations/2026_12_07_050523_create_tasks_table.php | 18 | Low | `->default('pending')` | Yes |
| 3 | `tasks.project_id` and `projects.user_id` are nullable, so rows can exist with no owner and be unreachable through the owner-scoped queries | database/migrations/add_project_id_to_tasks_table.php; database/migrations/2026_12_10_052111_add_user_id_to_projects_table.php | 16; 14 | Low | `->nullable()` with `->nullOnDelete()` | Yes |
| 4 | The migration file starts with a blank line before `<?php`, which emits stray output | database/migrations/2026_12_10_052111_add_user_id_to_projects_table.php | 1-2 | Low | line 1 is empty, line 2 is `<?php` | Yes |
| 5 | No policies or `authorize()` calls exist. Both form requests return `true`, and ownership is enforced only through hand-written query scoping | app/Http/Requests/StoreProjectRequest.php; app/Http/Requests/StoreTaskRequest.php | 11; 12 | Low | `return true;` | Yes |
| 6 | Route-model-bound models are re-fetched by id, which defeats implicit binding | app/Http/Controllers/ProjectController.php; app/Http/Controllers/taskController.php | 44-45, 54-55, 64-65, 77-78; 128-132 | Low | `->findOrFail($project->id)` | Yes |
| 7 | The API controllers take `string $id` and call `findOrFail` instead of using model binding | app/Http/Controllers/Api/ProjectController.php | 50, 63, 83 | Low | `public function show(Request $request, string $id)` | Yes |
| 8 | The controller class and file are named `taskController` in lowercase, which breaks StudlyCase naming | app/Http/Controllers/taskController.php; routes/web.php | 12; 6 | Low | `class taskController extends Controller` | Yes. Only the headings of style.md were read |
| 9 | Search terms go into `LIKE` with unescaped `%` and `_` wildcards. The leading `%` also prevents index use | app/Http/Controllers/taskController.php; app/Http/Controllers/Api/TaskController.php; app/Http/Controllers/ProjectController.php | 25; 41-42; 19 | Low | `'like', '%' . $request->search . '%'` | Yes |
| 10 | The dashboard runs four separate count queries on the same task set, where one grouped query would do | app/Http/Controllers/DashboardController.php | 24-36 | Low | `(clone $userTasks)->where('status', 'Pending')->count()` | Yes |
| 11 | `preventLazyLoading` is not enabled in `AppServiceProvider::boot()` | app/Providers/AppServiceProvider.php | 20-23 | Low | `public function boot(): void { // }` | Yes |
| 12 | The status list and the validation rules are repeated in four or more places with no enum or constant | app/Http/Controllers/Api/TaskController.php; app/Http/Requests/StoreTaskRequest.php | 17-21, 73, 119; 20 | Low | `Rule::in(['Pending', 'In Progress', 'Completed'])` | Yes |
| 13 | The API validates inline and repeats the rules that the web form requests already hold | app/Http/Controllers/Api/ProjectController.php; app/Http/Controllers/Api/TaskController.php | 34-37, 65-68; 68-82 | Low | `$request->validate([` | Yes. Severity is a judgement call |
| 14 | The API returns raw models and paginator output with no API Resources | app/Http/Controllers/Api/TaskController.php; app/Http/Controllers/Api/AuthController.php | 60-62; 33 | Low | `'tasks' => $tasks` and `'user' => $user` | Yes. `$hidden` keeps the password out of the response |
| 15 | Only login is throttled, and only by IP. The other API routes have no limiter | routes/api.php | 11-12 | Low | `->middleware('throttle:5,1')` | Yes. No API throttle found in bootstrap/app.php read |
| 16 | Login skips `Hash::check` when the user does not exist, which makes email enumeration by timing possible | app/Http/Controllers/Api/AuthController.php | 21 | Low | `if (! $user \|\| ! Hash::check(...` | Yes |
| 17 | `project_id` is in `Task::$fillable`, so it can be mass-assigned. Current paths validate ownership | app/Models/Task.php | 15 | Low | `'project_id',` | Yes |
| 18 | Ordering is `latest()` only, with no tiebreaker, which gives non-deterministic pagination on equal timestamps | app/Http/Controllers/ProjectController.php; app/Http/Controllers/taskController.php | 22; 38 | Low | `$query->latest()->paginate(10)` | Line verified. Rule body not read |
| 19 | `description` is validated as `nullable\|string` with no `max` | app/Http/Requests/StoreProjectRequest.php; app/Http/Requests/StoreTaskRequest.php | 18; 19 | Low | `'description' => 'nullable\|string'` | Yes |

### review-static-analysis (70 findings, PHPStan level 8, all Low)

Run at level 8, chosen by the skill. Not comparable to level 5, 6 or 7 counts in docs/CODE_REVIEW_REPORT.md.

| # | Finding | File | Line | Severity | Evidence |
|---|---|---|---|---|---|
| 1 | Missing return type | app/Http/Controllers/Api/AuthController.php | 12 | Low | `public function login(Request $request)` |
| 2 | Missing return type | app/Http/Controllers/Api/AuthController.php | 37 | Low | `public function logout(Request $request)` |
| 3 | `user()` may be null | app/Http/Controllers/Api/AuthController.php | 39 | Low | `$request->user()->token()` |
| 4 | `revoke()` on `ScopeAuthorizable\|null` | app/Http/Controllers/Api/AuthController.php | 41 | Low | `$token->revoke();` |
| 5 | Missing return type | app/Http/Controllers/Api/ProjectController.php | 12 | Low | `public function index(Request $request)` |
| 6 | `user()` may be null | app/Http/Controllers/Api/ProjectController.php | 15 | Low | `->projects()` |
| 7 | Missing return type | app/Http/Controllers/Api/ProjectController.php | 32 | Low | `public function store(Request $request)` |
| 8 | `user()` may be null | app/Http/Controllers/Api/ProjectController.php | 40 | Low | `->projects()` |
| 9 | Missing return type | app/Http/Controllers/Api/ProjectController.php | 50 | Low | `public function show(Request $request, string $id)` |
| 10 | `user()` may be null | app/Http/Controllers/Api/ProjectController.php | 53 | Low | `->projects()` |
| 11 | Missing return type | app/Http/Controllers/Api/ProjectController.php | 63 | Low | `public function update(...)` |
| 12 | `user()` may be null | app/Http/Controllers/Api/ProjectController.php | 71 | Low | `->projects()` |
| 13 | Missing return type | app/Http/Controllers/Api/ProjectController.php | 83 | Low | `public function destroy(...)` |
| 14 | `user()` may be null | app/Http/Controllers/Api/ProjectController.php | 86 | Low | `->projects()` |
| 15 | `tasks()` undefined on `Model` (untyped result) | app/Http/Controllers/Api/ProjectController.php | 89 | Low | `$project->tasks()->exists()` |
| 16 | Missing return type | app/Http/Controllers/Api/TaskController.php | 13 | Low | `public function index(Request $request)` |
| 17 | `user()` may be null | app/Http/Controllers/Api/TaskController.php | 26 | Low | `$request->user()->id` |
| 18 | Nullable `$user->id` | app/Http/Controllers/Api/TaskController.php | 33 | Low | `$user->id` |
| 19 | Missing return type | app/Http/Controllers/Api/TaskController.php | 66 | Low | `public function store(Request $request)` |
| 20 | `user()` may be null | app/Http/Controllers/Api/TaskController.php | 80 | Low | `$request->user()->id` |
| 21 | `user()` may be null | app/Http/Controllers/Api/TaskController.php | 85 | Low | `->projects()` |
| 22 | `tasks()` undefined on `Collection\|Model` | app/Http/Controllers/Api/TaskController.php | 90 | Low | `$project->tasks()->create($validated)` |
| 23 | Missing return type | app/Http/Controllers/Api/TaskController.php | 99 | Low | `public function show(...)` |
| 24 | Missing return type | app/Http/Controllers/Api/TaskController.php | 109 | Low | `public function update(...)` |
| 25 | `user()` may be null | app/Http/Controllers/Api/TaskController.php | 127 | Low | `$request->user()->id` |
| 26 | `user()` may be null | app/Http/Controllers/Api/TaskController.php | 134 | Low | `->projects()` |
| 27 | Missing return type | app/Http/Controllers/Api/TaskController.php | 151 | Low | `public function destroy(...)` |
| 28 | Nullable `$user->id` | app/Http/Controllers/Api/TaskController.php | 168 | Low | `$user->id` |
| 29 | `user()` may be null | app/Http/Controllers/Auth/ConfirmablePasswordController.php | 28 | Low | `$request->user()->email` |
| 30 | `user()` may be null | app/Http/Controllers/Auth/EmailVerificationNotificationController.php | 16 | Low | `->hasVerifiedEmail()` |
| 31 | `user()` may be null | app/Http/Controllers/Auth/EmailVerificationNotificationController.php | 20 | Low | `->sendEmailVerificationNotification()` |
| 32 | `user()` may be null | app/Http/Controllers/Auth/EmailVerificationPromptController.php | 17 | Low | `->hasVerifiedEmail()` |
| 33 | `user()` may be null | app/Http/Controllers/Auth/PasswordController.php | 23 | Low | `$request->user()->update([` |
| 34 | `user()` may be null | app/Http/Controllers/Auth/VerifyEmailController.php | 17 | Low | `->hasVerifiedEmail()` |
| 35 | `user()` may be null | app/Http/Controllers/Auth/VerifyEmailController.php | 21 | Low | `->markEmailAsVerified()` |
| 36 | `Verified` event expects `MustVerifyEmail`, gets `User\|null` | app/Http/Controllers/Auth/VerifyEmailController.php | 22 | Low | `event(new Verified($request->user()))` |
| 37 | Nullable `$user->id` | app/Http/Controllers/DashboardController.php | 17 | Low | `$user->id` |
| 38 | Nullable `$user` | app/Http/Controllers/DashboardController.php | 21 | Low | `$user->projects()->count()` |
| 39 | Nullable `$user` | app/Http/Controllers/DashboardController.php | 39 | Low | `$user->projects()` |
| 40 | `user()` may be null | app/Http/Controllers/ProfileController.php | 29 | Low | `->fill($request->validated())` |
| 41 | `user()` may be null | app/Http/Controllers/ProfileController.php | 31 | Low | `->isDirty('email')` |
| 42 | `user()` may be null | app/Http/Controllers/ProfileController.php | 32 | Low | `->email_verified_at = null;` |
| 43 | `user()` may be null | app/Http/Controllers/ProfileController.php | 35 | Low | `->save();` |
| 44 | Nullable `$user` | app/Http/Controllers/ProfileController.php | 53 | Low | `$user->delete();` |
| 45 | `user()` may be null | app/Http/Controllers/ProjectController.php | 15 | Low | `$request->user()->projects()` |
| 46 | `user()` may be null | app/Http/Controllers/ProjectController.php | 36 | Low | `->projects()->create(...)` |
| 47 | `user()` may be null | app/Http/Controllers/ProjectController.php | 44 | Low | `$request->user()->projects()` |
| 48 | `user()` may be null | app/Http/Controllers/ProjectController.php | 54 | Low | `$request->user()->projects()` |
| 49 | `user()` may be null | app/Http/Controllers/ProjectController.php | 64 | Low | `$request->user()->projects()` |
| 50 | `user()` may be null | app/Http/Controllers/ProjectController.php | 77 | Low | `$request->user()->projects()` |
| 51 | `tasks()` undefined on `Model` | app/Http/Controllers/ProjectController.php | 80 | Low | `$project->tasks()->exists()` |
| 52 | Nullable `$user->id` | app/Http/Controllers/taskController.php | 20 | Low | `$user->id` |
| 53 | Nullable `$user` | app/Http/Controllers/taskController.php | 43 | Low | `$user->projects()` |
| 54 | `user()` may be null | app/Http/Controllers/taskController.php | 52 | Low | `$request->user()->projects()` |
| 55 | `user()` may be null | app/Http/Controllers/taskController.php | 69 | Low | `$request->user()->projects()` |
| 56 | `tasks()` undefined on `Model` | app/Http/Controllers/taskController.php | 75 | Low | `$project->tasks()->create($validated)` |
| 57 | `user()` may be null | app/Http/Controllers/taskController.php | 85 | Low | `$request->user()->projects()` |
| 58 | `user()` may be null | app/Http/Controllers/taskController.php | 131 | Low | `$request->user()->id` |
| 59 | `user()` may be null | app/Http/Requests/ProfileUpdateRequest.php | 27 | Low | `->ignore($this->user()->id)` |
| 60 | `rules()` array has no value type | app/Http/Requests/StoreProjectRequest.php | 14 | Low | `public function rules(): array` |
| 61 | `rules()` array has no value type | app/Http/Requests/StoreTaskRequest.php | 15 | Low | `public function rules(): array` |
| 62 | `user()` may be null | app/Http/Requests/StoreTaskRequest.php | 26 | Low | `$this->user()->id` |
| 63 | `HasMany` generics missing | app/Models/Project.php | 16 | Low | `public function tasks(): HasMany` |
| 64 | `BelongsTo` generics missing | app/Models/Project.php | 21 | Low | `public function user(): BelongsTo` |
| 65 | `BelongsTo` generics missing | app/Models/Task.php | 25 | Low | `public function project(): BelongsTo` |
| 66 | `HasMany` generics missing | app/Models/User.php | 23 | Low | `public function projects(): HasMany` |
| 67 | `env()` outside config | database/seeders/LargeDatasetSeeder.php | 30 | Low | `env('LARGE_USERS', 100)` |
| 68 | `env()` outside config | database/seeders/LargeDatasetSeeder.php | 31 | Low | `env('LARGE_PROJECTS_PER_USER', 10)` |
| 69 | `env()` outside config | database/seeders/LargeDatasetSeeder.php | 32 | Low | `env('LARGE_TASKS_PER_PROJECT', 100)` |
| 70 | `$rows` array has no value type | database/seeders/LargeDatasetSeeder.php | 118 | Low | `insertChunked(string $table, array $rows)` |

### review-security (10 findings)

| # | Finding | File | Line | Severity | Evidence | Verified |
|---|---|---|---|---|---|---|
| 1 | API login skips `Hash::check` when the user does not exist, which makes email enumeration by timing possible | app/Http/Controllers/Api/AuthController.php | 21 | Low | `if (! $user \|\| ! Hash::check(...` | Yes |
| 2 | API login returns the whole `User` model. `password` and `remember_token` are hidden, but other columns would be exposed | app/Http/Controllers/Api/AuthController.php | 33 | Low | `'user' => $user,` | Yes |
| 3 | API returns raw models and paginators instead of API Resources | app/Http/Controllers/Api/TaskController.php | 62 | Low | `'tasks' => $tasks,` | Yes |
| 4 | Same raw-model issue for projects | app/Http/Controllers/Api/ProjectController.php | 45 | Low | `'project' => $project,` | Yes |
| 5 | `MustVerifyEmail` is implemented, but no `verified` middleware is on the app routes, so unverified users get full access | routes/web.php | 9 | Low | `Route::middleware('auth')->group(` | Yes |
| 6 | The authenticated API routes have no rate limit. Only `/login` has `throttle:5,1`, which limits by IP | routes/api.php | 17 | Low | `->middleware('auth:api');` | Yes for api.php. bootstrap/app.php checked by grep only |
| 7 | Web task filters are not validated. `search` is put into a LIKE pattern without escaping `%` or `_` | app/Http/Controllers/taskController.php | 29 | Low | `$query->where('status', $request->status);` | Yes |
| 8 | `project_id` is in the mass-assignable list. Controllers mitigate this with an ownership-scoped `exists` rule and `findOrFail` | app/Models/Task.php | 15 | Low | `'project_id',` | Yes |
| 9 | Authorization relies on hand-written scoped queries with no Policies or Gates. Not default-deny | app/Http/Controllers/taskController.php | 128 | Low | `private function findOwnedTask(` | Yes |
| 10 | `.env.example` ships `APP_DEBUG=true` and `SESSION_ENCRYPT=false`. Template defaults, not a committed secret | .env.example | 4 | Low | `APP_DEBUG=true` | Yes for APP_DEBUG. SESSION_ENCRYPT seen in grep only |

### review-performance (9 findings)

| # | Finding | File | Line | Severity | Evidence | Verified |
|---|---|---|---|---|---|---|
| 1 | The dashboard runs five separate task queries (four counts plus one list). The four counts could be one grouped aggregate | app/Http/Controllers/DashboardController.php | 16, 24, 26, 30, 34 | Medium | `(clone $userTasks)->where('status', 'Pending')->count()` | Yes |
| 2 | The project page loads every task with no pagination. The view runs four `->where(...)->count()` calls over the in-memory collection | app/Http/Controllers/ProjectController.php (resources/views/projects/show.blade.php) | 47 (view 48, 53, 58, 63, 80) | Medium | `$project->load('tasks');` and `$project->tasks->where('status', 'Pending')->count()` | Yes |
| 3 | Ownership is checked with `whereHas('project', …)` instead of a join or `whereIn`. Repeated in four places | app/Http/Controllers/taskController.php; app/Http/Controllers/Api/TaskController.php | 19, 130; 32, 167 | Low | `Task::whereHas('project', function ($projectQuery) …` | Yes |
| 4 | Searches use a leading-wildcard `LIKE`, which can't use an index | app/Http/Controllers/taskController.php; ProjectController.php; Api/TaskController.php | 25; 19; 41-42 | Low | `where('title', 'like', '%' . $request->search . '%')` | Yes |
| 5 | Project dropdowns fetch every column of every project with no limit or `select` | app/Http/Controllers/taskController.php | 43, 52, 85 | Low | `$user->projects()->orderBy('name')->get();` | Yes |
| 6 | Route model binding already loads the model, then the controller loads it a second time | app/Http/Controllers/ProjectController.php; taskController.php | 44, 54, 64, 77; 130-132 | Low | `$request->user()->projects()->findOrFail($project->id);` | Yes |
| 7 | `latest()` orders by `created_at`, and no index covers it. Matters only at larger sizes | DashboardController.php; taskController.php; 2026_12_11_100000_add_indexes_to_tasks_table.php | 41, 48; 38; 12 | Low | `$table->index(['project_id', 'status'], …)` | Yes |
| 8 | The API task `store` and `update` call `load('project')` even though the project was already fetched | app/Http/Controllers/Api/TaskController.php | 94, 146 | Low | `'task' => $task->load('project'),` | Yes |
| 9 | The API task index returns full task models, including `description`, for every row | app/Http/Controllers/Api/TaskController.php | 56-62 | Low | `$tasks = $query->latest()->paginate(10)` | Yes |
