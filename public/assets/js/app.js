/* ChapTarif — interactions côté client (sans dépendance) */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var fcfa = function (n) { return Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' F'; };

  // Menu mobile
  var burger = $('[data-burger]'), menu = $('[data-menu]');
  if (burger && menu) burger.addEventListener('click', function () {
    var open = menu.hasAttribute('hidden');
    open ? menu.removeAttribute('hidden') : menu.setAttribute('hidden', '');
    burger.setAttribute('aria-expanded', open ? 'true' : 'false');
  });

  // Menu déroulant "Services" (clavier / tactile)
  $$('.nav-drop > button').forEach(function (b) {
    b.addEventListener('click', function (e) {
      e.stopPropagation();
      var p = b.parentNode; p.classList.toggle('open');
      b.setAttribute('aria-expanded', p.classList.contains('open'));
    });
  });
  document.addEventListener('click', function () { $$('.nav-drop.open').forEach(function (d) { d.classList.remove('open'); }); });

  // Onglets de recherche rapide
  $$('[data-tabs]').forEach(function (box) {
    $$('[data-tab]', box).forEach(function (t) {
      t.addEventListener('click', function () {
        $$('[data-tab]', box).forEach(function (x) { x.classList.toggle('on', x === t); });
        $$('[data-pane]', box).forEach(function (p) { p.classList.toggle('on', p.dataset.pane === t.dataset.tab); });
      });
    });
  });

  // Ombre de l'en-tête au défilement
  var topbar = $('.topbar');
  if (topbar) {
    var onScroll = function () { topbar.classList.toggle('is-scrolled', window.scrollY > 8); };
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
  }

  // Apparition au défilement
  var rev = $$('.reveal');
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (en) {
      en.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
    }, { threshold: .12 });
    rev.forEach(function (r) { io.observe(r); });
  } else rev.forEach(function (r) { r.classList.add('in'); });

  // Défilement automatique vers la réservation mise en avant (ex. après paiement, /compte?ref=...)
  var hl = $('.bk.hl');
  if (hl) setTimeout(function () { hl.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 250);

  // Compteurs animés
  $$('[data-count]').forEach(function (el) {
    var target = parseInt(el.dataset.count, 10) || 0, done = false;
    var run = function () {
      if (done) return; done = true;
      var t0 = performance.now();
      (function step(t) {
        var k = Math.min(1, (t - t0) / 1200);
        el.textContent = Math.round(target * (1 - Math.pow(1 - k, 3)));
        if (k < 1) requestAnimationFrame(step);
      })(t0);
    };
    if ('IntersectionObserver' in window) new IntersectionObserver(function (e) { if (e[0].isIntersecting) run(); }).observe(el); else run();
  });

  // Inverser départ / arrivée
  $$('[data-swap]').forEach(function (b) {
    b.addEventListener('click', function () {
      var f = b.form, a = f.elements.from, z = f.elements.to, v = a.value;
      a.value = z.value; z.value = v;
    });
  });

  // Confirmation
  $$('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!confirm(f.dataset.confirm)) e.preventDefault(); });
  });

  // Afficher / masquer
  $$('[data-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = $(b.dataset.toggle); if (!t) return;
      t.hasAttribute('hidden') ? t.removeAttribute('hidden') : t.setAttribute('hidden', '');
    });
  });

  // Récapitulatif ménage / pressing
  var sf = $('[data-service-form]');
  if (sf && $('[data-sum-total]', sf)) {
    var upd = function () {
      var o = $('input[name=offer]:checked, input[name=listing]:checked', sf), p = $('input[name=provider]:checked', sf), qty = $('[data-qty]', sf);
      var perPiece = o && o.dataset.unit === 'pièce';
      if (qty) perPiece ? qty.removeAttribute('hidden') : qty.setAttribute('hidden', '');
      var n = perPiece ? Math.max(1, parseInt(sf.elements.qty.value, 10) || 1) : 1;
      var days = 1;
      if (o && o.dataset.unit === 'jour') {
        var el = sf.elements, u = sf.dataset.universe;
        if (u === 'location_car' && el.days) days = parseInt(el.days.value, 10) || 1;
        else if (u === 'chauffeur' && el.duree) days = ({ semaine: 7, mois: 30 })[el.duree.value] || parseInt(el.duree.value, 10) || 1;
        else if (u === 'location_vehicule' && el.start && el.end && el.start.value && el.end.value) {
          days = Math.max(1, Math.ceil((new Date(el.end.value) - new Date(el.start.value)) / 864e5)) || 1;
        }
      }
      var amount = o ? o.dataset.price * n * days : 0;
      $('[data-sum-offer]', sf).textContent = o ? o.dataset.title + (n > 1 ? ' × ' + n : '') + (days > 1 ? ' × ' + days + ' j' : '') : '—';
      var sp = $('[data-sum-prov]', sf); if (sp) sp.textContent = p ? p.dataset.name : '—';
      var garCb = $('[data-garantie]', sf), garRow = $('[data-sum-garantie-row]', sf);
      var garFee = 0;
      if (garCb && garRow) {
        if (garCb.checked && o) {
          var pct = parseFloat(sf.dataset.garantiePct || '0');
          garFee = Math.ceil((amount * pct / 100) / 50) * 50;
          $('[data-sum-garantie]', sf).textContent = fcfa(garFee);
          garRow.removeAttribute('hidden');
        } else garRow.setAttribute('hidden', '');
      }
      var feePct = parseFloat(sf.dataset.feePct || '0'), svcFee = (o && feePct) ? Math.ceil((amount * feePct / 100) / 50) * 50 : 0, sfe = $('[data-sum-fee]', sf);
      if (sfe) sfe.textContent = o ? fcfa(svcFee) : '—';
      var dos = parseInt(sf.dataset.dossier || '0', 10) || 0, de = $('[data-sum-dossier]', sf); if (de) de.textContent = o ? fcfa(dos) : '—';
      $('[data-sum-total]', sf).textContent = o ? fcfa(amount + garFee + svcFee + dos) : '—';
    };
    sf.addEventListener('change', upd); sf.addEventListener('input', upd); upd();
  }

  // Billets : « 7 000 F / personne » dès 2 passagers + total
  $$('form[data-trip-price]').forEach(function (f) {
    var sel = f.elements.passengers; if (!sel) return;
    var price = +f.dataset.tripPrice, fee = +f.dataset.tripFee || 0, dos = +f.dataset.tripDossier || 0;
    var per = $('[data-per]', f), tot = $('[data-total]', f), feeLine = $('[data-fee-line]', f);
    var upd = function () {
      var n = parseInt(sel.value, 10) || 1;
      per.hidden = n < 2; tot.hidden = n < 2;
      if (n >= 2) {
        tot.textContent = 'Total ' + n + ' pers. : ' + fcfa(price * n) + (fee ? ' + ' + fcfa(fee * n) + ' de frais' : '') + (dos ? ' + ' + fcfa(dos) + ' de frais de gestion' : '');
        if (fee) feeLine.textContent = '+ ' + fcfa(fee) + ' frais de gestion / personne';
      } else if (fee) feeLine.textContent = '+ ' + fcfa(fee) + ' frais de gestion';
    };
    sel.addEventListener('change', upd); upd();
  });

  // Localisation : remplit l'adresse (modifiable à la main)
  $$('[data-geo]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var f = btn.form, input = f.elements[btn.dataset.geo], msg = btn.parentNode.querySelector('[data-geo-msg]') || $('[data-geo-msg]', f);
      var say = function (t) { msg.textContent = t; msg.hidden = false; };
      if (!navigator.geolocation) return say('Localisation indisponible : saisissez votre adresse.');
      btn.disabled = true; say('Localisation en cours…');
      navigator.geolocation.getCurrentPosition(function (p) {
        var lat = p.coords.latitude.toFixed(5), lng = p.coords.longitude.toFixed(5);
        $('[data-geo-lat]', f).value = lat; $('[data-geo-lng]', f).value = lng;
        input.value = 'Ma position actuelle';
        say('Position enregistrée. Vous pouvez modifier l\'adresse ci-dessus.');
        btn.disabled = false;
        fetch('https://nominatim.openstreetmap.org/reverse?format=jsonv2&accept-language=fr&zoom=18&lat=' + lat + '&lon=' + lng)
          .then(function (r) { return r.json(); })
          .then(function (j) { if (j && j.display_name && input.value === 'Ma position actuelle') input.value = j.display_name.split(', ').slice(0, 3).join(', '); })
          .catch(function () {});
      }, function () { say('Localisation refusée : saisissez votre adresse.'); btn.disabled = false; }, { enableHighAccuracy: true, timeout: 12000 });
    });
  });

  // Calcul séjour immobilier
  var im = $('[data-immo]');
  if (im) {
    var night = +im.dataset.night, week = +im.dataset.week;
    var calc = function () {
      var a = new Date(im.elements.checkin.value), b = new Date(im.elements.checkout.value);
      var n = Math.round((b - a) / 864e5);
      if (!(n > 0)) { $('[data-nights]', im).textContent = 'Dates invalides'; $('[data-immo-total]', im).textContent = '—'; return; }
      var total = (n >= 7 && week) ? Math.floor(n / 7) * week + (n % 7) * night : n * night;
      $('[data-nights]', im).textContent = n + ' nuit' + (n > 1 ? 's' : '');
      $('[data-immo-total]', im).textContent = fcfa(total);
    };
    im.elements.checkin.addEventListener('change', function () {
      var d = new Date(im.elements.checkin.value); d.setDate(d.getDate() + 1);
      var min = d.toISOString().slice(0, 10);
      im.elements.checkout.min = min;
      if (im.elements.checkout.value < min) im.elements.checkout.value = min;
      calc();
    });
    im.elements.checkout.addEventListener('change', calc); calc();
  }

  // Carte Leaflet (OpenStreetMap)
  var mapEl = $('[data-map]');
  if (mapEl) {
    var initMap = function () {
      if (!window.L) return setTimeout(initMap, 150);
      var map = L.map(mapEl, { scrollWheelZoom: false, zoomControl: true }).setView([5.345, -4.0], 11);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18, attribution: '© OpenStreetMap' }).addTo(map);
      if (mapEl.dataset.a && mapEl.dataset.b) {
        var a = mapEl.dataset.a.split(',').map(Number), b = mapEl.dataset.b.split(',').map(Number);
        var ic = function (c) { return L.divIcon({ className: '', html: '<div class="pin ' + c + '"></div>', iconSize: [30, 30], iconAnchor: [15, 30] }); };
        L.marker(a, { icon: ic('pin-a') }).addTo(map).bindTooltip(mapEl.dataset.la, { permanent: true, direction: 'top', offset: [0, -30] });
        L.marker(b, { icon: ic('pin-b') }).addTo(map).bindTooltip(mapEl.dataset.lb, { permanent: true, direction: 'top', offset: [0, -30] });
        var mid = [(a[0] + b[0]) / 2 + (b[1] - a[1]) * .12, (a[1] + b[1]) / 2 - (b[0] - a[0]) * .12];
        var pts = [];
        for (var i = 0; i <= 40; i++) { var t = i / 40; pts.push([(1 - t) * (1 - t) * a[0] + 2 * (1 - t) * t * mid[0] + t * t * b[0], (1 - t) * (1 - t) * a[1] + 2 * (1 - t) * t * mid[1] + t * t * b[1]]); }
        L.polyline(pts, { color: '#2E7D5B', weight: 5, opacity: .85, dashArray: '10 8' }).addTo(map);
        map.fitBounds([a, b], { padding: [60, 60] });
        if (mapEl.dataset.moto) {
          var moto = L.marker(a, { icon: L.divIcon({ className: '', html: '<div class="moto-ico">•</div>', iconSize: [26, 26], iconAnchor: [13, 13] }) }).addTo(map);
          var k = 0; setInterval(function () { k = (k + 1) % pts.length; moto.setLatLng(pts[k]); }, 300);
        }
      }
    };
    initMap();
  }

  // Progressive Web App
  if ('serviceWorker' in navigator && location.protocol === 'https:') {
    window.addEventListener('load', function () { navigator.serviceWorker.register('/sw.js').then(function (r) { try { r.update(); } catch (e) {} }).catch(function () {}); });
    // Mise à jour automatique : quand une nouvelle version de l'application s'installe, la page se recharge une seule fois.
    var hadCtl = !!navigator.serviceWorker.controller, reloaded = false;
    navigator.serviceWorker.addEventListener('controllerchange', function () { if (!hadCtl || reloaded) return; reloaded = true; location.reload(); });
    document.addEventListener('visibilitychange', function () { if (!document.hidden) navigator.serviceWorker.getRegistration().then(function (r) { if (r) r.update(); }).catch(function () {}); });
  }

  // Mémorise l'invite d'installation pour le menu de l'accueil
  window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); window.__deferredInstall = e; });

  // Bouton "Télécharger" (installation de l'application) à côté du logo
  var installBtn = document.getElementById('installBtn');
  if (installBtn) {
    var deferredPrompt = null;
    var alreadyInstalled = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      deferredPrompt = e;
      if (!alreadyInstalled) installBtn.hidden = false;
    });
    installBtn.addEventListener('click', function () {
      if (!deferredPrompt) return;
      installBtn.hidden = true;
      deferredPrompt.prompt();
      deferredPrompt.userChoice.finally(function () { deferredPrompt = null; });
    });
    window.addEventListener('appinstalled', function () { installBtn.hidden = true; deferredPrompt = null; });
  }
})();

