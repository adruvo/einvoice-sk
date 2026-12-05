<?php

declare(strict_types=1);

use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Exception\InvalidInvoice;
use Adruvo\EInvoice\Exception\InvalidXml;
use Adruvo\EInvoice\Html\HtmlWriter;
use Adruvo\EInvoice\Model\Address;
use Adruvo\EInvoice\Model\Invoice;
use Adruvo\EInvoice\Model\Party;
use Adruvo\EInvoice\Model\Vat;
use Adruvo\EInvoice\Ubl\UblWriter;
use Adruvo\EInvoice\Validation\OfficialValidator;
use Adruvo\EInvoice\Validation\Severity;
use Adruvo\EInvoice\Validation\SlovakValidator;
use Adruvo\EInvoice\Validation\Violation;

require __DIR__ . '/../vendor/autoload.php';

const MAX_BYTES = 5_000_000;
const MAX_LINES = 50;

$lang = ($_GET['lang'] ?? '') === 'en' ? 'en' : 'sk';
$t = (require __DIR__ . '/../texts.php')[$lang];

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

/** @param array<mixed> $data */
function text(array $data, string ...$path): string
{
    $value = $data;
    foreach ($path as $key) {
        $value = is_array($value) ? $value[$key] ?? '' : '';
    }

    return is_string($value) ? trim($value) : '';
}

function money(string $amount, string $currency): string
{
    return number_format((float) $amount, 2, ',', "\u{a0}") . "\u{a0}" . $currency;
}

/** @param array<string, mixed> $data */
function reply(array $data): never
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/**
 * @param list<Violation>      $found
 * @param array<string, mixed> $more
 */
function result(array $found, array $more, array $t, string $lang): never
{
    usort($found, static fn(Violation $a, Violation $b): int => ($a->severity !== Severity::Error) <=> ($b->severity !== Severity::Error));
    $errors = array_filter($found, static fn(Violation $v): bool => $v->severity === Severity::Error);
    $state = $errors !== [] ? 'bad' : ($found === [] ? 'ok' : 'warn');
    reply($more + [
        'state' => $state,
        'title' => $t[$state],
        'items' => array_map(static fn(Violation $v): array => [
            'kind' => $v->severity === Severity::Error ? 'error' : 'warning',
            'label' => $t[$v->severity === Severity::Error ? 'error' : 'warning'],
            'text' => (string) preg_replace('/^\[[^\]]+\]\s*-?\s*/', '', $v->message($lang)),
            'rule' => $v->rule,
            'path' => (string) preg_replace('/\b(ubl-invoice|ubl-creditnote|ubl|cac|cbc):|\[1\]/', '', $v->path),
        ], $found),
    ]);
}

/** @return array<string, mixed> */
function summary(Invoice $invoice, array $t, ?string $payable = null): array
{
    $totals = $invoice->totals();
    $rows = [];
    foreach ($payable === null ? $totals->vat : [] as $vat) {
        $rows[] = [$t['base'] . ' ' . str_replace('.', ',', $vat->vat->rate) . ' %', money($vat->base, $invoice->currency)];
        $rows[] = [$t['vat'] . ' ' . str_replace('.', ',', $vat->vat->rate) . ' %', money($vat->tax, $invoice->currency)];
    }

    return [
        'total' => money($payable ?? $totals->payable, $invoice->currency),
        'rows' => $payable === null ? $rows : [
            [$t['number'], $invoice->number],
            [$t['supplier'], $invoice->supplier->name],
            [$t['customer'], $invoice->customer->name],
        ],
    ];
}

function vat(string $value): Vat
{
    return match ($value) {
        '19', '5' => Vat::rate($value),
        'reverse' => Vat::reverseCharge(),
        'outside' => Vat::outsideScope(),
        default => Vat::rate('23'),
    };
}

