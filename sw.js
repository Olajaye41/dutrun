/* Dutrun Service Worker for Web Push Notifications */
'use strict';

self.addEventListener('install', function (event) {
  self.skipWaiting();
});

self.addEventListener('activate', function (event) {
  event.waitUntil(self.clients.claim());
});

self.addEventListener('push', function (event) {
  var data = {
    title: 'Dutrun Print & Logistics',
    body: 'You have a new update from Dutrun.',
    icon: '/assets/images/dutrun-logo.png',
    badge: '/favicon.svg',
    url: '/'
  };

  if (event.data) {
    try {
      var json = event.data.json();
      data.title = json.title || data.title;
      data.body = json.body || data.body;
      data.icon = json.icon || data.icon;
      data.badge = json.badge || data.badge;
      data.url = json.url || (json.data && json.data.url) || data.url;
    } catch (e) {
      data.body = event.data.text() || data.body;
    }
  }

  var notificationOptions = {
    body: data.body,
    icon: data.icon,
    badge: data.badge,
    data: {
      url: data.url
    },
    vibrate: [100, 50, 100],
    actions: [
      { action: 'open', title: 'Open' }
    ]
  };

  event.waitUntil(
    self.registration.showNotification(data.title, notificationOptions)
  );
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var targetUrl = (event.notification.data && event.notification.data.url) ? event.notification.data.url : '/';

  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clientList) {
      for (var i = 0; i < clientList.length; i++) {
        var client = clientList[i];
        if (client.url.indexOf(targetUrl) !== -1 && 'focus' in client) {
          return client.focus();
        }
      }
      if (clients.openWindow) {
        return clients.openWindow(targetUrl);
      }
    })
  );
});
