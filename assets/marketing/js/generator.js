/* ============================================================
   ARRABBIATA — assets/marketing/js/generator.js
   Controlador principal del generador de publicaciones para Instagram.
   Conecta $__pzData, controles, previsualización y persistencia.
   ============================================================ */
(function () {
  'use strict';

  var MANIFEST = window.RRBB_MARKETING_MANIFEST || {};
  var CSRF     = window.RRBB_MARKETING_CSRF || '';
  var API      = {
    load:  'api/marketing/load.php',
    save:  'api/marketing/save.php',
    del:   'api/marketing/delete.php',
    proxy: 'api/marketing/proxy_image.php'
  };

  var modal = document.getElementById('mkt-modal');
  if (!modal || !window.RRBBRenderer || !window.RRBBPhotoControls) return;
  if (modal.parentNode !== document.body) {
    document.body.appendChild(modal);
  }

  var canvas   = document.getElementById('mkt-preview-canvas');
  var statusEl = document.getElementById('mkt-status');

  var currentPizza           = null;
  var currentSavedId         = 0;
  var userToggledDescription = false;
  var savedItems             = [];
  var sourceBlobFile         = null; // File subido desde el dispositivo (si corresponde)
  var assets                 = { photo: null, logo: null };
  var state                  = createDefaultState();
  var rafId                  = 0;
  var imageCache             = new Map();

  function $(id) { return document.getElementById(id); }

  function getTemplateDefaultShow(tplId) {
    var tpls = Array.isArray(MANIFEST.templates) ? MANIFEST.templates : [];
    for (var i = 0; i < tpls.length; i++) {
      if (tpls[i] && tpls[i].id === tplId && tpls[i].default_show) {
        return tpls[i].default_show;
      }
    }
    if (tplId === 'ingredients') return { description: false, ingredients: true };
    return { description: true };
  }

  function createDefaultState() {
    var d = MANIFEST.defaults || {};
    return {
      template_id: d.template_id || 'hero',
      format: d.format || 'story',
      color_variant: d.color_variant || 'dark',
      photo_source: 'auto',
      photo_url: '',
      logo_url: MANIFEST.defaultLogo || '/Uploads/logolindo.png',
      jpg_quality: Number(d.jpg_quality || 0.92),
      show: Object.assign({
        logo: true,
        edition: true,
        subtitle: true,
        description: true,
        ingredients: true,
        price: false,
        cta: true
      }, d.show || {}),
      text: {
        name: '',
        subtitle: 'Pizza de la semana',
        edition: '',
        description: '',
        ingredients: [],
        price: '',
        cta: MANIFEST.defaultCta || 'arrabbiata.com.ar'
      },
      photo: window.RRBBPhotoControls.neutralPhoto(),
      effects: window.RRBBPhotoControls.neutralEffects()
    };
  }

  function showStatus(msg, kind) {
    if (!statusEl) return;
    if (!msg) {
      statusEl.className = 'mkt-status';
      statusEl.textContent = '';
      return;
    }
    statusEl.className = 'mkt-status is-visible ' + (kind === 'ok' ? 'is-ok' : (kind === 'err' ? 'is-err' : 'is-info'));
    statusEl.textContent = msg;
  }

  function scheduleRender() {
    if (rafId) cancelAnimationFrame(rafId);
    rafId = requestAnimationFrame(function () {
      rafId = 0;
      window.RRBBRenderer.renderToCanvas(canvas, state, assets);
    });
  }

  function isExternalHttpUrl(url) {
    if (!url || !/^https?:\/\//i.test(url)) return false;
    try {
      var u = new URL(url, window.location.href);
      return u.origin !== window.location.origin;
    } catch (_) {
      return false;
    }
  }

  function loadImageSafe(url) {
    return new Promise(function (resolve, reject) {
      if (!url) { resolve(null); return; }
      var fetchUrl = url;
      var isDataOrBlob = url.indexOf('data:') === 0 || url.indexOf('blob:') === 0;
      if (!isDataOrBlob && isExternalHttpUrl(url)) {
        fetchUrl = API.proxy + '?url=' + encodeURIComponent(url);
      }
      if (imageCache.has(fetchUrl)) {
        resolve(imageCache.get(fetchUrl));
        return;
      }
      var img = new Image();
      if (!isDataOrBlob) img.crossOrigin = 'anonymous';
      img.onload = function () {
        imageCache.set(fetchUrl, img);
        resolve(img);
      };
      img.onerror = function () {
        reject(new Error('No se pudo cargar la imagen: ' + url));
      };
      img.src = fetchUrl;
    });
  }

  function loadPhoto(url) {
    if (!url) {
      assets.photo = null;
      scheduleRender();
      return Promise.resolve();
    }
    showStatus('Cargando fotografía…', 'info');
    return loadImageSafe(url)
      .then(function (img) {
        assets.photo = img;
        showStatus('');
        scheduleRender();
      })
      .catch(function (err) {
        assets.photo = null;
        scheduleRender();
        showStatus(err.message || 'No se pudo cargar la fotografía.', 'err');
      });
  }

  function loadLogo(url) {
    return loadImageSafe(url || MANIFEST.defaultLogo || '/Uploads/logolindo.png')
      .then(function (img) {
        assets.logo = img;
        scheduleRender();
      })
      .catch(function () {
        assets.logo = null;
        scheduleRender();
      });
  }

  function formatPrice(val) {
    if (val === null || val === undefined || val === '') return '';
    var num = Number(val);
    if (!isFinite(num) || num <= 0) return String(val);
    return '$' + Math.round(num).toLocaleString('es-AR');
  }

  function formatEditionShort(p) {
    if (!p) return '';
    var num = p.week_num ? ('ED. ' + p.week_num) : '';
    var ws = p.week_start || '';
    var we = p.week_end || '';
    if (ws && we && /^\d{4}-\d{2}-\d{2}$/.test(ws) && /^\d{4}-\d{2}-\d{2}$/.test(we)) {
      var sp = ws.split('-');
      var ep = we.split('-');
      var dateStr = sp[2] + '/' + sp[1] + ' – ' + ep[2] + '/' + ep[1];
      return num ? (num + ' · ' + dateStr) : dateStr;
    }
    return p.week || num;
  }

  function populatePhotoSources(p, frozenPath) {
    var sel = $('mkt-photo-source');
    if (!sel) return;
    sel.innerHTML = '';

    var opts = [];
    if (frozenPath) {
      opts.push({ val: 'frozen:' + frozenPath, label: '📸 Copia congelada de esta versión' });
    }
    if (p.img_db) {
      opts.push({ val: 'db:' + p.img_db, label: '🗄️ Foto de la Base de Datos' });
    }
    if (p.img_json && p.img_json !== p.img_db) {
      opts.push({ val: 'json:' + p.img_json, label: '📄 Foto del JSON histórico' });
    }
    if (!opts.length && p.img) {
      opts.push({ val: 'auto:' + p.img, label: '🖼️ Foto disponible' });
    }
    if (sourceBlobFile && state.photo_source === 'upload') {
      opts.push({ val: 'upload:', label: '💻 Archivo subido: ' + sourceBlobFile.name });
    }
    opts.push({ val: 'none:', label: '— Sin fotografía —' });

    opts.forEach(function (o) {
      var el = document.createElement('option');
      el.value = o.val;
      el.textContent = o.label;
      sel.appendChild(el);
    });

    if (frozenPath) {
      sel.value = 'frozen:' + frozenPath;
    } else if (opts.length > 1) {
      sel.selectedIndex = 0;
    }
  }

  function syncUiFromState() {
    // Plantillas
    modal.querySelectorAll('[data-mkt-template]').forEach(function (b) {
      b.classList.toggle('is-active', b.getAttribute('data-mkt-template') === state.template_id);
    });
    // Formatos (tanto en config como en quick pills del preview)
    modal.querySelectorAll('[data-mkt-format]').forEach(function (b) {
      b.classList.toggle('is-active', b.getAttribute('data-mkt-format') === state.format);
    });
    // Variantes de color
    modal.querySelectorAll('[data-mkt-variant]').forEach(function (b) {
      b.classList.toggle('is-active', b.getAttribute('data-mkt-variant') === state.color_variant);
    });

    // Textos
    $('mkt-txt-name').value = state.text.name || '';
    $('mkt-txt-subtitle').value = state.text.subtitle || '';
    $('mkt-txt-edition').value = state.text.edition || '';
    $('mkt-txt-desc').value = state.text.description || '';
    $('mkt-txt-ing').value = (state.text.ingredients || []).join(', ');
    $('mkt-txt-price').value = state.text.price || '';
    $('mkt-txt-cta').value = state.text.cta || '';

    // Visibilidad
    $('mkt-show-logo').checked = !!state.show.logo;
    $('mkt-show-edition').checked = !!state.show.edition;
    $('mkt-show-subtitle').checked = !!state.show.subtitle;
    $('mkt-show-desc').checked = !!state.show.description;
    $('mkt-show-ing').checked = !!state.show.ingredients;
    $('mkt-show-price').checked = !!state.show.price;
    $('mkt-show-cta').checked = !!state.show.cta;

    // Encuadre
    $('mkt-zoom').value = state.photo.zoom;
    $('mkt-pan-x').value = state.photo.panX;
    $('mkt-pan-y').value = state.photo.panY;
    $('mkt-zoom-val').textContent = Math.round(state.photo.zoom * 100) + '%';
    $('mkt-panx-val').textContent = Math.round(state.photo.panX) + '%';
    $('mkt-pany-val').textContent = Math.round(state.photo.panY) + '%';

    // Efectos
    $('mkt-fx-brightness').value = state.effects.brightness;
    $('mkt-fx-contrast').value = state.effects.contrast;
    $('mkt-fx-saturation').value = state.effects.saturation;
    $('mkt-fx-warmth').value = state.effects.warmth;
    $('mkt-fx-vignette').value = state.effects.vignette;
    $('mkt-fx-editorial').value = state.effects.editorial;
    $('mkt-fx-scrim').value = state.effects.scrim;
    $('mkt-fx-brightness-val').textContent = state.effects.brightness + '%';
    $('mkt-fx-contrast-val').textContent = state.effects.contrast + '%';
    $('mkt-fx-saturation-val').textContent = state.effects.saturation + '%';
    $('mkt-fx-warmth-val').textContent = (state.effects.warmth > 0 ? '+' : '') + state.effects.warmth;
    $('mkt-fx-vignette-val').textContent = state.effects.vignette + '%';
    $('mkt-fx-editorial-val').textContent = state.effects.editorial + '%';
    $('mkt-fx-scrim-val').textContent = state.effects.scrim + '%';

    // Calidad JPG
    $('mkt-jpg-quality').value = Math.round(state.jpg_quality * 100);
    $('mkt-jpg-quality-val').textContent = Math.round(state.jpg_quality * 100) + '%';

    // Botón sobrescribir / versión actual
    var updBtn = $('mkt-btn-overwrite');
    if (updBtn) {
      updBtn.style.display = currentSavedId > 0 ? 'inline-flex' : 'none';
    }
  }

  function renderSavedList() {
    var box = $('mkt-saved-list');
    if (!box) return;
    box.innerHTML = '';

    if (!savedItems.length) {
      box.innerHTML = '<p class="mkt-empty-msg">Todavía no hay publicaciones guardadas para esta edición.</p>';
      return;
    }

    var tplLabels = { hero: 'Foto protagonista', editorial: 'Banda editorial', ingredients: 'Con ingredientes' };
    var fmtLabels = { story: 'Story', feed: 'Feed 4:5', square: 'Cuadrado' };

    savedItems.forEach(function (it) {
      var card = document.createElement('div');
      card.className = 'mkt-saved-item' + (it.id === currentSavedId ? ' is-selected' : '');

      var img = document.createElement('img');
      img.className = 'mkt-saved-thumb';
      img.src = it.output_path || it.source_photo_path || '';
      img.alt = it.source_name || '';

      var meta = document.createElement('div');
      meta.className = 'mkt-saved-meta';

      var title = document.createElement('b');
      title.textContent = (fmtLabels[it.format] || it.format) + ' · ' + (tplLabels[it.template_id] || it.template_id);

      var dt = document.createElement('small');
      dt.textContent = (it.updated_at || it.created_at || '').slice(0, 16).replace('T', ' ');

      var acts = document.createElement('div');
      acts.className = 'mkt-saved-actions';

      var bLoad = document.createElement('button');
      bLoad.type = 'button';
      bLoad.className = 'mkt-btn mkt-btn-sm';
      bLoad.textContent = 'Abrir';
      bLoad.addEventListener('click', function () { applySavedItem(it, false); });

      var bDup = document.createElement('button');
      bDup.type = 'button';
      bDup.className = 'mkt-btn mkt-btn-sm';
      bDup.textContent = 'Duplicar';
      bDup.addEventListener('click', function () { applySavedItem(it, true); });

      var bDel = document.createElement('button');
      bDel.type = 'button';
      bDel.className = 'mkt-btn mkt-btn-sm mkt-btn-danger';
      bDel.textContent = 'Borrar';
      bDel.addEventListener('click', function () { deleteSavedItem(it); });

      acts.appendChild(bLoad);
      acts.appendChild(bDup);
      acts.appendChild(bDel);

      meta.appendChild(title);
      meta.appendChild(dt);
      meta.appendChild(acts);

      card.appendChild(img);
      card.appendChild(meta);
      box.appendChild(card);
    });
  }

  function applySavedItem(it, asDuplicate) {
    if (!it || !currentPizza) return;
    currentSavedId = asDuplicate ? 0 : it.id;
    userToggledDescription = true;
    sourceBlobFile = null;

    var cfg = it.config || {};
    state = createDefaultState();
    state.template_id = it.template_id || cfg.template_id || 'hero';
    state.format = it.format || cfg.format || 'story';
    state.color_variant = cfg.color_variant || 'dark';
    state.jpg_quality = Number(cfg.jpg_quality || 0.92);
    state.show = Object.assign(state.show, cfg.show || {});
    state.text = Object.assign(state.text, cfg.text || {});
    state.photo = Object.assign(window.RRBBPhotoControls.neutralPhoto(), cfg.photo || {});
    state.effects = Object.assign(window.RRBBPhotoControls.neutralEffects(), cfg.effects || {});
    state.photo_url = it.source_photo_path || cfg.photo_url || currentPizza.img || '';
    state.photo_source = it.source_photo_path ? 'frozen' : 'auto';

    populatePhotoSources(currentPizza, it.source_photo_path || '');
    syncUiFromState();
    renderSavedList();
    loadPhoto(state.photo_url);
    showStatus(asDuplicate ? 'Copia cargada como nueva variante (sin guardar).' : 'Publicación recuperada.', 'ok');
  }

  function loadSavedList(entryKey) {
    if (!entryKey) {
      savedItems = [];
      renderSavedList();
      return;
    }
    fetch(API.load + '?entry_key=' + encodeURIComponent(entryKey), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d && d.ok && Array.isArray(d.items)) {
          savedItems = d.items;
        } else {
          savedItems = [];
        }
        renderSavedList();
      })
      .catch(function () {
        savedItems = [];
        renderSavedList();
      });
  }

  function deleteSavedItem(it) {
    if (!it || !currentPizza) return;
    if (!window.confirm('¿Eliminar esta versión guardada? La edición histórica y la foto original no se borran.')) {
      return;
    }
    var fd = new FormData();
    fd.append('csrf_token', CSRF);
    fd.append('id', String(it.id));
    fd.append('entry_key', currentPizza.entry_key);

    fetch(API.del, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d || !d.ok) throw new Error((d && d.error) || 'No se pudo eliminar.');
        savedItems = savedItems.filter(function (x) { return x.id !== it.id; });
        if (currentSavedId === it.id) currentSavedId = 0;
        syncUiFromState();
        renderSavedList();
        showStatus('Versión eliminada.', 'ok');
      })
      .catch(function (err) {
        showStatus(err.message || 'Error al eliminar.', 'err');
      });
  }

  function buildDownloadFilename(ext, fmtOverride) {
    var fmt = fmtOverride || state.format;
    var slug = String((currentPizza && currentPizza.entry_key) || 'pizza')
      .toLowerCase()
      .replace(/[^a-z0-9\-_]+/g, '-');
    return 'arrabbiata-' + slug + '-' + fmt + '-' + state.template_id + '.' + ext;
  }

  function downloadExport(mime, fmtOverride) {
    var ext = mime === 'image/jpeg' ? 'jpg' : 'png';
    var targetFmt = fmtOverride || state.format;
    var renderState = fmtOverride ? Object.assign({}, state, { format: fmtOverride }) : state;
    showStatus('Generando ' + targetFmt.toUpperCase() + ' (' + ext.toUpperCase() + ') en resolución completa…', 'info');
    return window.RRBBRenderer.exportBlob(renderState, assets, mime, state.jpg_quality)
      .then(function (blob) {
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = buildDownloadFilename(ext, targetFmt);
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 4000);
        showStatus('Descarga lista (' + targetFmt.toUpperCase() + ' · ' + ext.toUpperCase() + ' · ' + Math.round(blob.size / 1024) + ' KB).', 'ok');
      })
      .catch(function (err) {
        showStatus(err.message || 'Error al exportar.', 'err');
      });
  }

  function downloadAllFormats() {
    var btn = $('mkt-btn-dl-pack');
    if (btn) btn.disabled = true;
    var fmts = ['story', 'feed', 'square'];
    var chain = Promise.resolve();
    fmts.forEach(function (fmt) {
      chain = chain.then(function () {
        return downloadExport('image/png', fmt);
      }).then(function () {
        return new Promise(function (r) { setTimeout(r, 250); });
      });
    });
    chain
      .then(function () { showStatus('Se descargaron los 3 formatos (Story, Feed 4:5 y Cuadrado) ✓', 'ok'); })
      .finally(function () { if (btn) btn.disabled = false; });
  }

  function saveCreative(overwriteExisting) {
    if (!currentPizza || !currentPizza.entry_key) {
      showStatus('Esta edición no tiene clave histórica válida.', 'err');
      return;
    }
    var saveMimeEl = $('mkt-save-mime');
    var mime = (saveMimeEl && saveMimeEl.value === 'image/jpeg') ? 'image/jpeg' : 'image/png';
    var ext  = mime === 'image/jpeg' ? 'jpg' : 'png';
    var saveBtn = $('mkt-btn-save');
    var ovBtn = $('mkt-btn-overwrite');
    if (saveBtn) saveBtn.disabled = true;
    if (ovBtn) ovBtn.disabled = true;
    showStatus('Guardando publicación y congelando fotografía…', 'info');

    window.RRBBRenderer.exportBlob(state, assets, mime, state.jpg_quality)
      .then(function (blob) {
        var fd = new FormData();
        fd.append('csrf_token', CSRF);
        fd.append('entry_key', currentPizza.entry_key);
        fd.append('source_year', String(currentPizza.year || new Date().getFullYear()));
        fd.append('source_week_start', currentPizza.week_start || '');
        fd.append('source_name', currentPizza.name || '');
        fd.append('template_id', state.template_id);
        fd.append('format', state.format);
        fd.append('config_json', JSON.stringify({
          color_variant: state.color_variant,
          jpg_quality: state.jpg_quality,
          show: state.show,
          text: state.text,
          photo: state.photo,
          effects: state.effects,
          photo_url: state.photo_source === 'upload' ? '' : state.photo_url
        }));
        fd.append('output_file', blob, 'creative.' + ext);

        if (overwriteExisting && currentSavedId > 0) {
          fd.append('creative_id', String(currentSavedId));
          fd.append('confirm_overwrite', '1');
        }
        if (sourceBlobFile) {
          fd.append('source_photo_file', sourceBlobFile, sourceBlobFile.name);
        } else if (state.photo_url && state.photo_url.indexOf('blob:') !== 0 && state.photo_url.indexOf('data:') !== 0) {
          fd.append('source_photo_url', state.photo_url);
        }

        return fetch(API.save, { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { return r.json(); });
      })
      .then(function (d) {
        if (!d || !d.ok) throw new Error((d && d.error) || 'No se pudo guardar.');
        currentSavedId = d.item.id;
        if (overwriteExisting) {
          savedItems = savedItems.map(function (x) { return x.id === d.item.id ? d.item : x; });
        } else {
          savedItems.unshift(d.item);
        }
        if (d.item.source_photo_path) {
          populatePhotoSources(currentPizza, d.item.source_photo_path);
          state.photo_url = d.item.source_photo_path;
        }
        syncUiFromState();
        renderSavedList();
        showStatus(overwriteExisting ? 'Versión actualizada ✓' : 'Publicación guardada ✓', 'ok');
      })
      .catch(function (err) {
        showStatus(err.message || 'Error al guardar.', 'err');
      })
      .finally(function () {
        if (saveBtn) saveBtn.disabled = false;
        if (ovBtn) ovBtn.disabled = false;
      });
  }

  function openGenerator(pizza) {
    if (!pizza) return;
    currentPizza = pizza;
    currentSavedId = 0;
    userToggledDescription = false;
    sourceBlobFile = null;
    state = createDefaultState();

    var tplDefaults = getTemplateDefaultShow(state.template_id);
    if (typeof tplDefaults.description === 'boolean') {
      state.show.description = tplDefaults.description;
    }

    state.text.name = pizza.name || '';
    state.text.edition = formatEditionShort(pizza);
    state.text.description = pizza.desc || '';
    state.text.ingredients = Array.isArray(pizza.ing) ? pizza.ing.slice() : [];
    state.text.price = formatPrice(pizza.price);
    state.photo_url = pizza.img_db || pizza.img_json || pizza.img || '';

    $('mkt-header-title').textContent = pizza.name || 'Publicaciones para Instagram';
    $('mkt-header-sub').textContent = (pizza.week || '') + (pizza.entry_key ? (' · ' + pizza.entry_key) : '');
    var descHintEl = $('mkt-desc-source-hint');
    if (descHintEl) {
      if (pizza.desc_source === 'carta') {
        descHintEl.textContent = '· desde la Carta';
      } else if (pizza.desc_source === 'json') {
        descHintEl.textContent = '· desde archivo histórico';
      } else {
        descHintEl.textContent = '';
      }
    }

    populatePhotoSources(pizza, '');
    syncUiFromState();
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';

    // Default mobile tab: preview
    setMobileTab('preview');

    window.RRBBRenderer.ensureFontsLoaded().then(function () {
      scheduleRender();
    });
    loadLogo(state.logo_url);
    loadPhoto(state.photo_url);
    loadSavedList(pizza.entry_key);
  }

  function closeGenerator() {
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
  }

  function setMobileTab(tab) {
    modal.querySelectorAll('[data-mkt-mtab]').forEach(function (b) {
      b.classList.toggle('is-active', b.getAttribute('data-mkt-mtab') === tab);
    });
    modal.querySelectorAll('[data-mkt-panel]').forEach(function (p) {
      p.classList.toggle('is-mobile-active', p.getAttribute('data-mkt-panel') === tab);
    });
  }

  function bindEvents() {
    $('mkt-close').addEventListener('click', closeGenerator);
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && modal.classList.contains('is-open')) {
        closeGenerator();
      }
    });

    modal.querySelectorAll('[data-mkt-mtab]').forEach(function (b) {
      b.addEventListener('click', function () { setMobileTab(b.getAttribute('data-mkt-mtab')); });
    });

    modal.querySelectorAll('[data-mkt-template]').forEach(function (b) {
      b.addEventListener('click', function () {
        state.template_id = b.getAttribute('data-mkt-template');
        if (!userToggledDescription) {
          var ds = getTemplateDefaultShow(state.template_id);
          if (typeof ds.description === 'boolean') {
            state.show.description = ds.description;
          }
        }
        syncUiFromState();
        scheduleRender();
      });
    });

    modal.querySelectorAll('[data-mkt-format]').forEach(function (b) {
      b.addEventListener('click', function () {
        state.format = b.getAttribute('data-mkt-format');
        syncUiFromState();
        scheduleRender();
      });
    });

    modal.querySelectorAll('[data-mkt-variant]').forEach(function (b) {
      b.addEventListener('click', function () {
        state.color_variant = b.getAttribute('data-mkt-variant');
        syncUiFromState();
        scheduleRender();
      });
    });

    // Selector de foto
    $('mkt-photo-source').addEventListener('change', function () {
      var val = this.value || '';
      var idx = val.indexOf(':');
      var kind = idx >= 0 ? val.slice(0, idx) : 'none';
      var url  = idx >= 0 ? val.slice(idx + 1) : '';
      state.photo_source = kind;
      if (kind !== 'upload') {
        sourceBlobFile = null;
        state.photo_url = url;
        loadPhoto(url);
      }
    });

    // Subida de foto local para usar en esta pieza sin tocar BD/JSON
    $('mkt-photo-upload').addEventListener('change', function () {
      var f = this.files && this.files[0];
      if (!f) return;
      if (f.size > 10 * 1024 * 1024) {
        showStatus('La imagen supera el máximo permitido (10 MB).', 'err');
        return;
      }
      sourceBlobFile = f;
      state.photo_source = 'upload';
      var objUrl = URL.createObjectURL(f);
      state.photo_url = objUrl;
      populatePhotoSources(currentPizza || {}, '');
      $('mkt-photo-source').value = 'upload:';
      loadPhoto(objUrl);
    });

    // Logo personalizado opcional
    var logoUploadEl = $('mkt-logo-upload');
    var logoResetEl  = $('mkt-reset-logo');
    if (logoUploadEl) {
      logoUploadEl.addEventListener('change', function () {
        var f = this.files && this.files[0];
        if (!f) return;
        if (f.size > 5 * 1024 * 1024) {
          showStatus('El logo supera el máximo permitido (5 MB).', 'err');
          return;
        }
        var objUrl = URL.createObjectURL(f);
        state.logo_url = objUrl;
        if (logoResetEl) logoResetEl.style.display = 'inline-flex';
        loadLogo(objUrl);
      });
    }
    if (logoResetEl) {
      logoResetEl.addEventListener('click', function () {
        if (logoUploadEl) logoUploadEl.value = '';
        state.logo_url = MANIFEST.defaultLogo || '/Uploads/logolindo.png';
        logoResetEl.style.display = 'none';
        loadLogo(state.logo_url);
      });
    }

    // Textos
    function bindText(id, setter) {
      $(id).addEventListener('input', function () {
        setter(this.value);
        scheduleRender();
      });
    }
    bindText('mkt-txt-name', function (v) { state.text.name = v; });
    bindText('mkt-txt-subtitle', function (v) { state.text.subtitle = v; });
    bindText('mkt-txt-edition', function (v) { state.text.edition = v; });
    bindText('mkt-txt-desc', function (v) { state.text.description = v; });
    bindText('mkt-txt-price', function (v) { state.text.price = v; });
    bindText('mkt-txt-cta', function (v) { state.text.cta = v; });
    bindText('mkt-txt-ing', function (v) {
      state.text.ingredients = v.split(/[,;\r\n]+/).map(function (s) { return s.trim(); }).filter(Boolean);
    });

    // Visibilidad
    function bindToggle(id, key) {
      $(id).addEventListener('change', function () {
        if (key === 'description') {
          userToggledDescription = true;
        }
        state.show[key] = this.checked;
        scheduleRender();
      });
    }
    bindToggle('mkt-show-logo', 'logo');
    bindToggle('mkt-show-edition', 'edition');
    bindToggle('mkt-show-subtitle', 'subtitle');
    bindToggle('mkt-show-desc', 'description');
    bindToggle('mkt-show-ing', 'ingredients');
    bindToggle('mkt-show-price', 'price');
    bindToggle('mkt-show-cta', 'cta');

    // Encuadre
    $('mkt-zoom').addEventListener('input', function () {
      state.photo.zoom = Number(this.value);
      $('mkt-zoom-val').textContent = Math.round(state.photo.zoom * 100) + '%';
      scheduleRender();
    });
    $('mkt-pan-x').addEventListener('input', function () {
      state.photo.panX = Number(this.value);
      $('mkt-panx-val').textContent = Math.round(state.photo.panX) + '%';
      scheduleRender();
    });
    $('mkt-pan-y').addEventListener('input', function () {
      state.photo.panY = Number(this.value);
      $('mkt-pany-val').textContent = Math.round(state.photo.panY) + '%';
      scheduleRender();
    });
    $('mkt-reset-photo').addEventListener('click', function () {
      state.photo = window.RRBBPhotoControls.neutralPhoto();
      syncUiFromState();
      scheduleRender();
    });

    // Efectos
    function bindFx(id, valId, key, suffix, plusSign) {
      $(id).addEventListener('input', function () {
        var n = Number(this.value);
        state.effects[key] = n;
        $(valId).textContent = (plusSign && n > 0 ? '+' : '') + n + suffix;
        scheduleRender();
      });
    }
    bindFx('mkt-fx-brightness', 'mkt-fx-brightness-val', 'brightness', '%', false);
    bindFx('mkt-fx-contrast', 'mkt-fx-contrast-val', 'contrast', '%', false);
    bindFx('mkt-fx-saturation', 'mkt-fx-saturation-val', 'saturation', '%', false);
    bindFx('mkt-fx-warmth', 'mkt-fx-warmth-val', 'warmth', '', true);
    bindFx('mkt-fx-vignette', 'mkt-fx-vignette-val', 'vignette', '%', false);
    bindFx('mkt-fx-editorial', 'mkt-fx-editorial-val', 'editorial', '%', false);
    bindFx('mkt-fx-scrim', 'mkt-fx-scrim-val', 'scrim', '%', false);
    $('mkt-reset-fx').addEventListener('click', function () {
      state.effects = window.RRBBPhotoControls.neutralEffects();
      syncUiFromState();
      scheduleRender();
    });

    // Calidad JPG
    $('mkt-jpg-quality').addEventListener('input', function () {
      state.jpg_quality = Number(this.value) / 100;
      $('mkt-jpg-quality-val').textContent = this.value + '%';
    });

    // Acciones
    $('mkt-btn-dl-png').addEventListener('click', function () { downloadExport('image/png'); });
    $('mkt-btn-dl-jpg').addEventListener('click', function () { downloadExport('image/jpeg'); });
    var packBtn = $('mkt-btn-dl-pack');
    if (packBtn) packBtn.addEventListener('click', downloadAllFormats);
    $('mkt-btn-save').addEventListener('click', function () { saveCreative(false); });
    $('mkt-btn-overwrite').addEventListener('click', function () {
      if (window.confirm('¿Sobrescribir la versión guardada seleccionada?')) {
        saveCreative(true);
      }
    });

    // Drag / rueda / pinch sobre el canvas
    window.RRBBPhotoControls.attachCanvasControls(
      canvas,
      function () { return state; },
      function (patch) {
        if (typeof patch.zoom === 'number') state.photo.zoom = patch.zoom;
        if (typeof patch.panX === 'number') state.photo.panX = patch.panX;
        if (typeof patch.panY === 'number') state.photo.panY = patch.panY;
        syncUiFromState();
        scheduleRender();
      }
    );
  }

  bindEvents();

  window.RRBBMarketing = {
    open: openGenerator,
    close: closeGenerator
  };
})();
