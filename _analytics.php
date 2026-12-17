<?php
/**
 * _analytics.php — Gestor unificado de Meta Pixel, Google Tag Manager / GA4
 *                  y atribución UTM + embudo propio (carta/track.php).
 *
 * Variables opcionales antes del include:
 *   - $pdo               (PDO)    conexión a BD para leer IDs desde site_settings
 *   - $analytics_source  (string) 'home' | 'carta' | 'tienda' (default 'carta')
 *   - $track_endpoint    (string) ruta hacia track.php (default 'carta/track.php')
 *   - $analytics_skip_auto_view (bool) true para no disparar 'view' automático
 */

if (!isset($__rrbb_analytics_cfg)) {
    $__rrbb_analytics_cfg = [
        'gtm_id'        => 'GTM-5JWLLKC7',
        'meta_pixel_id' => '313442609878673',
        'ga4_id'        => '',
    ];
    if (isset($pdo) && $pdo instanceof PDO) {
        try {
            $__ast = $pdo->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('gtm_id','meta_pixel_id','ga4_id')");
            foreach ($__ast->fetchAll(PDO::FETCH_ASSOC) as $__arow) {
                $__k = $__arow['setting_key'] ?? '';
                $__v = trim((string)($__arow['setting_value'] ?? ''));
                if (array_key_exists($__k, $__rrbb_analytics_cfg) && ($__k === 'ga4_id' || $__v !== '')) {
                    $__rrbb_analytics_cfg[$__k] = $__v;
                }
            }
        } catch (Throwable $__ae) {
            // site_settings puede no existir aún; usa los IDs por defecto
        }
    }
}

if (!function_exists('renderAnalyticsBodyNoscript')) {
function renderAnalyticsBodyNoscript(): void {
    global $__rrbb_analytics_cfg;
    $gtmId = trim((string)($__rrbb_analytics_cfg['gtm_id'] ?? ''));
    if ($gtmId !== '' && preg_match('/^GTM-[A-Z0-9]+$/i', $gtmId)) {
        $safeGtm = htmlspecialchars($gtmId, ENT_QUOTES, 'UTF-8');
        echo "<!-- Google Tag Manager (noscript) -->\n";
        echo '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . $safeGtm . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
    }
}}

$__gtm_id   = trim((string)($__rrbb_analytics_cfg['gtm_id'] ?? ''));
$__pixel_id = trim((string)($__rrbb_analytics_cfg['meta_pixel_id'] ?? ''));
$__ga4_id   = trim((string)($__rrbb_analytics_cfg['ga4_id'] ?? ''));
$__a_source = $analytics_source ?? 'carta';
$__t_url    = $track_endpoint ?? 'carta/track.php';
$__skip_vw  = !empty($analytics_skip_auto_view);
$__defer_3p = !empty($analytics_defer_third_party);
$__req_uri_staging = (string)($_SERVER['REQUEST_URI'] ?? '');
$__host_staging    = (string)($_SERVER['HTTP_HOST'] ?? '');
$__is_staging_dir  = (strpos($__req_uri_staging, '/github') === 0 || strpos($__req_uri_staging, '/rdi') === 0 || stripos($__host_staging, 'rdi.') === 0);
?>
<?php if ($__is_staging_dir): ?>
    <meta name="robots" content="noindex, nofollow">
<?php endif; ?>
    <script>
    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function(){ window.dataLayer.push(arguments); };
    (function(){
        var denied = false;
        try {
            var m = document.cookie.match(/(?:^|; )rrbb_consent_v1=([^;]*)/);
            if (m && decodeURIComponent(m[1]) === 'denied') denied = true;
        } catch (e) {}
        window.__rrbbConsentState = denied ? 'denied' : 'granted';
        window.gtag('consent', 'default', {
            ad_storage: denied ? 'denied' : 'granted',
            ad_user_data: denied ? 'denied' : 'granted',
            ad_personalization: denied ? 'denied' : 'granted',
            analytics_storage: denied ? 'denied' : 'granted',
            functionality_storage: 'granted',
            security_storage: 'granted'
        });
    })();
    </script>
