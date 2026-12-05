# EInvoiceSK

[Slovenská verzia](README.sk.md)

Slovak e-invoices (eFaktúra 2027) in PHP. Create, check, import and send Peppol BIS Billing 3.0 invoices without reading XML specifications.

```sh
composer require adruvo/einvoice-sk
```

> **Status: 0.1.** The API may change before 1.0.

```php
use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Model\{Address, Party, Vat};

$supplier = new Party('Dodávateľ s.r.o.', new Address('Hlavná 1', 'Košice', '04001'),
    dic: '2020000004', ico: '12345678', icDph: 'SK2020000004');
$customer = new Party('Odberateľ a.s.', new Address('Dlhá 5', 'Žilina', '01001'),
    dic: '2020000015', ico: '87654321', icDph: 'SK2020000015');

$invoice = EInvoice::make()
    ->number('20270001')
    ->supplier($supplier)
    ->customer($customer)
    ->orderReference('OBJ-42')
    ->addItem('Web development', 1, 500, Vat::rate(23))
    ->dueDate('2027-01-30');

$invoice->validate()->messages('en'); // readable errors, in Slovak or English
$xml = $invoice->toXml();
```

## What it does

- **Invoices, credit notes, corrected and prepayment invoices** with exact decimal totals.
- **Readable errors** in Slovak and English, with the official rule number and the place of the problem.
- **XML import.** `EInvoice::fromXml($xml)->differences` lists everything the library does not keep and every total that does not match.
- **JSON.** `toJson()` and `EInvoice::fromJson()`.
- **Sending and receiving** through any provider (digitálny poštár) that supports [SAPI-SK](https://www.sapi-sk.sk).
- **Laravel and Symfony** packages.

Requires PHP 8.2+ with ext-dom. The only dependency is `brick/math`.

## Sending

```php
$sapi = new SapiClient('https://your-provider.example/sapi', $clientId, $clientSecret);
$sapi->send($invoice->build());

foreach ($sapi->inbox('0245:2020000004') as $document) {
    $xml = $sapi->download('0245:2020000004', $document->id);
    // store it, then:
    $sapi->acknowledge('0245:2020000004', $document->id);
}
```

## Laravel and Symfony

These two packages are in `integrations/` and not on Packagist yet.

`adruvo/einvoice-sk-laravel` is discovered automatically. Set `EINVOICE_SAPI_URL`, `EINVOICE_SAPI_CLIENT_ID` and `EINVOICE_SAPI_CLIENT_SECRET`.

`adruvo/einvoice-sk-bundle` is configured in `config/packages/einvoice.yaml`:

```yaml
einvoice:
    sapi: {url: '%env(SAPI_URL)%', client_id: '%env(SAPI_ID)%', client_secret: '%env(SAPI_SECRET)%'}
```

Both add the command `einvoice:validate invoice.xml` and let you inject `SapiClient` and `Validator`.

## Limits

- The built-in check covers the most common Peppol, EN 16931 and Slovak rules. **It is not the complete official validation.**
- The SAPI-SK client follows the published specification. Sending was tested in the public sandbox of ePošťák, not in production.
- Attachments are not supported yet.
- This is not tax advice.

Design decisions: [docs/architecture.md](docs/architecture.md). Licence: MIT.
