#!/bin/sh
# Development one-shot: makes a fresh clone runnable. Safe to run repeatedly.
set -e
[ -f .env ] || cp .env.example .env
composer install --no-interaction --no-progress
grep -q '^APP_KEY=.' .env || php artisan key:generate --force
php artisan config:clear --quiet
php artisan migrate --force
