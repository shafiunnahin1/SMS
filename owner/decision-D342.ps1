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
    row = '| D342 | EXF.3 may change exam_groups (owner, 2026-12-15; completes D341) | Owner approved (2026-12-15, owner/decision-D342.md). (Task EXF.3) D341 adds exam_groups.kind in a new migration, but the guard table list allows exam_groups only for EXG.1 (D297). The guard gets one line: EXF.3 may change exam_groups. Nothing else changes. Task: EXF.3. |' + '\n'
    def f(s):
        assert '| D342 |' not in s, 'D342 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-9]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'EXF.3'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D342: EXF.3 may change exam_groups (the kind column)\n"
            "R21_TABLES.update({'EXF.3': {'exam_groups': 'D342'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d336.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D342 EXF.3 may change exam_groups" -m "Change-Request: D342"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D342 EXF.3 table" -m "Change-Request: D342"
git push origin claude/r216-omr-d127
git log --oneline -3
