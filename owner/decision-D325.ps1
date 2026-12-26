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
    row = '| D325 | Fee receipt on A5 after the owner\'s sample, office-copy option, footer line, a receipts page, cancel and correct by reversal (owner, 2026-12-14; amends D324 (7), D303) | Owner approved (2026-12-14). (1) The preview offers "without office copy" (default: one A5 portrait page, no copy names) and "with office copy" (one A4 landscape page, two A5 halves named office copy and student copy, as D303). (2) Layout after the owner\'s sample: logo top left, then institution name, address, phone; QR on the right; student, class, roll, receipt no, date; a ruled table (no, item, amount); total, discount, paid, balance, next due date, signature; a footer line at the bottom. Screen, print, PDF and JPG share the design and the A5 size. (3) The footer line (e.g. the institution\'s slogan) is set in general settings (`settings.fees.receipt_footer`, at most 200 characters; empty = none). (4) The PDF button downloads the file (no new tab). (5) A new "receipts" page under fees (`/admin/fees/receipts`, grantable page `receipts`, view / edit): every receipt, search by receipt no, student, date; open any to print / PDF / JPG / share. (6) No delete and no edit (D32 stands): cancel = reversing (negative) lines for the whole receipt (`fee_payments.status = reversed`, `reverses_id`); the money returns to the student\'s dues and leaves the cash book and reports; the receipt stays listed marked cancelled; a reason is required. Correct = cancel + a new receipt with the right details; the old one shows "corrected: new receipt no …". New table `fee_receipt_cancellations` (receipt no, reason, new receipt no or null, by, at). Each is audited. (7) Refused (409): a receipt whose balance went to another receipt (`fee_receipt_carries`) that is fully paid, a receipt that is partly or fully refunded, or one already cancelled. Everything else may be cancelled or corrected, by the admin and by people ticked for the receipts page with edit. (8) Tests: A5 single and A4 two copies; footer setting; PDF download; list and search; cancel returns the dues and leaves the original rows unchanged; correct makes a new receipt and the link; refused cases 409; a view grant cannot cancel (403); other institution untouched. (9) Tasks RCT.1 (A5 layout, office-copy option, footer, PDF download, JPG fix), RCT.2 (receipts page), RCT.3 (cancel and correct), RCT.4 (payment date and next due date). (10) Payment date: the counter takes a date (default today); a past date is allowed for receipts written offline and entered later; never a future date, never a day whose cash book is closed (422). Receipt, cash book and reports use this date. (11) Next due date: shown only when a balance is left; \"any time\" (default, no date) or \"within a date\" (then a date picker, after the payment date); never required. Printed on the receipt as the next due date. New column `fee_payments.next_due_date` (DATE NULL; the same on every line of the receipt). Tests: back-dated payment shows that date on the receipt and cash book; future date and closed day refused; next due date only with a balance. |' + '\n'
    def f(s):
        assert '| D325 |' not in s, 'D325 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-4]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_TABLES.update({'ACC.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D325: receipt A5, receipts page, cancel and correct\n"
            "R21_APPROVED.update({'RCT.1': ('D325', ['ACC.9']), 'RCT.2': ('D325', ['RCT.1']), 'RCT.3': ('D325', ['RCT.2']), 'RCT.4': ('D325', ['RCT.3'])})\n"
            "R21_TABLES.update({'RCT.3': {'fee_receipt_cancellations': 'D325'}, 'RCT.4': {'fee_payments': 'D325'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d325.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D325 receipt A5, receipts page, cancel and correct" -m "Change-Request: D325"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D325 RCT.1-RCT.4" -m "Change-Request: D325"
git push origin claude/r216-omr-d127
git log --oneline -3
