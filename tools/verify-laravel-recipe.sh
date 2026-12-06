#!/bin/sh
# Verifies docs/guides/11-laravel.md: installs a fresh Laravel application in Docker, adds this SDK
# from a tarball of the working tree with a plain `composer require` (and fails if that changes any
# of the application's HTTP/PSR dependencies), copies the recipe files from examples/laravel/
# verbatim, and runs examples/laravel/verify.php against the test fixtures. No network request reaches
# Furni.info (the transport is a MockTransport); only Packagist is contacted, by Composer.
#
#     sh tools/verify-laravel-recipe.sh [laravel/laravel version constraint]
#
# Requires Docker. Prints the Laravel and PHP versions it checked against.
set -e
root=$(cd "$(dirname "$0")/.." && pwd)
constraint=${1:-}
work="$root/build/laravel-recipe"
rm -rf "$work" && mkdir -p "$work"
trap 'rm -rf "$work"' EXIT
# Docker Desktop on Windows needs the Windows form of the path.
mount=$(cd "$work" && (pwd -W 2>/dev/null || pwd))

cd "$root"
git ls-files -z --cached --others --exclude-standard | tar --null --force-local -cf "$work/sdk.tar" -T -

docker run --rm -v "$mount:/work" composer:2 sh -c "
  set -e
  mkdir /sdk && tar xf /work/sdk.tar -C /sdk
  composer create-project laravel/laravel /app $constraint --no-interaction --prefer-dist --no-progress --quiet
  cd /app
  composer config repositories.furni '{\"type\": \"path\", \"url\": \"/sdk\", \"options\": {\"symlink\": false}}'
  stack() { composer show --locked 2>/dev/null | awk '\$1 ~ /^(laravel\/framework|guzzlehttp\/(guzzle|promises|psr7)|psr\/(http-message|http-client|log|simple-cache))\$/ {print \$1\" \"\$2}'; }
  stack > /tmp/before.txt
  # A plain require: the application's existing dependencies must be kept, not up- or downgraded.
  composer require furni/furni-php:@dev --no-interaction --no-progress --quiet
  stack > /tmp/after.txt
  echo '--- application dependencies before and after adding the SDK'
  paste -d'|' /tmp/before.txt /tmp/after.txt | awk -F'|' '{print \$1 (\$1==\$2 ? \"   (unchanged)\" : \"   ->  \"\$2)}'
  diff -q /tmp/before.txt /tmp/after.txt >/dev/null || { echo 'FAIL adding the SDK changed the application dependencies above'; exit 1; }
  mkdir -p app/Jobs
  cp /sdk/examples/laravel/config/furni.php config/furni.php
  cp /sdk/examples/laravel/app/Providers/FurniServiceProvider.php app/Providers/
  cp /sdk/examples/laravel/app/Http/Controllers/FurniController.php app/Http/Controllers/
  cp /sdk/examples/laravel/app/Jobs/SyncCatalogue.php app/Jobs/
  cp /sdk/examples/laravel/app/Jobs/WatchMarket.php app/Jobs/
  cp /sdk/examples/laravel/routes/console.php routes/console.php
  cp /sdk/examples/laravel/verify.php verify.php
  php -r '\$f = \"bootstrap/providers.php\"; file_put_contents(\$f, str_replace(\"];\", \"    App\\\\Providers\\\\FurniServiceProvider::class,\\n];\", file_get_contents(\$f)));'
  printf \"\\nRoute::get('/furni/{hotel}/{classname}', [App\\\\Http\\\\Controllers\\\\FurniController::class, 'show']);\\n\" >> routes/web.php
  printf 'SESSION_DRIVER=array\nCACHE_STORE=array\nLOG_LEVEL=debug\n' >> .env
  FURNI_FIXTURES=/sdk/tests/Fixtures php verify.php
"
