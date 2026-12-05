<?php

declare(strict_types=1);

// Fails when an official rule that concerns Slovak companies has no Slovak wording, or a wording has no rule.
use Adruvo\EInvoice\Validation\SlovakMessages;

require __DIR__ . '/../../vendor/autoload.php';

$wrong = $rules = [];
foreach (array_slice($argv, 1) as $file) {
    $document = new DOMDocument();
    $document->load($file) ?: exit("Cannot read $file\n");
    foreach ($document->getElementsByTagNameNS('http://purl.oclc.org/dsdl/schematron', 'assert') as $assert) {
        $rule = $assert->getAttribute('id');
        $rules[$rule] = true;
        $foreign = preg_match('/^(DE|DK|FR|GR|IS|IT|NL|NO|SE)-/', $rule) === 1;
        if (!$foreign && SlovakMessages::of($rule, trim((string) preg_replace('/\s+/', ' ', $assert->textContent))) === null) {
            $wrong[] = "$rule has no Slovak wording";
        }
    }
}
foreach (array_keys((new ReflectionClassConstant(SlovakMessages::class, 'EXACT'))->getValue()) as $rule) {
    if (!isset($rules[$rule])) {
        $wrong[] = "$rule does not exist";
    }
}
echo implode("\n", $wrong), "\n", count($rules), ' rules, ', count($wrong), " wrong.\n";
exit($wrong === [] ? 0 : 1);
