$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io
p = 'infra/guard/agent_guard.py'
s = io.open(p, encoding='utf-8', newline='').read()
assert "'ThemePresetController': 'D260'" not in s, 'already added'
i = s.index("R21_CONTROLLERS.update({'CDM.1'"); j = s.index('\n', i) + 1
nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
new = "R21_CONTROLLERS.update({'SAP.2': {'ThemePresetController': 'D260'}, 'SAP.3': {'DomainApprovalController': 'D260'}})   # D260: the Super Admin's theme preset and custom domain pages"
io.open(p, 'w', encoding='utf-8', newline='').write(s[:j] + new + nl + s[j:])
'@
$f = Join-Path $env:TEMP "guard260.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D260 controllers of SAP.2 and SAP.3" -m "Change-Request: D260"
git push origin claude/r216-omr-d127
git log --oneline -2
