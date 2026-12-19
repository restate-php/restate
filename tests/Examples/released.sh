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
cp -R docs/{tutorials,how-to} "$tmp/docs/"
mkdir "$tmp/docs/develop"
cp docs/develop/serialization.md "$tmp/docs/develop/"
cp -R tests/Examples "$tmp/tests/"
mkdir -p "$tmp/tests/Integration/Support"
cp tests/Integration/Support/IdentityKeys.php "$tmp/tests/Integration/Support/"
cp -R examples/{*.php,checkout,concurrency,external-events,testing} "$tmp/examples/"
mkdir "$tmp/examples/"{quickstart,ingress-client}
cp -R examples/quickstart/{serve.php,src} "$tmp/examples/quickstart/"
cp examples/ingress-client/demo.php "$tmp/examples/ingress-client/"
cd "$tmp"
printf '%s\n' '{"autoload-dev":{"psr-4":{"Restate\\Tests\\":"tests/"}}}' > composer.json
PHPRC="$tmp/php.ini" composer require --no-interaction --no-progress \
    'restate/sdk:^0.1' 'restate/testing:^0.1' 'restate/ingress:^0.1' 'phpunit/phpunit:^13' \
    'guzzlehttp/guzzle:^7.9' 'cuyz/valinor:^2.4' 'symfony/serializer:^8.1.11' \
    'symfony/property-access:^8.1.11' 'symfony/property-info:^8.1.11' 'symfony/process:^8' 'symfony/filesystem:^8'
php "$root/bin/check-docs.php" "$tmp/vendor/autoload.php"
RESTATE_PHP_TEST_RESTATE=process vendor/bin/phpunit --bootstrap vendor/autoload.php \
    --exclude-filter testMultipleEndpoints tests/Examples examples/testing
