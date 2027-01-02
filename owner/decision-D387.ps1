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
    row = """| D387 | Comments, own lists, read marks and a reading time in the student question bank (QBS.1, QBS.2, QBS.3) (owner, 2026-12-29; extends D65, D165, D382; limited exception to D25 for reading comments only) | Owner approved (owner/decision-D387.md; approved by running owner/decision-D387.ps1; the owner chose comments across all institutions in chat, 2026-12-29). Students only: institution students and self-registered ones (D165). (1) (Task QBS.1) A student keeps questions, bought or not, in named lists of their own; a favourites list exists from the start; a question may be in several lists; at most 50 lists and 500 questions in a list; a list can be renamed and deleted. A question can be marked read and unmarked, a whole list at once too; the mark belongs to the question, so every list shows it, and the question filter gets read / not read. A list and its marks are seen by that student alone. Keeping a question in a list never opens its answer. (2) (Task QBS.2) A list may have a reading time: once, or on chosen weekdays at a time (Bangladesh time). At that time the bell and a push bring the student to the list; no SMS; nothing is sent when every question of the list is read. (3) (Task QBS.3) Comments on a question are shared by the students and teachers of all institutions, with replies. A student sees and writes them only on a question whose answer the student may open, so that a comment does not give away an answer not bought. Outside the writer's own institution a comment shows only the role and, for a student, the class: never a name, institution, photo, ID or phone; inside the own institution the name shows. The server never sends the hidden fields. Text only, at most 1000 characters, 30 a day for a person; a phone number, an email address or a link is refused. The writer may delete an own comment; anyone who sees a comment may report it once; 3 reports hide it until it is looked at. The institution's admin hides and restores comments written in that institution, the Super Admin any, on a page of reported comments; hiding is audited. The admin may turn comments off for the institution; on at first. Reading comments across institutions goes through one named service (anyInstitution) that returns only the fields above; every write stays in the writer's own tenant (D25 otherwise unchanged). (4) New tables qb_student_lists, qb_student_list_items, qb_question_reads, qb_question_comments, qb_question_comment_reports, in schema.sql and new migrations with the task that needs them; no new package. The erasure of a student (D27) removes the lists, marks and comments; the tenant purge too. The line about comments on the privacy page is shown to the owner before it is published. Order: QBS.1, QBS.2, QBS.3, each deployable alone. Tasks: QBS.1, QBS.2, QBS.3. |""" + '\n'
    def f(s):
        assert '| D387 |' not in s, 'D387 exists already'
        i = s.index('\n| D386 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        i = s.index("R21_CONTROLLERS.update({'HRS.1'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D387: lists, read marks, reading time and comments in the student question bank\n"
            "R21_APPROVED.update({'QBS.1': ('D387', ['QBSRC.2']), 'QBS.2': ('D387', ['QBS.1']), 'QBS.3': ('D387', ['QBS.2'])})\n"
            "R21_TABLES.update({'QBS.1': {t: 'D387' for t in ('qb_student_lists', 'qb_student_list_items', 'qb_question_reads')}, 'QBS.2': {'qb_student_lists': 'D387'}, 'QBS.3': {t: 'D387' for t in ('qb_question_comments', 'qb_question_comment_reports')}})\n"
            "R21_CONTROLLERS.update({'QBS.1': {'QbStudentListController': 'D387'}, 'QBS.2': {'QbStudentListController': 'D387'}, 'QBS.3': {'QbCommentController': 'D387', 'QbCommentReviewController': 'D387'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d387.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D387 comments, own lists, read marks and a reading time in the student question bank (QBS.1, QBS.2, QBS.3)" -m "Change-Request: D387"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D387 QBS.1, QBS.2, QBS.3" -m "Change-Request: D387"
git push origin claude/r216-omr-d127
git log --oneline -3
