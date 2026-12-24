$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
# D360 already covers every menu ("the same rule is applied menu by menu to the other menus, one menu per task").
# This only lets the guard accept the next tasks MENU.4 to MENU.23 (two per menu: fold the pages, then write the guides).
$py = @'
import io, sys
p = 'infra/guard/agent_guard.py'
s = io.open(p, encoding='utf-8', newline='').read()
assert "'MENU.4'" not in s, 'MENU.4 exists already'
anchor = "R21_APPROVED.update({'MENU.1': ('D360'"
i = s.index(anchor); j = s.index('\n', i) + 1
s = s[:j] + "# D360: the other menus, one per task (MENU.4-MENU.23)\nR21_APPROVED.update({'MENU.4': ('D360', ['MENU.3']), 'MENU.5': ('D360', ['MENU.4']), 'MENU.6': ('D360', ['MENU.5']), 'MENU.7': ('D360', ['MENU.6']), 'MENU.8': ('D360', ['MENU.7']), 'MENU.9': ('D360', ['MENU.8']), 'MENU.10': ('D360', ['MENU.9']), 'MENU.11': ('D360', ['MENU.10']), 'MENU.12': ('D360', ['MENU.11']), 'MENU.13': ('D360', ['MENU.12']), 'MENU.14': ('D360', ['MENU.13']), 'MENU.15': ('D360', ['MENU.14']), 'MENU.16': ('D360', ['MENU.15']), 'MENU.17': ('D360', ['MENU.16']), 'MENU.18': ('D360', ['MENU.17']), 'MENU.19': ('D360', ['MENU.18']), 'MENU.20': ('D360', ['MENU.19']), 'MENU.21': ('D360', ['MENU.20']), 'MENU.22': ('D360', ['MENU.21']), 'MENU.23': ('D360', ['MENU.22'])})\n" + s[j:]
io.open(p, 'w', encoding='utf-8', newline='').write(s)
'@
$f = Join-Path $env:TEMP "d360b.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D360 MENU.4-23 (the other menus)" -m "Change-Request: D360"
git push origin claude/r216-omr-d127
git log --oneline -2
