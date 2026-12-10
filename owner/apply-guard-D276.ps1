# Owner-run only: the agent must not execute this script.
# D276 guard change: RM.2's migration adds updated_at to `notices`, a table opened only for NTC.1 (D193) and LTR.1 (D210).
# One line opens it for RM.2 under D276 (C3), as R21_TABLES does for those tasks. The other eleven D276 tables are already in scope.
# One commit; no push.
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
git diff HEAD --quiet -- infra/guard/agent_guard.py
if ($LASTEXITCODE -ne 0) { throw 'agent_guard.py has local changes; review them first.' }
if ((Get-Content -Raw -Encoding UTF8 docs/LOCKED-DECISIONS.md) -notmatch '(?m)^\| D276 \|') { throw 'D276 is not in docs/LOCKED-DECISIONS.md.' }

$path = Join-Path $repo 'infra\guard\agent_guard.py'
$text = [IO.File]::ReadAllText($path)
if ($text.Contains("'RM.2': {'notices': 'D276'}")) { throw 'Already applied.' }
$nl = if ($text.Contains("`r`n")) { "`r`n" } else { "`n" }
$anchor = "R21_APPROVED.update({'RM.1': ('D273', ['R3.A']),"
$n = ([regex]::Matches($text, [regex]::Escape($anchor))).Count
if ($n -ne 1) { throw "Anchor found $n times (expected 1)" }
$lines = $text -split "`r?`n"
$i = [Array]::FindIndex($lines, [Predicate[string]]{ param($l) $l.StartsWith($anchor) })
$new = @($lines[0..$i]) + @("R21_TABLES_RM = {'RM.2': {'notices': 'D276'}}   # D276: updated_at on notices for the RM change feed") + @($lines[($i + 1)..($lines.Length - 1)])
$text = $new -join $nl
# R21_TABLES is defined after this line, so the RM entry is merged right after its last update
$anchor2 = "R21_TABLES.update({'QBO.2':"
$j = [Array]::FindIndex($new, [Predicate[string]]{ param($l) $l.StartsWith($anchor2) })
if ($j -lt 0) { throw 'R21_TABLES.update anchor not found' }
$new = @($new[0..$j]) + @("R21_TABLES.update(R21_TABLES_RM)") + @($new[($j + 1)..($new.Length - 1)])
$text = $new -join $nl
[IO.File]::WriteAllText($path, $text, [Text.UTF8Encoding]::new($false))
python -B -c "import ast,sys; ast.parse(open(sys.argv[1], encoding='utf-8').read())" $path
if ($LASTEXITCODE -ne 0) { git checkout -- infra/guard/agent_guard.py; throw 'agent_guard.py no longer parses; change reverted.' }
git add -- infra/guard/agent_guard.py
git commit -m "owner: D276 guard map - notices opened for RM.2 (C3)" -m "Change-Request: D276"
if ($LASTEXITCODE -ne 0) { throw 'Commit did not complete; inspect git status.' }
Write-Host 'D276 guard change committed locally. Not pushed.'
