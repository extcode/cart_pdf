<?php

declare(strict_types=1);

use Extcode\CartPdf\Report\AccessStatus;
use Extcode\CartPdf\Report\ConfigurationStatus;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use TYPO3\CMS\Reports\StatusProviderInterface;

return static function (ContainerConfigurator $containerConfigurator): void {
    // typo3/cms-reports is optional, the status providers implement one of
    // its interfaces.
    if (interface_exists(StatusProviderInterface::class)) {
        $containerConfigurator->services()
            ->defaults()
            ->autowire()
            ->autoconfigure()
            ->set(ConfigurationStatus::class)
            ->set(AccessStatus::class);
    }
};
