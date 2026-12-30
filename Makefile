-include docker/.env

# USER_ID / GROUP_ID pilotent l'utilisateur des conteneurs (bind mounts en rw).
# Priorité au `.env` (chargé ci-dessus) : c'est la source de vérité PAR ENVIRONNEMENT
# — préprod/prod fixent 1000:33 pour rester propriétaires des volumes de logs/sources.
# `?=` n'assigne QUE si la variable n'est pas déjà définie (par le .env ou l'env shell).
# Le fallback `id -u`/`id -g` ne sert qu'en dev local sans .env.
#
# ⚠️ NE PAS revenir à `:= $(shell id -u)` : quand la CI/CD lance `make` en tant que
# `deploy` (uid 1002), ça écraserait le 1000:33 du .env → le conteneur tournerait en
# 1002 et ne pourrait plus écrire les volumes possédés par 1000:33 (Apache crash-loop
# « Permission denied … error.log », caches EROFS, etc.). Vu en préprod le 2026-07-27.
export USER_ID ?= $(shell id -u)
export GROUP_ID ?= $(shell id -g)

# Variables pour les noms des réseaux et containers
APPLICATION_NAME ?= kpi
NETWORK_KPI_NAME = network_$(APPLICATION_NAME)
PHP_CONTAINER_NAME = $(APPLICATION_NAME)_php
# API2 tourne sous FrankenPHP dans son propre conteneur, et non dans le conteneur Apache.
# La console Symfony d'api2 doit passer par CE conteneur : lui seul porte le bon APP_ENV.
# Passer par le conteneur Apache relit sources/api2/.env et peut écrire un cache "dev" dans
# le var/cache/ partagé, ce qui casse le worker au recyclage suivant.
# Seule exception : composer (voir api2_composer_install — besoin d'ext-gd, absente ici).
# cf. DOC/developer/reference/FRANKENPHP_MIGRATION_ANALYSIS.md §8ter.b
API2_CONTAINER_NAME = $(APPLICATION_NAME)_api2
# Démon CLI régénérant les caches JSON du live. Sans rapport avec le worker FrankenPHP
# d'api2 malgré le nom : celui-ci ne sert aucune requête HTTP.
WORKER_CONTAINER_NAME = $(APPLICATION_NAME)_event_cache_worker
NODE_CONTAINER_NAME = $(APPLICATION_NAME)_node_app2
NODE3_CONTAINER_NAME = kpi_node_app3
# Serveur SSR du site public en préprod/prod (www.${KPI_DOMAIN_NAME} depuis la phase 5), cf. DOC/specs/public/SITE_PLATFORM.md
APP3_CONTAINER_NAME = $(APPLICATION_NAME)_app3
NODE4_CONTAINER_NAME = kpi_node_app4
DB_CONTAINER_NAME = $(APPLICATION_NAME)_db

DOCKER_COMPOSE = docker compose
DOCKER_EXEC = docker exec -ti
DOCKER_EXEC_PHP = docker exec -ti $(PHP_CONTAINER_NAME)
DOCKER_EXEC_PHP_NON_INTERACTIVE = docker exec $(PHP_CONTAINER_NAME)
# WORKDIR du conteneur api2 = /app : pas de `cd` nécessaire avant bin/console.
DOCKER_EXEC_API2 = docker exec -ti $(API2_CONTAINER_NAME)
DOCKER_EXEC_API2_NON_INTERACTIVE = docker exec $(API2_CONTAINER_NAME)
DOCKER_EXEC_NODE = docker exec -ti $(NODE_CONTAINER_NAME)
DOCKER_EXEC_NODE_NON_INTERACTIVE = docker exec $(NODE_CONTAINER_NAME)
DOCKER_EXEC_NODE4 = docker exec -ti $(NODE4_CONTAINER_NAME)
DOCKER_EXEC_NODE4_NON_INTERACTIVE = docker exec $(NODE4_CONTAINER_NAME)
DOCKER_EXEC_NODE3 = docker exec -ti $(NODE3_CONTAINER_NAME)
DOCKER_EXEC_NODE3_NON_INTERACTIVE = docker exec $(NODE3_CONTAINER_NAME)
.DEFAULT_GOAL = help

.PHONY: help init init_env init_env_app2 init_env_app4 init_env_api2 init_networks \
docker_dev_up docker_dev_down docker_dev_restart docker_dev_rebuild docker_dev_logs docker_dev_status \
docker_preprod_up docker_preprod_down docker_preprod_restart docker_preprod_rebuild docker_preprod_rebuild_full docker_preprod_logs docker_preprod_status \
docker_prod_up docker_prod_down docker_prod_restart docker_prod_rebuild docker_prod_rebuild_full docker_prod_logs docker_prod_status \
docker_production_restart docker_production_rebuild \
app2_dev app2_dev_restart app2_build app2_generate_dev app2_generate_preprod app2_generate_production app2_generate_prod app2_lint \
app2_npm_install app2_npm_ls app2_npm_clean app2_npm_update app2_npm_add app2_npm_add_dev app2_bash \
app3_dev app3_dev_restart app3_logs app3_test app3_lint app3_bash app3_npm_ci app3_npm_install app3_npm_add app3_npm_add_dev \
app3_generate_preprod app3_generate_production app3_generate_prod app3_restart \
release_deploy release_current release_list release_activate runtime_config_write downtime_probe \
app4_dev app4_dev_restart app4_build app4_generate_dev app4_generate_preprod app4_generate_prod app4_generate_production app4_lint app4_test \
app4_npm_install app4_npm_ls app4_npm_clean app4_npm_update app4_npm_add app4_npm_add_dev app4_bash \
backend_npm_install backend_npm_add backend_npm_update backend_npm_ls backend_npm_clean backend_npm_init \
backend_composer_install backend_composer_update backend_composer_require backend_composer_require_dev backend_composer_dump backend_bash api2_bash \
api2_composer_install api2_composer_update api2_composer_require api2_cache_clear api2_cache_warmup api2_migrations_diff api2_migrations_migrate \
api2_restart api2_logs api2_logs_errors mercure_generate_secret pdf_tokens_sync gotenberg_logs nginx_static_reload \
api2_test api2_test_unit api2_test_integration api2_test_fixtures api2_phpstan api2_coverage app2_test app2_coverage app3_coverage app4_coverage ci_scripts_test compose_mail_test test db_migrate \
dev dev_status dev_logs dev_down dev_certs app2_logs app4_logs \
api2_assets_install api2_jwt_generate_keys api2_match_medals_compute api2_match_medals_sync api2_match_medals_groups api2_medal_cards_fallback api2_medal_cards_prerender api2_medal_cards_purge api2_card_suspensions_sync \
db_bash \
backend_worker_status backend_worker_logs backend_worker_restart \
wordpress_backup wordpress_restore wordpress_media_dry_run wordpress_media_import \
media_init media_status media_sync_from media_backup media_backup_list media_backup_check media_restore sync_from_prod \
docker_networks_create docker_networks_list docker_networks_clean favicons_generate event_icon_sync \
wt_new wt_list wt_sync wt_rm pr_push pr_create pr_web pr_status pr_checks pr_close pr_merge \
last_merge_sha preprod_rollback release release_tag feature version \
hooks



help: ## Affiche cette aide
	@echo "Usage: make [commande]"
	@echo ""
	@awk 'BEGIN {FS = ":.*?## "; section = ""} \
		/^##/ { \
			if ($$0 !~ /^####/) { \
				section = substr($$0, 4); \
				printf "\n\033[1;33m%s\033[0m\n", section; \
			} \
			next; \
		} \
		/^[a-zA-Z0-9_-]+:.*?##/ { \
			printf "  \033[36m%-35s\033[0m %s\n", $$1, $$2; \
		}' $(MAKEFILE_LIST)


## INITIALISATION
init: init_env init_env_app2 init_env_app4 init_env_api2 init_networks hooks ## Initialisation complète du projet (env, réseaux, hooks)
	@echo ""
	@echo "Initialisation complète terminée!"
	@echo ""
	@echo "Configuration actuelle:"
	@echo "  - APPLICATION_NAME: $(APPLICATION_NAME)"
	@echo "  - Réseau KPI: $(NETWORK_KPI_NAME)"
	@echo "  - Container PHP: $(PHP_CONTAINER_NAME)"
	@echo "  - Container Node: $(NODE_CONTAINER_NAME)"
	@echo "  - Container DB: $(DB_CONTAINER_NAME)"
	@echo ""
	@echo "Prochaines étapes:"
	@echo "  1. Configurez les variables dans docker/.env"
	@echo "  2. Lancez l'environnement: make docker_dev_up (ou docker_preprod_up/docker_prod_up)"
	@echo "  3. Installez les dépendances Composer: make backend_composer_install"
	@echo "  4. Installez les dépendances Composer pour API2: make api2_composer_install"
	@echo "  5. Installez les dépendances NPM: make app2_npm_install"
	@echo "  6. Lancez Nuxt: make app2_dev"
	@echo ""
	@echo "Note: Pour une préprod/prod, vérifiez APPLICATION_NAME dans docker/.env"

hooks: ## Active les git hooks versionnés (scripts/hooks/) via core.hooksPath
	@git config core.hooksPath scripts/hooks
	@chmod +x scripts/hooks/* 2>/dev/null || true
	@echo "Git hooks activés : core.hooksPath → scripts/hooks"
	@echo "  - post-commit : auto-bump version app2/app4 (package.json) + api2 (nelmio_api_doc.yaml)"

init_env: ## Initialise le fichier docker/.env depuis docker/.env.dist
	@if [ ! -f docker/.env ]; then \
		cp docker/.env.dist docker/.env; \
		echo "Fichier docker/.env créé"; \
		echo "N'oubliez pas de configurer les variables dans docker/.env"; \
	else \
		echo "Le fichier docker/.env existe déjà"; \
	fi

init_env_app2: ## Initialise les fichiers .env.development, .env.preprod et .env.production pour app2
	@if [ ! -f sources/app2/.env.development ]; then \
		cp sources/app2/.env.development.example sources/app2/.env.development; \
		echo "Fichier .env.development créé pour app2"; \
		cp sources/app2/.env.dist sources/app2/.env.development; \
		echo "✅ Fichier .env.development créé pour app2"; \
		echo "⚠️  N'oubliez pas de configurer les variables dans .env.development"; \
	else \
		echo "Le fichier .env.development existe déjà pour app2"; \
	fi
	@if [ ! -f sources/app2/.env.preprod ]; then \
		cp sources/app2/.env.dist sources/app2/.env.preprod; \
		echo "✅ Fichier .env.preprod créé pour app2"; \
		echo "⚠️  N'oubliez pas de configurer les variables dans .env.preprod"; \
	else \
		echo "Le fichier .env.preprod existe déjà pour app2"; \
	fi
	@if [ ! -f sources/app2/.env.production ]; then \
		cp sources/app2/.env.dist sources/app2/.env.production; \
		echo "✅ Fichier .env.production créé pour app2"; \
		echo "⚠️  N'oubliez pas de configurer les variables dans .env.production"; \
	else \
		echo "Le fichier .env.production existe déjà pour app2"; \
	fi

init_env_app4: ## Initialise le fichier .env pour app4 (admin) depuis .env.dist
	@if [ ! -f sources/app4/.env ]; then \
		cp sources/app4/.env.dist sources/app4/.env; \
		echo "Fichier .env créé pour app4"; \
		echo "N'oubliez pas de configurer les variables dans sources/app4/.env selon l'environnement"; \
	else \
		echo "Le fichier .env existe déjà pour app4"; \
	fi

init_env_api2: ## Initialise le fichier .env pour API2 depuis .env.dist
	@if [ ! -f sources/api2/.env ]; then \
		cp sources/api2/.env.dist sources/api2/.env; \
		echo "Fichier .env créé pour API2"; \
		echo "N'oubliez pas de configurer les variables dans sources/api2/.env si nécessaire"; \
	else \
		echo "Le fichier sources/api2/.env existe déjà"; \
	fi

init_networks: docker_networks_create ## Alias pour docker_networks_create (crée les réseaux Docker)

check_env: ## Vérifie que les fichiers d'environnement existent et sont configurés
	@echo "🔍 Vérification des fichiers d'environnement..."
	@echo ""
	@errors=0; \
	\
	echo "📁 docker/.env (depuis docker/.env.dist)"; \
	if [ ! -f docker/.env ]; then \
		echo "  ❌ Fichier manquant: docker/.env"; \
		echo "     → Exécutez: make init_env"; \
		errors=$$((errors + 1)); \
	else \
		echo "  ✅ Fichier existe"; \
		missing=""; \
		for var in USER_ID GROUP_ID DB_ROOT_PASSWORD DB_USER DB_PASSWORD DB_NAME; do \
			val=$$(grep "^$$var=" docker/.env 2>/dev/null | cut -d'=' -f2-); \
			if [ -z "$$val" ]; then \
				missing="$$missing $$var"; \
			fi; \
		done; \
		if [ -n "$$missing" ]; then \
			echo "  ⚠️  Variables vides:$$missing"; \
			errors=$$((errors + 1)); \
		else \
			echo "  ✅ Variables principales configurées"; \
		fi; \
	fi; \
	echo ""; \
	\
	echo "📁 sources/commun/MyParams.php (depuis sources/commun/MyParams.php.modele)"; \
	if [ ! -f sources/commun/MyParams.php ]; then \
		echo "  ❌ Fichier manquant: sources/commun/MyParams.php"; \
		echo "     → Copiez MyParams.php.modele vers MyParams.php et configurez-le"; \
		errors=$$((errors + 1)); \
	elif [ ! -s sources/commun/MyParams.php ]; then \
		echo "  ❌ Fichier vide: sources/commun/MyParams.php"; \
		echo "     → Copiez MyParams.php.modele vers MyParams.php et configurez-le"; \
		errors=$$((errors + 1)); \
	else \
		echo "  ✅ Fichier existe et non vide"; \
		missing=""; \
		for var in PARAM_LOCAL_LOGIN PARAM_LOCAL_PASSWORD PARAM_LOCAL_DB PARAM_LOCAL_SERVER; do \
			if ! grep -q "define('$$var'" sources/commun/MyParams.php 2>/dev/null; then \
				missing="$$missing $$var"; \
			else \
				val=$$(grep "define('$$var'" sources/commun/MyParams.php | sed "s/.*define('$$var', *'\\([^']*\\)'.*/\\1/"); \
				if [ -z "$$val" ]; then \
					missing="$$missing $$var"; \
				fi; \
			fi; \
		done; \
		if [ -n "$$missing" ]; then \
			echo "  ⚠️  Variables vides ou manquantes:$$missing"; \
			errors=$$((errors + 1)); \
		else \
			echo "  ✅ Variables principales configurées"; \
		fi; \
	fi; \
	echo ""; \
	\
	echo "📁 sources/app2/.env.* (depuis sources/app2/.env.dist)"; \
	if [ ! -f sources/app2/.env.dist ]; then \
		echo "  ❌ Fichier modèle manquant: sources/app2/.env.dist"; \
		errors=$$((errors + 1)); \
	else \
		echo "  ✅ Fichier modèle existe"; \
	fi; \
	for env in development preprod production; do \
		if [ ! -f sources/app2/.env.$$env ]; then \
			echo "  ❌ Fichier manquant: sources/app2/.env.$$env"; \
			echo "     → Exécutez: make init_env_app2"; \
			errors=$$((errors + 1)); \
		else \
			missing=""; \
			for var in API_BASE_URL BACKEND_BASE_URL; do \
				val=$$(grep "^$$var=" sources/app2/.env.$$env 2>/dev/null | cut -d'=' -f2-); \
				if [ -z "$$val" ]; then \
					missing="$$missing $$var"; \
				fi; \
			done; \
			if [ -n "$$missing" ]; then \
				echo "  ⚠️  .env.$$env - Variables vides:$$missing"; \
				errors=$$((errors + 1)); \
			else \
				echo "  ✅ .env.$$env configuré"; \
			fi; \
		fi; \
	done; \
	echo ""; \
	\
	echo "📁 sources/app4/.env.* (depuis sources/app4/.env.dist)"; \
	if [ ! -f sources/app4/.env.dist ]; then \
		echo "  ❌ Fichier modèle manquant: sources/app4/.env.dist"; \
		errors=$$((errors + 1)); \
	else \
		echo "  ✅ Fichier modèle existe"; \
	fi; \
	for env in development preprod production; do \
		if [ ! -f sources/app4/.env.$$env ]; then \
			echo "  ❌ Fichier manquant: sources/app4/.env.$$env"; \
			echo "     → Exécutez: make init_env_app4"; \
			errors=$$((errors + 1)); \
		else \
			missing=""; \
			for var in API2_BASE_URL; do \
				val=$$(grep "^$$var=" sources/app4/.env.$$env 2>/dev/null | cut -d'=' -f2-); \
				if [ -z "$$val" ]; then \
					missing="$$missing $$var"; \
				fi; \
			done; \
			if [ -n "$$missing" ]; then \
				echo "  ⚠️  .env.$$env - Variables vides:$$missing"; \
				errors=$$((errors + 1)); \
			else \
				echo "  ✅ .env.$$env configuré"; \
			fi; \
		fi; \
	done; \
	echo ""; \
	\
	if [ $$errors -gt 0 ]; then \
		echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"; \
		echo "❌ $$errors problème(s) détecté(s)"; \
		echo ""; \
		echo "💡 Pour initialiser les fichiers manquants: make init"; \
		exit 1; \
	else \
		echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"; \
		echo "✅ Tous les fichiers d'environnement sont configurés!"; \
	fi

