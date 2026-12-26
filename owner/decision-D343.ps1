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
    row = '| D343 | Final result rules on the result sheet (FRR.1) (owner, 2026-12-16) | Owner approved (2026-12-16, owner/decision-D343.md). (Task FRR.1) No new table or column: result_sheets.rule gains exam-group components (the sheet class exam in the group; 422 if none), continuous groups averaged or best n with weight 0 allowed, max_fail_subjects 0-5 (default 0), absent zero or proportional, missing marks block computing with a list, tie_rule shared or last main group then old roll, and POST /result-sheets/{id}/copy to another class of the same year (group components only). Old sheets compute as before. Task: FRR.1. |' + '\n'
    def f(s):
        assert '| D343 |' not in s, 'D343 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-9]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_TABLES.update({'EXF.3'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D343: FRR.1 final result rules on the result sheet\n"
            "R21_APPROVED.update({'FRR.1': ('D343', ['EXF.4'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d343.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D343 FRR.1 final result rules" -m "Change-Request: D343"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D343 FRR.1" -m "Change-Request: D343"
git push origin claude/r216-omr-d127
git log --oneline -3
