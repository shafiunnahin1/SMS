# Custom Domain — Cloudflare for SaaS (owner's operator note, 2026-12-10)

> **Adopted by D270 (owner, 2026-12-10).** Where this note and `docs/modules/custom-domain.md` differ, this note and D270 win.

> **Status:** written by the owner's operations assistant. It describes how the platform is actually hosted today
> and what the code must do to match. **It conflicts with `docs/modules/custom-domain.md` (Caddy + on-demand TLS + DNS
> lookup).** A coding agent must NOT build from this file until the owner records a new `D<n>` in
> `docs/LOCKED-DECISIONS.md` that adopts it (Change-Request protocol, `docs/ops/agent-guardrails.md` §4).
> Until then: log the conflict in `docs/BLOCKED.md` and stop.

## 1. How the platform is hosted (fact, not proposal)

```
Visitor ──HTTPS──▶ Cloudflare edge ──Tunnel (snlms-pc)──▶ nginx:8080 (Docker, WSL2 on the owner's PC)
```

- **No public ports, no Caddy, no certificates on the server.** Cloudflare terminates TLS for every host.
- Base domain: `snlms.com` (the spec's `schoolapp.com`). Tenant subdomains `{slug}.snlms.com` already work:
  DNS `*.snlms.com` → tunnel, tunnel route `*.snlms.com` → `http://nginx:8080`.
- Tunnel catch-all route → `http://nginx:8080` (so any custom hostname Cloudflare accepts reaches nginx with its
  own `Host` header).
- `domains.snlms.com` — proxied CNAME to the tunnel; this is the **fallback origin** and the **CNAME target**
  customers point to.
- Cloudflare zone rules (WAF custom rule "Block scanner paths", rate limit on `/api/v1/auth/*`,
  `/api/v1/public/institutions*`, `/api/v1/public/learners*`) also apply to custom hostnames.
- Cloudflare for SaaS: first 100 custom hostnames free, then usage-billed by Cloudflare.

## 2. What changes versus `docs/modules/custom-domain.md`

| Spec (Caddy) | Actual hosting (Cloudflare for SaaS) |
|---|---|
| Caddy on-demand TLS + `ask` endpoint (`/internal/tls-check`) | Not used. Cloudflare issues the certificate per custom hostname. Do not build the `ask` endpoint or `WarmDomainCertificate`. |
| Ownership = `dns_get_record` CNAME/A check | Ownership = Cloudflare custom-hostname status. The app creates the hostname through the Cloudflare API and polls it. |
| `DOMAIN_A_TARGET` (server IP) for apex domains | There is no stable public IP. Apex domains need a DNS provider with CNAME flattening / ALIAS / ANAME; otherwise the institution uses `www.` (or another subdomain). |
| "Cloudflare proxy off" instruction to customers | Irrelevant: the customer's DNS just CNAMEs to `domains.snlms.com`. |

Everything else in the spec stays: `institution_domains` table and its state machine, module flag `custom_domain`,
`DOMAIN_REQUIRE_APPROVAL`, `DOMAIN_MAX_PER_INSTITUTION`, reserved slugs, tenant resolution by `active` domain only,
payment callbacks only on the central host, tenant isolation tests (Part G).

## 3. Cloudflare API contract the code needs

Base: `https://api.cloudflare.com/client/v4`, header `Authorization: Bearer ${CLOUDFLARE_API_TOKEN}`.

| Action | Call |
|---|---|
| Register a domain | `POST /zones/{CLOUDFLARE_ZONE_ID}/custom_hostnames` body `{"hostname":"www.abcschool.edu.bd","ssl":{"method":"http","type":"dv","settings":{"min_tls_version":"1.2"}}}` → store returned `id` |
| Check status | `GET /zones/{zone}/custom_hostnames/{id}` → `result.status` (`pending`, `active`, `moved`, `blocked`, …), `result.ssl.status` (`pending_validation`, `active`, …), `result.verification_errors[]` |
| Remove | `DELETE /zones/{zone}/custom_hostnames/{id}` (domain removed, institution suspended/closed) |

- A domain becomes `active` in our table only when **both** `status == active` and `ssl.status == active`
  (plus Super Admin approval when `DOMAIN_REQUIRE_APPROVAL=true`).
- HTTP DCV completes automatically once the customer's CNAME points to `domains.snlms.com`; show
  `verification_errors` to the institution admin in plain Bangla.
- Never submit a hostname under `snlms.com`, a reserved name, or one already owned by another institution.
- Put the client behind one service (e.g. `CloudflareCustomHostnames`) with an in-memory fake for tests; tests never
  call the real API (G17). Store the Cloudflare `id` (new column → needs the same decision; schema.sql is the source of truth).

## 4. Configuration (placeholders only in `.env.example`)

```
DOMAIN_CNAME_TARGET=domains.snlms.com
CLOUDFLARE_ZONE_ID=
CLOUDFLARE_API_TOKEN=          # owner creates; zone snlms.com only; "SSL and Certificates: Edit" + "Zone: Read"
```

The token is created and stored by the owner on the server. Agents never see, request, log or commit it.

## 5. Owner checklist (outside code)

- [x] Tunnel catch-all → `http://nginx:8080`
- [x] DNS `domains.snlms.com` CNAME → tunnel (proxied)
- [x] Cloudflare for SaaS enabled on `snlms.com`; fallback origin `domains.snlms.com` (status active, 2026-12-10)
- [ ] Create the zone-scoped API token above and put it in the server `.env`
- [ ] Record the `D<n>` decision adopting this note, then copy this file to the working branch

## 6. D281: buying a domain here (owner checklist)
- The same server token gains **Account → Registrar Domains: Admin**, and **Zone → DNS: Edit** + **Zone: Read** for all zones of the platform account (a bought domain gets its own zone). Set `CLOUDFLARE_ACCOUNT_ID` on the server next to `CLOUDFLARE_ZONE_ID` (read through `config/tenancy.php` `cloudflare.account_id`).
- In the Cloudflare dashboard: a billing profile with a default payment method, a default registrant contact, and the Domain Registration Agreement accepted.
- Super Admin → domain purchase settings: switch on, set the taka-per-dollar rate and the fee.
- Buy one cheap test domain first and confirm it becomes active (registration → custom hostname → DNS-only CNAME at the apex of the new zone).
- Auto-renew is off for every bought domain except between a paid wallet renewal and Cloudflare's renewal; do not switch it on by hand in the dashboard (the daily check switches it off again).

