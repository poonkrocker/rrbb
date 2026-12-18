<?php
/**
 * _marketing_generator.php — Interfaz del generador de publicaciones de Instagram
 *                            integrada dentro de la pestaña "Pizzas de la semana".
 *
 * Requiere en scope: $_SESSION['csrf_token'].
 */

declare(strict_types=1);

require_once __DIR__ . '/_marketing_templates.php';

$__mktManifest = rrbbMarketingGetFrontendManifest();
$__mktCssVer   = (int)(@filemtime(__DIR__ . '/assets/marketing/css/generator.css') ?: 1);
$__mktCtrlVer  = (int)(@filemtime(__DIR__ . '/assets/marketing/js/photo-controls.js') ?: 1);
$__mktRenVer   = (int)(@filemtime(__DIR__ . '/assets/marketing/js/renderer.js') ?: 1);
$__mktGenVer   = (int)(@filemtime(__DIR__ . '/assets/marketing/js/generator.js') ?: 1);
$__mktCsrf     = (string)($_SESSION['csrf_token'] ?? '');
?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="assets/marketing/css/generator.css?v=<?php echo $__mktCssVer; ?>">

<div id="mkt-modal" class="mkt-modal" aria-hidden="true" role="dialog" aria-modal="true" aria-label="Publicaciones para Instagram">
  <div class="mkt-shell">
    <header class="mkt-header">
      <div class="mkt-header-title">
        <h3 id="mkt-header-title">Publicaciones para Instagram</h3>
        <div id="mkt-header-sub" class="mkt-header-sub">Arrabbiata · Generador de piezas</div>
      </div>
      <button type="button" id="mkt-close" class="mkt-close" aria-label="Cerrar generador">✕ Cerrar</button>
    </header>

    <div class="mkt-mobile-tabs" role="tablist" aria-label="Vistas del generador">
      <button type="button" class="mkt-mobile-tab is-active" data-mkt-mtab="preview">Vista previa</button>
      <button type="button" class="mkt-mobile-tab" data-mkt-mtab="config">Diseño</button>
      <button type="button" class="mkt-mobile-tab" data-mkt-mtab="actions">Exportar</button>
    </div>

    <div class="mkt-workspace">
      <!-- A. Configuración -->
      <aside class="mkt-panel mkt-config-panel" data-mkt-panel="config">
        <details class="mkt-group" open>
          <summary>Plantilla y formato</summary>
          <div class="mkt-group-body">
            <div class="mkt-field">
              <label>Plantilla</label>
              <div class="mkt-choice-grid">
                <button type="button" class="mkt-choice-btn is-active" data-mkt-template="hero">Protagonista<small>Foto plena</small></button>
                <button type="button" class="mkt-choice-btn" data-mkt-template="editorial">Editorial<small>Banda inf.</small></button>
                <button type="button" class="mkt-choice-btn" data-mkt-template="ingredients">Ingredientes<small>Chips</small></button>
              </div>
            </div>
            <div class="mkt-field">
              <label>Formato</label>
              <div class="mkt-choice-grid">
                <button type="button" class="mkt-choice-btn is-active" data-mkt-format="story">Story<small>1080×1920</small></button>
                <button type="button" class="mkt-choice-btn" data-mkt-format="feed">Feed 4:5<small>1080×1350</small></button>
                <button type="button" class="mkt-choice-btn" data-mkt-format="square">Cuadrado<small>1080×1080</small></button>
              </div>
            </div>
            <div class="mkt-field">
              <label>Variante de color</label>
              <div class="mkt-choice-grid">
                <button type="button" class="mkt-choice-btn is-active" data-mkt-variant="dark">Oscura<small>#2B1A0A</small></button>
                <button type="button" class="mkt-choice-btn" data-mkt-variant="cream">Crema<small>#F0E6D0</small></button>
                <button type="button" class="mkt-choice-btn" data-mkt-variant="red">Rojo<small>#CC1414</small></button>
              </div>
            </div>
          </div>
        </details>

        <details class="mkt-group" open>
          <summary>Fotografía y encuadre</summary>
          <div class="mkt-group-body">
            <div class="mkt-field">
              <label for="mkt-photo-source">Origen de fotografía</label>
              <select id="mkt-photo-source"></select>
            </div>
            <div class="mkt-field">
              <label for="mkt-photo-upload">Usar foto desde mi dispositivo (no altera la BD)</label>
              <input type="file" id="mkt-photo-upload" accept="image/jpeg,image/png,image/webp,image/gif">
            </div>
            <div class="mkt-field">
              <label for="mkt-logo-upload">Cambiar logo (opcional)</label>
              <input type="file" id="mkt-logo-upload" accept="image/png,image/webp,image/jpeg,image/gif">
              <button type="button" id="mkt-reset-logo" class="mkt-btn mkt-btn-sm" style="margin-top:4px;display:none">↺ Volver al logo oficial</button>
            </div>
            <div class="mkt-field">
              <label for="mkt-zoom">Zoom <span id="mkt-zoom-val">100%</span></label>
              <input type="range" id="mkt-zoom" min="1" max="3.2" step="0.02" value="1">
            </div>
            <div class="mkt-field">
              <label for="mkt-pan-x">Desplazamiento horizontal <span id="mkt-panx-val">0%</span></label>
              <input type="range" id="mkt-pan-x" min="-100" max="100" step="1" value="0">
            </div>
            <div class="mkt-field">
              <label for="mkt-pan-y">Desplazamiento vertical <span id="mkt-pany-val">0%</span></label>
              <input type="range" id="mkt-pan-y" min="-100" max="100" step="1" value="0">
            </div>
            <button type="button" id="mkt-reset-photo" class="mkt-btn mkt-btn-sm">↺ Restablecer encuadre</button>
          </div>
        </details>

        <details class="mkt-group" open>
          <summary>Textos visibles</summary>
          <div class="mkt-group-body">
            <div class="mkt-field">
              <label for="mkt-txt-name">Nombre de la pizza</label>
              <input type="text" id="mkt-txt-name" maxlength="120">
            </div>
            <div class="mkt-field">
              <label for="mkt-txt-subtitle">Subtítulo / kicker</label>
              <input type="text" id="mkt-txt-subtitle" maxlength="80">
            </div>
            <div class="mkt-field">
              <label for="mkt-txt-edition">Edición / fechas</label>
              <input type="text" id="mkt-txt-edition" maxlength="80">
            </div>
            <div class="mkt-field">
              <label for="mkt-txt-ing">Ingredientes (separados por coma)</label>
              <textarea id="mkt-txt-ing"></textarea>
            </div>
            <div class="mkt-field">
              <label for="mkt-txt-desc">Descripción breve (carta) <small id="mkt-desc-source-hint" style="font-weight:400;color:#78716c;margin-left:4px"></small></label>
              <textarea id="mkt-txt-desc" maxlength="360" rows="3" placeholder="Descripción breve tal como figura en la carta"></textarea>
            </div>
            <div class="mkt-field">
              <label for="mkt-txt-price">Precio</label>
              <input type="text" id="mkt-txt-price" maxlength="40" placeholder="$18.000">
            </div>
            <div class="mkt-field">
              <label for="mkt-txt-cta">URL / llamada a la acción</label>
              <input type="text" id="mkt-txt-cta" maxlength="80">
            </div>
            <div class="mkt-toggles">
              <label class="mkt-toggle"><input type="checkbox" id="mkt-show-logo" checked> Logo</label>
              <label class="mkt-toggle"><input type="checkbox" id="mkt-show-edition" checked> Edición</label>
              <label class="mkt-toggle"><input type="checkbox" id="mkt-show-subtitle" checked> Subtítulo</label>
              <label class="mkt-toggle"><input type="checkbox" id="mkt-show-ing" checked> Ingredientes</label>
              <label class="mkt-toggle"><input type="checkbox" id="mkt-show-desc" checked> Descripción breve</label>
              <label class="mkt-toggle"><input type="checkbox" id="mkt-show-price"> Precio</label>
              <label class="mkt-toggle"><input type="checkbox" id="mkt-show-cta" checked> URL / CTA</label>
            </div>
          </div>
        </details>

        <details class="mkt-group">
          <summary>Efectos opcionales (neutros por defecto)</summary>
          <div class="mkt-group-body">
            <div class="mkt-field">
              <label for="mkt-fx-brightness">Brillo <span id="mkt-fx-brightness-val">100%</span></label>
              <input type="range" id="mkt-fx-brightness" min="60" max="150" step="1" value="100">
            </div>
            <div class="mkt-field">
              <label for="mkt-fx-contrast">Contraste <span id="mkt-fx-contrast-val">100%</span></label>
              <input type="range" id="mkt-fx-contrast" min="60" max="160" step="1" value="100">
            </div>
            <div class="mkt-field">
              <label for="mkt-fx-saturation">Saturación <span id="mkt-fx-saturation-val">100%</span></label>
              <input type="range" id="mkt-fx-saturation" min="0" max="180" step="1" value="100">
            </div>
            <div class="mkt-field">
              <label for="mkt-fx-warmth">Temperatura <span id="mkt-fx-warmth-val">0</span></label>
              <input type="range" id="mkt-fx-warmth" min="-100" max="100" step="2" value="0">
            </div>
            <div class="mkt-field">
              <label for="mkt-fx-vignette">Viñeta suave <span id="mkt-fx-vignette-val">0%</span></label>
              <input type="range" id="mkt-fx-vignette" min="0" max="100" step="2" value="0">
            </div>
            <div class="mkt-field">
              <label for="mkt-fx-editorial">Tratamiento editorial <span id="mkt-fx-editorial-val">0%</span></label>
              <input type="range" id="mkt-fx-editorial" min="0" max="100" step="2" value="0">
            </div>
            <div class="mkt-field">
              <label for="mkt-fx-scrim">Degradado de legibilidad <span id="mkt-fx-scrim-val">62%</span></label>
              <input type="range" id="mkt-fx-scrim" min="0" max="100" step="2" value="62">
            </div>
            <button type="button" id="mkt-reset-fx" class="mkt-btn mkt-btn-sm">↺ Foto original sin efectos</button>
          </div>
        </details>
      </aside>

      <!-- B. Previsualización -->
      <main class="mkt-panel mkt-preview-panel is-mobile-active" data-mkt-panel="preview">
        <div class="mkt-format-quick">
          <button type="button" class="mkt-pill is-active" data-mkt-format="story">Story 9:16</button>
          <button type="button" class="mkt-pill" data-mkt-format="feed">Feed 4:5</button>
          <button type="button" class="mkt-pill" data-mkt-format="square">Cuadrado 1:1</button>
        </div>
        <div id="mkt-status" class="mkt-status" role="status" aria-live="polite"></div>
        <div class="mkt-canvas-wrap">
          <canvas id="mkt-preview-canvas" width="1080" height="1920"></canvas>
        </div>
        <div class="mkt-preview-hint">Arrastrá la imagen para encuadrar · Rueda o pellizco para zoom</div>
      </main>

      <!-- C. Acciones e historial -->
      <aside class="mkt-panel mkt-actions-panel" data-mkt-panel="actions">
        <div class="mkt-action-card">
          <h4>Descargar pieza</h4>
          <button type="button" id="mkt-btn-dl-png" class="mkt-btn mkt-btn-primary">⬇️ Descargar PNG</button>
          <button type="button" id="mkt-btn-dl-jpg" class="mkt-btn mkt-btn-dark">⬇️ Descargar JPG</button>
          <button type="button" id="mkt-btn-dl-pack" class="mkt-btn">📦 Descargar los 3 formatos (PNG)</button>
          <div class="mkt-field">
            <label for="mkt-jpg-quality">Calidad JPG <span id="mkt-jpg-quality-val">92%</span></label>
            <input type="range" id="mkt-jpg-quality" min="60" max="100" step="1" value="92">
          </div>
        </div>

        <div class="mkt-action-card">
          <h4>Guardar en historial</h4>
          <div class="mkt-field">
            <label for="mkt-save-mime">Formato al guardar</label>
            <select id="mkt-save-mime">
              <option value="image/png">PNG (máxima calidad)</option>
              <option value="image/jpeg">JPG (archivo más liviano)</option>
            </select>
          </div>
          <button type="button" id="mkt-btn-save" class="mkt-btn">💾 Guardar nueva versión</button>
          <button type="button" id="mkt-btn-overwrite" class="mkt-btn mkt-btn-sm" style="display:none">↻ Actualizar versión abierta</button>
          <small style="font-size:.72rem;color:#5B4331">Congela una copia independiente de la fotografía. No modifica los JSON históricos ni el menú.</small>
        </div>

        <div class="mkt-action-card">
          <h4>Publicaciones guardadas</h4>
          <div id="mkt-saved-list" class="mkt-saved-list">
            <p class="mkt-empty-msg">Todavía no hay publicaciones guardadas para esta edición.</p>
          </div>
        </div>
      </aside>
    </div>
  </div>
</div>

<script>
window.RRBB_MARKETING_MANIFEST = <?php echo json_encode($__mktManifest, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
window.RRBB_MARKETING_CSRF = <?php echo json_encode($__mktCsrf, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
</script>
<script src="assets/marketing/js/photo-controls.js?v=<?php echo $__mktCtrlVer; ?>"></script>
<script src="assets/marketing/js/renderer.js?v=<?php echo $__mktRenVer; ?>"></script>
<script src="assets/marketing/js/generator.js?v=<?php echo $__mktGenVer; ?>"></script>
