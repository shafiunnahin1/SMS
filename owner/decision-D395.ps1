$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, re, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
step = sys.argv[1]
if step == 'decision':
    row = """| D395 | The moving school bus on a map, from the driver's phone (BUS.1-BUS.4) (owner, 2027-01-01; amends D268 (8), D269 (3), D273 (2) for RM.13) | Owner approved (owner/decision-D395.md; approved by running owner/decision-D395.ps1). The app runs the website, so these four tasks replace RM.13 and RM.14, which are not built; RM.3 is not needed for them and stays as it is. On only when the modules `transport` and `gps` are both on. The location of a student's or guardian's phone is never taken; no passenger backup source and no QR. (1) BUS.1, server, after UPL.4: `BusController`; `vehicles.driver_user_id` names an active `institution_staff` user, who keeps the normal staff login (no `driver` login); tables `transport_trips` (with a hashed key of the trip by which the phone sends points), `vehicle_locations` and `transport_boardings`, and nullable `route_stops.latitude` / `longitude`, by append-only migrations and `schema.sql`. One active trip per bus; only the paired driver starts or ends it; it ends by itself after 3 hours; points outside an active trip are refused; points sent late but recorded within the trip are taken; an impossible jump or poor accuracy is flagged and not shown. Locations and boardings are deleted after 30 days by a daily job, and a student's boardings with the student's erasure; the trip summary stays. No location, name or phone in logs. (2) BUS.2, after BUS.1: the driver's page for the paired staff user only, needing no duty key; the driver's acknowledgement is audited before the first trip; in a browser points go while the page is open, in a new app version also in the background with a fixed notification (written instructions in owner/, the app code is elsewhere); starting needs the internet, later points wait on the phone; the privacy page gets exactly the text of section 6 of the decision file, with its day of publishing. (3) BUS.3, after BUS.2: admin sees every moving bus and the tracks of the last 30 days; a parent or student sees only the bus of the own (child's) route during a trip, never old tracks; no new point for 5 minutes shows "no signal"; stops are placed on the map by the admin; next stop from stop positions and scheduled times, no traffic estimate. OpenStreetMap tiles without a key, the credit always visible, the address in config so it can be changed, and the same facts in words when the map does not load. The npm package `leaflet` 1.9.4 is added (G7), loaded only on map pages. (4) BUS.4, after BUS.3: the driver marks boarded / left on the own route's list (name and stop only); parents see their own child's; a push to parents, off by default, never an SMS. |""" + '\n'
    def f(s):
        assert '| D395 |' not in s, 'D395 exists already'
        i = s.index('\n| D394 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        assert "'BUS.1'" not in s, 'BUS exists already'
        i = s.index("R21_CONTROLLERS.update({'UPL.3'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D395: the moving school bus on a map\n"
            "R21_APPROVED.update({'BUS.1': ('D395', ['UPL.4']), 'BUS.2': ('D395', ['BUS.1']), 'BUS.3': ('D395', ['BUS.2']), 'BUS.4': ('D395', ['BUS.3'])})\n"
            "R21_TABLES.update({'BUS.1': {t: 'D395' for t in ('vehicles', 'route_stops', 'transport_trips', 'vehicle_locations', 'transport_boardings')}})\n"
            "R21_CONTROLLERS.update({t: {'BusController': 'D395'} for t in ('BUS.1', 'BUS.2', 'BUS.3', 'BUS.4')})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d395.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D395 the moving school bus on a map (BUS.1-BUS.4)" -m "Change-Request: D395"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D395 BUS.1-BUS.4" -m "Change-Request: D395"
git push origin claude/r216-omr-d127
git log --oneline -3