## DOCKER - DÉVELOPPEMENT
dev: docker_dev_up ## ⭐ Lance TOUT l'environnement de dev en détaché (legacy + api2 + app2/3/4)
	@echo
	@echo "Environnement de développement démarré (détaché)."
	@echo
	@$(MAKE) --no-print-directory dev_status

dev_status: ## Affiche l'état et les URLs de l'environnement de développement
	@printf '  %-22s %-34s %s\n' "SERVICE" "URL" "ÉTAT"
	@printf '  %-22s %-34s ' "legacy (Apache)" "https://$(KPI_DOMAIN_NAME)/"; \
		curl -sk -o /dev/null -w '%{http_code}\n' --max-time 3 "https://$(KPI_DOMAIN_NAME)/" 2>/dev/null || echo "KO"
	@printf '  %-22s %-34s ' "api2 (FrankenPHP)" "https://$(KPI_DOMAIN_NAME)/api2/doc"; \
		curl -sk -o /dev/null -w '%{http_code}\n' --max-time 3 "https://$(KPI_DOMAIN_NAME)/api2/doc" 2>/dev/null || echo "KO"
	@printf '  %-22s %-34s ' "app2 (Nuxt)" "https://$(NODE_DOMAIN_NAME)/"; \
		curl -sk -o /dev/null -w '%{http_code}\n' --max-time 8 "https://$(NODE_DOMAIN_NAME)/" 2>/dev/null || echo "KO"
	@printf '  %-22s %-34s ' "app4 admin (Nuxt)" "https://$(NODE4_DOMAIN_NAME)/admin2/"; \
		curl -sk -o /dev/null -w '%{http_code}\n' --max-time 8 "https://$(NODE4_DOMAIN_NAME)/admin2/" 2>/dev/null || echo "KO"
	@printf '  %-22s %-34s ' "app3 site public (Nuxt)" "https://$(KPI_DOMAIN_NAME)/"; \
		curl -sk -o /dev/null -w '%{http_code}\n' --max-time 8 "https://$(KPI_DOMAIN_NAME)/" 2>/dev/null || echo "KO"
	@echo
	@echo "  Logs : make api2_logs | make app2_logs | make app4_logs | make dev_logs"
	@echo "  (200/401 = OK. Les serveurs Nuxt mettent ~15 s à démarrer.)"

dev_logs: ## Affiche les logs de tous les containers de dev (Ctrl-C pour quitter)
	$(DOCKER_COMPOSE) -f docker/compose.dev.yaml logs -f --tail 50

dev_down: docker_dev_down ## Arrête tout l'environnement de développement

docker_dev_up: ## Lance les containers Docker en mode développement
	$(DOCKER_COMPOSE) -f docker/compose.dev.yaml up -d --remove-orphans
	@docker network connect network_${APPLICATION_NAME} mailpit 2>/dev/null || true

docker_dev_down: ## Arrête les containers Docker de développement
	$(DOCKER_COMPOSE) -f docker/compose.dev.yaml down --remove-orphans

docker_dev_restart: ## Redémarre les containers Docker de développement
	$(DOCKER_COMPOSE) -f docker/compose.dev.yaml restart

docker_dev_rebuild: ## Reconstruit et relance les containers de développement (après modif Dockerfile)
	@echo "Reconstruction des images Docker (développement)..."
	$(DOCKER_COMPOSE) -f docker/compose.dev.yaml down --remove-orphans
	$(DOCKER_COMPOSE) -f docker/compose.dev.yaml build --no-cache
	$(DOCKER_COMPOSE) -f docker/compose.dev.yaml up -d --remove-orphans
	@echo "Containers reconstruits et relancés"

docker_dev_logs: ## Affiche les logs des containers de développement
	$(DOCKER_COMPOSE) -f docker/compose.dev.yaml logs -f

docker_dev_status: ## Affiche le statut des containers de développement
	$(DOCKER_COMPOSE) -f docker/compose.dev.yaml ps


## DOCKER - PRÉ-PRODUCTION
docker_preprod_up: ## Lance les containers Docker en mode pré-production
	$(DOCKER_COMPOSE) -f docker/compose.preprod.yaml up -d --remove-orphans

docker_preprod_down: ## Arrête les containers Docker de pré-production
	$(DOCKER_COMPOSE) -f docker/compose.preprod.yaml down --remove-orphans

docker_preprod_restart: ## Redémarre les containers Docker de pré-production
	$(DOCKER_COMPOSE) -f docker/compose.preprod.yaml restart

# Sans coupure (DEPLOYMENT_ZERO_DOWNTIME.md § 4.4) : images construites pendant que l'ancienne pile tourne, puis
# `up -d` ne recrée que les conteneurs dont l'image ou la config compose a changé. Jamais de `down`.
docker_preprod_rebuild: ## Reconstruit les images de pré-production (avec cache) puis recrée seulement les conteneurs modifiés
	$(DOCKER_COMPOSE) -f docker/compose.preprod.yaml build
	$(DOCKER_COMPOSE) -f docker/compose.preprod.yaml up -d --remove-orphans
	@echo "Images reconstruites, conteneurs modifiés recréés"

docker_preprod_rebuild_full: ## Reconstruction COMPLÈTE préprod (down + build --no-cache + up) : coupure de plusieurs minutes, usage manuel
	$(DOCKER_COMPOSE) -f docker/compose.preprod.yaml down --remove-orphans
	$(DOCKER_COMPOSE) -f docker/compose.preprod.yaml build --no-cache
	$(DOCKER_COMPOSE) -f docker/compose.preprod.yaml up -d --remove-orphans

docker_preprod_logs: ## Affiche les logs des containers de pré-production
	$(DOCKER_COMPOSE) -f docker/compose.preprod.yaml logs -f

docker_preprod_status: ## Affiche le statut des containers de pré-production
	$(DOCKER_COMPOSE) -f docker/compose.preprod.yaml ps


## DOCKER - PRODUCTION
docker_prod_up: ## Lance les containers Docker en mode production
	$(DOCKER_COMPOSE) -f docker/compose.prod.yaml up -d --remove-orphans

docker_prod_down: ## Arrête les containers Docker de production
	$(DOCKER_COMPOSE) -f docker/compose.prod.yaml down --remove-orphans

docker_prod_restart: ## Redémarre les containers Docker de production
	$(DOCKER_COMPOSE) -f docker/compose.prod.yaml restart

docker_prod_rebuild: ## Reconstruit les images de production (avec cache) puis recrée seulement les conteneurs modifiés
	$(DOCKER_COMPOSE) -f docker/compose.prod.yaml build
	$(DOCKER_COMPOSE) -f docker/compose.prod.yaml up -d --remove-orphans
	@echo "Images reconstruites, conteneurs modifiés recréés"

docker_prod_rebuild_full: ## Reconstruction COMPLÈTE prod (down + build --no-cache + up) : coupure de plusieurs minutes, usage manuel
	$(DOCKER_COMPOSE) -f docker/compose.prod.yaml down --remove-orphans
	$(DOCKER_COMPOSE) -f docker/compose.prod.yaml build --no-cache
	$(DOCKER_COMPOSE) -f docker/compose.prod.yaml up -d --remove-orphans

# Alias `production` (nom long) pour que deploy-wrapper.sh puisse cibler les mêmes
# briques via `make docker_$${ENV}_restart` avec ENV=preprod|production sans casse.
docker_production_restart: docker_prod_restart ## Alias production de docker_prod_restart (deploy-wrapper.sh)
docker_production_rebuild: docker_prod_rebuild ## Alias production de docker_prod_rebuild (deploy-wrapper.sh)

docker_prod_logs: ## Affiche les logs des containers de production
	$(DOCKER_COMPOSE) -f docker/compose.prod.yaml logs -f

docker_prod_status: ## Affiche le statut des containers de production
	$(DOCKER_COMPOSE) -f docker/compose.prod.yaml ps


## APP2 - NUXT (Scrutineering/Charts)
# Redémarre le conteneur d'un serveur Nuxt de dev ($(1) = conteneur, $(2) = app) : remède quand le serveur reste
# en erreur après une série de rechargements à chaud (ex. 500 « Unexpected token '.' » sur toutes les routes).
define node_dev_restart
	@echo "Redémarrage du serveur de dev $(2) ($(1))..."
	@docker restart $(1) >/dev/null 2>&1 \
		|| { echo "⛔ Conteneur $(1) introuvable (lancer : make docker_dev_up)"; exit 1; }
	@echo "✅ $(1) redémarré : Nuxt met ~15 s à répondre. Suivre le démarrage : make $(2)_dev"
endef

app2_dev: ## Suit les logs du serveur Nuxt (app2, port 3002) - démarré par docker_dev_up
	@echo "ℹ️  Le serveur Nuxt (app2) démarre automatiquement avec les containers."
	@echo "   Affichage des logs (Ctrl-C pour quitter, le serveur continue de tourner)."
	@echo
	@$(MAKE) --no-print-directory app2_logs

app2_dev_restart: ## Redémarre le serveur Nuxt de dev (app2), par exemple s'il reste en erreur 500
	$(call node_dev_restart,$(NODE_CONTAINER_NAME),app2)

app2_logs: ## Affiche les logs du serveur Nuxt (app2). Options: lines=200
	docker logs -f --tail $(or $(lines),50) $(NODE_CONTAINER_NAME)

app2_build: ## Build l'application Nuxt (app2) pour la production
	$(DOCKER_EXEC_NODE_NON_INTERACTIVE) sh -c "npm run build"

