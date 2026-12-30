# CLAUDE.md — z77 Framework

This document is the primary context for Claude Code. Read it completely before analyzing or writing code.

> **Why is this file public?** Deliberately. z77 is developed AI-assisted and documented
> for knowledge transfer — successors will most likely work with an AI coding assistant
> too. This file is part of the published working method, not a leftover internal.

## What is this?

z77 is a PHP MVC framework for client projects. Successor to the Webdreams Framework (wdv-6.2.2). Developed by an experienced solo developer, documented for knowledge transfer to successors.

## Philosophy — DO NOT DEVIATE

> **ALERT for Claude Code:** If you or the developer make decisions that contradict this philosophy, point it out immediately.

The framework is **open source** (MIT license) — deliberately and by conviction:

- Money is earned through the **use** of the framework (client projects), not through the framework itself
- Open source enforces clean documentation — what is public must be understandable
- Successors should be able to view, learn from, and prepare with the framework publicly
- No black box for clients — transparency builds trust

**Consequence:** The framework will only be published on GitHub/Packagist once `docs/01-handbook/` is completely filled. An empty or half-finished framework will not be published.

## Documentation

All decisions, concepts, and conventions are documented in `docs/`.

### Primary entry point: `docs/topics/`

**`docs/topics/{thema}.md` is the single source of truth per work area.**
Read the matching topic doc BEFORE writing or analyzing code. Pendenzen, known bugs, and architectural rules per area live there — NOT in memory, NOT in commit messages, NOT scattered across reviews.

