<?php

namespace Z77\Module\Financial\Services;

/**
 * An account a module needs firmly was about to be switched off (owner decision 2026-12-09,
 * «Weg 2»): its configuration points at it and its next generated posting would be refused. The
 * modules name such accounts through `requiredAccounts` (`Ledger\RequiredAccounts`). The message
 * is German and user-facing — the screen shows it as it is.
 */
final class AccountActiveLockedException extends FinancialException
{
    /** @param string $label the module(s) needing the account, joined with {@see AccountService::LOCK_LABEL_SEPARATOR} */
    public function __construct(public readonly string $number, public readonly string $label)
    {
        parent::__construct('Das Konto ' . $number . ' wird von «' . $label . '» gebraucht — es kann nicht ausgeschaltet werden.');
    }
}
