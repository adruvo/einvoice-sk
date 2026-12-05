<?php

declare(strict_types=1);

// Fails when the official Schematron finds a fatal error that this library does not report.
chdir($argv[1]);
$missed = 0;
foreach (json_decode((string) file_get_contents('ours.json'), true) as $name => $ours) {
    $official = [];
    foreach (['CEN', 'PEPPOL'] as $set) {
        $svrl = new DOMDocument();
        $svrl->load("out-$set/$name.xml") ?: exit("No result for $name\n");
        foreach ($svrl->getElementsByTagNameNS('http://purl.oclc.org/dsdl/svrl', 'failed-assert') as $assert) {
            if ($assert->getAttribute('flag') === 'fatal') {
                $official[] = $assert->getAttribute('id');
            }
        }
    }
    if ($official !== [] && ($ours === [] || str_starts_with($name, 'ok'))) {
        $missed++;
        echo "MISSED $name: ", implode(', ', array_unique($official)), "\n";
    }
}
echo $missed === 0 ? "All official errors are covered.\n" : "$missed missed.\n";
exit($missed === 0 ? 0 : 1);