<?php if ($__defer_3p): ?>
<?php if ($__pixel_id !== '' && preg_match('/^\d{8,24}$/', $__pixel_id)): ?>
    <script>
    !function(f,n){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];}(window);
    if (window.__rrbbConsentState === 'denied') {
        fbq('consent', 'revoke');
    } else {
        window.__rrbbPixelInited = true;
        fbq('consent', 'grant');
        fbq('init', <?php echo json_encode($__pixel_id); ?>);
        fbq('track', 'PageView');
    }
    </script>
    <noscript><img height="1" width="1" style="display:none" alt=""
    src="https://www.facebook.com/tr?id=<?php echo htmlspecialchars($__pixel_id, ENT_QUOTES, 'UTF-8'); ?>&ev=PageView&noscript=1"
    /></noscript>
<?php endif; ?>
<?php if ($__ga4_id !== '' && preg_match('/^G-[A-Z0-9]+$/i', $__ga4_id)): ?>
    <script>window.gtag('js', new Date()); window.gtag('config', <?php echo json_encode($__ga4_id); ?>);</script>
<?php endif; ?>
    <script>
    (function(){
        var loaded = false;
        function load3p() {
            if (loaded) return;
            loaded = true;
            ['pointerdown','keydown','scroll','touchstart'].forEach(function(ev){ window.removeEventListener(ev, load3p, { passive: true }); });
<?php if ($__gtm_id !== '' && preg_match('/^GTM-[A-Z0-9]+$/i', $__gtm_id)): ?>
            (function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer',<?php echo json_encode($__gtm_id); ?>);
<?php endif; ?>
<?php if ($__ga4_id !== '' && preg_match('/^G-[A-Z0-9]+$/i', $__ga4_id)): ?>
            (function(d){var s=d.createElement('script');s.async=true;s.src='https://www.googletagmanager.com/gtag/js?id=' + <?php echo json_encode($__ga4_id); ?>;d.head.appendChild(s);})(document);
<?php endif; ?>
<?php if ($__pixel_id !== '' && preg_match('/^\d{8,24}$/', $__pixel_id)): ?>
            if (window.__rrbbConsentState !== 'denied') {
                (function(d){var s=d.createElement('script');s.async=true;s.src='https://connect.facebook.net/en_US/fbevents.js';d.head.appendChild(s);})(document);
            }
<?php endif; ?>
        }
        ['pointerdown','keydown','scroll','touchstart'].forEach(function(ev){ window.addEventListener(ev, load3p, { passive: true, once: true }); });
        window.addEventListener('load', function(){ setTimeout(load3p, 6500); }, { once: true });
    })();
    </script>
<?php else: ?>
<?php if ($__gtm_id !== '' && preg_match('/^GTM-[A-Z0-9]+$/i', $__gtm_id)): ?>
    <!-- Google Tag Manager -->
    <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
    new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
    j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
    'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
    })(window,document,'script','dataLayer',<?php echo json_encode($__gtm_id); ?>);</script>
    <!-- End Google Tag Manager -->
<?php endif; ?>
<?php if ($__ga4_id !== '' && preg_match('/^G-[A-Z0-9]+$/i', $__ga4_id)): ?>
    <!-- Google Analytics 4 (gtag.js directo) -->
    <script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo htmlspecialchars($__ga4_id, ENT_QUOTES, 'UTF-8'); ?>"></script>
    <script>
    window.gtag('js', new Date());
    window.gtag('config', <?php echo json_encode($__ga4_id); ?>);
    </script>
<?php endif; ?>
<?php if ($__pixel_id !== '' && preg_match('/^\d{8,24}$/', $__pixel_id)): ?>
    <!-- Meta Pixel Code -->
    <script>
    !function(f,b,e,v,n,t,s)
    {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
    n.callMethod.apply(n,arguments):n.queue.push(arguments)};
    if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
    n.queue=[];if(f.__rrbbConsentState==='denied')return;t=b.createElement(e);t.async=!0;
    t.src=v;s=b.getElementsByTagName(e)[0];
    s.parentNode.insertBefore(t,s)}(window, document,'script',
    'https://connect.facebook.net/en_US/fbevents.js');
    if (window.__rrbbConsentState === 'denied') {
        fbq('consent', 'revoke');
    } else {
        window.__rrbbPixelInited = true;
        fbq('consent', 'grant');
        fbq('init', <?php echo json_encode($__pixel_id); ?>);
        fbq('track', 'PageView');
    }
    </script>
    <noscript><img height="1" width="1" style="display:none" alt=""
    src="https://www.facebook.com/tr?id=<?php echo htmlspecialchars($__pixel_id, ENT_QUOTES, 'UTF-8'); ?>&ev=PageView&noscript=1"
    /></noscript>
