# Contact groups — a group tree in module-contact, n:m membership, the newsletter parameter «Gruppe» — build plan

**Status:** `[APPROVED]` — 2026-12-07, from the owner's decisions of the same day (§0), reviewed the
same day (below); Q1 and Q2 decided by the owner the same day (§3). The screens of
stage 1 additionally wait for the board on the developer canvas (backend-screen.md «Draw the
screen first»); the data side of stage 1 may be built before it. **Stage 1, data side: built
2026-12-07, committed `5695be8e`** (entities, migration, tree, repository, draft, validator, service,
harness A15 / I / J — see «Build notes»). **The screens of stage 1 and stage 3: built 2026-12-08
as stage K4 of [`ui-patterns-bauplan.md`](ui-patterns-bauplan.md)** (not committed; the tree
screen, the collapsed «Gruppen» in the contact dialog, the list filter «Gruppe ▾»; where K4
overrules §6.3 / stage 3 and its build notes: see there). **Stage 2 (newsletter): built 2026-12-08 as
stage K8** of the same plan (not committed; harness runs owed — the deviations from §7 are in K8's
build notes there).
**Date:** 2026-12-07

## Build notes (stage 1, data side, 2026-12-07)

- **Migration written without a database.** `z77-db diff` needs one; the SQL of
  `Version20261207150000` is what Doctrine's `SchemaTool` + `Comparator` produce for the two
  entities against the module's previous state, computed offline with the MariaDB 11.4 platform
  (index / FK hash names `IDX_40EA54CA727ACA70`, `IDX_8FD5109CE7A1254A`, `IDX_8FD5109C647145D0`
  and the same `FK_…`), `ENGINE = InnoDB` added as in the module's first migration. Harness A10 /
  J18 (`diff` «No changes») is the proof — not run yet.
- **Unique index named by hand**: `uniq_contact_group_member` (`ContactGroupMember::UNIQUE_CONTACT_GROUP`),
  the `uniq_contact_address_type` style; §4 named no name. Doctrine still adds its own index on
  `contact_id` (it does not count the two-column unique as covering the FK) — kept, `diff` wants it.
- **`update()` of a group that does not exist** throws the module's base `ContactException` (the
  plan cut `ContactGroupGoneException` and named no behaviour); **`delete()` of a group that is gone**
  does nothing (the outcome asked for).
- **No mapping of the races**: neither the unique violation of `setGroups()` nor a foreign-key
  failure of `delete()` (a member or a sub-group added meanwhile) is caught — contact.md
  CONTACT-GROUP-RACE-001, as the review decided for the unique constraint.
- **`delete()` removes the membership entities** (`findBy(['group' => …])` + `remove()`, then the
  group, one `run()`) rather than a bulk SQL delete — no write method on the repository's
  connection, Doctrine orders the deletes.
- **`setGroups()` re-reads the contact** by id in its own EntityManager (identity map — no query
  when it is loaded) so a contact from another unit of work is never referenced detached.
- **`chosenGroups()` NOT built** — it is the dialog's body parsing (`ContactControllerTrait`) and
  arrives with the screens; its check moves from section I to the screen work. Until the screens
  exist, `memberTotals()` and `groupIdsOf()` have no production caller (contact.md pending).
  **Resolved by K4 (2026-12-08):** `chosenGroups()` built in `ContactControllerTrait`; the tree
  screen calls `memberTotals()`, the dialog `groupIdsOf()`.

## Review 2026-12-07 (Fable)

Checked against the code and docs the plan cites. The claims about `TreeService`,
`ProductGroupTree`, `ContactSource`, `BlockSchemaValidator::normalize()`, `ContactRepository`, the
navigation seed and the contact dialog hold. Changed:

- **Kernel stage removed** (was stage 1, `TreeService::flatten()` / `ancestors()`). It saved about
  20 lines of glue and cost a `packages/kernel/shared` change — TEST-RUN-001: one file there picked
  74 of 101 harnesses — plus a re-test of module-article. The glue stays local in
  `ContactGroupTree`; the extraction is recorded in tree.md `## pending`. This is a conscious,
  small deviation from Rule 9 («second consumer → shared») — the owner may overrule (D9).