/* Œil : afficher / masquer les mots de passe */
(function () {
  var eye = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var eyeOff = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.9 17.9A10.9 10.9 0 0 1 12 19c-6.4 0-10-7-10-7a18.7 18.7 0 0 1 4.1-5M9.9 5.2A10.4 10.4 0 0 1 12 5c6.4 0 10 7 10 7a18.6 18.6 0 0 1-2.2 3.2M1 1l22 22"/><path d="M14.1 14.1a3 3 0 1 1-4.2-4.2"/></svg>';
  document.querySelectorAll('input[type="password"]').forEach(function (inp) {
    if (inp.dataset.eye) return;
    inp.dataset.eye = '1';
    var wrap = document.createElement('span');
    wrap.style.cssText = 'position:relative;display:block';
    inp.parentNode.insertBefore(wrap, inp);
    wrap.appendChild(inp);
    inp.style.paddingRight = '46px';
    var b = document.createElement('button');
    b.type = 'button';
    b.setAttribute('aria-label', 'Afficher le mot de passe');
    b.style.cssText = 'position:absolute;right:6px;top:50%;transform:translateY(-50%);border:0;background:none;cursor:pointer;padding:8px;color:#5A6778;line-height:0';
    b.innerHTML = eye;
    b.addEventListener('click', function () {
      var show = inp.type === 'password';
      inp.type = show ? 'text' : 'password';
      b.innerHTML = show ? eyeOff : eye;
      b.setAttribute('aria-label', show ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
    });
    wrap.appendChild(b);
  });
})();


// Indicatif téléphone : n'affiche que le drapeau et l'indicatif une fois choisi ; exemple adapté au pays.
document.querySelectorAll('select[data-cc]').forEach(function (s) {
  var inp = s.parentNode.querySelector('input');
  function short() { Array.prototype.forEach.call(s.options, function (o) { if (!o.dataset.full) o.dataset.full = o.textContent; o.textContent = o.selected ? o.dataset.full.split(' · ')[0] : o.dataset.full; });
    if (inp) inp.placeholder = s.value === '225' ? '07 00 00 00 00' : (s.value === '33' ? '6 12 34 56 78' : 'Votre numéro'); }
  s.addEventListener('focus', function () { Array.prototype.forEach.call(s.options, function (o) { if (o.dataset.full) o.textContent = o.dataset.full; }); });
  s.addEventListener('change', short); s.addEventListener('blur', short); short();
});