<?php endif; ?>
<?php endif; ?>
    <script>
    (function() {
        if (window.__rrbbAnalyticsInit) return;
        window.__rrbbAnalyticsInit = true;

        var SOURCE = <?php echo json_encode($__a_source); ?>;
        var TRACK_URL = <?php echo json_encode($__t_url); ?>;
        var SKIP_VIEW = <?php echo json_encode($__skip_vw); ?>;
        var PIXEL_ID = <?php echo json_encode($__pixel_id); ?>;

        var SID_TTL_SEC  = 86400;   // 24h cross-subdomain
        var ATTR_TTL_SEC = 604800;  // 7 días atribución comercial
        var CONSENT_TTL  = 15552000; // 180 días

        // Helpers de cookie first-party cross-subdominio (.arrabbiata.com.ar y .lafamosa.com.ar)
        var hn = String(location.hostname || '');
        var cookieDomain = /(^|\.)arrabbiata\.com\.ar$/i.test(hn)
            ? '; domain=.arrabbiata.com.ar'
            : (/(^|\.)lafamosa\.com\.ar$/i.test(hn) ? '; domain=.lafamosa.com.ar' : '');
        var cookieSecure = location.protocol === 'https:' ? '; Secure' : '';

        function readCookie(name) {
            try {
                var m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
                return m ? decodeURIComponent(m[1]) : '';
            } catch (e) { return ''; }
        }
        function writeCookie(name, val, maxAgeSec) {
            try {
                document.cookie = name + '=' + encodeURIComponent(val)
                    + '; path=/' + cookieDomain + '; max-age=' + (maxAgeSec || SID_TTL_SEC) + '; SameSite=Lax' + cookieSecure;
            } catch (e) {}
        }
        function lsGet(k) { try { return localStorage.getItem(k) || ''; } catch (e) { return ''; } }
        function lsSet(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
        function ssGet(k) { try { return sessionStorage.getItem(k) || ''; } catch (e) { return ''; } }
        function ssSet(k, v) { try { sessionStorage.setItem(k, v); } catch (e) {} }

        // Consentimiento de cookies y Consent Mode v2
        window.rrbbGetConsent = function() {
            var c = readCookie('rrbb_consent_v1');
            return (c === 'granted' || c === 'denied') ? c : '';
        };
        window.rrbbSetConsent = function(choice) {
            var norm = (choice === 'denied') ? 'denied' : 'granted';
            window.__rrbbConsentState = norm;
            writeCookie('rrbb_consent_v1', norm, CONSENT_TTL);
            if (typeof window.gtag === 'function') {
                window.gtag('consent', 'update', {
                    ad_storage: norm,
                    ad_user_data: norm,
                    ad_personalization: norm,
                    analytics_storage: norm
                });
            }
            if (typeof window.fbq === 'function') {
                window.fbq('consent', norm === 'denied' ? 'revoke' : 'grant');
                if (norm === 'granted' && PIXEL_ID && !window.__rrbbPixelInited) {
                    window.__rrbbPixelInited = true;
                    if (!document.querySelector('script[src*="connect.facebook.net/en_US/fbevents.js"]')) {
                        var s = document.createElement('script');
                        s.async = true;
                        s.src = 'https://connect.facebook.net/en_US/fbevents.js';
                        document.head.appendChild(s);
                    }
                    window.fbq('init', PIXEL_ID);
                    window.fbq('track', 'PageView');
                }
            }
            var bar = document.getElementById('rrbbConsentBanner');
            if (bar && bar.parentNode) bar.parentNode.removeChild(bar);
            return norm;
        };

        // 1. Sesión anónima unificada entre Home, Carta y Tienda (.arrabbiata.com.ar / .lafamosa.com.ar)
        var sid = '';
        try {
            sid = readCookie('rrbb_sid') || ssGet('rrbb_sid') || lsGet('rrbb_sid') || '';
            if (!sid) {
                sid = 's_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 10);
            }
            ssSet('rrbb_sid', sid);
            lsSet('rrbb_sid', sid);
            writeCookie('rrbb_sid', sid, SID_TTL_SEC);
        } catch (e) {
            sid = 's_' + Math.random().toString(36).slice(2, 12);
        }

        // 2. Captura y persistencia cross-subdominio de UTMs / Click IDs / Referrer / Landing / CTA del Home
        var attr = {};
        try {
            var rawAttr = readCookie('rrbb_attr') || ssGet('rrbb_attr') || lsGet('rrbb_attr') || '{}';
            attr = JSON.parse(rawAttr) || {};
            if (typeof attr !== 'object' || Array.isArray(attr)) attr = {};
        } catch (e) { attr = {}; }

        try {
            var sp = new URLSearchParams(window.location.search || '');
            var keys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'fbclid', 'gclid', 'gbraid', 'wbraid', 'msclkid', 'ttclid'];
            keys.forEach(function(k) {
                var val = sp.get(k);
                if (val) attr[k] = String(val).slice(0, 120);
            });
            attr.click_id = attr.fbclid || attr.gclid || attr.gbraid || attr.wbraid || attr.ttclid || attr.msclkid || attr.click_id || '';
            if (!attr.landing_path) {
                attr.landing_path = ((location.pathname || '/') + (location.search || '')).slice(0, 160);
            }
            if (!attr.initial_ref && document.referrer) {
                var ref = document.referrer;
                if (ref.indexOf('arrabbiata.com.ar') === -1 && ref.indexOf('lafamosa.com.ar') === -1 && ref.indexOf(hn) === -1) {
                    attr.initial_ref = ref.slice(0, 180);
                }
            }
            var attrJson = JSON.stringify(attr);
            ssSet('rrbb_attr', attrJson);
            lsSet('rrbb_attr', attrJson);
            writeCookie('rrbb_attr', attrJson, ATTR_TTL_SEC);
        } catch (e) {}

        function inferUtmSource() {
            if (attr.utm_source) return attr.utm_source;
            if (attr.fbclid) return 'facebook_ads';
            if (attr.gclid || attr.gbraid || attr.wbraid) return 'google_ads';
            if (attr.ttclid) return 'tiktok_ads';
            if (attr.msclkid) return 'bing_ads';
            return '';
        }

        window.rrbbGetAttribution = function() { return attr; };
        window.rrbbGetSessionId   = function() { return sid; };

        var lastCtaKey = '';
        var lastCtaAt  = 0;
        window.rrbbSetHomeCta = function(loc) {
            try {
                if (!loc) return;
                var cleanLoc = String(loc).slice(0, 64);
                var now = Date.now();
                if (lastCtaKey === cleanLoc && (now - lastCtaAt) < 1000) return;
                lastCtaKey = cleanLoc;
                lastCtaAt  = now;
                attr.home_cta = cleanLoc;
                var attrJson = JSON.stringify(attr);
                ssSet('rrbb_attr', attrJson);
                lsSet('rrbb_attr', attrJson);
                writeCookie('rrbb_attr', attrJson, ATTR_TTL_SEC);
                if (typeof window.rrbbTrackBeacon === 'function') {
                    window.rrbbTrackBeacon({ type: 'funnel', step: 'home_cta_click', item_name: cleanLoc });
                }
            } catch (e) {}
        };

        // 3. Envío de beacon al backend propio (carta/track.php)
        window.rrbbTrackBeacon = function(payload) {
            try {
                var bodyObj = Object.assign({
                    source: SOURCE,
                    session_id: sid,
                    utm_source: inferUtmSource(),
                    utm_medium: attr.utm_medium || '',
                    utm_campaign: attr.utm_campaign || '',
                    click_id: attr.click_id || ''
                }, payload || {});
                var json = JSON.stringify(bodyObj);
                var blob = new Blob([json], { type: 'application/json' });
                if (navigator.sendBeacon) {
                    navigator.sendBeacon(TRACK_URL, blob);
                } else {
                    fetch(TRACK_URL, { method: 'POST', body: blob, keepalive: true }).catch(function(){});
                }
            } catch (e) {}
        };

        // 4. Despachador unificado con deduplicación (Meta Pixel + Google GTM/GA4 + Embudo propio)
        var trackedOrdersMem = {};
        var lastCheckoutSig  = '';
        var lastCheckoutAt   = 0;
        var lastWaAt         = 0;

        window.rrbbTrack = function(action, data) {
            data = data || {};
            try {
                if (action === 'add_to_cart') {
                    var price = Number(data.price) || 0;
                    var qty   = Number(data.quantity) || 1;
                    var idStr = String(data.id || data.name || 'item');
                    if (typeof window.fbq === 'function' && window.__rrbbConsentState !== 'denied') {
                        window.fbq('track', 'AddToCart', {
                            content_ids: [idStr],
                            content_name: String(data.name || ''),
                            content_type: 'product',
                            value: Number((price * qty).toFixed(2)),
                            currency: 'ARS'
                        });
                    }
                    window.dataLayer.push({ ecommerce: null });
                    window.dataLayer.push({
                        event: 'add_to_cart',
                        ecommerce: {
                            currency: 'ARS',
                            value: Number((price * qty).toFixed(2)),
                            items: [{
                                item_id: idStr,
                                item_name: String(data.name || ''),
                                price: price,
                                quantity: qty
                            }]
                        }
                    });
                    window.rrbbTrackBeacon({
                        type: 'funnel',
                        step: 'add_to_cart',
                        item_name: String(data.name || ''),
                        value: Number((price * qty).toFixed(2))
                    });
                } else if (action === 'begin_checkout') {
                    var chkTotal = Number(data.total) || 0;
                    var chkCount = Number(data.itemCount) || 1;
                    var chkItems = Array.isArray(data.items) ? data.items : [];
                    var chkSig   = chkTotal.toFixed(2) + '|' + chkCount + '|' + chkItems.map(function(i){ return String(i.item_id || i.item_name || '') + 'x' + (Number(i.quantity) || 1); }).join(',');
                    var nowChk   = Date.now();
                    var prevSig  = lastCheckoutSig || ssGet('rrbb_last_chk_sig');
                    var prevAt   = lastCheckoutAt || Number(ssGet('rrbb_last_chk_at') || 0);
                    if (prevSig === chkSig && (nowChk - prevAt) < 30000) {
                        return;
                    }
                    lastCheckoutSig = chkSig;
                    lastCheckoutAt  = nowChk;
                    ssSet('rrbb_last_chk_sig', chkSig);
                    ssSet('rrbb_last_chk_at', String(nowChk));

                    if (typeof window.fbq === 'function' && window.__rrbbConsentState !== 'denied') {
                        window.fbq('track', 'InitiateCheckout', {
                            value: Number(chkTotal.toFixed(2)),
                            num_items: chkCount,
                            currency: 'ARS'
                        });
                    }
                    window.dataLayer.push({ ecommerce: null });
                    window.dataLayer.push({
                        event: 'begin_checkout',
                        ecommerce: {
                            currency: 'ARS',
                            value: Number(chkTotal.toFixed(2)),
                            items: chkItems
                        }
                    });
                    window.rrbbTrackBeacon({
                        type: 'funnel',
                        step: 'open_cart',
                        value: Number(chkTotal.toFixed(2))
                    });
                } else if (action === 'open_pickup_slot') {
                    var stTotal = Number(data.total) || 0;
                    window.dataLayer.push({
                        event: 'add_shipping_info',
                        ecommerce: {
                            currency: 'ARS',
                            value: Number(stTotal.toFixed(2)),
                            shipping_tier: String(data.deliveryType || ''),
                            payment_type: String(data.paymentMethod || '')
                        }
                    });
                    window.rrbbTrackBeacon({
                        type: 'funnel',
                        step: 'open_pickup_slot',
                        value: Number(stTotal.toFixed(2))
                    });
                } else if (action === 'purchase') {
                    var ordTotal = Number(data.total) || 0;
                    var ordCount = Number(data.itemCount) || 1;
                    var eventId  = String(data.orderCode || ('RB-' + Date.now()));
                    var ordStoreKey = 'rrbb_purchase_sent_' + eventId;
                    if (trackedOrdersMem[eventId] || ssGet(ordStoreKey) === '1' || lsGet(ordStoreKey) === '1') {
                        return;
                    }
                    trackedOrdersMem[eventId] = true;
                    ssSet(ordStoreKey, '1');
                    lsSet(ordStoreKey, '1');

                    var gaItems  = Array.isArray(data.items) ? data.items : [];
                    if (typeof window.fbq === 'function' && window.__rrbbConsentState !== 'denied') {
                        window.fbq('track', 'Purchase', {
                            value: Number(ordTotal.toFixed(2)),
                            currency: 'ARS',
                            num_items: ordCount,
                            content_type: 'product',
                            content_ids: gaItems.map(function(i){ return String(i.item_id || i.name || ''); }),
                            contents: gaItems.map(function(i){ return { id: String(i.item_id || i.name || ''), quantity: Number(i.quantity || i.qty || 1) }; })
                        }, { eventID: eventId });
                    }
                    window.dataLayer.push({ ecommerce: null });
                    window.dataLayer.push({
                        event: 'purchase',
                        ecommerce: {
                            transaction_id: eventId,
                            currency: 'ARS',
                            value: Number(ordTotal.toFixed(2)),
                            shipping_tier: String(data.deliveryType || ''),
                            payment_type: String(data.paymentMethod || ''),
                            is_preorder: Boolean(data.isPreorder),
                            items: gaItems
                        }
                    });
                } else if (action === 'contact_whatsapp') {
                    var nowWa = Date.now();
                    if ((nowWa - lastWaAt) < 1500) return;
                    lastWaAt = nowWa;
                    if (typeof window.fbq === 'function' && window.__rrbbConsentState !== 'denied') {
                        window.fbq('track', 'Contact', { content_name: 'WhatsApp Directo' });
                    }
                    window.dataLayer.push({ event: 'whatsapp_contact', source: SOURCE });
                }
            } catch (e) {}
        };

        function injectConsentBannerIfNeeded() {
            if (window.rrbbGetConsent() !== '') return;
            if (document.getElementById('rrbbConsentBanner')) return;
            if (!document.body) return;
            var style = document.createElement('style');
            style.textContent =
                '#rrbbConsentBanner{position:fixed;left:14px;bottom:14px;z-index:9500;max-width:390px;background:#2b1a0a;color:#fff8ee;border:2px solid #d4a359;border-radius:12px;padding:12px 14px;box-shadow:0 8px 24px rgba(0,0,0,.35);font-family:system-ui,-apple-system,sans-serif;font-size:.82rem;line-height:1.4;}'
                + '#rrbbConsentBanner .rrbb-cb-actions{display:flex;gap:8px;margin-top:10px;flex-wrap:wrap;}'
                + '#rrbbConsentBanner button{min-height:44px;padding:8px 14px;border-radius:8px;border:1px solid transparent;font-weight:700;font-size:.82rem;cursor:pointer;}'
                + '#rrbbConsentBanner .rrbb-cb-accept{background:#cc1414;color:#fff;border-color:#ffd770;}'
                + '#rrbbConsentBanner .rrbb-cb-deny{background:transparent;color:#fff8ee;border-color:rgba(255,255,255,.45);}'
                + '@media print{#rrbbConsentBanner{display:none!important;}}';
            document.head.appendChild(style);
            var bar = document.createElement('aside');
            bar.id = 'rrbbConsentBanner';
            bar.setAttribute('role', 'region');
            bar.setAttribute('aria-label', 'Preferencias de cookies');
            bar.innerHTML =
                '<div>Usamos cookies propias y de medición para conservar tu pedido y mejorar la experiencia en Arrabbiata.</div>'
                + '<div class="rrbb-cb-actions">'
                + '<button type="button" class="rrbb-cb-accept" data-consent="granted">Aceptar</button>'
                + '<button type="button" class="rrbb-cb-deny" data-consent="denied">Solo esenciales</button>'
                + '</div>';
            bar.addEventListener('click', function(ev) {
                var btn = ev.target && ev.target.closest ? ev.target.closest('button[data-consent]') : null;
                if (btn) window.rrbbSetConsent(btn.getAttribute('data-consent'));
            });
            document.body.appendChild(bar);
        }

        // 5. Vista inicial + tracking automático en links directos a WhatsApp + aviso no bloqueante de cookies
        document.addEventListener('DOMContentLoaded', function() {
            if (!SKIP_VIEW && !window.__rrbbViewSent) {
                var curPath = (location.pathname || '/') + (location.search || '');
                var viewKey = SOURCE + '|' + curPath;
                var prevView = ssGet('rrbb_last_view');
                var prevViewAt = Number(ssGet('rrbb_last_view_at') || 0);
                var nowV = Date.now();
                if (prevView !== viewKey || (nowV - prevViewAt) >= 3000) {
                    window.__rrbbViewSent = true;
                    ssSet('rrbb_last_view', viewKey);
                    ssSet('rrbb_last_view_at', String(nowV));
                    window.rrbbTrackBeacon({
                        type: 'view',
                        path: curPath,
                        ref: document.referrer || attr.initial_ref || ''
                    });
                }
            }
            document.body.addEventListener('click', function(ev) {
                var a = ev.target && ev.target.closest ? ev.target.closest('a[href*="wa.me"]') : null;
                if (a) {
                    window.rrbbTrack('contact_whatsapp');
                }
            });
            injectConsentBannerIfNeeded();
        });
    })();
    </script>
