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
    row = '| D363 | The printed student list always puts class, group and section in the caption of each table (PRB.3) (owner, 2026-12-24; amends D362) | Owner approved (2026-12-24): in the A4 student list, the class, the group (science, business... for classes 9-12) and the section are always written in the caption of each table (for example: Class 9 - Science - A), never above the list, even when every listed student shares them; one table per class, group and section (and per village as in D362). The academic year and the shared address levels stay above the list, and the columns stay as in D362. |\n'
    def f(s):
        assert '| D363 |' not in s, 'D363 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
'@
$f = Join-Path $env:TEMP "d363.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D363 class, group and section always in the table caption (PRB.3)" -m "Change-Request: D363"
git push origin claude/r216-omr-d127
git log --oneline -2
