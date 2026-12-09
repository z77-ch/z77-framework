<?php

namespace Z77\Module\Contact\Validators;

use Z77\Module\Contact\Entities\ContactGroup;
use Z77\Module\Contact\Services\ContactGroupDraft;
use Z77\Module\Contact\Services\ContactGroupTree;
use Z77\Persistence\Validation\EntityValidator;

/**
 * The rules of ONE contact-group save, over the {@see ContactGroupDraft} — before anything
 * managed is touched (ADR-039 decision 9). Pure: the tree is a {@see ContactGroupTree} (all
 * groups, read once), so the harness checks every rule offline (`tests/module-contact.php` I):
 *
 *   - name required, at most 80, unique among its SIBLINGS, case-insensitive (the same name
 *     under another parent is fine — «Deutsch» may exist under «Schweiz» and «Deutschland»);
 *   - parent: 0 = a root, else a group that exists and is neither the group itself nor below it
 *     (a move into its own subtree would cut the branch off the tree);
 *   - «Kürzel» (owner 2026-12-09): optional ('' = none), at most {@see ContactGroup::CODE_LENGTH}
 *     characters, unique across ALL groups, case-insensitive (the unique index compares the same
 *     way under `utf8mb4_unicode_ci`). The draft has trimmed it already.
 */
class ContactGroupValidator extends EntityValidator
{
    /** @param ContactGroup|null $existing the group being edited (null = new) */
    public function __construct(
        private readonly ContactGroupDraft $draft,
        private readonly ContactGroupTree $tree,
        private readonly ?ContactGroup $existing = null,
    ) {
        parent::__construct($draft);
    }

    public function validateName(string $name): void
    {
        $this->validate('name', 'Name', $name)->notEmpty()->maxLength(ContactGroup::NAME_LENGTH);
        if ($this->hasFieldError('name')) {
            return;
        }
        $own = $this->existing?->getId();
        foreach ($this->tree->rows() as $row) {
            $group = $row['group'];
            if ($group->getId() !== $own && (int) $group->getParentId() === $this->draft->parentId
                && mb_strtolower($group->getName()) === mb_strtolower($name)) {
                $this->addFieldError('name', 'Eine Gruppe «' . $group->getName() . '» gibt es auf dieser Ebene schon.');
                return;
            }
        }
    }

    public function validateCode(string $code): void
    {
        if ($code === '') {
            return;
        }
        $this->validate('code', 'Kürzel', $code)->maxLength(ContactGroup::CODE_LENGTH);
        if ($this->hasFieldError('code')) {
            return;
        }
        $own = $this->existing?->getId();
        foreach ($this->tree->rows() as $row) {
            $group = $row['group'];
            if ($group->getId() !== $own && $group->getCode() !== null && mb_strtolower($group->getCode()) === mb_strtolower($code)) {
                $this->addFieldError('code', 'Das Kürzel «' . $group->getCode() . '» hat schon die Gruppe «' . $this->tree->path((int) $group->getId()) . '».');
                return;
            }
        }
    }

    public function validateParentId(int $parentId): void
    {
        if ($parentId === 0) {
            return;
        }
        if ($this->tree->find($parentId) === null) {
            $this->addFieldError('parent_id', 'Die übergeordnete Gruppe gibt es nicht mehr — bitte neu wählen.');
            return;
        }
        $own = $this->existing?->getId();
        if ($own !== null && in_array($parentId, $this->tree->subtreeIds($own), true)) {
            $this->addFieldError('parent_id', 'Eine Gruppe kann nicht unter sich selbst oder eine ihrer Untergruppen gehängt werden.');
        }
    }
}
