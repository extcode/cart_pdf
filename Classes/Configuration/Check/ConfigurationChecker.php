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
use Extcode\CartPdf\Configuration\DocumentTypeConfigurations;
use Extcode\CartPdf\Configuration\SettingsArray;
use Extcode\CartPdf\Domain\Model\Dto\PdfFont;
use Extcode\CartPdf\Domain\Model\Dto\PdfLayout;
use Extcode\CartPdf\Exception\MissingFontException;
use Extcode\CartPdf\Service\PageMargins;
use Extcode\CartPdf\Service\PdfDocument;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Checks the configuration of the documents of all sites the way they are
 * rendered: e.g. a font is checked by adding a page with it. Nothing is
 * written and nothing is requested, so the check can run before a new
 * release goes live.
 */
final readonly class ConfigurationChecker
{
    public const FONTS_DOCUMENTATION = 'https://docs.typo3.org/p/extcode/cart-pdf/main/en-us/Administrator/Fonts/Index.html';

    public function __construct(
        private DocumentTypeConfigurations $documentTypeConfigurations,
        private StorageRepository $storageRepository,
    ) {}

    /**
     * @return list<CheckResult>
     */
    public function check(): array
    {
        $results = [$this->checkGeneratedFonts()];
        foreach ($this->documentTypeConfigurations->findAll() as $documentTypeConfiguration) {
            $results[] = CheckResult::fromProblems(
                $documentTypeConfiguration->getTitle(),
                $this->checkDocumentType($documentTypeConfiguration->settings),
                $this->checkFontStyles(PdfFont::createFromSettings($documentTypeConfiguration->settings)),
            );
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
     * @return list<string>
     */
    private function checkFontStyles(PdfFont $font): array
    {
        if ($font->findFile() === '') {
            return [];
        }

        $warnings = [];
        foreach (PdfFont::STYLES as $suffix) {
            if ($font->findFile($suffix) === '') {
                $warnings[] = sprintf(
                    'The fontPath "%s" contains no file "%s", the text in this style is written with the regular font.',
                    $font->path,
                    $font->family . $suffix . '.json'
                );
            }
        }

        return $warnings;
    }

    /**
     * @param array<mixed> $settings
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
        $fontPath = SettingsArray::getString($settings, 'fontPath');
        if ($fontPath !== '' && !is_dir($font->path)) {
            $problems[] = sprintf('The fontPath "%s" does not exist.', $fontPath);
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
     * @param array<mixed> $settings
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
     * @param array<mixed> $settings
     * @return list<string>
     */
    private function checkStorageFolder(array $settings): array
    {
        $storageUid = SettingsArray::getInt($settings, 'storageRepository');
        $folderIdentifier = SettingsArray::getString($settings, 'storageFolder');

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
}
