<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Validation;

use Adruvo\EInvoice\Model\Invoice;
use Adruvo\EInvoice\Ubl\UblWriter;
use IntrAgile\EInvoicing\Validation\Severity as OfficialSeverity;
use IntrAgile\EInvoicing\Validation\Validator as Schematron;

/**
 * Complete official Peppol validation in pure PHP, together with the readable built-in checks.
 *
 * Needs PHP 8.3 and two commands:
 *     composer require intragile/php-einvoicing
 *     vendor/bin/einvoicing-rules install peppol --dir=var/peppol-rules
 */
final class OfficialValidator implements Validator
{
    private readonly Schematron $schematron;

    public function __construct(string $rulesDir, private readonly Validator $builtIn = new SlovakValidator())
    {
        $this->schematron = Schematron::peppol($rulesDir);
    }

    public function validate(Invoice $invoice): Result
    {
        $found = $this->builtIn->validate($invoice)->violations;
        $known = array_map(static fn(Violation $v): string => $v->rule, $found);
        foreach ($this->validateXml((new UblWriter())->write($invoice))->violations as $violation) {
            if (!in_array($violation->rule, $known, true)) {
                $found[] = $violation;
            }
        }

        return new Result($found);
    }

    /** Checks any UBL document, including parts this library does not import. Official messages are in English. */
    public function validateXml(string $xml): Result
    {
        $report = $this->schematron->validate($xml);
        $found = [];
        foreach ($report->findings as $finding) {
            $found[] = new Violation(
                $finding->ruleId,
                $finding->location,
                $finding->message,
                $finding->message,
                $finding->severity === OfficialSeverity::Fatal ? Severity::Error : Severity::Warning,
            );
        }
        foreach ($report->dynamicErrors as $error) {
            $found[] = new Violation($error->ruleId ?? $error->errorCode, $error->location, $error->message, $error->message);
        }

        return new Result($found);
    }
}
