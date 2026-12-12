# Owner-run only: the agent must not execute this script. Written by the agent at the owner's request (2026-12-10).
# D274: guardian mobile number optional when the institution admits a student.
# Two local commits, no push:
#   1. the decision row after D273 in docs/LOCKED-DECISIONS.md
#   2. the guard task map: task GPH.1 (decision D274, after STW.3) in infra/guard/agent_guard.py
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
$rows = @(Get-Content -LiteralPath (Join-Path $PSScriptRoot 'decision-D274-guardian-phone-optional.md') -Encoding UTF8 | Where-Object { $_ -match '^\| D274 \|' })
if ($rows.Count -ne 1 -or $content -notmatch '(?m)^\| D273 \|' -or $content -match '(?m)^\| D274 \|') { throw 'D274 packet or registry validation failed.' }
$nl = if ($content.Contains("`r`n")) { "`r`n" } else { "`n" }
$content = [regex]::Replace($content, "(?m)^(\| D273 \|[^\r\n]*)", ('$1' + $nl + $rows[0].Replace('$', '$$')))
[IO.File]::WriteAllText($registry, $content, $utf8)
git add -- docs/LOCKED-DECISIONS.md
git commit -m "decision: D274 guardian mobile number optional when the institution admits a student" -m "Change-Request: D274"
if ($LASTEXITCODE -ne 0) { throw 'Decision commit did not complete; inspect git status.' }

# 2. guard task map (inserted just before R21_CONTROLLERS)
$guardPath = Join-Path $repo 'infra\guard\agent_guard.py'
$text = [IO.File]::ReadAllText($guardPath)
if ($text.Contains("'GPH.1'")) { throw 'The guard already knows GPH.1; this part has run before.' }
$gnl = if ($text.Contains("`r`n")) { "`r`n" } else { "`n" }
$hits = [regex]::Matches($text, '(?m)^R21_CONTROLLERS = \{')
if ($hits.Count -ne 1) { throw "agent_guard.py: expected one R21_CONTROLLERS line, found $($hits.Count). Nothing written; tell the agent." }
$ins = "# D274: guardian mobile number optional when the institution admits a student (GPH.1)$gnl" +
       "R21_APPROVED.update({'GPH.1': ('D274', ['STW.3'])})$gnl"
$text = $text.Substring(0, $hits[0].Index) + $ins + $text.Substring($hits[0].Index)
[IO.File]::WriteAllText($guardPath, $text, $utf8)
git add -- infra/guard/agent_guard.py
git commit -m "owner: guard task map for GPH.1 (D274)" -m "Change-Request: D274"
if ($LASTEXITCODE -ne 0) { throw 'Guard commit did not complete; inspect git status.' }
Write-Host 'D274 and the GPH.1 guard entry committed locally. Not pushed. Check with: git log --stat -2   then: git push'
