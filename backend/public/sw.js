// Service worker d'Ekenge Pilote : affiche les notifications push et ouvre la bonne page au clic.
// Il ne met rien en cache (l'application reste toujours à jour).
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (e) {
  var d = {};
  try { d = e.data ? e.data.json() : {}; } catch (err) { d = { titre: 'Ekenge Pilote', texte: e.data ? e.data.text() : '' }; }
  e.waitUntil(self.registration.showNotification(d.titre || 'Ekenge Pilote', {
    body: d.texte || '',
    icon: '/apple-touch-icon.png',
    badge: '/favicon.png',
    lang: 'fr',
    data: { lien: typeof d.lien === 'string' && d.lien.charAt(0) === '/' ? d.lien : '/' }
  }));
});

// Clic : réutilise un onglet d'Ekenge Pilote déjà ouvert, sinon en ouvre un ; seuls les chemins internes sont suivis
self.addEventListener('notificationclick', function (e) {
  e.notification.close();
  var cible = new URL(e.notification.data && e.notification.data.lien || '/', self.location.origin).href;
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (liste) {
    for (var i = 0; i < liste.length; i++) {
      if (liste[i].url.indexOf(self.location.origin) === 0 && 'focus' in liste[i]) {
        return liste[i].navigate(cible).then(function (c) { return (c || liste[i]).focus(); });
      }
    }
    return self.clients.openWindow(cible);
  }));
});
