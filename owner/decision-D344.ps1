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
    row = '| D344 | FRR.1 may name ResultSheetController in routes (owner, 2026-12-16; completes D343) | Owner approved (2026-12-16, owner/decision-D344.md). (Task FRR.1) D343 adds POST /result-sheets/{id}/copy on ResultSheetController, a controller the guard allows only for AAD.2 (D197). The guard gets one line: FRR.1 may name ResultSheetController. Nothing else changes. Task: FRR.1. |' + '\n'
    def f(s):
        assert '| D344 |' not in s, 'D344 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-9]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'FRR.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D344: FRR.1 may name ResultSheetController (the copy route)\n"
            "R21_CONTROLLERS.update({'FRR.1': {'ResultSheetController': 'D344'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d344.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D344 FRR.1 may name ResultSheetController" -m "Change-Request: D344"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D344 FRR.1 controller" -m "Change-Request: D344"
git push origin claude/r216-omr-d127
git log --oneline -3
