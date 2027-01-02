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
    row = '| D349 | Create-next-year button on the year-end page; SSC and HSC session labels (YE.4) (owner, 2026-12-16; refines D300 (1), D348) | Owner approved (2026-12-16, owner/decision-D349.md). (Task YE.4) (1) The create-next-year button (admin only) moves from the sections page to the top of the year-end page, shown while no coming year exists; test changed by D349: frontend/src/test/AcademicYears.test.jsx now checks the button is not on the sections page, YearEnd.test.jsx checks it is on the year-end page. (2) Year switch, promotion and new rolls stay yearly (D300 unchanged); a session is only a lasting label. A class may have a board stage: ssc_first (class 9), ssc_final (class 10), hsc_first (class 11), hsc_final (class 12). Entering a first-stage class sets the label Y-(Y+1): SSC from the start year of that academic year, HSC from the admission date year; a final-stage class keeps the earlier label, else Y-1. Shown on the student profile, the section student list and the year-end page. (3) A final-stage student without a next-year place stays in the class after the switch (as now) and is marked SSC or HSC examinee. New append-only migration: programs.board_stage (nullable), enrollments.session_label (nullable, 20). Task: YE.4. |' + '\n'
    def f(s):
        assert '| D349 |' not in s, 'D349 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-9]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'YE.3'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D349: YE.4 next-year button and SSC/HSC session labels\n"
            "R21_APPROVED.update({'YE.4': ('D349', ['YE.3'])})\nR21_TABLES.update({'YE.4': {'programs': 'D349', 'enrollments': 'D349'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d349.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D349 YE.4 next-year button and session labels" -m "Change-Request: D349"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D349 YE.4" -m "Change-Request: D349"
git push origin claude/r216-omr-d127
git log --oneline -3
