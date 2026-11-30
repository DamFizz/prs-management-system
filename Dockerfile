# PRS Management System — production image (Render free tier, Fly, any Docker host).
# Serves the app with FrankenPHP (Caddy + PHP) on $PORT. HTTPS is terminated by the host.

# ---- 1. Frontend assets ----------------------------------------------------------------------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
COPY app/Support ./app/Support
RUN npm run build

# ---- 2. PHP dependencies ---------------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev

# ---- 3. Runtime ------------------------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.4-bookworm

# The official binary carries the cap_net_bind_service file capability (for ports < 1024).
# Hosts that run containers with no-new-privileges (Render) refuse to exec such binaries
# ("Operation not permitted"). We listen on 8080, so drop it: a plain copy has no capabilities.
RUN cp /usr/local/bin/frankenphp /usr/local/bin/frankenphp.plain \
    && mv -f /usr/local/bin/frankenphp.plain /usr/local/bin/frankenphp \
    && chmod 755 /usr/local/bin/frankenphp

RUN install-php-extensions pdo_pgsql pdo_mysql gd gmp bcmath intl zip opcache \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf "upload_max_filesize=8M\npost_max_size=10M\nmemory_limit=256M\nexpose_php=Off\nopcache.enable=1\nopcache.validate_timestamps=0\n" > "$PHP_INI_DIR/conf.d/prs.ini"

WORKDIR /app
COPY --from=vendor /app /app
COPY --from=assets /app/public/build /app/public/build
COPY docker/start.sh /usr/local/bin/start-prs

RUN chmod +x /usr/local/bin/start-prs \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache /data/caddy /config/caddy \
    && chmod -R a+rwX storage bootstrap/cache /data /config \
    && rm -f public/hot

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    PORT=8080

EXPOSE 8080
CMD ["start-prs"]
