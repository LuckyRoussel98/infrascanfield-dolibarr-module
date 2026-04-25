# CLAUDE.md — Contexte module infrasscanfield

## Aperçu (Overview)

`infrasscanfield` est un module externe Dolibarr complémentaire à l'application mobile **InfraSScanField** (React Native, Android + iOS). Il fournit :

- une API REST optimisée mobile (endpoints sous `/api/index.php/infrasscanfield/...`),
- une surcouche d'authentification utilisateur avec token applicatif `X-IFS-Token` et tracking device,
- l'audit des scans (avec géolocalisation et idempotency-key),
- la file de synchronisation pour le mode offline (Phase 2),
- la gestion des photos d'équipements technicien (Phase 2),
- la vérification de licence avec stub local en Phase 1, backend distant en Phase 4.

L'application mobile permet aux techniciens et utilisateurs de scanner des documents papier et de les rattacher automatiquement aux objets Dolibarr (factures, devis, interventions, projets, contrats).

Informations module (issues du code et du changelog local) :

- Éditeur : InfraS - Lucky Rousse
- Numéro module : `500150`
- Licence : GPL v3+
- Compatibilité Dolibarr : `20.0.0` à `24.x.x`
- Compatibilité PHP : `7.4` à `8.4`
- Dernière version locale : `1.0.0` (2026-04)
- Dépendance obligatoire : aucune (compatible toute instance Dolibarr standard)
- Emplacement : `htdocs/custom/infrasscanfield/`

Convention de lecture du descripteur :

- Explications fonctionnelles en français
- Identifiants techniques conservés en anglais (`hooks`, classes, méthodes, constantes, clés de configuration)

## Structure (Summary)

```text
htdocs/custom/infrasscanfield/
├── CLAUDE.md
├── LICENSE
├── README.md
├── admin/
│   ├── about.php
│   ├── changelog.php
│   ├── infrasscanfieldsetup.php
│   └── license.php
├── ajax/
├── backport/
│   ├── v20/core/lib/
│   └── v21/core/lib/
├── class/
│   ├── actions_infrasscanfield.class.php       # hooks (afterLogin, etc.)
│   ├── api_infrasscanfield.class.php           # endpoints REST
│   ├── auth.class.php                           # gestion token X-IFS-Token
│   ├── device.class.php                         # gestion devices mobiles
│   └── scanlog.class.php                        # log d'upload
├── config.php
├── core/
│   ├── lib/
│   │   ├── infrasscanfield.lib.php              # fonctions transverses
│   │   └── infrasscanfieldAdmin.lib.php         # fonctions admin (backup/restore, changelog)
│   ├── modules/
│   │   └── modinfrasscanfield.class.php         # descripteur module
│   └── triggers/                                 # (Phase 3 — notif push)
├── css/
│   ├── NeuropolRegular.ttf
│   ├── puentebold.ttf
│   └── infrasscanfield.css.php
├── docker/
│   └── docker-compose.yml                        # instance Dolibarr v22 LTS pour test local
├── docs/changelog.xml
├── img/
├── js/
├── langs/
│   ├── en_US/infrasscanfield.lang
│   ├── es_ES/infrasscanfield.lang
│   └── fr_FR/infrasscanfield.lang
└── sql/
    ├── llx_infrasscanfield_device.sql
    ├── llx_infrasscanfield_device.key.sql
    ├── llx_infrasscanfield_scan_log.sql
    ├── llx_infrasscanfield_scan_log.key.sql
    ├── llx_infrasscanfield_auth_token.sql
    ├── llx_infrasscanfield_auth_token.key.sql
    ├── llx_infrasscanfield_sync_op.sql
    └── llx_infrasscanfield_sync_op.key.sql
```

## Descripteur module (Module descriptor : `modinfrasscanfield`)

Dans `core/modules/modinfrasscanfield.class.php` :

- **Module parts** :
    - hooks : `login` (vérification version max au login)
    - CSS : `/infrasscanfield/css/infrasscanfield.css.php`
