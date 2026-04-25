# Docker — Local Dolibarr stack for InfraSScanField

Pile Docker Compose pour tester localement le module InfraSScanField sur une instance Dolibarr **v22.0.4 LTS** + **MariaDB 10.11**.

## Pré-requis

- **Docker Desktop** (Windows / macOS) ou **Docker Engine + Compose** (Linux)
- ~2 Go RAM disponibles

## Démarrage rapide

```bash
cd docker
cp .env.example .env       # ajuster les ports / mots de passe au besoin
docker compose up -d
```

Une fois les containers UP :

| Service | URL / Port |
|---------|------------|
| Dolibarr | http://localhost:8080 (admin / admin par défaut) |
| MariaDB | localhost:3306 (user `dolibarr` / mot de passe dans `.env`) |
| phpMyAdmin (optionnel) | http://localhost:8081 — démarrer avec `docker compose --profile tools up -d` |

## Activation du module

1. Dans Dolibarr → **Configuration > Modules**
2. Sélectionner l'onglet **Dolibarr LTS by InfraS** (ou **Modules InfraS** si `dolinfras` n'est pas activé)
3. Activer **InfraSScanField** (le module est mounté en bind-mount, donc déjà visible dans la liste)
4. Vérifier que les 4 tables `llx_infrasscanfield_*` ont été créées (via phpMyAdmin ou `docker compose exec db mariadb ...`)

## Développement live

Le repo `infrascanfield-dolibarr-module/` est **bind-monté** dans le container :

```
local : ../  ──►  container : /var/www/html/custom/infrasscanfield/
```

Toute modification de fichier PHP/CSS/lang est **immédiatement visible** dans Dolibarr (rafraîchir la page suffit). Pas besoin de rebuild.

> ⚠ Si tu modifies le **descripteur** (`modinfrasscanfield.class.php`), les **permissions**, ou le **SQL** : il faut **désactiver puis réactiver** le module pour que Dolibarr re-applique les changements.

## Commandes utiles

```bash
# Logs Dolibarr (watch live)
docker compose logs -f dolibarr

# Shell dans le container Dolibarr
docker compose exec dolibarr bash

# Shell MariaDB (CLI mysql)
docker compose exec db mariadb -udolibarr -pdolibarrpw_dev dolibarr

# Re-importer une base SQL custom
docker compose exec -T db mariadb -udolibarr -pdolibarrpw_dev dolibarr < dump.sql

# Stop (les données persistent dans les volumes Docker)
docker compose down

# Stop + wipe complet (DB + documents)
docker compose down -v

# Activer phpMyAdmin
docker compose --profile tools up -d
```

## Test des endpoints API du module

Une fois le module activé, depuis le shell de Dolibarr ou depuis l'host :

```bash
# Login (renvoie un X-IFS-Token)
curl -X POST http://localhost:8080/api/index.php/infrasscanfield/auth/login \
  -H "Content-Type: application/json" \
  -d '{"login":"admin","password":"admin","device_uuid":"test-device-1","platform":"android","app_version":"1.0.0"}'

# /auth/me avec le token reçu
curl http://localhost:8080/api/index.php/infrasscanfield/auth/me \
  -H "X-IFS-Token: <token>"

# Dashboard
curl http://localhost:8080/api/index.php/infrasscanfield/dashboard \
  -H "X-IFS-Token: <token>"
```

> Les endpoints REST seront ajoutés à l'**Étape 4** de la Phase 1.

## Versions supportées

Le `docker-compose.yml` cible **Dolibarr 22.0.4** par défaut. Pour tester d'autres versions de la fourchette de compat (v20–v24) :

```bash
DOLIBARR_VERSION=20.0.5 docker compose up -d --force-recreate dolibarr
```

Versions disponibles (image `dolibarr/dolibarr`) : `20.0.5`, `21.0.4`, `22.0.4`, `23.0.x`, `24.0.x`.

Si tu changes de version majeure, les données BDD seront migrées automatiquement par Dolibarr au démarrage. **Sauvegarde le volume `db_data` avant** si nécessaire.

## Ressources externes

- [Dockerhub Dolibarr](https://hub.docker.com/r/dolibarr/dolibarr)
- [Documentation officielle Dolibarr](https://wiki.dolibarr.org/)
