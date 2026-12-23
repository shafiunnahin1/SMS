$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, sys
p = 'infra/guard/agent_guard.py'
s = io.open(p, encoding='utf-8', newline='').read()
assert "'cash_book_periods'" not in s, 'already added'
anchor = "R21_APPROVED.update({'CASHC.1': ('D357'"
i = s.index(anchor); j = s.index('\n', i) + 1
t = s[:j] + "R21_TABLES.update({'CASHC.1': {'cash_book_periods': 'D357'}})\n" + s[j:]
io.open(p, 'w', encoding='utf-8', newline='').write(t)
'@
$f = Join-Path $env:TEMP "d357t.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D357 CASHC.1 table cash_book_periods" -m "Change-Request: D357"
git push origin claude/r216-omr-d127
git log --oneline -2
