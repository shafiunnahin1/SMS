# Owner-run only: the agent must not execute this script.
# D273 guard changes (owner/guard-map-D273.md): task map for the seven RM server tasks (C9),
# their tables plus `vehicles` (C3) and their controllers (C4). One commit; no push.
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
git diff HEAD --quiet -- infra/guard/agent_guard.py
if ($LASTEXITCODE -ne 0) { throw 'agent_guard.py has local changes; review them first.' }
if ((Get-Content -Raw -Encoding UTF8 docs/LOCKED-DECISIONS.md) -notmatch '(?m)^\| D273 \|') { throw 'D273 is not in docs/LOCKED-DECISIONS.md.' }

$path = Join-Path $repo 'infra\guard\agent_guard.py'
$text = [IO.File]::ReadAllText($path)
if ($text.Contains("'RM.1': ('D273'")) { throw 'RM tasks are already in the guard map.' }
$nl = if ($text.Contains("`r`n")) { "`r`n" } else { "`n" }

function Add-After([string]$src, [string]$anchor, [string[]]$lines) {
    $n = ([regex]::Matches($src, [regex]::Escape($anchor))).Count
    if ($n -ne 1) { throw "Anchor found $n times (expected 1): $anchor" }
    return $src.Replace($anchor, $anchor + $nl + ($lines -join $nl))
}

# 1. C9: task map
$text = Add-After $text "R21_APPROVED.update({'D170.1': ('D170', ['STW.2']), 'STW.3': ('D169', ['D170.1'])})" @(
    "# D273: RM (mobile app) server tasks; every other RM task stays blocked.",
    "R21_APPROVED.update({'RM.1': ('D273', ['R3.A']), 'RM.2': ('D273', ['RM.1']), 'RM.3': ('D273', ['RM.2']), 'RM.4': ('D273', ['RM.3']), 'RM.5': ('D273', ['RM.1']), 'RM.11': ('D273', ['RM.3']), 'RM.13': ('D273', ['RM.3', 'RM.5'])})"
)

# 2. C3 tables and C4 controllers of the executable D273 tasks only
$text = Add-After $text "    if cur in ('R3',) and r3s: tables |= set(r3s['tables']) | set(r3s['prerequisites']['tables'])" @(
    "    rmp = js('docs/release/rm-plan.json')   # D273: executable RM server tasks only",
    "    if rmp:",
    "        for t in rmp['tasks']:",
    "            if t.get('executable') is True and R21_APPROVED.get(t['id'], ('',))[0] == 'D273':",
    "                tables |= set(t['tables'])",
    "                ctrl |= {c.split('\\')[-1] for c in t['controllers']}",
    "                if t['id'] == 'RM.13': tables.add('vehicles')   # ALTER for driver_user_id"
)

[IO.File]::WriteAllText($path, $text, [Text.UTF8Encoding]::new($false))

python -B -c "import ast; ast.parse(open('infra/guard/agent_guard.py', encoding='utf-8').read())"
if ($LASTEXITCODE -ne 0) { git checkout -- infra/guard/agent_guard.py; throw 'agent_guard.py does not compile; change undone.' }
python -B infra/spec-verify/test_rm_plan.py
if ($LASTEXITCODE -ne 0) { git checkout -- infra/guard/agent_guard.py; throw 'RM plan self-test failed; change undone.' }

git add -- infra/guard/agent_guard.py
git commit -m "guard: D273 RM server tasks in the task map, their tables and controllers" -m "Change-Request: D273"
if ($LASTEXITCODE -ne 0) { throw 'Guard commit did not complete; inspect git status.' }
Write-Host 'D273 guard change committed locally. Not pushed. Run infra/guard/pre_push_guard.py first, then git push.'
