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
    row = '| D324 | Fee counter: boy/girl amounts per class, paid and discount boxes with automatic balance, previous balance carried to a new receipt, own monthly fee at admission and promotion, a new receipt with logo and QR, print / PDF / JPG / share (owner, 2026-12-14; amends D304, D275 counter flow, D305 (3)) | Owner approved (2026-12-14). (1) Class fee amounts (D304) may differ by gender in every class: `fee_structures.gender` `all`/`male`/`female` (default `all`; migration + schema.sql). Order: the student\'s own monthly fee, the section\'s monthly fee, class + gender, class + all, the head\'s amount. No separate amount = boys and girls pay the same; a student without a gender pays the `all` amount. (2) The counter (student ID search) lists rows: first the previous balance ("পূর্ববর্তী বকেয়া, রশিদ নং …"), then the monthly fee months, together in one row (months named, total) or one row per month, switched on the counter ("মাস একসাথে | আলাদা", remembered per user), then each other head (exam fee, session fee …). Each row has a checkbox; the ticked total shows below. (3) Below: "জমা" (paid) and "ছাড়" (discount); balance = ticked total − paid − discount, live; paid + discount never above the total. A counter discount may be given by the admin and by those the admin ticked for the fee collection page with edit (D324); it is written on the receipt lines (`fee_payments.discount`). (4) Every payment makes a NEW receipt. An unpaid balance of an earlier receipt comes in as its first line and that earlier receipt is closed (balance 0, "নতুন রশিদে স্থানান্তর: নং …"); old rows are never edited (D32); the carry is a new record (new table `fee_receipt_carries`: from receipt, to receipt, amount). (5) Any amount paid towards an admission-completing fee completes the admission (as today); the rest stays due. (6) Admission and promotion forms show "মাসিক বেতন" filled with the class amount; it can be changed for that student (`enrollments.fee_override`). (7) The receipt: logo on one side, QR on the other; institution name, address, phone; student, class, roll, receipt no, date; lines; total, discount, paid, balance; next due date (optional); signature line. Print, PDF, JPG download, JPG share (the phone\'s share sheet). No new package. The QR opens the same receipt, same design, view only, without login, at an unguessable link (a long random code per receipt, not the receipt no; new table `fee_receipt_links`), not indexed by search engines; the institution can switch the QR page off. (8) Tests: 1500 − 500 paid − 200 discount = 800 due; the next receipt carries 800 and the old one shows 0 with the new no; months together and apart; boy/girl amounts; own fee at admission and promotion; discount refused for a user without edit; paid + discount above the total refused; QR link opens only its own receipt, a wrong code 404, switched off 404; old receipts unchanged; other institution untouched. (9) Tasks FEE.1 (gender amounts), FEE.2 (counter rows, paid and discount boxes, carry to a new receipt), FEE.3 (own monthly fee in admission and promotion), FEE.4 (receipt: logo, QR page, PDF, JPG, share). |' + '\n'
    def f(s):
        assert '| D324 |' not in s, 'D324 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-3]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'EXM.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D324: fee counter, boy/girl amounts, receipt carry, receipt QR\n"
            "R21_APPROVED.update({'FEE.1': ('D324', ['EXM.1']), 'FEE.2': ('D324', ['FEE.1']), 'FEE.3': ('D324', ['FEE.2']), 'FEE.4': ('D324', ['FEE.3'])})\n"
            "R21_TABLES.update({'FEE.1': {'fee_structures': 'D324'}, 'FEE.2': {'fee_receipt_carries': 'D324'}, 'FEE.4': {'fee_receipt_links': 'D324'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d324.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D324 fee counter and receipt" -m "Change-Request: D324"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D324 FEE.1-FEE.4" -m "Change-Request: D324"
git push origin claude/r216-omr-d127
git log --oneline -3
