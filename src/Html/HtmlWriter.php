<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Html;

use Adruvo\EInvoice\Decimal;
use Adruvo\EInvoice\Model\AllowanceCharge;
use Adruvo\EInvoice\Model\DocumentType;
use Adruvo\EInvoice\Model\Invoice;
use Adruvo\EInvoice\Model\Line;
use Adruvo\EInvoice\Model\Party;
use Adruvo\EInvoice\Model\Units;

/** Writes an invoice for people: one HTML page without scripts, ready for print or for a PDF library. */
final class HtmlWriter
{
    /** Public, so that a Content-Security-Policy can allow it by its hash. */
    public const STYLE = <<<'CSS'
        @page { size: A4; margin: 14mm; }
        body { max-width: 820px; margin: 0 auto; padding: 32px 24px; background: #fff; color: #16211d; font: 14px/1.5 "DejaVu Sans", system-ui, sans-serif; }
        h1 { margin: 0 0 24px; font-size: 26px; line-height: 1.2; }
        h2 { margin: 0 0 4px; color: #55665f; font-size: 13px; font-weight: normal; }
        p { margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 24px; }
        td, th { padding: 7px 10px 7px 0; text-align: left; vertical-align: top; overflow-wrap: anywhere; }
        th { color: #55665f; font-size: 12px; font-weight: normal; }
        .parties td { width: 50%; }
        .lines td, .lines th, .vat td, .vat th { border-bottom: 1px solid #dbe4e0; }
        .number { padding-right: 0; padding-left: 10px; text-align: right; white-space: nowrap; }
        .small { color: #55665f; font-size: 12px; }
        .sums { width: 55%; margin-left: 45%; }
        .sums td { padding-top: 3px; padding-bottom: 3px; }
        .sums .payable td { border-top: 2px solid #16211d; padding-top: 10px; font-size: 20px; font-weight: bold; }
        tr { page-break-inside: avoid; }
        @media print { body { max-width: none; padding: 0; } }
        @media screen and (max-width: 600px) {
            body { padding: 20px 16px; font-size: 13px; }
            .parties td { display: block; width: auto; }
            .lines .optional { display: none; }
            .sums { width: 100%; margin-left: 0; }
        }
        CSS;

    private const TEXTS = [
        'sk' => [
            'invoice' => 'Faktúra', 'credit' => 'Dobropis', '384' => 'Opravná faktúra', '386' => 'Zálohová faktúra', '389' => 'Samofaktúra',
            '261' => 'Dobropis vyhotovený odberateľom', '527' => 'Ťarchopis vyhotovený odberateľom',
            'supplier' => 'Dodávateľ', 'customer' => 'Odberateľ', 'ico' => 'IČO', 'dic' => 'DIČ', 'icDph' => 'IČ DPH',
            'issue' => 'Dátum vyhotovenia', 'taxPoint' => 'Dátum dodania', 'due' => 'Dátum splatnosti', 'delivery' => 'Doručené',
            'order' => 'Objednávka', 'reference' => 'Referencia odberateľa', 'preceding' => 'K faktúre', 'iban' => 'IBAN', 'bic' => 'BIC',
            'symbol' => 'Variabilný symbol', 'item' => 'Položka', 'quantity' => 'Množstvo', 'price' => 'Cena bez DPH', 'rate' => 'DPH',
            'net' => 'Spolu bez DPH', 'base' => 'Základ', 'tax' => 'Suma DPH', 'withVat' => 'Spolu s DPH', 'prepaid' => 'Zaplatená záloha',
            'rounding' => 'Zaokrúhlenie', 'payable' => 'Na úhradu', 'vatIn' => 'DPH v mene', 'attachments' => 'Prílohy', 'other' => 'Ďalšie údaje',
        ],
        'en' => [
            'invoice' => 'Invoice', 'credit' => 'Credit note', '384' => 'Corrected invoice', '386' => 'Prepayment invoice', '389' => 'Self-billed invoice',
            '261' => 'Self-billed credit note', '527' => 'Self-billed debit note',
            'supplier' => 'Supplier', 'customer' => 'Customer', 'ico' => 'Company ID', 'dic' => 'Tax ID', 'icDph' => 'VAT number',
            'issue' => 'Issue date', 'taxPoint' => 'Tax point date', 'due' => 'Due date', 'delivery' => 'Delivered',
            'order' => 'Order', 'reference' => 'Buyer reference', 'preceding' => 'Refers to invoice', 'iban' => 'IBAN', 'bic' => 'BIC',
            'symbol' => 'Payment reference', 'item' => 'Item', 'quantity' => 'Quantity', 'price' => 'Net price', 'rate' => 'VAT',
            'net' => 'Total without VAT', 'base' => 'Base', 'tax' => 'VAT amount', 'withVat' => 'Total with VAT', 'prepaid' => 'Prepaid',
            'rounding' => 'Rounding', 'payable' => 'Amount due', 'vatIn' => 'VAT in', 'attachments' => 'Attachments', 'other' => 'Other details',
        ],
    ];

    /** Common fields with a name of their own, the others are shown with their official path. */
    private const FIELDS = [
        'ContractDocumentReference/ID' => ['Zmluva', 'Contract'],
        'InvoicePeriod/StartDate' => ['Obdobie od', 'Period from'],
        'InvoicePeriod/EndDate' => ['Obdobie do', 'Period to'],
        'Item/SellersItemIdentification/ID' => ['Kód', 'Code'],
        'Item/StandardItemIdentification/ID' => ['EAN', 'GTIN'],
    ];

    private const ENGLISH_UNITS = [
        'H87' => 'pcs', 'C62' => 'pcs', 'SET' => 'set', 'PR' => 'pair', 'LS' => 'lump sum',
        'HUR' => 'h', 'DAY' => 'day', 'WEE' => 'week', 'MON' => 'month', 'ANN' => 'year',
    ];

    /** @var array<int|string, string> */
    private readonly array $texts;

    /** @param string $locale sk or en */
    public function __construct(private readonly string $locale = 'sk')
    {
        $this->texts = self::TEXTS[$locale] ?? throw new \InvalidArgumentException('The locale must be sk or en.');
    }

    public function write(Invoice $invoice): string
    {
        $title = $this->e($this->title($invoice->type) . ' ' . $invoice->number);

        return "<!DOCTYPE html>\n<html lang=\"$this->locale\"><head><meta charset=\"utf-8\">"
            . "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\"><title>$title</title><style>" . self::STYLE . '</style></head>'
            . "<body><h1>$title</h1>"
            . '<table class="parties"><tr><td>' . $this->party('supplier', $invoice->supplier) . '</td><td>'
            . $this->party('customer', $invoice->customer) . '</td></tr>'
            . '<tr><td>' . $this->dates($invoice) . '</td><td>' . $this->payment($invoice) . '</td></tr></table>'
            . $this->lines($invoice) . $this->totals($invoice) . $this->notes($invoice) . "</body></html>\n";
    }

    private function title(DocumentType $type): string
    {
        return $this->texts[$type->value] ?? $this->texts[$type->isCreditNote() ? 'credit' : 'invoice'];
    }

    private function party(string $role, Party $party): string
    {
        $address = $party->address;
        $lines = [$address->street, trim($address->postalCode . ' ' . $address->city), $address->country, $party->legalForm];
        foreach (['ico', 'dic', 'icDph'] as $key) {
            $lines[] = $party->$key === null ? null : $this->texts[$key] . ': ' . $party->$key;
        }
        array_push($lines, $party->contactName, $party->phone, $party->email);
        $lines = array_filter($lines, static fn(?string $line): bool => $line !== null && $line !== '');

        return '<h2>' . $this->texts[$role] . '</h2><strong>' . $this->e($party->name) . '</strong><br>'
            . implode('<br>', array_map($this->e(...), $lines));
    }

    private function dates(Invoice $i): string
    {
        return $this->facts([
            'issue' => $this->date($i->issueDate),
            'taxPoint' => $this->date($i->taxPointDate),
            'delivery' => trim($this->date($i->deliveryDate) . ' ' . $i->deliveryCountry),
            'due' => $this->date($i->dueDate),
        ]);
    }

    private function payment(Invoice $i): string
    {
        return $this->facts([
            'iban' => $i->payment?->iban,
            'bic' => $i->payment?->bic,
            'symbol' => $i->payment?->reference,
            'order' => $i->orderReference,
            'reference' => $i->buyerReference,
            'preceding' => implode(', ', $i->precedingInvoices),
        ]);
    }

    /** @param array<string, string|null> $facts */
    private function facts(array $facts): string
    {
        $html = [];
        foreach ($facts as $key => $value) {
            if ($value !== null && $value !== '') {
                $html[] = '<span class="small">' . $this->texts[$key] . ':</span> ' . $this->e($value);
            }
        }

        return implode('<br>', $html);
    }

    private function lines(Invoice $invoice): string
    {
        $html = '<table class="lines"><thead><tr><th>' . $this->texts['item'] . '</th><th class="number">' . $this->texts['quantity']
            . '</th><th class="number optional">' . $this->texts['price'] . '</th><th class="number optional">' . $this->texts['rate']
            . '</th><th class="number">' . $this->texts['net'] . '</th></tr></thead><tbody>';
        foreach ($invoice->lines as $line) {
            $html .= '<tr><td>' . $this->e($line->name) . $this->details($line, $invoice->currency) . '</td>'
                . $this->number($this->decimal($line->quantity) . ' ' . $this->unit($line->unit))
                . $this->number($this->decimal($line->price, 2) . ($line->baseQuantity === '1' ? '' : ' / ' . $this->decimal($line->baseQuantity)), ' optional')
                . $this->number($this->decimal($line->vat->rate) . ' %', ' optional')
                . $this->number($this->decimal($line->netAmount(), 2)) . '</tr>';
        }

        return $html . '</tbody></table>';
    }

    private function details(Line $line, string $currency): string
    {
        $details = $line->description === null ? [] : [$line->description];
        foreach ($line->allowances as $item) {
            $details[] = $item->reason . ': ' . $this->signed($item, $currency);
        }
        foreach ($line->fields as $path => $value) {
            $details[] = $this->field($path) . ': ' . $value;
        }

        return $details === [] ? '' : '<br><span class="small">' . implode('<br>', array_map($this->e(...), $details)) . '</span>';
    }

    private function totals(Invoice $i): string
    {
        $totals = $i->totals();
        $html = '<table class="vat"><thead><tr><th>' . $this->texts['rate'] . '</th><th class="number">' . $this->texts['base']
            . '</th><th class="number">' . $this->texts['tax'] . '</th></tr></thead><tbody>';
        foreach ($totals->vat as $vat) {
            $reason = $vat->vat->reason === null ? '' : '<br><span class="small">' . $this->e($vat->vat->reason) . '</span>';
            $html .= '<tr><td>' . $this->decimal($vat->vat->rate) . ' %' . $reason . '</td>'
                . $this->number($this->decimal($vat->base, 2)) . $this->number($this->decimal($vat->tax, 2)) . '</tr>';
        }
        $rows = [];
        foreach ($i->allowances as $item) {
            $rows[] = [$item->reason, $this->signed($item, $i->currency)];
        }
        $rows[] = [$this->texts['net'], $this->money($totals->withoutVat, $i->currency)];
        $rows[] = [$this->texts['tax'], $this->money($totals->vatTotal, $i->currency)];
        if ($i->vatInEur !== null) {
            $rows[] = [$this->texts['vatIn'] . ' ' . $i->vatCurrency, $this->money($i->vatInEur, $i->vatCurrency)];
        }
        $rows[] = [$this->texts['withVat'], $this->money($totals->withVat, $i->currency)];
        if ($i->prepaid !== '0') {
            $rows[] = [$this->texts['prepaid'], $this->money($i->prepaid, $i->currency)];
        }
        if ($i->rounding !== '0') {
            $rows[] = [$this->texts['rounding'], $this->money($i->rounding, $i->currency)];
        }
        $html .= '</tbody></table><table class="sums">';
        foreach ($rows as [$label, $value]) {
            $html .= '<tr><td>' . $this->e($label) . '</td>' . $this->number($value) . '</tr>';
        }

        return $html . '<tr class="payable"><td>' . $this->texts['payable'] . '</td>'
            . $this->number($this->money($totals->payable, $i->currency)) . '</tr></table>';
    }

    private function notes(Invoice $invoice): string
    {
        $html = '';
        foreach ([$invoice->note, $invoice->paymentTerms] as $text) {
            $html .= $text === null ? '' : '<p>' . nl2br($this->e($text), false) . '</p>';
        }
        $files = [];
        foreach ($invoice->attachments as $file) {
            $files[] = $file->filename . ($file->description === null ? '' : ' (' . $file->description . ')');
        }
        if ($files !== []) {
            $html .= '<h2>' . $this->texts['attachments'] . '</h2><p>' . implode('<br>', array_map($this->e(...), $files)) . '</p>';
        }
        if ($invoice->fields !== []) {
            $html .= '<h2>' . $this->texts['other'] . '</h2><p class="small">';
            foreach ($invoice->fields as $path => $value) {
                $html .= $this->e($this->field($path) . ': ' . $value) . '<br>';
            }
            $html .= '</p>';
        }

        return $html;
    }

    private function field(string $path): string
    {
        return self::FIELDS[$path][$this->locale === 'sk' ? 0 : 1] ?? $path;
    }

    private function signed(AllowanceCharge $item, string $currency): string
    {
        return ($item->charge ? '+' : '-') . $this->money($item->amount, $currency);
    }

    private function number(string $text, string $class = ''): string
    {
        return '<td class="number' . $class . '">' . $this->e($text) . '</td>';
    }

    private function money(string $amount, string $currency): string
    {
        return $this->decimal($amount, 2) . "\u{a0}" . $currency;
    }

    /** Works with the text, because floats would change long numbers. */
    private function decimal(string $number, int $places = 0): string
    {
        [$whole, $fraction] = explode('.', Decimal::plain($number) . '.');
        $sign = str_starts_with($whole, '-') ? '-' : '';
        $groups = strrev(implode(' ', str_split(strrev(ltrim($whole, '+-')), 3)));
        $fraction = str_pad($fraction, $places, '0');
        $separators = $this->locale === 'sk' ? ["\u{a0}", ','] : [',', '.'];

        return $sign . str_replace(' ', $separators[0], $groups) . ($fraction === '' ? '' : $separators[1] . $fraction);
    }

    private function unit(string $code): string
    {
        $name = $this->locale === 'en' ? self::ENGLISH_UNITS[$code] ?? null : ($code === 'C62' ? 'ks' : null);

        $slovak = array_search($code, Units::all(), true);

        return $name ?? ($slovak === false ? $code : $slovak);
    }

    private function date(?\DateTimeImmutable $date): string
    {
        return $date === null ? '' : $date->format($this->locale === 'sk' ? 'j. n. Y' : 'Y-m-d');
    }

    private function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