app2_generate_dev: ## Génère l'application Nuxt (app2) en mode statique pour développement
	$(DOCKER_EXEC_NODE_NON_INTERACTIVE) sh -c "npx dotenv-cli -e .env.development -- nuxt generate"
	@echo "App2 generated (nginx_static serves it without restart)."

# Préprod / prod : build à côté puis bascule (scripts/deploy/release.sh, DEPLOYMENT_ZERO_DOWNTIME.md § 4.1) ;
# la commande de build (APP_ENV, .env.<env>) vit dans release.sh. Le déploiement appelle release.sh directement.
app2_generate_preprod: ## Construit app2 (pré-production) à côté de la version servie, puis bascule sans coupure
	@$(MAKE) --no-print-directory release_deploy app=app2 env=preprod

app2_generate_production: ## Construit app2 (production) à côté de la version servie, puis bascule sans coupure
	@$(MAKE) --no-print-directory release_deploy app=app2 env=production

app2_generate_prod: app2_generate_production ## Alias pour app2_generate_production

app2_lint: ## Exécute ESLint sur app2
	$(DOCKER_EXEC_NODE) sh -c "npm run lint"

app2_bash: ## Ouvre un shell dans le container Node (app2)
	$(DOCKER_EXEC_NODE) sh


## APP2 - NPM
app2_npm_install: ## Installe toutes les dépendances npm pour app2
	@echo "Installation des dépendances npm pour app2 (container: $(NODE_CONTAINER_NAME))..."
	$(DOCKER_EXEC_NODE) sh -c "npm install"

app2_npm_ls: ## Liste les modules npm installés dans app2
	@echo "Modules npm dans app2 (container: $(NODE_CONTAINER_NAME)):"
	$(DOCKER_EXEC_NODE) sh -c "ls -l node_modules/@nuxtjs"

app2_npm_clean: ## Supprime node_modules et package-lock.json de app2
	@echo "Nettoyage de node_modules pour app2 (container: $(NODE_CONTAINER_NAME))..."
	$(DOCKER_EXEC_NODE) sh -c "rm -rf node_modules package-lock.json"

app2_npm_update: ## Met à jour toutes les dépendances npm de app2
	@echo "Mise à jour des dépendances npm pour app2 (container: $(NODE_CONTAINER_NAME))..."
	$(DOCKER_EXEC_NODE) sh -c "npm update"

app2_npm_update_lock: ## Régénère le package-lock.json de app2 via container temporaire (Node 22)
	@echo "Régénération du package-lock.json pour app2 (vrai npm install en dossier isolé)..."
	@# NE PAS utiliser --package-lock-only : il ne résout pas les peer deps et produit
	@# un lock désynchronisé (npm ci échoue ensuite). NE PAS installer sur sources/app2
	@# monté : node_modules/.nuxt seraient écrits en root et casseraient le dev (EACCES).
	@# On copie uniquement les manifests dans un dossier temporaire, on installe pour de
	@# vrai, puis on récupère le seul package-lock.json régénéré.
	@tmp=$$(mktemp -d) ; \
		cp sources/app2/package.json sources/app2/package-lock.json "$$tmp/" ; \
		docker run --rm -v "$$tmp:/app" -w /app node:22-alpine \
			sh -c "npm install --ignore-scripts --no-audit --no-fund && rm -rf node_modules" ; \
		cp "$$tmp/package-lock.json" sources/app2/package-lock.json ; \
		rm -rf "$$tmp"
	@echo "package-lock.json mis à jour. Pensez à le committer."

app2_npm_add: ## Ajoute un package npm à app2 (usage: make app2_npm_add package=uuid)
	@echo "Ajout du package $(package) pour app2 (container: $(NODE_CONTAINER_NAME))..."
	$(DOCKER_EXEC_NODE) sh -c "npm install $(package)"

app2_npm_add_dev: ## Ajoute un package npm de dev à app2 (usage: make app2_npm_add_dev package=eslint)
	@echo "Ajout du package de dev $(package) pour app2 (container: $(NODE_CONTAINER_NAME))..."
	$(DOCKER_EXEC_NODE) sh -c "npm install -D $(package)"


## APP3 - NUXT SSR (site public, beta) — cf. sources/app3/README.md
app3_dev: ## Suit les logs du serveur Nuxt de dev (app3, https://$(KPI_DOMAIN_NAME)) - démarré par docker_dev_up
	@$(MAKE) --no-print-directory app3_logs

app3_dev_restart: ## Redémarre le serveur Nuxt de dev (app3) ; en préprod/prod, c'est app3_restart
	$(call node_dev_restart,$(NODE3_CONTAINER_NAME),app3)

app3_logs: ## Logs du site public : serveur SSR (préprod/prod) s'il existe, sinon serveur de dev. Options: lines=200
	@if docker inspect $(APP3_CONTAINER_NAME) >/dev/null 2>&1; then \
		docker logs -f --tail $(or $(lines),50) $(APP3_CONTAINER_NAME); \
	else \
		docker logs -f --tail $(or $(lines),50) $(NODE3_CONTAINER_NAME); \
	fi

app2_test: ## Tests unitaires d'app2 (Vitest : utils purs) dans le conteneur de dev
	$(DOCKER_EXEC_NODE_NON_INTERACTIVE) sh -c "npm test"

app2_coverage: ## Tests d'app2 + rapport de couverture (app2/coverage/)
	$(DOCKER_EXEC_NODE_NON_INTERACTIVE) sh -c "npm run test:coverage"

app3_test: ## Tests du site public (Vitest : unit, composants, e2e) dans le conteneur de dev
	$(DOCKER_EXEC_NODE3_NON_INTERACTIVE) sh -c "npm test"

app3_coverage: ## Tests du site public + rapport de couverture (app3/coverage/, sans seuil)
	$(DOCKER_EXEC_NODE3_NON_INTERACTIVE) sh -c "npm run test:coverage"

app3_lint: ## ESLint + typecheck du site public (app3)
	$(DOCKER_EXEC_NODE3_NON_INTERACTIVE) sh -c "npm run lint && npm run typecheck"

app3_bash: ## Ouvre un shell dans le conteneur Node de dev (app3)
	$(DOCKER_EXEC_NODE3) sh

# Premier démarrage : node_app3 lance `npm run dev` au boot et redémarre en boucle sans node_modules,
# donc `docker exec` y est impossible. Installation via un conteneur temporaire, avec l'UID de l'hôte.
app3_npm_ci: ## Installe les dépendances d'app3 (lockfile) via un conteneur temporaire — 1er démarrage du dev
	docker run --rm -u "$(USER_ID):$(GROUP_ID)" -e npm_config_cache=/tmp/.npm -v "$(CURDIR)/sources:/src" -w /src/app3 node:22-alpine npm ci
	@docker restart $(NODE3_CONTAINER_NAME) >/dev/null 2>&1 && echo "✅ $(NODE3_CONTAINER_NAME) redémarré" || true

app3_npm_install: ## Installe les dépendances npm d'app3 (conteneur de dev)
	$(DOCKER_EXEC_NODE3) sh -c "npm install"

app3_npm_add: ## Ajoute un package npm à app3 (usage: make app3_npm_add package=<nom>)
	$(DOCKER_EXEC_NODE3) sh -c "npm install $(package)"

app3_npm_add_dev: ## Ajoute un package npm de dev à app3 (usage: make app3_npm_add_dev package=<nom>)
	$(DOCKER_EXEC_NODE3) sh -c "npm install -D $(package)"

# Build SSR à côté de la version servie (release.sh copie aussi ../kpi-layer), bascule, puis redémarrage du
# conteneur app3, qui démarre sur le chemin réel de la version active (compose). Un même build sert préprod et
# prod (configuration runtime NUXT_* des compose). app3 sert www depuis le 2026-12-07 : un échec est bloquant.
app3_generate_preprod: ## Construit le site public (SSR) à côté, bascule puis redémarre le conteneur app3 (préprod)
	@$(MAKE) --no-print-directory release_deploy app=app3 env=preprod
	@$(MAKE) --no-print-directory app3_restart

app3_generate_production: ## Construit le site public (SSR) à côté, bascule puis redémarre le conteneur app3 (production)
	@$(MAKE) --no-print-directory release_deploy app=app3 env=production
	@$(MAKE) --no-print-directory app3_restart

app3_generate_prod: app3_generate_production ## Alias pour app3_generate_production

app3_restart: ## Redémarre le serveur SSR du site public (app3) pour charger la version active
	@docker inspect $(APP3_CONTAINER_NAME) >/dev/null 2>&1 \
		|| { echo "⛔ $(APP3_CONTAINER_NAME) absent : le créer avec make docker_<env>_up"; exit 1; }
	@docker restart $(APP3_CONTAINER_NAME) >/dev/null && echo "✅ $(APP3_CONTAINER_NAME) redémarré"


## VERSIONS DES APPS NUXT (préprod / prod) — scripts/deploy/release.sh, DEPLOYMENT_ZERO_DOWNTIME.md § 4
RELEASE_SH = scripts/deploy/release.sh

release_deploy: ## Construit <app> pour <env> sur le commit courant puis bascule (usage: make release_deploy app=app2 env=preprod)
	@id=$$($(RELEASE_SH) build "$(app)" "$(env)" "$$(git rev-parse HEAD)") \
		&& $(RELEASE_SH) activate "$(app)" "$$id" \
		&& $(RELEASE_SH) prune "$(app)"

release_current: ## Affiche la version active de <app> (usage: make release_current app=app2)
	@$(RELEASE_SH) current "$(app)"

release_list: ## Liste les versions disponibles de <app>, la version active en premier (usage: make release_list app=app2)
	@echo "active : $$($(RELEASE_SH) current "$(app)")"
	@ls -1r sources/$(app)/.releases 2>/dev/null || true

release_activate: ## Rebascule <app> sur une version existante (usage: make release_activate app=app2 id=<id>)
	@$(RELEASE_SH) activate "$(app)" "$(id)"
	@if [ "$(app)" = app3 ]; then $(MAKE) --no-print-directory app3_restart; fi

runtime_config_write: ## Écrit la config d'exécution d'app2 et app4 depuis docker/.env (préprod/prod ; joué à chaque déploiement)
	@scripts/deploy/write-runtime-config.sh all

downtime_probe: ## Mesure la coupure pendant un déploiement (usage: make downtime_probe duration=600 urls="https://… https://…")
	@scripts/deploy/downtime-probe.sh "$(or $(duration),600)" $(urls)


## APP4 - NUXT (Admin)
app4_dev: ## Suit les logs du serveur Nuxt (app4 admin, port 3004) - démarré par docker_dev_up
	@echo "ℹ️  Le serveur Nuxt (app4) démarre automatiquement avec les containers."
	@echo "   Affichage des logs (Ctrl-C pour quitter, le serveur continue de tourner)."
	@echo
	@$(MAKE) --no-print-directory app4_logs

app4_dev_restart: ## Redémarre le serveur Nuxt de dev (app4 admin), par exemple s'il reste en erreur 500
	$(call node_dev_restart,$(NODE4_CONTAINER_NAME),app4)

app4_logs: ## Affiche les logs du serveur Nuxt (app4 admin). Options: lines=200
	docker logs -f --tail $(or $(lines),50) $(NODE4_CONTAINER_NAME)

app4_build: ## Build l'application Nuxt (app4 admin) pour la production
	$(DOCKER_EXEC_NODE4_NON_INTERACTIVE) sh -c "npm run build"

app4_generate: ## Génère l'application Nuxt (app4 admin) en mode statique (utilise .env)
	$(DOCKER_EXEC_NODE4_NON_INTERACTIVE) sh -c "APP_ENV=$${APP_ENV:-development} npx nuxt generate"
	@echo "App4 generated (nginx_static serves it without restart)."

app4_generate_dev: ## Génère l'application Nuxt (app4 admin) en mode statique pour développement
# APP_ENV=development : `nuxt generate` force NODE_ENV=production, donc sans cela appEnv
# vaudrait 'production' et le bandeau jaune + badge DEV n'apparaîtraient pas sur /admin2.
	$(DOCKER_EXEC_NODE4_NON_INTERACTIVE) sh -c "APP_ENV=development npx nuxt generate"
	@echo "App4 generated (nginx_static serves it without restart)."

# Build à côté puis bascule (release.sh) : APP_ENV=<env> y est passé au build (bandeau « préprod expérimentale »
# en préprod, inconditionnellement désactivé en prod) et le package-lock.json versionné y est restauré.
app4_generate_preprod: ## Construit app4 (pré-production) à côté de la version servie, puis bascule sans coupure
	@$(MAKE) --no-print-directory release_deploy app=app4 env=preprod

app4_generate_prod: ## Construit app4 (production) à côté de la version servie, puis bascule sans coupure
	@$(MAKE) --no-print-directory release_deploy app=app4 env=production

app4_generate_production: app4_generate_prod ## Alias production de app4_generate_prod (deploy-wrapper.sh)

app4_lint: ## Exécute ESLint sur app4
	$(DOCKER_EXEC_NODE4) sh -c "npm run lint"

app4_test: ## Tests unitaires d'app4 (Vitest : utils purs, sans Nuxt) dans le conteneur de dev
	$(DOCKER_EXEC_NODE4_NON_INTERACTIVE) sh -c "npm test"

app4_coverage: ## Tests d'app4 + rapport de couverture (app4/coverage/, sans seuil)
	$(DOCKER_EXEC_NODE4_NON_INTERACTIVE) sh -c "npm run test:coverage"

app4_bash: ## Ouvre un shell dans le container Node (app4 admin)
	$(DOCKER_EXEC_NODE4) sh