- **Error: the tree row copied the Warengruppen row**, which is the pending v1 form
  (ROW-ICONS-LEAD-001): trailing tools, and an EMPTY reserved switch slot — backend-screen.md §4
  forbids both for a new screen («never reserves an empty one», «none trailing»). Now:
  `be-tree--lead-menu`, the ⋮ as a context menu with three items, no trailing icon (§6.2).
- **Contact list filter moved out of the core** into an optional last stage behind Q2. It is not
  one of the owner's four decisions; it brought `search()` / `countMatching()` changes, a picker
  partial, an hc2 change and a known limit.
- **Fewer parts.** Cut: `memberCounts()` (a deletable group has no sub-groups, so its total IS its
  direct count), `ContactGroupGoneException` and the pre-check / error-flash paths (a ticked group
  deleted in the meantime is simply dropped — the only possible outcome anyway), the mapped
  unique-constraint race (known issue instead), `ids()` / `childCount()` / `isWithin()` /
  `selectable()` on the tree (one-liners over `subtreeIds()` at their single caller). Kept after
  questioning: the link entity (a table without mapping would be reported as a DROP by `z77-db
  diff`; a `ManyToMany` collection would be the first in the repo), `memberTotals()` (the count on
  the row is how the operator sees whether a group is used), the draft + validator (the proven
  article shape, ADR-039 decision 9).
- **The contact dialog's «Gruppen» section specified against the faults the owner named in the
  roles section** (§6.3): inside the one form and its one scroll body, saved with «Speichern» on
  «add» and «edit» alike, no text on the screen beyond the title and the names, label beside its
  box. Verified cause of the cut-off «Kreditor»: `edit.tpl.php` renders TWO `.be-modal__body` on
  «edit» (form + roles), each `overflow-y: auto`. The plan adds no third; the roles rework itself
  is a separate change (§10).
- **Open questions: two.** The old Q2 (path or indented label in the newsletter select) is decided
  here (path — D8); modal vs. window and the checkbox indent are decided with the board as the
  check, not as questions.
- **Stages: 4 → 2 (+1 optional).** Data, write side and screens are one stage (they were committed
  together anyway).
- The «not verified» list shrank: `close-modal` + `refresh-region` read in core.js (two independent
  handlers); `groups[<id>]` is the proven `roles[<key>]` body shape; integer option keys pass
  `BlockSchemaValidator::isOption()` and `newsletterParameterSummary()` (both compare as string).

## 0. Target (owner 2026-12-07 — fixed, not reopened here)

