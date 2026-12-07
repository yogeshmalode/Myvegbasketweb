const OFFLINE_PAGE = '<!doctype html><html lang="mr-IN"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#166534"><title>MyVegBasket Farmer Portal</title><style>body{font-family:Arial,sans-serif;background:#f5f8f2;color:#173b24;margin:0;padding:24px}main{max-width:520px;margin:12vh auto;background:white;border-radius:16px;padding:24px;box-shadow:0 4px 20px #0001}h1{font-size:1.6rem}p{font-size:1.15rem;line-height:1.6}button{font-size:1.1rem;padding:14px 20px;border:0;border-radius:8px;background:#166534;color:white}</style><main><h1>इंटरनेट जोडणी नाही</h1><p>मागणी पाहण्यासाठी किंवा उत्तर पाठवण्यासाठी इंटरनेट सुरू करा आणि पुन्हा प्रयत्न करा.</p><button onclick="location.reload()">पुन्हा प्रयत्न करा</button></main></html>';

self.addEventListener('install', function (event) {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', function (event) {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', function (event) {
    if (event.request.method !== 'GET' || new URL(event.request.url).origin !== self.location.origin) {
        return;
    }
    if (event.request.mode === 'navigate') {
        event.respondWith(fetch(event.request).catch(function () {
            return new Response(OFFLINE_PAGE, {
                headers: {'Content-Type': 'text/html; charset=utf-8'}
            });
        }));
    }
});
