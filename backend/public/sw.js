// Comanda sin conexión: guarda la aplicación y el menú público. Los pedidos, cobros y cuentas nunca se guardan aquí.
const CACHE = 'comanda-1';
const INDEX = '/';
const PUBLIC_API = /^\/api\/v1\/branches(\/\d+\/menu)?$/;
const NOT_PAGES = /^\/(api|docs|up|ready|app|img|icons)(\/|$)/;

self.addEventListener('install', (event) => {
  self.skipWaiting();
  event.waitUntil(saveApp());
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    for (const name of await caches.keys()) if (name !== CACHE) await caches.delete(name);
    await self.clients.claim();
  })());
});

/** Descarga la versión publicada completa. La página se guarda al final: nunca queda apuntando a archivos que faltan. */
async function saveApp(page) {
  const cache = await caches.open(CACHE);
  const index = page ?? await fetch(INDEX, { cache: 'no-store' });
  const list = await fetch('/app/assets.json', { cache: 'no-store' });
  if (!index.ok || !list.ok) throw new Error('La aplicación no está disponible');

  const files = new Set();
  for (const item of Object.values(await list.json())) {
    for (const file of [item.file, ...(item.css ?? []), ...(item.assets ?? [])]) {
      if (/\.(js|css|woff2)$/.test(file)) files.add(`/app/${file}`);
    }
  }
  const saved = (await cache.keys()).map((r) => new URL(r.url).pathname);
  await cache.addAll([...files].filter((f) => !saved.includes(f)));
  await cache.put(INDEX, index);
  await Promise.all(saved.filter((f) => f.startsWith('/app/') && !files.has(f)).map((f) => cache.delete(f)));
}

/** Si el servidor no responde pronto o recién arranca, se abre la copia guardada. */
async function page(event) {
  const cache = await caches.open(CACHE);
  const saved = await cache.match(INDEX);
  const network = fetch(event.request);
  event.waitUntil(network.then(async (res) => {
    if (!res.ok || res.redirected) return;
    const [now, before] = await Promise.all([res.clone().text(), saved?.clone().text()]);
    if (now !== before) await saveApp(new Response(now, { headers: { 'Content-Type': 'text/html; charset=UTF-8' } }));
  }).catch(() => {}));

  if (!saved) return network;
  const late = new Promise((resolve) => setTimeout(resolve, 3000));
  const res = await Promise.race([network.catch(() => null), late]);
  return res && res.status < 500 ? res : saved.clone();
}

async function cacheFirst(request) {
  const cache = await caches.open(CACHE);
  const saved = await cache.match(request, { ignoreVary: true });
  if (saved) return saved;
  const res = await fetch(request);
  if (res.ok) await cache.put(request, res.clone());
  return res;
}

async function networkFirst(request) {
  const cache = await caches.open(CACHE);
  const key = new URL(request.url).pathname;
  try {
    const res = await fetch(request);
    if (res.ok) await cache.put(key, res.clone());
    return res;
  } catch (e) {
    const saved = await cache.match(key, { ignoreVary: true });
    if (saved) return saved;
    throw e;
  }
}

self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== location.origin) return;

  if (request.mode === 'navigate') {
    if (!NOT_PAGES.test(url.pathname)) event.respondWith(page(event));
  } else if (url.pathname.startsWith('/app/assets/') || url.pathname.startsWith('/img/')) {
    event.respondWith(cacheFirst(request));
  } else if (PUBLIC_API.test(url.pathname)) {
    event.respondWith(networkFirst(request));
  }
});
