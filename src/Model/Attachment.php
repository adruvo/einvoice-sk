<?php

declare(strict_types=1);

namespace Adruvo\EInvoice\Model;

final class Attachment
{
    private const TYPES = [
        'pdf' => 'application/pdf',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'csv' => 'text/csv',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
    ];

    /**
     * @param string      $data base64
     * @param string|null $id   defaults to the file name
     */
    public function __construct(
        public readonly string $filename,
        public readonly string $data,
        public readonly string $mimeType,
        public readonly ?string $description = null,
        public readonly ?string $id = null,
    ) {}

    /** @param string $content raw content of the file; the type is taken from the file extension */
    public static function fromContent(string $filename, string $content, ?string $description = null): self
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $type = self::TYPES[$extension]
            ?? throw new \InvalidArgumentException('Peppol allows only pdf, png, jpg, csv, xlsx and ods attachments.');

        return new self(basename($filename), base64_encode($content), $type, $description);
    }

    public static function fromFile(string $path, ?string $description = null): self
    {
        $content = is_file($path) ? file_get_contents($path) : false;
        if ($content === false) {
            throw new \InvalidArgumentException(sprintf('Cannot read "%s".', $path));
        }

        return self::fromContent($path, $content, $description);
    }

    public function content(): string
    {
        return (string) base64_decode($this->data, true);
    }

    public function isAllowed(): bool
    {
        return in_array($this->mimeType, self::TYPES, true);
    }
}
