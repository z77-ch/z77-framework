<?php

namespace Z77\Module\Contact\Sections;

use Z77\Core\DI;
use Z77\Core\Http\Response\FetchResponse;
use Z77\Core\Services\ModuleManager;
use Z77\Core\Services\TemplateRenderer;
use Z77\Module\Contact\Entities\Contact;

/**
 * The registered {@see ContactSection}s — the union of every module's config key `contactSections` (a
 * list of classes) and its extension files `App/Config/contactSectionsConfig.inc.php`, read as
 * {@see \Z77\Module\Contact\Usage\ContactUsages} reads `contactUsage`: a module DECLARES, contact asks,
 * nothing is scanned. A bad entry fails at registration, naming its origin.
 *
 * The contact dialog renders them in its right column under «Rollen» and «Gruppen», in registration
 * order (`_sections`, ONE node `data-entity="contactSections:<contact id>"`); without a registered
 * section the dialog has no such node.
 */
final class ContactSections
{
    public const CONFIG_KEY = 'contactSections';

    /** The `data-entity` name of the node with the sections. */
    public const ENTITY = 'contactSections';

    /** What the block of a section says that threw. */
    public const FAILED = 'Kann im Moment nicht angezeigt werden.';

    /** @param list<ContactSection> $sections in registration order — the harness passes its own */
    public function __construct(private readonly array $sections = []) {}

    public static function fromModules(ModuleManager $modules): self
    {
        $sections = [];
        foreach ($modules->getModuleKeys() as $moduleKey) {
            $declared = $modules->getModuleConfig($moduleKey)?->get(self::CONFIG_KEY, []);
            $sources  = [];
            if ($declared !== null && $declared !== []) {
                $sources[self::CONFIG_KEY . " of module '{$moduleKey}'"] = $declared;
            }
            $sources += $modules->getConfigExtensions($moduleKey, self::CONFIG_KEY);
            foreach ($sources as $origin => $classes) {
                foreach (self::checked($classes, $origin) as $class) {
                    $sections[$class] ??= new $class();
                }
            }
        }

        return new self(array_values($sections));
    }

    /**
     * What the dialog shows for $contact. A section that throws keeps its block with {@see FAILED};
     * the reason goes to the error log.
     *
     * @return list<array{label: string, state: ContactSectionState}> in registration order
     */
    public function of(Contact $contact): array
    {
        $shown = [];
        foreach ($this->sections as $section) {
            $label = '';
            try {
                $label = $section->label();
                $state = $section->state($contact);
            } catch (\Throwable $e) {
                error_log('ContactSections: ' . $section::class . ' failed — ' . $e::class . ': ' . $e->getMessage());
                $state = new ContactSectionState([self::FAILED]);
            }
            $shown[] = ['label' => $label, 'state' => $state];
        }

        return $shown;
    }

    /** The node with the sections of $contact; '' = none registered. */
    public function html(Contact $contact): string
    {
        return trim((new TemplateRenderer('Z77\\Module\\Contact'))->partial('Backend/ContactController/_sections', [
            'contactId' => (int) $contact->getId(),
            'sections'  => $this->of($contact),
        ]));
    }

    /**
     * For the answer of a section's WINDOW (`windowUrl`): replaces the sections in the contact dialog
     * beneath with the new state; nothing happens where no such dialog is open. Call it BEFORE the
     * `close-window` of the answer. Only for a user who may open that dialog — the window's role may be a
     * lower one. Never fails: the window's save is done already.
     */
    public static function refresh(FetchResponse $response, int $contactId): void
    {
        try {
            $auth = DI::getAuthService();
            if (!$auth->canReach($auth->getCurrentUser(), 'backend', 'contact', 'contact', 'edit')) {
                return;
            }
            $contact = DI::getUnifiedEntityManager()->getRepository(Contact::class)->find($contactId);
            $html    = $contact === null ? '' : self::fromModules(DI::getModuleManager())->html($contact);
            if ($html !== '') {
                $response->replaceRow(self::ENTITY, $contactId, $html);
            }
        } catch (\Throwable $e) {
            error_log('ContactSections: not refreshed — ' . $e::class . ': ' . $e->getMessage());
        }
    }

    /** @return list<class-string<ContactSection>> */
    private static function checked(mixed $classes, string $origin): array
    {
        if (!is_array($classes) || !array_is_list($classes)) {
            throw new \RuntimeException("❌ {$origin} must be a list of " . ContactSection::class . ' classes.');
        }
        foreach ($classes as $class) {
            if (!is_string($class) || !class_exists($class)) {
                throw new \RuntimeException("❌ {$origin} names a non-existent class: " . var_export($class, true));
            }
            if (!is_subclass_of($class, ContactSection::class)) {
                throw new \RuntimeException("❌ {$origin} names {$class}, which does not implement " . ContactSection::class . '.');
            }
            $reflection = new \ReflectionClass($class);
            if (!$reflection->isInstantiable() || ($reflection->getConstructor()?->getNumberOfRequiredParameters() ?? 0) > 0) {
                throw new \RuntimeException("❌ {$origin} names {$class}, which cannot be instantiated without arguments — it reaches its services through DI.");
            }
        }

        return $classes;
    }
}