## APP4 - NPM
app4_npm_install: ## Installe toutes les dépendances npm pour app4
	@echo "Installation des dépendances npm pour app4 (container: $(NODE4_CONTAINER_NAME))..."
	$(DOCKER_EXEC_NODE4) sh -c "npm install"

app4_npm_ls: ## Liste les modules npm installés dans app4
	@echo "Modules npm dans app4 (container: $(NODE4_CONTAINER_NAME)):"
	$(DOCKER_EXEC_NODE4) sh -c "ls -l node_modules/@nuxtjs"

app4_npm_clean: ## Supprime node_modules et package-lock.json de app4
	@echo "Nettoyage de node_modules pour app4 (container: $(NODE4_CONTAINER_NAME))..."
	$(DOCKER_EXEC_NODE4) sh -c "rm -rf node_modules package-lock.json"

app4_npm_update: ## Met à jour toutes les dépendances npm de app4
	@echo "Mise à jour des dépendances npm pour app4 (container: $(NODE4_CONTAINER_NAME))..."
	$(DOCKER_EXEC_NODE4) sh -c "npm update"

app4_npm_update_lock: ## Régénère le package-lock.json de app4 via container temporaire (Node 22)
	@echo "Régénération du package-lock.json pour app4 (vrai npm install en dossier isolé)..."
	@# NE PAS utiliser --package-lock-only : il ne résout pas les peer deps et produit
	@# un lock désynchronisé (npm ci échoue ensuite). NE PAS installer sur sources/app4
	@# monté : node_modules/.nuxt seraient écrits en root et casseraient le dev (EACCES).
	@# On copie uniquement les manifests dans un dossier temporaire, on installe pour de
	@# vrai, puis on récupère le seul package-lock.json régénéré.
	@tmp=$$(mktemp -d) ; \
		cp sources/app4/package.json sources/app4/package-lock.json "$$tmp/" ; \
		docker run --rm -v "$$tmp:/app" -w /app node:22-alpine \
			sh -c "npm install --ignore-scripts --no-audit --no-fund && rm -rf node_modules" ; \
		cp "$$tmp/package-lock.json" sources/app4/package-lock.json ; \
		rm -rf "$$tmp"
	@echo "package-lock.json mis à jour. Pensez à le committer."

app4_npm_add: ## Ajoute un package npm à app4 (usage: make app4_npm_add package=uuid)
	@echo "Ajout du package $(package) pour app4 (container: $(NODE4_CONTAINER_NAME))..."
	$(DOCKER_EXEC_NODE4) sh -c "npm install $(package)"

app4_npm_add_dev: ## Ajoute un package npm de dev à app4 (usage: make app4_npm_add_dev package=eslint)
	@echo "Ajout du package de dev $(package) pour app4 (container: $(NODE4_CONTAINER_NAME))..."
	$(DOCKER_EXEC_NODE4) sh -c "npm install -D $(package)"


## BACKEND - COMPOSER (PHP)
backend_composer_install: ## Installe les dépendances Composer (sources/vendor/)
	@echo "Installation des dépendances Composer (container: $(PHP_CONTAINER_NAME))..."
	$(DOCKER_EXEC_PHP_NON_INTERACTIVE) bash -c "cd /var/www/html && composer install"
	@echo "Dépendances Composer installées"

backend_composer_update: ## Met à jour les dépendances Composer
	@echo "Mise à jour des dépendances Composer (container: $(PHP_CONTAINER_NAME))..."
	$(DOCKER_EXEC_PHP_NON_INTERACTIVE) bash -c "cd /var/www/html && composer update"
	@echo "Dépendances Composer mises à jour"

backend_composer_require: ## Ajoute un package Composer (usage: make backend_composer_require package=vendor/package)
	@if [ -z "$(package)" ]; then \
		echo "Erreur: spécifiez un package (make backend_composer_require package=vendor/package)"; \
		exit 1; \
	fi
	@echo "Ajout du package $(package) (container: $(PHP_CONTAINER_NAME))..."
	$(DOCKER_EXEC_PHP_NON_INTERACTIVE) bash -c "cd /var/www/html && composer require $(package)"
	@echo "Package $(package) ajouté"

backend_composer_require_dev: ## Ajoute un package Composer de dev (usage: make backend_composer_require_dev package=vendor/package)
	@if [ -z "$(package)" ]; then \
		echo "Erreur: spécifiez un package (make backend_composer_require_dev package=vendor/package)"; \
		exit 1; \
	fi
	@echo "Ajout du package de dev $(package) (container: $(PHP_CONTAINER_NAME))..."
	$(DOCKER_EXEC_PHP_NON_INTERACTIVE) bash -c "cd /var/www/html && composer require --dev $(package)"
	@echo "Package de dev $(package) ajouté"

backend_composer_dump: ## Regénère l'autoloader Composer
	@echo "Regénération de l'autoloader Composer (container: $(PHP_CONTAINER_NAME))..."
	$(DOCKER_EXEC_PHP_NON_INTERACTIVE) bash -c "cd /var/www/html && composer dump-autoload"
	@echo "Autoloader Composer regénéré"

backend_bash: ## Ouvre un shell bash dans le container PHP
	$(DOCKER_EXEC_PHP) bash


## BACKEND - NPM (JavaScript Libraries)
backend_npm_install: ## Installe les dépendances npm du backend (sources/package.json) via container temporaire
	@if [ ! -f sources/package.json ]; then \
		echo "Aucun package.json trouvé dans sources/"; \
		echo "Créez d'abord sources/package.json avec: make backend_npm_init"; \
		exit 1; \
	fi
	@echo "Installation des dépendances JavaScript du backend..."
	@docker run --rm -v $(PWD)/sources:/app -w /app node:20-alpine sh -c "npm install"
	@echo "Dépendances installées dans sources/node_modules/"

backend_npm_init: ## Initialise package.json dans sources/ (si absent)
	@if [ -f sources/package.json ]; then \
		echo "Le fichier sources/package.json existe déjà"; \
		exit 1; \
	fi
	@echo "Création de package.json dans sources/..."
	@docker run --rm -v $(PWD)/sources:/app -w /app node:20-alpine sh -c "npm init -y"
	@echo "Fichier package.json créé dans sources/"
	@echo "Modifiez sources/package.json puis lancez: make backend_npm_install"

backend_npm_add: ## Ajoute un package npm au backend (usage: make backend_npm_add package=flatpickr)
	@if [ -z "$(package)" ]; then \
		echo "Erreur: spécifiez un package (make backend_npm_add package=flatpickr)"; \
		exit 1; \
	fi
	@if [ ! -f sources/package.json ]; then \
		echo "Aucun package.json trouvé. Initialisation..."; \
		$(MAKE) backend_npm_init; \
	fi
	@echo "Installation de $(package)..."
	@docker run --rm -v $(PWD)/sources:/app -w /app node:20-alpine sh -c "npm install $(package)"
	@echo "Package $(package) installé"
	@echo "Fichiers disponibles dans sources/node_modules/$(package)/"

backend_npm_update: ## Met à jour les dépendances npm du backend
	@if [ ! -f sources/package.json ]; then \
		echo "Aucun package.json trouvé dans sources/"; \
		exit 1; \
	fi
	@echo "Mise à jour des dépendances JavaScript du backend..."
	@docker run --rm -v $(PWD)/sources:/app -w /app node:20-alpine sh -c "npm update"
	@echo "Dépendances mises à jour"

backend_npm_ls: ## Liste les packages npm installés dans le backend
	@if [ ! -d sources/node_modules ]; then \
		echo "Aucun node_modules trouvé dans sources/"; \
		echo "Lancez d'abord: make backend_npm_install"; \
		exit 1; \
	fi
	@echo "Packages npm installés dans sources/:"
	@docker run --rm -v $(PWD)/sources:/app -w /app node:20-alpine sh -c "npm list --depth=0"

backend_npm_clean: ## Supprime node_modules du backend (attention: supprime toutes les libs JS)
	@echo "Suppression de sources/node_modules..."
	@rm -rf sources/node_modules
	@rm -f sources/package-lock.json
	@echo "node_modules et package-lock.json supprimés"


## API2 - SYMFONY (Symfony 7.4 LTS + API Platform 4.3) - servi par FrankenPHP (worker + Mercure)
# ⚠️ EXCEPTION : composer reste dans le conteneur Apache, contrairement aux cibles console.
# composer.json d'api2 dépend de mpdf et phpoffice/phpspreadsheet, qui exigent ext-gd.
# L'image FrankenPHP n'embarque que pdo/pdo_mysql/intl/zip (cf. Dockerfile.api2) : composer
# y refuse l'install ("requires ext-gd"). Le conteneur Apache a gd et monte le même
# sources/api2, le vendor/ produit est donc identique.
# Ne PAS "corriger" en passant sur DOCKER_EXEC_API2 sans avoir ajouté gd à Dockerfile.api2.
api2_composer_install: ## Installe les dépendances Composer pour API2 (Symfony)
	@echo "Installation des dépendances Composer pour API2 (container: $(PHP_CONTAINER_NAME) - a ext-gd)..."
	$(DOCKER_EXEC_PHP_NON_INTERACTIVE) bash -c "cd /var/www/html/api2 && composer install --no-interaction --prefer-dist --optimize-autoloader"
	@echo "Dépendances Composer installées pour API2"

api2_composer_update: ## Met à jour les dépendances Composer pour API2
	@echo "Mise à jour des dépendances Composer pour API2 (container: $(PHP_CONTAINER_NAME) - a ext-gd)..."
	$(DOCKER_EXEC_PHP_NON_INTERACTIVE) bash -c "cd /var/www/html/api2 && composer update --no-interaction"
	@echo "Dépendances Composer mises à jour pour API2"

api2_composer_require: ## Ajoute un package Composer à API2 (usage: make api2_composer_require package=vendor/package)
	@if [ -z "$(package)" ]; then \
		echo "Erreur: spécifiez un package (make api2_composer_require package=vendor/package)"; \
		exit 1; \
	fi
	@echo "Ajout du package $(package) à API2 (container: $(PHP_CONTAINER_NAME) - a ext-gd)..."
	$(DOCKER_EXEC_PHP_NON_INTERACTIVE) bash -c "cd /var/www/html/api2 && composer require $(package) --no-interaction"
	@echo "Package $(package) ajouté à API2"

# ⚠️ La console DOIT tourner dans le conteneur api2 (FrankenPHP), pas dans le conteneur
# Apache : celui-ci n'a pas APP_ENV=prod, il écrivait donc un cache "dev" dans le volume
# partagé var/cache/ d'un api2 tournant en prod → 404 au redémarrage du worker.
pdf_tokens_sync: ## Recopie dans api2 les jetons de charte, polices et logos d'app4 et app3 utilisés par les PDF (PDF_GOTENBERG.md § 8.1)
	@docker exec $(APPLICATION_NAME)_api2 php bin/console app:pdf:sync-assets --sources=/var/www/html \
		|| { echo "Échec : conteneur $(APPLICATION_NAME)_api2 introuvable ou console en erreur"; exit 1; }
	@echo "Relire puis commiter sources/api2/assets/pdf/ (le test ChartTokensTest échoue tant qu'ils diffèrent)."

event_icon_sync: ## Recopie le pictogramme de l'événement de kpi-layer dans app2, app4, le kit de marque et les PDF (FEATURE_EVENT_PICTOGRAM.md § 3)
	node scripts/ci/event-icon-copies.mjs --sync

gotenberg_logs: ## Logs du conteneur Gotenberg (rendu PDF). Options: lines=200
	docker logs -f --tail $(or $(lines),50) $(APPLICATION_NAME)_gotenberg

nginx_static_reload: ## Recharge la conf de nginx_static (app2 + /admin2) après un changement de docker/config/nginx-static/ (dossier monté : la conf relue est bien la nouvelle) ; valide la conf d'abord
	docker exec $(APPLICATION_NAME)_nginx_static nginx -t
	docker exec $(APPLICATION_NAME)_nginx_static nginx -s reload

api2_cache_clear: ## Vide le cache Symfony de API2 (+ préchauffe, puis recycle le worker)
	@echo "Vidage du cache Symfony pour API2 (container: $(APPLICATION_NAME)_api2)..."
	@docker exec $(APPLICATION_NAME)_api2 php bin/console cache:clear \
		|| { echo "Échec : conteneur $(APPLICATION_NAME)_api2 introuvable ou console en erreur"; exit 1; }
	@echo "Cache Symfony vidé pour API2"
	@# Préchauffage AVANT le restart : les workers redémarrent sur un cache complet.
	@# Sans cela, les 4 workers rebootent en parallèle sur un cache vide et les
	@# requêtes qui arrivent pendant la reconstruction partent en 404.
	@$(MAKE) --no-print-directory api2_cache_warmup
	@$(MAKE) --no-print-directory api2_restart

# Recyclage À CHAUD via l'API admin de Caddy (localhost:2019), et NON `docker restart` :
# un restart fait disparaître le conteneur du réseau, Traefik retire alors le routeur
# api2preprod et le routeur legacy (Host seul) récupère /api2 → ~25 s de 404 Apache.
# Le reload garde le conteneur en place : zéro coupure (cf. §8quater de l'analyse).
# `Cache-Control: must-revalidate` est nécessaire, sinon Caddy répond "config is
# unchanged" et ne recycle rien.
api2_restart: ## Recycle le worker FrankenPHP d'API2 à chaud, sans coupure (après un changement de code/cache)
	@echo "Recyclage à chaud du worker FrankenPHP ($(APPLICATION_NAME)_api2)..."
	@docker exec $(APPLICATION_NAME)_api2 sh -c 'curl -fsS -X POST http://localhost:2019/load \
		-H "Content-Type: application/json" \
		-H "Cache-Control: must-revalidate" \
		-d @/config/caddy/autosave.json -o /dev/null' >/dev/null 2>&1 \
		&& { echo "Worker FrankenPHP recyclé (sans coupure)"; exit 0; } \
		|| { \
			echo "API admin injoignable — repli sur docker restart (coupure de ~25 s attendue)"; \
			docker restart $(APPLICATION_NAME)_api2 >/dev/null 2>&1 \
				&& echo "Worker FrankenPHP redémarré (via docker restart)" \
				|| echo "Conteneur $(APPLICATION_NAME)_api2 introuvable (api2 servi par Apache ?)"; \
		}