/** @param list<array{string, string, string, string, string}> $lines */
function code(array $post, array $lines): string
{
    $q = static fn(string $value): string => var_export($value, true);
    $party = static function (string $key) use ($post, $q): string {
        $args = [$q(text($post, $key, 'name')), sprintf(
            'new Address(%s, %s, %s)',
            $q(text($post, $key, 'street')),
            $q(text($post, $key, 'city')),
            $q(text($post, $key, 'zip')),
        )];
        foreach (['dic', 'ico', 'icDph'] as $field) {
            if (text($post, $key, $field) !== '') {
                $args[] = $field . ': ' . $q(text($post, $key, $field));
            }
        }

        return "new Party(\n        " . implode(",\n        ", $args) . ",\n    )";
    };
    $code = "use Adruvo\\EInvoice\\EInvoice;\nuse Adruvo\\EInvoice\\Model\\{Address, Party, Vat};\n\n\$invoice = EInvoice::make()\n"
        . '    ->number(' . $q(text($post, 'number')) . ")\n";
    foreach (['issueDate' => 'issueDate', 'dueDate' => 'dueDate', 'reference' => 'orderReference'] as $field => $method) {
        if (text($post, $field) !== '') {
            $code .= "    ->$method(" . $q(text($post, $field)) . ")\n";
        }
    }
    $code .= '    ->supplier(' . $party('supplier') . ")\n    ->customer(" . $party('customer') . ")\n";
    foreach ($lines as [$name, $quantity, $unit, $price, $vat]) {
        $rate = match ($vat) {
            'reverse' => 'Vat::reverseCharge()',
            'outside' => 'Vat::outsideScope()',
            default => "Vat::rate($vat)",
        };
        $code .= sprintf("    ->addItem(%s, %s, %s, %s, %s)\n", $q($name), $q($quantity), $q($price), $rate, $q($unit));
    }
    if (text($post, 'iban') !== '') {
        $code .= '    ->payment(' . $q(text($post, 'iban')) . (text($post, 'vs') === '' ? '' : ', ' . $q(text($post, 'vs'))) . ")\n";
    }

    return rtrim($code) . ";\n\n\$xml = \$invoice->toXml();\n";
}

function create(array $post, array $t, string $lang): never
{
    $found = [];
    $lines = [];
    foreach (array_slice(array_values(is_array($post['lines'] ?? null) ? $post['lines'] : []), 0, MAX_LINES) as $i => $line) {
        $line = is_array($line) ? $line : [];
        $numbers = [];
        foreach (['quantity', 'price'] as $field) {
            $numbers[$field] = str_replace([' ', "\u{a0}", ','], ['', '', '.'], text($line, $field));
            if (preg_match('/^-?\d{1,12}(\.\d{1,8})?$/D', $numbers[$field]) !== 1) {
                $found[] = new Violation('', "lines.$i.$field", $t[$field] . ': ' . $t['notNumber'], $t[$field] . ': ' . $t['notNumber']);
            }
        }
        $vat = in_array(text($line, 'vat'), ['19', '5', 'reverse', 'outside'], true) ? text($line, 'vat') : '23';
        $lines[] = [text($line, 'name'), $numbers['quantity'], text($line, 'unit'), $numbers['price'], $vat];
    }
    $more = ['php' => code($post, $lines)];
    foreach (['issueDate', 'dueDate'] as $field) {
        $date = text($post, $field);
        if ($date !== '' && DateTimeImmutable::createFromFormat('!Y-m-d', $date)?->format('Y-m-d') !== $date) {
            $found[] = new Violation('', $field, $t['badDate'], $t['badDate']);
        }
    }
    if ($found !== []) {
        result($found, $more, $t, $lang);
    }

    $builder = EInvoice::make();
    if (text($post, 'number') !== '') {
        $builder = $builder->number(text($post, 'number'));
    }
    foreach (['issueDate', 'dueDate', 'reference' => 'orderReference'] as $field => $method) {
        $value = text($post, is_int($field) ? $method : $field);
        if ($value !== '') {
            $builder = $builder->$method($value);
        }
    }
    foreach (['supplier', 'customer'] as $key) {
        $value = static fn(string $field): ?string => text($post, $key, $field) === '' ? null : text($post, $key, $field);
        $builder = $builder->$key(new Party(
            text($post, $key, 'name'),
            new Address($value('street'), $value('city'), $value('zip')),
            dic: $value('dic'),
            ico: $value('ico'),
            icDph: $value('icDph'),
        ));
    }
    foreach ($lines as [$name, $quantity, $unit, $price, $vat]) {
        $builder = $builder->addItem($name, $quantity, $price, vat($vat), $unit);
    }
    if (text($post, 'iban') !== '') {
        $builder = $builder->payment(text($post, 'iban'), text($post, 'vs') === '' ? null : text($post, 'vs'));
    }
    try {
        $invoice = $builder->build();
    } catch (InvalidInvoice $e) {
        result($e->result->violations, $more, $t, $lang);
    }
    $checked = (new OfficialValidator(__DIR__ . '/../var/rules'))->validate($invoice);
    if ($checked->isValid()) {
        $more['xml'] = (new UblWriter())->write($invoice);
        $more['html'] = (new HtmlWriter($lang))->write($invoice);
    }
    result($checked->violations, $more + summary($invoice, $t), $t, $lang);
}

