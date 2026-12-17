#!/bin/sh
# Point d'entrée commun. Seul le service "app" (RUN_BOOTSTRAP=true) prépare l'application ;
# queue et scheduler attendent que "app" soit sain (voir docker-compose.yml).
set -e
cd /var/www/html

if [ "$RUN_BOOTSTRAP" = "true" ]; then
  rm -f storage/app/.bootstrapped
  [ -f .env ] || cp .env.example .env

  # 1) Squelette Laravel 11 si absent (nos fichiers ne sont jamais écrasés)
  if [ ! -f artisan ]; then
    sh scripts/bootstrap-laravel.sh
  fi

  # 2) Dépendances
  if [ ! -f vendor/autoload.php ]; then
    composer install --no-interaction --prefer-dist
  fi

  # 3) Clé d'application
  grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force

  mkdir -p storage/app storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
  chmod -R a+rwX storage bootstrap/cache   # dev/demo uniquement

  # 4) Nouvelles tables (les tables fournies viennent du SQL d'initialisation) + comptes de démo
  php artisan migrate --force
  php artisan db:seed --force

  touch storage/app/.bootstrapped
fi

exec docker-php-entrypoint "$@"
