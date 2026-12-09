<?php

namespace Z77\Module\Contact\Services;

/**
 * A contact that documents reference is not deleted (owner decision 2026-12-09): the reasons come
 * from the modules that hold the documents ({@see \Z77\Module\Contact\Usage\ContactUsages}) —
 * «Hat Rechnungen», «Hat Aufträge». It stays; it can be deactivated.
 */
final class ContactInUseException extends ContactException
{
    /** @param list<string> $reasons the German reasons, in registration order */
    public function __construct(
        public readonly string $name,
        public readonly array $reasons,
        ?\Throwable $previous = null,
    ) {
        parent::__construct("Contact «{$name}» is referenced by documents (" . implode(', ', $reasons) . ') — deactivate it instead', 0, $previous);
    }

    /** The German refusal the screen shows. */
    public function sentence(): string
    {
        return self::refusal($this->name, $this->reasons);
    }

    /**
     * «Kontakt «Muster AG» kann nicht gelöscht werden — Hat Rechnungen, Hat Aufträge. Mit dem Schalter
     * «Aktiv» in der Liste deaktivieren.» — one sentence for the question and the refused POST.
     *
     * @param list<string> $reasons
     */
    public static function refusal(string $name, array $reasons): string
    {
        return 'Kontakt «' . $name . '» kann nicht gelöscht werden — ' . implode(', ', $reasons)
            . '. Mit dem Schalter «Aktiv» in der Liste deaktivieren.';
    }
}
