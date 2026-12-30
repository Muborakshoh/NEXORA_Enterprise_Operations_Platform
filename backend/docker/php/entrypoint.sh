#!/bin/sh
# Production entrypoint. Caches are built at start, not in the image, because
# they contain values from the runtime environment.
set -e
php artisan package:discover --quiet
php artisan config:cache --quiet
php artisan route:cache --quiet
exec "$@"
