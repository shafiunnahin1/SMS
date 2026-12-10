# Handover — custom domains on Cloudflare for SaaS (from the ops session, 2026-12-10)

For the coding agent working on `claude/r216-omr-d127`. Read this first, then the two files it points to.

## Where things are
- Local branch `claude/google-cloud-free-vm-8416e5` (not pushed), commits `6becc6fc`, `3f7435a4` and this handover:
  - `owner/decision-custom-domain-cloudflare-saas.md` — the decision row draft with a `D<n>` placeholder,
    plus the owner's PowerShell steps to add it.
  - `owner/custom-domain-cloudflare-saas.md` — the full build note; it moves to
    `docs/ops/custom-domain-cloudflare-saas.md` in the owner's decision commit.
- Get them onto your branch with:
  `git checkout claude/google-cloud-free-vm-8416e5 -- owner/decision-custom-domain-cloudflare-saas.md owner/custom-domain-cloudflare-saas.md owner/HANDOVER-custom-domain.md`

## Rules (do not skip)
1. **Do not build anything yet.** The note conflicts with `docs/modules/custom-domain.md` (Caddy). The owner must first
   add the decision row to `docs/LOCKED-DECISIONS.md` with the next free number. D269 is the mobile app; do not use it.
   Until that decision is on your branch, the task is blocked: say so in `docs/BLOCKED.md` and stop.
2. You may not edit `docs/**` or the decision yourself (G3/G4). The owner's commit carries `Change-Request: D<n>`.
3. After the decision lands: build per the note — Cloudflare Custom Hostnames API behind one service with an
   in-memory fake; no real Cloudflare calls in tests; no token in code, logs or commits (G8/G17).
4. One task per commit, `Task:` trailer, `docs/PROGRESS.md` updated, `agent_guard.py --staged` green.

## Already done outside code (do not redo)
- Cloudflare for SaaS active on `snlms.com` ($0, 100 hostnames free); fallback origin `domains.snlms.com` = active.
- DNS `domains.snlms.com` CNAME → tunnel `snlms-pc` (proxied); `*.snlms.com` and `snlms.com` → tunnel.
- Tunnel catch-all now `http://nginx:8080` (was 404), so any accepted custom hostname reaches nginx with its own
  `Host`. **The app must refuse a Host that is not `snlms.com`, a `{slug}.snlms.com`, or an `active` custom domain**
  — add a test for an unknown Host.
- WAF: custom rule "Block scanner paths"; rate limit 10 req / 10 s per IP on `/api/v1/auth/*`,
  `/api/v1/public/institutions*`, `/api/v1/public/learners*`. Expect 403/429 from Cloudflare there.

## Still the owner's
- Create the zone-scoped API token ("SSL and Certificates: Edit" + "Zone: Read", zone `snlms.com`) and put
  `CLOUDFLARE_ZONE_ID` / `CLOUDFLARE_API_TOKEN` in the server `.env`. Never ask for it in chat.