function check(string $xml, array $t, string $lang): never
{
    $more = ['php' => <<<'PHP'
        use Adruvo\EInvoice\Validation\OfficialValidator;

        $validator = new OfficialValidator('var/peppol-rules');
        $result = $validator->validateXml(file_get_contents('invoice.xml'));

        if (!$result->isValid()) {
            print_r($result->messages());
        }

        PHP];
    $own = [];
    try {
        $import = EInvoice::fromXml($xml);
        // The sum written in the document, even when it is wrong.
        $payable = $import->differences['/LegalMonetaryTotal[1]/PayableAmount[1]'] ?? $import->invoice->totals()->payable;
        $more += summary($import->invoice, $t, $payable);
        if ($import->isLossless()) { // Otherwise the page could show other sums than the document.
            $more['html'] = (new HtmlWriter($lang))->write($import->invoice);
        }
        foreach ((new SlovakValidator())->validate($import->invoice)->violations as $violation) {
            $own[$violation->rule] = $violation;
        }
    } catch (InvalidXml) {
        // The official rules below also cover documents this library does not import.
    }
    $found = (new OfficialValidator(__DIR__ . '/../var/rules'))->validateXml($xml)->violations;
    $official = array_map(static fn(Violation $v): string => $v->rule, $found);
    foreach ($found as $i => $violation) {
        $text = $own[$violation->rule] ?? $violation; // The readable text, but the official severity.
        $found[$i] = new Violation($violation->rule, $text->path, $text->sk, $text->en, $violation->severity);
    }
    foreach ($own as $rule => $violation) {
        if (str_starts_with($rule, 'EISK-') && !in_array($rule, $official, true)) {
            $found[] = $violation;
        }
    }
    result($found, $more, $t, $lang);
}

$message = static fn(string $text): array => ['state' => 'bad', 'title' => $text, 'items' => []];
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        reply($message($t['failed']));
    }
    if (isset($_POST['lines'])) {
        create($_POST, $t, $lang);
    }
    $upload = is_array($_FILES['file'] ?? null) ? $_FILES['file'] : [];
    $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
    $xml = match (true) {
        isset($_POST['example']) => (string) file_get_contents(__DIR__ . '/../example.xml'),
        $error === UPLOAD_ERR_OK && is_string($upload['tmp_name']) => (string) file_get_contents($upload['tmp_name'], length: MAX_BYTES + 1),
        default => text($_POST, 'xml'),
    };
    $lost = $_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    if ($lost || strlen($xml) > MAX_BYTES || in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        reply($message($t['big']));
    }
    check($xml, $t, $lang);
} catch (InvalidXml $e) {
    // The library explains in English; the reason is shown in the language of the page and the detail stays below it.
    $detail = $e->getMessage();
    $text = match (true) {
        str_starts_with($detail, 'Not well-formed XML') => $t['notXml'],
        str_starts_with($detail, 'DOCTYPE') => $t['doctype'],
        default => $t['notInvoice'],
    };
    reply(['items' => [['kind' => 'error', 'label' => $t['error'], 'text' => $text, 'rule' => $detail, 'path' => '']]] + $message($t['unreadable']));
} catch (Throwable $e) {
    error_log((string) $e);
    http_response_code(500);
    reply($message($t['failed']));
}
