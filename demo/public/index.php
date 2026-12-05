<?php

declare(strict_types=1);

use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Exception\InvalidXml;
use Adruvo\EInvoice\Validation\OfficialValidator;
use Adruvo\EInvoice\Validation\Severity;
use Adruvo\EInvoice\Validation\SlovakValidator;
use Adruvo\EInvoice\Validation\Violation;

require __DIR__ . '/../vendor/autoload.php';

const MAX_BYTES = 5_000_000;

header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$texts = [
    'sk' => [
        'title' => 'Kontrola eFaktúry', 'intro' => 'Vložte XML faktúry a zistíte, či spĺňa pravidlá Peppol BIS Billing 3.0 a slovenské pravidlá pre rok 2027.',
        'file' => 'Vyberte súbor XML', 'paste' => 'Alebo vložte obsah', 'check' => 'Skontrolovať', 'example' => 'Vyskúšať na ukážke',
        'private' => 'Faktúru neukladáme. Po kontrole sa zahodí.', 'ok' => 'Faktúra je v poriadku', 'warn' => 'Faktúra je platná, má však upozornenia',
        'bad' => 'Faktúra má chyby', 'error' => 'Chyba', 'warning' => 'Upozornenie', 'number' => 'Číslo', 'supplier' => 'Dodávateľ', 'customer' => 'Odberateľ',
        'total' => 'Na úhradu', 'empty' => 'Vyberte súbor alebo vložte XML.', 'big' => 'Súbor je väčší ako 5 MB.', 'unreadable' => 'Toto nie je faktúra vo formáte UBL',
        'failed' => 'Kontrola zlyhala. Skúste to znova neskôr.', 'rules' => 'Oficiálne pravidlá Peppol', 'legal' => 'Výsledok nie je daňové poradenstvo.', 'other' => 'English',
    ],
    'en' => [
        'title' => 'E-invoice check', 'intro' => 'Add the XML of an invoice to see whether it meets Peppol BIS Billing 3.0 and the Slovak rules for 2027.',
        'file' => 'Choose an XML file', 'paste' => 'Or paste the content', 'check' => 'Check', 'example' => 'Try an example',
        'private' => 'We do not store the invoice. It is discarded after the check.', 'ok' => 'The invoice is correct', 'warn' => 'The invoice is valid but has warnings',
        'bad' => 'The invoice has errors', 'error' => 'Error', 'warning' => 'Warning', 'number' => 'Number', 'supplier' => 'Supplier', 'customer' => 'Customer',
        'total' => 'Amount due', 'empty' => 'Choose a file or paste the XML.', 'big' => 'The file is larger than 5 MB.', 'unreadable' => 'This is not a UBL invoice',
        'failed' => 'The check failed. Try again later.', 'rules' => 'Official Peppol rules', 'legal' => 'The result is not tax advice.', 'other' => 'Slovensky',
    ],
];
$lang = ($_GET['lang'] ?? '') === 'en' ? 'en' : 'sk';
$t = $texts[$lang];
$h = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE);

