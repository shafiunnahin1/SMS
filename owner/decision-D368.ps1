$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
def after(s, start, new):
    assert '| D368 |' not in s and "('D368'" not in s, 'D368 is already used'
    i = s.index(start); j = s.index('\n', i) + 1
    nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
    return s[:j] + new + nl + s[j:]
step = sys.argv[1]
if step == 'decision':
    row = '| D368 | Default drawings while the photo gallery is empty (GAL.2) (owner, 2026-12-24; amends D364 (A) and (B)) | Owner approved (2026-12-24). (Task GAL.2) While an institution has no public gallery photo, the gallery section of its public home page shows five default drawings (school building, classroom, library, science room, sports field) made for this product: no people, no name, no real institution, each marked "Sample picture" (bn and en) and not clickable. The large home picture and the teachers\' profile pictures are no longer used to fill the gallery section. As soon as there is one public gallery photo, only the institution\'s own gallery photos are shown and the drawings disappear by themselves. This applies to the four home page designs that have a gallery section (glossy, atlas, campus, discover); the atlas, campus and discover designs show the newest gallery photos too. The drawings are SVG files kept with the frontend (no upload, no database row, no migration, no outside service); the sample files are in owner/default-gallery on branch claude/d368-draft. The /gallery page still says there are no photos while it is empty. The rule against sample pictures (D252, D326, D327, D364) stays for everything else: no sample photos, names, comments or figures. Tests: an empty gallery shows the five marked drawings and no teacher picture; one photo removes them; the other designs are unchanged. |'
    rw('docs/LOCKED-DECISIONS.md', lambda s: after(s, '| D367 |', row))
else:
    new = "R21_APPROVED.update({'GAL.2': ('D368', ['GAL.1'])})   # D368: default drawings while the gallery is empty"
    rw('infra/guard/agent_guard.py', lambda s: after(s, "R21_APPROVED.update({'WEBD.7': ('D364'", new))
'@
$f = Join-Path $env:TEMP "d368.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D368 default drawings while the photo gallery is empty (GAL.2)" -m "Change-Request: D368"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D368 GAL.2" -m "Change-Request: D368"
git push origin claude/r216-omr-d127
git log --oneline -3
