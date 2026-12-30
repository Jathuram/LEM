FROM php:8.3-apache

# Avoid interactive prompts during package installation
ENV DEBIAN_FRONTEND=noninteractive

# Install system libraries required by PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    libonig-dev \
    libpng-dev \
    libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        gd \
        mbstring \
        opcache \
        pdo_mysql \
    && apt-get purge -y --auto-remove \
    && rm -rf /var/lib/apt/lists/*

# Ensure ONLY mpm_prefork is enabled (required for mod_php), plus rewrite and headers
RUN rm -f /etc/apache2/mods-enabled/mpm_*.load /etc/apache2/mods-enabled/mpm_*.conf \
    && a2enmod mpm_prefork rewrite headers \
    && echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername

# Copy production PHP and Apache configurations
COPY docker/php.ini /usr/local/etc/php/conf.d/99-lem-production.ini
COPY docker/apache-security.conf /etc/apache2/conf-available/lem-security.conf
RUN a2enconf lem-security

# Copy application source
WORKDIR /var/www/html
COPY . /var/www/html/

# Preserve original seed gallery images outside the web volume mount point
# so attaching an empty Railway volume never hides bundled images.
RUN mkdir -p /opt/lem-seed/gallery \
    && if [ -d /var/www/html/storage/gallery ]; then \
         cp -a /var/www/html/storage/gallery/. /opt/lem-seed/gallery/; \
       fi \
    && mkdir -p /var/www/html/storage/gallery \
    && chown -R www-data:www-data /var/www/html/storage \
    && chmod -R 755 /var/www/html \
    && chmod -R 775 /var/www/html/storage

# Install entrypoint script (normalize LF line endings)
COPY docker/entrypoint.sh /usr/local/bin/lem-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/lem-entrypoint.sh \
    && chmod +x /usr/local/bin/lem-entrypoint.sh

# Default port for local container runs (Railway overrides PORT dynamically)
ENV PORT=8080
ENV APP_ENV=production
EXPOSE 8080

ENTRYPOINT ["/usr/local/bin/lem-entrypoint.sh"]
CMD ["apache2-foreground"]
