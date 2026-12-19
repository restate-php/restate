#!/usr/bin/env bash
# Install as an SDK consumer, without the monorepo's Composer "replace" entries.
set -euo pipefail
root=$PWD
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
export RESTATE_PHP_EXTENSION_PATH="$root/extension/target/debug/restate.so"
echo "extension=$RESTATE_PHP_EXTENSION_PATH" > "$tmp/php.ini"
mkdir -p "$tmp"/{examples,tests}
mkdir "$tmp/docs"
cp -R docs/tutorials "$tmp/docs/"
cp -R tests/Examples "$tmp/tests/"
cp -R examples/{*.php,checkout,concurrency,external-events,testing} "$tmp/examples/"
mkdir "$tmp/examples/"{quickstart,ingress-client}
cp -R examples/quickstart/{serve.php,src} "$tmp/examples/quickstart/"
cp examples/ingress-client/demo.php "$tmp/examples/ingress-client/"
cd "$tmp"
PHPRC="$tmp/php.ini" composer require --no-interaction --no-progress \
    'restate/sdk:^0.1' 'restate/testing:^0.1' 'restate/ingress:^0.1' 'phpunit/phpunit:^13' \
    'guzzlehttp/guzzle:^7.9' 'cuyz/valinor:^2.4' 'symfony/serializer:^8.1.11' \
    'symfony/property-access:^8.1.11' 'symfony/property-info:^8.1.11'
php "$root/bin/check-docs.php" "$tmp/vendor/autoload.php"
RESTATE_PHP_TEST_RESTATE=process vendor/bin/phpunit --bootstrap vendor/autoload.php tests/Examples examples/testing
