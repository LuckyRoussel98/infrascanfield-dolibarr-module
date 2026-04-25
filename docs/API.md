# InfraSScanField — API REST

Référence des 6 endpoints Phase 1 exposés par le module aux clients mobiles.

Tous les endpoints sont sous `${DOLIBARR_BASE_URL}/api/index.php/infrasscanfield/`.

> **Aucun DOLAPIKEY n'est requis ni accepté.** L'auth se fait exclusivement via le header `X-IFS-Token`, généré par `POST /auth/login`. Le DOLAPIKEY natif du user n'est jamais transmis au mobile.

---

## Conventions

- Toutes les requêtes/réponses sont en JSON (`Content-Type: application/json`).
- `${BASE}` dans les exemples = `http://localhost:8080` quand on utilise le docker-compose local.
- Les pagination utilisent les paramètres `page` (0-indexé) et `limit` (1..100, défaut 20). Les réponses paginées contiennent `{ items, total, page, limit }`.
- Les erreurs respectent les conventions HTTP : 400 (validation), 401 (auth), 403 (permission), 404 (not found), 413 (payload trop gros), 500 (interne).

---

## 1. `POST /auth/login` — public

Authentifie un utilisateur Dolibarr et émet un **X-IFS-Token**.

### Request body

```json
{
  "login": "admin",
  "password": "admin",
  "device_uuid": "11112222-3333-4444-5555-666677778888",
  "platform": "android",
  "app_version": "1.0.0"
}
```

| Champ | Type | Requis | Description |
|---|---|---|---|
| `login` | string | oui | Login Dolibarr |
| `password` | string | oui | Mot de passe Dolibarr |
| `device_uuid` | string (8..64 hex/dashes) | non | UUID de l'appareil (recommandé pour tracking + push) |
| `platform` | string | non | `android` ou `ios` |
| `app_version` | string | non | Version de l'app (libre, ex `1.0.0`) |

### Response 200

```json
{
  "token": "9f2e8a...64hex...",
  "expires_at": "2026-05-25 14:32:00",
  "user": {
    "id": 1,
    "login": "admin",
    "firstname": "Lucky",
    "lastname": "Rousse",
    "email": "luckaroussel98@gmail.com",
    "admin": 1,
    "fk_soc": 0,
    "entity": 1
  },
  "permissions": {
    "InfraSScanFieldUse": true,
    "InfraSScanFieldScan": true,
    "InfraSScanFieldEquipPhoto": true,
    "InfraSScanFieldView": true,
    "InfraSScanFieldParamMenu": true,
    "paramBkpRest": false
  },
  "settings": {
    "token_lifetime_days": 30,
    "max_upload_size_mb": 20,
    "default_scan_dpi": 200,
    "pdf_compression": "medium"
  },
  "license": {
    "valid": true,
    "mode": "stub",
    "expires_at": null,
    "max_users": 0,
    "current_users": 1
  }
}
```

### Errors

- `400` — `login`/`password` manquant, ou `device_uuid`/`platform` invalide
- `401` — Bad credentials ou utilisateur désactivé (avec sleep 1s anti-brute-force)
- `403` — User n'a pas la permission `InfraSScanFieldUse` ou licence invalide
- `500` — Erreur interne (génération de token impossible)

### curl

```bash
curl -X POST '${BASE}/api/index.php/infrasscanfield/auth/login' \
  -H 'Content-Type: application/json' \
  -d '{
    "login": "admin",
    "password": "admin",
    "device_uuid": "11112222-3333-4444-5555-666677778888",
    "platform": "android",
    "app_version": "1.0.0"
  }'
```

---

## 2. `GET /auth/me`

Retourne l'utilisateur courant + les métadonnées de l'instance.

### Headers

```
X-IFS-Token: <token reçu au login>
```

### Response 200

```json
{
  "user": { "id": 1, "login": "admin", "...": "..." },
  "permissions": { "InfraSScanFieldUse": true, "...": "..." },
  "settings": { "token_lifetime_days": 30, "...": "..." },
  "instance": {
    "name": "Ma Société",
    "country_code": "FR",
    "currency": "EUR",
    "dol_version": "22.0.4",
    "module_version": "1.0.0",
    "entity": 1
  }
}
```

