$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
def after(s, start, new):
    assert '| D373 |' not in s and "('D373'" not in s, 'D373 is already used'
    i = s.index(start); j = s.index('\n', i) + 1
    nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
    return s[:j] + new + nl + s[j:]
step = sys.argv[1]
if step == 'decision':
    row = '| D373 | Questions and their pictures in one upload: a ZIP for the question bank import (QBZ.1) (owner, 2026-12-26; extends D123) | Owner approved (2026-12-26). (Task QBZ.1) (1) The import page of the question bank also takes one `.zip`: one or more `.json` / `.toon` files and an `images/` folder. Files without pictures, pasted text and PDF work as before; the schema gains the picture fields and one example ZIP can be downloaded. (2) A question names a picture by its file name: `[[image:name.png]]` at the wanted place in any text of the question (stem, passage, option, part, answer, explanation), or the list `images`, whose pictures go to the end of the question text. On saving, the name becomes the picture mark the editor uses today. Capital and small letters are the same; two pictures with the same name in one ZIP are refused. At most 10 pictures a question, as in the editor. (3) Before anything is saved the review page shows the questions with their pictures and two lists: pictures that a question names but the ZIP lacks, and pictures in the ZIP that no question uses. A question with a missing or refused picture is an error and cannot be sent; the others can. An unused picture is only a warning and is not kept in the bank. (4) A picture enters the bank (`qb_media`, private disk) only when its question is sent for review, once for each picture of an import, owned by the importing person. Sending works as D154: selected valid questions go to the moderators, nothing is published. (5) Pictures are jpg, png, webp or gif, checked by content, at most 2 MB each, as today; no SVG. Limits in config: a ZIP of 90 MB, 1,000 pictures, 300 MB unpacked. A ZIP with a password, a ZIP inside a ZIP, an unsafe path or more than the limits is refused with a plain message, and the ZIP is read from disk, never whole in memory. (6) The server accepts large uploads: nginx allows 100 MB on the import address only and stays at 10 MB elsewhere, and PHP gets its own limits file (today its defaults apply, about 2 MB a file, so the 20 MB and 50 MB of D123 and D124 cannot be reached either). (7) Who may import stays as D123 (7), and a picture of an answer stays locked as the answer itself. No new table, column, migration or package. docs/modules/question-bank.md is updated. |'
    rw('docs/LOCKED-DECISIONS.md', lambda s: after(s, '| D372 |', row))
else:
    new = "R21_APPROVED.update({'QBZ.1': ('D373', ['BELL.3'])})   # D373: questions and their pictures in one ZIP"
    rw('infra/guard/agent_guard.py', lambda s: after(s, "R21_APPROVED.update({'PUSH.4': ('D372'", new))
'@
$f = Join-Path $env:TEMP "d373.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D373 questions and their pictures in one ZIP (QBZ.1)" -m "Change-Request: D373"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D373 QBZ.1" -m "Change-Request: D373"
git push origin claude/r216-omr-d127
git log --oneline -3
