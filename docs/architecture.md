# Architecture

## Facts behind the design (checked 2026-12-04)

- Format: Peppol BIS Billing 3.0, UBL 2.1. A Slovak participant is `0245:DIČ`. The IČO scheme is `0158`.
- Release 3.1.0 is mandatory from 2027-02-22. It adds SK-R-001 to SK-R-007 as warnings, fatal from the May 2027 release.
- Slovak law already requires the addresses that SK-R-002 to SK-R-007 check, so this library reports them as errors now.
- CEN rules are licensed under EUPL 1.2 and no redistribution licence was found for the OpenPeppol rules. Neither is bundled.

## Decisions

1. **Core without a framework.** `integrations/laravel` and `integrations/symfony-bundle` are separate packages.
2. **One immutable model.** The builder, XML, JSON and SAPI all go through `Model\Invoice`.
3. **Exact decimals, never floats.** `brick/math` is hidden behind the internal `Decimal` class.
4. **No guessed VAT rate.** An item without VAT is an error.
5. **Import loses nothing silently.** The reader writes the invoice again and reports every difference from the source.
6. **Own rules, official identifiers.** `Validator` is an interface, so a complete Schematron validator can be plugged in.
7. **Sending uses SAPI-SK,** the common interface of Slovak providers, not the API of one company.
8. **Untrusted XML:** no DOCTYPE, no network, a size limit and strict number format.
9. **Compared with the official rules.** `tests/conformance` runs the official Schematron on valid and broken invoices in CI.
   A valid invoice must pass it, and every fatal error it finds must be found by this library too.

## Sources of the rules

| Part | Source |
|---|---|
| Recipient lookup | Peppol SML 1.3.0, SMP 1.4.0, Policy for use of identifiers 4.4.0 |
| DNS zones of the lookup | [phoss SMP, SML change 2026](https://github.com/phax/phoss-smp/discussions/445), verified by live queries |
| Retries and idempotency | [SAPI-SK 1.0](https://www.sapi-sk.sk/openapi.json) |
| Delivery status | [eFaktúra.sk OpenAPI](https://api.efaktura.sk/v1/agent/openapi.yaml), [ePošťák SAPI guide](https://epostak.sk/api/docs/sapi) |
| Attachment types, unit codes | Peppol BIS Billing 3.0 code lists MimeCode and UNECERec20 |
| Checksum of the IBAN (warning only) | ISO 13616-1, MOD 97-10 from ISO/IEC 7064 |
| Checksum of the Slovak VAT number (warning only) | UID-Konstruktionsregeln, Austrian Ministry of Finance, November 2020 |

## Open

- The Laravel and Symfony packages are not on Packagist yet.
