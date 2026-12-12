$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
step = sys.argv[1]
if step == 'decision':
    row = ("| D293 | Private files (photos, attachments) reach Laravel through nginx (owner, 2026-12-12; fixes broken photos on the live site) | Owner approved (2026-12-12). "
           "(1) The private disk's short-lived signed links (`/storage/...`, Laravel's local `serve`) must reach Laravel; today nginx sends them to the frontend, so "
           "every private photo and attachment shows broken. infra/nginx.conf may be changed so these links go to Laravel (before the static-file rule); Laravel "
           "still checks each link's signature and expiry, so nothing becomes public. (2) The profile photo shows the blank avatar when the image cannot load. "
           "(3) Task IMG.1 (after ADH.1); a test checks the nginx rule. No new table, column or package. Commits carry `Change-Request: D293`. |\n")
    def f(s):
        assert '| D293 |' not in s, 'D293 exists already'
        i = s.index('| D292 |'); j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_TABLES.update({'PRF.1':"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + "# D293: private files reach Laravel through nginx (IMG.1)\nR21_APPROVED.update({'IMG.1': ('D293', ['ADH.1'])})\n" + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d293.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D293 private files reach Laravel" -m "Change-Request: D293"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D293 IMG.1" -m "Change-Request: D293"
git push origin claude/r216-omr-d127
git log --oneline -3
