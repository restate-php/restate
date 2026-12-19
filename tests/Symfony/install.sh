#!/usr/bin/env bash
# Two separate Composer projects: never load the development autoloader.
set -euo pipefail
version=${1:-8.*}
root=$PWD
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
export COMPOSER_HOME="$tmp/composer"
mkdir "$COMPOSER_HOME" "$tmp/ingress" "$tmp/app"
extension="$root/extension/target/debug/restate.so"
php tests/Symfony/composer-local.php "$root/packages" "$(php -d "extension=$extension" -r 'echo phpversion("restate");')"

constraints=()
for component in config console dependency-injection framework-bundle http-foundation http-kernel; do
    constraints+=("symfony/$component:$version")
done
cp tests/Symfony/ingress.php "$tmp/ingress/"
composer require -d "$tmp/ingress" --no-interaction --no-progress restate/symfony-bundle:^0.1 "${constraints[@]}"
php "$tmp/ingress/ingress.php"

cp -R examples/symfony/{bin,composer.json,config,public,src,tests} "$tmp/app/"
cd "$tmp/app"
export PHPRC="$tmp/php.ini"
echo "extension=$extension" > "$PHPRC"
composer require --no-interaction --no-progress "${constraints[@]}" "symfony/runtime:$version" "symfony/yaml:$version"
APP_ENV=prod php bin/console cache:warmup
APP_ENV=prod php bin/console debug:restate
RESTATE_PHP_TEST_RESTATE=process vendor/bin/phpunit --bootstrap vendor/autoload.php tests
if [[ -n ${RESTATE_PHP_TEST_FPM_IMAGE:-} ]]; then
    bash "$root/tests/Symfony/fpm.sh"
fi
