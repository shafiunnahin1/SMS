# খসড়া সিদ্ধান্ত D319 — nginx redirect-এ ভেতরের port নয়; /ips-live/ শুধু মূল snlms.com-এ

> এজেন্টের খসড়া (2026-12-14)। এজেন্ট এটি অনুমোদন করেনি এবং `docs/LOCKED-DECISIONS.md`-এ যোগ করেনি।
> অনুমোদন করলে সারিটি D318-এর পরে যোগ হবে, আলাদা commit-এ, trailer `Change-Request: D319` সহ।

## সমস্যা (live সাইটে মাপা)
- `https://snlms.com/ips-live/privacy/` (শেষে `/`) ঠিক খোলে।
- `https://snlms.com/ips-live/privacy` (শেষে `/` ছাড়া) ভাঙা: nginx 301 দিয়ে `http://snlms.com:8080/...`-এ পাঠায়।
  কারণ nginx ভেতরে 127.0.0.1:8080-এ plain HTTP শোনে (Cloudflare Tunnel-এর পেছনে), আর redirect-এ নিজের port ও `http` লিখে দেয়।
- `https://ips.snlms.com/ips-live/privacy/` — tenant সাবডোমেইনেও পাতাটি খোলে, অথচ মালিক শুধু মূল snlms.com চেয়েছিলেন।

## সারি (খসড়া)

| D319 | nginx redirects stay on the public address; /ips-live/ only on the central host (owner, 2026-12-14) | Owner approved (2026-12-14). Change in `infra/nginx.conf` only, allowed under this decision: (1) add `absolute_redirect off;` in the `server` block, so nginx's own directory redirects (`/x` → `/x/`) send a relative `Location` and never `http://…:8080`; nothing else in redirects changes. (2) `location ^~ /ips-live/` answers only when `$host` is the central host (`snlms.com`, `www.snlms.com`); on any tenant subdomain or custom domain it returns 404. Static files keep their current cache headers. (3) No route, table, package or app-code change. (4) Check after deploy: `curl -sI https://snlms.com/ips-live/privacy` gives 301 to `/ips-live/privacy/` (no `:8080`, no `http://`), the slash URL gives 200, `https://ips.snlms.com/ips-live/privacy/` gives 404. Task: NGX.1. |

## কী হবে
- `/` ছাড়া ঠিকানা খুললে ব্রাউজার ঠিক `/`-যুক্ত ঠিকানায় যাবে।
- পাতাটি শুধু snlms.com আর www.snlms.com-এ খুলবে, প্রতিষ্ঠানের সাবডোমেইনে 404।
- live সাইটে লাগাতে server-এ nginx reload লাগবে (deploy script দেব)।
