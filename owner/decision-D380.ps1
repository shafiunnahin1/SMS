$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git pull failed: nothing was changed, run the script again" }
$py = @'
import io, sys
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
def after(s, start, new):
    assert '| D380 |' not in s and "('D380'" not in s, 'D380 is already used'
    i = s.index(start); j = s.index('\n', i) + 1
    nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
    return s[:j] + new.replace(chr(10), nl) + nl + s[j:]
if sys.argv[1] == 'decision':
    row = """| D380 | A wallet recharge is written as the institution's expense by itself; an SMS to the Super Admin for a manual recharge request (WEX.1) (owner, 2026-12-27; extends D218 (2), D263, D58, D266) | Owner approved (2026-12-27). Owner (chat): the expense head is "SN-LMS Software Bill"; a recharge through a payment gateway needs no Super Admin approval; only money sent by bKash, Nagad or another way and then entered as payment information needs it, and then an SMS and a push notification go to the Super Admin. (1) (Task WEX.1) When the institution's wallet is credited by a recharge, one expense row of the same amount is written in the same transaction: category `SN-LMS Software Bill`, `source` = `wallet`, dated the day the wallet is credited, payment method as paid (bkash, nagad, rocket, bank; every other way = other; never cash), added by the person who made the recharge or filed the request. Once per recharge: a repeated callback or a second approval writes nothing. (2) A gateway recharge (bKash now, a later gateway the same way) is credited and written as an expense at once, without approval, as the wallet part already works. A manual request is written only when the Super Admin approves it, with the approved amount; a pending or rejected request writes nothing. (3) No expense row for: the Super Admin's own balance adjustment, a student's own wallet, and money taken from the wallet later (SMS, subscription, question bank, online exam, domain) - the recharge is the expense, so nothing is counted twice. Earlier recharges are not written. (4) The row counts in the expense list, the cash book, the reports and the accounting voucher like any other expense; like the payroll rows it cannot be cancelled from the expense page, and it is never deleted (D32). (5) Every new manual recharge request, of an institution or of a student, also sends one SMS to the mobile number of each active Super Admin account, through the platform's universal SMS account as D266 does (the platform pays, no institution's wallet is charged, nothing in `sms_logs`, no number or amount in any log). The text names the institution, the amount and the way of payment, never the transaction reference. At most 10 such SMS a day for one institution; after that the bell and the push only. Without a real SMS provider or a number nothing is sent, and a failed SMS never stops the request. The bell message and the push for these requests exist (D365, D378) and stay. (6) No new table, column, route or package. Tests with fakes only. |"""
    rw('docs/LOCKED-DECISIONS.md', lambda s: after(s, '| D379 |', row))
else:
    new = """R21_APPROVED.update({'WEX.1': ('D380', ['LGL.1'])})   # D380: a wallet recharge is the institution's expense, SMS to the Super Admin"""
    rw('infra/guard/agent_guard.py', lambda s: after(s, "R21_CONTROLLERS.update({'LGL.1': {", new))
'@
$f = Join-Path $env:TEMP "d380.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "decision: D380 wallet recharge as an expense, SMS to the Super Admin (WEX.1)" -m "Change-Request: D380"; if ($LASTEXITCODE) { throw "git commit failed" }
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py; if ($LASTEXITCODE) { throw "git add failed" }
git commit -m "guard: D380 WEX.1" -m "Change-Request: D380"; if ($LASTEXITCODE) { throw "git commit failed" }
git push origin claude/r216-omr-d127; if ($LASTEXITCODE) { throw "git push failed: the commits are only on this computer, run: git push origin claude/r216-omr-d127" }
git log --oneline -3