api2_logs: ## Affiche les logs d'API2/FrankenPHP (erreurs PHP + Symfony). Options: lines=200
	docker logs -f --tail $(or $(lines),100) $(APPLICATION_NAME)_api2

api2_logs_errors: ## Filtre uniquement les erreurs dans les logs d'API2
	@docker logs --tail 2000 $(APPLICATION_NAME)_api2 2>&1 \
		| grep -iE 'error|fatal|exception|warning|deprecat' \
		| tail -50 \
		|| echo "Aucune erreur dans les 2000 dernières lignes"

api2_bash: ## Ouvre un shell bash dans le container API2 (FrankenPHP)
	$(DOCKER_EXEC_API2) bash

TRAEFIK_CERTS_PATH ?= /home/laurent/Documents/dev/traefik/certs

dev_certs: ## Régénère le certificat mkcert pour les domaines .localhost (supprime les alertes Firefox)
	@command -v mkcert >/dev/null 2>&1 || { echo "❌ mkcert absent. Installer: apt install mkcert"; exit 1; }
	@test -d "$(TRAEFIK_CERTS_PATH)" || { echo "❌ $(TRAEFIK_CERTS_PATH) introuvable (variable TRAEFIK_CERTS_PATH)"; exit 1; }
	@echo "Sauvegarde du certificat actuel..."
	@cd "$(TRAEFIK_CERTS_PATH)" && cp local-cert.pem local-cert.pem.bak 2>/dev/null || true
	@cd "$(TRAEFIK_CERTS_PATH)" && cp local-key.pem local-key.pem.bak 2>/dev/null || true
	@echo "Génération du certificat (.localhost + .local existants)..."
	@cd "$(TRAEFIK_CERTS_PATH)" && mkcert -cert-file local-cert.pem -key-file local-key.pem \
		'$(KPI_DOMAIN_NAME)' '*.$(KPI_DOMAIN_NAME)' '$(NODE_DOMAIN_NAME)' '$(NODE4_DOMAIN_NAME)' \
		'$(NODE_LIVE_DOMAIN_NAME)' '$(MYADMIN_DOMAIN_NAME)' \
		'localhost' '127.0.0.1' '::1' \
		'kpi.local' 'kpi-node.local' 'kpi-8.local' 'kpi-myadmin.local' 'dashboard.local'
	@echo
	@echo "✅ Certificat régénéré. Redémarrage de Traefik..."
	@docker restart traefik >/dev/null 2>&1 && echo "✅ Traefik redémarré" || echo "⚠️  Redémarrez Traefik manuellement"
	@echo
	@echo "→ Fermez complètement Firefox et rouvrez : plus d'exception de sécurité."
	@echo "  (Si l'alerte persiste : mkcert -install, puis redémarrer Firefox.)"

mercure_generate_secret: ## Génère un secret JWT Mercure (usage: make mercure_generate_secret)
	@echo "Secret JWT Mercure généré (32 octets, hex) :"
	@echo
	@echo "  MERCURE_JWT_SECRET=$$(openssl rand -hex 32)"
	@echo
	@echo "→ Copiez cette ligne dans docker/.env (remplacez la valeur existante),"
	@echo "  puis redémarrez api2 : make api2_restart"
	@echo
	@echo "⚠️  Un secret DIFFÉRENT par environnement (dev / préprod / prod)."
	@echo "    Ne jamais le committer : docker/.env n'est pas versionné."

# ⚠️ Comme api2_cache_clear : la console doit tourner dans le conteneur api2 (APP_ENV=prod
# hors dev), sinon on regénère un cache "dev" dans le volume partagé var/cache/.
api2_cache_warmup: ## Préchauffe le cache Symfony de API2 (sans recycler le worker)
	@echo "Préchauffage du cache Symfony pour API2 (container: $(APPLICATION_NAME)_api2)..."
	@docker exec $(APPLICATION_NAME)_api2 php bin/console cache:warmup \
		|| { echo "Échec : conteneur $(APPLICATION_NAME)_api2 introuvable ou console en erreur"; exit 1; }
	@echo "Cache Symfony préchauffé pour API2"

api2_migrations_diff: ## Génère une migration Doctrine pour API2 (détecte les changements)
	@echo "Génération d'une migration Doctrine pour API2 (container: $(API2_CONTAINER_NAME))..."
	$(DOCKER_EXEC_API2_NON_INTERACTIVE) php bin/console doctrine:migrations:diff
	@echo "Migration générée pour API2"

api2_migrations_migrate: ## Exécute les migrations Doctrine pour API2
	@echo "Exécution des migrations Doctrine pour API2 (container: $(API2_CONTAINER_NAME))..."
	@# Les nouvelles évolutions de schéma sont des migrations Doctrine (sources/api2/migrations/), jouées ici à chaque
	@# déploiement. --allow-no-migration garde la commande sans erreur si le dossier est un jour vidé (sans cette
	@# option Doctrine sort en ERREUR "The version latest couldn't be reached" et ferait rollback le déploiement).
	$(DOCKER_EXEC_API2_NON_INTERACTIVE) php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
	@echo "Migrations exécutées pour API2"

# Médailles de match (DOC/specs/public/FEATURE_MATCH_MEDALS.md § 6.3) : chaque saison est calculée avec SES seuils.
# compute = calcul complet d'UNE saison avec les seuils actuels (config/packages/match_medals.yaml) ; les autres
# saisons gardent leurs résultats. sync = mise à jour au fil de l'eau (cron toutes les 10 min, cf. CRON_DOCUMENTATION.md).
api2_match_medals_compute: ## Calcule les médailles de match d'une saison avec les seuils actuels (make api2_match_medals_compute season=2026)
	@[ -n "$(season)" ] || { echo "⛔ Usage : make api2_match_medals_compute season=<AAAA> (une saison à la fois)"; exit 1; }
	$(DOCKER_EXEC_API2_NON_INTERACTIVE) php bin/console app:match-medals:compute --season=$(season)

api2_match_medals_groups: ## Calcule les médailles de groupe d'une saison, groupes terminés seulement (make api2_match_medals_groups season=2027)
	@[ -n "$(season)" ] || { echo "⛔ Usage : make api2_match_medals_groups season=<AAAA>"; exit 1; }
	$(DOCKER_EXEC_API2_NON_INTERACTIVE) php bin/console app:match-medals:groups --season=$(season)

api2_match_medals_sync: ## Met à jour les médailles des matchs validés nouveaux ou modifiés (ce que fait le cron)
	$(DOCKER_EXEC_API2_NON_INTERACTIVE) php bin/console app:match-medals:sync

# Cartes images du partage des médailles (DOC/specs/public/FEATURE_MEDAL_SHARING.md § 11.3 à 11.5).
api2_medal_cards_fallback: ## Rend les images de repli des médailles publiées (au déploiement et après une modification du catalogue)
	$(DOCKER_EXEC_API2_NON_INTERACTIVE) php bin/console app:medal-cards:fallback

api2_medal_cards_prerender: ## Pré-rend les cartes ★★★ (sans argument : ce que fait le cron ; make api2_medal_cards_prerender season=AAAA [since=AAAA-MM-JJ] pour la révélation)
	$(DOCKER_EXEC_API2_NON_INTERACTIVE) php bin/console app:medal-cards:prerender $(if $(season),--season=$(season)) $(if $(since),--since=$(since))

api2_medal_cards_purge: ## Supprime les cartes non lues depuis 90 jours (ce que fait le cron) ; token=<jeton> : toutes les cartes d'une attribution
	$(DOCKER_EXEC_API2_NON_INTERACTIVE) php bin/console app:medal-cards:purge $(if $(token),--token=$(token))

# Cumuls de cartons et suspensions (DOC/specs/FEATURE_CARD_SUSPENSIONS.md S13) : ce que fait le cron toutes les 10 min,
# sur la saison active. silent=1 enregistre sans e-mail ni rapport (mise en service sur une saison en cours).
api2_card_suspensions_sync: ## Détecte les cumuls de cartons et notifie les nouvelles suspensions (make api2_card_suspensions_sync [season=AAAA] [silent=1])
	$(DOCKER_EXEC_API2_NON_INTERACTIVE) php bin/console app:card-suspensions:sync $(if $(season),--season=$(season)) $(if $(silent),--silent)

api2_assets_install: ## Installe les assets pour API2
	@echo "Installation des assets pour API2 (container: $(API2_CONTAINER_NAME))..."
	$(DOCKER_EXEC_API2_NON_INTERACTIVE) php bin/console assets:install public
	@echo "Assets installés pour API2"

api2_jwt_generate_keys: ## Génère les clés RSA pour JWT (API2) - reproductible sur chaque environnement
	@echo "Génération des clés JWT pour API2..."
	@if [ ! -f sources/api2/.env ]; then \
		echo "Erreur: sources/api2/.env n'existe pas"; \
		echo "   Exécutez d'abord: make init_env_api2"; \
		exit 1; \
	fi
	$(DOCKER_EXEC_API2_NON_INTERACTIVE) sh -c "\
		if ! grep -q '^JWT_PASSPHRASE=' .env; then \
			echo 'Erreur: JWT_PASSPHRASE non défini dans sources/api2/.env'; \
			echo '   Exemple: JWT_PASSPHRASE=votre_passphrase_secrete'; \
			exit 1; \
		fi && \
		export \$$(grep -v '^#' .env | grep JWT_PASSPHRASE | xargs) && \
		mkdir -p config/jwt && \
		openssl genpkey -out config/jwt/private.pem -aes256 -algorithm rsa -pkeyopt rsa_keygen_bits:4096 -pass pass:\$$JWT_PASSPHRASE && \
		openssl pkey -in config/jwt/private.pem -out config/jwt/public.pem -pubout -passin pass:\$$JWT_PASSPHRASE && \
		chmod 644 config/jwt/public.pem && \
		chmod 600 config/jwt/private.pem"
	@echo "Clés JWT générées dans sources/api2/config/jwt/"
	@echo "   - private.pem (clé privée, chmod 600)"
	@echo "   - public.pem (clé publique, chmod 644)"
	@echo ""
	@echo "Commande à exécuter aussi sur preprod/prod avec le même JWT_PASSPHRASE"

# --- Tests PHPUnit api2 (Phase 4 du plan CI/CD) -------------------------------
# DEUX suites, séparées par leur besoin d'infra (cf. sources/api2/phpunit.dist.xml) :
#   unit        → logique pure, ni DB ni kernel. Tourne partout en < 1 s.
#   integration → boot du kernel + requêtes HTTP réelles, EXIGE une base peuplée
#                 par SQL/fixtures/. Sans API2_TEST_DB=1 la suite se met en SKIP
#                 explicite (ApiTestCase::setUp) au lieu de partir en rouge.
#
# ⚠️ Base de test DÉDIÉE, jamais la base de dev : les tests assertent sur les ids
# des fixtures. Ils ne font que des SELECT aujourd'hui, mais la garde reste la
# règle (cf. SQL/fixtures/README.md).
#
# ⚠️ Piège Doctrine : en APP_ENV=test, `dbname_suffix: '_test…'`
# (config/packages/doctrine.yaml) ajoute `_test` au nom de base. La base PHYSIQUE
# s'appelle donc $(API2_TEST_DB_NAME) mais le DATABASE_URL cite
# $(API2_TEST_DB_BASE) — sinon Doctrine chercherait « kpi_test_test ». Ce suffixe
# est un garde-fou volontaire (impossible de taper une vraie base par erreur de
# variable), on ne le retire pas.
API2_TEST_DB_BASE ?= kpi_fixtures
API2_TEST_DB_NAME  = $(API2_TEST_DB_BASE)_test

api2_test_unit: ## Lance la suite PHPUnit `unit` d'API2 (logique pure, sans base de données)
	@echo "Tests unitaires API2 (suite unit, sans DB)..."
	@$(DOCKER_EXEC_API2_NON_INTERACTIVE) composer test-unit \
		&& echo "✅ Suite unit passée"

db_migrate: ## [HISTORIQUE] Applique un script SQL/migrations/*.sql (dossier gelé : le nouveau schéma passe par une migration Doctrine, make api2_migrations_migrate)
	@[ -n "$(file)" ] && [ -f "$(file)" ] || { echo "⛔ Usage : make db_migrate file=SQL/migrations/<fichier>.sql"; exit 1; }
	@[ -n "$(DB_ROOT_PASSWORD)" ] && [ -n "$(DB_NAME)" ] || { \
		echo "⛔ DB_ROOT_PASSWORD ou DB_NAME non défini. Vérifie docker/.env."; exit 1; }
	@echo "Application de $(file) sur $(DB_NAME) ($(DB_CONTAINER_NAME))..."
	@docker exec -i $(DB_CONTAINER_NAME) mariadb -uroot -p'$(DB_ROOT_PASSWORD)' $(DB_NAME) < "$(file)"
	@echo "✔ $(file) appliqué"

