<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Laravel;

use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Exception\InvalidXml;
use Adruvo\EInvoice\Validation\Validator;
use Illuminate\Console\Command;

final class ValidateCommand extends Command
{
    protected $signature = 'einvoice:validate {file : UBL XML file} {--locale=sk : sk or en}';
    protected $description = 'Check an e-invoice';

    public function handle(Validator $validator): int
    {
        $file = (string) $this->argument('file');
        $xml = is_file($file) ? (string) file_get_contents($file) : '';
        try {
            $imported = EInvoice::fromXml($xml);
        } catch (InvalidXml $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $result = $validator->validate($imported->invoice);
        foreach ($result->messages((string) $this->option('locale')) as $message) {
            $this->line($message);
        }
        foreach ($imported->differences as $path => $value) {
            $this->warn("Not supported or different: $path = $value");
        }
        $this->line($result->isValid() ? 'OK' : count($result->errors()) . ' error(s)');

        return $result->isValid() ? self::SUCCESS : self::FAILURE;
    }
}
