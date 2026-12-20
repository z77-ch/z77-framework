<?php

namespace Z77\Module\Newsletter\Block\Builtin;

use Z77\Module\Newsletter\Block\DescribesBlock;
use Z77\Module\Newsletter\Block\MailRenderContext;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Shared\Content\BlockSchemaValidator;

/**
 * «Spalten» — two columns side by side, each an optional photo, a heading and a text, optionally
 * linked (recipient link or address). One list field `columns` of exactly two object rows: the
 * block editor renders it like any object list (the `document` picker inside the row), and
 * {@see \Z77\Module\Newsletter\Mail\ContentCheck} walks it like any list (placeholders, addresses,
 * pictures).
 *
 * The {@see ImageTextBlock} technique: one table row, two fixed cells of 258 px (536 − 20 px gap)
 * with `valign="top"`, inline styles, the photo `width:100%`. The columns stay side by side in every
 * client and get narrower on a phone — they do NOT stack: stacking needs a `<style>` media query
 * (the layout has none, Gmail apps drop it in part) or the fluid-hybrid technique with Outlook
 * conditional comments (ADR-062 addendum 2026-12-06). For the same reason two columns only (three
 * would be ≈ 65 px each on a phone); `max` 3 is a one-line change after a look at real clients.
 *
 * The TARGET of a column links its photo; a column without a photo links its heading (one link per
 * column, so the text half carries exactly as many addresses — `URI_COUNT_ODD`). A target with
 * neither is a problem, not a silently dropped link.
 */
final class ColumnsBlock extends BuiltinBlock implements DescribesBlock
{
    private const GAP = 20;

    /** One column: (536 − 20) / 2. */
    private const CELL = 258;

    private const COUNT = 2;

    public function type(): string { return 'columns'; }

    public function label(): string { return 'Spalten'; }

    public function description(): string { return 'Zwei Spalten nebeneinander, je mit Bild, Überschrift und Text.'; }

    public function schema(): array
    {
        return [
            ['key' => 'columns', 'kind' => 'list', 'label' => 'Spalten', 'min' => self::COUNT, 'max' => self::COUNT, 'item' => [
                ['key' => 'document', 'kind' => 'document', 'label' => 'Bild (optional)', 'accept' => 'image'],
                ['key' => 'alt', 'kind' => 'text', 'label' => 'Bildbeschreibung (Alternativtext)', 'maxLength' => 200],
                ['key' => 'heading', 'kind' => 'text', 'label' => 'Überschrift', 'maxLength' => 200],
                ['key' => 'text', 'kind' => 'textarea', 'label' => 'Text', 'maxLength' => 2000, 'inline' => ['bold', 'italic', 'link', 'break']],
                self::linkField(),
                self::urlField(),
            ]],
        ];
    }

    public function render(array $data, MailRenderContext $context): string
    {
        $cells = [];
        foreach (self::columns($data) as $column) {
            $cells[] = '<td width="' . self::CELL . '" valign="top" style="width:' . self::CELL . 'px;' . self::FONT
                . 'font-size:15px;line-height:1.55;color:' . $context->brand('text') . ';">' . $this->cell($column, $context) . '</td>';
        }
        $gapCell = '<td width="' . self::GAP . '" style="width:' . self::GAP . 'px;font-size:0;line-height:0;">&nbsp;</td>';

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>' . implode($gapCell, $cells) . '</tr></table>';
    }

    public function renderText(array $data, MailRenderContext $context): ?string
    {
        $parts = [];
        foreach (self::columns($data) as $column) {
            $target  = $this->target($column, $context);
            $heading = self::str($column, 'heading');
            $linked  = $target !== null && !self::hasImage($column) && $heading !== '';
            array_push($parts,
                $linked ? $heading . ' (' . $target . ')' : $heading,
                $context->plainText(self::str($column, 'text')),
                $target !== null && self::hasImage($column) ? self::str($column, 'alt') . ' (' . $target . ')' : '',
            );
        }

        return implode("\n\n", array_filter($parts, static fn(string $p): bool => $p !== ''));
    }

    public function problems(array $data, NewsletterView $newsletter): array
    {
        $problems = [];
        foreach (self::columns($data) as $i => $column) {
            $where = 'Spalte ' . ($i + 1) . ': ';
            if (self::hasImage($column) && self::str($column, 'alt') === '') {
                $problems[] = $where . 'Das Bild braucht eine Bildbeschreibung (Alternativtext).';
            }
            $target = self::targetProblems($column, false);
            foreach ($target as $problem) {
                $problems[] = $where . $problem;
            }
            if ($target === [] && (self::str($column, 'link') !== '' || self::str($column, 'url') !== '')
                && !self::hasImage($column) && self::str($column, 'heading') === '') {
                $problems[] = $where . 'Ein Link braucht ein Bild oder eine Überschrift.';
            }
        }

        return $problems;
    }

    /** One column's content: the photo (linked), the heading (linked when there is no photo), the text. */
    private function cell(array $column, MailRenderContext $context): string
    {
        $target = $this->target($column, $context);
        $html   = '';
        if (self::hasImage($column)) {
            [$image, $width, $height] = $this->photo($column, $context, self::CELL);
            $img  = self::img($image, $width, $height, self::str($column, 'alt'));
            $html = $target !== null ? '<a href="' . self::e($target) . '" style="text-decoration:none;">' . $img . '</a>' : $img;
        }
        $heading = self::str($column, 'heading');
        if ($heading !== '') {
            $title = self::e($heading);
            if ($target !== null && !self::hasImage($column)) {
                $title = '<a href="' . self::e($target) . '" style="color:' . $context->brand('primary') . ';text-decoration:none;">' . $title . '</a>';
            }
            $html .= '<p style="margin:' . ($html !== '' ? '12px' : '0') . ' 0 6px;font-weight:bold;font-size:17px;line-height:1.3;">' . $title . '</p>';
        }
        $text = self::str($column, 'text');
        if ($text !== '') {
            $html .= '<p style="margin:' . ($html !== '' && $heading === '' ? '12px' : '0') . ' 0 0;">' . $context->text($text) . '</p>';
        }

        return $html;
    }

    /**
     * Exactly the two columns, in order — a missing one is empty (the schema refuses fewer than two
     * before a send; a cell stays so the layout keeps its widths), a third is never drawn.
     *
     * @return list<array<string, mixed>>
     */
    private static function columns(array $data): array
    {
        $rows    = is_array($data['columns'] ?? null) ? array_values($data['columns']) : [];
        $columns = [];
        for ($i = 0; $i < self::COUNT; $i++) {
            $columns[] = is_array($rows[$i] ?? null) ? $rows[$i] : [];
        }

        return $columns;
    }

    private static function hasImage(array $column): bool
    {
        return BlockSchemaValidator::documentId($column['document'] ?? null) !== null;
    }
}
