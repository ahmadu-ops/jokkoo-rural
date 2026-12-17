.PHONY: up down fresh test logs shell demo-reset

up:            ## Démarre tout (build + migrations + seeders)
	docker compose up -d --build

down:          ## Arrête les conteneurs (la base est conservée)
	docker compose down

fresh:         ## REPART DE ZÉRO : supprime le volume de la base puis recharge le SQL fourni
	# Ne JAMAIS utiliser `artisan migrate:fresh` : il supprimerait aussi les tables fournies.
	docker compose down -v
	docker compose up -d --build

test:          ## Lance les tests sur la base jokkoo_test
	docker compose exec app sh -c "php artisan migrate --env=testing --force && php artisan test"

logs:          ## Suit les journaux
	docker compose logs -f --tail=100

shell:         ## Shell dans le conteneur applicatif
	docker compose exec app bash

demo-reset:    ## Recharge les 48 signalements de démo (dates décalées à aujourd'hui)
	docker compose exec app php artisan demo:reset
