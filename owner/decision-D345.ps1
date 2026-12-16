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
    row = '| D345 | Promotion list and new rolls from the final result (FRR.2) (owner, 2026-12-16) | Owner approved (2026-12-16, owner/decision-D345.md). (Task FRR.2) The promotion page and the roll page pick one published result sheet of the class from the previous (or no) academic year, via GET /academic/years/{id}/result-sheets?program_id=. Promotion: passed students pre-ticked, failed marked. Rolls: a new default way from the sheet (passed by position, then special promotions by total, then newcomers by admission); the old percent way stays under Advanced. roll_setups gains result_sheet_id BIGINT UNSIGNED NULL (new migration, FK result_sheets); NULL keeps the old way. Task: FRR.2. |' + '\n'
    def f(s):
        assert '| D345 |' not in s, 'D345 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-9]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_CONTROLLERS.update({'FRR.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D345: FRR.2 promotion list and rolls from the final result\n"
            "R21_APPROVED.update({'FRR.2': ('D345', ['FRR.1'])})\nR21_TABLES.update({'FRR.2': {'roll_setups': 'D345'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d345.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D345 FRR.2 promotion and rolls from the final result" -m "Change-Request: D345"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D345 FRR.2" -m "Change-Request: D345"
git push origin claude/r216-omr-d127
git log --oneline -3