api2_test_fixtures: ## (Re)charge les fixtures SQL dans la base de test dédiée (kpi_fixtures_test)
	@[ -n "$(DB_ROOT_PASSWORD)" ] || { \
		echo "⛔ DB_ROOT_PASSWORD non défini. Vérifie docker/.env (voir docker/.env.dist)."; exit 1; }
	@echo "Création de la base de test $(API2_TEST_DB_NAME) dans $(DB_CONTAINER_NAME)..."
	@docker exec -i $(DB_CONTAINER_NAME) mariadb -uroot -p'$(DB_ROOT_PASSWORD)' \
		-e "DROP DATABASE IF EXISTS $(API2_TEST_DB_NAME); CREATE DATABASE $(API2_TEST_DB_NAME) CHARACTER SET utf8mb4" \
		|| { echo "⛔ Conteneur $(DB_CONTAINER_NAME) injoignable ou mot de passe root incorrect."; exit 1; }
	@echo "Chargement de SQL/fixtures/schema.sql, des migrations du site public et du classement des clubs puis data.sql..."
	@docker exec -i $(DB_CONTAINER_NAME) mariadb -uroot -p'$(DB_ROOT_PASSWORD)' $(API2_TEST_DB_NAME) < SQL/fixtures/schema.sql
	@for f in SQL/migrations/*_public_site_*.sql SQL/migrations/*_club_ranking*.sql; do \
		docker exec -i $(DB_CONTAINER_NAME) mariadb -uroot -p'$(DB_ROOT_PASSWORD)' $(API2_TEST_DB_NAME) < "$$f" || exit 1; \
	done
	@echo "Migrations Doctrine d'api2..."
	@docker exec \
		-e APP_ENV=test \
		-e DATABASE_URL='mysql://root:$(DB_ROOT_PASSWORD)@$(DB_CONTAINER_NAME):3306/$(API2_TEST_DB_BASE)?serverVersion=11.5.2-MariaDB&charset=utf8mb4' \
		$(API2_CONTAINER_NAME) php bin/console doctrine:migrations:migrate --no-interaction \
		|| { echo "⛔ Migrations Doctrine en échec sur $(API2_TEST_DB_NAME)."; exit 1; }
	@docker exec -i $(DB_CONTAINER_NAME) mariadb -uroot -p'$(DB_ROOT_PASSWORD)' $(API2_TEST_DB_NAME) < SQL/fixtures/data.sql
	@echo "✅ Fixtures chargées dans $(API2_TEST_DB_NAME)"

# Le DATABASE_URL cite $(API2_TEST_DB_BASE) — Doctrine y ajoute `_test` et tombe
# donc sur $(API2_TEST_DB_NAME), la base réellement créée ci-dessus.
api2_test_integration: api2_test_fixtures ## Lance la suite PHPUnit `integration` d'API2 (recharge les fixtures d'abord)
	@echo "Tests d'intégration API2 (suite integration, sur $(API2_TEST_DB_NAME))..."
	@docker exec \
		-e APP_ENV=test \
		-e API2_TEST_DB=1 \
		-e DATABASE_URL='mysql://root:$(DB_ROOT_PASSWORD)@$(DB_CONTAINER_NAME):3306/$(API2_TEST_DB_BASE)?serverVersion=11.5.2-MariaDB&charset=utf8mb4' \
		$(API2_CONTAINER_NAME) composer test-integration \
		&& echo "✅ Suite integration passée"

api2_phpstan: ## Analyse statique PHPStan d'API2, comme le job CI phpstan-api2 (level de sources/api2/phpstan.dist.neon)
	@echo "PHPStan API2..."
	@docker exec -e APP_ENV=dev $(API2_CONTAINER_NAME) composer phpstan \
		&& echo "✅ PHPStan sans erreur"

api2_test: api2_phpstan api2_test_unit api2_test_integration ## PHPStan puis les DEUX suites PHPUnit d'API2 (unit + integration) — ce que font les jobs CI phpstan-api2 et tests-api2
	@echo "✅ PHPStan + suites unit + integration passés (équivalent local des jobs CI phpstan-api2 et tests-api2)"

# Couverture api2 : PCOV n'est pas dans l'image FrankenPHP, on l'ajoute à la volée au conteneur de dev
# (éphémère : perdu à la recréation du conteneur, c'est voulu — la CI utilise setup-php `coverage: pcov`).
api2_coverage: api2_test_fixtures ## Tests api2 (unit + integration) + couverture (api2/var/coverage/, sans seuil)
	@$(DOCKER_EXEC_API2_NON_INTERACTIVE) sh -lc 'php -m | grep -qi "^pcov$$" || install-php-extensions pcov'
	@docker exec \
		-e APP_ENV=test \
		-e API2_TEST_DB=1 \
		-e DATABASE_URL='mysql://root:$(DB_ROOT_PASSWORD)@$(DB_CONTAINER_NAME):3306/$(API2_TEST_DB_BASE)?serverVersion=11.5.2-MariaDB&charset=utf8mb4' \
		$(API2_CONTAINER_NAME) composer test-coverage

test: app2_test app3_test app4_test api2_test ci_scripts_test ## TOUS les tests (app2, app3, app4, api2, scripts de CI) — équivalent local de la CI
	@echo "✅ Tous les tests sont passés"

ci_scripts_test: ## Tests des scripts de CI (scripts/ci/, node --test, sans Docker ; binaires nginx et php locaux)
	node --test scripts/ci/coverage-summary.test.mjs scripts/ci/coverage-check.test.mjs scripts/ci/check-sw-prompt.test.mjs scripts/ci/check-html-shell.test.mjs scripts/ci/nginx-static.test.mjs scripts/ci/legacy-archived-endpoints.test.mjs scripts/ci/api2-php-uploads.test.mjs scripts/ci/event-icon-copies.test.mjs scripts/ci/event-pictogram-sizes.test.mjs scripts/deploy/release.test.mjs scripts/deploy/ssh-deploy.test.mjs scripts/deploy/write-runtime-config.test.mjs

compose_mail_test: ## Capture des mails de préprod (PREPROD_MAIL_CAPTURE.md) : `docker compose config`, rien n'est démarré
	node --test scripts/ci/preprod-mail-capture.test.mjs

## ACCÈS SHELLS
db_bash: ## Ouvre un shell dans le container MySQL
	docker exec -ti $(DB_CONTAINER_NAME) sh


## BACKEND - EVENT WORKER
# Le worker d'événements tourne dans son propre conteneur ($(WORKER_CONTAINER_NAME)), défini
# dans les trois compose avec `restart: unless-stopped` : il démarre et redémarre tout seul
# avec `make docker_*_up`. Il n'y a donc rien à lancer ni à arrêter à la main.
# Les anciennes cibles backend_worker_start/stop/restart lançaient un second worker dans le
# conteneur Apache, concurrent de celui-ci sur le même cache : supprimées (2026-07-17).
backend_worker_status: ## Affiche le statut du worker d'événements
	@echo "Statut du worker d'événements (container: $(WORKER_CONTAINER_NAME)):"
	@docker ps --filter name=$(WORKER_CONTAINER_NAME) --format "  {{.Names}} : {{.Status}}" \
		| grep . || echo "  Worker arrêté (démarrer avec: make docker_dev_up)"
	@echo "Pour plus de détails, accédez à l'interface web: Event Cache Manager (app4)"

backend_worker_logs: ## Affiche les logs du worker d'événements. Options: lines=200
	docker logs -f --tail $(or $(lines),100) $(WORKER_CONTAINER_NAME)

backend_worker_restart: ## Redémarre le conteneur du worker d'événements
	@echo "Redémarrage du worker d'événements ($(WORKER_CONTAINER_NAME))..."
	@docker restart $(WORKER_CONTAINER_NAME) >/dev/null 2>&1 \
		&& echo "Worker redémarré" \
		|| echo "Conteneur $(WORKER_CONTAINER_NAME) introuvable (lancer: make docker_dev_up)"


## DOCKER - RÉSEAUX
docker_networks_create: ## Crée les réseaux Docker nécessaires (network_${APPLICATION_NAME}, pma_network, traefiknetwork)
	@echo "Création des réseaux Docker..."
	@echo "Nom du réseau KPI: $(NETWORK_KPI_NAME)"
	@docker network inspect $(NETWORK_KPI_NAME) >/dev/null 2>&1 || \
		(docker network create $(NETWORK_KPI_NAME) && echo "Réseau $(NETWORK_KPI_NAME) créé") || \
		echo "Le réseau $(NETWORK_KPI_NAME) existe déjà"
	@docker network inspect pma_network >/dev/null 2>&1 || \
		(docker network create pma_network && echo "Réseau pma_network créé") || \
		echo "Le réseau pma_network existe déjà"
	@docker network inspect traefiknetwork >/dev/null 2>&1 || \
		(docker network create traefiknetwork && echo "Réseau traefiknetwork créé") || \
		echo "Le réseau traefiknetwork existe déjà"
	@echo "Tous les réseaux sont prêts"

docker_networks_list: ## Liste tous les réseaux Docker du projet
	@echo "Réseaux Docker du projet KPI (APPLICATION_NAME=$(APPLICATION_NAME)):"
	@docker network ls | grep -E "$(NETWORK_KPI_NAME)|pma_network|traefiknetwork" || echo "Aucun réseau trouvé"

docker_networks_clean: ## Supprime les réseaux Docker du projet (attention: seulement si non utilisés)
	@echo "Suppression des réseaux Docker..."
	@docker network rm $(NETWORK_KPI_NAME) 2>/dev/null && echo "Réseau $(NETWORK_KPI_NAME) supprimé" || echo "$(NETWORK_KPI_NAME) n'existe pas ou est utilisé"
	@docker network rm pma_network 2>/dev/null && echo "Réseau pma_network supprimé" || echo "pma_network n'existe pas ou est utilisé"
	@docker network rm traefiknetwork 2>/dev/null && echo "Réseau traefiknetwork supprimé" || echo "traefiknetwork n'existe pas ou est utilisé"


## WORDPRESS
## MÉDIAS (hors Git) - cf. DOC/developer/infrastructure/MEDIA_STORAGE.md
media_init: ## Migre sources/img/{logo,KIP,Nations,...} vers HOST_MEDIA_PATH (idempotent, ne supprime rien)
	@scripts/media/media.sh init

media_status: ## Affiche l'état du stockage médias et vérifie les montages dans les conteneurs
	@scripts/media/media.sh status

media_sync_from: ## Copie un autre stockage médias dans celui-ci (usage: make media_sync_from src=/data/media/kpi)
	@scripts/media/media.sh sync-from "$(src)"

media_backup: ## Sauvegarde restic des médias + rétention 7j/4s/12m (à lancer par cron après le dump SQL)
	@scripts/media/media.sh backup

media_backup_list: ## Liste les sauvegardes restic des médias
	@scripts/media/media.sh snapshots

media_backup_check: ## Vérifie l'intégrité du dépôt restic (lit 5% des données)
	@scripts/media/media.sh check

media_restore: ## Restaure À CÔTÉ du stockage (usage: make media_restore snapshot=latest [path=img/logo/x.png])
	@scripts/media/media.sh restore "$(or $(snapshot),latest)" "$(path)"

# Préprod ou dev = copie de la prod : dernier dump nocturne, migrations SQL/Doctrine que la prod
# n'a pas encore, médias en miroir. Sur le VPS : `make sync-preprod` (vps-manager). En dev :
# PROD_SYNC_SSH=<hôte ssh> dans docker/.env. Détail en tête de scripts/sync-from-prod.sh.
sync_from_prod: ## Base + médias depuis la prod (préprod ou dev). Options : yes=1 dump=<fichier> db=0 media=0 migrations=0
	@SYNC_YES="$(yes)" SYNC_DUMP="$(dump)" SYNC_DB="$(or $(db),1)" SYNC_MEDIA="$(or $(media),1)" \
		SYNC_MIGRATIONS="$(or $(migrations),1)" bash scripts/sync-from-prod.sh

# Retrait de WordPress, lot W1 (DOC/specs/public/WORDPRESS_RETIREMENT.md § 4) : à supprimer au lot W3.
wordpress_media_dry_run: ## Simule le versement des médias WordPress restants dans la médiathèque (rapport var/wordpress-media-dry-run.txt, rien n'est écrit)
	$(DOCKER_EXEC_API2_NON_INTERACTIVE) php bin/console app:import-wordpress --remaining-media --dry-run --report=var/wordpress-media-dry-run.txt

wordpress_media_import: ## Verse les médias WordPress restants dans la médiathèque et redirige leurs adresses (rapport var/wordpress-media-import.txt)
	$(DOCKER_EXEC_API2_NON_INTERACTIVE) php bin/console app:import-wordpress --remaining-media --report=var/wordpress-media-import.txt

wordpress_backup: ## Crée une sauvegarde du dossier WordPress
	@echo "Création d'une sauvegarde de WordPress..."
	@tar -czf docker/wordpress_backup_$$(date +%Y%m%d_%H%M%S).tar.gz -C docker/wordpress . 2>/dev/null || \
		(echo "Échec: le dossier docker/wordpress n'existe pas ou est vide" && exit 1)
	@echo "Sauvegarde créée dans docker/"

wordpress_restore: ## Restaure WordPress depuis /tmp/wordpress_backup (usage interne)
	@if [ -d /tmp/wordpress_backup ]; then \
		echo "Restauration de WordPress..."; \
		mkdir -p docker/wordpress; \
		cp -r /tmp/wordpress_backup/* docker/wordpress/; \
		echo "WordPress restauré dans docker/wordpress/"; \
	else \
		echo "Erreur: /tmp/wordpress_backup n'existe pas"; \
		exit 1; \
	fi


## FAVICONS - cf. DOC/developer/guides/FAVICONS.md
favicons_generate: ## Régénère les favicons app2/app3/app4 (+ variantes de réserve) depuis scripts/favicons/logo-source.png
	@docker run --rm -u $$(id -u):$$(id -g) -e HOME=/tmp -v $(PWD):/repo -w /repo python:3.12-slim \
		sh -c "pip install --quiet --no-cache-dir --user --disable-pip-version-check pillow && python scripts/favicons/generate.py"


## GIT - PULL
# Restaure les package-lock.json versionnés (annule toute dérive locale due à npm
# install/ci lancé directement sur le checkout) avant de tirer les changements.
# Évite l'erreur "Vos modifications locales seraient écrasées par la fusion".
pull: ## git pull en restaurant d'abord les package-lock.json versionnés
	@echo "Restauration des package-lock.json versionnés..."
	@git ls-files -z '*package-lock.json' | \
		xargs -0 --no-run-if-empty git checkout --
	@echo "git pull..."
	git pull


## GIT - IMAGES LOCALES
# Protège les images uploadées via l'applicatif (logos, photos) contre les conflits git pull.
# Utile en préprod/prod où git pull écraserait des images locales non versionnées.
git_images_protect: ## Protège les images locales contre git pull (skip-worktree)
	@echo "Protection des images locales (skip-worktree)..."
	@git ls-files -z 'sources/img/**/*.png' 'sources/img/**/*.jpg' | \
		xargs -0 --no-run-if-empty git update-index --skip-worktree
	@echo "Images protégées. Git ignorera leurs modifications locales."

