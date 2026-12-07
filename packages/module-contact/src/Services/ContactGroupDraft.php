<?php

namespace Z77\Module\Contact\Services;

/**
 * What ONE save of a contact group says — plain data, no request, so the group dialog, an import
 * or a script hand the same thing to {@see ContactGroupService}:
 *
 *   - `name`     the group's name
 *   - `parentId` the group it hangs under, 0 = a root
 *
 * `mapToArray()` gives the validator its keys (the `EntityValidator` convention, snake_case).
 */
final class ContactGroupDraft
{
    public function __construct(
        public readonly string $name = '',
        public readonly int $parentId = 0,
    ) {}

    /**
     * From a form body (snake_case keys, as the group dialog posts them), trimmed; a missing key
     * is '' / 0, a parent that is no number is 0 (a root).
     *
     * @param array<string, mixed> $body
     */
    public static function fromArray(array $body): self
    {
        $text = static fn(string $key): string => trim((string) (is_scalar($body[$key] ?? null) ? $body[$key] : ''));

        return new self(
            name:     $text('name'),
            parentId: ctype_digit($text('parent_id')) ? (int) $text('parent_id') : 0,
        );
    }

    /** @return array<string, string|int> the validator's keys */
    public function mapToArray(): array
    {
        return [
            'name'      => $this->name,
            'parent_id' => $this->parentId,
        ];
    }
}
