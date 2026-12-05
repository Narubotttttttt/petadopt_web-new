# Stage 1: Build Vite CSS/JS assets cleanly with Node
FROM node:22-alpine AS frontend

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci

COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
RUN npm run build


# Stage 2: Production PHP 8.3 FPM + Python 3.14 ML Runtime
FROM php:8.3-fpm-bookworm

WORKDIR /var/www/html

# Install system dependencies and required PHP extensions (Laravel, MariaDB, DomPDF, Redis)
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    curl \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libzip-dev \
    libicu-dev \
    libonig-dev \
    libxml2-dev \
    default-mysql-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        mbstring \
        exif \
        pcntl \
        bcmath \
        gd \
        zip \
        intl \
        opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Install Python 3.14.6 + exact ML dependencies matching ml/pet_match_model.pkl via uv
COPY --from=ghcr.io/astral-sh/uv:latest /uv /usr/local/bin/uv
ENV UV_PYTHON_INSTALL_DIR=/opt/python
COPY requirements.txt /tmp/requirements.txt
RUN uv python install 3.14.6 \
    && uv venv /opt/ml-venv --python 3.14.6 \
    && uv pip install --python /opt/ml-venv/bin/python --no-cache -r /tmp/requirements.txt \
    && rm -f /tmp/requirements.txt \
    && chmod -R a+rX /opt/python /opt/ml-venv

ENV PYTHON_BIN=/opt/ml-venv/bin/python

# Install PHP production dependencies (cached unless composer files change)
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader

# Copy application source and compiled Vite assets
COPY . .
COPY --from=frontend /app/public/build ./public/build

# Run Laravel package discovery without requiring DB at build time
RUN php -r "file_exists('.env') || copy('.env.example', '.env');" \
    && composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && rm -f .env

# Copy production PHP config and Unix-safe entrypoint
COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-caws-prod.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
