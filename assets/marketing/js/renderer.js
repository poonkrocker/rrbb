/* ============================================================
   ARRABBIATA — assets/marketing/js/renderer.js
   Renderizador Canvas 2D exacto en píxeles para Instagram.
   Formatos: Story (1080×1920), Feed 4:5 (1080×1350), Cuadrado (1080×1080).
   Plantillas: hero (Foto protagonista), editorial (Banda editorial),
               ingredients (Con ingredientes).
   ============================================================ */
(function (global) {
  'use strict';

  var FORMATS = {
    story:  { width: 1080, height: 1920, ratio: '9:16', label: 'Story' },
    feed:   { width: 1080, height: 1350, ratio: '4:5',  label: 'Feed vertical' },
    square: { width: 1080, height: 1080, ratio: '1:1',  label: 'Cuadrado' }
  };

  var VARIANTS = {
    dark: {
      accent: '#CC1414',
      bg: '#2B1A0A',
      band: '#2B1A0A',
      text: '#F8F6F2',
      muted: '#F0E6D0',
      ochre: '#D4B483',
      chipBg: 'rgba(240,230,208,0.14)',
      chipBorder: 'rgba(212,180,131,0.55)',
      chipText: '#F8F6F2',
      scrimRgb: '43,26,10'
    },
    cream: {
      accent: '#CC1414',
      bg: '#F0E6D0',
      band: '#F0E6D0',
      text: '#2B1A0A',
      muted: '#5B4331',
      ochre: '#B8955A',
      chipBg: 'rgba(204,20,20,0.08)',
      chipBorder: 'rgba(204,20,20,0.35)',
      chipText: '#2B1A0A',
      scrimRgb: '240,230,208'
    },
    red: {
      accent: '#F0E6D0',
      bg: '#CC1414',
      band: '#CC1414',
      text: '#F8F6F2',
      muted: '#F0E6D0',
      ochre: '#D4B483',
      chipBg: 'rgba(43,26,10,0.22)',
      chipBorder: 'rgba(240,230,208,0.55)',
      chipText: '#F8F6F2',
      scrimRgb: '120,12,12'
    }
  };

  var FONT_DISPLAY = "'Alberdini', Georgia, serif";
  var FONT_BODY    = "'DM Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif";

  function clamp(v, min, max) {
    return Math.max(min, Math.min(max, v));
  }

  function ensureFontsLoaded() {
    if (!document.fonts || !document.fonts.ready) {
      return Promise.resolve();
    }
    var loads = [];
    try {
      loads.push(document.fonts.load('400 72px "Alberdini"'));
      loads.push(document.fonts.load('500 32px "DM Sans"'));
      loads.push(document.fonts.load('700 32px "DM Sans"'));
    } catch (_) {}
    return Promise.allSettled(loads).then(function () {
      return document.fonts.ready;
    }).catch(function () {});
  }

  function buildFilterString(fx) {
    if (!fx) return 'none';
    var b = Number(fx.brightness ?? 100);
    var c = Number(fx.contrast ?? 100);
    var s = Number(fx.saturation ?? 100);
    var ed = Number(fx.editorial ?? 0);
    var warm = Number(fx.warmth ?? 0);

    var parts = [];
    if (b !== 100) parts.push('brightness(' + b + '%)');
    if (c !== 100) parts.push('contrast(' + c + '%)');
    if (s !== 100) parts.push('saturate(' + s + '%)');
    if (ed > 0) {
      parts.push('contrast(' + Math.round(100 + ed * 0.16) + '%)');
      parts.push('saturate(' + Math.round(100 - ed * 0.22) + '%)');
      parts.push('sepia(' + Math.round(ed * 0.18) + '%)');
    }
    if (warm > 0) {
      parts.push('sepia(' + Math.round(warm * 0.28) + '%)');
    }
    return parts.length ? parts.join(' ') : 'none';
  }

  function drawCoverPhoto(ctx, img, box, photoCfg, fx) {
    ctx.save();
    ctx.beginPath();
    ctx.rect(box.x, box.y, box.w, box.h);
    ctx.clip();

    if (!img || !img.naturalWidth || !img.naturalHeight) {
      // Fondo neutro elegante si no hay foto
      ctx.fillStyle = '#3B2614';
      ctx.fillRect(box.x, box.y, box.w, box.h);
      ctx.fillStyle = 'rgba(240,230,208,0.6)';
      ctx.font = '600 32px ' + FONT_BODY;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText('Sin fotografía seleccionada', box.x + box.w / 2, box.y + box.h / 2);
      ctx.restore();
      return;
    }

    var zoom = clamp(Number((photoCfg && photoCfg.zoom) || 1), 1, 3.2);
    var panX = clamp(Number((photoCfg && photoCfg.panX) || 0), -100, 100) / 100;
    var panY = clamp(Number((photoCfg && photoCfg.panY) || 0), -100, 100) / 100;

    var imgRatio = img.naturalWidth / img.naturalHeight;
    var boxRatio = box.w / box.h;
    var drawW, drawH;
    if (imgRatio > boxRatio) {
      drawH = box.h * zoom;
      drawW = drawH * imgRatio;
    } else {
      drawW = box.w * zoom;
      drawH = drawW / imgRatio;
    }

    var extraX = Math.max(0, (drawW - box.w) / 2);
    var extraY = Math.max(0, (drawH - box.h) / 2);
    var dx = box.x + (box.w - drawW) / 2 + panX * extraX;
    var dy = box.y + (box.h - drawH) / 2 + panY * extraY;

    var filterStr = buildFilterString(fx);
    if (filterStr !== 'none' && typeof ctx.filter === 'string') {
      ctx.filter = filterStr;
    }
    ctx.drawImage(img, dx, dy, drawW, drawH);
    ctx.filter = 'none';

    // Temperatura fría/cálida sutil (overlay no destructivo)
    var warm = Number((fx && fx.warmth) || 0);
    if (warm !== 0) {
      if (warm > 0) {
        ctx.fillStyle = 'rgba(212, 145, 70, ' + (warm / 100 * 0.16).toFixed(3) + ')';
      } else {
        ctx.fillStyle = 'rgba(90, 145, 220, ' + (Math.abs(warm) / 100 * 0.15).toFixed(3) + ')';
      }
      ctx.fillRect(box.x, box.y, box.w, box.h);
    }

    // Viñeta opcional
    var vig = Number((fx && fx.vignette) || 0);
    if (vig > 0) {
      var cx = box.x + box.w / 2;
      var cy = box.y + box.h / 2;
      var rad = Math.max(box.w, box.h) * 0.72;
      var g = ctx.createRadialGradient(cx, cy, rad * 0.35, cx, cy, rad);
      g.addColorStop(0, 'rgba(0,0,0,0)');
      g.addColorStop(1, 'rgba(20,10,4,' + (vig / 100 * 0.62).toFixed(3) + ')');
      ctx.fillStyle = g;
      ctx.fillRect(box.x, box.y, box.w, box.h);
    }

    ctx.restore();
  }

  function wrapLines(ctx, text, maxWidth, maxLines) {
    var words = String(text || '').trim().split(/\s+/).filter(Boolean);
    if (!words.length) return [];
    var lines = [];
    var cur = '';

    for (var i = 0; i < words.length; i++) {
      var test = cur ? (cur + ' ' + words[i]) : words[i];
      if (ctx.measureText(test).width <= maxWidth) {
        cur = test;
      } else {
        if (cur) lines.push(cur);
        cur = words[i];
        if (maxLines && lines.length >= maxLines - 1) {
          break;
        }
      }
    }
    if (cur) lines.push(cur);
    if (maxLines && lines.length > maxLines) {
      lines = lines.slice(0, maxLines);
    }
    return lines;
  }

  function fitTitleLines(ctx, text, maxWidth, startSize, minSize, maxLines) {
    var size = startSize;
    while (size >= minSize) {
      ctx.font = '400 ' + size + 'px ' + FONT_DISPLAY;
      var words = String(text || '').trim().split(/\s+/).filter(Boolean);
      var lines = [];
      var cur = '';
      var overflow = false;
      for (var i = 0; i < words.length; i++) {
        var w = words[i];
        if (ctx.measureText(w).width > maxWidth) { overflow = true; break; }
        var test = cur ? (cur + ' ' + w) : w;
        if (ctx.measureText(test).width <= maxWidth) {
          cur = test;
        } else {
          if (cur) lines.push(cur);
          cur = w;
        }
      }
      if (cur) lines.push(cur);
      if (!overflow && lines.length <= maxLines) {
        return { size: size, lines: lines };
      }
      size -= 4;
    }
    ctx.font = '400 ' + minSize + 'px ' + FONT_DISPLAY;
    return { size: minSize, lines: wrapLines(ctx, text, maxWidth, maxLines) };
  }

  function drawRoundedRect(ctx, x, y, w, h, r) {
    var rad = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + rad, y);
    ctx.arcTo(x + w, y, x + w, y + h, rad);
    ctx.arcTo(x + w, y + h, x, y + h, rad);
    ctx.arcTo(x, y + h, x, y, rad);
    ctx.arcTo(x, y, x + w, y, rad);
    ctx.closePath();
  }

  function drawBrandMark(ctx, logoImg, x, y, maxW, maxH, variant, align) {
    ctx.save();
    if (logoImg && logoImg.naturalWidth && logoImg.naturalHeight) {
      var ratio = logoImg.naturalWidth / logoImg.naturalHeight;
      var w = maxW;
      var h = w / ratio;
      if (h > maxH) {
        h = maxH;
        w = h * ratio;
      }
      var dx = align === 'center' ? (x - w / 2) : (align === 'right' ? (x - w) : x);
      ctx.drawImage(logoImg, dx, y, w, h);
      ctx.restore();
      return h;
    }
    // Fallback tipográfico oficial Arrabbiata
    ctx.font = '400 42px ' + FONT_DISPLAY;
    ctx.fillStyle = variant.text;
    ctx.textAlign = align || 'left';
    ctx.textBaseline = 'top';
    ctx.fillText('ARRABBIATA', x, y + 6);
    ctx.restore();
    return 52;
  }

  function drawBadge(ctx, text, x, y, bg, color, fontSize, padX, padY) {
    if (!text) return 0;
    ctx.save();
    ctx.font = '700 ' + fontSize + 'px ' + FONT_BODY;
    var tw = ctx.measureText(text).width;
    var bw = tw + padX * 2;
    var bh = fontSize + padY * 2;
    drawRoundedRect(ctx, x, y, bw, bh, bh / 2);
    ctx.fillStyle = bg;
    ctx.fill();
    ctx.fillStyle = color;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'middle';
    ctx.fillText(text, x + padX, y + bh / 2 + 1);
    ctx.restore();
    return bw;
  }

  function drawIngredientChips(ctx, list, x, y, maxW, fontSize, maxRows, chipBg, chipBorder, chipText) {
    var items = (list || []).map(function (s) { return String(s || '').trim(); }).filter(Boolean);
    if (!items.length) return y;
    ctx.save();
    ctx.font = '600 ' + fontSize + 'px ' + FONT_BODY;
    var padX = Math.round(fontSize * 0.72);
    var padY = Math.round(fontSize * 0.42);
    var gapX = 12;
    var gapY = 12;
    var rowH = fontSize + padY * 2;
    var cx = x;
    var cy = y;
    var row = 1;

    for (var i = 0; i < items.length; i++) {
      var label = items[i];
      var tw = ctx.measureText(label).width;
      var cw = Math.min(tw + padX * 2, maxW);
      if (cx > x && cx + cw > x + maxW) {
        if (row >= maxRows) break;
        row++;
        cx = x;
        cy += rowH + gapY;
      }
      drawRoundedRect(ctx, cx, cy, cw, rowH, rowH / 2);
      ctx.fillStyle = chipBg;
      ctx.fill();
      ctx.strokeStyle = chipBorder;
      ctx.lineWidth = 2;
      ctx.stroke();

      ctx.fillStyle = chipText;
      ctx.textAlign = 'left';
      ctx.textBaseline = 'middle';
      ctx.fillText(label, cx + padX, cy + rowH / 2 + 1, cw - padX * 2);
      cx += cw + gapX;
    }
    ctx.restore();
    return cy + rowH;
  }

  function renderHeroTemplate(ctx, W, H, state, assets, v) {
    var isStory = state.format === 'story';
    var isFeed  = state.format === 'feed';
    var padX    = isStory ? 76 : 68;
    var contentW = W - padX * 2;
    var scrimAlpha = clamp(Number((state.effects && state.effects.scrim) ?? 62), 0, 100) / 100;

    // Foto a sangre completa
    drawCoverPhoto(ctx, assets.photo, { x: 0, y: 0, w: W, h: H }, state.photo, state.effects);

    // Scrim superior suave (para logo y edición)
    if (state.show.logo || state.show.edition) {
      var topH = isStory ? 340 : 220;
      var topG = ctx.createLinearGradient(0, 0, 0, topH);
      topG.addColorStop(0, 'rgba(20,10,4,' + (0.62 * Math.max(0.45, scrimAlpha)).toFixed(3) + ')');
      topG.addColorStop(1, 'rgba(20,10,4,0)');
      ctx.fillStyle = topG;
      ctx.fillRect(0, 0, W, topH);
    }

    // Scrim inferior para legibilidad sobre fotos claras u oscuras
    var hasDesc = !!(state.show.description && state.text.description && state.text.description.trim());
    var botStart = hasDesc
      ? (isStory ? H * 0.42 : (isFeed ? H * 0.36 : H * 0.32))
      : (isStory ? H * 0.48 : (isFeed ? H * 0.44 : H * 0.40));
    var botG = ctx.createLinearGradient(0, botStart, 0, H);
    botG.addColorStop(0, 'rgba(' + v.scrimRgb + ',0)');
    botG.addColorStop(0.55, 'rgba(' + v.scrimRgb + ',' + (0.68 * scrimAlpha).toFixed(3) + ')');
    botG.addColorStop(1, 'rgba(' + v.scrimRgb + ',' + (0.94 * Math.max(0.35, scrimAlpha)).toFixed(3) + ')');
    ctx.fillStyle = botG;
    ctx.fillRect(0, botStart, W, H - botStart);

    // Top bar: Logo + Badge edición
    var topY = isStory ? 96 : 58;
    if (state.show.logo) {
      drawBrandMark(ctx, assets.logo, padX, topY, isStory ? 220 : 180, isStory ? 110 : 88, v, 'left');
    }
    if (state.show.edition && state.text.edition) {
      ctx.save();
      var badgeFont = isStory ? 24 : 20;
      ctx.font = '700 ' + badgeFont + 'px ' + FONT_BODY;
      var bw = ctx.measureText(state.text.edition.toUpperCase()).width + 44;
      drawBadge(
        ctx,
        state.text.edition.toUpperCase(),
        W - padX - bw,
        topY + (isStory ? 18 : 10),
        '#CC1414',
        '#F8F6F2',
        badgeFont,
        22,
        12
      );
      ctx.restore();
    }

    // Bloque inferior (calculado desde abajo hacia arriba)
    var textCol = (state.color_variant === 'cream' && scrimAlpha > 0.4) ? '#2B1A0A' : '#F8F6F2';
    var mutedCol = (state.color_variant === 'cream' && scrimAlpha > 0.4) ? '#4A3423' : '#F0E6D0';
    var cursorY = H - (isStory ? 148 : 82);

    // Footer CTA + precio
    if (state.show.cta || (state.show.price && state.text.price)) {
      ctx.save();
      var footFont = isStory ? 26 : 22;
      ctx.font = '600 ' + footFont + 'px ' + FONT_BODY;
      ctx.textBaseline = 'bottom';
      if (state.show.cta && state.text.cta) {
        ctx.fillStyle = '#D4B483';
        ctx.textAlign = 'left';
        ctx.fillText(state.text.cta, padX, cursorY);
      }
      if (state.show.price && state.text.price) {
        ctx.fillStyle = textCol;
        ctx.font = '700 ' + (footFont + 4) + 'px ' + FONT_BODY;
        ctx.textAlign = 'right';
        ctx.fillText(state.text.price, W - padX, cursorY);
      }
      ctx.restore();
      cursorY -= isStory ? 56 : 46;
    }

    // Descripción breve de carta (opcional)
    if (hasDesc) {
      var maxHeroLines = isStory ? 4 : 3;
      var baseDescFont = isStory ? 31 : (isFeed ? 27 : 24);
      var descFont = baseDescFont;
      ctx.save();
      ctx.font = '500 ' + descFont + 'px ' + FONT_BODY;
      var descLines = wrapLines(ctx, state.text.description, contentW - 18, maxHeroLines);
      if (descLines.length >= 4) {
        descFont = baseDescFont - 2;
        ctx.font = '500 ' + descFont + 'px ' + FONT_BODY;
        descLines = wrapLines(ctx, state.text.description, contentW - 18, maxHeroLines);
      }
      var lineH = Math.round(descFont * 1.32);
      var blockH = descLines.length * lineH;
      cursorY -= blockH;
      ctx.fillStyle = (state.color_variant === 'red') ? '#F0E6D0' : '#CC1414';
      drawRoundedRect(ctx, padX, cursorY + 4, 4, Math.max(16, blockH - 8), 2);
      ctx.fill();
      ctx.fillStyle = mutedCol;
      ctx.textAlign = 'left';
      ctx.textBaseline = 'top';
      descLines.forEach(function (ln, idx) {
        ctx.fillText(ln, padX + 18, cursorY + idx * lineH);
      });
      ctx.restore();
      cursorY -= 26;
    }

    // Título principal
    var titleStart = isStory ? 108 : (isFeed ? 92 : 80);
    var titleInfo = fitTitleLines(ctx, state.text.name || 'Pizza de la Semana', contentW, titleStart, 54, 2);
    var titleLH = Math.round(titleInfo.size * 1.04);
    cursorY -= titleInfo.lines.length * titleLH;
    ctx.save();
    ctx.font = '400 ' + titleInfo.size + 'px ' + FONT_DISPLAY;
    ctx.fillStyle = textCol;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'top';
    ctx.shadowColor = 'rgba(0,0,0,0.28)';
    ctx.shadowBlur = 18;
    ctx.shadowOffsetY = 4;
    titleInfo.lines.forEach(function (ln, idx) {
      ctx.fillText(ln, padX, cursorY + idx * titleLH);
    });
    ctx.restore();
    cursorY -= 24;

    // Acento rojo corto
    ctx.fillStyle = '#CC1414';
    drawRoundedRect(ctx, padX, cursorY - 6, isStory ? 110 : 90, 8, 4);
    ctx.fill();
    cursorY -= 26;

    // Subtítulo / kicker
    if (state.show.subtitle && state.text.subtitle) {
      var subFont = isStory ? 28 : 23;
      ctx.save();
      ctx.font = '700 ' + subFont + 'px ' + FONT_BODY;
      ctx.fillStyle = '#D4B483';
      ctx.textAlign = 'left';
      ctx.textBaseline = 'bottom';
      ctx.fillText(state.text.subtitle.toUpperCase(), padX, cursorY);
      ctx.restore();
    }
  }

  function renderEditorialTemplate(ctx, W, H, state, assets, v) {
    var isStory  = state.format === 'story';
    var isFeed   = state.format === 'feed';
    var hasDesc  = !!(state.show.description && state.text.description && state.text.description.trim());
    var bandH    = hasDesc
      ? (isStory ? 610 : (isFeed ? 465 : 385))
      : (isStory ? 540 : (isFeed ? 405 : 330));
    var photoH   = H - bandH;
    var padX     = isStory ? 76 : 64;
    var contentW = W - padX * 2;

    // Fondo
    ctx.fillStyle = v.band;
    ctx.fillRect(0, 0, W, H);

    // Zona foto superior
    drawCoverPhoto(ctx, assets.photo, { x: 0, y: 0, w: W, h: photoH }, state.photo, state.effects);

    // Acento divisorio
    ctx.fillStyle = v.accent;
    ctx.fillRect(0, photoH - 6, W, 12);

    // Logo sobre foto (arriba izquierda) con scrim muy sutil
    if (state.show.logo) {
      var sg = ctx.createLinearGradient(0, 0, 0, 210);
      sg.addColorStop(0, 'rgba(20,10,4,0.45)');
      sg.addColorStop(1, 'rgba(20,10,4,0)');
      ctx.fillStyle = sg;
      ctx.fillRect(0, 0, W, 210);
      drawBrandMark(ctx, assets.logo, padX, isStory ? 84 : 46, isStory ? 190 : 160, isStory ? 96 : 80, { text: '#F8F6F2' }, 'left');
    }

    // Banda inferior
    var y = photoH + (isStory ? 48 : 34);

    if (state.show.edition && state.text.edition) {
      var edFont = isStory ? 24 : 20;
      ctx.save();
      ctx.font = '700 ' + edFont + 'px ' + FONT_BODY;
      ctx.fillStyle = v.ochre;
      ctx.textAlign = 'left';
      ctx.textBaseline = 'top';
      ctx.fillText(state.text.edition.toUpperCase(), padX, y);
      ctx.restore();
      if (state.show.subtitle && state.text.subtitle) {
        ctx.save();
        ctx.font = '600 ' + edFont + 'px ' + FONT_BODY;
        ctx.fillStyle = v.muted;
        ctx.textAlign = 'right';
        ctx.textBaseline = 'top';
        ctx.fillText(state.text.subtitle, W - padX, y);
        ctx.restore();
      }
      y += isStory ? 48 : 36;
    }

    // Título
    var titleInfo = fitTitleLines(ctx, state.text.name || 'Pizza de la Semana', contentW, isStory ? 96 : (isFeed ? 82 : 68), 46, 2);
    var titleLH = Math.round(titleInfo.size * 1.04);
    ctx.save();
    ctx.font = '400 ' + titleInfo.size + 'px ' + FONT_DISPLAY;
    ctx.fillStyle = v.text;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'top';
    titleInfo.lines.forEach(function (ln, idx) {
      ctx.fillText(ln, padX, y + idx * titleLH);
    });
    ctx.restore();
    y += titleInfo.lines.length * titleLH + (isStory ? 20 : 14);

    // Espacio reservado para footer CTA/precio
    var footY        = H - (isStory ? 56 : 32);
    var hasFooter    = !!((state.show.cta && state.text.cta) || (state.show.price && state.text.price));
    var footTopLimit = hasFooter ? (footY - (isStory ? 52 : 40)) : (H - (isStory ? 34 : 24));

    // Descripción breve de carta (opcional, sin colisión con footer)
    if (hasDesc) {
      var availH    = Math.max(0, footTopLimit - y);
      var fontCands = isStory ? [29, 26, 24] : (isFeed ? [25, 23, 21] : [22, 20, 18]);
      var maxLines  = isStory ? 4 : (isFeed ? 4 : 3);
      var chosenFont = fontCands[fontCands.length - 1];
      var chosenLH   = Math.round(chosenFont * 1.30);
      var lines      = [];

      ctx.save();
      for (var fi = 0; fi < fontCands.length; fi++) {
        var fSz = fontCands[fi];
        var lhTest = Math.round(fSz * 1.30);
        ctx.font = '500 ' + fSz + 'px ' + FONT_BODY;
        var candLines = wrapLines(ctx, state.text.description, contentW - 18, maxLines);
        chosenFont = fSz;
        chosenLH   = lhTest;
        lines      = candLines;
        if (candLines.length * lhTest <= availH) {
          break;
        }
      }
      if (availH > 0 && lines.length * chosenLH > availH) {
        var fitMax = Math.max(1, Math.floor(availH / chosenLH));
        if (fitMax < lines.length) {
          ctx.font = '500 ' + chosenFont + 'px ' + FONT_BODY;
          lines = wrapLines(ctx, state.text.description, contentW - 18, fitMax);
        }
      }
      if (lines.length && availH >= chosenLH) {
        var edBlockH = lines.length * chosenLH;
        ctx.fillStyle = v.accent;
        drawRoundedRect(ctx, padX, y + 4, 4, Math.max(16, edBlockH - 8), 2);
        ctx.fill();
        ctx.font = '500 ' + chosenFont + 'px ' + FONT_BODY;
        ctx.fillStyle = v.muted;
        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        lines.forEach(function (ln, idx) {
          ctx.fillText(ln, padX + 18, y + idx * chosenLH);
        });
      }
      ctx.restore();
    }

    // Footer dentro de banda
    if (state.show.cta && state.text.cta) {
      ctx.save();
      ctx.font = '600 ' + (isStory ? 24 : 20) + 'px ' + FONT_BODY;
      ctx.fillStyle = v.ochre;
      ctx.textAlign = 'left';
      ctx.textBaseline = 'bottom';
      ctx.fillText(state.text.cta, padX, footY);
      ctx.restore();
    }
    if (state.show.price && state.text.price) {
      ctx.save();
      ctx.font = '700 ' + (isStory ? 30 : 24) + 'px ' + FONT_BODY;
      ctx.fillStyle = v.text;
      ctx.textAlign = 'right';
      ctx.textBaseline = 'bottom';
      ctx.fillText(state.text.price, W - padX, footY);
      ctx.restore();
    }
  }

  function renderIngredientsTemplate(ctx, W, H, state, assets, v) {
    var isStory = state.format === 'story';
    var isFeed  = state.format === 'feed';
    var padX    = isStory ? 72 : 58;
    var contentW = W - padX * 2;
    var topBarH = isStory ? 170 : (isFeed ? 110 : 96);
    var photoBoxH = isStory ? 890 : (isFeed ? 630 : 470);

    // Fondo
    ctx.fillStyle = v.bg;
    ctx.fillRect(0, 0, W, H);

    // Barra superior
    if (state.show.logo) {
      drawBrandMark(ctx, assets.logo, padX, isStory ? 54 : 26, isStory ? 170 : 140, isStory ? 84 : 62, v, 'left');
    }
    if (state.show.edition && state.text.edition) {
      var edFont = isStory ? 23 : 19;
      ctx.save();
      ctx.font = '700 ' + edFont + 'px ' + FONT_BODY;
      var bw = ctx.measureText(state.text.edition.toUpperCase()).width + 38;
      drawBadge(ctx, state.text.edition.toUpperCase(), W - padX - bw, isStory ? 70 : 32, '#CC1414', '#F8F6F2', edFont, 19, 10);
      ctx.restore();
    }

    // Foto enmarcada con bordes suaves
    var pBox = { x: padX, y: topBarH, w: contentW, h: photoBoxH };
    ctx.save();
    drawRoundedRect(ctx, pBox.x, pBox.y, pBox.w, pBox.h, 28);
    ctx.clip();
    drawCoverPhoto(ctx, assets.photo, pBox, state.photo, state.effects);
    ctx.restore();

    // Borde sutil de marca
    ctx.save();
    drawRoundedRect(ctx, pBox.x, pBox.y, pBox.w, pBox.h, 28);
    ctx.strokeStyle = v.chipBorder;
    ctx.lineWidth = 3;
    ctx.stroke();
    ctx.restore();

    // Bloque de información debajo
    var y = topBarH + photoBoxH + (isStory ? 52 : 34);
    if (state.show.subtitle && state.text.subtitle) {
      ctx.save();
      ctx.font = '700 ' + (isStory ? 24 : 20) + 'px ' + FONT_BODY;
      ctx.fillStyle = v.accent === '#F0E6D0' ? v.ochre : v.accent;
      ctx.textAlign = 'left';
      ctx.textBaseline = 'top';
      ctx.fillText(state.text.subtitle.toUpperCase(), padX, y);
      ctx.restore();
      y += isStory ? 42 : 32;
    }

    var titleInfo = fitTitleLines(ctx, state.text.name || 'Pizza de la Semana', contentW, isStory ? 88 : (isFeed ? 72 : 60), 44, 2);
    var titleLH = Math.round(titleInfo.size * 1.05);
    ctx.save();
    ctx.font = '400 ' + titleInfo.size + 'px ' + FONT_DISPLAY;
    ctx.fillStyle = v.text;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'top';
    titleInfo.lines.forEach(function (ln, idx) {
      ctx.fillText(ln, padX, y + idx * titleLH);
    });
    ctx.restore();
    y += titleInfo.lines.length * titleLH + (isStory ? 28 : 18);

    // Ingredientes en chips
    if (state.show.ingredients && state.text.ingredients && state.text.ingredients.length) {
      y = drawIngredientChips(
        ctx,
        state.text.ingredients,
        padX,
        y,
        contentW,
        isStory ? 26 : (isFeed ? 22 : 20),
        isStory ? 4 : 3,
        v.chipBg,
        v.chipBorder,
        v.chipText
      );
      y += isStory ? 28 : 18;
    }

    // Descripción corta opcional
    if (state.show.description && state.text.description && y < H - 110) {
      var descFont = isStory ? 27 : (isFeed ? 23 : 20);
      ctx.save();
      ctx.font = '500 ' + descFont + 'px ' + FONT_BODY;
      var dLines = wrapLines(ctx, state.text.description, contentW, isStory ? 3 : 2);
      var dlh = Math.round(descFont * 1.32);
      ctx.fillStyle = v.muted;
      ctx.textAlign = 'left';
      ctx.textBaseline = 'top';
      dLines.forEach(function (ln, idx) {
        if (y + idx * dlh < H - 90) {
          ctx.fillText(ln, padX, y + idx * dlh);
        }
      });
      ctx.restore();
    }

    // Footer
    var footY = H - (isStory ? 58 : 34);
    if (state.show.cta && state.text.cta) {
      ctx.save();
      ctx.font = '600 ' + (isStory ? 24 : 20) + 'px ' + FONT_BODY;
      ctx.fillStyle = v.ochre;
      ctx.textAlign = 'left';
      ctx.textBaseline = 'bottom';
      ctx.fillText(state.text.cta, padX, footY);
      ctx.restore();
    }
    if (state.show.price && state.text.price) {
      ctx.save();
      ctx.font = '700 ' + (isStory ? 30 : 24) + 'px ' + FONT_BODY;
      ctx.fillStyle = v.text;
      ctx.textAlign = 'right';
      ctx.textBaseline = 'bottom';
      ctx.fillText(state.text.price, W - padX, footY);
      ctx.restore();
    }
  }

  function renderToCanvas(canvas, state, assets) {
    var fmt = FORMATS[state.format] || FORMATS.story;
    var variant = VARIANTS[state.color_variant] || VARIANTS.dark;

    if (canvas.width !== fmt.width) canvas.width = fmt.width;
    if (canvas.height !== fmt.height) canvas.height = fmt.height;

    var ctx = canvas.getContext('2d');
    if (!ctx) return;

    ctx.clearRect(0, 0, fmt.width, fmt.height);

    if (state.template_id === 'editorial') {
      renderEditorialTemplate(ctx, fmt.width, fmt.height, state, assets || {}, variant);
    } else if (state.template_id === 'ingredients') {
      renderIngredientsTemplate(ctx, fmt.width, fmt.height, state, assets || {}, variant);
    } else {
      renderHeroTemplate(ctx, fmt.width, fmt.height, state, assets || {}, variant);
    }
  }

  function exportBlob(state, assets, mime, quality) {
    return ensureFontsLoaded().then(function () {
      var off = document.createElement('canvas');
      renderToCanvas(off, state, assets);
      return new Promise(function (resolve, reject) {
        try {
          off.toBlob(function (blob) {
            if (!blob) {
              reject(new Error('No se pudo generar la imagen. Verificá que la fotografía sea accesible sin bloqueo CORS.'));
              return;
            }
            resolve(blob);
          }, mime || 'image/png', mime === 'image/jpeg' ? clamp(Number(quality || 0.92), 0.5, 1) : undefined);
        } catch (err) {
          reject(new Error('No se pudo exportar la imagen por restricciones de seguridad del navegador (CORS). Usá el proxy o subí una copia local.'));
        }
      });
    });
  }

  global.RRBBRenderer = {
    FORMATS: FORMATS,
    VARIANTS: VARIANTS,
    ensureFontsLoaded: ensureFontsLoaded,
    renderToCanvas: renderToCanvas,
    exportBlob: exportBlob
  };
})(window);
