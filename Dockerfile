FROM php:8.4-cli-alpine

ARG USER_ID=1000
ARG GROUP_ID=1000

# Copy PostgreSQL client headers, binaries and libraries from local postgres:16-alpine image
COPY --from=postgres:16-alpine /usr/local/include /usr/local/include
COPY --from=postgres:16-alpine /usr/local/lib /usr/local/lib
COPY --from=postgres:16-alpine /usr/local/bin/pg_config /usr/local/bin/pg_config

# Install build tools and build extensions
RUN apk add --no-cache \
    autoconf \
    gcc \
    musl-dev \
    make \
    linux-headers \
    curl \
    && docker-php-ext-install pdo pdo_pgsql pcntl \
    && apk del autoconf gcc musl-dev make linux-headers \
    && rm -rf /var/cache/apk/*

# Copy composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy application source
COPY . .

# Ensure storage and cache directories exist and are writable
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod -R 777 storage bootstrap/cache

# Install PHP dependencies
RUN composer install --no-interaction --optimize-autoloader

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
