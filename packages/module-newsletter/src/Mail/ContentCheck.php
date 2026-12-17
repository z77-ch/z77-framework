<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Module\Newsletter\Source\RecipientSources;
use Z77\Shared\Content\BlockSchemaValidator;
use Z77\Shared\Mail\Placeholders;

/**
 * The content check of a newsletter before it is sent (ADR-062 decision 5, acceptance criterion 9)
 * — what the send dialog (stage 5) shows. Reads the stored blocks through their schemas, never
 * renders a recipient.
 *
 * BLOCKING problems (German, naming the block «Block 2 (Text): …»):
 *   - the subject is empty; there is no block; `CANONICAL_BASE_URL` is empty; the source is unknown;
 *   - a block of a type no module provides; a field the schema refuses (`BlockSchemaValidator`);
 *     what the block's own `problems()` says;
 *   - an UNKNOWN placeholder — a `{name}` in the subject, the preheader or a text field of a block
 *     that is neither `{name}` nor declared by the source;
 *   - a placeholder in an ADDRESS — a `url` field, or the target of a `[label](…)` link in a text;
 *   - a picked photo that cannot be a mail image (the image source's refusal).
 *
 * WARNINGS: a known placeholder the text uses whose value is empty for n of the included
 * candidates — «Platzhalter {vorname} ist bei 3 Empfängern leer.» (`{name}` counts the candidates
 * without a name).
 *
 * @internal
 */
final class ContentCheck
{
    /** Blocking: the subject is empty (the send check; the test mail refuses with it too). */
    public const NO_SUBJECT = 'Der Betreff fehlt.';

    /** Blocking: there is no block (the send check; the test mail refuses with it too). */
    public const NO_CONTENT = 'Der Newsletter hat noch keinen Inhalt.';

    /** A `[label](target)` link of an inline text — its target must not hold a placeholder. */
    private const LINK_TARGET = '/\[[^\]\r\n]+\]\(([^)\s]+)\)/';

    public function __construct(private MailEnvironment $environment)
    {
    }

    /**
     * @param list<RecipientCandidate> $candidates the live list (for the empty-value warnings)
     * @param list<string>             $knownNames `{name}` + the source's declared placeholders
     */
    public function check(Newsletter $newsletter, array $candidates, array $knownNames): CheckResult
    {
        $problems = [];
        $used     = [];
        $known    = array_fill_keys($knownNames, true);

        if (trim($newsletter->getSubject()) === '') {
            $problems[] = self::NO_SUBJECT;
        }
        if ($this->environment->baseUrl === '') {
            $problems[] = 'CANONICAL_BASE_URL ist leer — Links und Bilder im Newsletter würden ins Leere zeigen.';
        }
        if (!$this->environment->sources->has($newsletter->getSourceKey())) {
            $problems[] = RecipientSources::unknown($newsletter->getSourceKey());
        }
        foreach (['Betreff' => $newsletter->getSubject(), 'Kurztext neben dem Betreff' => $newsletter->getPreheader()] as $where => $text) {
            $this->names($text, $where, $known, $used, $problems);
        }

        $blocks = $newsletter->getBlocks();
        if ($blocks === []) {
            $problems[] = self::NO_CONTENT;
        }
        foreach ($blocks as $index => $block) {
            [$type, $data] = NewsletterRenderer::split($block);
            if (!$this->environment->blocks->has($type)) {
                $problems[] = 'Block ' . ($index + 1) . ": unbekannter Blocktyp «{$type}».";
                continue;
            }
            $renderer = $this->environment->blocks->get($type);
            $where    = 'Block ' . ($index + 1) . ' (' . $renderer->label() . ')';
            $schema   = $renderer->schema();
            foreach ((new BlockSchemaValidator())->errors($data, $schema, $where) as $error) {
                $problems[] = $error;
            }
            foreach ($renderer->problems($data, $newsletter->view()) as $problem) {
                $problems[] = $where . ': ' . $problem;
            }
            $this->fields($schema, $data, $where, $known, $used, $problems);
        }

        return new CheckResult(array_values(array_unique($problems)), $this->warnings(array_keys($used), $candidates));
    }

