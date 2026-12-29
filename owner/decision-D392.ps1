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
    row = """| D392 | Fewer menu lines for the other roles (MENU.24, MENU.25) (owner, 2026-12-29; extends D360) | Owner approved (owner/decision-D392.md; approved by running owner/decision-D392.ps1). Pages of one kind become tabs of one menu line, as D360 did for the admin and the accountant: (1) MENU.24, after MENU.23: the teacher. (2) MENU.25, after MENU.24: the student, the guardian and the staff. Addresses and permissions do not change, old links go on working, nobody gains or loses access. No new table, column or package. |""" + '\n'
    def f(s):
        assert '| D392 |' not in s, 'D392 exists already'
        i = s.index('\n| D391 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        i = s.index("R21_CONTROLLERS.update({'QBUP.1'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D392: fewer menu lines for the other roles\n"
            "R21_APPROVED.update({'MENU.24': ('D392', ['MENU.23']), 'MENU.25': ('D392', ['MENU.24'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d392.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D392 fewer menu lines for the other roles (MENU.24, MENU.25)" -m "Change-Request: D392"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D392 MENU.24, MENU.25" -m "Change-Request: D392"
git push origin claude/r216-omr-d127
git log --oneline -3
