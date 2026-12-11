$ErrorActionPreference = 'Stop'

# Watches the handoff Markdown files. When Claude Code sets a handoff to
# `Status: ready-for-review`, the watcher sets it to `Status: in-review`, runs
# `codex exec` read-only on the repository and saves Codex's answer next to the
# handoff as `<name>.codex-<n>.md` with `Status: ready-for-developer`, which
# Claude Code's own monitor picks up. One review at a time, at most
# $maxRounds answers per handoff, $reviewTimeoutMinutes per run.

$logPath = Join-Path $PSScriptRoot '.watcher.log'
$runLogPath = Join-Path $PSScriptRoot '.codex-run.log'
$repoRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..\..')).Path

# Codex's Windows sandbox runs as its own user, which does not see a drive made
# with `subst` in the owner's logon: hand it the real path behind such a drive.
foreach ($line in (& subst.exe)) {
    if ($line -match '^([A-Za-z]:)\\: => (.+)$' -and $repoRoot.StartsWith($Matches[1], [System.StringComparison]::OrdinalIgnoreCase)) {
        $repoRoot = $Matches[2].TrimEnd('\') + $repoRoot.Substring(2)
        break
    }
}
$readyPattern = '(?m)^Status:[ \t]*ready-for-review[ \t]*\r?$'
$maxRounds = 10
$reviewTimeoutMinutes = 30
$utf8NoBom = [System.Text.UTF8Encoding]::new($false)

# Keep the log open without sharing write access so a second watcher exits.
try {
    $logStream = [System.IO.File]::Open(
        $logPath, [System.IO.FileMode]::Append,
        [System.IO.FileAccess]::Write, [System.IO.FileShare]::Read
    )
} catch [System.IO.IOException] {
    Write-Error "Cannot open watcher log for writing: $_"
    exit 1
}

$logWriter = [System.IO.StreamWriter]::new($logStream)
$logWriter.AutoFlush = $true
$notification = $null

function Write-WatcherLog {
    param([string]$Message)

    $logWriter.WriteLine(
        ('{0:yyyy-MM-dd HH:mm:ss zzz} {1}' -f [DateTimeOffset]::Now, $Message)
    )
}

function Show-WatcherNotice {
    param([string]$Title, [string]$Text)

    if ($notification -and $notification.Visible) {
        try {
            $notification.ShowBalloonTip(5000, $Title, $Text, [System.Windows.Forms.ToolTipIcon]::Info)
        } catch {
            Write-WatcherLog "Windows notification failed: $_"
        }
    }
}

# codex.exe ships inside the VS Code extension, whose folder name changes with
# every update: prefer codex on PATH, else the newest extension's binary.
function Find-Codex {
    $onPath = Get-Command codex.exe -ErrorAction SilentlyContinue
    if ($onPath) {
        return $onPath.Source
    }
    $extensions = Join-Path $env:USERPROFILE '.vscode\extensions'
    $candidate = Get-ChildItem -LiteralPath $extensions -Directory -Filter 'openai.chatgpt-*' -ErrorAction SilentlyContinue |
        Sort-Object LastWriteTime -Descending |
        ForEach-Object { Join-Path $_.FullName 'bin\windows-x86_64\codex.exe' } |
        Where-Object { Test-Path -LiteralPath $_ } |
        Select-Object -First 1
    return $candidate
}

function Write-Handoff {
    param([string]$Path, [string]$Content)

    [System.IO.File]::WriteAllText($Path, $Content, $utf8NoBom)
}

function Invoke-CodexReview {
    param([System.IO.FileInfo]$Handoff)

    $base = [System.IO.Path]::GetFileNameWithoutExtension($Handoff.Name)
    $round = @(Get-ChildItem -LiteralPath $PSScriptRoot -Filter "$base.codex-*.md" -File).Count + 1
    $content = [System.IO.File]::ReadAllText($Handoff.FullName, $utf8NoBom)

    if ($round -gt $maxRounds) {
        Write-Handoff $Handoff.FullName ([regex]::Replace($content, $readyPattern, 'Status: round-limit'))
        Write-WatcherLog "Round limit ($maxRounds) reached, no review started: $($Handoff.Name)"
        Show-WatcherNotice 'z77: Rundenlimit erreicht' $Handoff.Name
        return
    }

    $codex = Find-Codex
    if (-not $codex) {
        Write-WatcherLog "codex.exe not found, review not started: $($Handoff.Name)"
        Show-WatcherNotice 'z77: codex.exe nicht gefunden' $Handoff.Name
        return
    }

    # Mark the handoff first so a restarted watcher does not review it twice.
    Write-Handoff $Handoff.FullName ([regex]::Replace($content, $readyPattern, 'Status: in-review'))

    $replyName = "$base.codex-$round.md"
    $replyPath = Join-Path $PSScriptRoot $replyName
    $answerPath = Join-Path $env:TEMP "z77-codex-answer-$PID.md"
    $promptPath = Join-Path $env:TEMP "z77-codex-prompt-$PID.txt"
    Remove-Item -LiteralPath $answerPath -ErrorAction SilentlyContinue

    $handoffRel = "docs/03-development/handoffs/$($Handoff.Name)"
    $prompt = @"
You are the reviewer in this repository; follow AGENTS.md. Review the handoff $handoffRel
(round $round): read it, the earlier rounds next to it ($base.codex-*.md) and the code and
topic docs it names, and check Claude Code's changes against them. You run read-only and
cannot write files: your final message is saved as docs/03-development/handoffs/$replyName.
Write it in English Markdown in the handoff format of AGENTS.md (scope, file:line references,
evidence, confirmed vs hypothesis, open questions, owner questions marked), without a Status
line; the watcher adds one.
"@
    Write-Handoff $promptPath $prompt

    Write-WatcherLog "Review started (round $round): $($Handoff.Name)"
    Show-WatcherNotice "z77: Codex pr$([char]0xFC)ft" $Handoff.Name

    $arguments = "/d /c `"`"$codex`" exec -s read-only -C `"$repoRoot`" -o `"$answerPath`" - < `"$promptPath`" >> `"$runLogPath`" 2>&1`""
    $process = Start-Process -FilePath 'cmd.exe' -ArgumentList $arguments -WindowStyle Hidden -PassThru
    $finished = $process.WaitForExit($reviewTimeoutMinutes * 60 * 1000)
    if (-not $finished) {
        & taskkill.exe /T /F /PID $process.Id | Out-Null
    }

    $answer = ''
    if (Test-Path -LiteralPath $answerPath) {
        $answer = [System.IO.File]::ReadAllText($answerPath, $utf8NoBom).Trim()
    }

    if (-not $finished) {
        $answer = "Codex review timed out after $reviewTimeoutMinutes minutes; see .codex-run.log.`n`n$answer"
        Write-WatcherLog "Review timed out (round $round): $($Handoff.Name)"
    } elseif ($process.ExitCode -ne 0 -or $answer -eq '') {
        $answer = "Codex review failed (exit code $($process.ExitCode)); see .codex-run.log.`n`n$answer"
        Write-WatcherLog "Review failed (round $round, exit $($process.ExitCode)): $($Handoff.Name)"
    } else {
        Write-WatcherLog "Review saved (round $round): $replyName"
    }

    $reply = "# Codex review - $base, round $round`n`nStatus: ready-for-developer`n`nHandoff: [$($Handoff.Name)]($($Handoff.Name))`n`n$answer`n"
    Write-Handoff $replyPath $reply
    Show-WatcherNotice 'z77: Codex-Review abgelegt' $replyName
    Remove-Item -LiteralPath $promptPath, $answerPath -ErrorAction SilentlyContinue
}

try {
    Write-WatcherLog "Started (PID $PID)."
    try {
        Add-Type -AssemblyName System.Windows.Forms, System.Drawing
        $notification = [System.Windows.Forms.NotifyIcon]::new()
        $notification.Icon = [System.Drawing.SystemIcons]::Information
        $notification.Text = 'z77 Handoff Watcher'
        $notification.Visible = $true
    } catch {
        Write-WatcherLog "Windows notifications unavailable: $_"
    }

    while ($true) {
        try {
            $handoffs = Get-ChildItem -LiteralPath $PSScriptRoot -Filter '*.md' -File

            foreach ($handoff in $handoffs) {
                if ($handoff.Name -eq 'README.md') {
                    continue
                }

                try {
                    $content = [System.IO.File]::ReadAllText($handoff.FullName, $utf8NoBom)
                } catch [System.IO.IOException] {
                    continue
                }

                if ($content -match $readyPattern) {
                    Invoke-CodexReview $handoff
                }
            }
        } catch {
            Write-WatcherLog "Scan failed: $_"
        }

        Start-Sleep -Seconds 3
    }
} finally {
    if ($notification) {
        $notification.Dispose()
    }
    $logWriter.Dispose()
}
