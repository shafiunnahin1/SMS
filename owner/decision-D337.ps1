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
    row = '| D337 | Exams to final result to promotion and admission to the new year as one workflow, a guide on every page, how-to questions on the dashboard (owner, 2026-12-15; umbrella for tasks FIX.1, EXF.1-4, FRR.1-2, YE.1-3, GDE.2, HLP.1; amends D317 (C)(a) permissions, D323, D322 page list) | Owner approved (2026-12-15, brief owner/BRIEF-exams-yearend-for-github-session.md v2 and answers to owner/decision-D337.md). (1) Exams page folders: year, exam group (kind main or continuous assessment), class, [division only in a class with groups], exam, subject; the subject menu sets question kinds (a list plus own kinds kept per institution) with full and pass marks, locked once marks exist or the exam is published (D159); a class leaves a group only without marks; an exam can be made from a question-bank paper. (2) One final result rule per academic year and class (copyable): counted main groups with weights summing to 100; continuous assessment share default 0 percent, counted as average or best n as chosen; pass 33 percent per subject, separate annual pass off by default, allowed failed subjects default 0; an absent exam counts 0 or, if chosen, proportionally; ties by total, GPA, annual marks, name. The rule drives the tabulation, the promotion list (passed preselected) and the new rolls; the old separate percent roll path stays under advanced. Special promotion with a written reason (D317) stays. (3) One menu item year end and new academic year, a step page (marks complete, final result, promotion, new rolls, sections and publish, admission fee state) with a state and an open button per step, warnings not blocks; the menu items next academic year, new rolls and new sections leave the menu, their pages and old addresses keep working, and a person granted any of them gets the same grant on the new page. (4) The fee counter can admit a current student to the next academic year (same class as repeat or the next class) in the same transaction as the receipt, any amount confirms (D305, D317, D324); new students still use the full form (D332, D335). (5) Permissions: no separate table; every new page and action is given per person as view or edit through D322; edit allows every action of that page for a teacher, officer or staff member alike, including promotion, special promotion, cancellation and the final result rule; teachers still enter marks for their own subjects. (6) PageGuide (D317 (G)) on every admin, teacher, officer and accountant page and a short one on parent and student pages, a test that every menu page has a guide key; a closed guide stays closed for that user until its text changes. (7) A dashboard card of how-to questions with search, sections and links, hiding questions for pages the user cannot open, plus a seasonal to-do line. (8) Live data is never deleted or rewritten; old exams keep working. Guard: FIX.1 and YE.2 open now (no new table); every other task needs its own decision first, naming its tables, API and any test it changes. |' + '\n'
    def f(s):
        assert '| D337 |' not in s, 'D337 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-9]|3[0-6]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CONT.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D337: exams and year-end workflow, first tasks without new tables\n"
            "R21_APPROVED.update({'FIX.1': ('D337', ['LOC.1']), 'YE.2': ('D337', ['LOC.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d336.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D337 exams and year-end workflow umbrella" -m "Change-Request: D337"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D337 FIX.1 YE.2" -m "Change-Request: D337"
git push origin claude/r216-omr-d127
git log --oneline -3
