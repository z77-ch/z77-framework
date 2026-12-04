<?php

namespace Z77\Module\Debtor\Services;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Debtor\Entities\DebtorProfile;
use Z77\Module\Debtor\Entities\Invoice;
use Z77\Module\Debtor\Entities\PaymentTerms;
use Z77\Module\Debtor\Invoicing\QrReferenceLayout;
use Z77\Module\Debtor\Repositories\DebtorProfileRepository;
use Z77\Module\Debtor\Repositories\InvoiceRepository;
use Z77\Module\Debtor\Repositories\PaymentTermsRepository;
use Z77\Module\Debtor\Validators\DebtorProfileValidator;
use Z77\Persistence\Doctrine\Entities\NumberRange;
use Z77\Persistence\Doctrine\Repositories\NumberRangeRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The write side of {@see DebtorProfile} — the rules that hold no matter
 * which screen or script writes (plan §6.1, ADR-039 decision 9, ADR-043
 * decision 19):
 *
 *   - a profile is DELETED only while no document references its contact
 *     ({@see delete()}, owner decision 2026-10-12: «Debitor» off in the
 *     contact editor) — once one does, it is only deactivated: documents,
 *     payments and dunning notices are written against the party. Its
 *     customer number is never handed out again;
 *   - at most ONE profile per contact — the validator asks, the unique index
 *     `uniq_debtor_profile_contact` decides under a race and the violation
 *     comes back as the field error the validator would have given;
 *   - the payment-terms code must EXIST; a NEW reference — a new profile, or
 *     an update that CHANGES the code — needs an ACTIVE row, an unchanged
 *     one keeps a deactivated row (the `ContactService::saveAddress()`
 *     model);
 *   - every write runs the validator, so an import is bound to the same
 *     rules as the backend.
 *
 * **Validate BEFORE mutating a managed entity** (ADR-039 decision 9, flush
 * scope — the `ContactService` / `AccountService` model): a change to an
 * existing profile arrives as VALUES ({@see update()}); they go onto a
 * detached clone, the clone is validated, and only a valid one is applied to
 * the managed entity. A refused change never reaches the next flush. A NEW
 * profile is not managed until `persist()`, so {@see save()} validates it as
 * it is.
 *
 * One `flush()` per update is one Doctrine transaction (ADR-039
 * decision 10). {@see save()} runs through the transaction port: it
 * draws the CUSTOMER NUMBER from the range `customer` and inserts the row in
 * ONE unit of work, so the number is consumed exactly when the profile
 * exists (gapless, the document model). The import of a legacy stock does
 * the same with a number it BRINGS ({@see adopt()}: the range raised first,
 * then the row; {@see raiseCustomerNumbers()} for the legacy counter) — the
 * one path a customer number enters that was not drawn (owner 2026-12-04).
 */
final class DebtorProfileService
{
    public function __construct(private readonly UnifiedEntityManager $em) {}

    /**
     * Persist a NEW profile — and give it its CUSTOMER NUMBER: the next of
     * the gapless range `customer`, drawn as the FIRST write of a unit of
     * work (lock order, `NumberRange` first — the `InvoicingService::invoice()`
     * model), the row inserted in the same unit of work, so a refused insert
     * (the unique-contact race) rolls the draw back and consumes nothing.
     * Validation runs BEFORE the unit of work: a refused profile never takes
     * the range lock. Nothing here is managed before `persist()`, so a
     * refusal leaves no trace in the EntityManager.
     *
     * @throws InvalidDebtorProfileException carries the validator and the profile
     * @throws \LogicException the profile already exists — use {@see update()}
     */
    public function save(DebtorProfile $profile): void
    {
        if ($profile->getId() !== null) {
            throw new \LogicException('save() takes a NEW debtor profile — an existing one is changed through update($profile, $values)');
        }
        $this->assertValid($profile, requireActiveTerms: true);

        $this->refuseOnRace($profile, function () use ($profile): void {
            $this->em->getTransaction(DebtorProfile::class)->run(function () use ($profile): void {
                $profile->assignCustomerNumber($this->customerRange()->next(DebtorProfile::CUSTOMER_NUMBER_RANGE));   // the FIRST write
                $this->em->persist($profile);
            });
        });
    }

