<!-- laravel-best-practices profile | fingerprint: 747cd1db6ce5 | generated: 2026-12-10 -->
# Laravel project profile

## Detected (auto-generated — rerun scripts/laravel-profile.php, don't hand-edit)
- PHP: constraint `^8.3` → write syntax for PHP 8.3 (lowest allowed); CLI here is 8.4.28
- Laravel: 13.46.0 (installed, from composer.lock)
- Skeleton: slim (11+): middleware, exceptions and routing configured in bootstrap/app.php
- Auth: laravel/passport@13.13.0, laravel/breeze@2.4.2
- Quality: laravel/pint@1.32.3
- Tests: phpunit/phpunit@12.5.47, mockery/mockery@1.6.15
- Existing app layers: app/Http/Requests
- declare(strict_types=1): not used in most sampled models/controllers
- Verify with: `php artisan test`, `vendor/bin/pint --test`, `composer test`

## Learned conventions
<!-- AI assistant: add short bullets about conventions the config can't show (layering, naming, error model,
     test style, things the user corrected). Keep this section under ~15 lines. -->
