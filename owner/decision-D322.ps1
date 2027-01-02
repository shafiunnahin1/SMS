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
    row = '| D322 | The person page gives admin pages only, as view or edit, in the admin\'s own menu; "mine | all" on each page; student and parent portal settings; departments and staff mode removed (owner, 2026-12-14; amends D312 (2)(3)(4)(5), D205, D206; ends D88-D91 departments and D101/D207 staff mode on screen) | Owner approved (2026-12-14). (1) `/admin/access` shows only the person picker and the admin menu tree; for each page none / view / edit; a group or all pages at once. The all-teachers switches, the per-teacher feature switches and add-to-department leave the page (current values keep working). (2) New column `admin_page_grants.access` `view`/`edit` (default `edit`: today\'s grants keep full rights). View = only GET of that page; a write is 403 `page_view_only`; the page hides add/edit/delete. (3) A teacher / accountant / staff member works in the admin layout and menu. A page where the person has own work shows a switch "আমার (default) | সব": mine = today\'s own work (own class attendance and marks, own salary, own leave, own routine/periods, training, referrals, payouts, messages, notices), always there without a tick, so no feature is lost; all = the whole institution, only when ticked (view or edit). The menu holds own-work pages plus ticked pages; none = only profile / password / logout. Own work with no admin twin sits in the nearest admin page\'s mine view; the mapping is shown to the owner before ACC.4. Old role menus are no longer shown. (4) Never grantable (admin only): subscription, wallet, payment setup, domain, officer accounts (`/admin/staff`), the person page itself, admin handover, SMS sender settings, imports, payroll / PF / salary revisions (hr-payroll, hr-pf, hr-revisions), the two portal settings pages. Grantable: every other admin page, including exports/backup, general settings, branches, appearance, website (the admin gives these only to trusted people); achievers (`/admin/achievers`) becomes grantable. Dashboard and profile are each person\'s own. (5) A new account starts with nothing ticked ("সব" off everywhere); own work is still there. (6) Student and parent portal settings: two admin pages under settings, "শিক্ষার্থী পোর্টাল" and "অভিভাবক পোর্টাল"; one setting for all students and one for all parents (not per person); each page off / view / view and respond; default = everything on as today; off pages leave the menu and the server refuses them (403). New table `portal_page_settings`. (7) Departments (`/admin/departments`, staff "আমার বিভাগ") and staff mode (`/admin/staff-mode`) are removed from the site: menus, pages and their routes go. Before that, every person\'s department duties are turned into page ticks so nobody loses work. Tables and old rows stay (nothing deleted). (8) Tests: view cannot write, edit can, none 403; menu = own-work + ticked pages; old grants read as edit; never-grantable pages refused; portal off = 403 and hidden; each old teacher / staff / accountant menu item opens from the new menu; department duties carried over; other institution untouched. (9) Tasks ACC.1 (column, view/edit on the server), ACC.2 (person page: only the tree), ACC.3 (admin menu for everyone, mine/all switch), ACC.4-ACC.6 (mine views, group by group), ACC.7 (portal settings), ACC.8 (never-grantable list, achievers, new accounts empty), ACC.9 (departments and staff mode carried over and removed). |' + '\n'
    def f(s):
        assert '| D322 |' not in s, 'D322 exists already'
        last = max(m.start() for m in re.finditer(r'^\| D3(1[0-9]|2[0-1]) \|', s, re.M))
        j = s.index('\n', last) + 1
        return s[:j] + row + s[j:]
    rw('docs/LOCKED-DECISIONS.md', f)
elif step == 'guard':
    def f(s):
        anchor = "R21_APPROVED.update({'EXM.1'"
        i = s.index(anchor); j = s.index('\n', i) + 1
        return s[:j] + ("# D322: person page view/edit, own menu, portal settings, departments removed\n"
            "R21_APPROVED.update({" + ", ".join("'ACC.%d': ('D322', ['%s'])" % (i, 'EXM.1' if i == 1 else 'ACC.%d' % (i-1)) for i in range(1, 10)) + "})\n"
            "R21_TABLES.update({'ACC.1': {'admin_page_grants': 'D322'}, 'ACC.7': {'portal_page_settings': 'D322'}})\n") + s[j:]
    rw('infra/guard/agent_guard.py', f)
'@
$f = Join-Path $env:TEMP "d322.py"
[IO.File]::WriteAllText($f, $py, (New-Object Text.UTF8Encoding $false))
python $f decision; if ($LASTEXITCODE) { throw "decision" }
git add docs/LOCKED-DECISIONS.md
git commit -m "decision: D322 person page, own menu, portals" -m "Change-Request: D322"
python $f guard; if ($LASTEXITCODE) { throw "guard" }
git add infra/guard/agent_guard.py
git commit -m "guard: D322 ACC.1-ACC.9" -m "Change-Request: D322"
git push origin claude/r216-omr-d127
git log --oneline -3
