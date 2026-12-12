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
    row = ("| D291 | Own server: no storage rent, only the institution's own data (owner, 2026-12-12; clarifies D46 and D290) | Owner approved (2026-12-12). "
           "(1) Storage rent (D290) applies only to the purchase plan on our hosted servers. An institution that runs the system on its own server (D46 path: "
           "one-time licence, installation, optional AMC) pays no storage rent; the disk is its own. (2) Such an installation starts with an empty database and "
           "holds only that institution's data; no other institution's data is ever copied to it. The snlms.com public pages (introduction, prices, brochure) "
           "also appear on that installation, but snlms.com itself keeps running on our servers. (3) Task PRC.5 (docs/pricing only: the client price PDF and "
           "the brochure say this under the two plans; checks and verify.py pass). Shipping a single-institution installation package is a later task that "
           "needs its own refined decision. Commits carry `Change-Request: D291`. |\n")
    def f(s):
        assert '| D291 |' not in s, 'D291 exists already'
        i = s.index('| D290 |'); j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'PRC.4':"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + "# D291: own server pays no storage rent, own data only (PRC.5)\nR21_APPROVED.update({'PRC.5': ('D291', ['PRC.4'])})\n" + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d291.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D291 own server, no storage rent" -m "Change-Request: D291"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D291 PRC.5" -m "Change-Request: D291"
git push origin claude/r216-omr-d127
git log --oneline -3
