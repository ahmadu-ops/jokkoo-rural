#!/bin/sh
# Point d'entrée commun. Seul le service "app" (RUN_BOOTSTRAP=true) prépare l'application ;
# queue et scheduler attendent que "app" soit sain (voir docker-compose.yml).
set -e
cd /var/www/html

if [ "$RUN_BOOTSTRAP" = "true" ]; then
  rm -f storage/app/.bootstrapped
  [ -f .env ] || cp .env.example .env

  # 1) Squelette Laravel si absent (nos fichiers ne sont jamais écrasés)
  if [ ! -f artisan ]; then
    sh scripts/bootstrap-laravel.sh
  fi

  mkdir -p bootstrap/cache storage/app storage/framework/cache storage/framework/sessions storage/framework/views storage/logs

  # 2) Dépendances : seulement si vendor/ manque ou si composer.json / composer.lock ont changé
  hash_deps() { cat composer.json composer.lock 2>/dev/null | md5sum | cut -d' ' -f1; }
  if [ ! -f vendor/autoload.php ] || [ "$(cat vendor/.deps-hash 2>/dev/null)" != "$(hash_deps)" ]; then
    # caches de découverte périmés => « Class ... ServiceProvider not found »
    rm -f bootstrap/cache/packages.php bootstrap/cache/services.php bootstrap/cache/config.php
    composer install --no-interaction --prefer-dist --no-scripts
    composer show laravel/sanctum >/dev/null 2>&1 || composer require laravel/sanctum --no-interaction --no-scripts
    php artisan package:discover --ansi
    hash_deps > vendor/.deps-hash
  fi

  # Sanctum : la migration des tokens est fournie (database/migrations/..._creer_table_tokens_api.php).
  # On supprime toute copie publiée par vendor:publish (elle échouerait si la table existe déjà).
  rm -f database/migrations/*_create_personal_access_tokens_table.php
  [ -f config/sanctum.php ] || php artisan vendor:publish --provider="Laravel\\Sanctum\\SanctumServiceProvider" --tag=sanctum-config --force

  # 3) Clé d'application
  grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force

  chmod -R a+rwX storage bootstrap/cache   # dev/demo uniquement

  # 4) Nouvelles tables (les tables fournies viennent du SQL d'initialisation) + comptes de démo
  php artisan migrate --force
  php artisan db:seed --force

  # 5) Tests : phpunit.xml du squelette force SQLite ; on le neutralise pour utiliser PostgreSQL (.env.testing),
  #    puis on prépare la base jokkoo_test (sans effet bloquant si elle n'existe pas)
  [ -f phpunit.xml ] && sed -i '/name="DB_CONNECTION"/d;/name="DB_DATABASE"/d;/name="DB_URL"/d' phpunit.xml
  php artisan migrate --env=testing --force >/dev/null 2>&1 || true

  touch storage/app/.bootstrapped
fi

exec docker-php-entrypoint "$@"
