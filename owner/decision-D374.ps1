$ErrorActionPreference = "Stop"
if (-not (Test-Path docs\LOCKED-DECISIONS.md)) { throw "Open PowerShell in the SMS repository folder first: cd ""E:\Projects\School Management""" }
git pull --ff-only origin claude/r216-omr-d127
$py = @'
import io, sys
NL = chr(10)
def rw(p, f):
    s = io.open(p, encoding='utf-8', newline='').read(); t = f(s)
    assert t != s, p; io.open(p, 'w', encoding='utf-8', newline='').write(t)
def after(s, start, new):
    assert '| D374 |' not in s and "('D374'" not in s, 'D374 is already used'
    i = s.index(start); j = s.index('\n', i) + 1
    nl = '\r\n' if s[j-2:j] == '\r\n' else '\n'
    return s[:j] + new.replace(NL, nl) + nl + s[j:]
step = sys.argv[1]
if step == 'decision':
    row = """| D374 | The menu pages that are not built yet: terminology, appearance, messages, SMS templates, campaigns, emergency message (TERM.1, THM.1, MSG.1, CPL.1-CPL.3, SAP.7) (owner, 2026-12-26; extends D208 and D260) | Owner approved (2026-12-26). SAP.2 (theme presets) and SAP.3 (custom domains) go on under D260. The other lines of the MENU.12 list in docs/BLOCKED.md: (1) (Task TERM.1) `/admin/settings/terminology`: the page for the existing API; each word of the institution type in each language, the default beside it, an empty field = the default. (2) (Task THM.1) `/admin/settings/appearance` as docs/THEMING.md, with its `/admin/theme` endpoints (tokens, layout, pack, preset): choose a preset, menu style, colours and look with a preview, save, go back to the preset. It is part of the settings, so every institution has it (D47 (5)): no plan gate, and "premium" on a preset is a label only. Changes are recorded in the audit log; `institution_theme_logs` is not built. (3) (Task MSG.1) Messages between a parent and a teacher, at `/parent/messages` and `/teacher/messages`: a parent writes to a teacher who teaches a child of theirs now, a teacher to the parent of a student they teach now; nobody else, and no student. Text only, at most 1,000 characters, no files. A sent message is never edited or deleted; when the child leaves or the teacher changes, the old conversation can be read but not answered. The other side is told in the bell and by push that there is a new message, without its text; no SMS is ever sent for it. The admin switches the feature on or off for the institution in the settings; it is ON by default, and when off the menu lines and the API are closed. The admin does not read the conversations. Table `messages` as in schema.sql, plus two indexes for reading a conversation and counting unread ones. (4) (Task CPL.1) `/admin/sms/templates` as docs/modules/communication-plus.md section 1: the system messages start with the text sent today and can be reworded per language, required words such as the student's name cannot be removed, an unknown {word} is refused, a preview shows the number of SMS parts; own templates can be added. Until a text is changed every SMS goes out exactly as today. (5) (Task CPL.2) `/admin/sms/campaigns` as section 2: to all guardians, a class, a section, guardians with dues, or the staff; the same phone gets one SMS; before sending the page shows recipients, parts and the cost in taka (D56; free of wallet cost on the own API, D59) and the balance; 500 or more recipients need a typed confirmation; sending now or at a set time; nothing promotional between 22:00 and 07:00 or to a guardian who refused SMS; a report of sent and failed. (6) (Task CPL.3) `/admin/sms/emergency` as section 4: the same audiences, the cost first, then a typed confirmation word; it goes at once, also at night, and by bell and push too; an "all is well" message to the same people with one tap; if the wallet is short it sends what it can and lists the rest. Always in the audit log. (7) Campaigns and emergency messages are for the admin and whoever the admin ticks for the page (D359). They are sent by a person's own press, so the D208 modes do not apply. Delivery reports are not built (no provider document). (8) New tables `sms_templates` and `sms_campaigns` and the column `sms_logs.campaign_id` with its index, as in schema.sql, each by a new migration; no other table, column or package. (9) (Task SAP.7) SAP.4 and SAP.5 (payout accounts, settlements) wait: the platform collects no fee money for institutions (D217), so both pages would be empty. Their two Super Admin menu lines are hidden until a real gateway with platform collection is approved. (10) Order: TERM.1, THM.1, MSG.1, CPL.1, CPL.2, CPL.3, each in its own PR; SAP.7 at any time. The three hidden SMS menu lines come back with their pages. docs/modules/communication-plus.md, docs/THEMING.md, docs/API.md, docs/API-ERRORS.md, docs/database/schema.sql (the two indexes) and the generated scope and export files are updated with the tasks. |"""
    rw('docs/LOCKED-DECISIONS.md', lambda s: after(s, '| D373 |', row))
else:
    new = NL.join(["""R21_APPROVED.update({'TERM.1': ('D374', ['SAP.2']), 'THM.1': ('D374', ['TERM.1']), 'MSG.1': ('D374', ['THM.1']), 'CPL.1': ('D374', ['MSG.1']), 'CPL.2': ('D374', ['CPL.1']), 'CPL.3': ('D374', ['CPL.2']), 'SAP.7': ('D374', ['SAP.2'])})   # D374: the menu pages not built yet""", """R21_TABLES.update({'MSG.1': {'messages': 'D374'}, 'CPL.1': {'sms_templates': 'D374'}, 'CPL.2': {'sms_campaigns': 'D374', 'sms_logs': 'D374'}})""", """R21_CONTROLLERS.update({'MSG.1': {'MessageController': 'D374'}, 'CPL.1': {'SmsTemplateController': 'D374'}, 'CPL.2': {'SmsCampaignController': 'D374'}, 'CPL.3': {'EmergencyController': 'D374'}})"""])
    rw('infra/guard/agent_guard.py', lambda s: after(s, "R21_APPROVED.update({'QBZ.1': ('D373'", new))
'@
$f = Join-Path $env:TEMP "d374.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D374 the menu pages that are not built yet" -m "Change-Request: D374"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D374 TERM.1, THM.1, MSG.1, CPL.1-3, SAP.7" -m "Change-Request: D374"
git push origin claude/r216-omr-d127
git log --oneline -3