git_images_unprotect: ## Annule la protection des images (no-skip-worktree)
	@echo "Annulation de la protection des images..."
	@git ls-files -z 'sources/img/**/*.png' 'sources/img/**/*.jpg' | \
		xargs -0 --no-run-if-empty git update-index --no-skip-worktree
	@echo "Protection annulée. Les images sont à nouveau suivies normalement."

git_images_list_protected: ## Liste les images actuellement protégées (skip-worktree)
	@echo "Images protégées (skip-worktree) :"
	@git ls-files -v -- 'sources/img/**/*.png' 'sources/img/**/*.jpg' | \
		grep '^S' || echo "(aucune image protégée)"


## GIT - WORKTREES & PR (développement parallèle de features)
# Développer plusieurs features en parallèle via git worktrees, puis ouvrir les PR.
# Voir DOC/developer/guides/GIT_WORKFLOW.md (§2.2 Mode worktrees).
# Rappel : UN SEUL stack Docker à la fois (ports fixes + ../sources monté en relatif).
# Les commandes exécutées sont affichées (pas de @) pour rester transparentes.

wt_new: ## Crée un worktree + branche feature/<name> (make wt_new name=scoring [base=main])
	@[ -n "$(name)" ] || { echo "Usage: make wt_new name=<feature> [base=<branche>]"; exit 1; }
	./scripts/git-wt.sh new $(name) $(base)

wt_list: ## Liste les worktrees existants
	./scripts/git-wt.sh list

wt_sync: ## Re-copie les fichiers non-versionnés (.env, etc.) dans un worktree (make wt_sync name=scoring)
	@[ -n "$(name)" ] || { echo "Usage: make wt_sync name=<feature>"; exit 1; }
	./scripts/git-wt.sh sync $(name)

wt_rm: ## Supprime un worktree (conserve la branche) (make wt_rm name=scoring)
	@[ -n "$(name)" ] || { echo "Usage: make wt_rm name=<feature>"; exit 1; }
	./scripts/git-wt.sh rm $(name)