### curl

```bash
curl '${BASE}/api/index.php/infrasscanfield/auth/me' \
  -H 'X-IFS-Token: 9f2e8a...64hex...'
```

---

## 3. `GET /dashboard`

Agrégat unique pour l'écran d'accueil mobile (1 round-trip).

### Response 200

```json
{
  "interventions_today": [
    {
      "id": 12,
      "ref": "FI2604-0001",
      "fk_soc": 5,
      "soc_name": "ACME Corp",
      "date_creation": "2026-04-25 09:12:00",
      "date_valid": "2026-04-25 09:30:00",
      "duration": 7200,
      "description": "Maintenance préventive",
      "status": 1
    }
  ],
  "interventions_pending_count": 3,
  "invoices_recent": [
    { "id": 42, "ref": "FA2604-0042", "fk_soc": 5, "soc_name": "ACME Corp",
      "date": "2026-04-20", "date_valid": "2026-04-20", "total_ttc": 1234.56,
      "status": 1, "paid": 0 }
  ],
  "proposals_to_sign": [
    { "id": 18, "ref": "PR2604-0018", "fk_soc": 5, "soc_name": "ACME Corp",
      "total_ttc": 5400.00, "date": "2026-04-22", "date_end": "2026-05-22",
      "status": 1 }
  ],
  "scan_recent_count": 12,
  "sync_queue_status": { "pending": 0, "failed": 0 }
}
```

### curl

```bash
curl '${BASE}/api/index.php/infrasscanfield/dashboard' \
  -H 'X-IFS-Token: 9f2e8a...64hex...'
```

---

## 4. `GET /interventions/assigned`

Liste paginée des interventions où l'utilisateur authentifié figure comme contact **interne**.

### Query parameters

| Param | Type | Défaut | Description |
|---|---|---|---|
| `status` | int | (vide) | Filtre `fk_statut` : 0=draft, 1=validated, 2=invoiced, 3=done |
| `from` | YYYY-MM-DD | (vide) | Filtre date min (date_valid ou datec) |
| `to` | YYYY-MM-DD | (vide) | Filtre date max |
| `page` | int | 0 | Page index (0-based) |
| `limit` | int | 20 | Page size (1..100) |

### Response 200

```json
{
  "items": [ /* tableau d'interventions au même format que dashboard */ ],
  "total": 47,
  "page": 0,
  "limit": 20
}
```

### curl

```bash
# Liste page 1, limite 5, statut validé, depuis le 1er avril
curl '${BASE}/api/index.php/infrasscanfield/interventions/assigned?status=1&from=2026-04-01&page=0&limit=5' \
  -H 'X-IFS-Token: 9f2e8a...64hex...'
```

---

## 5. `GET /invoices/accessible`

Liste paginée des factures accessibles à l'utilisateur. Si l'utilisateur est **externe** (lié à un tiers via `user.socid`), seules les factures de son tiers sont retournées. Sinon (interne), toutes les factures dans le scope d'entité.

### Query parameters

| Param | Type | Défaut | Description |
|---|---|---|---|
| `type` | string | `customer` | Phase 1 : seulement `customer`. Phase 2 : `supplier` |
| `status` | int | (vide) | 0=draft, 1=validated, 2=paid, 3=abandoned |
| `page` | int | 0 | Page index |
| `limit` | int | 20 | Page size (1..100) |

### Response 200

```json
{
  "items": [
    { "id": 42, "ref": "FA2604-0042", "fk_soc": 5, "soc_name": "ACME Corp",
      "date": "2026-04-20", "date_valid": "2026-04-20", "total_ttc": 1234.56,
      "status": 1, "paid": 0 }
  ],
  "total": 128,
  "page": 0,
  "limit": 20
}
```

### curl

```bash
curl '${BASE}/api/index.php/infrasscanfield/invoices/accessible?status=1&page=0&limit=10' \
  -H 'X-IFS-Token: 9f2e8a...64hex...'
```

---

## 6. `POST /documents/upload`

Upload un document scanné/photographié et l'attache à un objet Dolibarr.

### Headers

```
X-IFS-Token: <token>
Content-Type: application/json
```

