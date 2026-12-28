/* eslint-env serviceworker */
/* eslint-disable no-restricted-globals */

/**
 * The service worker of the app. It shows the push messages, stores the images
 * and has a page for a device without internet. The pages and the answers of
 * the api are never stored, because they belong to one player.
 */

const CACHE = 'galaxy-1';
const MAX_FILES = 400;
const OFFLINE_FILES = ['/offline', '/images/art/app-offline.jpg'];

const trim = async cache => {
    const keys = await cache.keys();

    // The oldest files are the first ones.
    await Promise.all(
        keys.filter(key => !OFFLINE_FILES.includes(new URL(key.url).pathname))
            .slice(0, Math.max(0, keys.length - MAX_FILES))
            .map(key => cache.delete(key))
    );
};

const load = async (cache, request) => {
    const response = await fetch(request);

    if (response.status === 200 && response.type === 'basic') {
        await cache.put(request, response.clone());
        await trim(cache);
    }

    return response;
};

const answer = async event => {
    const cache = await caches.open(CACHE);
    const stored = await cache.match(event.request);

    // The address of these files changes with their content.
    if (stored && new URL(event.request.url).searchParams.has('id')) {
        return stored;
    }

    const loading = load(cache, event.request);

    if (stored) {
        event.waitUntil(loading.catch(() => {}));

        return stored;
    }

    return loading;
};

self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE)
            .then(cache => cache.addAll(
                OFFLINE_FILES.map(file => new Request(file, { cache: 'reload' }))
            ))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys()
            .then(keys => Promise.all(
                keys.filter(key => key !== CACHE).map(key => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', event => {
    const { request } = event;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(async error => {
            const page = await caches.match('/offline');

            if (page) {
                return page;
            }

            throw error;
        }));
    } else if (/^\/(css|images|js)\//.test(url.pathname) && !request.headers.has('range')) {
        event.respondWith(answer(event));
    }
});

self.addEventListener('push', event => {
    let data = {};

    try {
        data = event.data.json();
    } catch (e) {
        // The browser still wants to see a message.
    }

    event.waitUntil(self.registration.showNotification(data.title || 'Galaxy of Drones', {
        body: data.text || '',
        tag: data.tag || 'galaxy',
        renotify: true,
        requireInteraction: !!data.is_urgent,
        vibrate: data.is_urgent ? [200, 100, 200, 100, 400] : [100],
        icon: data.image || '/images/app-icon-192.png',
        badge: '/images/app-badge.png'
    }));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(windows => {
            const page = windows.find(client => /^\/(starmap)?$/.test(new URL(client.url).pathname));

            return page ? page.focus() : self.clients.openWindow('/');
        })
    );
});
