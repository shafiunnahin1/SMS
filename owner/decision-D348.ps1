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
    row = '| D348 | Year-end and new academic year page (YE.3) (owner, 2026-12-16) | Owner approved (2026-12-16, owner/decision-D348.md). (Task YE.3) One menu item Year end and new academic year (school / college, admin and teacher menus) replaces the next-year, new rolls and new sections items; those pages and their old addresses still open from its steps. A summary table of every class for the chosen coming year: marks entered, final result published, promoted, rolls, sections, admission fee confirmed, each as done / n of m / pending. Picking a class shows six step cards with an Open button; an unfinished earlier step shows a warning only and blocks nothing. New read-only route GET /academic/years/{id}/year-end (new YearEndController), for those who may open the next-year page; each step keeps its own permissions. No new table or column. Task: YE.3. |' + '\n'
    def f(s):
        assert '| D348 |' not in s, 'D348 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-9]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'YE.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D348: YE.3 year-end page\n"
            "R21_APPROVED.update({'YE.3': ('D348', ['FRR.2', 'YE.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d348.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D348 YE.3 year-end page" -m "Change-Request: D348"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D348 YE.3" -m "Change-Request: D348"
git push origin claude/r216-omr-d127
git log --oneline -3
