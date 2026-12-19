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
    row = ("| D283 | Supplementary payroll run: `payroll_runs.kind` widened to VARCHAR(16) (owner, 2026-12-11) | Owner approved (2026-12-11, choice (a) in docs/BLOCKED.md R3.7). "
           "(1) A new migration widens `payroll_runs.kind` from VARCHAR(12) to VARCHAR(16) so `supplementary` (13 characters) fits; no row is changed or deleted; "
           "`docs/database/schema.sql` is updated to match. (2) `PayrollRunService` accepts kind `supplementary`. (3) A supplementary run is for a correction after the "
           "month's regular run is already approved or paid: it may start only when that month has a regular run in status approved or paid (else 422); it carries only "
           "approved, not-yet-paid non-bonus `salary_adjustments` of that month (arrear, recovery, overtime, fine, other), never salary structures or attendance, and does "
           "not deduct PF, tax at source or advance installments (those stay with regular runs); a payee with no such adjustment gets no item. Several supplementary runs "
           "in one month are told apart by `label`. (4) Same lifecycle, approval, freeze and payment as other runs (D32, D33, D104). "
           "Task: PRS.1. Commits carry `Task: PRS.1` and `Change-Request: D283`. |\n")
    def f(s):
        assert '| D283 |' not in s, 'D283 exists already'
        i = s.index('| D282 |'); j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'IPS.1':"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D283: supplementary payroll run, payroll_runs.kind VARCHAR(16) (PRS.1)\n"
                        "R21_APPROVED.update({'PRS.1': ('D283', ['IPS.1'])})\n"
                        "R21_TABLES.update({'PRS.1': {'payroll_runs': 'D283'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d283.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D283 supplementary payroll run, payroll_runs.kind VARCHAR(16)" -m "Change-Request: D283"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D283 PRS.1" -m "Change-Request: D283"
git push origin claude/r216-omr-d127
git log --oneline -3
