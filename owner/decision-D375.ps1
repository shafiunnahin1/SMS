$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git pull failed: nothing was changed, run the script again" }
$py = @'
import io
p = 'docs/LOCKED-DECISIONS.md'
s = io.open(p, encoding='utf-8', newline='').read()
assert '| D375 |' not in s, 'D375 is already used'
i = s.index('| D374 |'); j = s.index('\n', i) + 1
nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
row = '| D375 | A complaint about parent-teacher messages: the admin may open that one conversation (MSG.1) (owner, 2026-12-26; amends D374 (3)) | Owner approved (2026-12-26). (Task MSG.1) Replaces only the sentence of D374 (3) that the admin does not read the conversations; the rest of D374 stays. (1) The admin has no list of messages and no search in them. When there is a complaint, the admin chooses the parent and the teacher, writes the reason (required, at most 255 characters) and that one conversation opens, read only: the admin cannot write in it, change it, delete it or download it. (2) Every opening asks for a reason again and is kept in the audit log: who, when, which parent and teacher, and the reason; never the text of the messages. (3) The parent and the teacher see in their conversation that the admin opened it and on which date, without the reason. The messages page says beforehand that the admin can open a conversation after a complaint. (4) Only the admin of the institution can do this: not a person ticked for a page (D359), not another role, not the Super Admin. (5) No new table, column or package beyond D374. |'
io.open(p, 'w', encoding='utf-8', newline='').write(s[:j] + row + nl + s[j:])
'@
$f = Join-Path $env:TEMP "d375.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D375 the admin may open one conversation after a complaint (MSG.1)" -m "Change-Request: D375"; if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git push failed: the commit is only on this computer, run: git push origin claude/r216-omr-d127" }
git log --oneline -2
