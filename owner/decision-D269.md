# D269 — draft for the owner (copy the row below into docs/LOCKED-DECISIONS.md right after the last row; if D269 is already taken, use the next free number everywhere)

| D269 | Custom domains run on Cloudflare for SaaS, not Caddy (amends `docs/modules/custom-domain.md` Part A/B/C) | Owner approved (2026-12-10). The platform is served through a Cloudflare Tunnel with no public ports, so custom domains use Cloudflare for SaaS (Custom Hostnames) as described in `docs/ops/custom-domain-cloudflare-saas.md`, which becomes part of the spec. (1) Dropped from the spec: Caddy, on-demand TLS, the `ask`/`tls-check` internal endpoint, `WarmDomainCertificate`, the `dns_get_record` CNAME/A ownership check and `DOMAIN_A_TARGET`. (2) Ownership and TLS = Cloudflare custom hostname: the app creates it with `POST /zones/{zone}/custom_hostnames` (HTTP DCV, DV, min TLS 1.2), polls `GET .../custom_hostnames/{id}` and deletes it when the domain is removed or the institution is suspended/closed; a domain becomes `active` only when the hostname `status` and `ssl.status` are both `active`, plus Super Admin approval while `DOMAIN_REQUIRE_APPROVAL=true`. (3) Customers point a CNAME to `DOMAIN_CNAME_TARGET=domains.snlms.com`; apex domains only through a DNS provider with CNAME flattening/ALIAS, otherwise `www.` or another subdomain. (4) `institution_domains` gains one nullable column for the Cloudflare hostname id (and the last verification error text); schema.sql updated in the implementation commit. (5) New config `CLOUDFLARE_ZONE_ID`, `CLOUDFLARE_API_TOKEN` (zone `snlms.com` only, "SSL and Certificates: Edit" + "Zone: Read"); placeholders only in `.env.example`; the owner creates and stores the token; tests use an in-memory fake and never call Cloudflare. (6) Everything else in `custom-domain.md` stays: state machine, module flag `custom_domain`, `DOMAIN_MAX_PER_INSTITUTION`, reserved slugs, tenant resolution only by an `active` domain (an unknown Host gets no tenant), payment callbacks only on the central host, Part G tenant-isolation tests. Implementation commits carry `Change-Request: D269`. |

## How to add it (Windows PowerShell, one command per line)

    cd "E:\Projects\School Management"
    git checkout claude/r216-omr-d127
    git pull --no-rebase origin claude/r216-omr-d127
    git checkout claude/google-cloud-free-vm-8416e5 -- owner/decision-D269.md owner/custom-domain-cloudflare-saas.md
    git mv owner/custom-domain-cloudflare-saas.md docs/ops/custom-domain-cloudflare-saas.md
    notepad owner\decision-D269.md
    notepad docs\LOCKED-DECISIONS.md
    # Ctrl+F the last "| D2" row, press End, Enter, Ctrl+V the row, Ctrl+S, close
    git status
    git add docs/LOCKED-DECISIONS.md owner/decision-D269.md docs/ops/custom-domain-cloudflare-saas.md
    git commit -m "decision: D269 custom domains on Cloudflare for SaaS" -m "Change-Request: D269"
    git push origin claude/r216-omr-d127
