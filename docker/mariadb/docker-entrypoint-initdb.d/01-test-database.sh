#!/bin/sh
# Crée la base de test PHPUnit (<MARIADB_DATABASE>_test, soit app_test) et donne
# à l'utilisateur applicatif les droits sur le motif <base>\_test%, qui couvre
# aussi les suffixes de ParaTest (app_test1, app_test2...).
# Doctrine (config/packages/doctrine.yaml, when@test) ajoute « _test » au nom de la base.
#
# Exécution automatique : le dossier /docker-entrypoint-initdb.d n'est lu par
# l'image MariaDB qu'à la CRÉATION d'un volume vide.
#
# Sur une base DÉJÀ existante (volume conservé), appliquer le script à la main ;
# il est idempotent (IF NOT EXISTS, GRANT rejouable), sans perte de données :
#   docker compose exec database sh /docker-entrypoint-initdb.d/01-test-database.sh
#
# Variables lues (déjà présentes dans le conteneur) : MARIADB_DATABASE,
# MARIADB_USER, MARIADB_ROOT_PASSWORD.
set -eu

DB="${MARIADB_DATABASE:?MARIADB_DATABASE manquante}"
USER_APP="${MARIADB_USER:?MARIADB_USER manquante}"
TEST_DB="${DB}_test"

# Le motif de GRANT doit échapper le « _ » (joker SQL d'un seul caractère).
# Sous sh, \\ dans les guillemets doubles donne un seul antislash.
PATTERN="${DB}\\_test%"

# Au premier démarrage, le serveur temporaire de l'entrypoint accepte root via
# le socket sans mot de passe ; sur un conteneur en marche, il faut le mot de passe.
if [ -n "${MARIADB_ROOT_PASSWORD:-}" ]; then
    set -- -uroot -p"${MARIADB_ROOT_PASSWORD}"
else
    set -- -uroot
fi

mariadb "$@" <<SQL
CREATE DATABASE IF NOT EXISTS \`${TEST_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${PATTERN}\`.* TO '${USER_APP}'@'%';
FLUSH PRIVILEGES;
SQL

echo "Base de test ${TEST_DB} prête ; droits accordés à ${USER_APP} sur ${PATTERN}."
