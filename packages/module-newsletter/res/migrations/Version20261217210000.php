<?php

declare(strict_types=1);

namespace Z77\Module\Newsletter\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * module-newsletter, two Arten and one list (ADR-063 decisions 11 and 13; marketing-record-bauplan.md
 * stage 6) — data only, DRAFTS and templates only:
 *
 *   - «Werbung an Kunden» (`customer`) becomes «Werbung mit Einwilligung» (`opt_in`);
 *   - the source «Kontakte» (`contacts`) becomes the marketing records (`subscribers`), its Rolle and Gruppe
 *     stay. A person excluded by hand stays out: the exclusion loses the reference `contact:<id>`, which the
 *     new list does not have; a second one of the same address goes.
 *
 * NOT touched: what is planned, going out or sent — a planned newsletter of `contacts` or `members` does not
 * start and shows as overdue, so planned newsletters are taken back before the deploy —, and a draft of
 * `members`: its source has no counterpart, the operator picks the list.
 *
 * While the release before still runs (`next` and `current` share the database) it reads such a draft as its list
 * «Abonnenten»: only people who said yes, but it ignores Rolle and Gruppe — send nothing until the new release
 * runs. Safe to run twice: nothing matches any more.
 */
final class Version20261217210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module-newsletter: drafts of «Werbung an Kunden» and of the source «Kontakte» take the two Arten and the one list (marketing record stage 6, 2026-12-17)';
    }

    public function up(Schema $schema): void
    {
        $draft = "n.state = 'draft' AND n.source_key = 'contacts'";
        $this->addSql("UPDATE newsletter SET basis = 'opt_in' WHERE basis = 'customer' AND state = 'draft'");
        $this->addSql("UPDATE IGNORE newsletter_exclusion e JOIN newsletter n ON n.id = e.newsletter_id SET e.reference = '' WHERE {$draft} AND e.reference LIKE 'contact:%'");
        $this->addSql("DELETE e FROM newsletter_exclusion e JOIN newsletter n ON n.id = e.newsletter_id WHERE {$draft} AND e.reference LIKE 'contact:%'");
        $this->addSql("UPDATE newsletter n SET n.source_key = 'subscribers' WHERE {$draft}");
    }

    /** Nothing to undo: which draft was which is not kept, and the release before reads the rows as they are. */
    public function down(Schema $schema): void
    {
    }
}