- **Dépendances** : aucune (le module fonctionne sur toute instance Dolibarr standard)
- **Dictionnaires** : aucun en Phase 1
- **Boxes** : aucune
- **Cron** : aucune en Phase 1 (vérif licence Phase 4)
- **Permissions** : 6 permissions
    - `InfraSScanFieldUse` (utiliser l'app, défaut activée)
    - `InfraSScanFieldScan` (uploader des scans)
    - `InfraSScanFieldEquipPhoto` (photos équipement, Phase 2)
    - `InfraSScanFieldView` (consulter les logs de scans)
    - `InfraSScanFieldParamMenu` (accès au menu admin)
    - `InfraSScanFieldParamBkpRest` (sauvegarde/restauration paramètres)

### Initialisation (Lifecycle : `init()`)

`init()` effectue :

1. Chargement SQL (`_load_tables('/infrasscanfield/sql/')`) — exécute la création des 4 tables `llx_infrasscanfield_*`
2. Restauration des paramètres sauvegardés (`infrasscanfield_restore_module`)
3. Initialisation des constantes clés :
    - `INFRASSCANFIELD_DOL_VERSION`
    - `INFRASSCANFIELD_MAIN_VERSION`
4. Appel de `$this->_init()` standard

### Désactivation (Lifecycle : `remove()`)

`remove()` effectue :

1. Sauvegarde des paramètres (`infrasscanfield_bkup_module`)
2. Nettoyage SQL : suppression des constantes `INFRASSCANFIELD_%` de l'entité courante
3. **Note** : les tables `llx_infrasscanfield_*` ne sont pas supprimées par défaut (préservation de l'audit). DROP optionnel via paramètre.

### Gestion de version (Lifecycle : `getLocalVersion()`)

Lecture depuis `docs/changelog.xml` via `infrasscanfield_getLocalVersionMinDoli()` :

- renseigne `need_dolibarr_version`, `phpmin`, `phpmax`,
- désactive automatiquement le module si la version Dolibarr est inférieure au minimum requis (sauf si `INFRASSCANFIELD_DISABLE_CHECK_VERSION_MIN` activé).

## API REST (REST API endpoints)

Tous les endpoints sont sous `/api/index.php/infrasscanfield/...` et nécessitent le header `X-IFS-Token` (sauf `/auth/login`). Implémentés dans `class/api_infrasscanfield.class.php` qui hérite de `DolibarrApi`.

### Authentification

| Méthode | Endpoint | Rôle |
|---------|----------|------|
| `POST` | `/auth/login` | Body : `{login, password, device_uuid, platform, app_version}` → `{token, expires_at, user, permissions}` |
| `GET` | `/auth/me` | Header `X-IFS-Token` → `{user, permissions, instance_info}` |
| `POST` | `/auth/refresh` | (Phase 2) régénère le token |
| `POST` | `/auth/logout` | (Phase 2) révoque le token |

### Lecture (Phase 1)

| Méthode | Endpoint | Rôle |
|---------|----------|------|
| `GET` | `/dashboard` | Données agrégées (interventions du jour, factures récentes, devis à signer, queue status) |
| `GET` | `/interventions/assigned` | Liste paginée des interventions où le user connecté est dans `fk_user_assign` |
| `GET` | `/invoices/accessible` | Liste paginée des factures selon les droits du user (clients/fournisseurs) |

### Écriture (Phase 1)

| Méthode | Endpoint | Rôle |
|---------|----------|------|
| `POST` | `/documents/upload` | Body JSON : `{modulepart, object_id, filename, filedata (base64), scan_type, geolocation, scanned_at, device_id, idempotency_key}` → log + déplacement fichier |

### Phase 2/3 (différé)

- `/proposals/accessible`, `/projects/assigned`, `/contracts/accessible`, `/thirdparties/search`
- `/sync/batch` (synchro offline)
- `/interventions/{id}/equipment-photo` (photos équipement)
- `/devices/register`, `/devices/unregister` (push tokens)
- `/license/status`

## Authentification (Authentication architecture)

L'app mobile ne stocke **aucun DOLAPIKEY admin** sur le device. Flux :

1. **Login mobile** → `POST /auth/login` avec login/password
2. Le module valide les credentials via `User::fetch()` + `dol_verifyHash()`
3. Si OK : récupère ou génère le DOLAPIKEY natif du user (champ `api_key` table `llx_user`)
4. Génère un **X-IFS-Token** aléatoire (32 bytes hex via `random_bytes()`), avec une durée de vie configurable (défaut : 30 jours via `INFRASSCANFIELD_TOKEN_LIFETIME_DAYS`)
5. Stocke dans `llx_infrasscanfield_auth_token` la mapping `(token, fk_user, device_uuid, expires_at, last_used)`
6. Renvoie le X-IFS-Token au mobile (à stocker dans Android Keystore)

**Tous les endpoints suivants** utilisent le middleware `_resolveUserFromToken()` :

- Lecture du header `X-IFS-Token`
- Lookup en base : token actif + non expiré + non révoqué
- Charge `User::fetch()` + `User::loadRights()` pour avoir le contexte droits complet (`getrights()` reste en fallback pour compat anciennes versions)
- Met à jour `last_used` (rate limit configurable)
- Si endpoint a besoin d'instancier des objets métier (Facture, Fichinter, etc.), il les charge directement avec `$user` chargé pour que les vérifications de droits s'appliquent

## Données / SQL (Data model)

Quatre tables principales :

```sql
-- 1. Devices enregistrés
llx_infrasscanfield_device (
    rowid, fk_user, device_uuid, platform (ios|android),
    app_version, push_token, last_seen, date_creation, active, entity
)
UNIQUE KEY (fk_user, device_uuid, entity)

-- 2. Audit des uploads
llx_infrasscanfield_scan_log (
    rowid, fk_user, modulepart, object_id, filename, filepath, filesize,
    scan_type (document|equipment_photo), geo_lat, geo_lng, geo_accuracy,
    scanned_at, uploaded_at, device_id, idempotency_key, entity
)
UNIQUE KEY (idempotency_key)
INDEX (modulepart, object_id), (fk_user)

-- 3. Surcouche d'auth (X-IFS-Token)
llx_infrasscanfield_auth_token (
    rowid, token, fk_user, device_uuid, date_creation, expires_at,
    last_used, revoked, entity
)
UNIQUE KEY (token)
INDEX (fk_user)

-- 4. Dédup d'idempotence pour synchro batch
llx_infrasscanfield_sync_op (
    rowid, idempotency_key, fk_user, op_type, payload_hash,
    status (success|conflict|error), result_json,
    date_creation, processed_at, entity
)
UNIQUE KEY (idempotency_key)
```

## Constantes de configuration (Key settings)

Toutes les constantes spécifiques au module sont préfixées `INFRASSCANFIELD_*` :

| Constante | Type | Description |
|-----------|------|-------------|
| `INFRASSCANFIELD_DOL_VERSION` | string | Version Dolibarr au moment de l'activation |
| `INFRASSCANFIELD_MAIN_VERSION` | string | Version module au moment de l'activation |
| `INFRASSCANFIELD_LICENSE_KEY` | string | Clé de licence (Phase 4 ; stub local Phase 1) |
| `INFRASSCANFIELD_TOKEN_LIFETIME_DAYS` | int | Durée de vie du X-IFS-Token (défaut : 30) |
| `INFRASSCANFIELD_MAX_UPLOAD_SIZE_MB` | int | Taille max upload par fichier (défaut : 20) |
| `INFRASSCANFIELD_DISABLE_CHECK_VERSION_MIN` | bool | Désactive le contrôle version min (debug) |
| `INFRASSCANFIELD_DISABLE_CHECK_VERSION_MAX` | bool | Désactive le contrôle version max (debug) |
| `INFRASSCANFIELD_LOG_RETENTION_DAYS` | int | Durée de conservation des scan_log (0 = illimité) |

Constantes système partagées (créées par `dolinfras` si activé) :

- `INFRAS_PHP_EXT_XML` — état extension PHP XML
- `DOLINFRAS_VERSION`, `DOLINFRAS_FAMILY` — branding partagé

## Conventions de développement (Development conventions)

Respecter les standards InfraS du dépôt parent :

- compatibilité PHP : 7.4–8.4
- pas de framework lourd / pas de Composer en core
- entrées utilisateur via `GETPOST*` strictement typé (`alpha`, `int`, `aZ09`, etc.)
- constantes via `getDolGlobalString()`, `getDolGlobalInt()`, `getDolGlobalBool()` (jamais `$conf->global->XXX` direct)
- SQL sécurisé : cast `(int)`, échappement `$db->escape()` / `$db->escapeforlike()`
- `include_once` (pas `require_once`)
- Déclaration explicite de toutes les propriétés des classes (PHP 8.2+)
- Multi-entité : `entity` / `getEntity()` partout
- Sécurité :
    - **CSRF** : `newToken()` dans tous les formulaires
    - **XSS** : `dol_escape_htmltag()` sur toute sortie utilisateur
    - **PHP_SELF** : échappé via `dol_escape_htmltag()` dans les attributs `action`
    - **XXE** : `simplexml_load_string($xml, null, LIBXML_NONET)` pour le parsing XML
    - **Injection SQL** : utiliser uniquement les ORM Dolibarr (`Facture`, `User`, `Fichinter`, etc.) ou requêtes paramétrées
- API REST : hériter de `DolibarrApi`, utiliser `_checkAccessToResource()`, `_validate()`, `_cleanObjectDatas()`, `_filterObjectProperties()`

## Workflow recommandé après changements structurels (Recommended workflow)

Si modification SQL / descripteur / permissions / endpoints / hooks :

1. Désactiver puis réactiver le module
2. Vérifier les tables `llx_infrasscanfield_*` (création et indexes)
3. Vérifier les constantes `INFRASSCANFIELD_*`
4. Tester `POST /infrasscanfield/auth/login` avec curl
5. Tester `GET /infrasscanfield/dashboard` avec X-IFS-Token
6. Tester `POST /infrasscanfield/documents/upload` avec un PDF base64
7. Vérifier les pages admin (setup, changelog, about, license)

## Test local (Local testing)

Une stack Docker complète est fournie dans `docker/` :

```bash
cd docker
docker compose up -d
# Dolibarr v22.0.4 LTS sur http://localhost:8080
# MariaDB 10.11 sur localhost:3306
# Le module est monté en bind-mount → modifications visibles instantanément
```

L'image officielle `dolibarr/dolibarr:22.0` est utilisée. Le repo `infrascanfield-dolibarr-module/` est monté dans `/var/www/html/custom/infrasscanfield/`. Le module `dolinfras` (branding) peut être ajouté en montant aussi `dolinfras-2026/htdocs/custom/dolinfras/`.

## Points d'attention (Watchpoints)

- La version locale est lue depuis `docs/changelog.xml` via `infrasscanfield_getLocalVersionMinDoli()`
- L'extension PHP `xml` est nécessaire pour parser le changelog
- L'extension PHP `gd` ou `imagick` recommandée pour validation/manipulation des images
- Le module se désactive automatiquement si DOL_VERSION < min (sauf override constante debug)
- L'avertissement à la connexion si DOL_VERSION > max passe par le hook `afterLogin` de `actions_infrasscanfield.class.php`
- Les tokens X-IFS-Token expirés sont nettoyés à la volée lors du lookup (pas de cron Phase 1)
- Le DOLAPIKEY admin n'est **jamais** transmis au mobile

## Dernières mises à jour (Recent updates)

- `1.0.0` (2026-04) : version initiale — squelette module, structure complète, tables SQL, lifecycle init/remove, branding InfraS

## Notes techniques (Technical notes)

### Format `docs/changelog.xml`

```xml
<?xml version="1.0" encoding="UTF-8"?>
<changelog>
    <Version Number="1.0.0" MonthVersion="2026-04">
        <change type='add'>Initial release.</change>
    </Version>
    <InfraS Downloaded="20260401"/>
    <Dolibarr minVersion="20.0.0" maxVersion="24.x.x"/>
    <PHP minVersion="7.4" maxVersion="8.4"/>
</changelog>
```

Types autorisés : `add` (vert), `chg` (bleu), `fix` (rouge).

Parsé par `infrasscanfield_getLocalVersionMinDoli()` qui retourne :
```php
[0 => "1.0.0", 1 => "20.0.0", 2 => 0, 3 => SimpleXMLElement,
 4 => "24.x.x", 5 => "7.4", 6 => "8.4"]
```

### Schéma upload de document

```
Mobile envoie POST /infrasscanfield/documents/upload
{
  "modulepart": "ficheinter|facture|propal|projet|contrat",
  "object_id": 123,
  "filename": "scan_2026-04-25_001.pdf",
  "filedata": "<base64>",
  "scan_type": "document|equipment_photo",
  "geolocation": {"lat": 48.8566, "lng": 2.3522, "accuracy": 5.0},
  "scanned_at": "2026-04-25T14:32:00Z",
  "device_id": "uuid-v4",
  "idempotency_key": "uuid-v4"
}
    ↓
1. Middleware : _resolveUserFromToken(X-IFS-Token) → $user
2. Vérif droit InfraSScanFieldScan
3. Lookup idempotency_key dans llx_infrasscanfield_scan_log
   → si déjà vu : renvoie le résultat précédent (200 OK avec ancien file_path)
4. Vérif droit user sur l'objet cible (Fichinter::fetch + checkUserAccessToObject)
5. Décodage base64 + validation MIME type + taille (max INFRASSCANFIELD_MAX_UPLOAD_SIZE_MB)
6. Création du dossier cible si absent : documents/{modulepart}/{ref}/
7. dol_sanitizeFileName(filename) puis écriture
8. INSERT dans llx_infrasscanfield_scan_log avec geo + idempotency
9. Renvoie {success: true, file_path, file_url, scan_log_id}
```

### Lifecycle complet du module

**`init()`** dans l'ordre :
1. `_load_tables('/infrasscanfield/sql/')` — exécute toutes les `*.sql` du dossier
2. `infrasscanfield_restore_module()` — restaure constantes depuis fichier de backup si présent
3. `dolibarr_set_const(INFRASSCANFIELD_DOL_VERSION, DOL_VERSION, ...)`
4. `dolibarr_set_const(INFRASSCANFIELD_MAIN_VERSION, $this->version, ...)`
5. Appel de `$this->_init([...], $options)` standard pour les SQL extras du descripteur

**`remove()`** dans l'ordre :
1. `infrasscanfield_bkup_module()` — sérialise les constantes `INFRASSCANFIELD_%` dans `DOL_DATA_ROOT/{entity}/infrasscanfield/sql/update.{entity}`
2. SQL DELETE des constantes `INFRASSCANFIELD_%` de l'entité courante
3. Appel de `$this->_remove(...)` standard
4. **Tables conservées** par défaut (audit). Pour purge : doit être manuelle ou via paramètre dédié.

### Sécurité de l'auth

- Token généré via `random_bytes(32)` puis `bin2hex()` → 64 caractères hex
- Stockage hashé en BDD (SHA-256) — comparaison via `hash_equals()`
- Lookup token : 1 SELECT avec index sur `token_hash`
- Si pas de match ou expiré ou révoqué : HTTP 401
- Mise à jour `last_used` : seulement si > 60s depuis dernière update (rate limit)
- Token révoqué automatiquement si :
  - Trop d'échecs de validation
  - Logout explicite via `/auth/logout` (Phase 2)
  - Désactivation du device parent

### Banner InfraS (page changelog)

La page `admin/changelog.php` affiche le banner InfraS standard via `infrasscanfield_getChangeLog()` :

- Header : logo InfraS (`InfraSheader.png`), liens vers wiki, dolistore, formulaire de support pré-rempli, badge Dolibarr Preferred Partner (`Dolibarr_preferred_partner.png`)
- Tableau comparatif local vs téléchargé : orange = nouvelles versions dispo, vert = en avance, neutre = à jour
- Bouton « Vérifier les mises à jour » (masqué si `INFRAS_SKIP_CHECKVERSION` activé)

Images copiées depuis `dolinfras-2026/htdocs/custom/infraspackplus/img/` au moment du scaffolding.
