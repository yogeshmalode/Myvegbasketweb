const OFFLINE_PAGE = '<!doctype html><html lang="mr-IN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#155d3b"><title>MyVegBasket Farmer Portal</title><style>*{box-sizing:border-box}body{font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:radial-gradient(ellipse at 90% 5%,#e0efcf,transparent 30rem),#f7f8f0;color:#20352b;margin:0;padding:20px;min-height:100vh;display:grid;place-items:center}main{width:min(520px,100%);background:#fff;border:1px solid #e2eade;border-radius:24px;padding:clamp(24px,6vw,42px);box-shadow:0 16px 40px #1d422a14}.mark{display:grid;width:58px;height:58px;place-items:center;border-radius:19px;background:#e8f4e8;font-size:30px}.eyebrow{margin:18px 0 6px;color:#66836b;font-size:.75rem;font-weight:800;letter-spacing:.13em}h1{margin:0;color:#0e4029;font-size:clamp(1.6rem,6vw,2rem)}p{font-size:1.08rem;line-height:1.7;color:#52665a}button{width:100%;min-height:52px;font:inherit;font-weight:750;padding:12px 18px;border:0;border-radius:14px;background:#155d3b;color:white;cursor:pointer}</style></head><body><main><span class="mark" aria-hidden="true">🌱</span><p class="eyebrow">MYVEGBASKET FARMER PORTAL</p><h1>इंटरनेट जोडणी नाही</h1><p>मागणी पाहण्यासाठी किंवा उत्तर पाठवण्यासाठी इंटरनेट सुरू करा आणि पुन्हा प्रयत्न करा.</p><button onclick="location.reload()">पुन्हा प्रयत्न करा</button></main></body></html>';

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
