<?php

declare(strict_types=1);

use Adruvo\EInvoice\Html\HtmlWriter;
use Adruvo\EInvoice\Validation\OfficialValidator;

require __DIR__ . '/../vendor/autoload.php';

// The readable invoice opens as a local page with the same policy, so its style is allowed by its hash.
$style = base64_encode(hash('sha256', HtmlWriter::STYLE, true));
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'sha256-$style'; script-src 'self'; font-src 'self'; connect-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$lang = ($_GET['lang'] ?? '') === 'en' ? 'en' : 'sk';
$other = $lang === 'sk' ? 'en' : 'sk';
$t = (require __DIR__ . '/../texts.php')[$lang];
$h = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE);
$file = static fn(string $name): string => $name . '?v=' . filemtime(__DIR__ . '/' . $name);
$icon = static fn(string $path): string => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . $path . '"/></svg>';

$field = static function (string $label, string $name, string $path, string $value, string $more = '', string $class = '') use ($h): string {
    return sprintf(
        '<label class="field %s"><span>%s</span><input name="%s" data-path="%s" value="%s" autocomplete="off" %s><small></small></label>',
        $class,
        $h($label),
        $name,
        $path,
        $h($value),
        $more,
    );
};
$select = static function (string $label, string $name, string $path, array $options) use ($h): string {
    $html = '';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . $h((string) $value) . '">' . $h($text) . '</option>';
    }

    return sprintf('<label class="field"><span>%s</span><select name="%s" data-path="%s">%s</select><small></small></label>', $h($label), $name, $path, $html);
};
$party = static function (string $key, array $values) use ($field, $t): string {
    $html = '';
    $paths = ['street' => 'address.street', 'city' => 'address.city', 'zip' => 'address.postalCode'];
    foreach ($values as $name => $value) {
        $html .= $field(
            $t[$name],
            "{$key}[$name]",
            $key . '.' . ($paths[$name] ?? $name),
            $value,
            in_array($name, ['ico', 'dic'], true) ? 'inputmode="numeric"' : '',
            in_array($name, ['name', 'icDph', 'street'], true) ? 'wide' : '',
        );
    }

    return $html;
};
$units = ['ks', 'hod', 'deň', 'mes', 'kg', 'm', 'm2', 'km', 'l', 'paušál'];
?>
<!doctype html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $t['title'] ?> - EInvoiceSK</title>
<meta name="description" content="<?= $h($t['intro']) ?>">
<link rel="canonical" href="https://efaktura.adruvo.eu/<?= $lang === 'en' ? '?lang=en' : '' ?>">
<link rel="alternate" hreflang="sk" href="https://efaktura.adruvo.eu/">
<link rel="alternate" hreflang="en" href="https://efaktura.adruvo.eu/?lang=en">
<link rel="icon" href="icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= $file('style.css') ?>">
<script src="<?= $file('theme.js') ?>"></script>
<script src="<?= $file('app.js') ?>" defer></script>
</head>
<body data-lang="<?= $lang ?>" data-failed="<?= $h($t['failed']) ?>" data-copied="<?= $t['copied'] ?>" data-big="<?= $t['big'] ?>" data-waiting="<?= $t['waiting'] ?>">
<header>
<span class="logo"><?= $icon('M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8zM14 3v5h5M9 14.5l2 2 4-4') ?></span>
<div><h1><?= $t['title'] ?></h1><p><?= $t['intro'] ?></p></div>
<nav>
<a class="tool" href="<?= $other === 'en' ? '?lang=en' : './' ?>" hreflang="<?= $other ?>" lang="<?= $other ?>" aria-label="<?= $other === 'en' ? 'EN, English' : 'SK, slovensky' ?>"><?= strtoupper($other) ?></a>
<button class="tool" type="button" id="theme" aria-label="<?= $t['theme'] ?>"><?= $icon('M20 14.5A8 8 0 0 1 9.5 4 8 8 0 1 0 20 14.5z') ?></button>
</nav>
</header>
<main>
<section class="card">
<div class="switch" role="group" aria-label="<?= $t['title'] ?>">
<button type="button" data-mode="create" aria-pressed="true"><?= $t['create'] ?></button>
<button type="button" data-mode="check" aria-pressed="false"><?= $t['check'] ?></button>
</div>

