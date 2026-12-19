# Owner-run only: the agent must not execute this script.
# D272: the decision row after D271 (self-registered institutions get the D187 30-day trial; amends D251 (3)). Task LND.3 still needs the guard task map (owner tooling).
# One commit; no push.
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
git diff HEAD --quiet -- docs/LOCKED-DECISIONS.md
if ($LASTEXITCODE -ne 0) { throw 'Registry has local changes; review them first.' }
$utf8 = [Text.UTF8Encoding]::new($false)
$registry = Join-Path $repo 'docs\LOCKED-DECISIONS.md'
$content = [IO.File]::ReadAllText($registry)
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D272-self-registration-trial.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D272 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D271 \|' -or $content -match '(?m)^\| D272 \|') { throw 'D272 packet or registry validation failed.' }
$after = 'D271'

$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| $after \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D272 self-registered institutions get the 30-day trial" -m "Change-Request: D272"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }
Write-Host "D272 committed locally after $after. Not pushed. Run infra/guard/pre_push_guard.py first, then git push."
