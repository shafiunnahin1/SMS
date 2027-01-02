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
    row = '| D346 | New rolls from the result sheet: everyone by total (changes D345) (owner, 2026-12-16) | Owner approved (2026-12-16, owner/decision-D346.md). (Task FRR.2) Rolls from a result sheet rank every student with a result on it by total (pass, fail or special promotion alike); equal totals by old roll, then student; then returning students without a result; then newcomers in admission order. Hand rolls and the lock stay. The promotion page (passed pre-ticked) is unchanged. No new table, column or route. Task: FRR.2. |' + '\n'
    def f(s):
        assert '| D346 |' not in s, 'D346 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-9]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
'@
$f = Join-Path $env:TEMP "d346.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D346 FRR.2 rolls by total" -m "Change-Request: D346"
git push origin claude/r216-omr-d127
git log --oneline -3
