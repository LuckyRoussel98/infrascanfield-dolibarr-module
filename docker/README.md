# Docker — Stack de test InfraSScanField

Pile Docker Compose pour tester localement **InfraSScanField** sur ta propre instance Dolibarr modifiée (`dolinfras-2026`, v23 + tous les modules InfraS), avec MariaDB 10.11.

## Pré-requis

- **Docker Desktop** (Windows/macOS) ou **Docker Engine + Compose** (Linux)
- ~2 Go RAM disponibles
- Le dossier `dolinfras-2026/` doit être présent à la racine du workspace
  (`infrasscanfield/dolinfras-2026/`) — c'est le clone local de la branche InfraS
  basée sur Dolibarr LTS v22.0.4 avec tous les modules InfraS internes.

> 🪟 **Sur Windows** : tu peux installer Docker Desktop depuis https://www.docker.com/products/docker-desktop/. Lance-le et attends qu'il soit "Running" avant les commandes ci-dessous.

## Démarrage

```bash
cd infrascanfield-dolibarr-module/docker
cp .env.example .env
# Le DOLINFRAS_HTDOCS_PATH par défaut pointe sur ../../dolinfras-2026/htdocs
# (le clone à la racine du workspace) ; ajuste-le si nécessaire.

docker compose build       # Une fois (ou après modif Dockerfile) - ~5 min
docker compose up -d       # Démarre les services en arrière-plan
docker compose logs -f dolibarr   # Suit les logs Apache+PHP
```

| Service | URL / Port |
|---------|------------|
| Dolibarr | http://localhost:8080 |
| MariaDB | `localhost:3306` (user `dolibarr`, mdp dans `.env`) |
| phpMyAdmin (optionnel) | http://localhost:8081 — `docker compose --profile tools up -d` |

## Première installation Dolibarr

Au premier démarrage, ta BDD est vide. Donc :

1. Va sur **http://localhost:8080/install/**
2. Suis le wizard Dolibarr :
   - **DB host** : `db`
   - **DB user** : `dolibarr`
   - **DB password** : la valeur de `DB_PASSWORD` dans ton `.env` (défaut `dolibarrpw_dev`)
   - **DB name** : `dolibarr`
   - Crée le user admin (login `admin`, mdp à ton choix)
3. À la fin, le wizard te demande de créer un fichier vide pour bloquer un nouveau install — c'est fait automatiquement par le wizard.

## Activer les modules InfraS + InfraSScanField

1. Va dans **Configuration > Modules** (icône ⚙)
2. Onglet **Dolibarr LTS by InfraS** (ou **Modules InfraS**)
3. Active dans l'ordre :
   - `dolinfras` (branding)
   - `infrasscanfield` ← **notre module** (n°500150)
   - Et les autres modules InfraS dont tu as besoin pour les tests
4. Vérifie que les 4 tables de notre module existent (via phpMyAdmin → DB `dolibarr`) :
   - `llx_infrasscanfield_device`
   - `llx_infrasscanfield_scan_log`
   - `llx_infrasscanfield_auth_token`
   - `llx_infrasscanfield_sync_op`

## Architecture des bind-mounts

```
Workspace local                                       Dans le container
infrasscanfield/
├── dolinfras-2026/htdocs/         ── bind-mount ──→  /var/www/html/
└── infrascanfield-dolibarr-module/── bind-mount ──→  /var/www/html/custom/infrasscanfield/

dolibarr_documents (volume Docker)               ──→  /var/www/documents/
db_data (volume Docker)                          ──→  /var/lib/mysql/ (MariaDB)
```

Toute modification PHP/CSS/lang/SQL est **immédiatement visible** dans Dolibarr (juste rafraîchir la page). Pas besoin de rebuild Docker.

> ⚠ **Si tu modifies** : descripteur module / permissions / SQL / hooks → **désactive puis réactive le module** dans l'admin Dolibarr pour que les changements soient appliqués (réexécution du `init()`).

## Tester l'API depuis l'host

Une fois le module activé :

```bash
# Login
curl -X POST 'http://localhost:8080/api/index.php/infrasscanfield/auth/login' \
  -H 'Content-Type: application/json' \
  -d '{"login":"admin","password":"VOTRE_MOT_DE_PASSE","device_uuid":"11112222-3333-4444-5555-666677778888","platform":"android","app_version":"1.0.0"}'

# Récupère le token, puis :
curl 'http://localhost:8080/api/index.php/infrasscanfield/auth/me' \
  -H 'X-IFS-Token: TOKEN_RECU_AU_LOGIN'

curl 'http://localhost:8080/api/index.php/infrasscanfield/dashboard' \
  -H 'X-IFS-Token: TOKEN_RECU_AU_LOGIN'
```

Voir [`docs/API.md`](../docs/API.md) pour le détail des 6 endpoints + exemples upload base64.

## Tester depuis l'app mobile (émulateur Android)

L'émulateur Android voit `localhost` du PC hôte sous l'alias **`10.0.2.2`** :

```
URL Dolibarr dans l'app : http://10.0.2.2:8080
```

## Commandes utiles

```bash
# Shell dans le container Dolibarr
docker compose exec dolibarr bash

# Shell MariaDB
docker compose exec db mariadb -udolibarr -p'dolibarrpw_dev' dolibarr

# Importer un dump SQL
docker compose exec -T db mariadb -udolibarr -p'dolibarrpw_dev' dolibarr < dump.sql

# Stop, conserve les données
docker compose down

# Stop + reset complet (vide BDD + documents + conf.php régénéré au prochain up)
docker compose down -v
rm ../../dolinfras-2026/htdocs/conf/conf.php   # depuis le dossier docker/

# Rebuild après modif du Dockerfile
docker compose build dolibarr
docker compose up -d --force-recreate dolibarr

# Activer phpMyAdmin
docker compose --profile tools up -d
# → http://localhost:8081
```

## Versions

- **Dolibarr** : ce que contient `dolinfras-2026/htdocs/` — actuellement **v22.0.4 LTS** (forké par InfraS, avec tous les modules custom)
- **PHP** : 8.2 + extensions Dolibarr (gd, intl, mbstring, mysqli, soap, sodium, ldap, imap, zip, bcmath, etc.)
- **MariaDB** : 10.11
- **Apache** : 2.4 (mod_rewrite + AllowOverride All actifs)

Pour tester contre Dolibarr v22.0.4 LTS pur (sans les modifs InfraS), tu peux pointer `DOLINFRAS_HTDOCS_PATH` vers un autre clone Dolibarr v22.

## Troubleshooting

- **`http://localhost:8080` retourne 500** : check `docker compose logs -f dolibarr`. Souvent une extension PHP manquante ou un `conf.php` mal généré. `rm dolinfras-2026/htdocs/conf/conf.php` puis `docker compose restart dolibarr` régénère un conf.php propre.
- **`/install/` n'est pas accessible** : Dolibarr verrouille `/install/` quand le wizard a déjà tourné. Pour réinstaller : `docker compose down -v` (perd la BDD).
- **Permission refusée sur les uploads** : `docker compose exec dolibarr chown -R www-data:www-data /var/www/documents`
- **Bind-mount lent sur Windows** : Docker Desktop sur Windows utilise WSL2 ; placer `dolinfras-2026` à l'intérieur de `\\wsl$\Ubuntu\...` plutôt que dans `C:\Users\` peut accélérer drastiquement les I/O. Optionnel pour Phase 1.
