<?php

declare(strict_types=1);

// Fails when OfficialValidator and the reference processor (Saxon) do not report the same rules.
use Adruvo\EInvoice\Validation\OfficialValidator;

require __DIR__ . '/../../vendor/autoload.php';

[, $work, $rules] = $argv;
$validator = new OfficialValidator($rules);
$different = 0;
$files = glob("$work/in/*.xml") ?: exit("No documents\n");
foreach ($files as $file) {
    $expected = [];
    foreach (['CEN', 'PEPPOL'] as $set) {
        $svrl = new DOMDocument();
        $svrl->load("$work/out-$set/" . basename($file)) ?: exit("No result for $file\n");
        foreach ($svrl->getElementsByTagNameNS('http://purl.oclc.org/dsdl/svrl', 'failed-assert') as $assert) {
            $expected[] = $assert->getAttribute('id');
        }
    }
    $actual = array_map(static fn($v): string => $v->rule, $validator->validateXml((string) file_get_contents($file))->violations);
    sort($expected);
    sort($actual);
    if ($actual !== $expected) {
        $different++;
        echo basename($file), ': expected ', implode(', ', $expected), ' got ', implode(', ', $actual), "\n";
    }
}
echo count($files), " documents, $different different.\n";
exit($different === 0 ? 0 : 1);
