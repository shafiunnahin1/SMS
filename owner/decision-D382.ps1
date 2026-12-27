$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git pull failed: nothing was changed, run the script again" }
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
def after(s, start, new):
    assert '| D382 |' not in s and "('D382'" not in s, 'D382 is already used'
    i = s.index(start); j = s.index('\n', i) + 1
    nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
    return s[:j] + new.replace(chr(10), nl) + nl + s[j:]
if sys.argv[1] == 'decision':
    row = """| D382 | Which question-bank questions students may see and buy, by the question's source; a Super Admin page (QBSRC.1, QBSRC.2) (owner, 2026-12-27; amends D66, D165 (2) (4), D278, D280 for students only) | Owner approved (2026-12-27). Owner (chat): from the question bank students may see and buy only board questions, test (selection) exam questions and admission test questions; the Super Admin gets a new page that sets which kinds of questions students may see; the sources are dynamic, because new sources are given while questions are entered. (1) The source is the existing source history of a question (`qb_question_occurrences`): the source type (`note`: board, school, college, madrasa, admission, model_test, book, other) and the exam type (`exam_type`, free text such as SSC or a test exam). (2) (Task QBSRC.1, server; QBSRC.2, screens) A new Super Admin page `/super-admin/qb/student-sources` lists every source type and, under it, every exam type found in the published questions now, each with its number of questions, and a switch "students may see". The list is read from the questions, so a new source shows up by itself, marked new. A source type can be opened as a whole (every exam type under it, later ones too) or one exam type at a time. The same name written with other spaces or letter case counts as one. (3) At the start: board and admission are open as a whole; of the other source types only the exam types that are a test (selection) exam by name; everything else is closed. A new exam type under a type that is not open as a whole stays closed until the Super Admin opens it. (4) A student sees a question when at least one of its sources is open. A question without any source is not shown to students; the page shows how many published questions have none. (5) The rule is checked on the server wherever a student gets questions from the bank: the list, one question, buying, class / subject / chapter packs, practice, the AI assistant and the phone's offline catalog; for an institution's students and self-registered students alike. The student's list shows each question's source and can be filtered by it. (6) What a student already bought stays open until its validity ends: a single question always, and a pack keeps the sources that were open when it was bought. (7) Not changed: teachers, institutions, writers and reviewers; concepts, PDFs, books and slides; quizzes and quiz packages, homework, online exams and papers made by the platform or the institution; prices. (8) The choice is kept in one platform setting (`qb_student_sources`), every change is in the audit log. No new table, column or package. Tests with fakes only. |"""
    rw('docs/LOCKED-DECISIONS.md', lambda s: after(s, '| D381 |' if '| D381 |' in s else '| D380 |', row))
else:
    new = chr(10).join(["""R21_APPROVED.update({'QBSRC.1': ('D382', ['LGL.1']), 'QBSRC.2': ('D382', ['QBSRC.1'])})   # D382: the question sources open to students""", """R21_CONTROLLERS.update({'QBSRC.1': {'QbStudentSourceController': 'D382'}})"""])
    rw('infra/guard/agent_guard.py', lambda s: after(s, "R21_CONTROLLERS.update({'LGL.1': {", new))
'@
$f = Join-Path $env:TEMP "d382.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D382 question sources open to students (QBSRC.1, QBSRC.2)" -m "Change-Request: D382"; if ($LASTEXITCODE) { throw "git commit failed" }
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "guard: D382 QBSRC.1 QBSRC.2" -m "Change-Request: D382"; if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git push failed: the commits are only on this computer, run: git push origin claude/r216-omr-d127" }
git log --oneline -3
