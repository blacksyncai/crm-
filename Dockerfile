# Production image for Railway (or any container host).
FROM node:22-alpine AS workspace-assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci
COPY components ./components
COPY lib ./lib
COPY resources ./resources
COPY vite.config.js tsconfig.json ./
RUN npm run build

FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libicu-dev libonig-dev libxml2-dev poppler-utils \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mysqli gd intl zip bcmath exif mbstring opcache calendar \
    && a2enmod rewrite headers \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# HomeHarvest (our fork, blacksyncai/lead-finder-re) for free Realtor.com listing data in Real Estate.
# Pinned to a commit so a push to the fork never changes production without a deploy.
ARG HOMEHARVEST_REF=8a6ac96db419b56a18d295935217649039bcdd0a
RUN apt-get update \
    && apt-get install -y --no-install-recommends python3 python3-venv \
    && python3 -m venv /opt/homeharvest \
    && /opt/homeharvest/bin/pip install --no-cache-dir "homeharvest @ git+https://github.com/blacksyncai/lead-finder-re@${HOMEHARVEST_REF}" \
    && /opt/homeharvest/bin/python -c "import homeharvest" \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public \
    COMPOSER_ALLOW_SUPERUSER=1

RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
    && printf "# Sign-in cookies (Clerk dev + live + CRM session) can pass Apache's 8 KB default per header.\nLimitRequestFieldSize 65536\nLimitRequestLine 16384\n" > /etc/apache2/conf-available/large-headers.conf \
    && a2enconf large-headers \
    && printf "upload_max_filesize=20M\npost_max_size=25M\nmemory_limit=512M\nopcache.validate_timestamps=0\n" > /usr/local/etc/php/conf.d/app.ini

WORKDIR /var/www/html

COPY composer.json composer.lock ./
COPY packages ./packages
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
COPY --from=workspace-assets /build/public/build ./public/build
RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x docker/railway/start.sh docker/railway/build-check.sh \
    && docker/railway/build-check.sh

CMD ["docker/railway/start.sh"]
