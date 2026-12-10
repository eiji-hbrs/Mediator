# Image PHP-FPM de développement (Symfony 7.4 / Doctrine / MariaDB / AssetMapper).
# Aucun Node.js : le front passe par AssetMapper.
FROM php:8.5.13-fpm

# UID/GID de l'utilisateur hôte : les fichiers créés depuis le conteneur
# (squelette Symfony, migrations, vendor/...) appartiennent ainsi à l'utilisateur WSL.
ARG UID=1000
ARG GID=1000

# Composer (binaire officiel) et installateur d'extensions PHP
COPY --from=composer:2.11.3 /usr/bin/composer /usr/local/bin/composer
COPY --from=ghcr.io/mlocati/php-extension-installer:2.13.4 /usr/bin/install-php-extensions /usr/local/bin/

# Extensions : intl, pdo_mysql (MariaDB), gd (Liip/Vich : jpeg, png, webp), zip (Composer),
# opcache, apcu. Outils : git et unzip (Composer), mariadb-client (diagnostic).
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip mariadb-client \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions intl pdo_mysql gd zip opcache apcu

COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini

# Utilisateur applicatif aligné sur l'hôte
RUN (getent group "${GID}" || groupadd -g "${GID}" app) \
    && (getent passwd "${UID}" || useradd -m -u "${UID}" -g "${GID}" -s /bin/bash app)

ENV COMPOSER_HOME=/tmp/composer

WORKDIR /var/www/html
USER ${UID}:${GID}