    /**
     * The one sentence for a contact that is no debtor yet and is named as the customer of a NEW
     * document (owner 2026-10-19 — the services refuse it: `OrderService` on `contact_id`,
     * `InvoicingService` as `no-debtor-profile`). The screens avoid it: their customer picker asks
     * «Debitor anlegen» first.
     */
    public static function notDebtor(Contact $contact): string
    {
        return '«' . $contact->displayName() . '» ist noch kein Debitor — zuerst als Debitor anlegen.';
    }

    /**
     * Makes $contact a DEBTOR — THE way every path opens a profile (owner 2026-10-18: «one rule,
     * one place»): the contact editor's role «Debitor», the booking print's
     * `InvoicingService::openDebtorProfile()` and the customer picker's «Debitor anlegen» of the
     * order window and the invoice editor. A new profile with the given payment terms and price
     * mode through {@see save()} — the validator judges it (an active contact, not a debtor yet,
     * active terms, `net` | `gross`), the customer number is drawn in its own unit of work.
     *
     * **Integration rule** (owner 2026-10-19, ADR-043 addendum 2026-10-18 point 4): no document
     * for a contact without a debtor profile — `OrderService` (a new order, a customer change)
     * and `InvoicingService` (every new document) refuse one ({@see notDebtor()}). An importer or
     * a shop therefore creates the contact AND the debtor first — the contact through
     * `ContactService`, the debtor through THIS method — and only then the order or invoice.
     *
     * @throws InvalidDebtorProfileException carries the validator and the unsaved profile (for the form)
     */
    public function open(Contact $contact, string $paymentTermsCode, string $priceMode = 'net'): DebtorProfile
    {
        $profile = new DebtorProfile();
        $profile->setContact($contact);
        $profile->setPaymentTermsCode($paymentTermsCode);
        $profile->setPriceMode($priceMode);
        $this->save($profile);

        return $profile;
    }

    /**
     * Makes $contact a DEBTOR with the customer number it carried in a LEGACY system — the
     * one sanctioned import path for numbers that are not drawn (owner 2026-12-04: a client
     * project keeps the numbers of its ~2300 imported customers). Everything else is
     * {@see open()}: the same validator, run BEFORE the unit of work, the same terms and price
     * mode. A legacy number that does not fit is not forced in — the importer opens that
     * customer through `open()` and it draws a fresh number.
     *
     * Guards, each refused with {@see CustomerNumberRefusedException} before anything is
     * written: the number must lie in 1 … the largest the QR reference carries
     * (`QrReferenceLayout::CUSTOMER_DIGITS`, positions 11–16) — `out-of-range`; it must not be
     * held by another contact's profile — `taken`; a contact that is a debtor already keeps
     * its number — `other-number` for a different one, and for the SAME number the existing
     * profile comes back untouched, so a re-run of an aborted import is harmless (idempotent).
     *
     * One unit of work, lock order `NumberRange` first (the {@see save()} model): the range
     * `customer` is RAISED to the legacy number (`NumberRangeRepository::raiseTo()`, never
     * lowered), then the number is assigned and the row inserted. Every writer of a customer
     * number takes the same row lock first, so the «taken» check is repeated under it, and a
     * later `next('customer')` can never hand out an imported number — also not after an
     * import that broke off halfway: what was committed raised the range with it.
     *
     * @throws CustomerNumberRefusedException out-of-range, taken or other-number
     * @throws InvalidDebtorProfileException  carries the validator and the unsaved profile
     */
    public function adopt(Contact $contact, int $legacyNumber, string $paymentTermsCode, string $priceMode = 'net'): DebtorProfile
    {
        $this->assertCustomerNumberFits($legacyNumber, 'Kundennummer');

        $existing = $contact->getId() !== null ? $this->profiles()->findByContact($contact) : null;
        if ($existing !== null) {
            if ($existing->getCustomerNumber() === $legacyNumber) {
                return $existing;   // the same import record a second time — nothing to write
            }
            throw new CustomerNumberRefusedException(
                CustomerNumberRefusedException::OTHER_NUMBER,
                '«' . $contact->displayName() . '» ist bereits Debitor mit der Kundennummer ' . $existing->getCustomerNumber()
                . ' — eine Kundennummer wird einmal vergeben und nie geändert (übernommen werden sollte ' . $legacyNumber . ').'
            );
        }
        $this->refuseTakenNumber($legacyNumber);

        $profile = new DebtorProfile();
        $profile->setContact($contact);
        $profile->setPaymentTermsCode($paymentTermsCode);
        $profile->setPriceMode($priceMode);
        $this->assertValid($profile, requireActiveTerms: true);

        $this->refuseOnRace($profile, function () use ($profile, $legacyNumber): void {
            $this->em->getTransaction(DebtorProfile::class)->run(function () use ($profile, $legacyNumber): void {
                $this->customerRange()->raiseTo(DebtorProfile::CUSTOMER_NUMBER_RANGE, $legacyNumber);   // the FIRST write
                $this->refuseTakenNumber($legacyNumber);   // again, under the range lock every number writer takes
                $profile->assignCustomerNumber($legacyNumber);
                $this->em->persist($profile);
            });
        });

        return $profile;
    }

