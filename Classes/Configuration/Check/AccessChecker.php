<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Configuration\Check;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Extcode\CartPdf\Configuration\DocumentTypeConfiguration;
use Extcode\CartPdf\Configuration\DocumentTypeConfigurations;
use Extcode\CartPdf\Configuration\SettingsArray;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * Checks whether the documents can be downloaded from outside. The file names
 * of the documents are their numbers, so anyone with the link to one document
 * could download the others by changing the number.
 *
 * A probe file is stored in the folder of the documents and requested via the
 * base URL of the site: at the public URL of the storage and, for a local
 * storage, at the path of the file below the public directory, which the web
 * server delivers whether the storage is public or not.
 *
 * Other domains, aliases, symbolic links or a CDN are not checked, so the
 * check is a hint for common configurations, not a guarantee.
 */
final readonly class AccessChecker
{
    public const PROTECTION_DOCUMENTATION = 'https://docs.typo3.org/p/extcode/cart-pdf/main/en-us/Administrator/Configuration/Main/Index.html#protect-the-documents';

    public function __construct(
        private DocumentTypeConfigurations $documentTypeConfigurations,
        private StorageRepository $storageRepository,
        private RequestFactory $requestFactory,
    ) {}

    /**
     * @return list<CheckResult>
     */
    public function check(): array
    {
        $results = [];
        foreach ($this->documentTypeConfigurations->findAll() as $documentTypeConfiguration) {
            $results[] = $this->checkDocumentType($documentTypeConfiguration);
        }

        return $results;
    }

    private function checkDocumentType(DocumentTypeConfiguration $documentTypeConfiguration): CheckResult
    {
        $title = $documentTypeConfiguration->getTitle();
        $settings = $documentTypeConfiguration->settings;

        $storage = $this->storageRepository->findByUid(SettingsArray::getInt($settings, 'storageRepository'));
        $folderIdentifier = SettingsArray::getString($settings, 'storageFolder');
        if (!$storage instanceof ResourceStorage || !$storage->hasFolder($folderIdentifier)) {
            return new CheckResult($title, ContextualFeedbackSeverity::WARNING, [
                'The storage folder does not exist, check the configuration with the command cart_pdf:check.',
            ]);
        }

        $probeContent = bin2hex(random_bytes(16));
        $probeFile = $storage->getFolder($folderIdentifier)
            ->createFile('cart-pdf-access-check-' . bin2hex(random_bytes(8)) . '.txt');
        try {
            $probeFile->setContents($probeContent);

            return $this->requestProbeFile($title, $documentTypeConfiguration->site, $storage, $probeFile, $probeContent);
        } finally {
            $probeFile->delete();
        }
    }

    private function requestProbeFile(
        string $title,
        Site $site,
        ResourceStorage $storage,
        FileInterface $probeFile,
        string $probeContent,
    ): CheckResult {
        $isLocal = $storage->getDriverType() === 'Local';
        if (!$isLocal && !$storage->isPublic()) {
            return new CheckResult($title, ContextualFeedbackSeverity::WARNING, [
                sprintf('The access to the storage "%s" can not be checked, it is not in the local file system.', $storage->getName()),
            ]);
        }

        $urlPaths = [];
        if ($storage->isPublic()) {
            $urlPaths[] = '/' . ltrim((string)$storage->getPublicUrl($probeFile), '/');
        }
        if ($isLocal) {
            $urlPaths[] = $this->getUrlPathInPublicDirectory($probeFile->getForLocalProcessing(false));
        }
        $urlPaths = array_values(array_unique(array_filter($urlPaths)));

        if ($urlPaths === []) {
            return new CheckResult($title, ContextualFeedbackSeverity::OK);
        }

        $base = $site->getBase();
        if ($base->getHost() === '') {
            return new CheckResult($title, ContextualFeedbackSeverity::WARNING, [
                'The access can not be checked, because the base of the site has no domain. ' . $this->getHint($urlPaths),
            ]);
        }

        foreach ($urlPaths as $urlPath) {
            $url = (string)$base->withPath($urlPath)->withQuery('')->withFragment('');
            try {
                $response = $this->requestFactory->request($url, 'GET', [
                    'allow_redirects' => false,
                    'http_errors' => false,
                    'timeout' => 5,
                ]);
            } catch (\Throwable $exception) {
                return new CheckResult($title, ContextualFeedbackSeverity::WARNING, [
                    'The access could not be checked: ' . $exception->getMessage() . ' ' . $this->getHint($urlPaths),
                ]);
            }

            if ($response->getStatusCode() === 200 && str_contains((string)$response->getBody(), $probeContent)) {
                return new CheckResult($title, ContextualFeedbackSeverity::ERROR, [
                    sprintf(
                        'The documents can be downloaded from outside at "%s": anyone with the link to a document can download the others. Protect them, see %s',
                        dirname($url) . '/',
                        self::PROTECTION_DOCUMENTATION
                    ),
                ]);
            }
        }

        return new CheckResult($title, ContextualFeedbackSeverity::OK);
    }

    /**
     * Returns an empty string for a file outside of the public directory.
     */
    private function getUrlPathInPublicDirectory(string $file): string
    {
        $publicPath = realpath(Environment::getPublicPath());
        $realFile = realpath($file);
        if ($publicPath === false || $realFile === false || !str_starts_with($realFile, $publicPath . '/')) {
            return '';
        }

        return substr($realFile, strlen($publicPath));
    }

    /**
     * @param list<string> $urlPaths
     */
    private function getHint(array $urlPaths): string
    {
        return sprintf(
            'The documents can be downloaded at "%s", unless the web server denies the access. Protect them, see %s',
            dirname($urlPaths[0]) . '/',
            self::PROTECTION_DOCUMENTATION
        );
    }
}
