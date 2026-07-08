/**
 * SheetSync PWA service worker — caches last dashboard snapshot for offline view.
 */
'use strict';

var CACHE = 'sheetsync-pwa-v1';

self.addEventListener('install', function (event) {
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', function (event) {
    var req = event.request;
    if (req.method !== 'GET') {
        return;
    }
    // FIX Dead-code/Correctness: caches.put() was never called anywhere in this file, so
    // the cache named above was permanently empty and caches.match(req) below always
    // resolved to undefined — the stated "caches last dashboard snapshot for offline view"
    // behavior never actually worked. Store each successful same-origin response so a later
    // network failure has something to fall back to.
    event.respondWith(
        fetch(req).then(function (res) {
            if (res && res.ok && res.type === 'basic') {
                var resClone = res.clone();
                caches.open(CACHE).then(function (cache) {
                    cache.put(req, resClone);
                });
            }
            return res;
        }).catch(function () {
            return caches.match(req).then(function (cached) {
                return cached || Response.error();
            });
        })
    );
});