    /**
     * Raises the range `customer` to the LEGACY system's counter — for the end of an import
     * when that counter stands above the highest number imported through {@see adopt()} (numbers
     * the legacy system handed out to customers that were not imported must not come again).
     * Never lowers, idempotent, in a unit of work of its own; returns the counter after the call
     * (the next customer opened through {@see open()} gets the counter + 1).
     *
     * @throws CustomerNumberRefusedException out-of-range — the counter must fit the QR reference
     */
    public function raiseCustomerNumbers(int $legacyCounter): int
    {
        $this->assertCustomerNumberFits($legacyCounter, 'Zählerstand');

        return $this->em->getTransaction(DebtorProfile::class)->run(
            fn(): int => $this->customerRange()->raiseTo(DebtorProfile::CUSTOMER_NUMBER_RANGE, $legacyCounter)
        );
    }

    /**
     * Change an EXISTING profile: $values (snake_case keys as the body
     * cleaner produces them) go onto a detached draft first; only a valid
     * draft is applied to the managed entity and flushed. The CONTACT is not
     * changeable — a profile belongs to the party it was opened for; a
     * different party is a different profile.
     *
     * @param array<string, mixed> $values
     * @throws InvalidDebtorProfileException carries the validator and the draft (for re-rendering the form)
     */
    public function update(DebtorProfile $profile, array $values): void
    {
        if ($profile->getId() === null) {
            throw new \LogicException('update() takes an existing debtor profile — a new one goes through save()');
        }
        unset($values['contact'], $values['contact_id'], $values['id']);

        $draft = clone $profile;
        $draft->mapFromArray($values);
        // An UNCHANGED code may be a deactivated one; a CHANGE needs an active row.
        $this->assertValid($draft, requireActiveTerms: $draft->getPaymentTermsCode() !== $profile->getPaymentTermsCode());

        $profile->mapFromArray($values);
        $this->em->persist($profile);
        $this->refuseOnRace($profile, fn() => $this->em->flush());
    }

    public function setActive(DebtorProfile $profile, bool $active): void
    {
        $this->update($profile, ['active' => $active]);
    }

