<?php
/**
 * _editor_combos_tab.php — Pestaña "Combos" dentro de editor.php.
 *
 * Incluye:
 *   1. Configuración global y reglas de descuento / auto-sync.
 *   2. Creador automático con DeepSeek IA (con respaldo heurístico + análisis de pedidos).
 *   3. Formulario manual de creación/edición de combos con vista previa de precios en vivo.
 *   4. Listado de combos guardados con avisos de auto-ocultado / rotación semanal.
 *
 * Requiere en scope desde editor.php:
 *   $combos_cfg, $combos_admin_resolved, $combos_gen_ctx, $deepseek_cfg, $_SESSION['csrf_token']
 */

$__c_csrf    = (string)($_SESSION['csrf_token'] ?? '');
$__c_cfg     = is_array($combos_cfg ?? null) ? $combos_cfg : rrbbCombosDefaultConfig();
$__c_ctx     = is_array($combos_gen_ctx ?? null) ? $combos_gen_ctx : ['catalog' => [], 'variants_by_item' => [], 'sales_insights' => ['order_count' => 0, 'avg_ticket' => 0, 'top_pairs' => []], 'weekly_pizza' => null];
$__c_list    = is_array($combos_admin_resolved ?? null) ? $combos_admin_resolved : [];
$__c_ds_ok   = !empty($deepseek_cfg['is_ready']);
$__c_ds_mdl  = (string)($deepseek_cfg['model'] ?? 'deepseek-flash');
$__c_ds_mig  = (string)($deepseek_cfg['migrated_from'] ?? '');
$__c_sales   = $__c_ctx['sales_insights'] ?? [];
$__c_orders  = (int)($__c_sales['order_count'] ?? 0);
$__c_avg_tkt = (float)($__c_sales['avg_ticket'] ?? 0);
$__c_weekly  = $__c_ctx['weekly_pizza'] ?? null;
$__c_pl_ready = !empty($pizzalog_cfg['is_ready']);
$__c_pl_map   = is_array($pizzalog_combo_map ?? null) ? $pizzalog_combo_map : [];

$__c_categories_js = array_values(array_map(static fn(array $c): array => [
    'id'    => (int)$c['id'],
    'name'  => (string)$c['name'],
    'role'  => (string)$c['role'],
    'count' => (int)$c['count'],
], $__c_ctx['categories'] ?? []));

$__c_catalog_js = array_map(static function (array $it) use ($__c_ctx): array {
    $iid  = (int)$it['id'];
    $vars = [];
    foreach ($__c_ctx['variants_by_item'][$iid] ?? [] as $v) {
        $vars[] = [
            'id'    => (int)$v['id'],
            'name'  => (string)$v['name'],
            'price' => round((float)$v['price'], 2),
        ];
    }
    return [
        'id'              => $iid,
        'name'            => (string)$it['name'],
        'category_id'     => (int)($it['category_id'] ?? 0),
        'category_name'   => (string)$it['category_name'],
        'cat_role'        => (string)$it['cat_role'],
        'price'           => round((float)$it['price'], 2),
        'is_weekly_pizza' => !empty($it['is_weekly_pizza']),
        'variants'        => $vars,
    ];
}, $__c_ctx['catalog'] ?? []);

$__c_existing_js = [];
foreach ($__c_list as $__row) {
    $__c_existing_js[(int)$__row['id']] = [
        'id'                  => (int)$__row['id'],
        'name'                => (string)$__row['name'],
        'description'         => (string)$__row['description'],
        'badge_text'          => (string)$__row['badge_text'],
        'discount_percent'    => (float)$__row['discount_percent'],
        'image_url'           => (string)$__row['image_url'],
        'is_active'           => !empty($__row['is_active']),
        'auto_sync_weekly'    => !empty($__row['auto_sync_weekly']),
        'show_in_cart_upsell' => !empty($__row['show_in_cart_upsell']),
        'source'              => (string)$__row['source'],
        'ai_reason'           => (string)$__row['ai_reason'],
        'raw_items'           => $__row['raw_items'],
    ];
}

