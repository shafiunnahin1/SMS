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
    row = '| D356 | Cash book as an income and expense register after the owner sample, print / PDF / JPG / share on A4 (CASH.1) (owner, 2026-12-20; amends D82 display only) | Owner approved (2026-12-20). (1) The cash book page (`/admin/fees/cashbook` and the accountant copy) shows two tables after the owner sample: income (credit) and expense (debit), each with the columns date, description, receipt or voucher no, amount, day total, running total; rows grouped by date, a shaded day-total row after each date, then the running total. (2) Each table starts with a previous-balance row: the total of that side from the very first entry up to the day before the chosen start date (income and expense counted separately, not netted). (3) All payment methods count (cash, bKash, Nagad, bank and others), not only cash. (4) Income rows: every fee receipt line (description: fee head: student name, class, group and roll of the enrollment the line belongs to; receipt no), donations (fund: donor or anonymous; DON- no) and store sales; expense rows: expenses (category: title; voucher no = the expense number), cancelled-receipt reversals, store money-back returns and donation reversals - the same sources the day figures already use (D82, D325 RCT.3, R3.9, R3.11). (5) Filters at the top: date range (from, to; the page first opens on today) and income / expense heads (fee heads, donation, store; expense categories and the others), several may be chosen. (6) Print, PDF download, JPG download and share (the phone share sheet with the PDF or JPG, else download) as on the fee receipt (D324), drawn in the browser on A4 portrait with the institution name and the date range at the top; when both tables fit one A4 page they share it, otherwise income starts on its own pages and expense starts on a new page; every printed page (and every page of the PDF and JPG) starts with the column header row of its table. (7) The day close / reopen with counted cash (D82) stays as it is below the register and still counts cash only; nothing is stored new, no new column, table or migration; financial rows are only read (D32). (8) Same access as the cash book today (module cashbook, admin and accountant, D322/D353 page grant). (9) Everything on the page and in the print, PDF and JPG follows the language chosen in the top bar: in Bangla all words, dates, numbers and amounts are in Bangla (Bangla digits), in English all are in English (English digits); stored names are shown as entered. Task: CASH.1. |\n'
    def f(s):
        assert '| D356 |' not in s, 'D356 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3[0-9][0-9] \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'PHOTO.2': ('D355'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D356: cash book register (CASH.1)\n"
            "R21_APPROVED.update({'CASH.1': ('D356', ['PHOTO.2'])})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d356.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D356 cash book register (CASH.1)" -m "Change-Request: D356"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D356 CASH.1" -m "Change-Request: D356"
git push origin claude/r216-omr-d127
git log --oneline -3
