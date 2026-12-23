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
    row = '| D358 | The accountant also closes and undoes a cash book period (CASHC.2) (owner, 2026-12-23; amends D357 (6)) | Owner approved (2026-12-23). D357 (6) is changed: the accountant may close a cash book period and undo the latest close (with a reason), the same as the admin; institution staff with the cash book duty still only see the periods and the preview. Everything else in D357 is unchanged. The route list, the role matrix and the page guide follow. Task: CASHC.2. |\n'
    def f(s):
        assert '| D358 |' not in s, 'D358 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CASHC.1': ('D357'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D358: the accountant also closes a cash book period (CASHC.2)\n"
            "R21_APPROVED.update({'CASHC.2': ('D358', ['CASHC.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d358.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D358 accountant closes the cash book period (CASHC.2)" -m "Change-Request: D358"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D358 CASHC.2" -m "Change-Request: D358"
git push origin claude/r216-omr-d127
git log --oneline -3
