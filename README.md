# Project Task Management System

A Laravel 13 application for managing projects and tasks, with a web interface and a REST API. Each user sees and changes only their own projects and tasks.

This repository also contains the results of an AI-assisted audit (see `docs/`).

## Requirements

- PHP 8.3 or higher
- Composer
- Node.js and npm
- A database supported by Laravel (SQLite or MySQL)

## Setup

```bash
composer run setup
```

This runs the following steps from `composer.json`: `composer install`, copies `.env.example` to `.env` if needed, generates the application key, runs migrations, installs npm packages and builds the assets. Configure the database connection in `.env` before running it.

## Running the application

```bash
composer run dev
```

## Running the tests

```bash
composer run test
```

The test suite uses SQLite in memory and does not touch your development database.

## API

The API is under `/api` and uses Laravel Passport bearer tokens. Routes:

- `GET|POST /api/projects`, `GET|PUT|PATCH|DELETE /api/projects/{project}`
- `GET|POST /api/tasks`, `GET|PUT|PATCH|DELETE /api/tasks/{task}`

Check `php artisan route:list --path=api` for the full list.

## AI-assisted audit

The audit used the following skills, stored in `.claude/skills/`:

- `review-security`
- `review-performance`
- `laravel-best-practices`
- `review-feature`
- `review-static-analysis`

Read-only mode was requested in each skill run; run history is not verifiable from the code. Every finding was checked against the code and, where possible, against the test suite before being recorded.

## Audit documents

The reports are in `docs/`. Only `docs/IMPROVEMENTS.md` was pushed before; the rest are added in this commit.

- `docs/SECURITY_REPORT.md`: authorization, validation, injection, XSS and CSRF
- `docs/PERFORMANCE_REPORT.md`: queries, pagination and response size
- `docs/DATABASE_REPORT.md`: foreign keys, nullable columns, indexes and status values
- `docs/CODE_REVIEW_REPORT.md`: architecture, conventions and consistency
- `docs/TESTING_REPORT.md`: test coverage and gaps
- `docs/IMPROVEMENTS.md`: fixes made, with before-and-after measurements

## Fixes made during the audit

- The API returns 409 instead of 500 when deleting a project that has tasks.
- The API project list is paginated (15 per page), with `meta` describing the page.
- Removed a stray empty file and a leading blank line in the route files.

Open items are listed at the end of `docs/IMPROVEMENTS.md`.
