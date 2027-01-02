$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
if ($LASTEXITCODE) { throw "git pull failed" }
$py = @'
import io, re, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
step = sys.argv[1]
if step == 'decision':
    row = """| D397 | The SSC / HSC examinee batch kept apart from the new class (BRD.1-BRD.4) (owner, 2027-01-02; extends D349, D300, D297, D324) | Owner approved (owner/decision-D397.md; approved by running owner/decision-D397.ps1). School and college only. An examinee is a student with an active enrollment in a final-stage class (`ssc_final`, `hsc_final`) whose academic year has ended and who has no place in a later year; a repeater is not one. The enrollment stays active until the admin archives it. (1) BRD.1, after UPL.4: empty `programs.board_stage` of classes 9-12 and empty `enrollments.session_label` are filled, set ones never changed; section pickers show the year and the examinee mark for a section of an earlier year. No monthly tuition due arises for a month after the end of the examinee's academic year, in every institution. Whether examinees pay the yearly, transport, hostel, mess and other regular fees after it is the institution's own choice, one switch per fee in the fee settings (admin, audited, kept in the institution's settings), all off at first: a monthly fee counts from the month it was turned on until it is turned off, the unpaid months between stay listed, and transport, hostel and mess fees only from who uses them. Unpaid dues inside it stay listed until paid or waived, without the 12-month limit; unpaid dues of the student's first-stage class (class 9 / 11) are listed only after the admin saw the names and totals and turned it on (off at first); a fee set for the examinees' own section may still be taken; no payment or receipt changes (D32). (2) BRD.2, after BRD.1: nullable `exams.academic_year_id` says whose students sit a class exam (this year's or the examinees; this year's at first), filled for existing exams from their own year; marks, admit cards, seats, due block, merit list, result SMS and final results take only that year's students, also after they were promoted or archived; saved marks never change. (3) BRD.3, after BRD.2: in routine, period attendance, notices, SMS, homework, syllabus and online classes the whole class means this year's students; examinees are reached by their section, and in notices and SMS also by one choice for all examinees; the whole institution still means everyone; a teacher or a room is still never booked twice. (4) BRD.4, after BRD.3: the admin, and only by hand, archives all or chosen examinees at once (enrollment `completed`) after seeing the number and the dues; nothing is deleted; their unpaid dues stay listed and can be paid, without automatic reminders; an empty section is archived too; one student can be set active again; all audited. Migrations are append-only with `schema.sql`; no new package. A test that assumed that a whole class includes students of an earlier year changes only in that part; every other assert is kept. |""" + '\n'
    def f(s):
        assert '| D397 |' not in s, 'D397 exists already'
        i = s.index('\n| D396 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        assert "'BRD.1'" not in s, 'BRD exists already'
        i = s.index("R21_APPROVED.update({'LBTN.1'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D397: the SSC / HSC examinee batch kept apart\n"
            "R21_APPROVED.update({'BRD.1': ('D397', ['UPL.4']), 'BRD.2': ('D397', ['BRD.1']), 'BRD.3': ('D397', ['BRD.2']), 'BRD.4': ('D397', ['BRD.3'])})\n"
            "R21_TABLES.update({'BRD.1': {'programs': 'D397', 'enrollments': 'D397'}, 'BRD.2': {'exams': 'D397'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d397.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D397 the SSC / HSC examinee batch kept apart (BRD.1-BRD.4)" -m "Change-Request: D397"
if ($LASTEXITCODE) { throw "git commit failed" }
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "guard: D397 BRD.1-BRD.4" -m "Change-Request: D397"
if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127
if ($LASTEXITCODE) { throw "git push failed" }
git log --oneline -3
