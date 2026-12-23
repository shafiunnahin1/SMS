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
    row = '| D357 | Cash book period close: bring the cash to zero and start a new period (CASHC.1) (owner, 2026-12-23; extends D356, D82) | Owner approved (2026-12-23). (1) At the end of a year or at any time the admin may close the running cash book period on a date and start a new one from the next day; a new table `cash_book_periods` (one row per period: start date, close date, the period totals of income and expense, the settlement amount and its direction, the bank or other account used, the voucher, who closed it and when, a note) - new migration and schema.sql row; rows are never deleted or changed (D32), a mistaken close is undone only by a later reversal row that reopens the period, admin only, with a reason. (2) To close, the cash (total income - total expense of the period, D356) must become zero: a surplus is taken out and deposited into a bank (the accountant picks the bank account), a shortfall is brought in from a bank or from another source (owner capital, loan or other account the accountant picks); the settlement is one new row in the register on the close date - a deposit on the expense (debit) side, a withdrawal or money brought in on the income (credit) side - so both sides end equal. (3) When the accounting module is on, the close also posts one automatic voucher through the existing posting service (new source `cashbook`): a contra voucher for cash to bank or bank to cash, a journal voucher for another source, so the cash and bank ledgers, the bank reconciliation and the reports show exactly what was deposited and withdrawn; when it is off, only the cash book row is kept and the voucher can be posted later from the unposted list. (4) In the new period the register starts again with previous balance zero on both sides (the previous balance counts only from the period start); a date range that crosses a close shows the settlement row and the totals restart after it. (5) The day close / reopen with counted cash (D82) is unchanged; a period cannot be closed on a date later than today or earlier than the last close. (6) Admin closes; the accountant may prepare and see; same module `cashbook` and page grant as the cash book. (7) The cash book page guide (D350 page guide pop-up, Bangla and English) explains step by step how the accountant runs the cash book: reading the register and the cash line, the filters, print / PDF / JPG / share, the day close with counted cash, the period close with the bank deposit or the money brought in, the voucher it posts and where to see it in accounting, and undoing a mistaken close. Task: CASHC.1. |\n'
    def f(s):
        assert '| D357 |' not in s, 'D357 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'CASH.1': ('D356'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D357: cash book period close (CASHC.1)\n"
            "R21_APPROVED.update({'CASHC.1': ('D357', ['CASH.1'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d357.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D357 cash book period close (CASHC.1)" -m "Change-Request: D357"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D357 CASHC.1" -m "Change-Request: D357"
git push origin claude/r216-omr-d127
git log --oneline -3
