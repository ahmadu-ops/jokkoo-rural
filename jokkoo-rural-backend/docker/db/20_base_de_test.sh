#!/bin/sh
# Crée la base de test "jokkoo_test" avec le même contenu que la base fournie.
# (exécuté uniquement à l'initialisation d'un volume vide)
createdb -U "$POSTGRES_USER" jokkoo_test
psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d jokkoo_test -f /docker-entrypoint-initdb.d/10_jokkoo_rural_postgis.sql
