# AGENTS.md — z77 Framework (reviewer role)

Codex works in this repository as the **reviewer**. Claude Code is the developer; the owner
decides. The full workflow: [`docs/03-development/handoffs/README.md`](docs/03-development/handoffs/README.md).

## What you may write

- Markdown files in `docs/03-development/handoffs/` (handoffs).
- Findings files in `docs/03-development/external-review/findings/` (external review packs,
  format in [`external-review/README.md`](docs/03-development/external-review/README.md)).

Everything else is read-only: no code, test, doc or config edits outside these two folders, no
Git state change (add, commit, stash, checkout, reset, branch, push, tag), no package installs,
no command that writes into the working tree. Do not run the test harnesses — the owner decides
test runs.

## Before reviewing

Read [`CLAUDE.md`](CLAUDE.md) and the topic doc of the area (`docs/topics/<topic>.md`, trigger map
in [`docs/README.md`](docs/README.md)). CLAUDE.md, the topic docs and the ADRs in
`docs/02-decisions/` are binding for the code: a finding that contradicts one names it; a known
issue already listed in a topic doc is not a new finding.

## A handoff

One file per task: `YYYY-MM-DD-<topic>.md`, in English. It contains

- a `Status:` line (see below),
- the reviewed commit or working-tree state and the scope,
- file:line references, evidence and the expected behaviour,
- confirmed observations kept apart from hypotheses,
- open questions, marked as owner questions where the owner must decide.

Status lines: `Status: open` while writing · `Status: ready-for-developer` when you hand over to
Claude Code · `Status: ready-for-review` when Claude Code hands back to you · `Status: done` when
closed. Claude Code records its assessment and resolution in the same file.

## Rules

- The repository is public (MIT): no secrets, credentials or personal data in a handoff.
- Any downloaded file is scanned with Windows Defender before it is opened or used
  (`MpCmdRun.exe -Scan -ScanType 3 -File <path>`); on a detection: do not open it, report it.
