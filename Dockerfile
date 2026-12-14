FROM php:8.3-apache

RUN apt-get update && apt-get install -y \
    git \
    curl \
    unzip \
    zip \
    libzip-dev \
    libxml2-dev \
    libonig-dev \
    libpng-dev \
    libicu-dev \
    default-mysql-client \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        mbstring \
        xml \
        zip \
        gd \
        intl \
        bcmath \
    && a2enmod rewrite \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN { \
    echo "upload_max_filesize=25M"; \
    echo "post_max_size=30M"; \
    echo "memory_limit=512M"; \
    echo "max_execution_time=180"; \
} > /usr/local/etc/php/conf.d/clauseai.ini

COPY docker/vhost.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html

COPY docker/entrypoint.sh /usr/local/bin/clauseai-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/clauseai-entrypoint.sh && chmod +x /usr/local/bin/clauseai-entrypoint.sh

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/clauseai-entrypoint.sh"]
CMD ["apache2-foreground"]