1. A **tree** of contact groups with sub-groups, freely defined by the operator — e.g.
   `Kunden › Schweiz › Deutsch`, `Kunden › Schweiz › Gesundheit` — «wie bei den Artikelgruppen»
   (module-article's `ProductGroup`).
2. Managed as **master data** (Stammdaten) under the contact area, like the address types today.
3. **Every contact can be in one OR MORE groups** (n:m — unlike an article, which hangs on exactly
   one group). Assigned in the contact editor.
4. The newsletter source «Kontakte» (`Z77\Module\Newsletter\Source\ContactSource`) gets a second
   parameter **«Gruppe»** next to «Rolle». Choosing a group includes all its sub-groups.

**The owner's frame: it must not get complicated — a human must still be able to handle it.**
Fewer moving parts beats completeness. No group permissions, no dynamic / rule-based groups, no
colours or icons, no `active` switch, no reordering, no bulk assignment (§10).

## 1. What exists — the reference and what is article-specific

| Piece | Where | For contacts |
|---|---|---|
| `TreeNode` / `TreeService` (`sort()`, `children()`, `descendants()`, `isDescendantOf()`, `nextSortKey()`, `siblingGroup()`, `renumber()`) | `packages/kernel/shared/src/Tree/` | used as is — NOT changed (D9) |
| `ProductGroup` (table `article_product_group`: `parent_id` self-FK as a relation, `name` 80, `sort_key`, `active`, two defaults, `version`); `moveUnder()`, `setParentId()` refuses a change | `module-article/src/Entities/` | the shape; without `active`, defaults, `version` |
| `ProductGroupTree` (`rows()`, `chain()` / `path()`, `subtreeIds()`, `totals()`, …) | `module-article/src/Services/` | the pattern; **`totals()` is wrong for n:m** (it sums direct counts up the tree — a contact in `Kunden` AND `Kunden › Schweiz` would count twice) |
| `ProductGroupRepository::tree()`, `ProductGroupService` (`create()`, `update()` incl. move + renumber of the old siblings, `delete()`), `ProductGroupDraft`, `ProductGroupValidator` (name unique among siblings, no cycle) | `module-article/src/` | the pattern, minus defaults / version / active |
| `ProductGroupControllerTrait` + `listAction` / `_row` (hub-tree rows, `--node-depth`, fetch region) | `module-article/src/Ui/`, `res/view/templates/Backend/ProductGroupController/` | the tree and its fetch region, yes; the ROW not (trailing tools and the switch slot — the pending v1 form, ROW-ICONS-LEAD-001) |
| `AddressTypeControllerTrait` (modal dialog, `partials/modalActions`) | module-contact | the dialog pattern of this module |

Contact side (read in the code): the contact dialog is a modal popup (`data-fetch-post`). On «edit»
`edit.tpl.php` renders the form with one `.be-modal__body` and, after the form, a SECOND
`.be-modal__body` with the roles (they act at once and carry forms of their own). On «add» the
roles post as `roles[<key>]` and are applied after the save (`chosenRoles()`). Stammdaten ›
Kontakte › Adresstypen comes from `data/framework/routing/navigation.d/module-contact.json`
(parent `stammdaten-kontakte`). `ContactSource` reads module-contact's repositories directly
(`activeMailRows()`, `mailRowsByType()`).

## 2. Decisions of this plan (decided with the reason — the owner may overrule)

- **D1 — names (ADR-009).** Group entity `ContactGroup` (table `contact_group`), link entity
  `ContactGroupMember` (table `contact_group_member`), FK column `contact_group_id`. Host
  `ContactGroupController`, URL `/backend/contact/contact-group/…` (kebab). Entity-token context
  `contactGroup`.
- **D2 — the membership is a link entity**, not a `ManyToMany` and not a collection on `Contact`.
  `Contact` stays untouched (a collection would have to be emptied in `__clone()` like `addresses`
  and ride along in every contact flush); the table needs a mapping or `z77-db diff` reports it as
  a DROP; the repo has no `ManyToMany`. It is the `ContactAddress` shape the module already has.
- **D3 — no `active` switch, no `version` column.** A contact group is a label; a group no longer
  needed is deleted (Q1). Two fields (name, parent): last write wins, like `AddressType`.
- **D4 — free depth, one forest, name unique among SIBLINGS** (case-insensitive), as the article
  groups. A new or moved group goes to the END of its siblings; no reordering (pending, as
  ARTICLE-GROUP-ORDER-001).
- **D5 — membership is optional, no seed group, no data migration.**
- **D6 — a contact may be in a group AND in one of its sub-groups.** Not forbidden; every read
  counts and delivers DISTINCT contacts.
- **D7 — groups belong to the contact SCREEN, not to `Ui\ContactForm`.** Debtor's «+ Kontakt» and
  creditor's «Kreditor übernehmen …» stay unchanged.
- **D8 — a group is shown by its PATH wherever it stands alone** («Kunden › Schweiz › Deutsch»):
  the newsletter select, its summary line, the delete confirmation. A bare «Deutsch» is ambiguous
  when two branches have one. In the tree screen and the contact dialog the indent shows the place.
- **D9 — no kernel change.** `ContactGroupTree` carries its own tree order and ancestor chain
  (about 20 lines over `TreeService::sort()` / `descendants()`, the same glue `ProductGroupTree`
  has). A second consumer of that glue exists now, so Rule 9 would extract it into `TreeService` —
  deliberately NOT done here: a `packages/kernel/shared` change makes the test runs wide
  (TEST-RUN-001) and re-opens module-article for no visible gain. Recorded in tree.md `## pending`
  («`flatten()` / `ancestors()`: extract when the kernel tree is touched anyway or a third group
  tree arrives»).
- **D10 — the group dialog is a MODAL like Adresstypen** (two fields; the help is on the list,
  ADR-048). The board shows it; no window, no `edit.help`.

## 3. Open questions (owner)

- **Q1 — May a group that still has contacts be deleted?** **DECIDED 2026-12-07 (owner): yes, with
  the confirmation naming the number — no «inaktiv» switch.** Recommendation was: **yes, after a
  confirmation that names the number** («12 Kontakte verlieren diese Gruppe. Die Kontakte bleiben
  bestehen.»). A group with SUB-GROUPS is never deleted («zuerst die Untergruppen verschieben oder
  löschen»).
  - Yes → one click retires a group; nothing else to build.
  - No → a group can only be deleted once it has been unticked by hand in every one of its
    contacts. If a used group must still be retirable, it needs an «inaktiv» switch like the
    article groups — about ½ day more, and one more thing to explain.
- **Q2 — Should the contact list be filterable by group («show me everyone in Kunden › Schweiz»)?**
  **DECIDED 2026-12-07 (owner): yes — built together with the rebuild of the contact list into a
  standard list (stage 3).** Recommendation was: **yes, but as the last, separate stage** (stage 3) — after the newsletter works.
  - Yes → stage 3 is built (about ½ day); the «12 Kontakte» on a group row becomes a link to that
    list.
  - No → the plan ends after stage 2. Who is in a group is then visible only contact by contact, or
    in the recipient list of a newsletter draft that names the group.

## 4. Data model (module-contact)

**`ContactGroup`** — `src/Entities/ContactGroup.php`, `#[Entity('doctrine')]`,
`#[ORM\Entity, ORM\Table(name: 'contact_group')]`, `implements TreeNode` directly (no
`TreeNodeTrait` — tree.md rule for Doctrine entities):

| Column | Type | Notes |
|---|---|---|
| `id` | INT AUTO_INCREMENT | |
| `parent_id` | INT NULL, FK → `contact_group.id` | `#[ORM\ManyToOne(targetEntity: ContactGroup::class)]`, NULL = a root |
| `name` | VARCHAR(80) NOT NULL | `NAME_LENGTH = 80` |
| `sort_key` | INT NOT NULL | order among siblings, set by the service only |

Methods as `ProductGroup`: `getId()`, `getParent()`, `getParentId()`, `getName()`, `getSortKey()`,
`rename(string)`, `moveUnder(?ContactGroup)`, `setSortKey(int)`; `setParentId()` throws on a
change. No `#[Clean]` on parent / sort key (server-controlled).

**`ContactGroupMember`** — `src/Entities/ContactGroupMember.php`, table `contact_group_member`:
`id`; `contact_id` INT NOT NULL FK → `contact.id` (`ManyToOne`, no inverse side);
`contact_group_id` INT NOT NULL FK → `contact_group.id`; unique on (`contact_id`,
`contact_group_id`). Constructor `(Contact, ContactGroup)`, no setters.

**Config:** `contactConfig.inc.php` → `doctrineEntities` += both classes.

**Migration** `res/migrations/Version2026MMDDhhmmss.php`, generated with
`php vendor/bin/z77-db diff --namespace="Z77\Module\Contact\Migrations"` and reviewed: two
`CREATE TABLE`, three FKs with Doctrine's hash names (CONTACT-FK-001 — kept). Schema only, expand
only; `down()` development only (ADR-039 decision 14).

## 5. Read and write side (module-contact)

- **`ContactGroupTree`** (`src/Services/`, pure, offline-testable) over all groups (a small set,
  one query): `isEmpty()`, `find(int)`, `rows()` (tree order + depth; a group whose parent is
  missing is shown as a root), `path(int)` (`' › '`), `subtreeIds(int)`. Nothing else — «has
  sub-groups» is `count(subtreeIds()) > 1`, «would be a cycle» is `in_array($parent,
  subtreeIds($id))`, the parent select is `rows()` without `subtreeIds($id)`.
- **`ContactGroupRepository extends DoctrineRepository`** (`src/Repositories/`), scalar reads in
  the `activeMailRows()` style, each with its production caller in the same stage:

  | Method | Query | Caller | Stage |
  |---|---|---|---|
  | `tree(): ContactGroupTree` | one DQL, ordered by `sortKey`, `id` | screen, dialog, newsletter | 1 |
  | `memberTotals(ContactGroupTree): array<int,int>` | ONE `SELECT contact_group_id, contact_id FROM contact_group_member`; per group the union of its subtree's contact ids, counted — a contact counts ONCE | the count on the tree row, the delete confirmation | 1 |
  | `groupIdsOf(int $contactId): list<int>` | one SQL | contact dialog | 1 |
  | `contactIdsIn(list<int> $groupIds): list<int>` | `SELECT DISTINCT contact_id … WHERE contact_group_id IN (…)`; `[]` → `[]` without a query | newsletter source | 2 |

- **`ContactGroupDraft`** (`name`, `parentId`; `fromArray()`) and **`ContactGroupValidator extends
  EntityValidator`**: name required, ≤ 80, unique among siblings case-insensitive («Eine Gruppe
  «X» gibt es auf dieser Ebene schon.»); parent exists, no cycle («Eine Gruppe kann nicht unter
  sich selbst oder eine ihrer Untergruppen gehängt werden.»).
- **`ContactGroupService`** — the ONE write path:
  - `create(ContactGroupDraft)`, `update(int $id, ContactGroupDraft)` — rename and move; a moved
    group goes to the end of its new siblings, the old siblings are renumbered
    (`TreeService::nextSortKey()` / `siblingGroup()` / `renumber()`, as
    `ProductGroupService::update()`). Sub-groups and members follow by id; nothing is rewritten.
  - `delete(int $id)` — with sub-groups refused (`ContactGroupInUseException`); else per Q1
    (recommended: the membership rows, then the group, in ONE `getTransaction()->run()`; no
    `ON DELETE CASCADE` — the repo uses none). Contacts are never touched.
  - `setGroups(Contact $contact, list<int> $groupIds)` — the contact must have an id; ids that are
    no group (any more) are dropped; inserts the missing links, removes the others, one
    transaction; the same set again writes nothing.
  - Exceptions: `InvalidContactGroupException` (validator + draft), `ContactGroupInUseException`,
    both `extends ContactException`.
- `ContactService` is NOT changed (a group is no field of the contact; the membership has its own
  service — stated as a new rule in contact.md).

## 6. Backend (module-contact + the host in module-backend)

### 6.1 Board first

ONE board on the developer canvas before the screens are built, with (a) Stammdaten › Kontakte ›
Kontaktgruppen — tree, row, action cell, the ⋮ menu, the group dialog, the delete confirmation;
(b) the contact dialog with the section «Gruppen» (§6.3 — drawn for «add» and «edit», with a long
tree). The board is the check of D10 and of the checkbox indent; neither is a question on its own.

### 6.2 The tree screen (Stammdaten › Kontakte › Kontaktgruppen)

- **Files** (the mount, backend-screen.md §0): `src/Ui/ContactGroupControllerTrait.php`,
  `src/Ui/ContactGroupLayout.php` (`BASE = '/backend/contact/contact-group'`,
  `REGION = 'contact-group-list'`, `config()`), templates
  `res/view/templates/Backend/ContactGroupController/{listAction,_row,actions,edit,confirmDelete,list.help}.tpl.php`;
  host `module-backend/src/Ui/Controllers/Contact/ContactGroupController.php`
  (`use ContactGroupControllerTrait;`), `src/Ui/Config/Contact/contactGroupControllerConfig.inc.php`,
  action cell `res/view/templates/Contact/ContactGroupController/list.act.tpl.php`. ACL: none to
  add (group `contact` → ADMIN by default).
- **Action cell:** «+ Kontaktgruppe» (`be-btn--primary`, plus icon) — a root group. Row added to
  css-backend.md's action-cell table.
- **Tree:** `.be-tree--hub be-tree--lead-menu` (the list has no switch — it declares only the slot
  it has), `--node-depth`, a fetch region reloaded after every write. A row has ONE line:
  ⋮ · name (bold with sub-groups) · «12 Kontakte» as muted text (distinct, incl. sub-groups;
  nothing at 0). No trailing icon, no second line.
- **⋮ = the row's context menu** (`data-menu-open`, action `actions` renders `.be-menu` items —
  backend-screen.md §4): «Bearbeiten», «Untergruppe anlegen», «Löschen …».
