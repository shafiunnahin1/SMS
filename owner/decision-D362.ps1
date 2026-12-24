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
    row = '| D362 | The A4 student list is split into one table per class, section and village (PRB.3) (owner, 2026-12-24; amends D361 (2)) | Owner approved (2026-12-24): the printed student list needs fewer columns so it fits A4 portrait: when every listed student is in one class and one section, both are printed above the list; when they are in several classes or sections, the list is split into one table per class and section, each table captioned with its class and section; when all share one union but not one village, each village gets its own table captioned with the village instead of a village column. The academic year and the shared address levels stay above the list as in D361 (2). The columns are number, name, father\'s name, guardian phone (the SMS number), roll and para/mohalla (the area of the present address); an address column (the village to district levels not above the list or in the caption) is added only when some of those levels differ, and there is none when the village, union, upazila and district are all above the list or in the caption. The list is printed in 12 point type. Checked in a browser: these six columns fit A4 portrait at 12 point; a very long name or para wraps to two lines inside the page. |\n'
    def f(s):
        assert '| D362 |' not in s, 'D362 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'PRB.1': ('D361'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D362: the A4 student list, one table per class, section and village\n"
            "R21_APPROVED.update({'PRB.3': ('D362', ['PRB.2'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d362.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D362 the A4 student list, one table per class, section and village (PRB.3)" -m "Change-Request: D362"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D362 PRB.3" -m "Change-Request: D362"
git push origin claude/r216-omr-d127
git log --oneline -3