    /**
     * Walks a block's fields by their schema: free text is searched for placeholders, an address
     * must hold none, a picked photo is asked whether it can be a mail image.
     *
     * @param array<string, true> $known
     * @param array<string, true> $used
     * @param list<string>        $problems
     */
    private function fields(array $schema, array $data, string $where, array $known, array &$used, array &$problems): void
    {
        foreach ($schema as $field) {
            $key   = (string) ($field['key'] ?? '');
            $kind  = (string) ($field['kind'] ?? 'text');
            $label = (string) ($field['label'] ?? $key);
            $value = $data[$key] ?? null;
            if ($key === '' || $value === null) {
                continue;
            }
            if ($kind === 'url') {
                $this->address((string) (is_scalar($value) ? $value : ''), "{$where}: «{$label}»", $problems);
            } elseif ($kind === 'text' || $kind === 'textarea') {
                $text = is_scalar($value) ? (string) $value : '';
                // A link target is an address: checked below, not counted as a placeholder of the text.
                $this->names((string) preg_replace('/(\[[^\]\r\n]+\])\([^)\s]+\)/', '$1', $text),"{$where}: «{$label}»", $known, $used, $problems);
                preg_match_all(self::LINK_TARGET, $text, $links);
                foreach ($links[1] as $target) {
                    $this->address($target, "{$where}: «{$label}», Link", $problems);
                }
            } elseif ($kind === 'document') {
                $id = BlockSchemaValidator::documentId($value);
                if ($id !== null && ($refusal = $this->environment->images->refusal($id)) !== null) {
                    $problems[] = "{$where}: {$refusal}";
                }
            } elseif ($kind === 'list' && is_array($value)) {
                $item = $field['item'] ?? 'text';
                foreach (array_values($value) as $i => $row) {
                    $rowWhere = "{$where}: «{$label}» Eintrag " . ($i + 1);
                    if (is_array($item) && is_array($row)) {
                        $this->fields($item, $row, $rowWhere, $known, $used, $problems);
                    } elseif (is_string($item) && is_scalar($row)) {
                        $this->fields([['key' => 'v', 'kind' => $item, 'label' => $label]], ['v' => $row], "{$where} Eintrag " . ($i + 1), $known, $used, $problems);
                    }
                }
            }
        }
    }

    /**
     * @param array<string, true> $known
     * @param array<string, true> $used
     * @param list<string>        $problems
     */
    private function names(string $text, string $where, array $known, array &$used, array &$problems): void
    {
        // Case counts: the replacement is exact, so `{Vorname}` is not `{vorname}` — unknown.
        foreach (Placeholders::names($text) as $name) {
            if (isset($known[$name])) {
                $used[$name] = true;
            } else {
                $problems[] = "{$where}: unbekannter Platzhalter {{$name}}.";
            }
        }
    }

    /** @param list<string> $problems */
    private function address(string $url, string $where, array &$problems): void
    {
        if (Placeholders::names($url) !== []) {
            $problems[] = "{$where}: eine Adresse darf keinen Platzhalter enthalten («" . trim($url) . '»).';
        }
    }

    /**
     * @param list<string>             $names the known placeholders the text uses
     * @param list<RecipientCandidate> $candidates
     * @return list<string>
     */
    private function warnings(array $names, array $candidates): array
    {
        $included = array_filter($candidates, static fn(RecipientCandidate $c): bool => $c->excludedReason === null);
        $warnings = [];
        foreach ($names as $name) {
            $empty = count(array_filter($included, static fn(RecipientCandidate $c): bool => trim(
                $name === NewsletterRenderer::NAME_PLACEHOLDER ? $c->name : (string) ($c->values[$name] ?? '')
            ) === ''));
            if ($empty > 0) {
                $warnings[] = "Platzhalter {{$name}} ist bei {$empty} " . ($empty === 1 ? 'Empfänger' : 'Empfängern') . ' leer.';
            }
        }

        return $warnings;
    }
}
