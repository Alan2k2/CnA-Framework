# CnA Framework v3.0.1 — Production Render.com Docker Image
FROM php:8.4-cli-alpine

# Install required PHP extensions & runtime libraries
RUN apk add --no-cache \
        sqlite-dev \
        curl-dev \
        oniguruma-dev \
        icu-dev \
        postgresql-dev \
        libzip-dev \
    && docker-php-ext-install -j$(nproc) \
        pdo \
        pdo_sqlite \
        pdo_mysql \
        pdo_pgsql \
        mbstring \
        bcmath \
        intl \
        opcache

# Harden PHP runtime (CVE-2026-115560 / GHSA-658j-r8rw-q6mx mitigation)
RUN { \
        echo 'expose_php = Off'; \
        echo 'display_errors = Off'; \
        echo 'log_errors = On'; \
        echo 'session.upload_progress.enabled = 0'; \
        echo 'session.cookie_httponly = 1'; \
        echo 'session.cookie_secure = 1'; \
        echo 'session.cookie_samesite = Lax'; \
        echo 'opcache.enable = 1'; \
        echo 'opcache.enable_cli = 1'; \
    } > /usr/local/etc/php/conf.d/99-cna-security.ini

WORKDIR /app
COPY . /app

# Ensure writable storage directories for SQLite, cache, logs, and sessions
RUN mkdir -p storage/app storage/cache storage/framework/sessions storage/logs \
    && chmod -R 775 storage \
    && if [ ! -f .env ] && [ -f .env.example ]; then cp .env.example .env; fi

# Non-root runtime user for defense-in-depth
RUN adduser -D -u 10001 cna && chown -R cna:cna /app
USER cna

ENV PORT=10000
EXPOSE 10000

CMD ["sh", "-c", "php -S 0.0.0.0:${PORT:-10000} -t public server.php"]