    /**
     * DELETE a profile nothing references yet — the undo of a contact declared a debtor by
     * mistake (owner decision 2026-10-12). Refused as soon as ONE document — any kind, any
     * state, a draft included — is written to its contact; payments and dunning notices hang
     * on documents, so they are covered. Then only {@see setActive()} remains.
     *
     * Compatible with ADR-043 decision 19 and the correction principle: nothing references
     * the row (`debtor_profile` is referenced by no table and no file; documents reference
     * the CONTACT, and there is none), so no reference can dangle. The CUSTOMER NUMBER the
     * profile drew is NOT given back: the range `customer` is never lowered, the number stays
     * a gap — numbers are never reused, even one that was never printed.
     *
     * One unit of work: the profile row is locked EXCLUSIVE first, then the documents are
     * counted with a locking read — {@see InvoicingService::invoice()} locks the same row
     * SHARED before it inserts a document for an existing profile, so a parallel first draft
     * either finishes first (and is counted here) or finds the profile gone and is refused.
     *
     * @throws DebtorProfileInUseException documents are written to the contact — deactivate instead
     */
    public function delete(DebtorProfile $profile): void
    {
        $contact = $profile->getContact();
        if ($profile->getId() === null || $contact === null || $contact->getId() === null) {
            throw new \LogicException('delete() takes an existing debtor profile with its contact');
        }

        $this->em->getTransaction(DebtorProfile::class)->run(function () use ($profile, $contact): void {
            if ($this->profiles()->lockForContact((int) $contact->getId(), exclusive: true) === null) {
                return;   // deleted since — nothing left to do
            }
            /** @var InvoiceRepository $invoices */
            $invoices  = $this->em->getRepository(Invoice::class);
            $documents = $invoices->countForContact((int) $contact->getId(), lock: true);
            if ($documents > 0) {
                throw new DebtorProfileInUseException($documents, $contact->displayName());
            }
            $this->em->remove($profile);
        });
    }

    private function profiles(): DebtorProfileRepository
    {
        return $this->em->getRepository(DebtorProfile::class);
    }

    private function terms(): PaymentTermsRepository
    {
        return $this->em->getRepository(PaymentTerms::class);
    }

    private function customerRange(): NumberRangeRepository
    {
        return $this->em->getRepository(NumberRange::class);
    }

    /**
     * A customer number brought from outside (a legacy number, a legacy counter) must fit the
     * six digits of the QR reference (positions 11–16) — the largest is 999999.
     *
     * @throws CustomerNumberRefusedException out-of-range
     */
    private function assertCustomerNumberFits(int $number, string $what): void
    {
        $largest = 10 ** QrReferenceLayout::CUSTOMER_DIGITS - 1;
        if ($number < 1 || $number > $largest) {
            throw new CustomerNumberRefusedException(
                CustomerNumberRefusedException::OUT_OF_RANGE,
                $what . ' ' . $number . ' passt nicht — eine Kundennummer liegt zwischen 1 und ' . $largest
                . ' (' . QrReferenceLayout::CUSTOMER_DIGITS . ' Stellen der QR-Referenz).'
            );
        }
    }

    /** @throws CustomerNumberRefusedException taken — another contact's profile carries $number */
    private function refuseTakenNumber(int $number): void
    {
        /** @var DebtorProfile|null $holder */
        $holder = $this->profiles()->findOneBy(['customerNumber' => $number]);
        if ($holder !== null) {
            throw new CustomerNumberRefusedException(
                CustomerNumberRefusedException::TAKEN,
                'Die Kundennummer ' . $number . ' ist bereits vergeben — an «' . ($holder->getContact()?->displayName() ?? '?') . '».'
            );
        }
    }

    /** @throws InvalidDebtorProfileException */
    private function assertValid(DebtorProfile $profile, bool $requireActiveTerms): void
    {
        $validator = new DebtorProfileValidator($profile, $this->terms(), $this->profiles(), $requireActiveTerms);
        if (!$validator->isValid()) {
            throw new InvalidDebtorProfileException($validator, $profile);
        }
    }

    /**
     * Runs the write, with the unique contact turned into the field error
     * the validator would have given: two requests can pass the validator
     * for the same contact, and only the database sees the race. After a
     * failed flush the EntityManager has been replaced (DOCTRINE-TX-004) —
     * by the driver outside a unit of work, by the port's rollback inside
     * one; the profile handed in is detached and serves the form only.
     *
     * @throws InvalidDebtorProfileException
     */
    private function refuseOnRace(DebtorProfile $profile, callable $write): void
    {
        try {
            $write();
        } catch (UniqueConstraintViolationException $e) {
            if (!str_contains($e->getMessage(), DebtorProfile::UNIQUE_CONTACT)) {
                throw $e;
            }
            $validator = new DebtorProfileValidator($profile);
            $validator->flagFieldError('contact_id', 'Für diesen Kontakt wurde soeben ein Debitor angelegt — Liste neu laden.');
            throw new InvalidDebtorProfileException($validator, $profile);
        }
    }
}
