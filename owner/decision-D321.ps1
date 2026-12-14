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
    row = '| D321 | SMS has no monthly module price; all modules together 4,960 a month (owner, 2026-12-14; amends D288) | Owner approved (2026-12-14). (1) `sms` in docs/pricing/modules.csv gets `price_override_monthly` 0: SMS is paid only by use from the wallet (D56/D218), as the code already bills it. (2) New totals from pricing_calc: every module together 4,960 a month, 53,568 a year (10% yearly discount), one-time licence 1,48,800; the core package 1,880 a month, 20,304 a year, licence 56,400. (3) The client and self-hosted PDFs, the brochure (D289) and the README are rebuilt / updated with these numbers; module_prices.json (D320 BIL.2) is regenerated (the code never billed SMS, so no module price changes). (4) Nothing else in D288 changes. Task: PRC.6. Commits carry `Change-Request: D321`. |\n'
    def f(s):
        assert '| D321 |' not in s, 'D321 exists already'
        i = s.index('| D320 |'); j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_TABLES.update({'BIL.1': {'institutions': 'D320'}})"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D321: SMS has no monthly module price\n"
            "R21_APPROVED.update({'PRC.6': ('D321', ['BIL.2'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d321.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D321 SMS has no monthly module price" -m "Change-Request: D321"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D321 PRC.6" -m "Change-Request: D321"
git push origin claude/r216-omr-d127
git log --oneline -3
