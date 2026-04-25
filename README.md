# InfraSScanField — Module Dolibarr

Module Dolibarr custom complémentaire à l'application mobile **InfraSScanField**. Fournit une API REST optimisée pour mobile, l'authentification utilisateur, l'audit des scans, la synchro offline et le licensing.

## Informations module

| Propriété | Valeur |
|-----------|--------|
| Nom technique | `infrasscanfield` |
| Nom affiché | InfraSScanField |
| Numéro module | `500150` |
| Éditeur | InfraS - Sylvain Legrand |
| Licence | GPL v3+ |
| Compatibilité Dolibarr | `20.0.0` à `24.x.x` |
| Compatibilité PHP | `7.4` à `8.4` |
| Famille | Dolibarr LTS by InfraS |

## Installation

1. Télécharger le module
2. Décompresser dans `htdocs/custom/infrasscanfield/`
3. Activer le module depuis `Accueil > Configuration > Modules > Onglet InfraS > InfraSScanField`
4. Configurer dans `Accueil > Configuration > Modules > InfraSScanField > Paramètres`

## Endpoints REST (Phase 1)

Tous les endpoints sont sous `/api/index.php/infrasscanfield/...`. Header `X-IFS-Token` requis pour l'authentification (sauf `/auth/login`).

| Méthode | Endpoint | Rôle |
|---------|----------|------|
| `POST` | `/auth/login` | Login (login + password) → X-IFS-Token |
| `GET` | `/auth/me` | Utilisateur courant + permissions |
| `GET` | `/dashboard` | Données agrégées (interventions du jour, factures récentes, devis à signer) |
| `GET` | `/interventions/assigned` | Interventions assignées au user (paginé) |
| `GET` | `/invoices/accessible` | Factures accessibles (paginé) |
| `POST` | `/documents/upload` | Upload document base64 + métadonnées (idempotency_key, géoloc, scan_type) |

Détails et exemples curl : voir [docs/API.md](docs/API.md) (à venir Phase 1, étape 5).

## Tables SQL créées

- `llx_infrasscanfield_device` — appareils enregistrés (1 par user × device)
- `llx_infrasscanfield_scan_log` — audit des uploads avec géoloc + idempotency
- `llx_infrasscanfield_auth_token` — surcouche de protection sur DOLAPIKEY user
- `llx_infrasscanfield_sync_op` — dédup d'idempotence pour synchro batch (Phase 2)

## Permissions

- `InfraSScanFieldUse` — utiliser l'application mobile
- `InfraSScanFieldScan` — uploader des scans depuis l'app
- `InfraSScanFieldEquipPhoto` — prendre des photos d'équipement (Phase 2)
- `InfraSScanFieldView` — consulter les logs de scans
- `InfraSScanFieldParamMenu` — accès au menu d'administration
- `InfraSScanFieldParamBkpRest` — sauvegarder/restaurer les paramètres

## Test local (Docker)

Un `docker-compose.yml` est fourni dans `docker/` pour tester localement avec une instance Dolibarr v22.0.4 LTS + MariaDB 10.11.

```bash
cd docker
docker compose up -d
# Dolibarr accessible sur http://localhost:8080
# (login admin / password admin par défaut au premier lancement)
```

## Documentation interne

- [CLAUDE.md](CLAUDE.md) — contexte technique structuré pour assistants IA
- [docs/changelog.xml](docs/changelog.xml) — historique des versions

## Licence

GPL v3+ — voir [LICENSE](LICENSE).
