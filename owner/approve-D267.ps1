# Owner-run only: the agent must not execute this script.
# D267: (1) the decision row after D266, (2) the guard: tasks SBAL.1 (after REG.2) and SBAL.2 (after SBAL.1), trailer D267.
# Two commits; no push.
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
git diff HEAD --quiet -- docs/LOCKED-DECISIONS.md infra/guard/agent_guard.py
if ($LASTEXITCODE -ne 0) { throw 'Registry or guard has local changes; review them first.' }
$utf8 = [Text.UTF8Encoding]::new($false)
$registry = Join-Path $repo 'docs\LOCKED-DECISIONS.md'
$guard = Join-Path $repo 'infra\guard\agent_guard.py'
$content = [IO.File]::ReadAllText($registry)
$g = [IO.File]::ReadAllText($guard)
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D267-sms-balance.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D267 \|' })
$t1 = "'REG.2': ('D266', ['REG.1'])"; $t2 = "'REG.2': ['D266']"
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D266 \|' -or $content -match '(?m)^\| D267 \|') { throw 'D267 packet or registry validation failed.' }
if ($g.Contains("'SBAL.1'") -or -not $g.Contains($t1) -or -not $g.Contains($t2)) { throw 'Guard validation failed.' }

$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| D266 \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D267 SMS balance from BulkSMSBD" -m "Change-Request: D267"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }

$g = $g.Replace($t1, "$t1, 'SBAL.1': ('D267', ['REG.2']), 'SBAL.2': ('D267', ['SBAL.1'])").Replace($t2, "$t2, 'SBAL.1': ['D267'], 'SBAL.2': ['D267']")
[IO.File]::WriteAllText($guard, $g, $utf8)
python infra/guard/test_guard.py
if ($LASTEXITCODE -ne 0) { git checkout -- infra/guard/agent_guard.py; throw 'Guard self-test failed; the change was undone.' }
git add -- infra/guard/agent_guard.py
git commit -m "guard: D267 SBAL.1, SBAL.2" -m "Change-Request: D267"
if ($LASTEXITCODE -ne 0) { throw 'Guard commit did not complete; inspect git status.' }
Write-Host 'D267 committed locally. Not pushed. Run infra/guard/pre_push_guard.py first, then git push.'
