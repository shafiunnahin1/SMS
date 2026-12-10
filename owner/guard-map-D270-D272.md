# Guard task map for D270 and D272 (agent's request, 2026-12-10)

> The agent cannot edit `infra/guard/agent_guard.py` (protected, G3). D270 and D272 are approved, but the guard's
> `R21_APPROVED` map does not know their tasks yet, so every code commit for them would be rejected (C9).
> Owner (or the owner's operations assistant): add these three entries to `R21_APPROVED` in `infra/guard/agent_guard.py`,
> in one commit with `Change-Request: D270` (and D272), the same way D251's LND.1/LND.2 were added.

```python
'CDM.1': ('D270', ['LND.2']),
'CDM.2': ('D270', ['CDM.1']),
'LND.3': ('D272', ['LND.2']),
```

- `CDM.1` - D270 (9): custom domains backend (migration `institution_domains` incl. `cloudflare_hostname_id`, model, `CloudflareCustomHostnames` + fake, `/admin/domains`, jobs, tenant resolution by active domain, tests).
- `CDM.2` - D270 (9): the institution's `/admin/settings/domain` screen.
- `LND.3` - D272 (6): public signups get every module of their type on the 30-day trial.
- Dependencies: `LND.2` is the last landing/signup task already done; `CDM.2` needs `CDM.1`.
- D260's `SAP.3` (`/super-admin/domains`) keeps its entry; it will be built after `CDM.1`.
- D270 (4) also needs `docs/database/schema.sql` (the new column) and `api/.env.example` (the three placeholders) changed in a spec commit under `Change-Request: D270`; the agent does not write those protected files either. If the guard also needs the new column registered (C3, migration only for current-release tables), add `institution_domains` to the current release's allowed tables.
