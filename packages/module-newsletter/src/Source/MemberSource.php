<?php

namespace Z77\Module\Newsletter\Source;

use Z77\Core\DI;
use Z77\Module\Member\Services\MemberAccounts;
use Z77\Shared\Mail\LetterSalutation;

/**
 * The built-in source `members` («Members», newsletter-sources-bauplan.md stage 4): every ACTIVE
 * account of module-member — optional ({@see OptionalSource}: skipped when module-member is not
 * installed and registered; this file loads without it).
 *
 *   - **Who:** the accounts in state `active` (`MemberAccounts::all()`, one read of the file
 *     store), in the store's order. `registered` / `confirmed` never. No parameters in v1: module-
 *     member has no «area», its `roles` are access roles and `origin` is a registration slug — a
 *     filter is added when a project asks for one.
 *   - **Basis:** `none` for every account (owner Q3) — a member has no consent record and no
 *     customer relationship here. With an advertising Art everyone is excluded «keine
 *     Einwilligung» (the accept rule, no special case); a members newsletter is a «Mitteilung».
 *     The config switch `memberSource.basis` is deferred (§8.3 question 2).
 *   - **Values:** `{name}` = first + last name; language = the account's, else '' (the
 *     installation's default); `{vorname}` = the first name; `{briefanrede}` = the greeting of the
 *     language alone (`LetterSalutation`) — an account has no salutation. Reference `member:<id>`.
 *
 * A project's suspension of a membership (ADR-038) is the project's data and NOT known here — a
 * project that must leave paused members out registers its own source.
 *
 * `kind()` = service: a new draft starts as «Mitteilung (keine Werbung)», the only Art this source
 * can serve.
 */
final class MemberSource implements RecipientSource, OptionalSource
{
    public const KEY = 'members';

    public static function available(): bool
    {
        return class_exists(MemberAccounts::class) && DI::getModuleManager()->getModuleConfig('member') !== null;
    }

    public function label(): string
    {
        return 'Members';
    }

    public function kind(): string
    {
        return self::SERVICE;
    }

    public function parameters(): array
    {
        return [];
    }

    public function placeholders(): array
    {
        return [
            'vorname'     => 'Vorname des Member-Kontos',
            'briefanrede' => '«Guten Tag» in der Sprache des Kontos (ein Konto hat keine Anrede)',
        ];
    }

    /** @return iterable<RecipientCandidate> */
    public function recipients(array $parameters): iterable
    {
        $accounts = new MemberAccounts(DI::getUnifiedEntityManager());
        foreach ($accounts->all() as $account) {
            if (!$account->isActive()) {
                continue;
            }
            $firstName = trim((string) $account->getFirstName());
            $language  = (string) $account->getLanguage();

            yield new RecipientCandidate(
                email: $account->getEmail(),
                name: trim($firstName . ' ' . trim((string) $account->getLastName())),
                language: $language,
                reference: 'member:' . $account->getId(),
                values: [
                    'vorname'     => $firstName,
                    'briefanrede' => LetterSalutation::resolve('', '', '', '', $language),
                ],
                basis: RecipientCandidate::BASIS_NONE,
            );
        }
    }
}
