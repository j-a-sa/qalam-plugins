self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (event) { event.waitUntil(self.clients.claim()); });
self.addEventListener('push', function (event) {
    var data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = {title: event.data ? event.data.text() : ''}; }
    var options = {body: data.body || '', data: {url: data.url || '/'}};
    if (data.icon) { options.icon = data.icon; options.badge = data.icon; }
    if (data.tag) options.tag = data.tag;
    if (data.lang) options.lang = data.lang;
    if (data.dir) options.dir = data.dir;
    event.waitUntil(self.registration.showNotification(data.title || self.location.host, options));
});
self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    var target;
    try { target = new URL((event.notification.data && event.notification.data.url) || '/', self.location.origin); } catch (e) { target = new URL('/', self.location.origin); }
    if (target.protocol !== 'https:' && target.protocol !== 'http:') target = new URL('/', self.location.origin);
    event.waitUntil(self.clients.matchAll({type: 'window', includeUncontrolled: true}).then(function (list) {
        for (var i = 0; i < list.length; i++) { if (list[i].url === target.href && 'focus' in list[i]) return list[i].focus(); }
        return self.clients.openWindow(target.href);
    }));
});