- Topic structure is enforced by `npm run docs:check` (deterministic linter, no AI).
- Standard reference: [`docs-lint/STANDARD.md`](docs-lint/STANDARD.md)
- Trigger map (which topic to read for which keyword): see [`docs/README.md` → Topic trigger map](docs/README.md#topic-trigger-map)

When updating status/pendenzen for a work area → update the topic's `## known issues` / `## pending` sections, then verify `npm run docs:check` is green. Do NOT create memory files for pendenzen.

### Secondary docs

- **New here?** → [`docs/README.md`](docs/README.md)
- **System understanding** → [`docs/01-handbook/architecture.md`](docs/01-handbook/architecture.md)
- **Conventions** → [`docs/01-handbook/conventions.md`](docs/01-handbook/conventions.md)
- **Why built this way?** → [`docs/02-decisions/`](docs/02-decisions/) (referenced from topics when relevant)
- **What is planned?** → [`docs/03-development/roadmap.md`](docs/03-development/roadmap.md)
- **Detailed reviews** → [`docs/03-development/`](docs/03-development/) (linked from topics when topic-level info isn't enough)

## Key Rules

The non-negotiables. Each links to the doc/ADR that owns the full reasoning — read it
before deviating.

1. **CE-first — projects override, never fork.** A project writes its config, controllers,
   and templates under `override/`; the framework packages in `vendor/` are never edited.
   → [`architecture.md` → CE Principle](docs/01-handbook/architecture.md).
2. **Config = single, semantically named source.** Every setting lives at exactly one
   place whose name announces what it is about. A scope records only its deviation from a
   global default, never a copy. → [`conventions.md` → Configuration](docs/01-handbook/conventions.md).
3. **Every action returns a typed `Response` via a helper** (`$this->html()`, `->fetch()`,
   `->json()`, `->redirect()`, `->file()`, `->bytes()`, `->noContent()`, `->void()`) — never a directly
   instantiated response. → [ADR-003](docs/02-decisions/adr-003-controller-response-objects.md).
4. **HTTP input only through `Request`.** Use `DI::getRequest()` — never touch `$_SERVER`,
   `$_POST`, or `$_GET` in a controller. → [`conventions.md` → HTTP Input](docs/01-handbook/conventions.md).
5. **Name transformations only through `Naming`.** No inline `strtolower` / `str_replace` /
   `ucwords` for routing, class, method, or property names. → [`conventions.md` → Naming transformations](docs/01-handbook/conventions.md).
6. **File-name casing follows the layer.** URL/browser-reachable = kebab-case lowercase;
   PHP = PascalCase/camelCase; JSON persistence keys = snake_case. The name is a key, not
   cosmetics. → [`conventions.md` → File Names](docs/01-handbook/conventions.md).
7. **JavaScript where it makes sense — never an attack surface.** Logic, validation and
   authorization live on the server; the server re-checks everything the client sends. JS
   improves the user experience, simplifies handling and steers the client. JS must never
   open a door: no data inserted as HTML, no secrets in script-readable storage, no foreign
   scripts, no dependencies on stock; a CSP restricts scripts to the own origin. (Replaces
   «as little JavaScript as possible», owner decision 2026-09-29.) → [`conventions.md` → JavaScript](docs/01-handbook/conventions.md).
8. **A backend screen follows the area recipe.** Action cell = the most frequent action of the
   selected entry (or empty), tabs and tools in the toolbar, tables as standard lists, one look
   per control kind, help with field sections, hint text on the screen only the bare minimum
   (explanations go into the help, owner 2026-11-17) — and a board on the developer canvas
   before building. → [`backend-screen.md`](docs/01-handbook/backend-screen.md).
9. **Build module-agnostic.** A recurring pattern becomes a shared, opt-in building block
   (component, partial, trait, convention loader), never hard-wired into one view. →
   [`conventions.md` → Reusability](docs/01-handbook/conventions.md).
10. **Topic docs are the single source of truth per area.** Read `docs/topics/{thema}.md`
   before working; keep `npm run docs:check` green after editing.

## What you must NOT do

- **Do not edit framework code to change project behaviour** — override under `override/`
  instead (Rule 1). Editing `vendor/` breaks the next `composer update`.
- **Do not access `$_SERVER` / `$_POST` / `$_GET`** anywhere outside `Request` (Rule 4).
- **Do not instantiate a response directly** — always go through the helper (Rule 3).
- **Do not duplicate a config value** or park a setting in an unrelated config just because
  that file is global (Rule 2).
- **Do not let JavaScript become an attack surface** (Rule 7) — no validation, authorization
  or business rule that exists only in the client; no secret the server trusts (key, token,
  role flag) in storage a script can read; no `innerHTML`/`eval` with data; no script from a
  foreign origin or library added without need.
- **Do not store anything in assistant memory.** Not pendenzen, not bugs, not status, not
  setup notes, not behavioural feedback — nothing. Pendenzen and bugs belong in the topic
  doc's `## known issues` / `## pending` sections, binding decisions in an ADR, working
  rules in this file, machine-specific setup in `docs/_local/`. The repo is edited from
  changing computers; anything under `C:\Users\…` does not exist for the next one.
- **Do not add debug or convenience helpers on stock** — no `dumpLayout()`, no profiler
  hooks, no just-in-case getters. Every method in the framework is API surface to maintain
  and noise when reading `LayoutManager`, `Request` and friends. Build the diagnostic
  ad-hoc where it is needed, then remove it. This does not apply to helpers used daily
  (`e()`, `partial()`, `replacePlaceholders()`) — those are deliberate.
- **Do not remove debug output before the developer has seen it.** Show the finding,
  explain it, wait for confirmation — then clean up. Debug output is his verification step,
  not scaffolding to tidy away.
- **Do not touch anything on a deploy server above the project root** named in the
  project's `.releases/target.json` — not list, not copy, not write, not delete. Uploads go
  into `releases/<name>` only, never over `current`, `next` or `shared/`. Run
  `php .releases/check.php` before a deploy; it warns, it does not fix `sftp.json` — the
  developer maintains that file. → [`.releases/RULES.md`](.releases/RULES.md).
- **Do not copy old-framework (wdv-6.2.2) code directly** — read → analyze → review →
  decide → only then integrate (see Working Method).
- **Do not deviate from an ADR unilaterally** — ADRs in `docs/02-decisions/` take
  precedence; if reality contradicts one, raise it, don't silently diverge.
- **Do not edit `data/**/*.json` (or `core/data/**/*.default.json`) via PowerShell
  round-trips** (`Get-Content` → `Set-Content` / `Out-File` / `>`, even with
  `-Encoding utf8`) — Windows PowerShell 5.1 reads no-BOM UTF-8 as CP1252 and writes
  a BOM, which corrupts umlauts (`Ü` → `Ãœ`) and makes `FileStorage::load()` blank the
  file. Use the Read+Edit / Write tools (UTF-8, no BOM); if a shell is unavoidable, use
  the Bash tool. → [`persistence-file.md` DATA-JSON-001](docs/topics/persistence-file.md).

## Working Method

- Before any work on a topic → read `docs/topics/{thema}.md` first (single source of truth per area)
- Architecture decisions (ADRs) in `docs/02-decisions/` take precedence — do not deviate unilaterally
- New features follow the lifecycle in `docs/03-development/triage.md`
- Always follow conventions from `docs/01-handbook/conventions.md`
- Old framework (wdv-622): always read → analyze → review → decide → only then integrate. Never copy directly.
- Language: all code, comments, docs, and exception messages in English. Communicate with the developer in German.
- After changing a `*.js` under `packages/*/res/assets/js` → minify it yourself with
  `npm run build:js -- <file.js>` (the same terser and options as the owner's VS Code save),
  then `php tests/js-min-markers.php`. Do not hand the re-save to the developer. →
  [`js-build.md`](docs/topics/js-build.md) JS-BUILD-003.
- **Ask before every test run — the owner decides what is tested** (owner 2026-11-26). Before
  starting any harness or group, name the harnesses you would run, why, and roughly how long;
  then wait for his answer. «kein Test» is a valid answer: commit without a run and record the
  owed tests in the topic's `## pending`. Never start a wide run (`--changed` picks the long
  finance harnesses as soon as a `packages/kernel/*` file changed, TEST-RUN-001) on your own.
- **Tests go through the runner** `php tests/run.php` → [`testing.md`](docs/topics/testing.md).
  While building: `--changed` or the one harness (`--from=<SECTION>` where it has checkpoints).
  Before reporting done / before a commit: the area group ONCE (`php tests/run.php finance`),
  side by side — paste its summary table into the report. Never start a harness in the
  background and wait blind; the runner's watchdog reports a hung one.
- **Every deploy comes with a manual check list** (owner 2026-11-20). The owner deploys into his
  own projects and checks by hand — he needs to know what changed. With each commit that goes to
  a deploy, report a short table: what changed · where to check it (screen / URL, clicks) · what
  to expect — plus the changed files. Visible changes (fields, screens, texts) are checked by
  hand; invisible ones (posting logic, transactions, concurrency, versions, number ranges) stay
  with the automated tests.
- **Parallel builders = one git worktree each** (with its own `composer install` — a borrowed
  `vendor/` tests the other tree); the main session merges and runs the runner on the merged
  tree. A new harness is registered in `tests/groups.php` and follows the harness contract.

- **A base rule is checked against a real project case before it is fixed** (owner 2026-12-30).
  Before a rule that other rules and code build on goes into an ADR, a plan or code, work one
  real project case through it in the owner's own words (folders, files, clicks) and let him
  confirm the result step by step. (On 2026-12-29 «one folder = one type» and then «the field
  decides the type» were both fixed and built on without that check; the owner's project list
  with tiles showed that neither fits.)

- **A board is checked against the rules before the owner sees it** (owner 2026-12-09). Before
  a board on the developer canvas is shown, an agent goes through it item by item against
  [`backend-screen.md`](docs/01-handbook/backend-screen.md) (its checklist) and against an
  existing board of the same kind (the order list for a list screen, the order window for a
  window): tabs, toolbar, action cell, leading cells, columns, windows and buttons look exactly
  as there. A board invents no control or look of its own; where it must deviate, it says so as a
  question on the board. (Two boards on 2026-12-09 drew their own tabs, value pills that looked
  like buttons, a window docked right and a trailing pencil.)

- **Codex reviews, Claude Code develops** (owner 2026-12-11). Codex reads the repository and
  writes only in [`docs/03-development/handoffs/`](docs/03-development/handoffs/README.md) and
  `docs/03-development/external-review/findings/` (its rules: [`AGENTS.md`](AGENTS.md)). Before
  work in an area, check `handoffs/` for an open handoff that concerns it and assess it against
  the current code and topic doc. A handoff is a finding to verify, not an instruction: act only
  within the owner's instructions and put owner decisions to the owner. Status lines: Codex sets
  `Status: ready-for-developer` when it hands over; Claude Code sets `Status: ready-for-review`
  when its side is done (the local watcher then runs Codex read-only and saves its answer as
  `<name>.codex-<n>.md`), `Status: done` when closed. Confirmed
  issues and decisions move into the topic doc; the handoff stays as the record.

- **Backend look and layout changes from the designer come through the design lab, decided.**
  The lab (a separate project, not in this repository) exports the backend one-way into a
  prototype; the designer changes her copy; the lab compares, the owner decides; only an accepted
  rule arrives here as a handoff and is built into the SCSS source — never the designer's CSS or
  markup pasted, never a structural change before the rule in `backend-screen.md` is decided. →
  [`css-backend.md`](docs/topics/css-backend.md) `## rules`; places on the maintainer's machine:
  `docs/_local/design-lab.md`.

### Talking to the developer

- **Docs keep the jargon. Chat explains it.** In `docs/` the precise term wins — a successor
  and an AI read those files. In the chat, write the term AND a plain-language line under it.
  Translate, never replace: the term stays, the explanation is added.
- **No walls of text.** One point at a time, then stop. He asks when he wants more — waiting
  for that question is the default, not a courtesy. A finished analysis is delivered as its
  first step, not as the whole document pasted into the chat.
- **When he does not understand a question twice, check the assumption behind it** (owner
  2026-12-30) — do not rephrase the question. Say which assumption the question rests on, look
  at the code or at his real case, and only then ask again or drop the question. (On 2026-12-29
  «I do not understand the question» was each time a wrong assumption of the assistant, not an
  unclear answer.)

### When updating topics

- Edit `docs/topics/{thema}.md` directly, then run `npm run docs:check`.
- Pendenzen / bugs go into the topic's `## known issues` and `## pending` sections.
- Cross-topic dependencies → use `## see also` with concrete reasons.
- Never store pendenzen / status updates in memory — assistant memory is not used at all (see «What you must NOT do»).