feature: ## Crée une branche feature depuis main à jour, ou depuis la branche courante (demandé au prompt, ou make feature name=scoring [carry=1] [from=main|current])
	@# Modifications en cours : sur confirmation (ou carry=1), elles sont remisées (stash, non
	@# suivis compris), main est mis à jour, puis elles sont réappliquées sur la nouvelle branche.
	@# Sans confirmation : abandon, rien n'est touché. Le stash protège aussi les modifs du
	@# `reset --hard origin/main` ci-dessous.
	@# Branche de départ : main par défaut. Si la branche courante n'est pas main, on demande s'il faut
	@# partir d'elle (sous-feature, correctif d'une PR en cours) ; from=current|main évite la question.
	@carry=0; \
	current="$$(git rev-parse --abbrev-ref HEAD)"; \
	base=main; \
	case "$(from)" in \
		current) base="$$current" ;; \
		main|"") ;; \
		*) echo "⛔ from='$(from)' invalide (main ou current)."; exit 1 ;; \
	esac; \
	if [ -z "$(from)" ] && [ "$$current" != "main" ] && [ "$$current" != "HEAD" ] && [ -t 0 ]; then \
		printf "Branche courante : '%s'. Créer la nouvelle branche depuis elle plutôt que depuis main ? [o/N] " "$$current"; \
		read answer; \
		case "$$answer" in o|O|oui|Oui|OUI|y|Y|yes) base="$$current" ;; esac; \
	fi; \
	[ "$$base" != "HEAD" ] || { echo "⛔ HEAD détachée : impossible de partir de la branche courante."; exit 1; }; \
	if [ -n "$$(git status --porcelain)" ]; then \
		echo "Modifications en cours :"; \
		git status -sb; \
		if [ "$(carry)" = "1" ]; then \
			carry=1; \
		elif [ -t 0 ]; then \
			printf "Les embarquer dans la nouvelle branche ? [o/N] "; \
			read answer; \
			case "$$answer" in o|O|oui|Oui|OUI|y|Y|yes) carry=1 ;; esac; \
		fi; \
		[ "$$carry" = "1" ] || { \
			echo "⛔ Abandon — committe ou stashe, ou relance avec carry=1 pour les embarquer."; exit 1; }; \
	fi; \
	name="$(name)"; \
	if [ -z "$$name" ]; then \
		printf "Nom de la feature (sans le préfixe 'feature/') : "; \
		read name; \
	fi; \
	name="$$(printf '%s' "$$name" | tr -d '[:space:]')"; \
	[ -n "$$name" ] || { echo "⛔ Nom vide — abandon."; exit 1; }; \
	case "$$name" in \
		feature/*) branch="$$name" ;; \
		fix/*|hotfix/*|chore/*|docs/*|refactor/*) branch="$$name" ;; \
		*) branch="feature/$$name" ;; \
	esac; \
	printf '%s' "$$branch" | grep -qE '^[A-Za-z0-9._/-]{1,100}$$' || { \
		echo "⛔ Nom de branche invalide : '$$branch'"; exit 1; }; \
	git rev-parse --verify --quiet "$$branch" >/dev/null && { \
		echo "⛔ La branche '$$branch' existe déjà en local."; exit 1; } || true; \
	if [ "$$carry" = "1" ]; then \
		echo "→ Mise de côté des modifications (git stash -u)..."; \
		git stash push -u --quiet -m "make feature → $$branch" || exit 1; \
	fi; \
	restore() { \
		[ "$$carry" = "1" ] || return 0; \
		if git stash pop --quiet; then \
			echo "✔ Modifications réappliquées sur '$$(git rev-parse --abbrev-ref HEAD)'."; \
		else \
			echo "⚠️  Conflit en réappliquant les modifications : elles restent dans 'git stash list'"; \
			echo "   (stash@{0}). Résous les conflits, puis 'git stash drop'."; \
			return 1; \
		fi; \
	}; \
	if [ "$$base" = "main" ]; then \
		echo "→ Mise à jour de main..."; \
		{ git fetch origin main --quiet \
			&& git checkout main --quiet \
			&& git reset --hard origin/main --quiet \
			&& git checkout -b "$$branch" --quiet; } || { \
			echo "⛔ Échec de la création de la branche."; restore; exit 1; }; \
		echo "✔ Branche '$$branch' créée depuis origin/main ($$(git rev-parse --short HEAD))."; \
	else \
		git checkout -b "$$branch" --quiet || { \
			echo "⛔ Échec de la création de la branche."; restore; exit 1; }; \
		echo "✔ Branche '$$branch' créée depuis '$$base' ($$(git rev-parse --short HEAD), non mise à jour depuis origin)."; \
		echo "  La PR devra cibler '$$base' tant que celle-ci n'est pas fusionnée :  make pr_create base=$$base"; \
	fi; \
	restore || exit 1; \
	echo "  Ensuite :  git add -A && git commit -m '...'  puis  make pr_create"

version: ## Affiche les versions actuelles de chaque brique + le dernier tag de release
	@echo "Versions dans le working tree ($$(git rev-parse --abbrev-ref HEAD)) :"
	@for app in app2 app3 app4; do \
		f="sources/$$app/package.json"; \
		[ -f "$$f" ] || continue; \
		v=$$(grep -oP '(?<="version": ")[^"]+' "$$f" | head -1); \
		printf "  %-6s %s\n" "$$app" "$$v"; \
	done
	@v=$$(grep -oP '^\s*version:\s*\K[0-9]+\.[0-9]+\.[0-9]+' sources/api2/config/packages/nelmio_api_doc.yaml 2>/dev/null | head -1); \
	v2=$$(grep -oP '^\s*version:\s*\K[0-9]+\.[0-9]+\.[0-9]+' sources/api2/config/packages/api_platform.yaml 2>/dev/null | head -1); \
	printf "  %-6s %s" "api2" "$$v"; \
	[ "$$v" = "$$v2" ] || printf "   ⚠️ api_platform.yaml dit %s (désaligné)" "$$v2"; \
	echo
	@echo
	@git fetch origin --tags --quiet 2>/dev/null || true
	@last=$$(git tag --list 'v*' --sort=-v:refname | head -1); \
	if [ -n "$$last" ]; then \
		echo "Dernier tag de release : $$last  ($$(git log -1 --format='%ci' "$$last" 2>/dev/null | cut -d' ' -f1))"; \
		n=$$(git rev-list --count "$$last"..origin/main 2>/dev/null || echo '?'); \
		echo "  commits sur main depuis ce tag : $$n"; \
	else \
		echo "Dernier tag de release : AUCUN (pas encore de release taguée)"; \
	fi
	@echo
	@echo "Versions servies (ce que voient les utilisateurs) :"
	@echo "  app2  → pied de page de l'accueil"
	@echo "  app3  → <meta name=\"app-version\"> du site public (rien d'affiché)"
	@echo "  app4  → page de login + pied de page (layouts/admin.vue)"
	@echo "  api2  → /api2/doc, champ info.version"
	@echo "  (app2/app4 exposent aussi <meta name=\"app-version\"> dans leur index.html, lu ci-dessous)"
	@echo
	@echo "Versions DÉPLOYÉES (lu en direct) :"
	@for env in "préprod|https://preprod.kayak-polo.info|https://app.preprod.kayak-polo.info|https://preprod.kayak-polo.info" \
	           "prod   |https://kayak-polo.info|https://app.kayak-polo.info|https://www.kayak-polo.info"; do \
		name="$${env%%|*}"; rest="$${env#*|}"; url="$${rest%%|*}"; rest="$${rest#*|}"; app2url="$${rest%%|*}"; app3url="$${rest#*|}"; \
		semver='[0-9]+\.[0-9]+\.[0-9]+'; \
		api2=$$(curl -fsS --max-time 8 "$$url/api2/doc.json" 2>/dev/null \
			| grep -oE "\"version\" *: *\"$$semver\"" | head -1 | grep -oE "$$semver"); \
		app2=$$(curl -fsSL --max-time 8 "$$app2url/" 2>/dev/null \
			| grep -oE "<meta[^>]*app-version[^>]*>" | head -1 | grep -oE "$$semver"); \
		app3=$$(curl -fsSL --max-time 8 "$$app3url/" 2>/dev/null \
			| grep -oE "<meta[^>]*app-version[^>]*>" | head -1 | grep -oE "$$semver"); \
		app4=$$(curl -fsSL --max-time 8 "$$url/admin2/" 2>/dev/null \
			| grep -oE "<meta[^>]*app-version[^>]*>" | head -1 | grep -oE "$$semver"); \
		printf "  %s  api2 %-8s app2 %-8s app3 %-8s app4 %s\n" "$$name" "$${api2:-?}" "$${app2:-?}" "$${app3:-?}" "$${app4:-?}"; \
		case "$$name" in pré*) k=pre ;; *) k=prod ;; esac; \
		for b in api2 app2 app3 app4; do eval "$${k}_$$b=\$$$$b"; done; \
	done; \
	echo "  (? = injoignable, ou build antérieur à la balise app-version)"; \
	echo; \
	last=$$(git tag --list 'v*' --sort=-v:refname | head -1); \
	if [ -z "$$last" ]; then echo "Prochaine release : aucun tag existant, choisis la version à la main."; exit 0; fi; \
	level=0; diffs=""; \
	for b in api2 app2 app3 app4; do \
		eval "pv=\$$pre_$$b; qv=\$$prod_$$b"; \
		[ -n "$$pv" ] && [ -n "$$qv" ] || continue; \
		[ "$$pv" != "$$qv" ] || continue; \
		l=1; \
		[ "$${pv%%.*}" != "$${qv%%.*}" ] && l=3; \
		[ "$$l" = 1 ] && [ "$${pv%.*}" != "$${qv%.*}" ] && l=2; \
		[ "$$l" -gt "$$level" ] && level=$$l; \
		diffs="$$diffs $$b($$qv→$$pv)"; \
	done; \
	if [ "$$level" = 0 ]; then \
		echo "Prochaine release : préprod = prod sur chaque brique lisible, rien à tagger."; \
	else \
		cur=$${last#v}; ma=$${cur%%.*}; r=$${cur#*.}; mi=$${r%%.*}; pa=$${r#*.}; \
		case $$level in 3) ma=$$((ma+1)); mi=0; pa=0 ;; 2) mi=$$((mi+1)); pa=0 ;; *) pa=$$((pa+1)) ;; esac; \
		echo "Prochaine release (dernier tag $$last ; écarts prod→préprod :$$diffs) :"; \
		echo "  make release_tag version=$$ma.$$mi.$$pa"; \
	fi

pr_push: ## Push la branche courante et la suit sur origin (git push -u)
	git push -u origin $$(git rev-parse --abbrev-ref HEAD)

pr_create: ## Push la branche courante puis ouvre une PR vers main (make pr_create [base=main])
	git push -u origin $$(git rev-parse --abbrev-ref HEAD)
	gh pr create --base $(if $(base),$(base),main) --fill

pr_web: ## Push la branche courante et ouvre le formulaire de PR pré-rempli dans le navigateur
	git push -u origin $$(git rev-parse --abbrev-ref HEAD)
	gh pr create --base $(if $(base),$(base),main) --web

pr_status: ## Affiche l'état de tes PR sur ce repo
	gh pr status

# Suit la CI de la PR courante jusqu'au bout, sans intervention : en-tête (n°, titre,
# URL), progression job par job, approbation immédiate du run « Action required » créé
# par le commit de bump de la CI (github-actions[bot] — GitHub exige sinon un clic
# « Approve and run »), bascule sur le nouveau HEAD, relance d'un run bloqué (job sans
# runner) ou annulé, puis verdict et durée totale. Code de sortie non-nul en cas
# d'échec, pour que `make pr_checks && make pr_merge` garde son sens.
# Détail : scripts/pr-checks.sh.
pr_checks: ## Suit la CI de la PR courante jusqu'au bout, sans clic (approbation du bump, relance si bloqué) + durée
	@bash scripts/pr-checks.sh

pr_close: ## Ferme la PR courante SANS merger + supprime la branche (PR jetable : épreuve touche-à-tout)
	@branch=$$(git rev-parse --abbrev-ref HEAD); \
	if [ "$$branch" = "main" ]; then \
		echo "Refus : tu es sur '$$branch'. Lance pr_close depuis la branche de la PR jetable."; exit 1; \
	fi; \
	echo "Fermeture SANS merge de la PR de la branche '$$branch' + suppression de la branche..."; \
	gh pr close --delete-branch || exit 1; \
	echo "PR fermée. Pense à revenir sur main : git checkout main && git pull"

pr_merge: ## Merge la PR courante dans main (squash), bascule sur main à jour et nettoie la branche locale
	@branch=$$(git rev-parse --abbrev-ref HEAD); \
	if [ "$$branch" = "main" ]; then \
		echo "Refus : tu es sur '$$branch'. Lance pr_merge depuis la branche de la PR."; exit 1; \
	fi; \
	main_repo=$$(git rev-parse --path-format=absolute --git-common-dir); \
	main_repo=$$(dirname "$$main_repo"); \
	wt=$$(git rev-parse --show-toplevel); \
	if [ "$$main_repo" != "$$wt" ]; then \
		served=$$(docker inspect $(PHP_CONTAINER_NAME) --format '{{index .Config.Labels "com.docker.compose.project.working_dir"}}' 2>/dev/null || true); \
		case "$$served" in "$$wt"/*|"$$wt") \
			echo "⛔ Le stack Docker tourne depuis ce worktree ($$served)."; \
			echo "   Le worktree ne pourra pas être supprimé après le merge."; \
			echo "   Bascule le stack d'abord :"; \
			echo "     make dev_down                     # ici"; \
			echo "     cd $$main_repo && make dev        # depuis le repo principal"; \
			exit 1;; \
		esac; \
	fi; \
	echo "Merge de la PR de la branche '$$branch' dans main..."; \
	gh pr merge --squash --delete-branch || exit 1; \
	if [ "$$main_repo" != "$$wt" ]; then \
		echo "Worktree détecté : main est géré dans $$main_repo"; \
		cur=$$(git -C "$$main_repo" rev-parse --abbrev-ref HEAD); \
		if [ "$$cur" != "main" ]; then \
			git -C "$$main_repo" checkout main || exit 1; \
		fi; \
		git -C "$$main_repo" fetch origin main || exit 1; \
		git -C "$$main_repo" reset --hard origin/main || exit 1; \
		echo "Suppression du worktree courant..."; \
		cd "$$main_repo" && git worktree remove "$$wt" \
			&& echo "Worktree '$$wt' supprimé." \
			|| { echo "⚠ Worktree non supprimé (modifs locales ?). Manuel : git worktree remove --force '$$wt'"; exit 1; }; \
		git -C "$$main_repo" branch -D "$$branch" 2>/dev/null \
			&& echo "Branche locale '$$branch' supprimée." \
			|| echo "(branche locale '$$branch' déjà supprimée)"; \
		echo; echo "✔ Terminé. Tu es encore dans un dossier supprimé : cd $$main_repo"; \
	else \
		echo "Bascule sur main et mise à jour..."; \
		if ! git diff --quiet || ! git diff --cached --quiet; then \
			echo "⛔ Working tree sale : la PR est MERGÉE, mais le nettoyage local s'arrête ici."; \
			echo "   Committe ou stashe, puis : git checkout main && git fetch origin main && git reset --hard origin/main"; \
			exit 1; \
		fi; \
		git fetch origin main || exit 1; \
		git checkout main || exit 1; \
		git reset --hard origin/main || exit 1; \
		git branch -D "$$branch" 2>/dev/null \
			&& echo "Branche locale '$$branch' supprimée." \
			|| echo "(branche locale '$$branch' déjà supprimée par gh)"; \
	fi

last_merge_sha: ## Affiche le SHA du dernier commit de main (= dernier squash-merge de PR), utile pour un revert
	@git fetch origin main --quiet
	@echo "Dernier commit sur origin/main (à reverter si c'est la PR à annuler) :"
	@git log origin/main -1 --format='  %C(yellow)%h%Creset  %s%n  %C(dim)%ci — %an%Creset'
	@echo
	@echo "Pour reverter précisément une PR fusionnée, retrouve son commit de merge :"
	@echo "  gh pr view <num> --json mergeCommit --jq .mergeCommit.oid"
	@echo "Puis :  make preprod_rollback sha=<ce_sha>"

preprod_rollback: ## Prépare le revert local d'un commit fusionné dans main (make preprod_rollback sha=<sha>) — ouvre ensuite une PR
	@[ -n "$(sha)" ] || { \
		echo "Usage: make preprod_rollback sha=<sha_du_commit_a_reverter>"; \
		echo "       (récupère-le avec 'make last_merge_sha')"; exit 1; }
	@git rev-parse --verify --quiet "$(sha)^{commit}" >/dev/null || { \
		echo "⛔ SHA introuvable : $(sha). Lance 'git fetch' ou vérifie la valeur."; exit 1; }
	@[ -z "$$(git status --porcelain)" ] || { \
		echo "⛔ Working tree non propre. Committe ou stash avant le revert."; git status -sb; exit 1; }
	@git fetch origin main --quiet
	@branch="revert/$$(git rev-parse --short $(sha))"; \
	echo "→ Création de la branche $$branch depuis origin/main..."; \
	git checkout -b "$$branch" origin/main --quiet || exit 1; \
	echo "→ Revert de $(sha)..."; \
	git revert --no-edit "$(sha)" || { \
		echo "⛔ Conflit de revert. Résous-le, 'git revert --continue', puis 'make pr_create'."; exit 1; }; \
	echo "✔ Revert prêt sur $$branch."; \
	echo "  Ouvre la PR :  make pr_create      (puis merge → déploie une préprod saine)"

# --- Release (remplace l'ancien workflow version-bump.yml) --------------------
#
# Depuis la consolidation du 2026-09-13, le bump ne se fait PLUS à chaque merge :
# il se fait au moment de la RELEASE, explicitement.
#
# ⚠️ LES BRIQUES ONT DES VERSIONS INDÉPENDANTES, et c'est voulu : l'historique des
# bumps le montre (« app4@1.25.3 », « app4@1.25.0 api2@2.2.0 », « api2@2.1.2 »).
# app2, app4 et api2 n'évoluent pas au même rythme — les forcer à un numéro commun
# ferait RÉGRESSER app4 (1.25.x) ou bondir app2 (1.5.x) sans raison.
# On bumpe donc chaque brique séparément, et le TAG de release est un numéro à part
# qui désigne l'état global du dépôt.
#
#   make release app4=1.25.4                 → bump d'une seule brique
#   make release app4=1.26.0 api2=2.3.0      → plusieurs briques d'un coup
#   make release tag=1.26.0 app4=1.25.4      → + fixe le tag (défaut : voir plus bas)
#
# Le tag posé ensuite par `make release_tag` est indépendant des versions de brique.
release: ## Bump des versions par brique + PR (make release app4=1.25.4 [app2=...] [api2=...])
	@[ -n "$(app2)$(app4)$(api2)" ] || { \
		echo "Usage: make release app4=1.25.4 [app2=1.5.1] [api2=2.3.0]"; \
		echo; \
		echo "  Les briques ont des versions INDÉPENDANTES — ne passe que celles qui changent."; \
		echo "  État actuel :"; \
		$(MAKE) --no-print-directory version | sed 's/^/    /'; \
		exit 1; }
	@[ -z "$$(git status --porcelain)" ] || { \
		echo "⛔ Working tree non propre. Committe ou stashe avant la release."; git status -sb; exit 1; }
	@for pair in "app2:$(app2)" "app4:$(app4)" "api2:$(api2)"; do \
		v="$${pair#*:}"; [ -n "$$v" ] || continue; \
		printf '%s' "$$v" | grep -qE '^[0-9]+\.[0-9]+\.[0-9]+$$' || { \
			echo "⛔ Version invalide pour $${pair%%:*} : '$$v' (attendu X.Y.Z)"; exit 1; }; \
	done
	@git fetch origin main --quiet
	@bumped=""; \
	branch="release/$$(date +%Y%m%d-%H%M%S)"; \
	git checkout -b "$$branch" origin/main --quiet || exit 1; \
	for app in app2 app4; do \
		case "$$app" in app2) new="$(app2)" ;; app4) new="$(app4)" ;; esac; \
		[ -n "$$new" ] || continue; \
		f="sources/$$app/package.json"; \
		cur=$$(grep -oP '(?<="version": ")[^"]+' "$$f" | head -1); \
		[ -n "$$cur" ] || { echo "⛔ Version introuvable dans $$f"; exit 1; }; \
		sed -i "s/\"version\": \"$$cur\"/\"version\": \"$$new\"/" "$$f"; \
		lock="sources/$$app/package-lock.json"; \
		[ -f "$$lock" ] && sed -i "0,/\"version\": \"$$cur\"/s//\"version\": \"$$new\"/;0,/\"version\": \"$$cur\"/s//\"version\": \"$$new\"/" "$$lock"; \
		echo "   $$app : $$cur → $$new"; \
		bumped="$$bumped $$app@$$new"; \
	done; \
	if [ -n "$(api2)" ]; then \
		for y in sources/api2/config/packages/nelmio_api_doc.yaml sources/api2/config/packages/api_platform.yaml; do \
			[ -f "$$y" ] || continue; \
			cur=$$(grep -oP '^\s*version:\s*\K[0-9]+\.[0-9]+\.[0-9]+' "$$y" | head -1); \
			[ -n "$$cur" ] || continue; \
			sed -i "s/\(version:[[:space:]]*\)$$cur\b/\1$(api2)/" "$$y"; \
		done; \
		echo "   api2 : → $(api2)  (nelmio + api_platform alignés)"; \
		bumped="$$bumped api2@$(api2)"; \
	fi; \
	git add -A; \
	git diff --cached --quiet && { echo "⛔ Aucun fichier de version modifié."; exit 1; }; \
	git commit -q -m "chore: release -$$bumped" || exit 1; \
	echo; \
	echo "✔ Bump prêt sur $$branch :$$bumped"; \
	echo; \
	echo "  Étapes suivantes :"; \
	echo "    make pr_create && make pr_checks && make pr_merge"; \
	echo "    make release_tag version=X.Y.Z     # APRÈS le merge (tag global, indépendant)"

release_tag: ## Pose et pousse le tag vX.Y.Z sur main (à lancer APRÈS le merge de la PR de release)
	@[ -n "$(version)" ] || { echo "Usage: make release_tag version=X.Y.Z"; exit 1; }
	@printf '%s' "$(version)" | grep -qE '^[0-9]+\.[0-9]+\.[0-9]+$$' || { \
		echo "⛔ Version invalide : '$(version)' (attendu X.Y.Z)"; exit 1; }
	@git fetch origin main --quiet
	@git log origin/main -1 --format='  dernier commit de main : %C(yellow)%h%Creset %s'
	@[ "$$(git rev-parse HEAD)" = "$$(git rev-parse origin/main)" ] || { \
		echo "⛔ Ton HEAD n'est pas sur origin/main — la PR de release est-elle mergée ?"; \
		echo "   Fais : git checkout main && git pull"; exit 1; }
	@git tag -a "v$(version)" origin/main -m "Release v$(version)" || exit 1
	@git push origin "v$(version)" || exit 1
	@echo "✔ Tag v$(version) poussé sur origin (pointe sur origin/main)."
	@echo
	@echo "  Déployer en production :"
	@echo "    Actions → « Deploy production » → Run workflow"
	@echo "    ref = v$(version)   (puis approuver le run)"
