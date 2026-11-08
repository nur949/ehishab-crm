/*
 * Shows notifications. A push carries nothing itself: it wakes this worker,
 * which asks the CRM what is new over the signed-in session.
 */
var ICON = '/assets/brand/favicon-192.png';

function show(notice) {
    return self.registration.showNotification(notice.title, {
        body: notice.body || undefined,
        icon: ICON,
        badge: ICON,
        tag: notice.id,
        data: { url: notice.url }
    });
}

var GENERIC = { id: 'crm-update', title: 'New update in the CRM', body: 'Open it to see what changed.', url: '/notifications' };

self.addEventListener('push', function (event) {
    event.waitUntil(
        fetch('/push/latest', { credentials: 'include', headers: { Accept: 'application/json' } })
            .then(function (response) { return response.ok ? response.json() : { notices: [] }; })
            .then(function (data) {
                // A browser must show something for every push it gets.
                var notices = data.notices && data.notices.length ? data.notices : [GENERIC];
                return Promise.all(notices.map(show));
            })
            .catch(function () { return show(GENERIC); })
    );
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    var url = (event.notification.data && event.notification.data.url) || '/notifications';
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (windows) {
            for (var i = 0; i < windows.length; i++) {
                if ('navigate' in windows[i] && 'focus' in windows[i]) {
                    return windows[i].navigate(url).then(function (w) { return w && w.focus(); });
                }
            }
            return self.clients.openWindow(url);
        })
    );
});