### Request body

| Champ | Type | Requis | Description |
|---|---|---|---|
| `modulepart` | string | oui | `facture` \| `propal` \| `ficheinter` \| `projet` \| `contrat` |
| `object_id` | int | oui | ID Dolibarr de l'objet cible |
| `filename` | string | oui | Nom de fichier suggéré (sanitizé serveur-side) |
| `filedata` | string | oui | Contenu du fichier en **base64** (peut être préfixé par `data:application/pdf;base64,...`) |
| `scan_type` | string | non | `document` (défaut) ou `equipment_photo` |
| `geolocation` | object | non | `{ lat: float, lng: float, accuracy: float }` |
| `scanned_at` | string | non | Timestamp ISO8601 ou unix de la prise |
| `device_uuid` | string | non | UUID de l'appareil source |
| `idempotency_key` | string | **oui** | UUID — réessais avec le même key retournent silencieusement la 1ère réponse |

### Response 200

```json
{
  "success": true,
  "idempotent": false,
  "scan_log_id": 123,
  "file_path": "facture/FA2604-0042/scan_2026-04-25_001_9f2e8a14.pdf",
  "file_url": "facture/FA2604-0042/scan_2026-04-25_001_9f2e8a14.pdf"
}
```

Si l'`idempotency_key` correspond à un upload déjà fait : `idempotent: true` et le même `scan_log_id` / `file_path`.

### Errors

- `400` — Validation (modulepart, scan_type, geolocation, idempotency_key, filename, filedata)
- `401` — Token invalide
- `403` — Permission `InfraSScanFieldScan` manquante, ou pas de droit `creer` sur l'objet cible
- `404` — Objet Dolibarr non trouvé
- `413` — Fichier > `INFRASSCANFIELD_MAX_UPLOAD_SIZE_MB` (défaut 20 MB)
- `500` — Erreur interne (écriture disque ou INSERT scan_log)

### curl

Génère un base64 d'un PDF puis upload :

```bash
PDF_B64=$(base64 -w 0 sample.pdf)
IDEM=$(uuidgen)

curl -X POST '${BASE}/api/index.php/infrasscanfield/documents/upload' \
  -H 'X-IFS-Token: 9f2e8a...64hex...' \
  -H 'Content-Type: application/json' \
  -d "{
    \"modulepart\": \"facture\",
    \"object_id\": 42,
    \"filename\": \"scan_2026-04-25_001.pdf\",
    \"filedata\": \"${PDF_B64}\",
    \"scan_type\": \"document\",
    \"geolocation\": { \"lat\": 48.8566, \"lng\": 2.3522, \"accuracy\": 5.0 },
    \"scanned_at\": \"2026-04-25T14:32:00Z\",
    \"device_uuid\": \"11112222-3333-4444-5555-666677778888\",
    \"idempotency_key\": \"${IDEM}\"
  }"
```

---

## Codes d'erreur globaux

| Code | Cas |
|---|---|
| `400` | Validation d'entrée (paramètres manquants, formats invalides) |
| `401` | `X-IFS-Token` manquant, invalide, expiré ou révoqué |
| `403` | Permission InfraSScanField manquante ou licence invalide |
| `404` | Objet Dolibarr non trouvé |
| `413` | Payload trop gros |
| `500` | Erreur interne (SQL, écriture disque…) |

## Headers de sécurité

- `X-IFS-Token` : header custom, comparé en SHA-256 contre `llx_infrasscanfield_auth_token.token_hash`
- `last_used` est mis à jour rate-limited (max 1× / 60s par token)
- Tokens expirés ou révoqués retournent 401 avec un sleep(1s) anti-brute-force

## À venir (Phase 2/3/4)

| Phase | Endpoints prévus |
|---|---|
| 2 | `POST /auth/refresh`, `POST /auth/logout`, `/proposals/accessible`, `/projects/assigned`, `/contracts/accessible`, `/thirdparties/search`, `/sync/batch`, `/interventions/{id}/equipment-photo`, `/object/{modulepart}/{id}` |
| 3 | `/devices/register`, `/devices/unregister` (push tokens) |
| 4 | `/license/status` avec validation backend distant |
