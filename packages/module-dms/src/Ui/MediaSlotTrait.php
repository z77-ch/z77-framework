<?php
namespace Z77\Module\Dms\Ui;

use Z77\Core\DI,
    Z77\Core\Exception\NotFoundException,
    Z77\Core\Http\RequestMode,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\RedirectResponse,
    Z77\Core\Http\WindowOrigin,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Attributes\HttpMethod,
    Z77\Shared\Listing\Column,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Listing\Parsers,
    Z77\Module\Dms\Content\AreaRefused,
    Z77\Module\Dms\Content\ContentAreas,
    Z77\Module\Dms\Entities\Document,
    Z77\Module\Dms\Entities\Folder,
    Z77\Module\Dms\Images\ComputationBusy,
    Z77\Module\Dms\Services\Authz,
    Z77\Module\Dms\Services\ChunkedUploadService,
    Z77\Module\Dms\Services\ImageAdjustRefused,
    Z77\Module\Dms\Services\ImageAdjustService,
    Z77\Module\Dms\Services\UploadService,
    Z77\Module\Dms\Types\FolderRules,
    Z77\Module\Dms\Types\FolderTypeList
;

/**
 * The media picker bound to ONE folder (DMS-FOLDER-KEY-001, folder-key-bauplan §4) — the half of
 * {@see MediaPickerTrait} a field with a `slot` or an `area` opens. The host names the folder of its
 * element, or the area of the content whose folder the server finds ({@see pickAreaAction()}); the
 * folder's list says what fits, a folder without one is plain storage; `accept` narrows either. The
 * window has no tree and offers no other target: the request names no type, and the folder it names is
 * judged again every time ({@see pickSlotFolder()}).
 *
 * Two tabs, each a load of the same window:
 *   - «In diesem Ordner» — the folder's elements (a click chooses, as in the picker without a slot)
 *     and the upload into it, films through {@see MediaVideoTrait};
 *   - «Aus dem Drive» (`view=drive`) — the pictures of the whole readable Drive that fit
 *     ({@see MediaSources}), as tiles with an enlargement; only its «Übernehmen» takes one.
 *
 *   POST `pick-copy` `doc=<id>` — «Übernehmen»: {@see UploadService::copyFrom()} into the slot, then
 *   «Bild anpassen» over the picker. Applied there, `media-pick.js` sends the picker's own choice
 *   form for the copy, so the choice is judged like any other ({@see MediaPickerTrait::pickChoose()});
 *   closed without it, the copy stays in the folder and the field as it was.
 *
 * A picture uploaded again (same name, same bytes) is not stored twice: the one that is there is chosen
 * like a fresh one, with «Bilder einzeln anpassen» after «Bild anpassen» for it (owner 2026-12-30: «es
 * sollte ja überschrieben werden können») — if the person may ({@see pickExistingRefusal()}).
 *
 * A picture a project took over into the folder as it was ({@see Document::isKept()}) is computed by the
 * click that chooses it, as an upload would be ({@see pickKept()}, owner 2026-12-30).
 *
 * `value` (the id the field holds) only marks a tile, `label` only names the window.
 */
trait MediaSlotTrait
{
    /** Tiles per page of «Aus dem Drive» (board 2026-12-29). */
    private const PICK_SOURCE_LIMIT = 200;

    private const PICK_VIEW_DRIVE = 'drive';

    /**
     * The way in for a content area (CONTENT-AREA-FOLDER-001): `area` = the page slug, `area_slot` = the
     * slot key (none for a content document without a blueprint), beside the field's `target`, `accept`,
     * `public`, `label`, `value`. Both names are judged against what is declared; the folder follows from
     * them alone ({@see ContentAreas}), the request names none. From here on the window carries that
     * folder's id like any slot.
     *
     * A GET that may make the area's folder, for a person who may write there: idempotent, empty, only
     * for a declared area (SEC-GET-001 names the exception).
     */
    #[HttpMethod('GET')]
    protected function pickAreaAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $fetch   = $request->getMode() === RequestMode::Fetch;
        $origin  = WindowOrigin::of($request);
        $state   = $this->pickState(0);
        if ($state === null) {
            return $this->pickRefuse($fetch, 'Unbekannte Auswahl (accept).', null);
        }
        $name    = static fn (string $key): string => is_string($value = $request->getGetParameter($key)) ? $value : '';
        $refusal = null;
        try {
            $areas  = ContentAreas::create();
            $folder = $areas->open($name('area'), $name('area_slot') !== '' ? $name('area_slot') : null);
            if ($folder !== null) {
                $state['slot'] = (int) $folder->getId();
            } else {
                $refusal = $this->readableFolder((int) $areas->partition()->root()->getId()) === null
                    ? 'Ablageort nicht gefunden.'
                    : 'Für diesen Bereich gibt es noch keine Dateien. Du darfst hier nichts hochladen.';
            }
        } catch (AreaRefused $e) {
            $refusal = $e->getMessage();
        }

