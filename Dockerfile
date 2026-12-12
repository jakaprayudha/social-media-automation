# Postora on Railway: PHP 8.3 + Apache, SQLite on a persistent Railway Volume mounted at /data.
FROM php:8.3-apache-bookworm

# The official image already ships pdo_sqlite, mbstring, sodium, openssl and curl (with SMTP).
# mod_php requires the prefork MPM: remove any other MPM so Apache never sees two of them.
RUN docker-php-ext-install opcache \
    && rm -f /etc/apache2/mods-enabled/mpm_*.load /etc/apache2/mods-enabled/mpm_*.conf \
    && a2enmod mpm_prefork rewrite headers remoteip \
    && a2dissite 000-default \
    && rm -f /etc/apache2/conf-enabled/other-vhosts-access-log.conf \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-postora.ini"
COPY docker/apache.conf /etc/apache2/sites-available/postora.conf
RUN a2ensite postora \
    && sed -ri 's/^ServerTokens .*/ServerTokens Prod/; s/^ServerSignature .*/ServerSignature Off/' /etc/apache2/conf-available/security.conf \
    && echo 'ServerName localhost' > /etc/apache2/conf-enabled/servername.conf \
    && : > /etc/apache2/ports.conf

WORKDIR /app
COPY . /app
RUN chmod 0755 /app/docker/entrypoint.sh /app/docker/worker.sh \
    && rm -rf /app/var /app/config/local.php /app/tests \
    && chown -R root:root /app

ENV APP_CONFIG=/app/config/railway.php \
    STORAGE_PATH=/data \
    PORT=8080

EXPOSE 8080
ENTRYPOINT ["/app/docker/entrypoint.sh"]
CMD ["apache2-foreground"]
