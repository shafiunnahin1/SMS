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
    row = '| D355 | Profile photos are shrunk by the server to at most 300 KB (PHOTO.2) (owner, 2026-12-20) | Owner approved (2026-12-20). (1) every profile photo the server receives (own profile and avatar of admin / teacher / officer / staff, staff record photo, student add and edit, website committee, teachers and achievers; from the website or the mobile app) is decoded and saved as JPEG, at most 1024 px on its longest side and at most 300 KB, lowering the JPEG quality step by step (transparent parts become white); (2) the person is never asked to resize: a large photo is accepted up to 10 MB and the server shrinks it itself; (3) the api image (api/Dockerfile.prod) gets JPEG support in PHP GD (libjpeg + docker-php-ext-configure gd --with-jpeg; a system library, no new composer or npm package); (4) photos already saved are not changed; no new column or migration. Task: PHOTO.2. |\n'
    def f(s):
        assert '| D355 |' not in s, 'D355 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'PHOTO.1': ('D354'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D355: profile photos shrunk to 300 KB (PHOTO.2)\n"
            "R21_APPROVED.update({'PHOTO.2': ('D355', ['PHOTO.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d355.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D355 profile photos shrunk to 300 KB (PHOTO.2)" -m "Change-Request: D355"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D355 PHOTO.2" -m "Change-Request: D355"
git push origin claude/r216-omr-d127
git log --oneline -3
