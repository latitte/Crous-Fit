# API Apache + scripts CLI : le code métier reste hors de la racine publique.
FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends libonig-dev \
    && docker-php-ext-install pdo_mysql mbstring pcntl \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /app/backend
COPY backend/ /app/backend/
COPY db/ /app/db/
COPY docker/apache.conf /etc/apache2/conf-available/crousfit.conf
RUN a2enconf crousfit && printf '%s\n' '<?php chdir("/app/backend"); require "index.php";' > /var/www/html/index.php
EXPOSE 80
HEALTHCHECK --interval=10s --timeout=3s --retries=15 CMD php -r '$j=json_decode(@file_get_contents("http://127.0.0.1/api/health"),true); exit(($j["database"]??"")==="up"?0:1);'
CMD ["apache2-foreground"]
