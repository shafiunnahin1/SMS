$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
step = sys.argv[1]
if step == 'decision':
    row = ("| D284 | Easier phone menu and a cleaner Website settings page (owner, 2026-12-11) | Owner approved (2026-12-11). Layout only, no change to routes, API, permissions, validation, field names or save/upload behaviour; no new package. "
           "(1) UIX.1: below 1024px (phone menu drawer) every menu row is 44px tall with 16px text and rows never shrink, so a finger hits the intended item; desktop sizes stay as they are. "
           "(2) UIX.2: /admin/settings/website is grouped into five titled sections with a helper line each (public website; introduction and pictures; admission; contact; Google preview), "
           "a page description, a clear View site link, logo and large-image previews with a placeholder, the file limits and a clear upload button, a search-result style Google preview, "
           "and a save bar that says pictures save at once and shows a line when fields need fixing; width limited on desktop, stacked on phones, no sideways scroll at 360px; "
           "new text in bn and en. Tasks UIX.1 and UIX.2, commits carry `Change-Request: D284`. |\n")
    def f(s):
        assert '| D284 |' not in s, 'D284 exists already'
        i = s.index('| D283 |'); j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'PRS.1':"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D284: phone menu rows and the Website settings page layout (UI only)\n"
                        "R21_APPROVED.update({'UIX.1': ('D284', ['IPS.1']), 'UIX.2': ('D284', ['IPS.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d284.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D284 phone menu rows and Website settings layout" -m "Change-Request: D284"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D284 UIX.1 UIX.2" -m "Change-Request: D284"
git push origin claude/r216-omr-d127
git log --oneline -3
