FROM php:8.4-apache-bookworm

RUN set -eux; \
    curl -fsSLo /tmp/microsoft-prod.deb https://packages.microsoft.com/config/debian/12/packages-microsoft-prod.deb; \
    dpkg -i /tmp/microsoft-prod.deb; \
    rm /tmp/microsoft-prod.deb; \
    apt-get update; \
    ACCEPT_EULA=Y apt-get install -y --no-install-recommends \
        libgssapi-krb5-2 libcurl4-openssl-dev msodbcsql18 unixodbc-dev python3 python3-venv; \
    pecl install pdo_sqlsrv-5.13.3; \
    docker-php-ext-install curl; \
    docker-php-ext-enable pdo_sqlsrv curl; \
    python3 -m venv /opt/smartbook-python; \
    /opt/smartbook-python/bin/pip install --no-cache-dir --only-binary=:all: scikit-learn==1.6.1; \
    rm -rf /var/lib/apt/lists/* /tmp/pear

ENV PORT=10000 \
    SMART_BOOKSTORE_PYTHON=/opt/smartbook-python/bin/python \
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
COPY assets/ /var/www/html/assets/
COPY includes/ /var/www/html/includes/
COPY pages/ /var/www/html/pages/

RUN install -d -o www-data -g www-data /var/www/html/assets/user-avatars

EXPOSE 10000
