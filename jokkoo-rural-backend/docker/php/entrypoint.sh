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

  # 2) Dépendances. On supprime d'abord les caches de découverte des paquets : s'ils sont périmés
  #    (vendor/ reconstruit, paquet ajouté ou absent), artisan plante avec « Class ... ServiceProvider not found ».
  mkdir -p bootstrap/cache storage/app storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
  rm -f bootstrap/cache/packages.php bootstrap/cache/services.php bootstrap/cache/config.php
  composer install --no-interaction --prefer-dist --no-scripts
  composer show laravel/sanctum >/dev/null 2>&1 || composer require laravel/sanctum --no-interaction --no-scripts
  php artisan package:discover --ansi

  # Sanctum : migration des tokens et configuration, si pas encore publiées
  if ! ls database/migrations/*personal_access_tokens* >/dev/null 2>&1; then
    php artisan vendor:publish --provider="Laravel\\Sanctum\\SanctumServiceProvider" --force
  fi

  # 3) Clé d'application
  grep -q '^APP_KEY=base64:' .env || php artisan key:generate --force

  chmod -R a+rwX storage bootstrap/cache   # dev/demo uniquement

  # 4) Nouvelles tables (les tables fournies viennent du SQL d'initialisation) + comptes de démo
  php artisan migrate --force
  php artisan db:seed --force

  touch storage/app/.bootstrapped
fi

exec docker-php-entrypoint "$@"
