FROM php:8.3-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    libzip-dev \
    libzip5 \
    postgresql-client \
    unzip \
    xmlstarlet \
    python3 \
    python3-pip \
    python3-psycopg2 \
    && docker-php-ext-install pdo pdo_pgsql pgsql zip \
    && a2enmod rewrite \
    && apt-get purge -y --auto-remove libzip-dev \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

RUN printf '#!/bin/bash\n\
PUID=${PUID:-1000}\n\
PGID=${PGID:-1000}\n\
groupmod -o -g "$PGID" www-data\n\
usermod -o -u "$PUID" www-data\n\
chown -R www-data:www-data /var/www/html\n\
exec docker-php-entrypoint "$@"\n' > /usr/local/bin/custom-entrypoint.sh \
    && chmod +x /usr/local/bin/custom-entrypoint.sh

WORKDIR /var/www/html

ENTRYPOINT ["/usr/local/bin/custom-entrypoint.sh"]
CMD ["apache2-foreground"]
