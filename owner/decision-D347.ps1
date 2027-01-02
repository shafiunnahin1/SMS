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
    row = '| D347 | Next-year admission from the fee counter (YE.1) (owner, 2026-12-16) | Owner approved (2026-12-16, owner/decision-D347.md). (Task YE.1) For a current student without a place in the next open academic year, the fee counter offers next-year admission: the next class by class order is pre-picked and may be changed (a group where the class has groups). GET /fees/next-year-preview shows the chosen class admission-completing lines (D305, D324) and writes nothing. POST /fees/collect takes next_year {program_id, group_id}; when some money falls on those lines, the place is created in the same transaction as the receipt (same class repeat, other class admission), any amount confirms (D317); no money, no place; an existing place is used. No new table or column. Same permissions as the fee counter. Task: YE.1. |' + '\n'
    def f(s):
        assert '| D347 |' not in s, 'D347 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-9]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_TABLES.update({'FRR.2'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D347: YE.1 next-year admission from the fee counter\n"
            "R21_APPROVED.update({'YE.1': ('D347', ['FRR.2'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d347.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D347 YE.1 next-year admission from the fee counter" -m "Change-Request: D347"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D347 YE.1" -m "Change-Request: D347"
git push origin claude/r216-omr-d127
git log --oneline -3
