$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
def after(s, start, new):
    assert '| D369 |' not in s and "('D369'" not in s, 'D369 is already used'
    i = s.index(start); j = s.index('\n', i) + 1
    nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
    return s[:j] + new + nl + s[j:]
step = sys.argv[1]
if step == 'decision':
    row = '| D369 | The modern home page follows the same gallery rule (GAL.3) (owner, 2026-12-24; extends D368) | Owner approved (2026-12-24). (Task GAL.3) The gallery section of the modern home page design follows D368: while the institution has no public gallery photo it shows the five default drawings, each marked "Sample picture" and not a link; the large home picture and the teachers\' profile pictures no longer fill it; one public gallery photo removes the drawings and the newest gallery photos are shown. The section keeps its own look and its picture buttons. No server code, no migration. Tests: an empty gallery shows the marked drawings and no teacher picture; one photo removes them. |'
    rw('docs/LOCKED-DECISIONS.md', lambda s: after(s, '| D368 |', row))
else:
    new = "R21_APPROVED.update({'GAL.3': ('D369', ['GAL.2'])})   # D369: the modern design follows D368"
    rw('infra/guard/agent_guard.py', lambda s: after(s, "R21_APPROVED.update({'GAL.2': ('D368'", new))
'@
$f = Join-Path $env:TEMP "d369.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D369 the modern home page follows the gallery rule (GAL.3)" -m "Change-Request: D369"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D369 GAL.3" -m "Change-Request: D369"
git push origin claude/r216-omr-d127
git log --oneline -3
