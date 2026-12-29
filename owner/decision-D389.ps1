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
    row = """| D389 | The Super Admin, the moderators and a question's writer answer comments on questions (QBL.4) (owner, 2026-12-29; extends D387 (3)) | Owner approved (owner/decision-D389.md; approved by running owner/decision-D389.ps1; asked for in chat, 2026-12-29). (Task QBL.4, after QBL.3) (1) The Super Admin and the content moderators read the comments on every question and reply to them; a content writer does so only on the questions that writer wrote. (2) They have a page of comments in their own panel: the newest first, a filter for those without an answer from the platform, and a way to open the question. (3) A reply is shown to every reader as from the question bank team, never with the person's name. (4) Writers and moderators see of a commenter only the role and, for a student, the class; never a name or an institution. (5) The commenter is told of the reply by the bell and a push; no SMS. (6) Who may change a question stays as it is. (7) The reply is a row of qb_question_comments in the institution of the comment it answers, with its own author_role; it is written through the one service of D387 (3), in that institution's tenant, and is removed with it. The rules of D387 about the text, deleting, reporting and hiding apply; the limit of 30 a day does not. No new table, column or package. |""" + '\n'
    def f(s):
        assert '| D389 |' not in s, 'D389 exists already'
        i = s.index('\n| D388 |') + 1; j = s.index('\n', i) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        i = s.index("R21_CONTROLLERS.update({'QBL.1'"); j = s.index('\n', i) + 1
        return s[:j] + ("# D389: the platform answers comments on questions\n"
            "R21_APPROVED.update({'QBL.4': ('D389', ['QBL.3'])})\n"
            "R21_CONTROLLERS.update({'QBL.4': {'QbCommentReplyController': 'D389'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d389.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D389 the platform answers comments on questions (QBL.4)" -m "Change-Request: D389"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D389 QBL.4" -m "Change-Request: D389"
git push origin claude/r216-omr-d127
git log --oneline -3
