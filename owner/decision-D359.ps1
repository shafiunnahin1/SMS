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
    row = '| D359 | The real-admin-only pages become grantable by a page tick (PGR.1) (owner, 2026-12-23; amends D312 (4), D322 (4) ACC.8) | Owner approved (2026-12-23): whoever the admin ticks for a page may do all the work of that page. These pages, real admin only until now, join the page-grant list (D312), each with all its routes: (1) payroll and money of staff: payroll (with final settlement), provident fund, salary revisions; (2) SMS sender ID and data import; (3) staff and users: the person access page (staff accounts, departments, memberships, teacher features, staff mode, user accounts); (4) money and records: subscription, wallet, payment setup, custom domain (with domain purchase), the audit log (on the person access page), and erasing a student for good (on the students page, still with its own confirmation and audit). Always the real admin alone, never grantable: giving page grants, admin handover, the student and parent portal settings, and the admin own profile and branch session. D33 still applies: a granted person sees payroll only through these pages, logs keep no amounts or names. The menu, the grant screen and the route map (AdminPageRoutes) follow. Task: PGR.1. |\n'
    def f(s):
        assert '| D359 |' not in s, 'D359 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CASHC.2': ('D358'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D359: real-admin-only pages become grantable (PGR.1)\n"
            "R21_APPROVED.update({'PGR.1': ('D359', ['CASHC.2'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d359.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D359 real-admin-only pages grantable by a page tick (PGR.1)" -m "Change-Request: D359"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D359 PGR.1" -m "Change-Request: D359"
git push origin claude/r216-omr-d127
git log --oneline -3
