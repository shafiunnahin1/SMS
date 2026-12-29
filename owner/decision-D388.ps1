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
    row = """| D388 | The task ids of D387 are QBL.1, QBL.2 and QBL.3 (amends D387 in the names only) | Owner approved (owner/decision-D388.md; approved by running owner/decision-D388.ps1). The id QBS.1 already belongs to D176 (question selections survive a refresh), so D387 may not use it. Wherever D387 says QBS.1, QBS.2 or QBS.3, read QBL.1 (lists and read marks), QBL.2 (reading time) and QBL.3 (comments). The scope, tables, controllers and order of D387 stay as they are; in the guard QBS.1 is D176's again. Tasks: QBL.1, QBL.2, QBL.3. |""" + '\n'
    def f(s):
        assert '| D388 |' not in s, 'D388 exists already'
        i = s.index('\n| D387 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        i = s.index("# D387: lists, read marks"); j = s.index("R21_CONTROLLERS.update({'QBS.1'", i); j = s.index('\n', j) + 1
        b = s[i:j]; assert b.count('\n') == 4 and b.count("'QBS.") == 11, b
        return s[:i] + b.replace("'QBS.", "'QBL.").replace("# D387: ", "# D387 (task ids D388): ") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d388.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D388 the tasks of D387 are QBL.1, QBL.2, QBL.3" -m "Change-Request: D388"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D388 QBL.1, QBL.2, QBL.3 for D387" -m "Change-Request: D388"
git push origin claude/r216-omr-d127
git log --oneline -3
