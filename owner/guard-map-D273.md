# Guard changes for D273 (agent's request, 2026-12-10)

> The agent cannot edit `infra/guard/agent_guard.py` (protected, G3). After D273 is approved, the guard still rejects every
> RM commit: C9 (task unknown), C3 (RM tables are not in the R3 scope) and C4 (RM controllers are not in any plan).
> Owner (or the owner's operations assistant): make these three changes in one commit with `Change-Request: D273`.

## 1. Task map (C9) - add to `R21_APPROVED`

```python
'RM.1': ('D273', ['R3.A']),
'RM.2': ('D273', ['RM.1']),
'RM.3': ('D273', ['RM.2']),
'RM.4': ('D273', ['RM.3']),
'RM.5': ('D273', ['RM.1']),
'RM.11': ('D273', ['RM.3']),
'RM.13': ('D273', ['RM.3', 'RM.5']),
```

## 2. Tables (C3) and controllers (C4) - after the R3 block (around line 132)

Only the tasks D273 made executable are opened; the rest of RM stays closed.

```python
    rmp = js('docs/release/rm-plan.json')   # D273: executable RM server tasks only
    if rmp:
        for t in rmp['tasks']:
            if t.get('executable') is True and t['id'] in R21_APPROVED and R21_APPROVED[t['id']][0] == 'D273':
                tables |= set(t['tables'])
                ctrl |= {c.split('\\')[-1] for c in t['controllers']}
                if t['id'] == 'RM.13': tables.add('vehicles')   # ALTER for driver_user_id
```

- RM tables opened this way: `mobile_devices`, `mobile_sync_operations`, `sync_conflicts`, `presence_networks`, `presence_events`, `presence_gaps`, `transport_trips`, `vehicle_locations`, `transport_boardings`.
- Two schema changes are on existing tables: `users.role` gains `driver`, and `vehicles` gains `driver_user_id`. `users` is already in the R1 scope. `vehicles` is not in the R1 or R3 scope, so the block above also opens `vehicles` together with RM.13.

## 3. Order

- The agent's spec commit under D273 sets `executable: true` on exactly these seven tasks in `docs/release/rm-scope.json`, then regenerates `rm-plan.json`. Change 2 reads that flag, so it opens nothing before then.
- Note: `infra/spec-verify/test_rm_plan.py` checks that no RM task is in the guard map (D271). Once change 1 lands, that test fails until the agent's D273 commit replaces it with "the guard map holds exactly the executable RM tasks". So land the guard commit together with the agent's D273 spec commit, or right after it.
