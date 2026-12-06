FROM php:8.4-fpm-alpine

# ghostscript: turns label PDFs into bitmaps for the shop's Zebra printer
RUN apk add --no-cache \
    git curl libpng-dev libjpeg-turbo-dev libwebp-dev libzip-dev zip unzip \
    postgresql-dev oniguruma-dev nodejs npm \
    ghostscript

# JPEG/WebP support: product photos are rendered to bitmaps for drop-rack labels
RUN docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install \
    pdo pdo_pgsql pgsql mbstring zip exif pcntl bcmath gd

RUN apk add --no-cache $PHPIZE_DEPS \
    && pecl install redis \
    && docker-php-ext-enable redis

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Bake in PHP config
COPY php/php.ini /usr/local/etc/php/conf.d/custom.ini

# Copy dependency manifests first for better layer caching
COPY laravel/composer.json laravel/composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts

COPY laravel/package*.json ./
RUN npm ci

# Copy full application
COPY laravel/ .

# tiger-bridge source, packaged on demand by the CutFlow settings page's "Download bridge" button
COPY tiger-bridge/ /opt/tiger-bridge/

# Build frontend assets and clean up dev dependencies
RUN npm run build && rm -rf node_modules

# Preserve a pristine copy of the freshly built public/ dir outside the app root.
# In prod, a named volume is mounted directly onto /var/www/html/public for
# persistence, which shadows this directory at container start before the
# entrypoint runs. This copy is the only way each new image's assets (JS/CSS,
# Vite build output) can reach that volume — see entrypoint.sh.
RUN cp -r /var/www/html/public /var/www/public_src

# Regenerate optimized autoloader now that all app files are present
RUN composer dump-autoload --optimize --no-dev

# Setup storage/cache directories and permissions
RUN mkdir -p storage/framework/sessions \
    storage/framework/views \
    storage/framework/cache \
    storage/logs \
    bootstrap/cache \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 775 storage bootstrap/cache

COPY scripts/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

USER www-data

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
