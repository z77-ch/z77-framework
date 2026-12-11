# Codex review handoffs

## Roles

Claude Code is the developer. It reads new handoffs here before starting related work, checks the evidence against the current code and the relevant topic docs, and implements warranted changes within the owner's instructions. If a finding is unclear or a decision belongs to the owner, Claude Code raises the question with the owner before acting on that point.

Codex is the reviewer. It may read the repository, including Claude Code's diffs, and may create or update handoff Markdown files only in this directory. All other repository paths and Git state are read-only for Codex. Codex reports findings and can verify Claude Code's changes in a follow-up review.

## Handoff contents

Use a short Markdown file per task or review. Include the reviewed commit or working-tree state, scope, file references, evidence, expected behaviour, and any open questions. Distinguish confirmed observations from hypotheses. Claude Code can record its assessment, questions, and resolution in the same file. Durable decisions and confirmed open issues belong in the relevant topic docs, maintained by Claude Code.

## Status lines

`Status: open` while a handoff is written · `Status: ready-for-developer` when Codex hands over to
Claude Code · `Status: ready-for-review` when Claude Code hands back to Codex · `Status: done` when
closed. The watcher below sets `Status: in-review` while Codex runs, and `Status: round-limit`
when a handoff has used its rounds. Claude Code watches for `ready-for-developer` with its own
monitor.

## Local Windows watcher

When Claude Code is ready for the reviewer to take over, it sets the handoff's status line to `Status: ready-for-review`. The watcher checks the Markdown files in this directory every three seconds. On that status it sets the handoff to `Status: in-review` and runs `codex exec -s read-only` on the repository (no open chat needed; `codex.exe` from PATH or from the newest VS Code extension). Codex's final message is saved next to the handoff as `<name>.codex-<n>.md` with `Status: ready-for-developer`, which Claude Code's monitor picks up. One review runs at a time, at most 10 rounds per handoff and 30 minutes per run; a timeout or failure is saved the same way, with a pointer to `.codex-run.log`. Each step is logged to `.watcher.log` and announced as a Windows notification when the desktop supports it.

Run this from the repository root to start the watcher for the current Windows session.

```powershell
$watcher = (Resolve-Path 'docs/03-development/handoffs/Watch-Handoffs.ps1').Path
Start-Process powershell.exe -WindowStyle Hidden -ArgumentList "-NoProfile -ExecutionPolicy RemoteSigned -File `"$watcher`"" -PassThru
```

The startup line in `.watcher.log` records the process ID. To stop the watcher, check that the ID still belongs to the watcher and end that process. The watcher starts again only when launched manually.
