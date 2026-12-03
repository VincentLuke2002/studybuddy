FROM node:22-alpine AS frontend
WORKDIR /build
COPY package.json package-lock.json tailwind.config.js ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npm run build:css

FROM php:8.3-apache

RUN apt-get update && apt-get install -y --no-install-recommends libonig-dev \
    && docker-php-ext-install pdo_mysql mbstring \
    && apt-get purge -y --auto-remove libonig-dev \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod headers expires deflate rewrite
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf "upload_max_filesize=6M\npost_max_size=8M\nsession.cookie_httponly=1\nsession.cookie_samesite=Lax\nsession.use_strict_mode=1\nsession.gc_maxlifetime=86400\nexpose_php=Off\ndisplay_errors=Off\nlog_errors=On\nopcache.enable=1\nopcache.memory_consumption=128\nopcache.max_accelerated_files=10000\nopcache.validate_timestamps=0\n" > "$PHP_INI_DIR/conf.d/studybuddy.ini" \
    && printf "ServerName localhost\nServerTokens Prod\nServerSignature Off\n<Directory /var/www/html>\n  AllowOverride All\n  Options -Indexes\n</Directory>\n" > /etc/apache2/conf-available/studybuddy.conf \
    && a2enconf studybuddy

WORKDIR /var/www/html
COPY . /var/www/html
COPY --from=frontend /build/assets/css/tailwind.css /var/www/html/assets/css/tailwind.css
RUN mkdir -p uploads/avatars uploads/messages storage/mail /var/lib/php/sessions \
    && chown -R www-data:www-data uploads storage /var/lib/php/sessions

EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 CMD php -r '$c=@file_get_contents("http://127.0.0.1/health.php"); exit($c==="ok"?0:1);'
