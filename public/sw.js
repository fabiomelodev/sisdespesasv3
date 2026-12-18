// Service worker do PWA. Não guarda páginas nem respostas do Livewire (dados
// financeiros e sessão): só assets estáticos e a página offline.
const VERSION = 'v1';
const STATIC_CACHE = `despesas-static-${VERSION}`;
const OFFLINE_URL = new URL('offline.html', self.registration.scope).href;
const PRECACHE = [
    OFFLINE_URL,
    new URL('icons/icon-192.png', self.registration.scope).href,
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys.filter((key) => key.startsWith('despesas-') && key !== STATIC_CACHE).map((key) => caches.delete(key))
            ))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('push', (event) => {
    let data = {};

    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = { body: event.data ? event.data.text() : '' };
    }

    event.waitUntil(
        self.registration.showNotification(data.title || 'Controle de Despesas', {
            body: data.body || '',
            icon: new URL('icons/icon-192.png', self.registration.scope).href,
            badge: new URL('icons/icon-192.png', self.registration.scope).href,
            tag: data.tag || undefined,
            data: { url: data.url || new URL('admin', self.registration.scope).href },
        })
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const target = (event.notification.data && event.notification.data.url) || new URL('admin', self.registration.scope).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(async (windows) => {
            const open = windows.find((client) => client.url.startsWith(self.registration.scope));

            if (open) {
                await open.focus();

                return 'navigate' in open ? open.navigate(target) : undefined;
            }

            return self.clients.openWindow(target);
        })
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    // Navegação: sempre da rede; sem conexão, mostra a página offline.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));

        return;
    }

    // Assets estáticos (versionados por hash/query): devolve do cache e atualiza em segundo plano.
    if (['style', 'script', 'font', 'image'].includes(request.destination)) {
        event.respondWith(
            caches.open(STATIC_CACHE).then((cache) =>
                cache.match(request).then((cached) => {
                    const network = fetch(request)
                        .then((response) => {
                            if (response.ok) {
                                cache.put(request, response.clone());
                            }

                            return response;
                        })
                        .catch(() => cached);

                    return cached || network;
                })
            )
        );
    }
});
