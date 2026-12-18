FROM php:8.4-apache-bookworm

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends libpq-dev python3 python3-venv; \
    docker-php-ext-install pdo_pgsql; \
    python3 -m venv /opt/smartbook-python; \
    /opt/smartbook-python/bin/pip install --no-cache-dir --only-binary=:all: scikit-learn==1.6.1; \
    rm -rf /var/lib/apt/lists/*

ENV PORT=10000 \
    SMART_BOOKSTORE_PYTHON=/opt/smartbook-python/bin/python \
    SMART_BOOKSTORE_MOOD_SEED=/opt/smartbook/mood-index.json \
    OPENBLAS_NUM_THREADS=1 \
    OMP_NUM_THREADS=1

RUN sed -i 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf; \
    sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf; \
    mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY deploy/smartbook.conf /etc/apache2/conf-enabled/smartbook.conf
COPY deploy/smartbook.ini /usr/local/etc/php/conf.d/smartbook.ini
COPY *.php /var/www/html/
COPY admin/ /var/www/html/admin/
COPY ai_module/recommend.py /var/www/html/ai_module/recommend.py
COPY ai_module/mood.py /var/www/html/ai_module/mood.py
COPY assets/ /var/www/html/assets/
COPY includes/ /var/www/html/includes/
COPY pages/ /var/www/html/pages/
COPY database/migrate_payos.sql deploy/setup-payos.php deploy/start-smartbook.sh /opt/smartbook/
COPY database/public_catalog.json deploy/restore-catalog.php /opt/smartbook/
COPY database/migrate_password_reset.sql deploy/install-password-reset.php /opt/smartbook/

RUN install -d -o www-data -g www-data /var/www/html/assets/user-avatars
RUN "$SMART_BOOKSTORE_PYTHON" /var/www/html/ai_module/mood.py --seed /opt/smartbook/public_catalog.json "$SMART_BOOKSTORE_MOOD_SEED"

EXPOSE 10000
CMD ["sh", "/opt/smartbook/start-smartbook.sh"]
