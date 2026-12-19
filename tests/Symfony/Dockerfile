FROM restate-symfony-frankenphp:local
ENV COMPOSER_HOME=/opt/composer
COPY packages /opt/packages
COPY tests/Symfony/composer-local.php /opt/
RUN mkdir -p "$COMPOSER_HOME" && php /opt/composer-local.php /opt/packages "$(php -r 'echo phpversion("restate");')"
