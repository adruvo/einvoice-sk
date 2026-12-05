# EInvoiceSK

[English version](README.md) | **[Vyskúšajte online validátor](https://efaktura.adruvo.eu)**

Slovenské eFaktúry 2027 v PHP. Vytvorte, skontrolujte, načítajte a odošlite faktúru vo formáte Peppol BIS Billing 3.0 bez študovania XML špecifikácií.

```sh
composer require adruvo/einvoice-sk
```

> **Stav: 0.3.** API sa do verzie 1.0 ešte môže zmeniť.

```php
use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Model\{Address, Party, Vat};

$dodavatel = new Party('Dodávateľ s.r.o.', new Address('Hlavná 1', 'Košice', '04001'),
    dic: '2020000004', ico: '12345678', icDph: 'SK2020000004');
$odberatel = new Party('Odberateľ a.s.', new Address('Dlhá 5', 'Žilina', '01001'),
    dic: '2020000015', ico: '87654321', icDph: 'SK2020000015');

$faktura = EInvoice::make()
    ->number('20270001')
    ->supplier($dodavatel)
    ->customer($odberatel)
    ->orderReference('OBJ-42')
    ->addItem('Tvorba webu', 1, 500, Vat::rate(23))
    ->dueDate('2027-01-30');

$faktura->validate()->messages(); // zrozumiteľné chyby po slovensky
$xml = $faktura->toXml();
```

## Čo vie

- **Faktúry, dobropisy, opravné, zálohové a samofaktúry** s presnými súčtami.
- **Zrozumiteľné chyby** po slovensky a anglicky, s číslom oficiálneho pravidla a miestom problému.
- **Import XML.** `EInvoice::fromXml($xml)->differences` vypíše súčty, ktoré nesedia, a údaje mimo Peppolu. Nič iné sa nestratí.
- **Čitateľná faktúra** na tlač alebo PDF: `toHtml()`.
- **JSON.** `toJson()` a `EInvoice::fromJson()`.
- **Odosielanie a príjem** cez každého digitálneho poštára, ktorý podporuje [SAPI-SK](https://www.sapi-sk.sk).
- **Prílohy.** `->attach(Attachment::fromFile('vykaz.pdf'))`.
- **Overenie príjemcu.** `(new ParticipantLookup())->canReceive($odberatel)` sa opýta priamo siete Peppol, bez účtu.
- **Všetky polia Peppol.** Bežné majú vlastnú metódu, ostatné zapíšete cez `->field('ContractDocumentReference/ID', 'Z-12')`.
- **Slovenské jednotky.** `ks`, `hod` či `m2` sa zmenia na oficiálne kódy.
- **Balíčky pre Laravel a Symfony.**

Vyžaduje PHP 8.2+ s ext-dom a ext-xmlreader. Jediná závislosť je `brick/math`.

**[Návod na bežné situácie](docs/navod.md):** neplatiteľ DPH, prenesenie daňovej povinnosti, dodanie do EÚ, dobropis, záloha, prílohy a ďalšie.

## Odosielanie a príjem

```php
$sapi = new SapiClient('https://vas-postar.example/sapi', $clientId, $clientSecret);
$sapi->send($faktura->build());

foreach ($sapi->inbox('0245:2020000004') as $dokument) {
    $xml = $sapi->download('0245:2020000004', $dokument->id);
    // uložte ho a potom potvrďte:
    $sapi->acknowledge('0245:2020000004', $dokument->id);
}
```

Keď neprišla odpoveď alebo poštár označí chybu ako dočasnú, klient požiadavku zopakuje s rovnakým kľúčom. Bezpečné je aj poslať tú istú faktúru znova do 24 hodín: dostanete pôvodné číslo a nedoručí sa dvakrát.

Ak posielate za viac firiem, stačí prepnúť účet: `$sapi->withAccount($clientId, $clientSecret)->send($faktura->build())`.

V testoch nahraďte poštára falošným, nič neodíde von:

```php
$sapi = new SapiClient('https://fake.test', 'id', 'secret', $postar = new FakeProvider());
$sapi->send($faktura->build());
$postar->sent[0]; // XML
// Laravel: $this->app->instance(Transport::class, $postar);
```

Na odosielanie cez vlastného HTTP klienta podľa PSR-18, napríklad Guzzle alebo Symfony HttpClient, použite `new Psr18Transport($klient, $requestFactory, $streamFactory)`. V klientovi vypnite presmerovania, aby prístupové údaje nikdy neodišli na iný server.

Pri dlhšom výpadku `new OutageGuard($transport, $spolocneUlozisko)` zlyhá rýchlo a nečaká pri každej požiadavke. Dajte ho klientovi `SapiClient` ako transport.

## Stav doručenia

SAPI-SK potvrdí len to, že poštár dokument prevzal. Či dorazil, povie jeho vlastné rozhranie:

```php
$id = $sapi->send($faktura->build());

$stav = new EfakturaStatus($apiKey, $organizationId);               // eFaktúra.sk
$stav = new EpostakStatus($sapi, 'https://dev.epostak.sk/api/v1');  // ePošťák
$stav = new EfakturujStatus($sapi, '0245:2020000004');              // eFakturuj
$stav->check($id)->state; // Pending, Delivered alebo Failed
```

Pri ePošťákovi môže odberateľ na faktúru aj odpovedať: `$stav->respond($id, InvoiceStatus::Rejected, 'Zlá cena')`. Dodávateľ si to prečíta cez `$stav->responses($id)`.

Pre iného poštára implementujte `StatusCheck`. eFaktúra.sk a ePošťák vám vedia aj zavolať: `$stav->registerWebhook($url, $udalosti)` vráti tajný kľúč a pravosť volania overí `Webhook::isValid($body, $signature, $timestamp, $secret)`.

## Firmy vašich zákazníkov

Ak posielate za iné firmy, pridáte ich priamo z aplikácie:

```php
$ucty = new EfakturaAccounts($partnerskyKluc);                        // eFaktúra.sk
$id = $ucty->add($firma);
$ucty->register($id, $kodZFinancnejSpravy);

$ucty = new EpostakAccounts($sapi, 'https://dev.epostak.sk/api/v1');  // ePošťák
$odkaz = $ucty->invite('2020000004', youPay: false);                  // majiteľ firmy ho potvrdí

$ucty->all(); // obaja
```

## Všetky oficiálne pravidlá bez Javy

`OfficialValidator` spustí oficiálne pravidlá Peppol 3.1.0 vrátane slovenských v čistom PHP (8.3+). Chyby vypíše po slovensky.

```sh
composer require intragile/php-einvoicing:~1.3.0
vendor/bin/einvoice-rules var/peppol-rules
```

```php
$validator = new OfficialValidator('var/peppol-rules');
$validator->validate($faktura->build());
$validator->validateXml($xml); // akákoľvek faktúra UBL
```

## Laravel a Symfony

```sh
composer require adruvo/einvoice-sk-laravel
composer require adruvo/einvoice-sk-bundle # Symfony
```

Laravel si balíček nájde sám. Nastavte `EINVOICE_SAPI_URL`, `EINVOICE_SAPI_CLIENT_ID` a `EINVOICE_SAPI_CLIENT_SECRET`.

Symfony sa nastavuje v `config/packages/einvoice.yaml`:

```yaml
einvoice:
    sapi: {url: '%env(SAPI_URL)%', client_id: '%env(SAPI_ID)%', client_secret: '%env(SAPI_SECRET)%'}
```

Oba pridajú príkaz `einvoice:validate faktura.xml` a služby `SapiClient` a `Validator`.

## Obmedzenia

- Vstavaná kontrola funguje hneď po inštalácii a chyby vysvetlí zrozumiteľne. Pokrýva najčastejšie pravidlá. Na všetky oficiálne pravidlá pridajte voliteľný `OfficialValidator`, ktorý spustí obe kontroly.
- SAPI-SK klient vychádza zo zverejnenej špecifikácie. Odosielanie aj príjem boli vyskúšané v sandboxoch eFaktúra.sk a ePošťáka, nie v ostrej prevádzke.
- Toto nie je daňové poradenstvo.

Licencia: MIT.