<form id="create">
<fieldset><legend><?= $t['invoice'] ?></legend><div class="grid">
<?= $field($t['number'], 'number', 'number', date('Y') . '0001') ?>
<?= $field($t['reference'], 'reference', 'buyerReference', 'OBJ-42') ?>
<?= $field($t['issue'], 'issueDate', 'issueDate', date('Y-m-d'), 'type="date"') ?>
<?= $field($t['due'], 'dueDate', 'dueDate', date('Y-m-d', strtotime('+14 days')), 'type="date"') ?>
</div></fieldset>
<div class="pair">
<fieldset><legend><?= $t['supplier'] ?></legend><div class="grid">
<?= $party('supplier', ['name' => 'Dodávateľ s.r.o.', 'ico' => '12345678', 'dic' => '2020000004', 'icDph' => 'SK2020000004', 'street' => 'Hlavná 1', 'city' => 'Košice', 'zip' => '04001']) ?>
</div></fieldset>
<fieldset><legend><?= $t['customer'] ?></legend><div class="grid">
<?= $party('customer', ['name' => 'Odberateľ a.s.', 'ico' => '87654321', 'dic' => '2020000015', 'icDph' => 'SK2020000015', 'street' => 'Dlhá 5', 'city' => 'Žilina', 'zip' => '01001']) ?>
</div></fieldset>
</div>
<fieldset><legend><?= $t['lines'] ?></legend>
<div id="lines"><div class="line">
<?= $field($t['item'], 'lines[0][name]', 'lines.0.name', $lang === 'sk' ? 'Tvorba webu' : 'Web development', '', 'wide') ?>
<?= $field($t['quantity'], 'lines[0][quantity]', 'lines.0.quantity', '1', 'inputmode="decimal"') ?>
<?= $select($t['unit'], 'lines[0][unit]', 'lines.0.unit', array_combine($units, $units)) ?>
<?= $field($t['price'], 'lines[0][price]', 'lines.0.price', '500', 'inputmode="decimal"') ?>
<?= $select($t['vat'], 'lines[0][vat]', 'lines.0.vat', ['23' => '23 %', '19' => '19 %', '5' => '5 %', 'reverse' => $t['reverse'], 'outside' => $t['outside']]) ?>
<button type="button" class="remove" aria-label="<?= $t['remove'] ?>" hidden><?= $icon('M6 6l12 12M18 6L6 18') ?></button>
</div></div>
<button type="button" class="quiet" id="add"><?= $icon('M12 5v14M5 12h14') ?><?= $t['add'] ?></button>
</fieldset>
<fieldset><legend><?= $t['payment'] ?></legend><div class="grid">
<?= $field($t['iban'], 'iban', 'payment.iban', 'SK31 1200 0000 1987 4263 7541', '', 'phone-wide') ?>
<?= $field($t['vs'], 'vs', 'payment.reference', date('Y') . '0001', 'inputmode="numeric"', 'phone-wide') ?>
</div></fieldset>
</form>

<form id="check" hidden>
<label class="drop"><input type="file" accept=".xml,application/xml,text/xml"><?= $icon('M12 16V4M7 9l5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3') ?><strong><?= $t['drop'] ?></strong><span id="filename"><?= $t['choose'] ?></span></label>
<label class="field"><span><?= $t['paste'] ?></span><textarea name="xml" rows="9" spellcheck="false" placeholder="&lt;Invoice&gt;"></textarea></label>
<button type="button" class="quiet" id="example"><?= $t['example'] ?></button>
</form>
<p class="private"><?= $icon('M6 11h12v9H6zM9 11V8a3 3 0 0 1 6 0v3') ?><?= $t['private'] ?></p>
</section>

<section class="card result" id="result" data-state="wait">
<div class="status" role="status"><span class="badge"><?= $icon('M5 12.5l4.5 4.5L19 7.5') ?><?= $icon('M12 6.5v7M12 17.5v.01') ?></span><h2><?= $t['checking'] ?></h2></div>
<p class="total" hidden><span><?= $t['total'] ?></span><strong></strong></p>
<div class="switch" role="tablist" aria-label="<?= $t['result'] ?>">
<button type="button" role="tab" id="tab-items" aria-controls="items" aria-selected="true"><?= $t['result'] ?></button>
<button type="button" role="tab" id="tab-xml" aria-controls="xml" aria-selected="false" tabindex="-1"><?= $t['xml'] ?></button>
<button type="button" role="tab" id="tab-php" aria-controls="php" aria-selected="false" tabindex="-1"><?= $t['php'] ?></button>
</div>
<div id="items" role="tabpanel" aria-labelledby="tab-items"><p class="fine" hidden><?= $t['okText'] ?></p><ul></ul><dl></dl></div>
<div id="xml" role="tabpanel" aria-labelledby="tab-xml" hidden><pre tabindex="0" hidden></pre><p class="empty"><?= $t['fix'] ?></p></div>
<div id="php" role="tabpanel" aria-labelledby="tab-php" hidden><pre tabindex="0"></pre></div>
<div class="actions"><button type="button" class="main" id="download" disabled><?= $icon('M12 4v12M7 11l5 5 5-5M5 20h14') ?><?= $t['download'] ?></button><button type="button" class="quiet" id="view" hidden><?= $t['view'] ?></button><button type="button" class="quiet" id="copy" hidden><?= $t['copy'] ?></button></div>
</section>
</main>
<a class="bar" href="#result"><span></span><strong></strong></a>
<footer><span><?= $t['rules'] ?> <?= OfficialValidator::RELEASE ?>. <?= $t['legal'] ?></span><a href="https://github.com/adruvo/einvoice-sk"><?= $t['package'] ?></a></footer>
</body>
</html>
