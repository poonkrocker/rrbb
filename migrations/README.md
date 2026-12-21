# Migraciones de Base de Datos — Arrabbiata (`rrbb`)

## Objetivo
Eliminar la creación y alteración dinámica de tablas (`CREATE TABLE` / `ALTER TABLE`) durante peticiones HTTP normales y gestionar cambios de esquema mediante migraciones SQL versionadas, idempotentes y auditadas en `schema_migrations`.

## Orden de ejecución
Las migraciones se ejecutan en estricto orden lexicográfico por nombre de archivo:

1. `001_create_weekly_pizza_votes.sql`
   - Crea `weekly_pizza_votes` (puntuaciones 1–5 estrellas en `/archivo`).
   - Índices y restricciones únicas: `uq_pizza_voter (pizza_key, voter_hash)`, `uq_pizza_ipua (pizza_key, ip_ua_hash)`, `idx_pizza_key`, `idx_pizza_ip`, `idx_ip_created`, `idx_voter_created`.
2. `002_create_weekly_pizza_creatives.sql`
   - Crea `weekly_pizza_creatives` (versiones guardadas del generador de Instagram).
   - Índices: `idx_wpc_entry_key`, `idx_wpc_year_week`, `idx_wpc_source_photo`.
3. `003_ensure_editor_seo_and_settings.sql`
   - Crea `site_settings`, `shipping_rates`, `shipping_quote_cache` y siembra configuraciones base con `INSERT IGNORE`.
   - Agrega de forma idempotente `menu_items.image_alt` si `menu_items` existe y no posee la columna.
4. `004_add_store_orders_attribution.sql`
   - Asegura `store_orders` y agrega columnas de atribución comercial (`session_id`, `utm_source`, `utm_medium`, `utm_campaign`, `click_id`) más `idx_session_id`.
5. `005_add_menu_item_no_delivery.sql`
   - Agrega de forma condicional e idempotente `menu_items.no_delivery TINYINT(1) NOT NULL DEFAULT 0` para habilitar productos de Tienda que no requieren retiro ni envío (`sin_entrega`).
6. `006_migrate_pizza_identities.sql`
   - Remapea de forma idempotente claves legadas (`YYYY-MM-DD_slug`) a identificadores históricos inmutables (`pz_YYYY_<10hex>`) en `weekly_pizza_votes`, `weekly_pizza_creatives`, `home_config.semanales.pizza_keys`, `weekly_pizza_meta` y `archivo_slug_redirects`. (Para respaldar `data/pizzas_semana_*.json` manualmente, usar `php migrations/migrate_pizza_identities.php --apply-json`.)
7. `007_create_carta_combos.sql`
   - Crea `carta_combos` para los combos promocionales automatizados de la Carta.
8. `008_add_menu_item_visible_dates.sql`
   - Agrega de forma condicional e idempotente `menu_items.visible_from` y `menu_items.visible_until` (`DATE NULL`) para rangos de visibilidad por fechas.
9. `009_add_menu_item_compare_price.sql`
   - Agrega de forma condicional e idempotente `menu_items.compare_at_price` y `menu_item_variants.compare_at_price` (`DECIMAL(10,2) NULL`) para precios tachados y ribbons automáticos de descuento (`-X% OFF`), sin alterar `menu_items.secondary_price`.

## Comandos de ejecución

Con el usuario de base de datos con permisos DDL (para despliegue/mantenimiento; la app en runtime puede operar solo con `SELECT, INSERT, UPDATE, DELETE`):

```bash
# Ver estado actual
php migrations/migrate.php status

# Simular sin modificar la BD
php migrations/migrate.php up --dry-run

# Aplicar migraciones pendientes
php migrations/migrate.php up
```

## Compatibilidad con instalaciones nuevas y existentes
- **Instalación nueva**: crea `schema_migrations` y todas las tablas, columnas e índices desde cero.
- **Instalación existente**: utiliza `CREATE TABLE IF NOT EXISTS`, `INSERT IGNORE`, e inspección previa de `INFORMATION_SCHEMA.COLUMNS` / `INFORMATION_SCHEMA.STATISTICS` para agregar únicamente columnas o índices faltantes sin duplicar estructuras ni alterar registros existentes.

## Condiciones de reversión (rollback)
1. **Antes de revertir datos**: realizar backup lógico previo con `mysqldump`.
2. **Instalaciones donde las tablas ya tenían datos de producción (`weekly_pizza_votes`, `weekly_pizza_creatives`, `store_orders`, `site_settings`)**:
   - **NO** ejecutar `DROP TABLE` porque destruiría votos históricos, creatividades guardadas o pedidos.
   - Si se necesita revertir únicamente un índice o columna agregada por `004`:
     ```sql
     ALTER TABLE store_orders DROP INDEX idx_session_id;
     ALTER TABLE store_orders DROP COLUMN click_id, DROP COLUMN utm_campaign, DROP COLUMN utm_medium, DROP COLUMN utm_source, DROP COLUMN session_id;
     DELETE FROM schema_migrations WHERE version = '004_add_store_orders_attribution';
     ```
   - Si se necesita revertir `001` o `002` en una instalación **nueva sin datos**:
     ```sql
     DROP TABLE IF EXISTS weekly_pizza_creatives;
     DROP TABLE IF EXISTS weekly_pizza_votes;
     DELETE FROM schema_migrations WHERE version IN ('001_create_weekly_pizza_votes', '002_create_weekly_pizza_creatives');
     ```

## Inventario de tablas legadas fuera del alcance inmediato
Otros módulos del repositorio aún contienen helpers `CREATE TABLE IF NOT EXISTS` en flujo bajo demanda (`carta/track.php`, `panel.php`, `_mp_carta_helpers.php`, `login.php`). En producción todas esas tablas ya existen; en futuras versiones conviene incorporarlas también como migraciones `005+`.
