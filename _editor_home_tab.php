<?php
/**
 * _editor_home_tab.php — Pestaña "Home" dentro de editor.php.
 *
 * Permite editar sin tocar código:
 *   - Orden y visibilidad de las secciones del Home (drag & drop + ↑/↓)
 *   - Hero: video de fondo, foto poster WebP, logo, H1, subtítulo, CTAs y chip de horario
 *   - ¿Qué hacemos? y Galería: título, párrafos, 2 fotos destacadas y galería dinámica
 *   - Carta resumida: textos, selector reordenable de Pizzas insignia, límite de novedades y chips
 *   - Reseñas, Ubicación y barra sticky móvil
 *   - Subida directa de fotos/video a /Uploads y selector de biblioteca existente
 *
 * Requiere en scope desde editor.php:
 *   $home_cfg, $home_media_lib, $categories, $menu_items_by_category, $_SESSION['csrf_token']
 */

$__sec_defs   = rrbbHomeSectionDefinitions();
$__hidden_map = array_fill_keys($home_cfg['hidden_sections'] ?? [], true);
$__hero       = $home_cfg['hero'];
$__nos        = $home_cfg['nosotros'];
$__carta      = $home_cfg['carta'];
$__res        = $home_cfg['resenas'];
$__ubi        = $home_cfg['ubicacion'];
$__sticky     = $home_cfg['sticky_cta'];

// Recolectar pizzas reales de la categoría Pizzas para el selector de Pizzas insignia
$__all_pizzas = [];
foreach ($categories as $__cat) {
    $__clow = mb_strtolower(trim((string)$__cat['name']), 'UTF-8');
    if ($__clow === 'pizzas' || strpos($__clow, 'pizza') !== false) {
        foreach ($menu_items_by_category[$__cat['id']] ?? [] as $__pi) {
            if (!empty($__pi['is_secret_menu'])) continue;
            $__all_pizzas[(int)$__pi['id']] = $__pi;
        }
    }
}
$__selected_fids = array_map('intval', $__carta['featured_ids'] ?? []);
$__ordered_pizzas = [];
foreach ($__selected_fids as $__fid) {
    if (isset($__all_pizzas[$__fid])) {
        $__ordered_pizzas[] = ['item' => $__all_pizzas[$__fid], 'checked' => true];
    }
}
foreach ($__all_pizzas as $__pid => $__pi) {
    if (!in_array($__pid, $__selected_fids, true)) {
        $__ordered_pizzas[] = ['item' => $__pi, 'checked' => false];
    }
}

$__feat_photos = $__nos['featured_photos'];
while (count($__feat_photos) < 2) {
    $__feat_photos[] = ['url' => '', 'alt' => ''];
}
$__gal_photos = $__nos['gallery_photos'];
$__csrf = (string)($_SESSION['csrf_token'] ?? '');
?>
<style>
.he-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 18px;
    padding-bottom: 14px;
    border-bottom: 2px solid var(--ocre);
}
.he-header h2 { margin: 0; }
.he-header-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
}
.he-btn-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 9px 14px;
    border-radius: 6px;
    background: var(--blanco);
    color: var(--azul-elec);
    border: 2px solid var(--azul-elec);
    font-family: var(--font-body);
    font-size: 13.5px;
    font-weight: 700;
    text-decoration: none;
}
.he-btn-link:hover { background: var(--azul-elec); color: #fff; }

.he-card {
    background: #fff;
    border: 2px solid var(--ocre);
    border-radius: 10px;
    padding: 18px 20px;
    margin-bottom: 18px;
    box-shadow: 0 3px 10px rgba(43, 26, 10, .05);
}
.he-card-head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 14px;
    padding-bottom: 8px;
    border-bottom: 2px solid rgba(204, 20, 20, .14);
}
.he-card-head h3 {
    margin: 0;
    font-family: var(--font-display);
    font-weight: normal;
    font-size: 21px;
    color: var(--rojo);
    letter-spacing: .02em;
}
.he-card-hint {
    font-size: 12.5px;
    color: #6b5340;
    margin: 0;
}

.he-grid-2 {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 14px;
}
.he-field {
    display: flex;
    flex-direction: column;
    gap: 5px;
    margin-bottom: 12px;
}
.he-field label {
    font-size: 13px;
    font-weight: 700;
    color: var(--marron);
}
.he-field input[type="text"],
.he-field input[type="url"],
.he-field input[type="number"],
.he-field textarea {
    width: 100%;
    max-width: 100%;
    padding: 9px 11px;
    border: 1.5px solid var(--ocre-d);
    border-radius: 6px;
    font-family: var(--font-body);
    font-size: 14px;
    background: var(--blanco);
    color: var(--marron);
}
.he-field textarea {
    min-height: 125px;
    line-height: 1.55;
    resize: vertical;
}
.he-check {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--marron);
    cursor: pointer;
    margin: 4px 0 10px;
}
.he-check input[type="checkbox"] {
    width: 18px;
    height: 18px;
    accent-color: var(--rojo);
}

