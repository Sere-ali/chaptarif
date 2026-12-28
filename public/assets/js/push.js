/* Activation des notifications push (espace prestataire). */
(function () {
  var box = document.querySelector('[data-push]'); if (!box) return;
  var btn = box.querySelector('[data-push-btn]'), msg = box.querySelector('[data-push-msg]');
  var key = box.getAttribute('data-key'), csrf = box.getAttribute('data-csrf');
  function say(t, ok) { if (msg) { msg.textContent = t; msg.className = 'psn-pmsg ' + (ok ? 'ok' : 'ko'); } }
  function b64(s) { s = (s + '==='.slice((s.length + 3) % 4)).replace(/-/g, '+').replace(/_/g, '/'); var r = atob(s), a = new Uint8Array(r.length); for (var i = 0; i < r.length; i++) a[i] = r.charCodeAt(i); return a; }
  function post(a, body) { return fetch('/api/notifications?a=' + a, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(body) }); }
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
    btn.hidden = true; say('Ce navigateur ne gère pas les notifications. Sur iPhone : ajoutez d’abord ChapTarif à l’écran d’accueil (Partager › Sur l’écran d’accueil), puis rouvrez l’application.', false); return;
  }
  navigator.serviceWorker.ready.then(function (reg) {
    reg.pushManager.getSubscription().then(function (s) { if (s && Notification.permission === 'granted') { btn.textContent = 'Notifications activées ✓'; btn.disabled = true; post('subscribe', s.toJSON()); } });
    btn.addEventListener('click', function () {
      btn.disabled = true;
      Notification.requestPermission().then(function (p) {
        if (p !== 'granted') { btn.disabled = false; say('Autorisation refusée. Autorisez les notifications ChapTarif dans les réglages du téléphone, puis réessayez.', false); return; }
        return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64(key) }).then(function (s) { return post('subscribe', s.toJSON()); })
          .then(function (r) { if (r.ok) { btn.textContent = 'Notifications activées ✓'; say('C’est activé : vous serez alerté à chaque nouvelle réservation, même application fermée.', true); } else throw 0; });
      }).catch(function () { btn.disabled = false; say('Activation impossible pour le moment. Réessayez.', false); });
    });
  });
})();
