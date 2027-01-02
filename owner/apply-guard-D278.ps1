# Owner-run only: the agent must not execute this script.
# D278 guard change: RM.16 (offline question bank and study content, server) becomes an approved task after RM.2 (C9).
# One line adds it next to the D273 RM tasks. No table or controller map: RM.16 adds no table, and its controller
# comes from docs/release/rm-plan.json like the other executable RM tasks.
# One commit; no push.
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $repo
git diff --cached --quiet
if ($LASTEXITCODE -ne 0) { throw 'Staging area must be empty; preserve existing staged changes.' }
git diff HEAD --quiet -- infra/guard/agent_guard.py
if ($LASTEXITCODE -ne 0) { throw 'agent_guard.py has local changes; review them first.' }
if ((Get-Content -Raw -Encoding UTF8 docs/LOCKED-DECISIONS.md) -notmatch '(?m)^\| D278 \|') { throw 'D278 is not in docs/LOCKED-DECISIONS.md.' }

$path = Join-Path $repo 'infra\guard\agent_guard.py'
$text = [IO.File]::ReadAllText($path)
if ($text.Contains("'RM.16': ('D278'")) { throw 'Already applied.' }
$nl = if ($text.Contains("`r`n")) { "`r`n" } else { "`n" }
$anchor = "R21_APPROVED.update({'RM.1': ('D273', ['R3.A']),"
$n = ([regex]::Matches($text, [regex]::Escape($anchor))).Count
if ($n -ne 1) { throw "Anchor found $n times (expected 1)" }
$lines = $text -split "`r?`n"
$i = [Array]::FindIndex($lines, [Predicate[string]]{ param($l) $l.StartsWith($anchor) })
$new = @($lines[0..$i]) + @("R21_APPROVED.update({'RM.16': ('D278', ['RM.2'])})   # D278: offline question bank and study content, server") + @($lines[($i + 1)..($lines.Length - 1)])
$text = $new -join $nl
[IO.File]::WriteAllText($path, $text, [Text.UTF8Encoding]::new($false))
python -B -c "import ast,sys; ast.parse(open(sys.argv[1], encoding='utf-8').read())" $path
if ($LASTEXITCODE -ne 0) { git checkout -- infra/guard/agent_guard.py; throw 'agent_guard.py no longer parses; change reverted.' }
git add -- infra/guard/agent_guard.py
git commit -m "owner: D278 guard map - RM.16 approved after RM.2 (C9)" -m "Change-Request: D278"
if ($LASTEXITCODE -ne 0) { throw 'Commit did not complete; inspect git status.' }
Write-Host 'D278 guard change committed locally. Not pushed.'
