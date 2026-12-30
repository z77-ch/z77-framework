<?php

namespace Z77\Module\Dms\Content;

use Z77\Core\Config\AuthRole;
use Z77\Core\DI;
use Z77\Module\Dms\Entities\Folder;
use Z77\Module\Dms\Services\Authz;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\ModuleDrive;
use Z77\Shared\Content\Blueprint;
use Z77\Shared\Content\ContentExtensions;
use Z77\Shared\Entities\Content;

/**
 * The folder of a content area (CONTENT-AREA-FOLDER-001, content-area-folder-bauplan §2, §3 f). The
 * ONE place that knows the rule:
 *
 *   - an area is one slot of one blueprint; its folder is `<content partition>/<page slug>/<slot key>`;
 *   - a content document WITHOUT a blueprint has one folder for all its blocks: `<content partition>/<slug>`
 *     (`$slot` null).
 *
 * The partition is the module key {@see ContentDocuments::MODULE_KEY}, remapped only through
 * `dmsConfig['moduleFolders']`. The folders are found by SLUG, never by name. Language, variant, block
 * type and field play no part.
 *
 * A name that is no folder slug is refused, never transformed: a transformation would be a second naming
 * rule beside the one of the type config. Every method that takes an area throws {@see AreaRefused} for
 * one that is not declared.
 */
final class ContentAreas
{
    /** The Drive's name of the partition when it is created here. */
    private const PARTITION_NAME = 'Inhalte';

    /** What a folder slug may be (`folderTypesConfig` speaks the same charset), with a length a path can carry. */
    private const FOLDER_NAME = '/^[a-z0-9][a-z0-9-]{0,63}\z/';

    private ?ContentExtensions $extensions = null;

    private function __construct(private DocumentService $documents)
    {
    }

    public static function create(): self
    {
        return new self(DocumentService::create());
    }

    /**
     * The folder of an area; the partition, the page's folder and the area's are created when missing.
     * The trusted system path, for a script or an importer: it asks for no person's right. A click goes
     * through {@see open()}.
     *
     * @throws AreaRefused
     */
    public function folder(string $slug, ?string $slot = null): Folder
    {
        $path = $this->path($slug, $slot);

        return $this->partition()->folderAt(...$path);
    }

    /**
     * Find-only: null while nobody has opened the picker there. What a save and a render ask.
     *
     * @throws AreaRefused
     */
    public function find(string $slug, ?string $slot = null): ?Folder
    {
        $path = $this->path($slug, $slot);

        return $this->documents->findModule(ContentDocuments::MODULE_KEY)?->findAt(...$path);
    }

    /**
     * The folder of an area for the person who asks for it (a click in the editor): an existing one is
     * handed out as it is — whether he may read it stays the caller's question — a missing one is made
     * only for a person who may `write` in the content partition. Null = there is none and he may make none.
     *
     * @throws AreaRefused
     */
    public function open(string $slug, ?string $slot = null): ?Folder
    {
        $path  = $this->path($slug, $slot);
        $drive = $this->partition();
        $there = $drive->findAt(...$path);
        if ($there !== null || !Authz::create()->allows('folder', (int) $drive->root()->getId(), 'write')) {
            return $there;
        }

        return $drive->folderAt(...$path);
    }

    /**
     * Why a folder keeps its name and its place: it is the folder of a declared page (`<slug>`) or of an
     * area of it (`<slug>/<slot key>`); else null. The German line the rename or move dialog shows.
     */
    public function claims(Folder $folder): ?string
    {
        $partition = $this->documents->findModule(ContentDocuments::MODULE_KEY)?->root()->getId();
        if ($partition === null || $folder->getParentId() === null) {
            return null;
        }
        if ($folder->getParentId() === $partition) {
            return $this->extensions()->blueprint($folder->getSlug()) === null ? null
                : "Dieser Ordner gehört zur Seite «{$folder->getSlug()}». Sein Name und sein Platz sind fest.";
        }
        $page = DI::getUnifiedEntityManager()->getRepository(Folder::class)->find($folder->getParentId());
        if (!$page instanceof Folder || $page->getParentId() !== $partition) {
            return null;
        }
        $slot = $this->extensions()->blueprint($page->getSlug())?->slot($folder->getSlug());

        return $slot === null ? null
            : "Dieser Ordner gehört zum Bereich «{$slot['label']}» der Seite «{$page->getSlug()}». Sein Name und sein Platz sind fest.";
    }

    /**
     * The content partition, created when missing. One this call CREATES is made public, editors may
     * `write` and admins `manage` in it (owner decision 2026-11-11; role ACEs match by exact name, so
     * each role is granted on its own). An existing or remapped one stays as people have set it.
     */
    public function partition(): ModuleDrive
    {
        $drive = $this->documents->forModule(ContentDocuments::MODULE_KEY, self::PARTITION_NAME);
        if ($drive->created()) {
            $drive->ensurePublic();
            $drive->grantRole(AuthRole::EDITOR, 'write');
            $drive->grantRole(AuthRole::ADMIN, 'manage');
        }

        return $drive;
    }

    /** Whether a page slug or a slot key can name a folder. */
    public static function isFolderName(string $name): bool
    {
        return preg_match(self::FOLDER_NAME, $name) === 1;
    }

    /**
     * The checked slug path of an area below the content partition.
     *
     * @return list<string>
     * @throws AreaRefused
     */
    private function path(string $slug, ?string $slot): array
    {
        if (!self::isFolderName($slug)) {
            throw new AreaRefused('Der Seitenname ' . self::quote($slug) . ' kann kein Ordner sein (erlaubt: a–z, 0–9 und -).');
        }
        $blueprint = $this->extensions()->blueprint($slug);
        if ($blueprint === null) {
            if ($slot !== null) {
                throw new AreaRefused('Die Seite ' . self::quote($slug) . ' hat keine festen Bereiche.');
            }
            if (DI::getUnifiedEntityManager()->getRepository(Content::class)->findBy(['slug' => $slug]) === []) {
                throw new AreaRefused('Den Inhalt ' . self::quote($slug) . ' gibt es nicht.');
            }

            return [$slug];
        }

        return [$slug, $this->slot($blueprint, $slot)];
    }

    /** @throws AreaRefused */
    private function slot(Blueprint $blueprint, ?string $slot): string
    {
        if ($slot === null) {
            throw new AreaRefused('Die Seite ' . self::quote($blueprint->slug()) . ' hat feste Bereiche; es fehlt, welcher gemeint ist.');
        }
        if (!self::isFolderName($slot)) {
            throw new AreaRefused('Der Bereich ' . self::quote($slot) . ' der Seite ' . self::quote($blueprint->slug()) . ' kann kein Ordner sein (erlaubt: a–z, 0–9 und -).');
        }
        if ($blueprint->slot($slot) === null) {
            throw new AreaRefused('Die Seite ' . self::quote($blueprint->slug()) . ' hat keinen Bereich ' . self::quote($slot) . '.');
        }

        return $slot;
    }

    private function extensions(): ContentExtensions
    {
        return $this->extensions ??= ContentExtensions::assemble();
    }

    /** A name for a message; it may come from a request, so only a short printable part of it. */
    private static function quote(string $name): string
    {
        return '«' . preg_replace('/[^\x20-\x7E]/', '?', substr($name, 0, 64)) . '»';
    }
}
