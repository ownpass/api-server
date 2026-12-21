# The production image: Apache with PHP, the code and only the runtime packages. Build it with "--target prod".
FROM php:8.4-apache AS prod
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libsodium-dev unzip \
    && docker-php-ext-install pdo_pgsql pdo_mysql sodium \
    && apt-get clean && rm -rf /var/lib/apt/lists/*
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'expose_php=Off\n' > "$PHP_INI_DIR/conf.d/ownpass.ini"
COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
RUN echo 'Listen 8080' > /etc/apache2/ports.conf \
    && printf 'ServerName api\nServerTokens Prod\n' > /etc/apache2/conf-enabled/ownpass.conf
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader
COPY bin bin
COPY migrations migrations
COPY public public
COPY resources resources
COPY src src
RUN composer dump-autoload --no-dev --optimize
# The version that the server reports, given by the build of a release. Last of the layers that are built, so that a
# different version does not rebuild the packages.
ARG OWNPASS_VERSION=dev
ENV OWNPASS_VERSION=$OWNPASS_VERSION
# Where an SQLite database lives. A new volume mounted here takes over the owner.
RUN install -d -o www-data -g www-data -m 0700 /data
EXPOSE 8080
# Brings the database up to date before serving, as the user Apache runs as, who has to be able to write an SQLite file.
CMD ["sh", "-c", "su -s /bin/sh www-data -c 'php bin/migrate' && exec apache2-foreground"]

# Development: the source is mounted over /app. Last, so that a build without a target gives this one.
FROM php:8.4-cli-alpine AS dev
RUN apk add --no-cache postgresql-dev libsodium-dev \
 && docker-php-ext-install pdo_pgsql pdo_mysql sodium
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
EXPOSE 8080
CMD ["php", "-S", "0.0.0.0:8080", "-t", "public", "public/index.php"]
