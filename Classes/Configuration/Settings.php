<?php

declare(strict_types=1);

namespace WerkraumMedia\CartPdfZugferd\Configuration;

/**
 * Settings of the e-invoice for one document type of cart_pdf, from
 * plugin.tx_cartpdf.<type>Pdf.zugferd.
 */
final readonly class Settings
{
    /**
     * @param array<string, string> $seller
     * @param array<string, string> $paymentMeans payment provider (or "default") => UNTDID 4461 code
     */
    public function __construct(
        public bool $enabled,
        public bool $skipWhenZeroRate,
        public array $seller,
        public array $paymentMeans,
        public int $dueDays,
        public string $paymentTerms,
    ) {}

    /**
     * @param array<array-key, mixed> $configuration
     */
    public static function fromArray(array $configuration): self
    {
        return new self(
            (bool) self::scalar($configuration, 'enable'),
            (bool) self::scalar($configuration, 'skipWhenZeroRate', '1'),
            self::strings($configuration['seller'] ?? []),
            self::strings($configuration['paymentMeans'] ?? []),
            (int) self::scalar($configuration, 'dueDays', '14'),
            self::scalar($configuration, 'paymentTerms'),
        );
    }

    public function seller(string $key): string
    {
        return $this->seller[$key] ?? '';
    }

    public function paymentMeansCode(?string $provider): string
    {
        if ($provider !== null && $provider !== '' && isset($this->paymentMeans[$provider])) {
            return $this->paymentMeans[$provider];
        }

        return $this->paymentMeans['default'] ?? '58';
    }

    /**
     * @param array<array-key, mixed> $configuration
     */
    private static function scalar(array $configuration, string $key, string $default = ''): string
    {
        $value = $configuration[$key] ?? $default;

        return is_scalar($value) ? trim((string) $value) : $default;
    }

    /**
     * @return array<string, string>
     */
    private static function strings(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $result = [];
        foreach ($values as $key => $value) {
            if (is_scalar($value)) {
                $result[(string) $key] = trim((string) $value);
            }
        }

        return $result;
    }
}
