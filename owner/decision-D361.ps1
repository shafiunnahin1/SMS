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
    row = '| D361 | Print only where there is something to print; the full student list prints on A4 (PRB.1, PRB.2) (owner, 2026-12-24; amends D360 (2)) | Owner approved (2026-12-24): (1) D360 (2) put Print, PDF, JPG and Share on every page; they now show only on pages that hold a list (a table) or a receipt or other document, and not on pages with nothing to print, such as the dashboards, the own profile, settings and the AI assistant chat. The question paper preview drops them too, because its own Print, PDF and image buttons make the real paper (like the cash book). (2) the student list prints every student or every student matching the filters, not only the page on screen, on A4 paper, with the columns name, phone number, class, roll and present address; the academic year is printed above the list; when every listed student is in one class, the class moves above the list instead of a column; when all share one village, the union and village move above the list; when all share one union but not one village, the union moves above the list and the village stays in each row. |\n'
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
        return s[:j] + ("# D361: print only lists and documents; the full student list on A4\n"
            "R21_APPROVED.update({'PRB.1': ('D361', ['MENU.11']), 'PRB.2': ('D361', ['PRB.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d361.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D361 print only where there is something to print, full student list on A4 (PRB.1-2)" -m "Change-Request: D361"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D361 PRB.1-2" -m "Change-Request: D361"
git push origin claude/r216-omr-d127
git log --oneline -3
