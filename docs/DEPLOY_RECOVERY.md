# Recuperación de publicaciones (Panel Editor -> Producción)

## Cómo funciona la publicación segura

Cuando el administrador autorizado ejecuta una publicación desde `editor.php?tab=ajustes` (`🚀 Publicar cambios a Producción ahora`):

1. **Autorización y CSRF**: se verifica sesión activa en `admins` (base de datos), token CSRF y confirmación explícita en el formulario.
2. **Pre-flight de seguridad**:
   - Solo se sincronizan rutas en la lista blanca (`raiz`, `carta/`, `tienda/`, `api/marketing/`, `assets/marketing/css/`, `assets/marketing/js/`, `migrations/`).
   - Se rechazan symlinks, traversals (`..`), archivos ejecutables no permitidos y scripts PHP con errores de sintaxis (`TOKEN_PARSE`).
   - Se protegen `config.php`, `/Uploads/`, `/data/`, `.git/` y `cache_google_reviews.json` existente.
3. **Snapshot previo en `.deploy_backups/`**:
   - Antes de modificar producción se crea un snapshot `deploy-YYYYMMDD-HHMMSS-<id>` con los archivos que serán sobrescritos, los obsoletos a eliminar y un `manifest.json`.
   - El directorio `.deploy_backups/` está bloqueado por `.htaccess` global y local.
4. **Reemplazo atómico y auditoría**:
   - Cada archivo se copia a un temporal, se verifica su hash SHA-256 y se renombra atómicamente.
   - Si ocurre cualquier error a mitad de proceso, el sistema **revierte automáticamente** los archivos modificados y elimina los archivos nuevos creados en esa corrida.
   - Cada corrida (exitosa, revertida o rollback manual) se registra en `site_settings` (`deploy_audit_log`) con fecha, usuario administrador, commit y contadores.

## Procedimiento de recuperación manual (Rollback)

### Opción 1 — Desde el panel (`editor.php?tab=ajustes`)
1. Ingresar a `Ajustes generales -> Publicar desde GitHub a Producción`.
2. En la tabla **Snapshots y recuperación rápida**, seleccionar el snapshot previo al despliegue con fallas.
3. Confirmar la restauración: el sistema restaurará los archivos sobrescritos/eliminados y removerá los archivos recién creados por ese deploy.

### Opción 2 — Desde SSH / línea de comandos (emergencia si el panel no carga)
1. Identificar el último snapshot en `<public_html>/.deploy_backups/deploy-YYYYMMDD-HHMMSS-<hex>/`:
   ```bash
   ls -la <public_html>/.deploy_backups
   ```
2. Copiar los archivos originales desde `<snapshot>/files/` (y `<snapshot>/obsolete/` si corresponde) de vuelta a `<public_html>/`, manteniendo `config.php` y `/Uploads/`:
   ```bash
   cp -a <public_html>/.deploy_backups/<backup_id>/files/. <public_html>/
   ```
3. Revisar `manifest.json` para eliminar cualquier archivo listado en `created_new` si causara conflicto.
4. Limpiar caché OPcache (o guardar/recargar PHP desde Ferozo) y verificar `/` y `/editor.php`.
