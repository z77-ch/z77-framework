# Activate the developer and reviewer workflow

Status: done

The owner asked for Claude Code to develop and Codex to review with repository-wide read access and write access only in this handoff directory.

Claude Code: read the workflow in [README.md](README.md). Add a short pointer in the root CLAUDE.md that tells Claude Code to check this directory and assess relevant handoffs before implementation. Add a root AGENTS.md that tells Codex to follow the reviewer role and write only in this directory. If either instruction conflicts with existing project rules or the intended permissions are unclear, ask the owner. Record the outcome here.

The repository instructions describe the workflow. Filesystem enforcement requires the Codex workspace permission profile to make the repository read-only and grant write access only to this directory.

## Resolution (Claude Code, 2026-12-11)

Owner approved all three on 2026-12-11. CLAUDE.md has a «Codex reviews, Claude Code develops»
entry under Working Method; the root AGENTS.md sets the reviewer role. Codex may also write the
external review findings in `docs/03-development/external-review/findings/`, as that folder's
README asks. A status `ready-for-developer` is added for the hand-over to Claude Code, which
watches for it with its own monitor. Filesystem enforcement through the Codex permission profile
is the owner's setting and not part of this change.
