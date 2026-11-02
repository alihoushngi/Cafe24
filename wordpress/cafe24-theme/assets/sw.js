/* Legacy static SW — prefer REST /cafe24/v1/pwa/sw.js with Service-Worker-Allowed. */
const CACHE_PREFIX = "cafe24-";
const CACHE = "cafe24-shell-legacy-v2";

self.addEventListener("install", (event) => {
  event.waitUntil(self.skipWaiting());
});

self.addEventListener("activate", (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k.startsWith(CACHE_PREFIX) && k !== CACHE).map((k) => caches.delete(k))),
    ).then(() => self.clients.claim()),
  );
});

self.addEventListener("fetch", (event) => {
  const req = event.request;
  if (req.method !== "GET") return;
  const u = new URL(req.url);
  if (
    u.pathname.includes("/wp-json/") ||
    u.pathname.includes("/wp-admin") ||
    u.pathname.includes("/wp-login.php") ||
    u.searchParams.has("table_token")
  ) {
    event.respondWith(fetch(req));
  }
});
