/* ============================================================
   ARRABBIATA — assets/marketing/js/photo-controls.js
   Controles interactivos de encuadre (drag, rueda, pinch) y
   normalización de parámetros fotográficos no destructivos.
   ============================================================ */
(function (global) {
  'use strict';

  function clamp(v, min, max) {
    return Math.max(min, Math.min(max, v));
  }

  function neutralEffects() {
    return {
      brightness: 100,
      contrast: 100,
      saturation: 100,
      warmth: 0,
      vignette: 0,
      editorial: 0,
      scrim: 62
    };
  }

  function neutralPhoto() {
    return {
      zoom: 1,
      panX: 0,
      panY: 0
    };
  }

  function attachCanvasControls(canvas, getState, onChange) {
    if (!canvas) return function () {};

    var dragging = false;
    var startX = 0;
    var startY = 0;
    var startPanX = 0;
    var startPanY = 0;
    var pointers = new Map();
    var pinchStartDist = 0;
    var pinchStartZoom = 1;

    function getDist(a, b) {
      var dx = a.clientX - b.clientX;
      var dy = a.clientY - b.clientY;
      return Math.sqrt(dx * dx + dy * dy);
    }

    function onPointerDown(e) {
      pointers.set(e.pointerId, e);
      try { canvas.setPointerCapture(e.pointerId); } catch (_) {}

      if (pointers.size === 1) {
        var st = getState();
        dragging = true;
        startX = e.clientX;
        startY = e.clientY;
        startPanX = st.photo.panX;
        startPanY = st.photo.panY;
      } else if (pointers.size === 2) {
        dragging = false;
        var arr = Array.from(pointers.values());
        pinchStartDist = getDist(arr[0], arr[1]);
        pinchStartZoom = getState().photo.zoom;
      }
    }

    function onPointerMove(e) {
      if (!pointers.has(e.pointerId)) return;
      pointers.set(e.pointerId, e);

      var rect = canvas.getBoundingClientRect();
      if (rect.width <= 0 || rect.height <= 0) return;

      if (pointers.size === 2 && pinchStartDist > 0) {
        var arr = Array.from(pointers.values());
        var dist = getDist(arr[0], arr[1]);
        var nextZoom = clamp(pinchStartZoom * (dist / pinchStartDist), 1, 3.2);
        onChange({ zoom: Number(nextZoom.toFixed(2)) });
        return;
      }

      if (!dragging) return;
      var dx = (e.clientX - startX) / rect.width;
      var dy = (e.clientY - startY) / rect.height;
      onChange({
        panX: Number(clamp(startPanX + dx * 200, -100, 100).toFixed(1)),
        panY: Number(clamp(startPanY + dy * 200, -100, 100).toFixed(1))
      });
    }

    function onPointerUp(e) {
      pointers.delete(e.pointerId);
      if (pointers.size < 2) pinchStartDist = 0;
      if (pointers.size === 0) dragging = false;
    }

    function onWheel(e) {
      e.preventDefault();
      var st = getState();
      var delta = e.deltaY < 0 ? 0.06 : -0.06;
      var nextZoom = clamp(st.photo.zoom + delta, 1, 3.2);
      onChange({ zoom: Number(nextZoom.toFixed(2)) });
    }

    canvas.addEventListener('pointerdown', onPointerDown);
    canvas.addEventListener('pointermove', onPointerMove);
    canvas.addEventListener('pointerup', onPointerUp);
    canvas.addEventListener('pointercancel', onPointerUp);
    canvas.addEventListener('wheel', onWheel, { passive: false });

    return function detach() {
      canvas.removeEventListener('pointerdown', onPointerDown);
      canvas.removeEventListener('pointermove', onPointerMove);
      canvas.removeEventListener('pointerup', onPointerUp);
      canvas.removeEventListener('pointercancel', onPointerUp);
      canvas.removeEventListener('wheel', onWheel);
    };
  }

  global.RRBBPhotoControls = {
    clamp: clamp,
    neutralEffects: neutralEffects,
    neutralPhoto: neutralPhoto,
    attachCanvasControls: attachCanvasControls
  };
})(window);