$__fmt_combo_ars = static function ($amount): string {
    $n = round((float)$amount, 2);
    return (floor($n) == $n)
        ? number_format($n, 0, ',', '.')
        : number_format($n, 2, ',', '.');
};
?>
<style>
.cb-wrap { max-width: 1120px; margin: 0 auto; }
.cb-header {
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
    gap: 12px; margin-bottom: 18px; padding-bottom: 14px; border-bottom: 2px solid var(--ocre);
}
.cb-header h2 { margin: 0 !important; text-align: left !important; font-size: 2.1rem !important; text-shadow: none !important; }
.cb-sub { font-size: 13.5px; color: #6b5340; margin: 4px 0 0; line-height: 1.45; }
.cb-card {
    background: #fff; border: 2px solid var(--ocre); border-radius: 10px;
    padding: 18px 20px; margin-bottom: 16px; box-shadow: 0 3px 10px rgba(43,26,10,.05);
}
.cb-card h3 {
    margin: 0 0 8px; font-family: var(--font-display); font-size: 1.38rem;
    font-weight: normal; color: var(--marron); letter-spacing: .01em;
}
.cb-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
.cb-grid-3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 12px; }
.cb-field { display: flex; flex-direction: column; gap: 5px; margin-bottom: 10px; }
.cb-field label { font-size: 13px; font-weight: 700; color: var(--marron); }
.cb-field input[type="text"],
.cb-field input[type="number"],
.cb-field input[type="url"],
.cb-field select,
.cb-field textarea {
    width: 100%; max-width: 100%; padding: 8px 10px;
    border: 1.5px solid var(--ocre-d); border-radius: 6px;
    font-family: var(--font-body); font-size: 14px; background: var(--blanco); color: var(--marron);
    box-sizing: border-box;
}
.cb-field input:focus-visible,
.cb-field select:focus-visible,
.cb-field textarea:focus-visible,
.cb-btn:focus-visible {
    outline: 3px solid var(--azul-elec); outline-offset: 2px;
}
.cb-fieldset { border: 1px dashed var(--ocre); border-radius: 8px; padding: 10px 14px; margin: 8px 0 12px; }
.cb-fieldset legend { font-size: 12.5px; font-weight: 700; color: #6b5340; padding: 0 6px; }
.cb-check { display: flex; align-items: flex-start; gap: 8px; margin: 6px 0; font-size: 13.5px; color: var(--marron); cursor: pointer; }
.cb-check input[type="checkbox"] { width: 17px; height: 17px; margin-top: 2px; accent-color: var(--rojo); cursor: pointer; }
.cb-hint { font-size: 12.5px; color: #6b5340; margin: 0 0 10px; line-height: 1.45; }
.cb-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    background: var(--rojo); color: #fff; border: 2px solid var(--rojo-d); border-radius: 6px;
    padding: 9px 16px; min-height: 40px; font-family: var(--font-body); font-size: 13.5px;
    font-weight: 700; cursor: pointer; box-shadow: 2px 2px 0 rgba(0,0,0,.14);
}
.cb-btn:hover { background: var(--rojo-d); }
.cb-btn:disabled { opacity: .6; cursor: wait; }
.cb-btn--blue { background: var(--azul-elec); border-color: #124ea3; }
.cb-btn--blue:hover { background: #124ea3; }
.cb-btn--green { background: #15803d; border-color: #166534; }
.cb-btn--green:hover { background: #166534; }
.cb-btn--muted { background: var(--crema); color: var(--marron); border-color: var(--ocre-d); box-shadow: none; }
.cb-btn--muted:hover { background: var(--amarillo); }
.cb-btn--danger { background: #fee2e2; color: #991b1b; border-color: #fca5a5; box-shadow: none; }
.cb-btn--danger:hover { background: #fecaca; }
.cb-btn--sm { min-height: 32px; padding: 5px 10px; font-size: 12.5px; }
.cb-status-strip { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
.cb-pill {
    display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px;
    border-radius: 999px; font-size: 12px; font-weight: 700; border: 1px solid var(--ocre);
    background: var(--crema); color: var(--marron);
}
.cb-pill--ok { background: #dcfce7; border-color: #86efac; color: #166534; }
.cb-pill--warn { background: #fef3c7; border-color: #fcd34d; color: #92400e; }
.cb-pill--err { background: #fee2e2; border-color: #fca5a5; color: #991b1b; }
.cb-pill--ai { background: #dbeafe; border-color: #93c5fd; color: #1e40af; }
.cb-proposals-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); gap: 12px; margin-top: 12px; }
.cb-proposal-card {
    border: 1.5px solid #93c5fd; border-radius: 10px; background: #f8fbff;
    padding: 13px 14px; display: flex; flex-direction: column; gap: 8px;
}
.cb-proposal-card.is-saved { border-color: #86efac; background: #f0fdf4; }
.cb-items-list-summary { font-size: 12.5px; color: #4b3a2c; background: rgba(255,255,255,.85); border: 1px solid var(--ocre); border-radius: 6px; padding: 6px 8px; }
.cb-price-preview {
    display: flex; flex-wrap: wrap; align-items: baseline; gap: 8px;
    background: #fffbeb; border: 1.5px solid #fcd34d; border-radius: 8px; padding: 10px 12px; margin: 10px 0;
}
.cb-price-preview .cb-old { color: #78716c; text-decoration: line-through; font-size: 14px; }
.cb-price-preview .cb-new { color: var(--rojo); font-size: 20px; font-weight: 800; }
.cb-price-preview .cb-save { background: #dcfce7; color: #166534; font-size: 12px; font-weight: 700; padding: 2px 8px; border-radius: 999px; }
.cb-slot-row {
    display: grid; grid-template-columns: 2fr 1.2fr 78px auto auto; gap: 8px;
    align-items: center; padding: 8px; border: 1px solid var(--ocre); border-radius: 7px;
    background: var(--blanco); margin-bottom: 8px;
}
.cb-slot-row select, .cb-slot-row input { width: 100%; padding: 6px 8px; font-size: 13px; }
.cb-slot-label { grid-column: 1 / 3; border: 1.5px solid #93c5fd !important; background: #f8fbff !important; border-radius: 6px; }
.cb-slot-filter-btn { grid-column: 3 / -1; justify-self: start; }
.cb-saved-list { display: flex; flex-direction: column; gap: 10px; }
.cb-saved-item {
    display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px;
    border: 1.5px solid var(--ocre); border-radius: 9px; padding: 12px 14px; background: var(--blanco);
}
.cb-saved-item.is-unavailable { border-color: #f59e0b; background: #fffbeb; }
.cb-saved-main { flex: 1 1 320px; min-width: 0; }
.cb-saved-title { font-weight: 800; font-size: 15px; color: var(--marron); margin: 0 0 4px; display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.cb-saved-actions { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.cb-live-msg { font-size: 13px; font-weight: 600; min-height: 18px; margin-top: 8px; }
@media (max-width: 720px) {
    .cb-slot-row { grid-template-columns: 1fr 1fr; }
}
</style>

<div class="cb-wrap">
    <div class="cb-header">
        <div>
            <h2>🎁 Combos de la Carta</h2>
            <p class="cb-sub">Creá combos con descuento automático, sugerencias en el carrito, rotación con la Pizza de la Semana y asistencia de DeepSeek IA.</p>
        </div>
        <a href="carta/#cat-combos" target="_blank" rel="noopener" class="cb-btn cb-btn--blue cb-btn--sm">Ver sección Combos en Carta ↗</a>
    </div>

    <!-- 1. Configuración global -->
    <section class="cb-card" aria-labelledby="cb-cfg-heading">
        <h3 id="cb-cfg-heading">1. Reglas de descuentos y automatización</h3>
        <form method="POST" action="editor.php?tab=combos">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__c_csrf, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="action" value="combos_save_settings">
            <input type="hidden" name="active_tab" value="combos">

            <div class="cb-grid-2">
                <div class="cb-field">
                    <label for="cb-cfg-title">Título de la sección en Carta</label>
                    <input type="text" id="cb-cfg-title" name="section_title" maxlength="80" value="<?php echo htmlspecialchars((string)$__c_cfg['section_title'], ENT_QUOTES, 'UTF-8'); ?>" required>
                </div>
                <div class="cb-field">
                    <label for="cb-cfg-sub">Subtítulo (opcional)</label>
                    <input type="text" id="cb-cfg-sub" name="section_subtitle" maxlength="180" value="<?php echo htmlspecialchars((string)$__c_cfg['section_subtitle'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
            </div>

            <div class="cb-grid-3">
                <div class="cb-field">
                    <label for="cb-cfg-def-pct">% descuento por defecto</label>
                    <input type="number" id="cb-cfg-def-pct" name="default_discount_percent" min="0" max="70" step="0.5" value="<?php echo htmlspecialchars((string)$__c_cfg['default_discount_percent'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="cb-field">
                    <label for="cb-cfg-max-pct">% descuento máximo permitido</label>
                    <input type="number" id="cb-cfg-max-pct" name="max_discount_percent" min="5" max="70" step="0.5" value="<?php echo htmlspecialchars((string)$__c_cfg['max_discount_percent'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="cb-field">
                    <label for="cb-cfg-round">Redondeo de precio final</label>
                    <select id="cb-cfg-round" name="price_rounding_step">
                        <?php foreach ([0 => 'Sin redondeo (exacto)', 50 => 'Múltiplo de $50', 100 => 'Múltiplo de $100', 500 => 'Múltiplo de $500'] as $__rVal => $__rLbl): ?>
                            <option value="<?php echo (int)$__rVal; ?>" <?php echo ((int)$__c_cfg['price_rounding_step'] === $__rVal) ? 'selected' : ''; ?>><?php echo htmlspecialchars($__rLbl, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <fieldset class="cb-fieldset">
                <legend>Comportamiento automático en la Carta</legend>
                <label class="cb-check">
                    <input type="checkbox" name="enabled" value="1" <?php echo !empty($__c_cfg['enabled']) ? 'checked' : ''; ?>>
                    <span>Mostrar la sección <strong>Combos</strong> arriba en la Carta</span>
                </label>
                <label class="cb-check">
                    <input type="checkbox" name="show_cart_suggestions" value="1" <?php echo !empty($__c_cfg['show_cart_suggestions']) ? 'checked' : ''; ?>>
                    <span>Mostrar sugerencias de combos (y cambio en 1 toque para ahorrar) dentro del carrito</span>
                </label>
                <label class="cb-check">
                    <input type="checkbox" name="auto_rotate_weekly" value="1" <?php echo !empty($__c_cfg['auto_rotate_weekly']) ? 'checked' : ''; ?>>
                    <span>Actualizar automáticamente los combos marcados con <strong>Pizza de la Semana</strong> cuando cambie la destacada</span>
                </label>
                <label class="cb-check">
                    <input type="checkbox" name="auto_hide_unavailable" value="1" <?php echo !empty($__c_cfg['auto_hide_unavailable']) ? 'checked' : ''; ?>>
                    <span>Pausar/ocultar automáticamente un combo si alguno de sus productos se oculta o queda fuera de horario</span>
                </label>
            </fieldset>

            <button type="submit" class="cb-btn">Guardar configuración de combos</button>
        </form>
    </section>

    <!-- 2. Creador automático con DeepSeek IA -->
    <section class="cb-card" aria-labelledby="cb-ai-heading">
        <h3 id="cb-ai-heading">2. Creador automático (Datos de ventas + DeepSeek IA)</h3>
        <div class="cb-status-strip">
            <?php if ($__c_ds_ok): ?>
                <span class="cb-pill cb-pill--ok">✓ DeepSeek conectado (<?php echo htmlspecialchars($__c_ds_mdl, ENT_QUOTES, 'UTF-8'); ?><?php echo $__c_ds_mig !== '' ? ' · migrado de ' . htmlspecialchars($__c_ds_mig, ENT_QUOTES, 'UTF-8') : ''; ?>)</span>
            <?php else: ?>
                <span class="cb-pill cb-pill--warn">⚠ DeepSeek sin API key en config.php (usará generador local inteligente) · <a href="editor.php?tab=ajustes" style="color:inherit;text-decoration:underline;">Configurar</a></span>
            <?php endif; ?>
            <span class="cb-pill">📊 Pedidos Carta (90d): <?php echo $__c_orders; ?></span>
            <?php if ($__c_avg_tkt > 0): ?>
                <span class="cb-pill">🎫 Ticket promedio: $<?php echo $__fmt_combo_ars($__c_avg_tkt); ?></span>
            <?php endif; ?>
            <span class="cb-pill"><?php echo $__c_weekly ? ('★ Pizza semanal detectada: ' . htmlspecialchars((string)$__c_weekly['name'], ENT_QUOTES, 'UTF-8')) : 'Sin Pizza de la Semana marcada'; ?></span>
        </div>

        <p class="cb-hint">
            Genera propuestas usando tus productos visibles reales<?php echo $__c_orders > 0 ? ' y las combinaciones que más se piden' : ''; ?>. Podés ajustar nombre, descripción y % de descuento antes de publicarlas.
        </p>

        <div class="cb-grid-3">
            <div class="cb-field">
                <label for="cb-ai-goal">Objetivo comercial</label>
                <select id="cb-ai-goal">
                    <option value="mixto">Mixto (equilibrado)</option>
                    <option value="ticket">Subir ticket promedio</option>
                    <option value="pareja_amigos">Pareja / Noche de amigos</option>
                    <option value="semanal">Potenciar Pizza de la Semana</option>
                    <option value="rotacion">Empujar productos de baja rotación</option>
                </select>
            </div>
            <div class="cb-field">
                <label for="cb-ai-count">Cantidad de propuestas</label>
                <select id="cb-ai-count">
                    <option value="2">2 combos</option>
                    <option value="3">3 combos</option>
                    <option value="4" selected>4 combos</option>
                    <option value="5">5 combos</option>
                    <option value="6">6 combos</option>
                </select>
            </div>
            <div class="cb-field">
                <label for="cb-ai-pct">% de descuento sugerido</label>
                <input type="number" id="cb-ai-pct" min="0" max="<?php echo htmlspecialchars((string)$__c_cfg['max_discount_percent'], ENT_QUOTES, 'UTF-8'); ?>" step="0.5" value="<?php echo htmlspecialchars((string)$__c_cfg['default_discount_percent'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
        </div>

        <div class="cb-field">
            <label for="cb-ai-prompt">Indicación opcional para la IA</label>
            <input type="text" id="cb-ai-prompt" maxlength="280" placeholder="Ej.: armá combos con pizza + 2 cervezas a elección para compartir">
        </div>

        <label class="cb-check" style="margin-bottom:12px;">
            <input type="checkbox" id="cb-ai-use-deepseek" <?php echo $__c_ds_ok ? 'checked' : ''; ?>>
            <span>Usar API de DeepSeek para redactar y elegir las mejores combinaciones (si falla, cae al generador local)</span>
        </label>

        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
            <button type="button" class="cb-btn cb-btn--blue" id="cb-ai-gen-btn">✨ Generar propuestas automáticas</button>
            <span id="cb-ai-status" class="cb-live-msg" role="status" aria-live="polite" style="margin:0;"></span>
        </div>

        <div id="cb-proposals-box" class="cb-proposals-grid" aria-live="polite"></div>
    </section>

    <!-- 3. Crear / Editar combo manualmente -->
    <section class="cb-card" aria-labelledby="cb-form-heading">
        <h3 id="cb-form-heading">3. Crear o editar combo</h3>
        <form id="cb-manual-form" method="POST" action="editor.php?tab=combos">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__c_csrf, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="action" value="combos_save">
            <input type="hidden" name="active_tab" value="combos">
            <input type="hidden" name="id" id="cb-f-id" value="0">
            <input type="hidden" name="source" id="cb-f-source" value="manual">
            <input type="hidden" name="ai_reason" id="cb-f-ai-reason" value="">
            <input type="hidden" name="items_json" id="cb-f-items-json" value="[]">

            <div class="cb-grid-3">
                <div class="cb-field" style="grid-column: span 2;">
                    <label for="cb-f-name">Nombre del combo</label>
                    <input type="text" id="cb-f-name" name="name" maxlength="160" required placeholder="Ej.: Combo Pareja Arrabbiata">
                </div>
                <div class="cb-field">
                    <label for="cb-f-badge">Etiqueta corta (opcional)</label>
                    <input type="text" id="cb-f-badge" name="badge_text" maxlength="60" placeholder="Ej.: Más pedido">
                </div>
            </div>

            <div class="cb-field">
                <label for="cb-f-desc">Descripción (opcional)</label>
                <textarea id="cb-f-desc" name="description" rows="2" maxlength="600" placeholder="Ej.: Ideal para 2 personas. Incluye nuestra pizza clásica + 2 bebidas frías."></textarea>
            </div>

            <div class="cb-grid-2">
                <div class="cb-field">
                    <label for="cb-f-pct">% de descuento (0 a <?php echo htmlspecialchars((string)$__c_cfg['max_discount_percent'], ENT_QUOTES, 'UTF-8'); ?>%)</label>
                    <input type="number" id="cb-f-pct" name="discount_percent" min="0" max="<?php echo htmlspecialchars((string)$__c_cfg['max_discount_percent'], ENT_QUOTES, 'UTF-8'); ?>" step="0.5" value="<?php echo htmlspecialchars((string)$__c_cfg['default_discount_percent'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="cb-field">
                    <label for="cb-f-img">URL de imagen propia (opcional — si la dejás vacía arma collage con los productos)</label>
                    <input type="text" id="cb-f-img" name="image_url" maxlength="500" placeholder="/Uploads/combo.webp o https://...">
                </div>
            </div>

            <fieldset class="cb-fieldset">
                <legend>Productos incluidos en el combo (mínimo 2 unidades en total)</legend>
                <div id="cb-slots-wrap"></div>
                <button type="button" class="cb-btn cb-btn--muted cb-btn--sm" id="cb-add-slot-btn">+ Agregar otro producto</button>
            </fieldset>

            <div class="cb-price-preview" id="cb-price-preview" role="status" aria-live="polite">
                <span>Precio lista: <strong class="cb-old" id="cb-prev-old">$0</strong></span>
                <span>Precio combo: <strong class="cb-new" id="cb-prev-new">$0</strong></span>
                <span class="cb-save" id="cb-prev-save">Ahorro: $0 (0% OFF)</span>
            </div>

            <div style="display:flex;flex-wrap:wrap;gap:14px;margin:10px 0 14px;">
                <label class="cb-check">
                    <input type="checkbox" id="cb-f-active" name="is_active" value="1" checked>
                    <span>Publicado en la Carta</span>
                </label>
                <label class="cb-check">
                    <input type="checkbox" id="cb-f-upsell" name="show_in_cart_upsell" value="1" checked>
                    <span>Sugerir en el carrito</span>
                </label>
                <label class="cb-check">
                    <input type="checkbox" id="cb-f-sync-weekly" name="auto_sync_weekly" value="1">
                    <span>Sincronizar slot semanal automáticamente</span>
                </label>
            </div>

            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                <button type="submit" class="cb-btn cb-btn--green" id="cb-f-submit-btn">Guardar combo</button>
                <button type="button" class="cb-btn cb-btn--muted" id="cb-f-reset-btn">Limpiar / Nuevo combo</button>
                <span id="cb-f-err" style="color:#b91c1c;font-size:13px;font-weight:700;" role="alert"></span>
            </div>
        </form>
    </section>

    <!-- 4. Combos guardados -->
    <section class="cb-card" aria-labelledby="cb-saved-heading">
        <?php
        $__c_pl_linked_cnt = 0;
        foreach ($__c_list as $__tmpC) {
            if (isset($__c_pl_map[(string)(int)$__tmpC['id']])) {
                $__c_pl_linked_cnt++;
            }
        }
        ?>
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:10px;">
            <h3 id="cb-saved-heading" style="margin:0;">4. Combos guardados (<?php echo count($__c_list); ?>)</h3>
            <?php if ($__c_pl_ready): ?>
                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;">
                    <span class="cb-pill cb-pill--ok">🍕 Pizzalog sync activo · <?php echo $__c_pl_linked_cnt; ?>/<?php echo count($__c_list); ?> vinculados</span>
                    <form method="POST" action="editor.php?tab=combos" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__c_csrf, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="action" value="combos_sync_pizzalog">
                        <input type="hidden" name="active_tab" value="combos">
                        <button type="submit" class="cb-btn cb-btn--blue cb-btn--sm">🔄 Sincronizar combos en Pizzalog</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
        <?php if (empty($__c_list)): ?>
            <p class="cb-hint">Todavía no creaste combos. Probá el <strong>Creador automático</strong> arriba o armá uno manualmente.</p>
        <?php else: ?>
            <div class="cb-saved-list">
                <?php foreach ($__c_list as $__idx => $__c):
                    $__cid    = (int)$__c['id'];
                    $__active = !empty($__c['is_active']);
                    $__avail  = !empty($__c['available']);
                    $__reasons = is_array($__c['unavailable_reasons'] ?? null) ? $__c['unavailable_reasons'] : [];
                    $__eff_pl_avail = !empty($__c_cfg['enabled']) && $__active && ($__avail || empty($__c_cfg['auto_hide_unavailable'])) && (float)($__c['combo_price'] ?? 0) > 0;
                    $__pl_linked_here = isset($__c_pl_map[(string)$__cid]);
                ?>
                <article class="cb-saved-item<?php echo ($__active && !$__avail) ? ' is-unavailable' : ''; ?>">
                    <div class="cb-saved-main">
                        <div class="cb-saved-title">
                            <span><?php echo htmlspecialchars((string)$__c['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php if ($__active && $__avail): ?>
                                <span class="cb-pill cb-pill--ok">Publicado</span>
                            <?php elseif ($__active && !$__avail): ?>
                                <span class="cb-pill cb-pill--warn">⚠ Oculto automáticamente</span>
                            <?php else: ?>
                                <span class="cb-pill">Borrador</span>
                            <?php endif; ?>
                            <?php if ($__c_pl_ready): ?>
                                <?php if (!$__pl_linked_here): ?>
                                    <span class="cb-pill">🍕 Sin sincronizar</span>
                                <?php elseif ($__eff_pl_avail): ?>
                                    <span class="cb-pill cb-pill--ok">🍕 Pizzalog: Disponible</span>
                                <?php else: ?>
                                    <span class="cb-pill cb-pill--warn">🍕 Pizzalog: No disponible</span>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ((int)$__c['effective_discount_percent'] > 0): ?>
                                <span class="cb-pill cb-pill--err">-<?php echo (int)$__c['effective_discount_percent']; ?>% OFF</span>
                            <?php endif; ?>
                            <?php if (!empty($__c['auto_sync_weekly'])): ?>
                                <span class="cb-pill cb-pill--ai">★ Auto-semanal</span>
                            <?php endif; ?>
                            <?php if (($__c['source'] ?? '') === 'deepseek'): ?>
                                <span class="cb-pill cb-pill--ai">IA DeepSeek</span>
                            <?php elseif (($__c['source'] ?? '') === 'heuristico'): ?>
                                <span class="cb-pill">Auto</span>
                            <?php endif; ?>
                        </div>
                        <div style="font-size:13px;color:#4b3a2c;margin-bottom:4px;">
                            <?php echo htmlspecialchars((string)$__c['items_summary'], ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <div style="font-size:13.5px;">
                            <?php if ($__c['savings'] > 0): ?>
                                <del style="color:#78716c;">$<?php echo $__fmt_combo_ars($__c['original_price']); ?></del>
                            <?php endif; ?>
                            <strong style="color:var(--rojo);margin-left:4px;">$<?php echo $__fmt_combo_ars($__c['combo_price']); ?></strong>
                            <?php if ($__c['savings'] > 0): ?>
                                <span style="color:#166534;font-weight:700;font-size:12.5px;margin-left:6px;">(ahorro $<?php echo $__fmt_combo_ars($__c['savings']); ?>)</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($__reasons)): ?>
                            <div style="font-size:12px;color:#92400e;margin-top:4px;font-weight:600;">
                                Motivo: <?php echo htmlspecialchars(implode(' · ', $__reasons), ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="cb-saved-actions">
                        <form method="POST" action="editor.php?tab=combos" style="display:inline;">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__c_csrf, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="action" value="combos_toggle">
                            <input type="hidden" name="active_tab" value="combos">
                            <input type="hidden" name="id" value="<?php echo $__cid; ?>">
                            <input type="hidden" name="is_active" value="<?php echo $__active ? '0' : '1'; ?>">
                            <button type="submit" class="cb-btn cb-btn--sm <?php echo $__active ? 'cb-btn--muted' : 'cb-btn--green'; ?>">
                                <?php echo $__active ? 'Pausar' : 'Publicar'; ?>
                            </button>
                        </form>
                        <button type="button" class="cb-btn cb-btn--sm cb-btn--blue" data-edit-combo="<?php echo $__cid; ?>">Editar</button>
                        <?php if ($__idx > 0): ?>
                            <form method="POST" action="editor.php?tab=combos" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__c_csrf, ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="hidden" name="action" value="combos_reorder">
                                <input type="hidden" name="active_tab" value="combos">
                                <input type="hidden" name="id" value="<?php echo $__cid; ?>">
                                <input type="hidden" name="dir" value="up">
                                <button type="submit" class="cb-btn cb-btn--sm cb-btn--muted" aria-label="Subir <?php echo htmlspecialchars((string)$__c['name'], ENT_QUOTES, 'UTF-8'); ?>">↑</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($__idx < count($__c_list) - 1): ?>
                            <form method="POST" action="editor.php?tab=combos" style="display:inline;">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__c_csrf, ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="hidden" name="action" value="combos_reorder">
                                <input type="hidden" name="active_tab" value="combos">
                                <input type="hidden" name="id" value="<?php echo $__cid; ?>">
                                <input type="hidden" name="dir" value="down">
                                <button type="submit" class="cb-btn cb-btn--sm cb-btn--muted" aria-label="Bajar <?php echo htmlspecialchars((string)$__c['name'], ENT_QUOTES, 'UTF-8'); ?>">↓</button>
                            </form>
                        <?php endif; ?>
                        <form method="POST" action="editor.php?tab=combos" style="display:inline;" onsubmit="return confirm('¿Eliminar este combo?');">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__c_csrf, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="action" value="combos_delete">
                            <input type="hidden" name="active_tab" value="combos">
                            <input type="hidden" name="id" value="<?php echo $__cid; ?>">
                            <button type="submit" class="cb-btn cb-btn--sm cb-btn--danger" aria-label="Eliminar <?php echo htmlspecialchars((string)$__c['name'], ENT_QUOTES, 'UTF-8'); ?>">Eliminar</button>
                        </form>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<script>
(function () {
    const CSRF = <?php echo json_encode($__c_csrf, JSON_UNESCAPED_UNICODE); ?>;
    const CATALOG = <?php echo json_encode($__c_catalog_js, JSON_UNESCAPED_UNICODE); ?> || [];
    const CATEGORIES = <?php echo json_encode($__c_categories_js, JSON_UNESCAPED_UNICODE); ?> || [];
    const EXISTING = <?php echo json_encode($__c_existing_js, JSON_UNESCAPED_UNICODE); ?> || {};
    const ROUND_STEP = <?php echo (int)$__c_cfg['price_rounding_step']; ?>;
    const MAX_PCT = <?php echo json_encode((float)$__c_cfg['max_discount_percent']); ?>;
    const DEF_PCT = <?php echo json_encode((float)$__c_cfg['default_discount_percent']); ?>;

    const catalogById = {};
    CATALOG.forEach(it => { catalogById[String(it.id)] = it; });
    const catsById = {};
    CATEGORIES.forEach(c => { catsById[String(c.id)] = c; });

    function esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function fmtArs(n) {
        const v = Math.round((Number(n) || 0) * 100) / 100;
        const digits = Number.isInteger(v) ? 0 : 2;
        return v.toLocaleString('es-AR', { minimumFractionDigits: digits, maximumFractionDigits: digits });
    }

    function calcPricing(orig, pctRaw) {
        const o = Math.max(0, Math.round((Number(orig) || 0) * 100) / 100);
        const pct = Math.max(0, Math.min(MAX_PCT, Number(pctRaw) || 0));
        if (o <= 0) return { orig: 0, final: 0, savings: 0, effPct: 0, pct };
        const raw = Math.round(o * (1 - pct / 100) * 100) / 100;
        let final = raw;
        if (pct > 0 && ROUND_STEP > 0 && o > ROUND_STEP) {
            let rounded = Math.round(raw / ROUND_STEP) * ROUND_STEP;
            if (rounded >= o) {
                const floored = Math.floor(raw / ROUND_STEP) * ROUND_STEP;
                rounded = (floored > 0 && floored < o) ? floored : raw;
            }
            final = Math.max(1, rounded);
        }
        if (final > o) final = o;
        const savings = Math.max(0, Math.round((o - final) * 100) / 100);
        const effPct = (o > 0 && savings > 0) ? Math.round((savings / o) * 100) : 0;
        return { orig: o, final, savings, effPct, pct };
    }

    const slotsWrap = document.getElementById('cb-slots-wrap');
    const pctInput = document.getElementById('cb-f-pct');
    const prevOld = document.getElementById('cb-prev-old');
    const prevNew = document.getElementById('cb-prev-new');
    const prevSave = document.getElementById('cb-prev-save');

    function populateVariantSelect(varSel, itemId, selectedVarId, isAnyVariant) {
        const item = catalogById[String(itemId)];
        varSel.innerHTML = '';
        if (!item || !Array.isArray(item.variants) || !item.variants.length) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = 'Precio único';
            varSel.appendChild(opt);
            varSel.disabled = true;
            return;
        }
        varSel.disabled = false;
        if (item.variants.length >= 2) {
            const anyOpt = document.createElement('option');
            anyOpt.value = 'ANY';
            anyOpt.textContent = '✨ A elección del cliente (cualquier variante)';
            if (isAnyVariant) anyOpt.selected = true;
            varSel.appendChild(anyOpt);
        }
        item.variants.forEach((v, idx) => {
            const opt = document.createElement('option');
            opt.value = String(v.id);
            opt.textContent = v.name + ' ($' + fmtArs(v.price) + ')';
            if (!isAnyVariant && selectedVarId && String(v.id) === String(selectedVarId)) {
                opt.selected = true;
            } else if (!isAnyVariant && !selectedVarId && idx === 0 && item.variants.length < 2) {
                opt.selected = true;
            }
            varSel.appendChild(opt);
        });
    }

    function buildAllowedFilterPanel(panelEl, toggleBtn, catId, preAllowedIds) {
        panelEl.innerHTML = '';
        const itemsInCat = CATALOG.filter(it => Number(it.category_id) === Number(catId));
        if (!itemsInCat.length) {
            toggleBtn.style.display = 'none';
            return;
        }
        toggleBtn.style.display = '';
        const hasSubset = Array.isArray(preAllowedIds) && preAllowedIds.length > 0;
        const allowedSet = new Set(hasSubset ? preAllowedIds.map(Number) : []);

        const updateBtnLabel = () => {
            const checked = panelEl.querySelectorAll('input[type="checkbox"]:checked').length;
            toggleBtn.textContent = checked === itemsInCat.length
                ? 'Filtrar (' + checked + '/' + itemsInCat.length + ' todas)'
                : 'Filtrar (' + checked + '/' + itemsInCat.length + ')';
        };

        itemsInCat.forEach(it => {
            const lbl = document.createElement('label');
            lbl.style.cssText = 'display:inline-flex;align-items:center;gap:5px;font-size:12px;margin:2px 8px 2px 0;cursor:pointer;';
            const chk = document.createElement('input');
            chk.type = 'checkbox';
            chk.value = String(it.id);
            chk.checked = !hasSubset || allowedSet.has(Number(it.id));
            chk.addEventListener('change', () => {
                updateBtnLabel();
                refreshManualPreview();
            });
            lbl.appendChild(chk);
            lbl.appendChild(document.createTextNode(it.name + ' ($' + fmtArs(it.price) + ')'));
            panelEl.appendChild(lbl);
        });
        updateBtnLabel();
    }

    function addSlotRow(data) {
        const isCatInit = Boolean(data && data.role === 'category_choice' && Number(data.category_id) > 0);
        const isAnyInit = Boolean(data && data.role === 'any_variant');

        const row = document.createElement('div');
        row.className = 'cb-slot-row';
        row.style.flexWrap = 'wrap';

        const itemSel = document.createElement('select');
        itemSel.setAttribute('aria-label', 'Producto o categoría del combo');
        const ph = document.createElement('option');
        ph.value = '';
        ph.textContent = 'Elegir producto o categoría...';
        itemSel.appendChild(ph);

        if (CATEGORIES.length) {
            const grpCats = document.createElement('optgroup');
            grpCats.label = '📂 Categoría a elección del cliente';
            CATEGORIES.forEach(c => {
                const opt = document.createElement('option');
                opt.value = 'cat:' + c.id;
                opt.textContent = c.name + ' a elección (' + c.count + ' opc.)';
                if (isCatInit && Number(data.category_id) === Number(c.id)) opt.selected = true;
                grpCats.appendChild(opt);
            });
            itemSel.appendChild(grpCats);
        }

        const grpItems = document.createElement('optgroup');
        grpItems.label = '🍕 Productos específicos';
        CATALOG.forEach(it => {
            const opt = document.createElement('option');
            opt.value = String(it.id);
            const mvTag = (Array.isArray(it.variants) && it.variants.length >= 2) ? ' · ' + it.variants.length + ' var.' : '';
            opt.textContent = (it.is_weekly_pizza ? '★ ' : '') + it.name + ' · ' + it.category_name + ' ($' + fmtArs(it.price) + mvTag + ')';
            if (!isCatInit && data && String(data.item_id) === String(it.id)) opt.selected = true;
            grpItems.appendChild(opt);
        });
        itemSel.appendChild(grpItems);

        const varSel = document.createElement('select');
        varSel.setAttribute('aria-label', 'Variante');
        populateVariantSelect(varSel, isCatInit ? '' : (data ? data.item_id : ''), data ? data.variant_id : '', isAnyInit);

        const labelInp = document.createElement('input');
        labelInp.type = 'text';
        labelInp.className = 'cb-slot-label';
        labelInp.maxLength = 80;
        labelInp.placeholder = 'Etiqueta (ej. Cerveza a elección)';
        labelInp.value = (data && data.label) ? String(data.label) : '';
        labelInp.setAttribute('aria-label', 'Etiqueta visible de la elección');

        const filterBtn = document.createElement('button');
        filterBtn.type = 'button';
        filterBtn.className = 'cb-btn cb-btn--sm cb-btn--muted cb-slot-filter-btn';
        filterBtn.textContent = 'Filtrar';

        const filterPanel = document.createElement('div');
        filterPanel.className = 'cb-slot-filter-panel';
        filterPanel.style.cssText = 'display:none;grid-column:1 / -1;background:#fffbeb;border:1px solid #fcd34d;border-radius:6px;padding:6px 8px;margin-top:4px;';

        filterBtn.addEventListener('click', () => {
            filterPanel.style.display = filterPanel.style.display === 'none' ? 'block' : 'none';
        });

        const qtyInp = document.createElement('input');
        qtyInp.type = 'number';
        qtyInp.min = '1';
        qtyInp.max = '6';
        qtyInp.value = String((data && data.qty) ? data.qty : 1);
        qtyInp.setAttribute('aria-label', 'Cantidad');

        const wkLbl = document.createElement('label');
        wkLbl.style.cssText = 'display:inline-flex;align-items:center;gap:4px;font-size:12px;color:#1e40af;white-space:nowrap;cursor:pointer;';
        const wkChk = document.createElement('input');
        wkChk.type = 'checkbox';
        wkChk.className = 'cb-slot-weekly';
        wkChk.checked = Boolean(data && data.role === 'weekly_pizza');
        wkLbl.appendChild(wkChk);
        wkLbl.appendChild(document.createTextNode('★ Semanal'));

        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'cb-btn cb-btn--sm cb-btn--danger';
        delBtn.textContent = '×';
        delBtn.setAttribute('aria-label', 'Quitar producto');
        delBtn.addEventListener('click', () => {
            row.remove();
            refreshManualPreview();
        });

        const syncSlotMode = (keepPreAllowed) => {
            const val = itemSel.value || '';
            const isCat = val.startsWith('cat:');
            if (isCat) {
                const catId = parseInt(val.slice(4), 10);
                varSel.style.display = 'none';
                varSel.disabled = true;
                wkLbl.style.display = 'none';
                wkChk.checked = false;
                labelInp.style.display = '';
                if (!labelInp.value.trim() && catsById[String(catId)]) {
                    labelInp.value = catsById[String(catId)].name + ' a elección';
                }
                buildAllowedFilterPanel(filterPanel, filterBtn, catId, keepPreAllowed ? (data ? data.allowed_item_ids : null) : null);
            } else {
                const isAny = varSel.value === 'ANY';
                varSel.style.display = '';
                filterBtn.style.display = 'none';
                filterPanel.style.display = 'none';
                filterPanel.innerHTML = '';
                labelInp.style.display = isAny ? '' : 'none';
                wkLbl.style.display = isAny ? 'none' : 'inline-flex';
                if (isAny) {
                    wkChk.checked = false;
                    const it = catalogById[String(val)];
                    if (!labelInp.value.trim() && it) {
                        labelInp.value = it.name + ' a elección';
                    }
                }
            }
        };

        itemSel.addEventListener('change', () => {
            const val = itemSel.value || '';
            if (!val.startsWith('cat:')) {
                populateVariantSelect(varSel, val, '', false);
                const it = catalogById[String(val)];
                if (it && it.is_weekly_pizza) {
                    wkChk.checked = true;
                    document.getElementById('cb-f-sync-weekly').checked = true;
                }
                labelInp.value = '';
            } else {
                const catId = parseInt(val.slice(4), 10);
                labelInp.value = catsById[String(catId)] ? (catsById[String(catId)].name + ' a elección') : '';
            }
            syncSlotMode(false);
            refreshManualPreview();
        });
        varSel.addEventListener('change', () => {
            syncSlotMode(false);
            refreshManualPreview();
        });
        qtyInp.addEventListener('input', refreshManualPreview);
        wkChk.addEventListener('change', () => {
            if (wkChk.checked) document.getElementById('cb-f-sync-weekly').checked = true;
            refreshManualPreview();
        });

        row.appendChild(itemSel);
        row.appendChild(varSel);
        row.appendChild(qtyInp);
        row.appendChild(wkLbl);
        row.appendChild(delBtn);
        row.appendChild(labelInp);
        row.appendChild(filterBtn);
        row.appendChild(filterPanel);
        syncSlotMode(true);
        slotsWrap.appendChild(row);
        refreshManualPreview();
    }

    function collectSlots() {
        const out = [];
        slotsWrap.querySelectorAll('.cb-slot-row').forEach(row => {
            const sels = row.querySelectorAll('select');
            const originVal = sels[0]?.value || '';
            const qty = Math.max(1, Math.min(6, parseInt(row.querySelector('input[type="number"]')?.value || '1', 10)));
            const label = (row.querySelector('.cb-slot-label')?.value || '').trim();

            if (originVal.startsWith('cat:')) {
                const catId = parseInt(originVal.slice(4), 10);
                if (catId <= 0) return;
                const allChecks = row.querySelectorAll('.cb-slot-filter-panel input[type="checkbox"]');
                const checkedIds = [];
                allChecks.forEach(chk => {
                    if (chk.checked) checkedIds.push(parseInt(chk.value, 10));
                });
                const slotObj = {
                    category_id: catId,
                    qty: qty,
                    role: 'category_choice'
                };
                if (label) slotObj.label = label;
                if (allChecks.length > 0 && checkedIds.length > 0 && checkedIds.length < allChecks.length) {
                    slotObj.allowed_item_ids = checkedIds;
                }
                out.push(slotObj);
                return;
            }

            const itemId = parseInt(originVal || '0', 10);
            if (itemId <= 0) return;
            const varSel = sels[1];
            if (varSel && !varSel.disabled && varSel.value === 'ANY') {
                const slotObj = { item_id: itemId, variant_id: null, qty: qty, role: 'any_variant' };
                if (label) slotObj.label = label;
                out.push(slotObj);
                return;
            }

            const varId = varSel && !varSel.disabled && varSel.value ? parseInt(varSel.value, 10) : null;
            const isWk = Boolean(row.querySelector('.cb-slot-weekly')?.checked);
            out.push({ item_id: itemId, variant_id: varId, qty: qty, role: isWk ? 'weekly_pizza' : 'fixed' });
        });
        return out;
    }

    function refreshManualPreview() {
        const slots = collectSlots();
        let minOrig = 0;
        let maxOrig = 0;
        slots.forEach(s => {
            if (s.role === 'category_choice') {
                const allowedSet = Array.isArray(s.allowed_item_ids) && s.allowed_item_ids.length
                    ? new Set(s.allowed_item_ids.map(Number))
                    : null;
                const prices = [];
                CATALOG.forEach(it => {
                    if (Number(it.category_id) !== Number(s.category_id)) return;
                    if (allowedSet && !allowedSet.has(Number(it.id))) return;
                    if (Array.isArray(it.variants) && it.variants.length) {
                        it.variants.forEach(v => { if (Number(v.price) > 0) prices.push(Number(v.price)); });
                    } else if (Number(it.price) > 0) {
                        prices.push(Number(it.price));
                    }
                });
                if (prices.length) {
                    minOrig += Math.min(...prices) * s.qty;
                    maxOrig += Math.max(...prices) * s.qty;
                }
                return;
            }
            const it = catalogById[String(s.item_id)];
            if (!it) return;
            if (s.role === 'any_variant' && Array.isArray(it.variants) && it.variants.length) {
                const vp = it.variants.map(v => Number(v.price)).filter(n => n > 0);
                if (vp.length) {
                    minOrig += Math.min(...vp) * s.qty;
                    maxOrig += Math.max(...vp) * s.qty;
                    return;
                }
            }
            let p = Number(it.price) || 0;
            if (s.variant_id && Array.isArray(it.variants)) {
                const vf = it.variants.find(v => Number(v.id) === Number(s.variant_id));
                if (vf) p = Number(vf.price) || p;
            }
            minOrig += p * s.qty;
            maxOrig += p * s.qty;
        });
        const pr = calcPricing(minOrig, pctInput ? pctInput.value : DEF_PCT);
        const varies = Math.abs(maxOrig - minOrig) > 0.01;
        if (prevOld) prevOld.textContent = (varies ? 'Desde ' : '') + '$' + fmtArs(pr.orig);
        if (prevNew) prevNew.textContent = (varies ? 'Desde ' : '') + '$' + fmtArs(pr.final);
        if (prevSave) prevSave.textContent = 'Ahorro: ' + (varies ? 'desde ' : '') + '$' + fmtArs(pr.savings) + ' (' + pr.effPct + '% OFF)';
    }

    function resetManualForm() {
        document.getElementById('cb-f-id').value = '0';
        document.getElementById('cb-f-source').value = 'manual';
        document.getElementById('cb-f-ai-reason').value = '';
        document.getElementById('cb-f-name').value = '';
        document.getElementById('cb-f-badge').value = '';
        document.getElementById('cb-f-desc').value = '';
        document.getElementById('cb-f-pct').value = String(DEF_PCT);
        document.getElementById('cb-f-img').value = '';
        document.getElementById('cb-f-active').checked = true;
        document.getElementById('cb-f-upsell').checked = true;
        document.getElementById('cb-f-sync-weekly').checked = false;
        document.getElementById('cb-f-err').textContent = '';
        slotsWrap.innerHTML = '';
        addSlotRow(null);
        addSlotRow(null);
    }

    const addSlotBtn = document.getElementById('cb-add-slot-btn');
    if (addSlotBtn) addSlotBtn.addEventListener('click', () => addSlotRow(null));
    if (pctInput) pctInput.addEventListener('input', refreshManualPreview);
    document.getElementById('cb-f-reset-btn')?.addEventListener('click', resetManualForm);

    document.getElementById('cb-manual-form')?.addEventListener('submit', function (e) {
        const errBox = document.getElementById('cb-f-err');
        const slots = collectSlots();
        const totalUnits = slots.reduce((s, x) => s + x.qty, 0);
        if (totalUnits < 2) {
            e.preventDefault();
            if (errBox) errBox.textContent = 'Elegí al menos 2 productos o unidades para armar el combo.';
            return;
        }
        if (errBox) errBox.textContent = '';
        document.getElementById('cb-f-items-json').value = JSON.stringify(slots);
    });

    document.querySelectorAll('[data-edit-combo]').forEach(btn => {
        btn.addEventListener('click', () => {
            const c = EXISTING[String(btn.dataset.editCombo)];
            if (!c) return;
            document.getElementById('cb-f-id').value = String(c.id);
            document.getElementById('cb-f-source').value = c.source || 'manual';
            document.getElementById('cb-f-ai-reason').value = c.ai_reason || '';
            document.getElementById('cb-f-name').value = c.name || '';
            document.getElementById('cb-f-badge').value = c.badge_text || '';
            document.getElementById('cb-f-desc').value = c.description || '';
            document.getElementById('cb-f-pct').value = String(c.discount_percent ?? DEF_PCT);
            document.getElementById('cb-f-img').value = c.image_url || '';
            document.getElementById('cb-f-active').checked = Boolean(c.is_active);
            document.getElementById('cb-f-upsell').checked = Boolean(c.show_in_cart_upsell);
            document.getElementById('cb-f-sync-weekly').checked = Boolean(c.auto_sync_weekly);
            slotsWrap.innerHTML = '';
            (Array.isArray(c.raw_items) ? c.raw_items : []).forEach(sl => addSlotRow(sl));
            if (!slotsWrap.children.length) { addSlotRow(null); addSlotRow(null); }
            document.getElementById('cb-manual-form').scrollIntoView({ behavior: 'smooth', block: 'start' });
            document.getElementById('cb-f-name').focus();
        });
    });

    // Inicializar 2 filas vacías
    if (slotsWrap && !slotsWrap.children.length) {
        addSlotRow(null);
        addSlotRow(null);
    }

    // ── Creador automático con DeepSeek IA ──
    const genBtn = document.getElementById('cb-ai-gen-btn');
    const aiStatus = document.getElementById('cb-ai-status');
    const propBox = document.getElementById('cb-proposals-box');

    function renderProposals(proposals, source) {
        propBox.innerHTML = '';
        proposals.forEach((p, idx) => {
            const card = document.createElement('div');
            card.className = 'cb-proposal-card';

            const tagHtml = source === 'deepseek'
                ? '<span class="cb-pill cb-pill--ai">DeepSeek IA</span>'
                : '<span class="cb-pill">Regla inteligente</span>';
            const wkTag = p.auto_sync_weekly ? '<span class="cb-pill cb-pill--ai">★ Auto-semanal</span>' : '';

            card.innerHTML = `
                <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">${tagHtml}${wkTag}</div>
                <div class="cb-field" style="margin:0;">
                    <label for="cb-p-name-${idx}">Nombre</label>
                    <input type="text" id="cb-p-name-${idx}" value="${esc(p.name)}" maxlength="160">
                </div>
                <div class="cb-field" style="margin:0;">
                    <label for="cb-p-desc-${idx}">Descripción</label>
                    <textarea id="cb-p-desc-${idx}" rows="2" maxlength="320">${esc(p.description || '')}</textarea>
                </div>
                <div class="cb-grid-2" style="gap:8px;">
                    <div class="cb-field" style="margin:0;">
                        <label for="cb-p-badge-${idx}">Etiqueta</label>
                        <input type="text" id="cb-p-badge-${idx}" value="${esc(p.badge_text || '')}" maxlength="60">
                    </div>
                    <div class="cb-field" style="margin:0;">
                        <label for="cb-p-pct-${idx}">Descuento %</label>
                        <input type="number" id="cb-p-pct-${idx}" min="0" max="${MAX_PCT}" step="0.5" value="${esc(p.discount_percent)}">
                    </div>
                </div>
                <div class="cb-items-list-summary">${esc(p.items_summary)}</div>
                ${p.ai_reason ? `<div style="font-size:12px;color:#1e3a8a;">💡 ${esc(p.ai_reason)}</div>` : ''}
                <div style="font-size:13.5px;" class="cb-p-pricing">
                    <del style="color:#78716c;">$${fmtArs(p.original_price)}</del>
                    <strong style="color:var(--rojo);margin:0 4px;" class="cb-p-final">$${fmtArs(p.combo_price)}</strong>
                    <span class="cb-pill cb-pill--ok cb-p-save">Ahorro $${fmtArs(p.savings)} (-${p.effective_discount_percent}%)</span>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:auto;">
                    <button type="button" class="cb-btn cb-btn--green cb-btn--sm" data-save-mode="1">✓ Guardar y publicar</button>
                    <button type="button" class="cb-btn cb-btn--muted cb-btn--sm" data-save-mode="0">Borrador</button>
                    <button type="button" class="cb-btn cb-btn--danger cb-btn--sm" data-discard="1">Descartar</button>
                </div>
                <div class="cb-p-msg" role="status" aria-live="polite" style="font-size:12.5px;font-weight:700;"></div>
            `;

            const pctEl = card.querySelector(`#cb-p-pct-${idx}`);
            const finalEl = card.querySelector('.cb-p-final');
            const saveEl = card.querySelector('.cb-p-save');
            pctEl.addEventListener('input', () => {
                const pr = calcPricing(p.original_price, pctEl.value);
                finalEl.textContent = '$' + fmtArs(pr.final);
                saveEl.textContent = 'Ahorro $' + fmtArs(pr.savings) + ' (-' + pr.effPct + '%)';
            });

            card.querySelector('[data-discard="1"]').addEventListener('click', () => card.remove());

            card.querySelectorAll('[data-save-mode]').forEach(saveBtn => {
                saveBtn.addEventListener('click', async () => {
                    const msgEl = card.querySelector('.cb-p-msg');
                    const active = saveBtn.dataset.saveMode === '1';
                    const fd = new FormData();
                    fd.append('csrf_token', CSRF);
                    fd.append('action', 'combos_save');
                    fd.append('ajax', '1');
                    fd.append('name', card.querySelector(`#cb-p-name-${idx}`).value.trim());
                    fd.append('description', card.querySelector(`#cb-p-desc-${idx}`).value.trim());
                    fd.append('badge_text', card.querySelector(`#cb-p-badge-${idx}`).value.trim());
                    fd.append('discount_percent', pctEl.value);
                    fd.append('items_json', JSON.stringify(p.items || []));
                    fd.append('is_active', active ? '1' : '0');
                    fd.append('auto_sync_weekly', p.auto_sync_weekly ? '1' : '0');
                    fd.append('show_in_cart_upsell', '1');
                    fd.append('source', p.source || source || 'heuristico');
                    fd.append('ai_reason', p.ai_reason || '');

                    card.querySelectorAll('button').forEach(b => { b.disabled = true; });
                    msgEl.textContent = 'Guardando...';
                    msgEl.style.color = '#1e40af';
                    try {
                        const res = await fetch('editor.php?tab=combos', { method: 'POST', body: fd, credentials: 'same-origin' });
                        const data = await res.json();
                        if (!res.ok || !data || !data.ok) {
                            throw new Error((data && data.error) || 'No se pudo guardar.');
                        }
                        card.classList.add('is-saved');
                        const plNote = (data.pizzalog_sync && data.pizzalog_sync.ok && !data.pizzalog_sync.skipped)
                            ? ' · Sincronizado en Pizzalog.'
                            : '';
                        msgEl.textContent = (active
                            ? '✓ Guardado y publicado. Recargá la pestaña para verlo en la lista.'
                            : '✓ Guardado como borrador. Recargá la pestaña para verlo en la lista.') + plNote;
                        msgEl.style.color = '#166534';
                    } catch (err) {
                        msgEl.textContent = err.message || 'Error al guardar.';
                        msgEl.style.color = '#b91c1c';
                        card.querySelectorAll('button').forEach(b => { b.disabled = false; });
                    }
                });
            });

            propBox.appendChild(card);
        });
    }

    if (genBtn) {
        genBtn.addEventListener('click', async () => {
            genBtn.disabled = true;
            aiStatus.textContent = 'Analizando productos y ventas...';
            aiStatus.style.color = '#1e40af';
            try {
                const fd = new FormData();
                fd.append('csrf_token', CSRF);
                fd.append('action', 'combos_generate_ai');
                fd.append('goal', document.getElementById('cb-ai-goal').value);
                fd.append('count', document.getElementById('cb-ai-count').value);
                fd.append('discount_percent', document.getElementById('cb-ai-pct').value);
                fd.append('custom_prompt', document.getElementById('cb-ai-prompt').value.trim());
                fd.append('use_ai', document.getElementById('cb-ai-use-deepseek').checked ? '1' : '0');

                const res = await fetch('editor.php?tab=combos', { method: 'POST', body: fd, credentials: 'same-origin' });
                const data = await res.json();
                if (!res.ok || !data || !data.ok) {
                    throw new Error((data && data.error) || 'No se pudieron generar propuestas.');
                }
                const list = Array.isArray(data.proposals) ? data.proposals : [];
                const meta = data.meta || {};
                const secs = meta.elapsed_ms ? ((Number(meta.elapsed_ms) / 1000).toFixed(1).replace('.', ',') + 's') : '';
                renderProposals(list, data.source || 'heuristico');
                if (data.warning) {
                    aiStatus.textContent = list.length + ' propuestas listas · ' + data.warning + (secs ? ' (' + secs + ')' : '');
                    aiStatus.style.color = '#92400e';
                } else {
                    const srcLabel = data.source === 'deepseek'
                        ? ('DeepSeek ' + (meta.model || 'deepseek-flash') + (meta.attempts > 1 ? ', ' + meta.attempts + ' intentos' : ''))
                        : 'generador local';
                    aiStatus.textContent = '✓ ' + list.length + ' propuestas generadas (' + srcLabel + (secs ? ' · ' + secs : '') + ').';
                    aiStatus.style.color = '#166534';
                }
            } catch (err) {
                aiStatus.textContent = err.message || 'Error al generar combos.';
                aiStatus.style.color = '#b91c1c';
            } finally {
                genBtn.disabled = false;
            }
        });
    }
})();
</script>
