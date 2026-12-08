<?php

namespace Z77\Module\Contact\Services;

use Z77\Module\Contact\Entities\AddressType;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Libraries\Convention\Naming;

/**
 * The write side of the address-type master data — the rules that hold no
 * matter which screen or script writes (ADR-043 decision 19):
 *
 *   - a type is never deleted, only deactivated: there is no method for it;
 *   - the `code` of an existing row is immutable — `contact_address` rows
 *     carry it;
 *   - a NEW type without a code gets one made from its label
 *     ({@see codeFor()}, ui-patterns-bauplan K7 / Q5, owner 2026-12-08) — the
 *     screen asks for no code.
 *
 * Field validation is {@see \Z77\Module\Contact\Validators\AddressTypeValidator}'s.
 */
final class AddressTypeMasterData
{
    /** The longest code the validator takes (`[a-z][a-z0-9-]{1,15}`). */
    public const CODE_MAX = 16;

    /** Put before a label whose slug does not start with a letter, and the whole code of a label without one. */
    public const CODE_PREFIX = 'typ';

    public function __construct(private readonly UnifiedEntityManager $em) {}

    /**
     * @throws AddressTypeCodeChangedException the code of an existing row differs from what is stored
     */
    public function save(AddressType $type): void
    {
        if ($type->getId() !== null) {
            $stored = $this->em->getRepository(AddressType::class)->find($type->getId());
            if ($stored !== null && $stored->getCode() !== $type->getCode()) {
                throw new AddressTypeCodeChangedException($stored->getCode(), $type->getCode());
            }
        }
        $this->assignCode($type);

        $this->em->persist($type);
        $this->em->flush();
    }

    public function setActive(AddressType $type, bool $active): void
    {
        $type->setActive($active);
        $this->save($type);
    }

    /**
     * A NEW type without a code gets {@see codeFor()} of its label; a stored type or one that
     * already carries a code (a seed, a script) is left alone — an existing code never changes.
     * Call it BEFORE validating, so the validator sees the code that will be stored.
     */
    public function assignCode(AddressType $type): void
    {
        if ($type->getId() === null && $type->getCode() === '') {
            $type->setCode($this->codeFor($type->getLabel()));
        }
    }

    /**
     * The code a new type with this label gets — always one the validator takes, never one in use:
     *
     *   1. the label through the code normalization ({@see AddressType::normalizeCode()}, lower
     *      case — so «UBS» stays `ubs`, not one hyphen per capital) and {@see Naming::toSlug()}
     *      (umlauts transliterated, every other run of non-letters one hyphen):
     *      «Lager Ost» → `lager-ost`, «Büro» → `buero`;
     *   2. a slug that does not start with a letter or is shorter than two characters gets
     *      `typ-` before it («2. Lager» → `typ-2-lager`); a label without a letter or digit
     *      becomes `typ`;
     *   3. cut to {@see CODE_MAX} characters (a trailing hyphen dropped);
     *   4. taken by another type (active or not) → `-2`, `-3` … at the end, the base cut so the
     *      whole stays within {@see CODE_MAX} («Lager Ost» again → `lager-ost-2`).
     */
    public function codeFor(string $label): string
    {
        $base = Naming::toSlug(AddressType::normalizeCode($label));
        if (!preg_match('/^[a-z][a-z0-9-]+$/', $base)) {
            $base = $base === '' ? self::CODE_PREFIX : self::CODE_PREFIX . '-' . $base;
        }

        $taken = [];
        foreach ($this->em->getRepository(AddressType::class)->findAll() as $other) {
            $taken[AddressType::normalizeCode($other->getCode())] = true;
        }

        for ($n = 1; ; $n++) {
            $suffix = $n === 1 ? '' : '-' . $n;
            $code   = rtrim(substr($base, 0, self::CODE_MAX - strlen($suffix)), '-') . $suffix;
            if (!isset($taken[$code])) {
                return $code;
            }
        }
    }
}
