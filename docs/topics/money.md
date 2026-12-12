# money

2026-12-12

## entry

1. `packages/kernel/shared/src/Money/Money.php` — the value object; every amount in the business modules is one of these
2. `tests/money.php` — the harness; the wdv float bugs are its cases

## file map

SOURCE=/packages/kernel/shared/src/Money/Money.php
SOURCE=/packages/kernel/shared/src/Money/AmountFormat.php
SOURCE=/tests/money.php
SOURCE=/docs/02-decisions/adr-042-ledger-and-money.md
SOURCE=/packages/persistence-doctrine/src/Type/MoneyType.php
SOURCE=/packages/kernel/shared/src/Listing/Parsers.php

## mental model

`Money` is an integer amount of minor units (Rappen, cents) plus an ISO 4217 code, immutable, with a fixed scale of two decimals. It is a domain-less primitive in `shared` (ADR-019 Rule 2) because order, debtor, financial, vat and article all compute with it. There is no float in its API: wdv-6.2.2's money bugs all came from floats, so a float handed to any entry point is a `TypeError`. Percentages are integer ratios — 8.1 % is `multiplyByRatio(810, 10000)` — and every rounding is half away from zero.

- The kernel runs without `strict_types`, which would coerce a float into an `int` parameter silently; the numeric entry points therefore take `mixed` and check the type themselves.
- `allocate()` splits by ratios with the largest remainder method: the parts always add up to the whole, for negative amounts too.
- `roundTo(5)` is the Swiss 0.05 rounding of a document total; it is a document concern (debtor), not a VAT one.
- `fromDecimal()` / `toDecimal()` are the bridge to `DECIMAL(15,2)` columns and forms; more than two decimals is refused, not rounded.
- Integer overflow raises `OverflowException` instead of turning the result into a float; `of(PHP_INT_MIN)` is refused the same way (MONEY-INT-MIN-001).
- Operations across currencies throw; `equals()` is simply false.

- **How a screen writes an amount**: `Z77\Shared\Money\AmountFormat::of()` — Swiss grouping with an apostrophe, two decimals, a leading Unicode minus (`−`), no currency, `''` for null; string work on `toDecimal()`. `AmountFormat::field()` is the form value: the plain decimal, `''` for zero. Moved here from module-financial in P3 part 3, when debtor's document screens showed amounts too (Rule 8).
- **How a list search reads an amount**: `Z77\Shared\Listing\Parsers::amount($currency)` («1'250.50», «1250,5») normalises the typed text and goes through `fromDecimal()`; more than eleven digits or a third decimal is invalid, never a 500 ([`listing.md`](listing.md)).

## rules

- When handling an amount of money anywhere in PHP → MUST use `Money`; MUST NOT use `float` or a bare `int` without currency.
- When computing a percentage of an amount → MUST use `multiplyByRatio()` with the rate in hundredths of a percent; MUST NOT multiply by a decimal rate string built from a float.
- When splitting an amount into parts (discount per tax code, instalments) → MUST use `allocate()`; MUST NOT divide and let the last part absorb the difference.
- When reading an amount from a `DECIMAL` column or a form → MUST go through `fromDecimal()`; MUST NOT cast the string to float.
- When storing an amount in a file-based entity → MUST store `minor` as integer plus the currency code.
- When storing an amount in a Doctrine entity → MUST map the `Money` property with `MoneyType` (`DECIMAL(15,2)`, see `persistence-doctrine.md`); MUST NOT map it as float or as a bare decimal string.

## known issues

- **MONEY-INT-MIN-001** — resolved 2026-12-12 (external review [EXT-FIN-03](../03-development/external-review/findings/07-finance-posting.md), owner decision). `Money::of()` accepted `PHP_INT_MIN`, whose magnitude is no int — `toDecimal()`, `negate()`, `allocate()` and the subtraction of it then failed with type or overflow errors far from the input. Now `of(PHP_INT_MIN)` throws `OverflowException`; `-PHP_INT_MAX` is the smallest amount `of()` takes. module-receipt's API takes the amount as an exact decimal string or an int only (`ReceiptsService`, a JSON float is treated as missing). Don't assume the whole range is closed: the owner's decision covers `of()` only — `add()`, `subtract()`, `multiply()` and `roundTo()` can still produce `PHP_INT_MIN` from two accepted operands at the very edge (e.g. `-PHP_INT_MAX` minus 1); far outside every real amount (`DECIMAL(15,2)` ends at about 10^13 minor units). Check: harness `money` «of(PHP_INT_MIN) refused».

## pending

- None documented.

## see also

- [`persistence-doctrine.md`](persistence-doctrine.md) — `MoneyType`: the Doctrine mapping `Money` ↔ `DECIMAL(15,2)`, read in the installation's base currency
- [`vat.md`](vat.md) — `VatCalculator`: the first consumer of `multiplyByRatio()`; tax on the sum per code, rounded once
