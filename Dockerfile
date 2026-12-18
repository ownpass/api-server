FROM php:8.4-cli-alpine
RUN apk add --no-cache postgresql-dev libsodium-dev \
 && docker-php-ext-install pdo_pgsql sodium
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
EXPOSE 8080
CMD ["php", "-S", "0.0.0.0:8080", "-t", "public", "public/index.php"]
