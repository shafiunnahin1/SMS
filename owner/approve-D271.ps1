# Owner-run only: the agent must not execute this script.
# D271: the decision row after D269 (or after D270 if that row is already there): RM plan generator, planning only. No guard task map change.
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
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D271-rm-plan-generator.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D271 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D269 \|' -or $content -match '(?m)^\| D271 \|') { throw 'D271 packet or registry validation failed.' }
$after = if ($content -match '(?m)^\| D270 \|') { 'D270' } else { 'D269' }

$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| $after \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D271 RM plan generator (planning only)" -m "Change-Request: D271"
if ($LASTEXITCODE -ne 0) { throw 'Approval commit did not complete; inspect git status.' }
Write-Host "D271 committed locally after $after. Not pushed. Run infra/guard/pre_push_guard.py first, then git push."
