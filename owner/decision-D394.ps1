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
    row = """| D394 | One upload area for every file: choose, drop, paste, link; files shared from other apps (UPL.1-UPL.4) (owner, 2026-12-30; extends D354, amends D378 (3)) | Owner approved (owner/decision-D394.md; approved by running owner/decision-D394.ps1). (1) UPL.1, after LVF.3: one upload component where a file is chosen from the device, dropped or pasted; the whole page takes a drop or a paste while such an area is on it; with several areas the person is asked which one, a drop straight on an area goes there, an open modal takes it alone; text or a link pasted into a text field stays text and the question editor keeps its own picture paste; a drop or paste never submits by itself, and where choosing a file uploads at once a dropped or pasted file is shown first and confirmed; file name, true percentage and a done state, colours from the theme tokens, no motion under reduced motion; a paste button where the device allows it; first on student import, homework and wallet receipts. (2) UPL.2, after UPL.1: the same area at every other place that takes a file; types, size limits, permissions, server checks, the photo placing of D354 and the camera buttons stay as they are. (3) UPL.3, after UPL.2: a pasted link brings the file into the area; the server fetches it (`LinkFileController`) for a signed-in person and passes it on without storing it: https only, no private or internal address (checked at every redirect), the limit of the place and at most 20 MB, 30 seconds, 10 a minute per person, only the types of the place, the address never logged; public Google Drive files too; not for live camera pictures, exam proctoring or institution backups. (4) UPL.4, after UPL.3: files shared from other Android apps, by the web app manifest (`share_target`) of a site on the home screen and by the Android app (written instructions in owner/, the app code is elsewhere); a page asks where the file goes, listing only places the person may use and whose types fit; the file waits on the phone only and is removed once used, at logout or after 24 hours. For this the service worker of D378 (3) may handle that one share address; still no cache and no other fetch handling. Not included: the share list of iPhone, sites that need a login, new file types or larger limits. No new table or package. |""" + '\n'
    def f(s):
        assert '| D394 |' not in s, 'D394 exists already'
        i = s.index('\n| D393 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        assert "'UPL.1'" not in s, 'UPL exists already'
        i = s.index("R21_TABLES.update({'LVF.2'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D394: one upload area for every file, links, files shared from other apps\n"
            "R21_APPROVED.update({'UPL.1': ('D394', ['LVF.3']), 'UPL.2': ('D394', ['UPL.1']), 'UPL.3': ('D394', ['UPL.2']), 'UPL.4': ('D394', ['UPL.3'])})\n"
            "R21_CONTROLLERS.update({'UPL.3': {'LinkFileController': 'D394'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d394.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D394 one upload area, links and shared files (UPL.1-UPL.4)" -m "Change-Request: D394"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D394 UPL.1-UPL.4" -m "Change-Request: D394"
git push origin claude/r216-omr-d127
git log --oneline -3
