/* Cafe 24 service worker — public asset shell only; private API never cached. */
const CACHE = "cafe24-shell-v1";
const SHELL = ["./"];

self.addEventListener("install", (event) => {
  event.waitUntil(
    caches.open(CACHE).then((cache) => cache.addAll(SHELL)).then(() => self.skipWaiting()),
  );
});

self.addEventListener("activate", (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))),
    ).then(() => self.clients.claim()),
  );
});

function isPrivate(url) {
  const u = new URL(url);
  if (u.pathname.includes("/wp-json/cafe24/")) return true;
  if (u.pathname.includes("/wp-admin")) return true;
  if (u.pathname.includes("/wp-login.php")) return true;
  return false;
}

self.addEventListener("fetch", (event) => {
  const req = event.request;
  if (req.method !== "GET") return;
  if (isPrivate(req.url)) {
    event.respondWith(fetch(req));
    return;
  }
  const dest = req.destination;
  if (dest === "script" || dest === "style" || dest === "font" || dest === "image") {
    event.respondWith(
      caches.open(CACHE).then(async (cache) => {
        const cached = await cache.match(req);
        const network = fetch(req)
          .then((res) => {
            if (res.ok) cache.put(req, res.clone());
            return res;
          })
          .catch(() => cached);
        return cached || network;
      }),
    );
    return;
  }
});

self.addEventListener("push", (event) => {
  let title = "Cafe 24";
  let body = "New staff event";
  try {
    const data = event.data ? event.data.json() : {};
    if (data.title) title = String(data.title);
    if (data.body) body = String(data.body);
  } catch (_) {
    /* ignore */
  }
  event.waitUntil(
    self.registration.showNotification(title, {
      body,
      tag: "cafe24-staff",
      data: { url: "./?view=staff" },
    }),
  );
});

self.addEventListener("notificationclick", (event) => {
  event.notification.close();
  const target = (event.notification.data && event.notification.data.url) || "./";
  event.waitUntil(
    self.clients.matchAll({ type: "window", includeUncontrolled: true }).then((clients) => {
      for (const client of clients) {
        if ("focus" in client) {
          client.navigate(target);
          return client.focus();
        }
      }
      if (self.clients.openWindow) return self.clients.openWindow(target);
      return undefined;
    }),
  );
});
