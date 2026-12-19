# Verificación automatizada y checks obligatorios de CI

## Suite local

Requiere PHP 8.3 (con extensiones `pdo_mysql`, `gd`, `fileinfo`, `curl`, `mbstring`, `xml`, `dom`) y un `config.php` externo accesible según `db_connect.php`.

```bash
php migrations/migrate.php up
php tests/run.php
```

Cobertura ejecutada por `tests/run.php`:

1. `01_syntax_check.php`: `php -l` sobre todos los `.php` del repositorio.
2. `02_migrations_test.php`: verifica idempotencia sobre la base configurada, creación completa en base limpia (`001`–`004`), índices únicos de votación/creatividades y columnas de atribución comercial en `store_orders`.
3. `03_security_ssrf_votes_deploy_home_test.php`: valida SSRF (`_marketing_helpers.php`), secretos e IPs confiables de votación (`_archivo_votes_helpers.php`), autorización/lista blanca/preflight de deploy (`_deploy_helpers.php`), sanitización de URLs y preservación ante guardados parciales del editor (`_home_config.php`), y escaneo estático de ausencia de secretos heredados.
4. `04_archivo_sitemap_jsonld_test.php`: verifica por HTTP rutas `/archivo`, `/archivo/{año}/{slug}`, redirecciones `301` (slash final y `?pizza=`), HTTP `404` + `noindex, follow`, `sitemap.xml` válido y esquemas JSON-LD de Home y fichas.
5. `05_marketing_persistence_test.php`: verifica guardado atómico del generador, conflicto `409 needs_confirm`, rollback ante fallos con limpieza de temporales, limpieza post-commit al sobrescribir y conservación de fuentes compartidas al eliminar versiones.
6. `06_endpoints_auth_csrf_tracking_test.php`: valida autenticación (`401`/`302`), rechazo CSRF (`403`), método/validación de `archivo_vote.php` (`405`/`400`), rechazo de `Origin` externo y deduplicación por `order_code` en `carta/track.php`.

## Checks obligatorios en GitHub (`main` y `home-rediseno`)

El workflow `.github/workflows/ci.yml` (`CI — Stabilization & SEO`) define el job obligatorio:

- **Status check requerido**: `PHP Stabilization & SEO Checks`

Para bloquear merges con fallos en GitHub (*Settings → Branches → Branch protection rules* o *Rulesets*):

1. Proteger `main` (y opcionalmente `home-rediseno`): activar **Require a pull request before merging** y **Require status checks to pass before merging**.
2. Seleccionar el check requerido **`PHP Stabilization & SEO Checks`**.
3. Activar **Require branches to be up to date before merging** y deshabilitar force-push/eliminación sobre `main`.
