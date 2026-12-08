<?php

namespace Z77\Module\Contact\Entities;

use Doctrine\ORM\Mapping as ORM,
    Z77\Shared\Attributes\Clean,
    Z77\Shared\Attributes\Entity,
    Z77\Shared\Traits\ArrayMappable
;

/**
 * A postal address as it is printed (plan §4a): addressee (salutation,
 * title, first name, name), an additional address row (department, c/o),
 * street and house number, zip, city, country. The addressee is part of the
 * address on purpose — a delivery address often names another person than
 * the contact itself.
 *
 * An address is reached only through a {@see ContactAddress} link, which
 * carries the TYPE (main, invoice, delivery, …) and a title. Several links
 * of one contact may point at the same address row (the wdv `Addressing`
 * shape); the service removes the row when the last link goes.
 *
 * Every document (quote, order, invoice, dunning notice) stores the address
 * it used as a SNAPSHOT — a later change here never alters an issued
 * document (§4a). This entity therefore has no history of its own.
 *
 * The «Briefanrede» (owner 2026-11-13, board «E-Mail-Standard») — how a mail
 * to this address greets the person («Sehr geehrter Herr Meier», «Liebe
 * Lulu»), free text; '' = the rule of kernel `LetterSalutation` («Guten Tag
 * Herr Meier»). It belongs to the address like the addressee: a delivery
 * address may name another person.
 *
 * The address carries its own e-mail and phone (owner 2026-10-22, the wdv
 * shape): a document is e-mailed to its BILLING address's e-mail, the
 * newsletter to the «Newsletter» address (else the main one). Both optional,
 * '' = none; the e-mail is deliverable when set.
 *
 * `country` is ISO 3166-1 alpha-2, upper-cased at the setter; the zip
 * format is validated per country ({@see \Z77\Module\Contact\Validators\AddressValidator}).
 *
 * Table `address`.
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'address')]
class Address
{
    use ArrayMappable;

    /** Server-controlled — no setter; the database assigns it. */
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    /** «Herr», «Frau», «Firma» — free text, the installation's convention. */
    #[ORM\Column(length: 20)]
    #[Clean('text')]
    private string $salutation = '';

    /** Academic or professional title («Dr.»). */
    #[ORM\Column(length: 40)]
    #[Clean('text')]
    private string $title = '';

    #[ORM\Column(name: 'first_name', length: 70)]
    #[Clean('text')]
    private string $firstName = '';

    /**
     * How a mail greets this addressee («Sehr geehrter Herr Meier», «Liebe Lulu») — free text,
     * '' = the default «Guten Tag Herr Meier» (kernel `LetterSalutation`). Migration `Version20261113150000`.
     */
    #[ORM\Column(name: 'letter_salutation', length: 120, options: ['default' => ''])]
    #[Clean('text')]
    private string $letterSalutation = '';

    /** The addressee line: last name or company name. Required. */
    #[ORM\Column(length: 70)]
    #[Clean('text')]
    private string $name = '';

    /** Additional line: department, c/o, building. */
    #[ORM\Column(name: 'address_row', length: 120)]
    #[Clean('text')]
    private string $addressRow = '';

    #[ORM\Column(length: 120)]
    #[Clean('text')]
    private string $street = '';

    #[ORM\Column(name: 'house_no', length: 16)]
    #[Clean('text')]
    private string $houseNo = '';

    #[ORM\Column(length: 16)]
    #[Clean('text')]
    private string $zip = '';

    #[ORM\Column(length: 70)]
    #[Clean('text')]
    private string $city = '';

    /** ISO 3166-1 alpha-2, upper-case. */
    #[ORM\Column(length: 2)]
    #[Clean('ident')]
    private string $country = 'CH';

    /** The address's own e-mail ('' = none) — where a document to this address is e-mailed. Migration `Version20261022160000`. */
    #[ORM\Column(length: 190, options: ['default' => ''])]
    #[Clean('email')]
    private string $email = '';

    /** Free text, as written («044 123 45 67»), '' = none. */
    #[ORM\Column(length: 40, options: ['default' => ''])]
    #[Clean('text')]
    private string $phone = '';

    public function __construct(array $data = [])
    {
        if ($data) {
            $this->mapFromArray($data);
        }
    }

    public function getId(): ?int { return $this->id; }
    public function getSalutation(): string { return $this->salutation; }
    public function getTitle(): string { return $this->title; }
    public function getFirstName(): string { return $this->firstName; }
    public function getName(): string { return $this->name; }
    public function getAddressRow(): string { return $this->addressRow; }
    public function getStreet(): string { return $this->street; }
    public function getHouseNo(): string { return $this->houseNo; }
    public function getZip(): string { return $this->zip; }
    public function getCity(): string { return $this->city; }
    public function getCountry(): string { return $this->country; }
    public function getEmail(): string { return $this->email; }
    public function getPhone(): string { return $this->phone; }
    public function getLetterSalutation(): string { return $this->letterSalutation; }

    public function setSalutation(string $salutation): void { $this->salutation = $salutation; }
    public function setTitle(string $title): void { $this->title = $title; }
    public function setFirstName(string $firstName): void { $this->firstName = $firstName; }
    public function setName(string $name): void { $this->name = $name; }
    public function setAddressRow(string $addressRow): void { $this->addressRow = $addressRow; }
    public function setStreet(string $street): void { $this->street = $street; }
    public function setHouseNo(string $houseNo): void { $this->houseNo = $houseNo; }
    public function setZip(string $zip): void { $this->zip = trim($zip); }
    public function setCity(string $city): void { $this->city = $city; }
    public function setCountry(string $country): void { $this->country = mb_strtoupper(trim($country)); }
    public function setEmail(string $email): void { $this->email = trim($email); }
    public function setPhone(string $phone): void { $this->phone = trim($phone); }
    public function setLetterSalutation(string $letterSalutation): void { $this->letterSalutation = trim($letterSalutation); }

    /** «Musterstrasse 12, 8000 Zürich» — the one-line phrase for lists (Rule 8). */
    public function oneLine(): string
    {
        $street = trim($this->street . ' ' . $this->houseNo);
        $place  = trim($this->zip . ' ' . $this->city);
        $parts  = array_filter([$street, $place], static fn(string $p) => $p !== '');
        $line   = implode(', ', $parts);
        if ($this->country !== '' && $this->country !== 'CH') {
            $line .= ($line === '' ? '' : ' ') . '(' . $this->country . ')';
        }

        return $line;
    }

    /**
     * The address as it is written on a letter, line by line — the address card of the contact
     * dialog (ui-patterns K3): the salutation on its own line, title + first name + name, the
     * address row (c/o, department), street + house number, zip + city, and the country as its
     * ISO code on a line of its own only when it is not $homeCountry. Empty parts leave no empty
     * line. The same shape as debtor's `AddressSnapshot::lines()` (the printed block of a
     * document); contact cannot call that one — debtor depends on contact, not the other way.
     *
     * @return list<string>
     */
    public function lines(string $homeCountry = 'CH'): array
    {
        $lines = [
            $this->salutation,
            trim($this->title . ' ' . $this->firstName . ' ' . $this->name),
            $this->addressRow,
            trim($this->street . ' ' . $this->houseNo),
            trim($this->zip . ' ' . $this->city),
            $this->country !== '' && $this->country !== mb_strtoupper($homeCountry) ? $this->country : '',
        ];

        return array_values(array_filter(array_map(static fn(string $l) => trim((string) preg_replace('/\s+/', ' ', $l)), $lines), static fn(string $l) => $l !== ''));
    }

    /** E-mail and phone of the address as one line — «info@muster.ch · 044 123 45 67», '' without either. */
    public function contactLine(): string
    {
        return implode(' · ', array_filter([$this->email, $this->phone], static fn(string $p) => $p !== ''));
    }
}
