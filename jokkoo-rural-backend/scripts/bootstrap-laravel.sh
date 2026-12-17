#!/bin/sh
# Installe le squelette Laravel 13 sans écraser
# les fichiers métier déjà présents dans Jokkoo Rural.
set -eu

cd /var/www/html

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

echo "=== Installation du squelette Laravel 13 ==="

composer create-project laravel/laravel:^13.0 "$tmp/skel" \
    --no-interaction \
    --prefer-dist \
    --no-scripts

echo "=== Copie des fichiers Laravel manquants ==="

cp -rn "$tmp/skel/." .

echo "=== Installation de Laravel Sanctum ==="

composer require laravel/sanctum --no-interaction

echo "=== Publication de la configuration Sanctum ==="

php artisan vendor:publish \
    --provider="Laravel\\Sanctum\\SanctumServiceProvider" \
    --force

echo "=== Bootstrap Laravel terminé ==="