/* Selector visual de media (preview + URL + subir + biblioteca) */
.he-media-row {
    display: grid;
    grid-template-columns: 112px minmax(0, 1fr);
    gap: 12px;
    align-items: start;
    background: var(--crema);
    border: 1.5px solid var(--ocre);
    border-radius: 8px;
    padding: 12px;
    margin-bottom: 12px;
}
.he-media-thumb {
    width: 112px;
    height: 82px;
    border-radius: 6px;
    overflow: hidden;
    background: #e5dcc8;
    border: 1px solid var(--ocre-d);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    color: #6b5340;
    text-align: center;
    padding: 4px;
}
.he-media-thumb--dark {
    background: #1f140d;
    color: #fef3c7;
}
.he-media-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}
.he-media-thumb--contain img {
    object-fit: contain;
    padding: 6px;
}
.he-media-tools {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 6px;
    align-items: center;
}
.he-mini-btn {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 10px;
    border-radius: 5px;
    border: 1.5px solid var(--ocre-d);
    background: #fff;
    color: var(--marron);
    font-family: var(--font-body);
    font-size: 12.5px;
    font-weight: 700;
    cursor: pointer;
}
.he-mini-btn:hover { background: var(--amarillo); border-color: var(--marron); }
.he-mini-btn--primary { background: var(--azul-elec); color: #fff; border-color: var(--azul-elec); }
.he-mini-btn--primary:hover { background: #124ea3; color: #fff; border-color: #124ea3; }
.he-mini-btn--danger { background: #fee2e2; color: #991b1b; border-color: #fca5a5; }
.he-mini-btn--danger:hover { background: #fecaca; color: #7f1d1d; }
.he-upload-status {
    font-size: 12px;
    font-weight: 600;
    color: #166534;
}

/* Lista reordenable (secciones y pizzas insignia) */
.he-sortable-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.he-sort-item {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    background: var(--crema);
    border: 1.5px solid var(--ocre);
    border-radius: 8px;
    padding: 10px 12px;
}
.he-sort-item--fixed {
    background: #f1f5f9;
    border-style: dashed;
    border-color: #94a3b8;
}
.he-sort-left {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
    flex: 1;
}
.he-drag-handle {
    cursor: grab;
    font-size: 18px;
    color: #7c6652;
    user-select: none;
    padding: 2px 4px;
}
.he-sort-title {
    font-weight: 700;
    font-size: 14px;
    color: var(--marron);
}
.he-sort-desc {
    font-size: 12px;
    color: #6b5340;
}
.he-sort-controls {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-shrink: 0;
}
.he-pill {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    background: #e2e8f0;
    color: #334155;
}

.he-save-bar {
    position: sticky;
    bottom: 12px;
    z-index: 40;
    background: rgba(255, 252, 245, .96);
    border: 2px solid var(--rojo);
    border-radius: 10px;
    padding: 12px 16px;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    box-shadow: 0 8px 24px rgba(43, 26, 10, .18);
    margin-top: 10px;
}
.he-save-btn {
    background: var(--rojo);
    color: #fff;
    border: 2px solid var(--rojo-d);
    border-radius: 6px;
    padding: 11px 22px;
    font-family: var(--font-display);
    font-size: 18px;
    letter-spacing: .04em;
    cursor: pointer;
    box-shadow: 3px 3px 0 rgba(0,0,0,.18);
}
.he-save-btn:hover { background: var(--rojo-d); }
.he-reset-btn {
    background: #fff;
    color: #991b1b;
    border: 1.5px solid #fca5a5;
    border-radius: 6px;
    padding: 9px 14px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}
.he-reset-btn:hover { background: #fee2e2; }

/* Modal Biblioteca de Medios */
.he-lib-modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 3000;
    background: rgba(20, 12, 6, .72);
    align-items: center;
    justify-content: center;
    padding: 16px;
}
.he-lib-modal.is-open { display: flex; }
.he-lib-box {
    width: 100%;
    max-width: 780px;
    max-height: 86vh;
    background: var(--blanco);
    border: 3px solid var(--azul-elec);
    border-radius: 10px;
    display: flex;
    flex-direction: column;
    overflow: hidden;
}
.he-lib-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 14px 18px;
    background: var(--azul-elec);
    color: #fff;
}
.he-lib-head h3 {
    margin: 0;
    font-family: var(--font-display);
    font-weight: normal;
    font-size: 22px;
}
.he-lib-body {
    padding: 14px 18px;
    overflow-y: auto;
    flex: 1;
}
.he-lib-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(132px, 1fr));
    gap: 10px;
    margin-top: 10px;
}
.he-lib-item {
    border: 1.5px solid var(--ocre);
    border-radius: 8px;
    background: #fff;
    overflow: hidden;
    cursor: pointer;
    text-align: left;
    padding: 0;
    transition: border-color .15s, transform .12s;
}
.he-lib-item:hover { border-color: var(--rojo); transform: translateY(-2px); }
.he-lib-item img {
    width: 100%;
    aspect-ratio: 4 / 3;
    object-fit: cover;
    display: block;
    background: #efe6d6;
}
.he-lib-item-meta {
    padding: 6px 8px;
    font-size: 11px;
    color: var(--marron);
    word-break: break-all;
    line-height: 1.3;
}
.he-lib-item-size {
    display: block;
    color: #6b5340;
    font-weight: 600;
    margin-top: 2px;
}

@media (max-width: 600px) {
    .he-media-row { grid-template-columns: 1fr; }
    .he-media-thumb { width: 100%; height: 130px; }
    .he-card { padding: 14px; }
}
</style>

<div class="he-header">
    <div>
        <h2>Editor del Home</h2>
        <p class="he-card-hint">Personalizá el video, las fotos, los textos, las pizzas destacadas y el orden de las secciones de <strong>arrabbiata.com.ar</strong> sin tocar código.</p>
    </div>
    <div class="he-header-actions">
        <a class="he-btn-link" href="index.php" target="_blank" rel="noopener">👁️ Ver Home en vivo ↗</a>
    </div>
</div>

<form id="homeEditorForm" method="POST" action="editor.php?tab=home">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__csrf, ENT_QUOTES, 'UTF-8'); ?>">
    <input type="hidden" name="action" value="save_home_config">
    <input type="hidden" name="active_tab" value="home">

    <!-- 1. ORDEN Y VISIBILIDAD DE SECCIONES -->
    <div class="he-card">
        <div class="he-card-head">
            <h3>1. Orden y visibilidad de secciones</h3>
            <p class="he-card-hint">Arrastrá con ☰ o usá ↑ / ↓ para cambiar el orden. Destildá si querés ocultar temporalmente una sección.</p>
        </div>

        <div class="he-sortable-list" style="margin-bottom:8px;">
            <div class="he-sort-item he-sort-item--fixed">
                <div class="he-sort-left">
                    <span class="he-pill">FIJO ARRIBA</span>
                    <div>
                        <div class="he-sort-title">Hero (Portada principal)</div>
                        <div class="he-sort-desc">Video/foto de fondo, logo, título principal, estado Abierto/Cerrado y botón Pedir ahora.</div>
                    </div>
                </div>
            </div>
        </div>

        <div id="homeSectionsSortable" class="he-sortable-list">
            <?php foreach ($home_cfg['section_order'] as $__skey):
                $__sdef = $__sec_defs[$__skey] ?? null;
                if (!$__sdef) continue;
                $__isVis = empty($__hidden_map[$__skey]);
            ?>
            <div class="he-sort-item" data-section-key="<?php echo htmlspecialchars($__skey, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="section_order[]" value="<?php echo htmlspecialchars($__skey, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="he-sort-left">
                    <span class="he-drag-handle" title="Arrastrar para reordenar">☰</span>
                    <div>
                        <div class="he-sort-title"><?php echo htmlspecialchars($__sdef['label'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="he-sort-desc"><?php echo htmlspecialchars($__sdef['desc'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                </div>
                <div class="he-sort-controls">
                    <label class="he-check" style="margin:0 6px 0 0;">
                        <input type="checkbox" name="visible_sections[]" value="<?php echo htmlspecialchars($__skey, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $__isVis ? 'checked' : ''; ?>>
                        Visible
                    </label>
                    <button type="button" class="he-mini-btn" onclick="heMoveRow(this, -1)" title="Subir">↑</button>
                    <button type="button" class="he-mini-btn" onclick="heMoveRow(this, 1)" title="Bajar">↓</button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- 2. HERO (PORTADA) -->
    <div class="he-card">
        <div class="he-card-head">
            <h3>2. Portada (Hero): video, fotos y textos</h3>
            <p class="he-card-hint">La foto poster se muestra de inmediato mientras carga el video (clave para velocidad móvil).</p>
        </div>

        <!-- Video de fondo -->
        <div class="he-media-row">
            <div class="he-media-thumb he-media-thumb--dark" id="prev_hero_video">
                <span>🎬 Video<br>MP4/WebM</span>
            </div>
            <div>
                <div class="he-field" style="margin-bottom:6px;">
                    <label for="hero_video_url">Video de fondo del Hero (.mp4 o .webm)</label>
                    <input type="text" id="hero_video_url" name="hero_video_url" value="<?php echo htmlspecialchars((string)$__hero['video_url'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="/Uploads/pizzitaloop.mp4">
                </div>
                <div class="he-media-tools">
                    <button type="button" class="he-mini-btn he-mini-btn--primary" onclick="heTriggerUpload('hero_video_url', 'video', 'hero-video')">⬆️ Subir video</button>
                    <button type="button" class="he-mini-btn" onclick="heOpenLibrary('hero_video_url', 'video')">📁 Biblioteca</button>
                    <span class="he-upload-status" id="status_hero_video_url"></span>
                </div>
                <label class="he-check" style="margin-top:8px;">
                    <input type="checkbox" name="hero_show_video" value="1" <?php echo !empty($__hero['show_video']) ? 'checked' : ''; ?>>
                    Reproducir video de fondo (si lo destildás, queda solo la foto poster estática)
                </label>
            </div>
        </div>

        <!-- Foto Poster -->
        <div class="he-media-row">
            <div class="he-media-thumb">
                <img id="prev_hero_poster_url" src="<?php echo htmlspecialchars((string)$__hero['poster_url'], ENT_QUOTES, 'UTF-8'); ?>" alt="Vista previa poster">
            </div>
            <div>
                <div class="he-field" style="margin-bottom:6px;">
                    <label for="hero_poster_url">Foto de fondo / Poster del Hero (WebP recomendada)</label>
                    <input type="text" id="hero_poster_url" name="hero_poster_url" value="<?php echo htmlspecialchars((string)$__hero['poster_url'], ENT_QUOTES, 'UTF-8'); ?>" oninput="heSyncImg('hero_poster_url', 'prev_hero_poster_url')">
                </div>
                <div class="he-media-tools">
                    <button type="button" class="he-mini-btn he-mini-btn--primary" onclick="heTriggerUpload('hero_poster_url', 'image', 'hero-poster', 'prev_hero_poster_url')">⬆️ Subir foto</button>
                    <button type="button" class="he-mini-btn" onclick="heOpenLibrary('hero_poster_url', 'image', 'prev_hero_poster_url')">📁 Elegir de /Uploads</button>
                    <span class="he-upload-status" id="status_hero_poster_url"></span>
                </div>
            </div>
        </div>

        <!-- Logo Hero -->
        <div class="he-media-row">
            <div class="he-media-thumb he-media-thumb--dark he-media-thumb--contain">
                <img id="prev_hero_logo_url" src="<?php echo htmlspecialchars((string)$__hero['logo_url'], ENT_QUOTES, 'UTF-8'); ?>" alt="Vista previa logo">
            </div>
            <div>
                <div class="he-field" style="margin-bottom:6px;">
                    <label for="hero_logo_url">Logo principal del Hero (PNG/WebP con transparencia)</label>
                    <input type="text" id="hero_logo_url" name="hero_logo_url" value="<?php echo htmlspecialchars((string)$__hero['logo_url'], ENT_QUOTES, 'UTF-8'); ?>" oninput="heSyncImg('hero_logo_url', 'prev_hero_logo_url')">
                </div>
                <div class="he-media-tools">
                    <button type="button" class="he-mini-btn he-mini-btn--primary" onclick="heTriggerUpload('hero_logo_url', 'logo', 'hero-logo', 'prev_hero_logo_url')">⬆️ Subir logo</button>
                    <button type="button" class="he-mini-btn" onclick="heOpenLibrary('hero_logo_url', 'image', 'prev_hero_logo_url')">📁 Elegir de /Uploads</button>
                    <span class="he-upload-status" id="status_hero_logo_url"></span>
                </div>
            </div>
        </div>

        <div class="he-grid-2">
            <div class="he-field">
                <label for="hero_h1">Título principal (H1)</label>
                <input type="text" id="hero_h1" name="hero_h1" maxlength="120" value="<?php echo htmlspecialchars((string)$__hero['h1'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="he-field">
                <label for="hero_subtitle">Línea de apoyo debajo del H1</label>
                <input type="text" id="hero_subtitle" name="hero_subtitle" maxlength="220" value="<?php echo htmlspecialchars((string)$__hero['subtitle'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="he-field">
                <label for="hero_cta_primary_text">Botón principal (va a la carta)</label>
                <input type="text" id="hero_cta_primary_text" name="hero_cta_primary_text" maxlength="50" value="<?php echo htmlspecialchars((string)$__hero['cta_primary_text'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="he-field">
                <label for="hero_cta_secondary_text">Botón secundario (va a Ubicación)</label>
                <input type="text" id="hero_cta_secondary_text" name="hero_cta_secondary_text" maxlength="50" value="<?php echo htmlspecialchars((string)$__hero['cta_secondary_text'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
        </div>
        <label class="he-check">
            <input type="checkbox" name="hero_show_status_chip" value="1" <?php echo !empty($__hero['show_status_chip']) ? 'checked' : ''; ?>>
            Mostrar chip dinámico de "Abierto ahora / Cerrado ahora · próxima apertura"
        </label>
    </div>

    <!-- 3. ¿QUÉ HACEMOS? Y GALERÍA -->
    <div class="he-card">
        <div class="he-card-head">
            <h3>3. ¿Qué hacemos? y Galería de fotos</h3>
            <p class="he-card-hint">Separando con una línea en blanco creás nuevos párrafos automáticamente.</p>
        </div>

        <div class="he-field">
            <label for="nosotros_title">Título de la sección</label>
            <input type="text" id="nosotros_title" name="nosotros_title" maxlength="100" value="<?php echo htmlspecialchars((string)$__nos['title'], ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="he-field">
            <label for="nosotros_paragraphs">Texto (separá párrafos con una línea en blanco)</label>
            <textarea id="nosotros_paragraphs" name="nosotros_paragraphs" rows="7"><?php echo htmlspecialchars(implode("\n\n", $__nos['paragraphs']), ENT_QUOTES, 'UTF-8'); ?></textarea>
        </div>

        <h4 style="margin:14px 0 8px;font-size:15px;color:var(--azul-elec);">Fotos destacadas (al costado del texto en desktop)</h4>
        <?php foreach ($__feat_photos as $fIdx => $fp):
            $fidUrl = 'nos_feat_url_' . $fIdx;
            $fidPrev = 'prev_nos_feat_' . $fIdx;
        ?>
        <div class="he-media-row">
            <div class="he-media-thumb">
                <img id="<?php echo $fidPrev; ?>" src="<?php echo htmlspecialchars((string)$fp['url'], ENT_QUOTES, 'UTF-8'); ?>" alt="Foto destacada <?php echo $fIdx + 1; ?>">
            </div>
            <div>
                <div class="he-grid-2" style="gap:8px;">
                    <div class="he-field" style="margin-bottom:4px;">
                        <label for="<?php echo $fidUrl; ?>">URL Foto destacada <?php echo $fIdx + 1; ?></label>
                        <input type="text" id="<?php echo $fidUrl; ?>" name="nos_feat_url[]" value="<?php echo htmlspecialchars((string)$fp['url'], ENT_QUOTES, 'UTF-8'); ?>" oninput="heSyncImg('<?php echo $fidUrl; ?>', '<?php echo $fidPrev; ?>')">
                    </div>
                    <div class="he-field" style="margin-bottom:4px;">
                        <label>Texto alternativo (SEO / accesibilidad)</label>
                        <input type="text" name="nos_feat_alt[]" maxlength="220" value="<?php echo htmlspecialchars((string)$fp['alt'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>
                <div class="he-media-tools">
                    <button type="button" class="he-mini-btn he-mini-btn--primary" onclick="heTriggerUpload('<?php echo $fidUrl; ?>', 'image', 'nosotros-<?php echo $fIdx + 1; ?>', '<?php echo $fidPrev; ?>')">⬆️ Subir foto</button>
                    <button type="button" class="he-mini-btn" onclick="heOpenLibrary('<?php echo $fidUrl; ?>', 'image', '<?php echo $fidPrev; ?>')">📁 Biblioteca</button>
                    <span class="he-upload-status" id="status_<?php echo $fidUrl; ?>"></span>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

        <div class="he-field" style="margin-top:16px;">
            <label for="nosotros_gallery_title">Título de la galería</label>
            <input type="text" id="nosotros_gallery_title" name="nosotros_gallery_title" maxlength="100" value="<?php echo htmlspecialchars((string)$__nos['gallery_title'], ENT_QUOTES, 'UTF-8'); ?>">
        </div>

        <div id="homeGalleryList">
            <?php foreach ($__gal_photos as $gIdx => $gp):
                $gidUrl  = 'nos_gal_url_' . $gIdx;
                $gidPrev = 'prev_nos_gal_' . $gIdx;
            ?>
            <div class="he-media-row he-gal-row">
                <div class="he-media-thumb">
                    <img id="<?php echo $gidPrev; ?>" src="<?php echo htmlspecialchars((string)$gp['url'], ENT_QUOTES, 'UTF-8'); ?>" alt="Galería">
                </div>
                <div>
                    <div class="he-grid-2" style="gap:8px;">
                        <div class="he-field" style="margin-bottom:4px;">
                            <label>URL de foto</label>
                            <input type="text" id="<?php echo $gidUrl; ?>" name="nos_gal_url[]" value="<?php echo htmlspecialchars((string)$gp['url'], ENT_QUOTES, 'UTF-8'); ?>" oninput="heSyncImg('<?php echo $gidUrl; ?>', '<?php echo $gidPrev; ?>')">
                        </div>
                        <div class="he-field" style="margin-bottom:4px;">
                            <label>Descripción ALT (SEO)</label>
                            <input type="text" name="nos_gal_alt[]" maxlength="220" value="<?php echo htmlspecialchars((string)$gp['alt'], ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                    </div>
                    <div class="he-media-tools">
                        <button type="button" class="he-mini-btn he-mini-btn--primary" onclick="heTriggerUpload('<?php echo $gidUrl; ?>', 'image', 'galeria', '<?php echo $gidPrev; ?>')">⬆️ Subir foto</button>
                        <button type="button" class="he-mini-btn" onclick="heOpenLibrary('<?php echo $gidUrl; ?>', 'image', '<?php echo $gidPrev; ?>')">📁 Biblioteca</button>
                        <button type="button" class="he-mini-btn" onclick="heMoveGalRow(this, -1)" title="Subir">↑</button>
                        <button type="button" class="he-mini-btn" onclick="heMoveGalRow(this, 1)" title="Bajar">↓</button>
                        <button type="button" class="he-mini-btn he-mini-btn--danger" onclick="heRemoveGalRow(this)">🗑️ Quitar</button>
                        <span class="he-upload-status" id="status_<?php echo $gidUrl; ?>"></span>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="he-mini-btn he-mini-btn--primary" onclick="heAddGalleryRow()" style="margin-top:4px;">➕ Agregar foto a la galería</button>
    </div>

    <!-- 4. CARTA RESUMIDA -->
    <div class="he-card">
        <div class="he-card-head">
            <h3>4. Carta resumida y Pizzas insignia</h3>
            <p class="he-card-hint">La Pizza de la semana y Novedades se sincronizan solas con tus ítems destacados de la carta.</p>
        </div>

        <div class="he-grid-2">
            <div class="he-field">
                <label for="carta_title">Título de la sección</label>
                <input type="text" id="carta_title" name="carta_title" maxlength="100" value="<?php echo htmlspecialchars((string)$__carta['title'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="he-field">
                <label for="carta_subtitle">Subtítulo</label>
                <input type="text" id="carta_subtitle" name="carta_subtitle" maxlength="220" value="<?php echo htmlspecialchars((string)$__carta['subtitle'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="he-field">
                <label for="carta_weekly_title">Subtítulo bloque semanal</label>
                <input type="text" id="carta_weekly_title" name="carta_weekly_title" maxlength="80" value="<?php echo htmlspecialchars((string)$__carta['weekly_title'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="he-field">
                <label for="carta_featured_title">Subtítulo bloque clásicas</label>
                <input type="text" id="carta_featured_title" name="carta_featured_title" maxlength="80" value="<?php echo htmlspecialchars((string)$__carta['featured_title'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="he-field">
                <label for="carta_new_title">Subtítulo bloque novedades</label>
                <input type="text" id="carta_new_title" name="carta_new_title" maxlength="80" value="<?php echo htmlspecialchars((string)$__carta['new_title'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="he-field">
                <label for="carta_cta_text">Texto del botón final</label>
                <input type="text" id="carta_cta_text" name="carta_cta_text" maxlength="80" value="<?php echo htmlspecialchars((string)$__carta['cta_text'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="he-field">
                <label for="carta_new_limit">Cantidad máxima de Novedades (0 = ocultar bloque)</label>
                <input type="number" id="carta_new_limit" name="carta_new_limit" min="0" max="6" value="<?php echo (int)$__carta['new_limit']; ?>" style="max-width:120px;">
            </div>
            <div class="he-field" style="justify-content:center;">
                <label class="he-check">
                    <input type="checkbox" name="carta_show_category_chips" value="1" <?php echo !empty($__carta['show_category_chips']) ? 'checked' : ''; ?>>
                    Mostrar chips de categorías (Pizzas, Sanguches, Postres, Bebidas)
                </label>
            </div>
        </div>

        <h4 style="margin:14px 0 6px;font-size:15px;color:var(--azul-elec);">Pizzas insignia en el Home (tildá y ordená)</h4>
        <p class="he-card-hint" style="margin-bottom:10px;">Arrastrá con ☰ o usá ↑ / ↓ para elegir qué pizzas aparecen en <em><?php echo htmlspecialchars((string)$__carta['featured_title'], ENT_QUOTES, 'UTF-8'); ?></em> y en qué orden. Solo se muestran pizzas de la categoría Pizzas (nunca sánguches ni carta secreta).</p>
        <?php if (!empty($__ordered_pizzas)): ?>
        <div id="homeFeaturedPizzasSortable" class="he-sortable-list" style="max-height:340px;overflow-y:auto;padding-right:4px;">
            <?php foreach ($__ordered_pizzas as $__entry):
                $__pi = $__entry['item'];
                $__pid = (int)$__pi['id'];
                $__isVisPizza = !empty($__pi['is_visible']);
            ?>
            <div class="he-sort-item" style="padding:8px 10px;">
                <div class="he-sort-left">
                    <span class="he-drag-handle" title="Arrastrar">☰</span>
                    <label class="he-check" style="margin:0;">
                        <input type="checkbox" name="carta_featured_ids[]" value="<?php echo $__pid; ?>" <?php echo $__entry['checked'] ? 'checked' : ''; ?>>
                        <span><strong><?php echo htmlspecialchars((string)$__pi['name'], ENT_QUOTES, 'UTF-8'); ?></strong> <small style="color:#6b5340;">(ID <?php echo $__pid; ?><?php echo !$__isVisPizza ? ' · oculta en carta' : ''; ?>)</small></span>
                    </label>
                </div>
                <div class="he-sort-controls">
                    <button type="button" class="he-mini-btn" onclick="heMoveRow(this, -1)" title="Subir">↑</button>
                    <button type="button" class="he-mini-btn" onclick="heMoveRow(this, 1)" title="Bajar">↓</button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <p class="he-card-hint">No se encontraron pizzas en la categoría Pizzas.</p>
        <?php endif; ?>
    </div>

    <!-- 5. RESEÑAS, UBICACIÓN Y BARRA MÓVIL -->
    <div class="he-card">
        <div class="he-card-head">
            <h3>5. Reseñas, Ubicación y Barra móvil</h3>
            <p class="he-card-hint">Los horarios, el teléfono y la puntuación de Google se toman automáticamente del sistema.</p>
        </div>

        <div class="he-grid-2">
            <div class="he-field">
                <label for="ubicacion_title">Título de Ubicación</label>
                <input type="text" id="ubicacion_title" name="ubicacion_title" maxlength="100" value="<?php echo htmlspecialchars((string)$__ubi['title'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="he-field">
                <label for="resenas_cta_text">Botón de Reseñas en Google</label>
                <input type="text" id="resenas_cta_text" name="resenas_cta_text" maxlength="80" value="<?php echo htmlspecialchars((string)$__res['cta_text'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="he-field">
                <label for="ubicacion_cta_maps_text">Botón Google Maps</label>
                <input type="text" id="ubicacion_cta_maps_text" name="ubicacion_cta_maps_text" maxlength="60" value="<?php echo htmlspecialchars((string)$__ubi['cta_maps_text'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="he-field">
                <label for="ubicacion_cta_wa_text">Botón WhatsApp</label>
                <input type="text" id="ubicacion_cta_wa_text" name="ubicacion_cta_wa_text" maxlength="60" value="<?php echo htmlspecialchars((string)$__ubi['cta_wa_text'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
        </div>

        <hr style="border:none;border-top:1px dashed var(--ocre);margin:14px 0;">
        <label class="he-check">
            <input type="checkbox" name="sticky_cta_enabled" value="1" <?php echo !empty($__sticky['enabled']) ? 'checked' : ''; ?>>
            Mostrar barra inferior fija "Pedir ahora" en celulares al scrollear (se oculta sola si hay productos en Tienda)
        </label>
        <div class="he-grid-2">
            <div class="he-field">
                <label for="sticky_cta_label">Texto izquierdo de la barra móvil</label>
                <input type="text" id="sticky_cta_label" name="sticky_cta_label" maxlength="60" value="<?php echo htmlspecialchars((string)$__sticky['label'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div class="he-field">
                <label for="sticky_cta_button_text">Texto del botón de la barra móvil</label>
                <input type="text" id="sticky_cta_button_text" name="sticky_cta_button_text" maxlength="40" value="<?php echo htmlspecialchars((string)$__sticky['button_text'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
        </div>
    </div>

    <!-- BARRA DE GUARDADO -->
    <div class="he-save-bar">
        <button type="submit" class="he-save-btn">💾 Guardar cambios del Home</button>
        <button type="button" class="he-reset-btn" onclick="heConfirmReset()">↩️ Restaurar valores originales</button>
    </div>
</form>

<!-- Form oculto para restaurar valores por defecto -->
<form id="homeResetForm" method="POST" action="editor.php?tab=home" style="display:none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__csrf, ENT_QUOTES, 'UTF-8'); ?>">
    <input type="hidden" name="action" value="reset_home_config">
    <input type="hidden" name="active_tab" value="home">
</form>

<!-- Input file oculto compartido para subidas AJAX instantáneas -->
<input type="file" id="heHiddenFileInput" style="display:none;">

<!-- Modal Biblioteca de Medios -->
<div class="he-lib-modal" id="heMediaLibraryModal" role="dialog" aria-modal="true" aria-label="Biblioteca de archivos del servidor">
    <div class="he-lib-box">
        <div class="he-lib-head">
            <h3 id="heLibTitle">Elegir archivo del servidor</h3>
            <button type="button" class="he-mini-btn" onclick="heCloseLibrary()">✕ Cerrar</button>
        </div>
        <div class="he-lib-body">
            <input type="text" id="heLibSearch" placeholder="Buscar por nombre de archivo..." oninput="heFilterLibrary()" style="width:100%;padding:8px 11px;border:1.5px solid var(--ocre-d);border-radius:6px;font-size:14px;">
            <div id="heLibGrid" class="he-lib-grid"></div>
        </div>
    </div>
</div>

<script>
(function() {
    var HE_CSRF = <?php echo json_encode($__csrf, JSON_UNESCAPED_UNICODE); ?>;
    var HE_MEDIA = <?php echo json_encode($home_media_lib, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    var heUploadCtx = null;
    var heLibCtx = null;
    var heGalCounter = <?php echo count($__gal_photos) + 1; ?>;

    if (typeof Sortable !== 'undefined') {
        var secEl = document.getElementById('homeSectionsSortable');
        if (secEl) {
            Sortable.create(secEl, { handle: '.he-drag-handle', animation: 150 });
        }
        var pizEl = document.getElementById('homeFeaturedPizzasSortable');
        if (pizEl) {
            Sortable.create(pizEl, { handle: '.he-drag-handle', animation: 150 });
        }
    }

    window.heMoveRow = function(btn, dir) {
        var row = btn.closest('.he-sort-item');
        if (!row || !row.parentNode) return;
        if (dir < 0 && row.previousElementSibling) {
            row.parentNode.insertBefore(row, row.previousElementSibling);
        } else if (dir > 0 && row.nextElementSibling) {
            row.parentNode.insertBefore(row.nextElementSibling, row);
        }
    };

    window.heMoveGalRow = function(btn, dir) {
        var row = btn.closest('.he-gal-row');
        if (!row || !row.parentNode) return;
        if (dir < 0 && row.previousElementSibling) {
            row.parentNode.insertBefore(row, row.previousElementSibling);
        } else if (dir > 0 && row.nextElementSibling) {
            row.parentNode.insertBefore(row.nextElementSibling, row);
        }
    };

    window.heRemoveGalRow = function(btn) {
        var row = btn.closest('.he-gal-row');
        if (row) row.remove();
    };

    window.heSyncImg = function(inputId, imgId) {
        var inp = document.getElementById(inputId);
        var img = document.getElementById(imgId);
        if (inp && img) {
            img.src = inp.value.trim();
        }
    };

    window.heAddGalleryRow = function() {
        var list = document.getElementById('homeGalleryList');
        if (!list) return;
        var idx = heGalCounter++;
        var uid = 'nos_gal_url_new_' + idx;
        var pid = 'prev_nos_gal_new_' + idx;
        var div = document.createElement('div');
        div.className = 'he-media-row he-gal-row';
        div.innerHTML = ''
            + '<div class="he-media-thumb"><img id="' + pid + '" src="" alt="Nueva foto"></div>'
            + '<div>'
            +   '<div class="he-grid-2" style="gap:8px;">'
            +     '<div class="he-field" style="margin-bottom:4px;"><label>URL de foto</label><input type="text" id="' + uid + '" name="nos_gal_url[]" placeholder="/Uploads/..." oninput="heSyncImg(\'' + uid + '\',\'' + pid + '\')"></div>'
            +     '<div class="he-field" style="margin-bottom:4px;"><label>Descripción ALT (SEO)</label><input type="text" name="nos_gal_alt[]" maxlength="220" placeholder="Ej: Pizza estilo napolitano en Arrabbiata"></div>'
            +   '</div>'
            +   '<div class="he-media-tools">'
            +     '<button type="button" class="he-mini-btn he-mini-btn--primary" onclick="heTriggerUpload(\'' + uid + '\', \'image\', \'galeria\', \'' + pid + '\')">⬆️ Subir foto</button>'
            +     '<button type="button" class="he-mini-btn" onclick="heOpenLibrary(\'' + uid + '\', \'image\', \'' + pid + '\')">📁 Biblioteca</button>'
            +     '<button type="button" class="he-mini-btn" onclick="heMoveGalRow(this, -1)" title="Subir">↑</button>'
            +     '<button type="button" class="he-mini-btn" onclick="heMoveGalRow(this, 1)" title="Bajar">↓</button>'
            +     '<button type="button" class="he-mini-btn he-mini-btn--danger" onclick="heRemoveGalRow(this)">🗑️ Quitar</button>'
            +     '<span class="he-upload-status" id="status_' + uid + '"></span>'
            +   '</div>'
            + '</div>';
        list.appendChild(div);
    };

    window.heTriggerUpload = function(inputId, mediaKind, label, previewImgId) {
        var fileInput = document.getElementById('heHiddenFileInput');
        if (!fileInput) return;
        heUploadCtx = { inputId: inputId, mediaKind: mediaKind, label: label || 'home', previewImgId: previewImgId || '' };
        fileInput.accept = (mediaKind === 'video') ? 'video/mp4,video/webm' : 'image/jpeg,image/png,image/webp';
        fileInput.value = '';
        fileInput.click();
    };

    var hiddenFile = document.getElementById('heHiddenFileInput');
    if (hiddenFile) {
        hiddenFile.addEventListener('change', async function() {
            if (!heUploadCtx || !this.files || !this.files[0]) return;
            var file = this.files[0];
            var ctx = heUploadCtx;
            var statusEl = document.getElementById('status_' + ctx.inputId);
            if (statusEl) { statusEl.style.color = '#1e40af'; statusEl.textContent = 'Subiendo...'; }

            var fd = new FormData();
            fd.append('csrf_token', HE_CSRF);
            fd.append('action', 'upload_home_media');
            fd.append('media_kind', ctx.mediaKind);
            fd.append('media_label', ctx.label);
            fd.append('file', file);

            try {
                var res = await fetch('editor.php?tab=home', { method: 'POST', body: fd });
                var data = await res.json();
                if (!res.ok || !data || !data.ok) {
                    throw new Error((data && data.error) ? data.error : 'No se pudo subir el archivo.');
                }
                var targetInp = document.getElementById(ctx.inputId);
                if (targetInp) targetInp.value = data.url;
                if (ctx.previewImgId) heSyncImg(ctx.inputId, ctx.previewImgId);
                if (statusEl) {
                    statusEl.style.color = data.warning ? '#b45309' : '#166534';
                    statusEl.textContent = data.warning
                        ? ('✓ Subido (' + data.size_label + ') · ' + data.warning)
                        : ('✓ Subido (' + data.size_label + ') · Recordá guardar cambios');
                }
                // Agregar al cache local de la biblioteca
                var listKey = (ctx.mediaKind === 'video') ? 'videos' : 'images';
                if (HE_MEDIA && Array.isArray(HE_MEDIA[listKey])) {
                    HE_MEDIA[listKey].unshift({ name: data.filename || data.url, url: data.url, size: data.size_label || '' });
                }
            } catch (err) {
                if (statusEl) { statusEl.style.color = '#991b1b'; statusEl.textContent = 'Error: ' + err.message; }
            }
        });
    }

    function renderLibraryItems(filterText) {
        var grid = document.getElementById('heLibGrid');
        if (!grid || !heLibCtx) return;
        var list = (heLibCtx.kind === 'video') ? (HE_MEDIA.videos || []) : (HE_MEDIA.images || []);
        var q = (filterText || '').trim().toLowerCase();
        var filtered = list.filter(function(it) {
            return !q || String(it.name || '').toLowerCase().indexOf(q) !== -1;
        });
        grid.innerHTML = '';
        if (!filtered.length) {
            grid.innerHTML = '<p style="grid-column:1/-1;color:#6b5340;font-size:13px;">No se encontraron archivos en /Uploads ni /Images. Podés subir uno nuevo con el botón Subir.</p>';
            return;
        }
        filtered.forEach(function(it) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'he-lib-item';
            if (heLibCtx.kind === 'video') {
                btn.innerHTML = '<div style="aspect-ratio:4/3;background:#1f140d;color:#fef3c7;display:flex;align-items:center;justify-content:center;font-size:26px;">🎬</div>'
                    + '<div class="he-lib-item-meta">' + String(it.name).replace(/</g, '&lt;')
                    + '<span class="he-lib-item-size">' + String(it.size || '') + '</span></div>';
            } else {
                btn.innerHTML = '<img loading="lazy" src="' + String(it.url).replace(/"/g, '&quot;') + '" alt="">'
                    + '<div class="he-lib-item-meta">' + String(it.name).replace(/</g, '&lt;')
                    + '<span class="he-lib-item-size">' + String(it.size || '') + '</span></div>';
            }
            btn.addEventListener('click', function() {
                var inp = document.getElementById(heLibCtx.inputId);
                if (inp) inp.value = it.url;
                if (heLibCtx.previewImgId) heSyncImg(heLibCtx.inputId, heLibCtx.previewImgId);
                heCloseLibrary();
            });
            grid.appendChild(btn);
        });
    }

    window.heOpenLibrary = function(inputId, kind, previewImgId) {
        heLibCtx = { inputId: inputId, kind: kind, previewImgId: previewImgId || '' };
        var title = document.getElementById('heLibTitle');
        if (title) title.textContent = (kind === 'video') ? 'Elegir video del servidor' : 'Elegir foto de /Uploads';
        var search = document.getElementById('heLibSearch');
        if (search) search.value = '';
        renderLibraryItems('');
        var modal = document.getElementById('heMediaLibraryModal');
        if (modal) modal.classList.add('is-open');
    };

    window.heFilterLibrary = function() {
        var search = document.getElementById('heLibSearch');
        renderLibraryItems(search ? search.value : '');
    };

    window.heCloseLibrary = function() {
        var modal = document.getElementById('heMediaLibraryModal');
        if (modal) modal.classList.remove('is-open');
    };

    window.heConfirmReset = function() {
        if (confirm('¿Restaurar todos los textos, fotos, video y orden del Home a los valores originales?')) {
            document.getElementById('homeResetForm').submit();
        }
    };

    var libModal = document.getElementById('heMediaLibraryModal');
    if (libModal) {
        libModal.addEventListener('click', function(e) {
            if (e.target === libModal) heCloseLibrary();
        });
    }
})();
</script>
