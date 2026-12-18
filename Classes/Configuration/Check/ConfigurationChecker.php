<?php

declare(strict_types=1);

namespace Extcode\CartPdf\Configuration\Check;

/*
 * This file is part of the package extcode/cart-pdf.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

use Composer\InstalledVersions;
use Extcode\CartPdf\Domain\Model\Dto\PdfFont;
use Extcode\CartPdf\Domain\Model\Dto\PdfLayout;
use Extcode\CartPdf\Exception\MissingFontException;
use Extcode\CartPdf\Service\PageMargins;
use Extcode\CartPdf\Service\PdfDocument;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;

/**
 * Checks the configuration of the documents of all sites the way they are
 * rendered: e.g. a font is checked by adding a page with it.
 */
final readonly class ConfigurationChecker
{
    public const FONTS_DOCUMENTATION = 'https://docs.typo3.org/p/extcode/cart-pdf/main/en-us/Administrator/Fonts/Index.html';

    public const PROTECTION_HINT = 'Use a storage which is not public, see https://docs.typo3.org/p/extcode/cart-pdf/main/en-us/Administrator/Configuration/Main/Index.html#protect-the-documents';

    public function __construct(
        private SiteFinder $siteFinder,
        private ConfigurationManagerInterface $configurationManager,
        private StorageRepository $storageRepository,
        private RequestFactory $requestFactory,
    ) {}

    /**
     * @param bool $requestProbeFile checks the access to public storage folders
     *                               with a request of a probe file to the site
     * @return list<CheckResult>
     */
    public function check(bool $requestProbeFile = true): array
    {
        $results = [$this->checkGeneratedFonts()];

        foreach ($this->siteFinder->getAllSites() as $site) {
            foreach ($this->getDocumentTypeSettings($site) as $documentType => $settings) {
                $results[] = CheckResult::fromProblems(
                    sprintf('Site "%s": %s', $site->getIdentifier(), $documentType),
                    $this->checkDocumentType($settings),
                );
                $accessResult = $this->checkAccessToStorageFolder($site, $documentType, $settings, $requestProbeFile);
                if ($accessResult !== null) {
                    $results[] = $accessResult;
                }
            }
        }

        return $results;
    }

    /**
     * The generated fonts are not needed, if all document types use fonts of
     * their fontPath, so a missing font is reported by the document types.
     */
    private function checkGeneratedFonts(): CheckResult
    {
        $title = 'Fonts of tecnickcom/tc-lib-pdf-font';
        $fontPackagePath = InstalledVersions::getInstallPath('tecnickcom/tc-lib-pdf-font');
        if (is_string($fontPackagePath) && is_file($fontPackagePath . '/target/fonts/core/helvetica.json')) {
            return new CheckResult($title, ContextualFeedbackSeverity::OK);
        }

        return new CheckResult($title, ContextualFeedbackSeverity::WARNING, [
            'The fonts have not been generated. Generate them after each composer install, see ' . self::FONTS_DOCUMENTATION,
        ]);
    }

    /**
     * The documents are rendered in the backend with the configuration of the
     * page, so the configuration of the root page of the site is checked.
     *
     * @return array<string, array<string, mixed>>
     */
    private function getDocumentTypeSettings(Site $site): array
    {
        $this->configurationManager->setRequest(
            (new ServerRequest('https://localhost/typo3/'))
                ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
                ->withQueryParams(['id' => $site->getRootPageId()])
        );
        $configuration = $this->configurationManager->getConfiguration(
            ConfigurationManagerInterface::CONFIGURATION_TYPE_FRAMEWORK,
            'CartPdf'
        );

        $documentTypeSettings = [];
        foreach ($configuration as $key => $settings) {
            if (is_string($key) && str_ends_with($key, 'Pdf') && is_array($settings) && $settings !== []) {
                $documentTypeSettings[$key] = $settings;
            }
        }

        return $documentTypeSettings;
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    private function checkDocumentType(array $settings): array
    {
        $problems = [];

        try {
            $layout = PdfLayout::createFromSettings($settings);
        } catch (\InvalidArgumentException $exception) {
            $problems[] = $exception->getMessage();
            $layout = new PdfLayout();
        }

        $font = PdfFont::createFromSettings($settings);
        if (($settings['fontPath'] ?? '') !== '' && !is_dir($font->path)) {
            $problems[] = sprintf('The fontPath "%s" does not exist.', $settings['fontPath']);
        }

        try {
            (new PdfDocument(new PageMargins(10.0, 10.0, 10.0, 10.0), $layout, $font))->addPage();
        } catch (MissingFontException $exception) {
            $problems[] = $exception->getMessage();
        }

        return [
            ...$problems,
            ...$this->checkFiles($settings),
            ...$this->checkStorageFolder($settings),
        ];
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    private function checkFiles(array $settings): array
    {
        $problems = [];
        array_walk_recursive($settings, static function (mixed $value, int|string $key) use (&$problems): void {
            if ($key !== 'file' || !is_string($value) || $value === '') {
                return;
            }

            $file = GeneralUtility::getFileAbsFileName($value);
            if ($file === '' || !is_file($file)) {
                $problems[] = sprintf('The file "%s" does not exist.', $value);
            }
        });

        return $problems;
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    private function checkStorageFolder(array $settings): array
    {
        $storageUid = (int)($settings['storageRepository'] ?? 0);
        $folderIdentifier = (string)($settings['storageFolder'] ?? '');

        $storage = $this->storageRepository->findByUid($storageUid);
        if (!$storage instanceof ResourceStorage) {
            return [sprintf('The storage %d does not exist.', $storageUid)];
        }

        if (!$storage->isWritable()) {
            return [sprintf('The storage "%s" is not writable.', $storage->getName())];
        }

        if (!$storage->hasFolder($folderIdentifier)) {
            return [sprintf('The folder "%s" does not exist in the storage "%s".', $folderIdentifier, $storage->getName())];
        }

        return [];
    }

    /**
     * The file names of the documents are their numbers, so anyone with the
     * link to one document could download the others by changing the number,
     * if the storage folder can be accessed from outside.
     *
     * A folder in a public storage can only be accessed, if the web server
     * does not deny it, which is checked by requesting a probe file.
     *
     * @param array<string, mixed> $settings
     */
    private function checkAccessToStorageFolder(Site $site, string $documentType, array $settings, bool $requestProbeFile): ?CheckResult
    {
        $title = sprintf('Site "%s": %s, access to the documents from outside', $site->getIdentifier(), $documentType);

        $storage = $this->storageRepository->findByUid((int)($settings['storageRepository'] ?? 0));
        $folderIdentifier = (string)($settings['storageFolder'] ?? '');
        if (!$storage instanceof ResourceStorage || !$storage->hasFolder($folderIdentifier)) {
            return null;
        }

        if (!$storage->isPublic()) {
            return new CheckResult($title, ContextualFeedbackSeverity::OK);
        }

        $folder = $storage->getFolder($folderIdentifier);
        $publicFolder = sprintf(
            'The documents are stored in the public storage "%s" in "%s"',
            $storage->getName(),
            '/' . ltrim((string)$storage->getPublicUrl($folder), '/')
        );

        if (!$requestProbeFile) {
            return new CheckResult($title, ContextualFeedbackSeverity::WARNING, [
                $publicFolder . '. They can be downloaded by anyone, unless the web server denies the access. ' . self::PROTECTION_HINT,
            ]);
        }

        $probeContent = bin2hex(random_bytes(16));
        $probeFile = $folder->createFile('cart-pdf-access-check-' . bin2hex(random_bytes(8)) . '.txt');
        try {
            $probeFile->setContents($probeContent);
            $url = $this->buildAbsoluteUrl($site, (string)$storage->getPublicUrl($probeFile));
            if ($url === null) {
                return new CheckResult($title, ContextualFeedbackSeverity::WARNING, [
                    $publicFolder . '. The access could not be checked, because the base of the site has no domain. ' . self::PROTECTION_HINT,
                ]);
            }

            $response = $this->requestFactory->request($url, 'GET', [
                'allow_redirects' => false,
                'http_errors' => false,
                'timeout' => 5,
            ]);
        } catch (\Throwable $exception) {
            return new CheckResult($title, ContextualFeedbackSeverity::WARNING, [
                $publicFolder . '. The access could not be checked: ' . $exception->getMessage() . ' ' . self::PROTECTION_HINT,
            ]);
        } finally {
            $probeFile->delete();
        }

        if ($response->getStatusCode() === 200 && str_contains((string)$response->getBody(), $probeContent)) {
            return new CheckResult($title, ContextualFeedbackSeverity::ERROR, [
                $publicFolder . ', which can be accessed from outside: anyone with the link to a document can download the others. ' . self::PROTECTION_HINT,
            ]);
        }

        return new CheckResult($title, ContextualFeedbackSeverity::OK);
    }

    private function buildAbsoluteUrl(Site $site, string $publicUrl): ?string
    {
        if (str_starts_with($publicUrl, 'http://') || str_starts_with($publicUrl, 'https://')) {
            return $publicUrl;
        }

        $base = $site->getBase();
        if ($base->getHost() === '') {
            return null;
        }

        return (string)$base->withPath('/' . ltrim($publicUrl, '/'))->withQuery('')->withFragment('');
    }
}