- **Dialog** (modal, `partials/modalActions` «Speichern» under the title): «Name», «Übergeordnete
  Gruppe» (indented options, «— keine (oberste Ebene)», the group's own subtree left out; another
  choice MOVES the group). No hint text. Answer: `close-modal` + `refresh-region`.
- **Delete** (modal, a question without a field — bar at the END, ADR-049): «Gruppe «Kunden ›
  Schweiz» löschen?» + per Q1 «12 Kontakte verlieren diese Gruppe. Die Kontakte bleiben
  bestehen.» (the number only when > 0). With sub-groups: the refusal sentence and «Schliessen»
  only.
- **Actions:** `list`, `actions?id=`, `add` (`?parent=`), `edit?id=`, `confirm-delete?id=`,
  `delete?id=`; POSTs `#[Csrf]`, edit / delete with the entity token `contactGroup` + id. Every
  action returns through the helpers (Rule 3), reads through `DI::getRequest()` (Rule 4).
- **Empty tree:** «Noch keine Kontaktgruppe.» — nothing more.
- **Help** `list.help` (toolbar, HELP-003; also the KI-Assistent's text): what a group is for,
  sub-groups, a contact in several groups, «a group includes its sub-groups wherever it is
  chosen», the delete rule; field sections `data-help-field="name"` / `"parent_id"`.
- **Navigation seed** `module-contact.json` += key `kontaktgruppen`, «Kontaktgruppen»,
  controller `contact-group`, action `list`, `parent_key` `stammdaten-kontakte`, `sort_key` 1 —
  the installer adds it to existing installations (ADR-050, add-only).

### 6.3 The contact dialog — section «Gruppen»

What the owner criticised in the roles section, and how this section avoids each point:

| Fault in «Rollen» | «Gruppen» |
|---|---|
| mixed save semantics («wirken sofort … «Speichern» betrifft nur die Felder oben») | fields of the ONE form, on «add» and on «edit»: ticks are saved with «Speichern», discarded with «Schliessen» — exactly like the name. Nothing acts at once, so nothing needs to be said about it |
| a second scroll area that cuts off «Kreditor» (a second `.be-modal__body`) | rendered INSIDE the form's `.be-modal__body`; no new body, no wrapper with its own height or `overflow` — a long tree makes the dialog's one body scroll |
| explanatory text on the screen | the title «Gruppen» and the group names, nothing else: no `<small>` in the title, no hint under the list, no «noch keine Gruppen» line (no groups → the section is not rendered). The explanation is the help section `data-help-field="groups"` in `ContactController/list.help` |
| the switch above its label | `.be-choice` checkboxes (css-backend.md: THE selection control, one or many — as the backend users' roles): box and name on one line |

- **Collapsed, always (owner 2026-12-08, on the board «Kontaktgruppen»):** the section is a
  disclosure that starts CLOSED on «add» and «edit», with or without assigned groups — otherwise
  a long tree makes the dialog scroll forever. Its head line shows the assignment as text:
  «Gruppen: keine» or «Gruppen: Kunden › Schweiz › Deutsch, Partner» (paths, D8, in tree order).
  Opening it shows the checkboxes; the head line follows the ticks only after saving (no JS
  needed — the server renders it). Mechanism: the disclosure vocabulary css-backend.md already
  has for forms / panels (check its rules before choosing — a `<details>/<summary>` is restricted
  there); no new component. Supersedes «no groups → the section is not rendered» in the table
  above for the head line: with an empty tree the section stays unrendered.
- **Partial** `Backend/ContactController/_groupFields.tpl.php`, rendered by `edit.tpl.php` directly
  after `_contactFields` (before «Erste Adresse» / the address line), on «add» and «edit» alike.
  One `.be-choice` per group in tree order, `name="groups[<id>]" value="1"`,
  `data-help-key="groups"`, indented by depth through `--node-depth` (ONE small SCSS rule in
  `components/_forms.scss`, `npm run build:backend`).
- **Trait** (`ContactControllerTrait`): `chosenGroups($body)` — the `chosenRoles()` parsing
  (`['groups' => ['12' => '1']]` → `[12]`).
  - **edit:** `ContactService::update()`, then `ContactGroupService::setGroups()`. A refused
    contact re-renders with the posted ticks.
  - **add:** after `ContactForm::save()` succeeded, `setGroups()`.
  - Ticks shown: `ContactGroupRepository::groupIdsOf()`, or the posted ones after a refusal. The
    row answer is unchanged (the row shows no groups).
- The roles section itself is NOT touched here (§10).

## 7. Newsletter — parameter «Gruppe» (module-newsletter)

- `ContactSource::parameters()` returns a second field after «Rolle»: `['key' => 'group', 'kind'
  => 'select', 'label' => 'Gruppe', 'options' => ['all' => 'Alle Gruppen'] + <id> => <path> in tree
  order, 'default' => 'all', 'required' => true]`. Constant `GROUP = 'group'`. The tree is read
  once per instance (cached like `$roles`).
- **The field is offered whenever module-contact has the class** (`class_exists(ContactGroup::class)`
  — module-contact is a composer `suggest`, an older one has no groups) — **also with an EMPTY
  tree**: `BlockSchemaValidator::normalize()` keeps only the keys of the schema, so a field that
  disappears with the last group would silently turn a draft for «Kunden» into «Alle Kontakte». A
  draft saved before this stage has no `group` key → its default «all».
- `recipients()`: a value other than `all` that is no group of the tree →
  `\RuntimeException('Die gewählte Gruppe gibt es nicht mehr — bitte eine andere wählen.')`, the
  role's path (`LiveList::failure()` — blocking in the send dialog and for a scheduled send).
  Otherwise the members are `contactIdsIn($tree->subtreeIds($id))`; a contact is a candidate only
  if it is a member AND (with a role) a holder — **AND**. Basis, address chain, values and R5
  unchanged.
- **Frozen send unaffected:** the list is frozen at the send click or the due time; a later group
  change touches no sending / sent newsletter. A scheduled newsletter takes the membership at its
  due time (as the role today) — one sentence in the help.
- Cost: unchanged without a group; with one, +2 queries. Docblock «Cost» updated.
- Help `NewsletterController/edit.help.tpl.php`: a section `data-help-key="p-group"`; the
  «Kontakte» paragraph names the group. `composer.json` `suggest` text names the group filter.

## 8. Stages

**Pointer (2026-12-08):** the stage-1 SCREENS and stage 3 are built as stage **K4** of
[`ui-patterns-bauplan.md`](ui-patterns-bauplan.md) «Stages after the walkthrough» (the «Gruppen»
section in the contact dialog's right column, the group filter on the new standard list — stage
3's fallback below is not built); stage 2 is **K8** there.

Every stage: the builder asks before each test run (CLAUDE.md — the owner decides what is tested)
and reports the manual check list for the deploy. No stage touches `packages/kernel/*`.

### Stage 1 — contact groups (module-contact, host in module-backend) — needs Q1; the screens need the board

- §4, §5 (without `contactIdsIn()`), §6.
- **Tests** (`tests/module-contact.php`, group `sales`, MariaDB): section A extended (the two
  tables through `z77-db`, `diff` «No changes»); new section **I — the group tree (offline)**:
  rows / path / subtree, the validator (required, 80, sibling uniqueness, same name under another
  parent ok, missing parent, cycle), `chosenGroups()`; new section **J — groups against the
  database**: create, rename, move (members and sub-groups follow, old siblings renumbered), delete
  refused with a sub-group, delete with members per Q1, `setGroups()` (add, remove, same set = no
  write, an unknown id dropped), `memberTotals()` with a contact in a group and its sub-group
  (once); E13h still green. Proposed run: the one harness while building, `sales` once before the
  commit — the owner decides.
- **Manual check list** (the screens have no controller harness — contact.md pending): a root and
  a sub-group, ⋮ › «Untergruppe anlegen», rename, move with members, the duplicate-name and cycle
  refusals, delete with a sub-group (refused) and with members; tick and untick groups on «add»
  and «edit», «Schliessen» discards; the dialog with a long tree has ONE scroll area for the form;
  the help sections; a fresh deploy shows Stammdaten › Kontakte › Kontaktgruppen.
- **Docs:** contact.md (file map, mental model, entity-token context, navigation entry, rules:
  writes through `ContactGroupService`, counts DISTINCT, the dialog's groups are not
  `ContactForm`'s; known issue: two saves of one contact at the same moment can hit the unique
  constraint — the generic error answers, a reload shows the truth; pending: no bulk assignment,
  no reorder; CONTACT-ERASURE-001 += the membership rows); tree.md (consumer built; `## pending`
  the extraction of D9); css-backend.md (action-cell row); module README; `npm run docs:check`.

### Stage 2 — newsletter «Gruppe» (module-newsletter + `contactIdsIn()` in module-contact)

**Status: built 2026-12-08** as ui-patterns K8 (not committed; no harness run — owed
`module-contact` J19, `module-newsletter` O2 / O12–O18). Two additions to §7, see K8's build notes in
[`ui-patterns-bauplan.md`](ui-patterns-bauplan.md): the deleted group is refused through
`ChecksParameters` (and `recipients()` throws the same sentence), and the window's select keeps the
stale value. Not tested: «absent without the class» (a class cannot be unloaded in the harness).

- §7; both packages committed together.
- **Tests:** module-contact J + `contactIdsIn()` (distinct, `[]` without a query);
  `tests/module-newsletter.php` section **O** extended (group `mail`): the field (path labels in
  tree order, default «all», present with an empty tree, absent without the class), a group
  includes its sub-groups, AND with a role, a deleted group → the message through
  `LiveList::failure()`, a draft without `group` → «all», query count, the summary line, the help
  section.
- **Docs:** newsletter.md (Sources: «Rolle» and «Gruppe», the AND, the deleted-group message),
  contact.md (`contactIdsIn()` and its caller), module README, ADR-062 addendum (one paragraph: a
  second parameter, additive, contract unchanged).

### Stage 3 — contact list filter «Gruppe» — Q2 = yes (owner 2026-12-07), built TOGETHER with the contact-list rebuild

The owner decided (2026-12-07) that the filter is built together with the rebuild of the contact
list into a standard list (columns, sorting, column search — the list today is one run-on line per
contact; see the UI audit `docs/temp/ui-audit-contact-2026-12-07.md` and the follow-up plan for the
rebuild). The filter then sits in that standard list like the filters of the other lists; the
toolbar details below are the fallback if the rebuild changes the toolbar — re-check them against
the rebuilt list before building.

- `listAction()` reads `group` (a group of the tree, else no filter) and passes
  `$tree->subtreeIds($group)` to `ContactRepository::search()` / `countMatching()` (optional
  `$groupIds`; the WHERE gains `id IN (SELECT contact_id FROM contact_group_member WHERE
  contact_group_id IN (…))`, bound parameters). The toolbar (`module-backend`
  `Contact/ContactController/list.hc2.tpl.php`) renders the shared tree picker (`Z77\Shared`
  `partials/treePicker` — backend-screen.md §3 «list filter over a long tree») before the search;
  the search form carries `group`. The count on a group row becomes a link to the filtered list.
  No hint text; one paragraph in `list.help`.
- Known limit to record: unticking the filtered group in a contact's dialog leaves the row in the
  list until the next load.
- Tests: J + `search()` / `countMatching()` with a group (incl. sub-groups, combined with `q`).
- Check at build: the width of the hc2 band with picker AND search; whether the picker is rendered
  inside the host's hc2 template or through `addPartials(…, 'hc2')` as the article list does.

**Estimate:** stage 1 ≈ 1½ days (+ ½ day if Q1 = no and an «inaktiv» switch is wanted), stage 2 ≈
½ day, stage 3 ≈ ½ day.

## 9. Check at build (not verified by running)

- `close-modal` followed by `refresh-region` in ONE answer: both handlers are independent in
  core.js, but no screen sends the pair yet (article sends `close-window` + `refresh-region`) —
  look at it in the browser once.
- The index names Doctrine generates for `contact_group_member` (whatever `diff` writes is kept).

## 10. Not in this plan

- **The rework of the roles section** in the contact dialog (the owner's critique 2026-12-07: text
  into the help, label beside the switch, one scroll body). Its own change — best done BEFORE or
  together with stage 1's dialog work, because both edit `edit.tpl.php`; stage 1 does not depend on
  it and does not make it worse.
- Assigning many contacts to a group at once — the first thing a user with hundreds of contacts
  will ask for; recorded as pending in contact.md.
- Groups as a column or badges in the contact list row; reordering sibling groups; an `active`
  switch; group permissions, dynamic groups, colours, icons; groups in debtor's «+ Kontakt» /
  creditor's adoption; an import of groups.
- `TreeService::flatten()` / `ancestors()` (D9 — tree.md pending).