$xml = '';
$message = null;
$found = null;
$invoice = null;
$payable = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $upload = is_array($_FILES['file'] ?? null) ? $_FILES['file'] : [];
    $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
    if (isset($_POST['example'])) {
        $xml = (string) file_get_contents(__DIR__ . '/../example.xml');
    } elseif ($error === UPLOAD_ERR_OK && is_string($upload['tmp_name'])) {
        $xml = (string) file_get_contents($upload['tmp_name'], length: MAX_BYTES + 1);
    } elseif ($error === UPLOAD_ERR_NO_FILE) {
        $xml = is_string($_POST['xml'] ?? null) ? trim($_POST['xml']) : '';
    }
    $tooBig = strlen($xml) > MAX_BYTES || in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
        || ($_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0);
    if ($tooBig) {
        $message = $t['big'];
        $xml = '';
    } elseif ($xml === '') {
        $message = $t['empty'];
    } else {
        try {
            $own = [];
            try {
                $import = EInvoice::fromXml($xml);
                $invoice = $import->invoice;
                // The sum written in the document, even when it is wrong.
                $payable = $import->differences['/LegalMonetaryTotal[1]/PayableAmount[1]'] ?? $invoice->totals()->payable;
                foreach ((new SlovakValidator())->validate($invoice)->violations as $violation) {
                    $own[$violation->rule] = $violation;
                }
            } catch (InvalidXml) {
                // The official rules below also cover documents this library does not import.
            }
            $found = (new OfficialValidator(__DIR__ . '/../var/rules'))->validateXml($xml)->violations;
            $official = array_map(static fn($v): string => $v->rule, $found);
            foreach ($found as $i => $violation) {
                $text = $own[$violation->rule] ?? $violation; // The readable text, but the official severity.
                $found[$i] = new Violation($violation->rule, $text->path, $text->sk, $text->en, $violation->severity);
            }
            foreach ($own as $rule => $violation) {
                if (str_starts_with($rule, 'EISK-') && !in_array($rule, $official, true)) {
                    $found[] = $violation;
                }
            }
            usort($found, static fn($a, $b): int => ($a->severity === Severity::Error ? 0 : 1) <=> ($b->severity === Severity::Error ? 0 : 1));
        } catch (InvalidXml $e) {
            $found = null;
            $message = $t['unreadable'] . ': ' . $e->getMessage();
        } catch (Throwable $e) {
            error_log((string) $e);
            $found = null;
            $message = $t['failed'];
        }
    }
}
$errors = array_filter($found ?? [], static fn($v): bool => $v->severity === Severity::Error);
$state = $errors !== [] ? 'bad' : ($found === [] ? 'ok' : 'warn');
?>
<!doctype html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $t['title'] ?> - EInvoiceSK</title>
<meta name="description" content="<?= $h($t['intro']) ?>">
<style>
:root { color-scheme: light dark; --bg: #f6f7f9; --card: #fff; --text: #18212f; --soft: #5a6678; --line: #d9dee6; --main: #1652c9; --on: #fff; --ok: #14713d; --warn: #8a5300; --bad: #b3261e; }
@media (prefers-color-scheme: dark) { :root { --bg: #10151d; --card: #19202b; --text: #e8ecf2; --soft: #a3afc0; --line: #323c4b; --main: #8db4ff; --on: #0c1a33; --ok: #6fd399; --warn: #f0b659; --bad: #ff9a91; } }
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: var(--text); font: 1rem/1.55 system-ui, sans-serif; }
main, header, footer { max-width: 46rem; margin: 0 auto; padding: 0 1.25rem; }
header { display: flex; justify-content: space-between; align-items: center; padding-block: 1.25rem; }
header strong { font-size: 1.05rem; }
a { color: var(--main); }
h1 { font-size: clamp(1.7rem, 5vw, 2.3rem); line-height: 1.2; margin: 1.5rem 0 .5rem; }
p { margin: 0 0 1rem; }
.soft { color: var(--soft); font-size: .925rem; }
form, .result { background: var(--card); border: 1px solid var(--line); border-radius: .75rem; padding: 1.25rem; margin: 1.5rem 0; }
label { display: block; font-weight: 600; margin-bottom: .4rem; }
input[type=file], textarea { width: 100%; font: inherit; color: inherit; background: var(--bg); border: 1px solid var(--line); border-radius: .5rem; padding: .7rem; margin-bottom: 1.1rem; }
textarea { font: .85rem/1.5 ui-monospace, Consolas, monospace; min-height: 8rem; resize: vertical; }
button { font: inherit; font-weight: 600; min-height: 2.75rem; padding: .5rem 1.25rem; border-radius: .5rem; border: 1px solid var(--main); background: var(--main); color: var(--on); cursor: pointer; }
button.plain { background: none; color: var(--main); }
.actions { display: flex; flex-wrap: wrap; gap: .75rem; margin-bottom: 1rem; }
:focus-visible { outline: 3px solid var(--main); outline-offset: 2px; }
.result h2 { margin: 0 0 1rem; font-size: 1.3rem; }
.ok h2 { color: var(--ok); } .warn h2 { color: var(--warn); } .bad h2 { color: var(--bad); }
dl { display: grid; grid-template-columns: max-content 1fr; gap: .25rem 1rem; margin: 0; }
dt { color: var(--soft); } dd { margin: 0; overflow-wrap: anywhere; }
ul { list-style: none; margin: 1.25rem 0 0; padding: 0; }
li { border-top: 1px solid var(--line); padding: .9rem 0; overflow-wrap: anywhere; }
li:last-child { padding-bottom: 0; }
li b.error { color: var(--bad); } li b.warning { color: var(--warn); }
code { font-size: .85rem; color: var(--soft); }
footer { padding-block: 1rem 2.5rem; }
</style>
</head>
<body>
<header><strong>EInvoiceSK</strong><a href="?lang=<?= $lang === 'sk' ? 'en' : 'sk' ?>" lang="<?= $lang === 'sk' ? 'en' : 'sk' ?>"><?= $t['other'] ?></a></header>
<main>
<h1><?= $t['title'] ?></h1>
<p><?= $t['intro'] ?></p>
<?php if ($message !== null) { ?>
<section class="result bad" role="alert"><h2><?= $h($message) ?></h2></section>
<?php } elseif ($found !== null) { ?>
<section class="result <?= $state ?>" role="status">
<h2><?= $t[$state] ?></h2>
<?php if ($invoice !== null) { ?>
<dl>
<dt><?= $t['number'] ?></dt><dd><?= $h($invoice->number) ?></dd>
<dt><?= $t['supplier'] ?></dt><dd><?= $h($invoice->supplier->name) ?></dd>
<dt><?= $t['customer'] ?></dt><dd><?= $h($invoice->customer->name) ?></dd>
<dt><?= $t['total'] ?></dt><dd><?= $h($payable . ' ' . $invoice->currency) ?></dd>
</dl>
<?php } ?>
<?php if ($found !== []) { ?>
<ul>
<?php foreach ($found as $item) {
    $kind = $item->severity === Severity::Error ? 'error' : 'warning'; ?>
<li><b class="<?= $kind ?>"><?= $t[$kind] ?>:</b> <?= $h((string) preg_replace('/^\[[^\]]+\]\s*-?\s*/', '', $item->message($lang))) ?><br><code><?= $h($item->rule . ' · ' . preg_replace('/\b(ubl|cac|cbc):|\[1\]/', '', $item->path)) ?></code></li>
<?php } ?>
</ul>
<?php } ?>
</section>
<?php } ?>
<form method="post" enctype="multipart/form-data" action="?lang=<?= $lang ?>">
<label for="file"><?= $t['file'] ?></label>
<input type="file" id="file" name="file" accept=".xml,application/xml,text/xml">
<label for="xml"><?= $t['paste'] ?></label>
<textarea id="xml" name="xml" spellcheck="false" placeholder="&lt;Invoice&gt;..."></textarea>
<div class="actions"><button><?= $t['check'] ?></button><button class="plain" name="example" value="1"><?= $t['example'] ?></button></div>
<p class="soft" style="margin:0"><?= $t['private'] ?></p>
</form>
</main>
<footer class="soft"><?= $t['rules'] ?> <?= OfficialValidator::RELEASE ?>. <?= $t['legal'] ?> <a href="https://github.com/adruvo/einvoice-sk">GitHub</a></footer>
</body>
</html>
