<?php
namespace Z77\Module\Newsletter\Ui\Subscribers;

/**
 * «Übernehmen» found another result than the preview the button named — the addresses were edited
 * after «Prüfen», or the list changed meanwhile (someone added or blocked an address). Nothing was
 * written; the dialog shows the new preview, and the next click takes exactly that.
 */
final class ImportChanged extends \RuntimeException
{
    public function __construct(public readonly ImportPreview $preview)
    {
        parent::__construct('The import changed since its preview — nothing was written.');
    }
}
