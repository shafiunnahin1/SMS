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
    row = '| D319 | nginx redirects stay on the public address; /ips-live/ only on the central host (owner, 2026-12-14) | Owner approved (2026-12-14). Change in `infra/nginx.conf` only, allowed under this decision: (1) add `absolute_redirect off;` in the `server` block, so nginx\'s own directory redirects (`/x` to `/x/`) send a relative `Location` and never `http://...:8080`; nothing else in redirects changes. (2) `location ^~ /ips-live/` answers only when `$host` is the central host (`snlms.com`, `www.snlms.com`); on any tenant subdomain or custom domain it returns 404. Static files keep their current cache headers. (3) No route, table, package or app-code change. (4) Check after deploy: `curl -sI https://snlms.com/ips-live/privacy` gives 301 to `/ips-live/privacy/` (no `:8080`, no `http://`), the slash URL gives 200, `https://ips.snlms.com/ips-live/privacy/` gives 404. Task: NGX.1. Commits carry `Change-Request: D319`. |\n'
    def f(s):
        assert '| D319 |' not in s, 'D319 exists already'
        i = s.index('| D318 |'); j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_TABLES.update({'ACH.1': {'site_achievers': 'D318'}})"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D319: nginx relative redirects, /ips-live/ on the central host only\n"
            "R21_APPROVED.update({'NGX.1': ('D319', ['AFL.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d319.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D319 nginx relative redirects, /ips-live/ on snlms.com only" -m "Change-Request: D319"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D319 NGX.1" -m "Change-Request: D319"
git push origin claude/r216-omr-d127
git log --oneline -3
