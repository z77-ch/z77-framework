<?php

namespace Z77\Module\Contact\Services;

/**
 * What ONE save of a contact group says — plain data, no request, so the group dialog, an import
 * or a script hand the same thing to {@see ContactGroupService}:
 *
 *   - `name`     the group's name
 *   - `parentId` the group it hangs under, 0 = a root
 *   - `code`     the «Kürzel» (owner 2026-12-09), trimmed; null = none (an empty field)
 *
 * `mapToArray()` gives the validator its keys (the `EntityValidator` convention, snake_case).
 */
final class ContactGroupDraft
{
    /** The «Kürzel», trimmed — never '' (the unique index would let only ONE group have «none»). */
    public readonly ?string $code;

    /** $code is normalised here, not only in {@see fromArray()}: an import or a script hands it raw. */
    public function __construct(
        public readonly string $name = '',
        public readonly int $parentId = 0,
        ?string $code = null,
    ) {
        $code       = $code !== null ? trim($code) : null;
        $this->code = $code === '' ? null : $code;
    }

    /**
     * From a form body (snake_case keys, as the group dialog posts them), trimmed; a missing key
     * is '' / 0, a parent that is no number is 0 (a root), an empty «Kürzel» null (none).
     *
     * @param array<string, mixed> $body
     */
    public static function fromArray(array $body): self
    {
        $text = static fn(string $key): string => trim((string) (is_scalar($body[$key] ?? null) ? $body[$key] : ''));

        return new self(
            name:     $text('name'),
            parentId: ctype_digit($text('parent_id')) ? (int) $text('parent_id') : 0,
            code:     $text('code'),
        );
    }

    /** @return array<string, string|int> the validator's keys (no «Kürzel» = '') */
    public function mapToArray(): array
    {
        return [
            'name'      => $this->name,
            'parent_id' => $this->parentId,
            'code'      => $this->code ?? '',
        ];
    }
}
