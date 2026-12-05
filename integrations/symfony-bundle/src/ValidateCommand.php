<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Bundle;

use Adruvo\EInvoice\EInvoice;
use Adruvo\EInvoice\Exception\InvalidXml;
use Adruvo\EInvoice\Validation\Validator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('einvoice:validate', 'Check an e-invoice')]
final class ValidateCommand extends Command
{
    public function __construct(private readonly Validator $validator)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::REQUIRED, 'UBL XML file');
        $this->addOption('locale', null, InputOption::VALUE_REQUIRED, 'sk or en', 'sk');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = (string) $input->getArgument('file');
        $xml = is_file($file) ? (string) file_get_contents($file) : '';
        try {
            $imported = EInvoice::fromXml($xml);
        } catch (InvalidXml $e) {
            $output->writeln($e->getMessage(), OutputInterface::OUTPUT_RAW);

            return self::FAILURE;
        }
        $result = $this->validator->validate($imported->invoice);
        $output->writeln($result->messages((string) $input->getOption('locale')), OutputInterface::OUTPUT_RAW);
        foreach ($imported->differences as $path => $value) {
            $output->writeln("Not supported or different: $path = $value", OutputInterface::OUTPUT_RAW);
        }
        $output->writeln($result->isValid() ? 'OK' : count($result->errors()) . ' error(s)');

        return $result->isValid() ? self::SUCCESS : self::FAILURE;
    }
}
