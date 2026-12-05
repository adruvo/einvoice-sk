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

    private const BILLING = 'https://raw.githubusercontent.com/OpenPEPPOL/peppol-bis-invoice-3/' . self::RELEASE . '/rules/sch/';
    private const SELF_BILLING = 'https://docs.peppol.eu/poacc/self-billing/3.0/2026-Q4/files/';

    /** Address and SHA-256 of the official files. */
    private const FILES = [
        'CEN-EN16931-UBL' => [self::BILLING, 'a292cf3f33688432e37aa66da1d03aaacb4eaecbdd8ad6040f30e6310d4634d5'],
        'PEPPOL-EN16931-UBL' => [self::BILLING, '6436303f7a2c1a4bf5eddd5c89fb0c60e2d563cd725f2ab12b2fd5ad98680ad6'],
        'PEPPOL-EN16931-UBL-SB' => [self::SELF_BILLING, '4a6f5df7e6369661505aa93c03bcc252c732aa4f54d0ed89b6d5138098f74eb0'],
    ];

    /** @var array<string, Schematron> */
    private array $schematron = [];

    public function __construct(private readonly string $rulesDir, private readonly Validator $builtIn = new SlovakValidator())
    {
        $this->rules('PEPPOL-EN16931-UBL');
    }

    /** Downloads the official rules from OpenPeppol. Their licence does not allow us to include them. */
    public static function install(string $rulesDir): void
    {
        if (!is_dir($rulesDir) && !mkdir($rulesDir, 0o777, true)) {
            throw new \RuntimeException(sprintf('Cannot create "%s".', $rulesDir));
        }
        foreach (self::FILES as $name => [$url, $hash]) {
            $source = file_get_contents($url . $name . '.sch');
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

    /** Checks any UBL invoice, including parts this library does not import. Only the national rules of other countries stay in English. */
    public function validateXml(string $xml): Result
    {
        $xml = (new UblReader())->unwrap($xml);
        $selfBilled = preg_match('/<(?:[\w.-]+:)?CustomizationID[^>]*>[^<]*:poacc:selfbilling:/', $xml) === 1;
        $report = $this->rules($selfBilled ? 'PEPPOL-EN16931-UBL-SB' : 'PEPPOL-EN16931-UBL')->validate($xml);
        $found = [];
        foreach ($report->findings as $finding) {
            $found[] = new Violation(
                $finding->ruleId,
                $finding->location,
                SlovakMessages::of($finding->ruleId, $finding->message) ?? $finding->message,
                $finding->message,
                $finding->severity === OfficialSeverity::Fatal ? Severity::Error : Severity::Warning,
            );
        }
        foreach ($report->dynamicErrors as $error) {
            $found[] = new Violation($error->ruleId ?? $error->errorCode, $error->location, $error->message, $error->message);
        }

        return new Result($found);
    }

    private function rules(string $peppol): Schematron
    {
        if (!isset($this->schematron[$peppol])) {
            $rules = [];
            foreach (['CEN-EN16931-UBL', $peppol] as $name) {
                $file = self::path($this->rulesDir, $name);
                if (!is_file($file)) {
                    throw new \RuntimeException(sprintf('Peppol rules are missing. Run: vendor/bin/einvoice-rules %s', $this->rulesDir));
                }
                $rules[] = RuleSet::fromFile($file);
            }
            $this->schematron[$peppol] = new Schematron(['ubl' => $rules, 'cii' => $rules]);
        }

        return $this->schematron[$peppol];
    }

    private static function path(string $dir, string $name): string
    {
        return $dir . '/' . strtolower($name) . '-' . self::RELEASE . '.php';
    }
}
