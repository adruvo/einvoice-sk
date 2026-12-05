<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Validation;

use Adruvo\EInvoice\Model\Invoice;
use Adruvo\EInvoice\Ubl\UblReader;
use Adruvo\EInvoice\Ubl\UblWriter;
use IntrAgile\EInvoicing\Schematron\CompiledRuleSetWriter;
use IntrAgile\EInvoicing\Schematron\Compiler;
use IntrAgile\EInvoicing\Schematron\RuleSet;
use IntrAgile\EInvoicing\Validation\Severity as OfficialSeverity;
use IntrAgile\EInvoicing\Validation\Validator as Schematron;

/**
 * Complete official Peppol validation in pure PHP, together with the readable built-in checks.
 *
 * Needs PHP 8.3 and two commands:
 *     composer require intragile/php-einvoicing:~1.3.0
 *     vendor/bin/einvoice-rules var/peppol-rules
 */
final class OfficialValidator implements Validator
{
    public const RELEASE = '3.1.0';

    private const URL = 'https://raw.githubusercontent.com/OpenPEPPOL/peppol-bis-invoice-3/' . self::RELEASE . '/rules/sch/';

    /** SHA-256 of the official files. */
    private const FILES = [
        'CEN-EN16931-UBL' => 'a292cf3f33688432e37aa66da1d03aaacb4eaecbdd8ad6040f30e6310d4634d5',
        'PEPPOL-EN16931-UBL' => '6436303f7a2c1a4bf5eddd5c89fb0c60e2d563cd725f2ab12b2fd5ad98680ad6',
    ];

    /** Slovak wording of the official rules about totals. */
    private const SLOVAK = [
        'BR-CO-10' => 'Súčet riadkov nesedí so sumami jednotlivých riadkov.',
        'BR-CO-11' => 'Súčet zliav nesedí s jednotlivými zľavami na faktúre.',
        'BR-CO-12' => 'Súčet príplatkov nesedí s jednotlivými príplatkami na faktúre.',
        'BR-CO-13' => 'Suma bez DPH sa musí rovnať súčtu riadkov mínus zľavy plus príplatky.',
        'BR-CO-14' => 'Celková DPH sa musí rovnať súčtu DPH za jednotlivé sadzby.',
        'BR-CO-15' => 'Suma s DPH sa musí rovnať sume bez DPH plus DPH.',
        'BR-CO-16' => 'Suma na úhradu sa musí rovnať sume s DPH mínus zaplatená suma plus zaokrúhlenie.',
        'BR-CO-17' => 'DPH za sadzbu sa musí rovnať základu krát sadzba, zaokrúhlene na dve desatinné miesta.',
        'BR-CO-18' => 'Vo faktúre chýba rozpis DPH.',
        'BR-S-08' => 'Základ DPH za sadzbu nesedí so súčtom riadkov, príplatkov a zliav s touto sadzbou.',
        'BR-S-09' => 'DPH za sadzbu sa musí rovnať základu krát sadzba.',
        'PEPPOL-EN16931-R120' => 'Suma riadka sa musí rovnať množstvu krát cena plus príplatky mínus zľavy.',
    ];

    private readonly Schematron $schematron;

    public function __construct(string $rulesDir, private readonly Validator $builtIn = new SlovakValidator())
    {
        $rules = [];
        foreach (array_keys(self::FILES) as $name) {
            $file = self::path($rulesDir, $name);
            if (!is_file($file)) {
                throw new \RuntimeException(sprintf('Peppol rules are missing. Run: vendor/bin/einvoice-rules %s', $rulesDir));
            }
            $rules[] = RuleSet::fromFile($file);
        }
        $this->schematron = new Schematron(['ubl' => $rules, 'cii' => $rules]);
    }

    /** Downloads the official rules from OpenPeppol. Their licence does not allow us to include them. */
    public static function install(string $rulesDir): void
    {
        if (!is_dir($rulesDir) && !mkdir($rulesDir, 0o777, true)) {
            throw new \RuntimeException(sprintf('Cannot create "%s".', $rulesDir));
        }
        foreach (self::FILES as $name => $hash) {
            $source = file_get_contents(self::URL . $name . '.sch');
            if ($source === false || hash('sha256', $source) !== $hash) {
                throw new \RuntimeException(sprintf('Could not download the official rules %s.', $name));
            }
            // The compiler does not know format-integer(). Both expressions give a number below 89 as two digits.
            $source = str_replace(
                "format-integer(xs:integer(\$base) mod 89, '00')",
                'substring(string(100 + (xs:integer($base) mod 89)), 2)',
                $source,
            );
            CompiledRuleSetWriter::write(
                Compiler::compileString($source, $name . '.sch', strtolower($name), self::RELEASE),
                self::path($rulesDir, $name),
                'OpenPeppol BIS Billing ' . self::RELEASE . ', do not redistribute',
            );
        }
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

    /** Checks any UBL invoice, including parts this library does not import. Most official messages are in English. */
    public function validateXml(string $xml): Result
    {
        $report = $this->schematron->validate((new UblReader())->unwrap($xml));
        $found = [];
        foreach ($report->findings as $finding) {
            $found[] = new Violation(
                $finding->ruleId,
                $finding->location,
                self::SLOVAK[$finding->ruleId] ?? $finding->message,
                $finding->message,
                $finding->severity === OfficialSeverity::Fatal ? Severity::Error : Severity::Warning,
            );
        }
        foreach ($report->dynamicErrors as $error) {
            $found[] = new Violation($error->ruleId ?? $error->errorCode, $error->location, $error->message, $error->message);
        }

        return new Result($found);
    }

    private static function path(string $dir, string $name): string
    {
        return $dir . '/' . strtolower($name) . '-' . self::RELEASE . '.php';
    }
}
