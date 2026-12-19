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
    row = '| D354 | Profile photo position tool: place the photo in the circle before saving (PHOTO.1) (owner, 2026-12-19) | Owner approved (2026-12-19). (1) wherever a profile photo is uploaded (own profile of admin / teacher / officer / staff, student add and edit, website committee, teachers and achievers) a preview opens with the photo in a circle; (2) the person zooms with a slider and moves it up / down / left / right (drag or buttons); (3) the browser saves the square picture as placed (no new package, no new column or migration); (4) after upload the photo can be placed again (opening the saved photo in the same tool) or replaced by a new one; (5) the original uncut photo is not kept, so placing again can only zoom in or move within the saved photo. Task: PHOTO.1. |\n'
    def f(s):
        assert '| D354 |' not in s, 'D354 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'ONEP.1': ('D353'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D354: profile photo position tool (PHOTO.1)\n"
            "R21_APPROVED.update({'PHOTO.1': ('D354', ['ONEP.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d354.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D354 profile photo position tool (PHOTO.1)" -m "Change-Request: D354"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D354 PHOTO.1" -m "Change-Request: D354"
git push origin claude/r216-omr-d127
git log --oneline -3
