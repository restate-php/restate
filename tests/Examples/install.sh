#!/usr/bin/env bash
# Each application gets only its own dependencies. PHPUnit stays in the checkout.
set -euo pipefail
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
export COMPOSER_HOME="$tmp/composer"
mkdir "$COMPOSER_HOME" "$tmp"/{ingress,quickstart,local,slim,mezzio}
extension="$PWD/extension/target/debug/restate.so"
if [[ ${1:-local} == local ]]; then
    php tests/Symfony/composer-local.php "$PWD/packages" "$(php -d "extension=$extension" -r 'echo phpversion("restate");')"
fi
cp examples/ingress-client/{composer.json,client.php,demo.php} "$tmp/ingress/"
cp -R examples/quickstart/{composer.json,index.php,serve.php,src} "$tmp/quickstart/"
options=(--no-interaction --no-progress --no-plugins --no-scripts)
composer install -d "$tmp/ingress" "${options[@]}"
echo "extension=$extension" > "$tmp/php.ini"
with_sdk() { PHPRC="$tmp/php.ini" composer "$@" "${options[@]}"; }
with_sdk install -d "$tmp/quickstart"
with_sdk require -d "$tmp/local" 'restate/sdk:^0.1'
with_sdk require -d "$tmp/slim" 'restate/sdk:^0.1' 'slim/slim:^4' 'slim/psr7:^1'
with_sdk require -d "$tmp/mezzio" 'restate/sdk:^0.1' 'mezzio/mezzio:^3' 'mezzio/mezzio-fastroute:^3' \
    'laminas/laminas-servicemanager:^4' 'laminas/laminas-diactoros:^3'
RESTATE_TEST_PROJECTS="$tmp" vendor/bin/phpunit tests/Standalone
