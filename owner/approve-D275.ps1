# Owner-run only: the agent must not execute this script. Written by the agent at the owner's request (2026-12-10).
# D275: admission fee, discounts and free admission (amends the D209 application fee).
# Two local commits, no push:
#   1. the decision row after D274 in docs/LOCKED-DECISIONS.md
#   2. the guard task map: tasks ADF.1-ADF.4 (decision D275, ADF.1 after GPH.1) and ADF.1's tables in infra/guard/agent_guard.py
# Check with: git log --stat -2   then: git push
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
git diff HEAD --quiet -- docs/LOCKED-DECISIONS.md infra/guard/agent_guard.py
if ($LASTEXITCODE -ne 0) { throw 'Registry or guard has local changes; review them first.' }
$utf8 = [Text.UTF8Encoding]::new($false)

# 1. decision row
$registry = Join-Path $repo 'docs\LOCKED-DECISIONS.md'
$content = [IO.File]::ReadAllText($registry)
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D275-admission-fee-discounts.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D275 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D274 \|' -or $content -match '(?m)^\| D275 \|') { throw 'D275 packet or registry validation failed.' }
$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| D274 \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D275 admission fee, discounts and free admission" -m "Change-Request: D275"
if ($LASTEXITCODE -ne 0) { throw 'Decision commit did not complete; inspect git status.' }

# 2. guard task map (inserted just before R21_CONTROLLERS)
$guardPath = Join-Path $repo 'infra\guard\agent_guard.py'
$text = [IO.File]::ReadAllText($guardPath)
if ($text.Contains("'ADF.1'")) { throw 'The guard already knows ADF.1; this part has run before.' }
$gnl = if ($text.Contains("`r`n")) { "`r`n" } else { "`n" }
$hits = [regex]::Matches($text, '(?m)^R21_CONTROLLERS = \{')
if ($hits.Count -ne 1) { throw "agent_guard.py: expected one R21_CONTROLLERS line, found $($hits.Count). Nothing written; tell the agent." }
$ins = "# D275: admission fee, discounts and free admission (ADF.1-ADF.4)$gnl" +
       "R21_APPROVED.update({'ADF.1': ('D275', ['GPH.1']), 'ADF.2': ('D275', ['ADF.1']), 'ADF.3': ('D275', ['ADF.2']), 'ADF.4': ('D275', ['ADF.3'])})$gnl" +
       "R21_TABLES.update({'ADF.1': {'fee_waivers': 'D275', 'fee_categories': 'D275', 'students': 'D275', 'enrollments': 'D275', 'fee_payments': 'D275'}})$gnl"
$text = $text.Substring(0, $hits[0].Index) + $ins + $text.Substring($hits[0].Index)
[IO.File]::WriteAllText($guardPath, $text, $utf8)
git add -- infra/guard/agent_guard.py
git commit -m "owner: guard task map for ADF.1-ADF.4 (D275)" -m "Change-Request: D275"
if ($LASTEXITCODE -ne 0) { throw 'Guard commit did not complete; inspect git status.' }
Write-Host 'D275 and the ADF guard entries committed locally. Not pushed. Check with: git log --stat -2   then: git push'
