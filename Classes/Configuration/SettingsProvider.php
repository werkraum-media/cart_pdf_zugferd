<?php

declare(strict_types=1);

namespace WerkraumMedia\CartPdfZugferd\Configuration;

use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;

/**
 * Reads the settings from the TypoScript of cart_pdf, so they are available
 * wherever cart_pdf renders its documents (order finish, backend module).
 */
final readonly class SettingsProvider
{
    public function __construct(
        private ConfigurationManagerInterface $configurationManager,
    ) {}

    public function forPdfType(string $pdfType): Settings
    {
        $configuration = $this->configurationManager->getConfiguration(
            ConfigurationManagerInterface::CONFIGURATION_TYPE_FRAMEWORK,
            'CartPdf',
        );

        $typeConfiguration = $configuration[$pdfType . 'Pdf'] ?? [];
        $zugferd = is_array($typeConfiguration) ? ($typeConfiguration['zugferd'] ?? []) : [];

        return Settings::fromArray(is_array($zugferd) ? $zugferd : []);
    }
}
