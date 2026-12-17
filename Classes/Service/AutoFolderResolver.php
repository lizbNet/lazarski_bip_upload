<?php

declare(strict_types=1);

namespace PrimeServices\LazarskiBipUpload\Service;

use PrimeServices\LazarskiBipUpload\Analysis\IdentifierSlugBuilder;
use PrimeServices\LazarskiBipUpload\Domain\Model\DocumentSet;

/**
 * Decides the per-document FAL subfolder (e.g. "rektor-312026") appended to the approved base
 * folder at publish time. One place for the rule, used by both the review screen's final-path
 * preview and DocumentSetPublisher, so the two can't drift apart.
 *
 * The editor can override the suggested name on the review form. An empty override means
 * "follow the suggestion", so a set the editor never touched keeps tracking it; the checkbox
 * (includeAutoFolder) is what switches the subfolder off entirely.
 */
final class AutoFolderResolver
{
    /**
     * The name the review form prefills. For types whose folder follows the slug (the dean's
     * orders), it is derived from the current slug, so an editor's slug correction carries over;
     * otherwise it is the analysis-time suggestion.
     */
    public static function suggest(DocumentSet $documentSet): string
    {
        $type = $documentSet->getApprovedType() !== '' ? $documentSet->getApprovedType() : $documentSet->getSuggestedType();
        $slug = $documentSet->getApprovedSlug() !== '' ? $documentSet->getApprovedSlug() : $documentSet->getSuggestedSlug();
        $fromSlug = IdentifierSlugBuilder::folderFromSlug($type, $slug);

        return self::sanitize($fromSlug ?? $documentSet->getSuggestedAutoFolder());
    }

    /**
     * The name shown in the review form's input: the editor's override, else the suggestion.
     */
    public static function effectiveName(DocumentSet $documentSet): string
    {
        $approved = self::sanitize($documentSet->getApprovedAutoFolder());

        return $approved !== '' ? $approved : self::suggest($documentSet);
    }

    /**
     * The subfolder actually used at publish time, or '' for none.
     */
    public static function resolve(DocumentSet $documentSet): string
    {
        if (!$documentSet->isIncludeAutoFolder()) {
            return '';
        }

        return self::effectiveName($documentSet);
    }

    /**
     * Base folder plus the resolved subfolder, with exactly one trailing slash when a subfolder
     * is added; the base folder is returned untouched when there is none.
     */
    public static function finalFolderIdentifier(DocumentSet $documentSet, string $baseFolderIdentifier): string
    {
        $subfolder = self::resolve($documentSet);
        if ($subfolder === '') {
            return $baseFolderIdentifier;
        }

        return rtrim($baseFolderIdentifier, '/') . '/' . $subfolder . '/';
    }

    /**
     * A single path segment: letters, digits, hyphens and underscores only. Anything else
     * (slashes, dots, spaces, diacritics) is dropped, so an editor's input can never climb out
     * of the base folder or create nested folders.
     */
    public static function sanitize(string $name): string
    {
        return (string)preg_replace('/[^A-Za-z0-9_-]/', '', trim($name));
    }
}
