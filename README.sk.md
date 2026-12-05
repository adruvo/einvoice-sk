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

- **Faktúry, dobropisy, opravné a zálohové faktúry** s presnými súčtami.
- **Zrozumiteľné chyby** po slovensky a anglicky, s číslom oficiálneho pravidla a miestom problému.
- **Import XML.** `EInvoice::fromXml($xml)->differences` vypíše všetko, čo knižnica neuchová, a súčty, ktoré nesedia.
- **JSON.** `toJson()` a `EInvoice::fromJson()`.
- **Odosielanie a príjem** cez každého digitálneho poštára, ktorý podporuje [SAPI-SK](https://www.sapi-sk.sk).
- **Prílohy.** `->attach(Attachment::fromFile('vykaz.pdf'))`.
- **Overenie príjemcu.** `(new ParticipantLookup())->canReceive($odberatel)` sa opýta priamo siete Peppol, bez účtu.
- **Všetky polia Peppol.** Bežné majú vlastnú metódu, ostatné zapíšete cez `->field('ContractDocumentReference/ID', 'Z-12')`.
- **Viac firiem naraz** cez `$sapi->withAccount(...)` a testy bez poskytovateľa cez `FakeProvider`.
- **Slovenské jednotky.** `ks`, `hod` či `m2` sa zmenia na oficiálne kódy.
- **Stav doručenia** a overenie webhookov pri eFaktúra.sk a ePošťákovi, návod je v [anglickom README](README.md#delivery-status).
- **Úplná oficiálna validácia bez Javy** podľa pravidiel Peppol 3.1.0, s chybami po slovensky, návod je v [anglickom README](README.md#official-validation-without-java).
- **Balíčky pre Laravel a Symfony:** `composer require adruvo/einvoice-sk-laravel` alebo `composer require adruvo/einvoice-sk-bundle`.

Vyžaduje PHP 8.2+ s ext-dom a ext-xmlreader. Jediná závislosť je `brick/math`.

Neplatiteľ DPH použije pri položkách `Vat::outsideScope()` a na faktúre neuvedie žiadne IČ DPH.

Odosielanie a nastavenie Laravelu a Symfony nájdete v [anglickom README](README.md#sending).

## Obmedzenia

- Vstavaná kontrola funguje hneď po inštalácii a chyby vysvetlí zrozumiteľne. Pokrýva najčastejšie pravidlá. Na všetky oficiálne pravidlá pridajte voliteľný `OfficialValidator`, ktorý spustí obe kontroly.
- SAPI-SK klient vychádza zo zverejnenej špecifikácie. Odosielanie aj príjem boli vyskúšané v sandboxe eFaktúra.sk a odosielanie v sandboxe ePošťáka, nie v ostrej prevádzke.
- Toto nie je daňové poradenstvo.

Licencia: MIT.
