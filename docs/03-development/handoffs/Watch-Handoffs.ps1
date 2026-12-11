$ErrorActionPreference = 'Stop'

$logPath = Join-Path $PSScriptRoot '.watcher.log'
$readyPattern = '^Status:[ \t]*ready-for-review[ \t]*\r?$'
$readyFiles = @{}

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
            $currentFiles = @{}

            foreach ($handoff in $handoffs) {
                $name = $handoff.Name
                if ($name -eq 'README.md') {
                    continue
                }

                try {
                    $content = Get-Content -LiteralPath $handoff.FullName -Raw -Encoding UTF8
                } catch [System.IO.IOException] {
                    $currentFiles[$name] = $readyFiles[$name]
                    continue
                }

                if ($content -notmatch "(?m)$readyPattern") {
                    continue
                }

                $currentFiles[$name] = $true
                if ($readyFiles[$name]) {
                    continue
                }

                Write-WatcherLog "Ready for review: $name"
                if ($notification -and $notification.Visible) {
                    try {
                        $notification.ShowBalloonTip(
                            5000, 'z77: Handoff bereit zum Review', $name,
                            [System.Windows.Forms.ToolTipIcon]::Info
                        )
                    } catch {
                        Write-WatcherLog "Windows notification failed: $_"
                    }
                }
            }

            $readyFiles = $currentFiles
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
