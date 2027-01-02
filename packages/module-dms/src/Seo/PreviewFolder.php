<?php

namespace Z77\Module\Dms\Seo;

use Z77\Core\Config\AuthRole;
use Z77\Core\DI;
use Z77\Module\Dms\Content\AreaPlace;
use Z77\Module\Dms\Content\AreaRefused;
use Z77\Module\Dms\Entities\Folder;
use Z77\Module\Dms\Images\ImageProfile;
use Z77\Module\Dms\Places\FixedFolder;
use Z77\Module\Dms\Places\FixedPlaces;
use Z77\Module\Dms\Services\DocumentService;

/**
 * The ONE folder of all preview pictures (`og:image`) of the SEO metadata, and the image type it has
 * (META-PREVIEW-IMAGE-001, owner 2027-01-02): `<partition of module key seo>/vorschaubilder`, public address
 * `/media/seo/vorschaubilder/…`. Both are constants: there is no config key for the folder and no request
 * names it, so a family without a name ({@see FixedPlaces}). Made with its first picture.
 *
 * The type `preview` and the folder's list are built in: {@see \Z77\Module\Dms\Images\ImageProfileRegistry}
 * and {@see \Z77\Module\Dms\Types\FolderTypeRegistry} take them from here and refuse a project's own entry of
 * that name. A project sets the size alone, in `dmsConfig['previewImageSize']`.
 */
final class PreviewFolder implements FixedPlaces
{
    public const MODULE_KEY = 'seo';

    /** The folder's slug below the partition; a folder made by its slug shows it as its name. */
    public const FOLDER = 'vorschaubilder';

    /** The image type's name in the partition. */
    public const TYPE = 'preview';

    /** What the platforms ask for; `dmsConfig['previewImageSize']` overrides it. */
    private const DEFAULT_SIZE = ['w' => 1200, 'h' => 630];

    /** Above the installation's base for JPG: these pictures often carry text. */
    private const QUALITY = 80;

    private const PARTITION_NAME = 'SEO';

    /** The role of the metadata screen. */
    private const PARTITION_GRANTS = [AuthRole::ADMIN => 'manage'];

    private FixedFolder $place;

    private function __construct(DocumentService $documents)
    {
        $this->place = new FixedFolder($documents, self::MODULE_KEY, self::PARTITION_NAME, self::PARTITION_GRANTS);
    }

    public static function create(): self
    {
        return new self(DocumentService::create());
    }

    public function look(string $name = '', ?string $part = null): AreaPlace
    {
        return $this->place->look(self::path($name, $part));
    }

    public function open(string $name = '', ?string $part = null): ?Folder
    {
        return $this->place->open(self::path($name, $part));
    }

    public function find(string $name = '', ?string $part = null): ?Folder
    {
        return $this->place->find(self::path($name, $part));
    }

    public function claims(Folder $folder): ?string
    {
        $partition = $this->place->partitionFolder()?->getId();

        return $partition !== null && $folder->getParentId() === $partition && $folder->getSlug() === self::FOLDER
            ? 'Dieser Ordner gehört zu den Vorschaubildern der Metadaten. Sein Name und sein Platz sind fest.'
            : null;
    }

    /** The name the type configs know the partition by, also before it exists. */
    public static function ident(): string
    {
        return DocumentService::moduleTargetKey(self::MODULE_KEY);
    }

    /** The built-in image type, in the size the installation sets. */
    public static function imageType(): ImageProfile
    {
        $size = DI::getConfigManager()->getArrayConfig('App/Config/dmsConfig', 'Z77\\Module\\Dms')->get('previewImageSize');

        return ImageProfile::fromConfig(self::TYPE, [
            'label'   => 'Vorschaubild',
            'format'  => 'jpg',
            'quality' => ['jpg' => self::QUALITY],
            'og'      => self::size($size),
        ]);
    }

    /**
     * Taken strictly: null (the key is absent) = the framework's size, else exactly `w` and `h`, positive integers.
     *
     * @return array{w: int, h: int}
     */
    private static function size(mixed $size): array
    {
        if ($size === null) {
            return self::DEFAULT_SIZE;
        }
        $valid = is_array($size) && count($size) === 2;
        foreach (['w', 'h'] as $side) {
            $valid = $valid && is_int($size[$side] ?? null) && $size[$side] > 0;
        }

        return $valid ? $size : throw new \InvalidArgumentException(
            "dmsConfig['previewImageSize'] must be ['w' => <pixels>, 'h' => <pixels>], two positive integers and nothing else, got " . var_export($size, true) . '.'
        );
    }

    /**
     * @return list<string>
     * @throws AreaRefused
     */
    private static function path(string $name, ?string $part): array
    {
        return $name === '' && $part === null ? [self::FOLDER] : throw new AreaRefused('Der Ordner der Vorschaubilder hat keine Bereiche.');
    }
}
