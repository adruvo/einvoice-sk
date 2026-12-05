<?php

declare(strict_types=1);

return [
    'sk' => [
        'title' => 'Kontrola eFaktúry', 'intro' => 'Vytvorte alebo skontrolujte slovenskú eFaktúru 2027 podľa oficiálnych pravidiel Peppol.',
        'create' => 'Vytvoriť faktúru', 'check' => 'Skontrolovať XML', 'theme' => 'Prepnúť svetlý a tmavý režim',
        'invoice' => 'Faktúra', 'supplier' => 'Dodávateľ', 'customer' => 'Odberateľ', 'lines' => 'Položky', 'payment' => 'Platba',
        'number' => 'Číslo faktúry', 'issue' => 'Dátum vyhotovenia', 'due' => 'Dátum splatnosti', 'reference' => 'Číslo objednávky',
        'name' => 'Názov firmy', 'ico' => 'IČO', 'dic' => 'DIČ', 'icDph' => 'IČ DPH', 'street' => 'Ulica a číslo', 'city' => 'Mesto', 'zip' => 'PSČ',
        'item' => 'Názov položky', 'quantity' => 'Množstvo', 'unit' => 'Jednotka', 'price' => 'Cena bez DPH', 'vat' => 'DPH',
        'reverse' => 'Prenesenie', 'outside' => 'Neplatiteľ', 'add' => 'Pridať položku', 'remove' => 'Odstrániť položku', 'iban' => 'IBAN', 'vs' => 'Variabilný symbol',
        'drop' => 'Presuňte sem súbor XML', 'choose' => 'alebo ho vyberte z počítača', 'paste' => 'Alebo vložte obsah XML', 'example' => 'Vyskúšať faktúru s chybou',
        'private' => 'Faktúru neukladáme. Po kontrole sa zahodí.',
        'result' => 'Výsledok', 'xml' => 'XML', 'php' => 'PHP kód', 'copy' => 'Kopírovať', 'copied' => 'Skopírované', 'download' => 'Stiahnuť XML', 'view' => 'Zobraziť a vytlačiť',
        'waiting' => 'Pridajte faktúru', 'checking' => 'Kontrolujem', 'failed' => 'Kontrola zlyhala. Skúste to znova.',
        'ok' => 'Faktúra je v poriadku', 'warn' => 'Platná, s upozornením', 'bad' => 'Faktúra má chyby', 'error' => 'Chyba', 'warning' => 'Upozornenie',
        'okText' => 'Spĺňa všetky kontrolované pravidlá.', 'total' => 'Na úhradu', 'base' => 'Základ', 'big' => 'Súbor je väčší ako 5 MB.', 'notNumber' => 'zadajte číslo.', 'badDate' => 'Zadajte platný dátum.',
        'unreadable' => 'Toto nie je faktúra vo formáte UBL.', 'notXml' => 'Súbor nie je správne zapísané XML.', 'doctype' => 'XML s DOCTYPE sa z bezpečnostných dôvodov nekontroluje.', 'notInvoice' => 'V súbore chýba povinná časť faktúry.', 'rules' => 'Oficiálne pravidlá Peppol', 'legal' => 'Výsledok nie je daňové poradenstvo.', 'package' => 'PHP balíček na GitHube',
        'fix' => 'XML sa dá stiahnuť po oprave chýb.',
    ],
    'en' => [
        'title' => 'E-invoice check', 'intro' => 'Create or check a Slovak e-invoice for 2027 against the official Peppol rules.',
        'create' => 'Create an invoice', 'check' => 'Check XML', 'theme' => 'Switch between light and dark mode',
        'invoice' => 'Invoice', 'supplier' => 'Supplier', 'customer' => 'Customer', 'lines' => 'Items', 'payment' => 'Payment',
        'number' => 'Invoice number', 'issue' => 'Issue date', 'due' => 'Due date', 'reference' => 'Order number',
        'name' => 'Company name', 'ico' => 'Company ID (IČO)', 'dic' => 'Tax ID (DIČ)', 'icDph' => 'VAT number', 'street' => 'Street and number', 'city' => 'City', 'zip' => 'Postal code',
        'item' => 'Item name', 'quantity' => 'Quantity', 'unit' => 'Unit', 'price' => 'Price without VAT', 'vat' => 'VAT',
        'reverse' => 'Reverse charge', 'outside' => 'Not a VAT payer', 'add' => 'Add an item', 'remove' => 'Remove the item', 'iban' => 'IBAN', 'vs' => 'Variable symbol',
        'drop' => 'Drop an XML file here', 'choose' => 'or choose it from your computer', 'paste' => 'Or paste the XML', 'example' => 'Try an invoice with an error',
        'private' => 'We do not store the invoice. It is discarded after the check.',
        'result' => 'Result', 'xml' => 'XML', 'php' => 'PHP code', 'copy' => 'Copy', 'copied' => 'Copied', 'download' => 'Download XML', 'view' => 'View and print',
        'waiting' => 'Add an invoice', 'checking' => 'Checking', 'failed' => 'The check failed. Try again.',
        'ok' => 'The invoice is correct', 'warn' => 'Valid, with a warning', 'bad' => 'The invoice has errors', 'error' => 'Error', 'warning' => 'Warning',
        'okText' => 'It meets every rule we check.', 'total' => 'Amount due', 'base' => 'Base', 'big' => 'The file is larger than 5 MB.', 'notNumber' => 'enter a number.', 'badDate' => 'Enter a valid date.',
        'unreadable' => 'This is not a UBL invoice.', 'notXml' => 'The file is not well-formed XML.', 'doctype' => 'For security, XML with a DOCTYPE is not checked.', 'notInvoice' => 'A required part of the invoice is missing.', 'rules' => 'Official Peppol rules', 'legal' => 'The result is not tax advice.', 'package' => 'PHP package on GitHub',
        'fix' => 'You can download the XML once the errors are fixed.',
    ],
];
