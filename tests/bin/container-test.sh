#!/usr/bin/env bash

set -euo pipefail

cd /app

composer install --no-interaction --prefer-dist
/app/tests/bin/install-wp-tests.sh

exec /app/vendor/bin/phpunit --configuration /app/tests/phpunit.xml.dist "$@"
