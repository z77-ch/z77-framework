<?php

namespace Z77\Module\Dms\Places;

use Z77\Core\DI;
use Z77\Module\Dms\Content\AreaPlace;
use Z77\Module\Dms\Entities\Folder;
use Z77\Module\Dms\Services\Authz;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\ModuleDrive;
use Z77\Module\Dms\Services\ModuleGrants;

/**
 * The mechanics every family of {@see FixedPlaces} shares: a folder at a slug path below the partition of
 * ONE module key, found by slug and never by name, made with its first file. It checks no name; a family
 * hands in a path it has checked itself. The partition is remapped through `dmsConfig['moduleFolders']`
 * alone; one that is made here is public and gets the family's grants, an existing one stays as people
 * have set it.
 */
final class FixedFolder
{
    /**
     * @param string                                 $moduleKey     a code constant of the family, never request input
     * @param string                                 $partitionName the Drive's name of the partition when it is created here
     * @param array<string, 'read'|'write'|'manage'> $grants        who may do what in it; role ACEs match by exact name, each role on its own
     */
    public function __construct(
        private DocumentService $documents,
        private string $moduleKey,
        private string $partitionName,
        private array $grants,
    ) {
    }

    /** The partition, created when missing. */
    public function partition(): ModuleDrive
    {
        $drive = $this->documents->forModule($this->moduleKey, $this->partitionName);
        if ($drive->created()) {
            $drive->ensurePublic();
            foreach ($this->grants as $role => $right) {
                $drive->grantRole($role, $right);
            }
        }

        return $drive;
    }

    /** The partition when there is one; makes nothing. */
    public function partitionFolder(): ?Folder
    {
        return $this->documents->findModule($this->moduleKey)?->root();
    }

    /**
     * The folder, with everything on the way, created when missing. The trusted system path: asks for no
     * person's right.
     *
     * @param list<string> $path
     */
    public function make(array $path): Folder
    {
        return $this->partition()->folderAt(...$path);
    }

    /** @param list<string> $path */
    public function find(array $path): ?Folder
    {
        return $this->documents->findModule($this->moduleKey)?->findAt(...$path);
    }

    /**
     * {@see FixedPlaces::open()}: a missing folder is made only for a person who may `write` in the partition;
     * otherwise nothing is made, the partition neither.
     *
     * @param list<string> $path
     */
    public function open(array $path): ?Folder
    {
        $place = $this->look($path);

        return $place->folder ?? ($place->mayMake ? $this->make($path) : null);
    }

    /**
     * {@see FixedPlaces::look()}. Makes nothing.
     *
     * @param list<string> $path
     */
    public function look(array $path): AreaPlace
    {
        $drive     = $this->documents->findModule($this->moduleKey);
        $partition = DocumentService::moduleTargetKey($this->moduleKey);
        if ($drive === null) {
            // As {@see partition()} will set it up.
            return new AreaPlace(null, null, $partition, $path, [$this->partitionName, ...$path], 'public', $this->newPartitionAllows('read'), $this->newPartitionAllows('write'));
        }
        $nearest = $drive->root();
        $missing = $path;
        while ($missing !== [] && ($next = $drive->findAt(...array_slice($path, 0, count($path) - count($missing) + 1))) !== null) {
            $nearest = $next;
            array_shift($missing);
        }
        $authz = Authz::create();

        return new AreaPlace(
            $missing === [] ? $nearest : null,
            $nearest,
            $partition,
            $path,
            $missing,
            $this->documents->effectiveFolderDeliveryMode($nearest),
            $authz->allows('folder', (int) $nearest->getId(), 'read'),
            $authz->allows('folder', (int) $drive->root()->getId(), 'write'),
        );
    }

    /**
     * Whether the person would have the right in a partition that {@see partition()} creates: by the grants
     * it sets, by the ones a module declares for it, or by a right on the drive above it.
     */
    private function newPartitionAllows(string $level): bool
    {
        $ladder = ['read' => 1, 'write' => 2, 'manage' => 3];
        $authz  = Authz::create();
        $drive  = DI::getUnifiedEntityManager()->getRepository(Folder::class)->findDriveRoot();
        if ($authz->allows('folder', (int) $drive?->getId(), $level)) {
            return true;
        }
        foreach ([$this->grants, ModuleGrants::declared()[$this->moduleKey] ?? []] as $grants) {
            foreach ($grants as $role => $right) {
                if ($ladder[$right] >= $ladder[$level] && in_array($role, $authz->current()->roles, true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
