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
    row = '| D334 | At the year switch a confirmed place with no section goes into its class\'s only section (owner, 2026-12-15; changes D300 (4) for one-section classes) | Owner approved (2026-12-15). (Task NYA.5) Today the year switch (D300 (4), AY.5) moves only confirmed places that have a section; a place without one keeps waiting. Many classes (e.g. Play) have just one section in the new year. So: when the class (and its group, if it has groups) has exactly one section in the new year, a confirmed place without a section is enrolled into that section at the switch, with its own roll. This holds for every confirmed place (the new form, ordinary admission, promotion). With two or more sections, or none, it works as before (it waits until a section is set). No new table or column. Tests: a one-section class moves an unsectioned confirmed place with its roll; a two-section class keeps it waiting; a place that is not confirmed is not moved. The YearSwitchTest case "no section yet: still waiting" used a one-section class; under this decision that case gets a second section in the new year so it still waits (its meaning and other numbers unchanged). Task: NYA.5 (after NYA.4). |' + '\n'
    def f(s):
        assert '| D334 |' not in s, 'D334 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-3]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CONT.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D334: NYA.5 one-section classes at the year switch\n"
            "R21_APPROVED.update({'NYA.5': ('D334', ['NYA.4'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d334.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D334 one-section class at the year switch" -m "Change-Request: D334"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D334 NYA.5" -m "Change-Request: D334"
git push origin claude/r216-omr-d127
git log --oneline -3
