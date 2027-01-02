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
    row = ("| D288 | Module prices lowered so every module together costs 5,000 a month (owner, 2026-12-12; amends D285 (3)) | Owner approved (2026-12-12). "
           "Class prices become A 40, B 130, C 260 a month (were 200 / 500 / 1,000); free modules stay free; modules.csv keeps each module's class. "
           "With 21 class-A, 18 class-B and 7 class-C priced modules, all modules together = 5,000 a month, 54,000 a year with the 10% yearly discount, one-time licence 1,50,000 (monthly x 30). "
           "The core package of D285 becomes 1,920 a month (20,736 a year, licence 57,600); student_reg 130, staff_reg 40, hr_payroll 260. "
           "Self-hosted rules unchanged. The owner's School-Software-Price-List-bn.pdf shows the old prices and is removed from docs/pricing until the owner gives a new one. "
           "Task PRC.3 (docs/pricing only; checks and verify.py pass). Commits carry `Change-Request: D288`. |\n")
    def f(s):
        assert '| D288 |' not in s, 'D288 exists already'
        i = s.index('| D287 |'); j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_TABLES.update({'WEB.1':"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D288: lower module prices, all modules 5,000 a month (PRC.3)\n"
                        "R21_APPROVED.update({'PRC.3': ('D288', ['PRC.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d288.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D288 all modules 5,000 a month" -m "Change-Request: D288"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D288 PRC.3" -m "Change-Request: D288"
git push origin claude/r216-omr-d127
git log --oneline -3
