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
    row = '| D361 | No print buttons on pages with nothing to print (PRB.1) (owner, 2026-12-24; amends D360 (2)) | Owner approved (2026-12-24): D360 (2) put Print, PDF, JPG and Share on every page; pages with nothing to print do not show them: every role\'s dashboard, the own profile page, settings pages and the AI assistant chat. The question paper preview also drops them, because its own Print, PDF and image buttons make the real paper (like the cash book). Every other page keeps the four buttons; admit cards and tabulation keep them too, because their own buttons have no JPG or Share. |\n'
    def f(s):
        assert '| D361 |' not in s, 'D361 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'MENU.4': ('D360'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D361: no print buttons on pages with nothing to print\n"
            "R21_APPROVED.update({'PRB.1': ('D361', ['MENU.11'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d361.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D361 no print buttons on pages with nothing to print (PRB.1)" -m "Change-Request: D361"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D361 PRB.1" -m "Change-Request: D361"
git push origin claude/r216-omr-d127
git log --oneline -3