        return $this->pickSlotWindow($state, $fetch, $origin, $this->pickKeep($state, $origin), $refusal);
    }

    /** «Übernehmen» of the enlargement: the picture's original as a new element of the slot. */
    #[Csrf, HttpMethod('POST')]
    protected function pickCopyAction(): FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $fetch   = $request->getMode() === RequestMode::Fetch;
        $origin  = WindowOrigin::of($request);
        $state   = $this->pickState();
        $folder  = $state === null || $state['slot'] === null ? 'Ablageort nicht gefunden.' : $this->pickSlotFolder($state);
        if (is_string($folder)) {
            return $this->pickRefuse($fetch, $folder, null);
        }
        $keep = $this->pickKeep($state, $origin);
        $back = MediaField::url($this->pickUrl(), $keep + ['view' => self::PICK_VIEW_DRIVE]);
        $why  = $this->pickUploadRefusal($folder, $state['public']);
        if ($why === null && !MediaField::accepts($state['accept'], 'image')) {
            $why = 'Dieses Feld nimmt nur Videos.';
        }
        if ($why !== null) {
            return $this->pickRefuse($fetch, $why, $back);
        }

        $source = $this->readableDoc((int) $request->getPostParameter('doc'));
        $user   = DI::getAuthService()->getCurrentUser();
        try {
            $copy = UploadService::create()->copyFrom(
                $source ?? throw new NotFoundException('Nicht gefunden.'),
                (int) $folder->getId(),
                $user !== null && $user->isBackendRealm() && is_int($user->getId()) ? $user->getId() : null,
            );
        } catch (NotFoundException) {
            return $this->pickRefuse($fetch, 'Dieses Bild gibt es hier nicht (mehr). Bitte neu wählen.', $back);
        } catch (\RuntimeException $e) {
            return $this->pickRefuse($fetch, $e->getMessage(), $back);
        }

        // Without the script the crop is the centre, and the choice only names the number. The same picture
        // was in the folder as kept stock: chosen like a click on it.
        if (!$fetch || $copy->isKept() || !ImageAdjustService::create()->offers($copy)) {
            return $this->pickChoose($fetch, $state, null, $origin, $this->pickUrl(), $keep, (int) $copy->getId());
        }

        return $this->pickAdjustFirst($copy, $state['target'], false);
    }

    /**
     * «Bild anpassen» over the picker for ONE element; its «Übernehmen» chooses it (`media-pick.js`).
     *
     * @param bool $known it was in the folder before: the dialog says that a change shows wherever it is
     *                    used, and the grid behind, whose tile says «Alter Stand», is loaded again
     */
    private function pickAdjustFirst(Document $doc, string $target, bool $known): FetchResponse
    {
        $region   = $this->pickRegion($target);
        $response = $this->fetch()
            ->setStatus('success')
            ->setData(['id' => (int) $doc->getId(), 'name' => $doc->getDisplayName()]);
        if ($known) {
            $response->addCommand('refresh-region', ['name' => $region]);
        }

        return $response
            ->addCommand('dms-pick-fresh', ['region' => $region, 'id' => (int) $doc->getId(), 'adjust' => true])
            ->addCommand('dms-adjust', ['id' => (int) $doc->getId(), 'url' => $this->groupBase() . '/drive/adjust?region=' . rawurlencode($region)] + ($known ? ['known' => true] : []));
    }

    /**
     * The choice of a kept picture: computed as the type of the folder ({@see DocumentService::computeKept()}).
     * In a folder without a list there is nothing to compute; it stays as it is, and kept.
     *
     * @return Document|string why it cannot be chosen; the picture is then as it was
     */
    private function pickKept(Document $doc, int $folderId): Document|string
    {
        if (FolderRules::create()->of($folderId)->list === null) {
            return $doc;
        }
        if (($why = $this->pickKeptRefusal($doc)) !== null) {
            return 'Das Bild ist hier nicht wählbar: ' . $why . '.';
        }
        try {
            return $this->docService()->computeKept((int) $doc->getId(), $folderId);
        } catch (NotFoundException) {
            return 'Dieses Dokument gibt es hier nicht (mehr). Bitte neu wählen.';
        } catch (ImageAdjustRefused | ComputationBusy $e) {
            return $e->getMessage();
        } catch (\RuntimeException $e) {
            error_log("[dms] kept document {$doc->getId()} not computed: " . $e->getMessage());

            return 'Fassungen konnten nicht gerechnet werden. Das Bild bleibt, wie es war.';
        }
    }

    /** Why a kept picture of a folder with a list is no choice for this person, or null. */
    private function pickKeptRefusal(Document $doc): ?string
    {
        return match (true) {
            $this->docService()->keptType($doc) === null                           => 'Kein Typ dieses Ordners',
            !Authz::create()->allows('folder', (int) $doc->getFolderId(), 'write') => 'Alter Stand, neu berechnen braucht das Schreibrecht in diesem Ordner',
            default                                                                => null,
        };
    }

    /**
     * The folder of the slot, or why there is none: unknown and unreadable read alike. One without a list
     * is a plain folder: it takes what the field's `accept` lets through.
     *
     * @param array<string, mixed> $state
     */
    private function pickSlotFolder(array $state): Folder|string
    {
        return $this->readableFolder((int) $state['slot']) ?? 'Ablageort nicht gefunden.';
    }

    private function pickSlotList(Folder $folder): ?FolderTypeList
    {
        return FolderRules::create()->of((int) $folder->getId())->list;
    }

    /**
     * From the partition down to the folder — only the end of the way the session may read.
     *
     * @return list<Folder>
     */
    private function pickSlotChain(Folder $folder): array
    {
        $chain = [];
        $guard = Folder::MAX_CHAIN;
        while ($folder !== null && $folder->getParentId() !== null && $guard-- > 0) {
            array_unshift($chain, $folder);
            $folder = $this->readableFolder((int) $folder->getParentId());
        }

        return $chain;
    }

    /**
     * The window of a slot, either tab.
     *
     * @param array<string, mixed>  $state
     * @param array<string, string> $keep
     * @param string|null           $refusal why there is no folder to show, when the caller knows already
     */
    private function pickSlotWindow(array $state, bool $window, string $origin, array $keep, ?string $refusal = null): HtmlResponse
    {
        $folder  = $refusal ?? $this->pickSlotFolder($state);
        $refusal = is_string($folder) ? $folder : null;
        $drive   = $refusal === null && DI::getRequest()->getGetParameter('view') === self::PICK_VIEW_DRIVE;
        $label   = $state['label'] !== '' ? $state['label'] : ($refusal === null ? $folder->getName() : '');

        $vm = [
            'target'     => $state['target'],
            'keep'       => $keep,
            'pickUrl'    => $this->pickUrl(),
            'rootDomId'  => $this->pickDomId($state['target']),
            'region'     => $this->pickRegion($state['target']),
            'formId'     => $this->pickFormId($state['target']),
            'window'     => $window,
            'title'      => $label !== '' ? $label . ' auswählen' : 'Auswählen',
            'refusal'    => $refusal,
            'drive'      => $drive,
            'uploadNote' => $refusal === null ? $this->pickUploadRefusal($folder, $state['public']) : null,
        ];
        if ($refusal === null) {
            $vm += $drive
                ? ['sources' => $vm['uploadNote'] === null ? $this->pickSourceGrid($state, $this->pickSlotList($folder), $keep) : null]
                : $this->pickSlotVm($state, $folder, $keep, $vm['uploadNote'] === null);
            $this->help->attach('Documents/DriveController/pick.help', MediaField::NS, [], 'Hilfe: Bild oder Video auswählen');
        }

        $response = $this->html($vm + ['origin' => $origin, 'activeSection' => 'backend-main']);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials('_pickSlot', 'Documents/DriveController', MediaField::NS);
        if ($refusal === null) {
            // The films' two only where the folder takes one: the transport and the window of a run.
            $scripts = ['documents/image-adjust', 'documents/media-pick', ...(($vm['videoTransport'] ?? null) !== null ? ['documents/chunk-upload', 'documents/video-assign'] : [])];
            foreach ($scripts as $script) {
                $response->addCommand('load-script', ['src' => $this->layoutManager->resolveJsPath($script, MediaField::NS)]);
            }
            $response->addCommand('bind-upload', ['selector' => '#' . $this->pickDomId($state['target'])]);
        }

        return $response;
    }

    /**
     * The tab «In diesem Ordner».
     *
     * @param array<string, mixed>  $state
     * @param array<string, string> $keep
     * @return array<string, mixed>
     */
    private function pickSlotVm(array $state, Folder $folder, array $keep, bool $upload): array
    {
        $names  = array_map(static fn (Folder $f): string => $f->getName(), $this->pickSlotChain($folder));
        $types  = $this->folderTypeLines(FolderRules::create()->of((int) $folder->getId()));
        if (!MediaField::accepts($state['accept'], 'image')) {
            $types = ['image' => [], 'hint' => null] + $types;
        }
        if (!MediaField::accepts($state['accept'], 'video')) {
            $types['video'] = [];
        }
        $videos = $upload && $types['video'] !== [];
        $video  = $videos ? $this->pickFieldVideo($state, $folder) : null;

        return [
            'folder'       => [
                'id'   => (int) $folder->getId(),
                'name' => $folder->getName(),
                'up'   => array_slice($names, 0, -1),
                'mode' => $this->docService()->effectiveFolderDeliveryMode($folder),
            ],
            'imageLine'    => $types['image'],
            'videoLine'    => $types['video'],
            // What an MP4 does while the field holds a video: it adds to that one, or why it cannot.
            'videoNote'    => $video instanceof Document
                ? ($types['image'] !== [] ? 'Neue Videos' : 'Neue Dateien') . ' ergänzen «' . $video->getDisplayName() . '».'
                : $video,
            'uploadPolicy' => $upload
                ? $this->pickUploadPolicy($state['accept'], $types['hint'], $videos ? $this->chunkedHint(ChunkedUploadService::create()->maxBytes()) : '')
                : null,
            'videoTransport' => $videos ? $this->pickVideoTransport($state) : null,
            'grid'         => $this->pickGrid($state, $folder, $keep, $this->pickDefinition()->readRequest(DI::getRequest())),
        ];
    }

    /**
     * What `_pickSource` renders: the filter, the page and the pager of «Aus dem Drive».
     *
     * @param array<string, mixed>  $state
     * @param array<string, string> $keep
     * @return array<string, mixed>
     */
    private function pickSourceGrid(array $state, ?FolderTypeList $list, array $keep): array
    {
        // Pictures only are copied: a field for films has nothing to take from there.
        $folders = MediaField::accepts($state['accept'], 'image') ? $this->folderRepo()->findAll() : [];
        $sources = new MediaSources($folders, $list, $this->docService(), Authz::create());
        $nodes   = $sources->nodes();
        $find    = (new ListDefinition('dms-pick-source', [
            Column::search('f_name', 'Dateiname', '1fr', 'newest', Parsers::text()),
        ], 'newest', self::PICK_SOURCE_LIMIT))->readRequest(DI::getRequest());
        // A folder the filter does not offer is no filter: it is neither named nor told apart.
        $in      = (int) DI::getRequest()->getGetParameter('in');
        $in      = in_array($in, array_column($nodes, 'id'), true) ? $in : null;
        $found   = $sources->find($in, (string) $find->parsed('f_name'));
        $paging  = $find->paging(count($found));
        $base    = $this->groupBase();

        return [
            'items'   => array_map(static fn (Document $doc): array => [
                'id'        => (int) $doc->getId(),
                'name'      => $doc->getDisplayName(),
                'ext'       => strtoupper($doc->getExt()),
                'thumbUrl'  => MediaField::thumbUrl($doc, $base),
                'largeUrl'  => isset($doc->getVariants()['m']) ? MediaField::previewUrl($doc, $base, 'm') : MediaField::thumbUrl($doc, $base),
                'dims'      => $doc->getWidth() . ' × ' . $doc->getHeight(),
                'path'      => $sources->path((int) $doc->getFolderId()),
                'protected' => $sources->isProtected($doc),
            ], array_slice($found, $paging->offset(), $paging->pageSize)),
            'nodes'   => $nodes,
            'in'      => $in,
            'list'    => $find,
            'paging'  => $paging,
            'domId'   => $this->pickDomId($state['target']),
            'formId'  => $this->pickDomId($state['target']) . '-copy',
            'pickUrl' => $this->pickUrl(),
            'keep'    => $keep + ['view' => self::PICK_VIEW_DRIVE],
        ];
    }

    /**
     * The answer of an upload into a slot, on top of the picker's own: `media-pick.js` learns the new
     * element. The only one of its run is the choice — at once, or after its «Bild anpassen».
     */
    private function withFreshCommand(FetchResponse $response, string $target, Document $doc): FetchResponse
    {
        $region = $this->pickRegion($target);

        return $response->addCommand('dms-pick-fresh', [
            'region' => $region,
            'id'     => (int) $doc->getId(),
            'adjust' => $this->adjustCommand($doc, $region) !== null,
        ]);
    }

    /**
     * The answer for a picture that is already in the slot: the commands of a fresh upload, or why the
     * person cannot use it here; null = no picture (a film has its own window), nothing to add. The mark
     * `known` lets «Bild anpassen» say that a change shows wherever the picture is used.
     * Not {@see DriveControllerTrait::adjustCommand()}: that one asks what the SAVE noted, and nothing was saved.
     *
     * @param array<string, mixed>          $state
     * @param \Closure(int): FetchResponse $shown the grid with that document marked
     */
    private function pickExisting(int $id, array $state, bool $adjustEach, \Closure $shown): FetchResponse|string|null
    {
        $why = $this->pickExistingRefusal($id, $state, $adjustEach);
        if ($why !== null) {
            return $why;
        }
        $doc = $this->readableDoc($id);
        if ($doc === null || !MediaField::accepts('image', $doc->getKind())) {
            return null;
        }
        $region   = $this->pickRegion($state['target']);
        $adjust   = $adjustEach && ImageAdjustService::create()->offers($doc);
        $response = $shown($id)->addCommand('dms-pick-fresh', ['region' => $region, 'id' => $id, 'adjust' => $adjust]);

        return $adjust
            ? $response->addCommand('dms-adjust', ['id' => $id, 'url' => $this->groupBase() . '/drive/adjust?region=' . rawurlencode($region), 'known' => true])
            : $response;
    }

    /**
     * Why the document that is already in the slot is not chosen for this person, or null. The same
     * judgement as a click on its tile ({@see MediaField::refusal()}: readable, in the slot, one of its
     * types, delivered as the field asks) and, for the switch, the right «Bild anpassen» demands. The
     * sentence names neither number nor name of a document the person may not read.
     *
     * @param array<string, mixed> $state
     */
    private function pickExistingRefusal(int $id, array $state, bool $adjustEach): ?string
    {
        $doc = $this->readableDoc($id);
        if ($doc === null) {
            return 'Die vorhandene Datei darfst du nicht verwenden.';
        }
        if (!MediaField::accepts('image', $doc->getKind())) {
            return null;
        }
        if (MediaField::refusal($id, ['slot' => $state['slot'], 'accept' => $state['accept'] ?? '', 'public' => $state['public']]) !== null) {
            $why = MediaField::typeRefusal($doc, FolderRules::create()->of((int) $state['slot'])->list)
                ?? ($state['public'] ? MediaField::publicRefusal($doc, $this->docService()) : null);

            return 'Das vorhandene Bild ist hier nicht wählbar' . ($why !== null ? ': ' . $why : '') . '.';
        }
        $service = ImageAdjustService::create();

        return $adjustEach && $service->isAdjustable($doc) && !$service->offers($doc)
            ? 'Das vorhandene Bild darfst du nicht anpassen. Ein Klick darauf wählt es, wie es ist.'
            : null;
    }
}
