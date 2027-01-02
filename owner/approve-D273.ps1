# Owner-run only: the agent must not execute this script.
# D273: the decision row after D272: RM.0, mobile server work starts in parallel. Guard task map: owner/guard-map-D273.md.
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
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D273-rm-start.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D273 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D272 \|' -or $content -match '(?m)^\| D273 \|') { throw 'D273 packet or registry validation failed.' }
$after = 'D272'

$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| $after \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D273 RM.0 mobile server work starts (seven server tasks)" -m "Change-Request: D273"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }
Write-Host "D273 committed locally after $after. Not pushed. Run infra/guard/pre_push_guard.py first, then git push."
