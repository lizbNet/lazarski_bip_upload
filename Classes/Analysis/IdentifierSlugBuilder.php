<?php

declare(strict_types=1);

namespace PrimeServices\LazarskiBipUpload\Analysis;

/**
 * Builds a short "type-number-year" slug candidate (e.g. "uchwala-31-2026") straight from a
 * document's identifier line ("... NR 31/2026 ... z dnia 25 czerwca 2026 r. ..."), instead of
 * transliterating the full (often long) descriptive title. Used as a heuristic-only counterpart
 * to the AI-generated slug, so a short slug is still produced when no API key is configured.
 *
 * The page-slug prefix is shared across all zarzadzenie_* sub-types (issuing authority doesn't
 * change the URL shape); the auto-generated FAL subfolder name (buildNumberYear()) does encode
 * the authority, since that's the whole point of splitting the type in the first place - see
 * FOLDER_PREFIXES.
 *
 * Dean's orders (zarzadzenie_dziekana_weiz) are numbered per academic year ("nr 01/2026/27"),
 * so they keep the whole identifier, with separators: slug "zarzadzenie-dziekana-weiz-01-2026-27",
 * subfolder "dziekan-weiz-01-2026-27". The number is read from the order's own heading only,
 * never from the first "nr" anywhere in the text, which is usually a cited document.
 */
final class IdentifierSlugBuilder
{
    private const TYPE_SLUGS = [
        'uchwala' => 'uchwala',
        'zarzadzenie' => 'zarzadzenie', // legacy value, kept for sets classified before the split
        'zarzadzenie_rektora' => 'zarzadzenie',
        'zarzadzenie_prezydenta' => 'zarzadzenie',
        'zarzadzenie_prezydenta_i_rektora' => 'zarzadzenie',
    ];

    private const FOLDER_PREFIXES = [
        'uchwala' => '',
        'zarzadzenie' => 'rektor-', // legacy value defaults to the same authority as the base type below
        'zarzadzenie_rektora' => 'rektor-',
        'zarzadzenie_prezydenta' => 'prezydent-',
        'zarzadzenie_prezydenta_i_rektora' => 'prezydent-rektor-',
    ];

    private const DEAN_WEIZ_TYPE = 'zarzadzenie_dziekana_weiz';
    private const DEAN_WEIZ_SLUG_PREFIX = 'zarzadzenie-dziekana-weiz-';
    private const DEAN_WEIZ_FOLDER_PREFIX = 'dziekan-weiz-';

    /**
     * @return string|null null if the type isn't slug-able (e.g. program_studiow, unknown) or
     *         no "nr X" + a 4-digit year could both be found in the text
     */
    public static function build(string $type, string $text): ?string
    {
        if ($type === self::DEAN_WEIZ_TYPE) {
            $identifier = self::extractDeanIdentifier($text);

            return $identifier !== null ? self::DEAN_WEIZ_SLUG_PREFIX . $identifier : null;
        }

        $typeSlug = self::TYPE_SLUGS[$type] ?? null;
        $components = self::extractNumberAndYear($type, $text);
        if ($typeSlug === null || $components === null) {
            return null;
        }

        return sprintf('%s-%s-%s', $typeSlug, $components[0], $components[1]);
    }

    /**
     * Same "nr X" + year extraction as build(), concatenated without a type-slug prefix (e.g.
     * "312026" for uchwała, "rektor-312026" / "prezydent-312026" / "prezydent-rektor-312026" for
     * the zarządzenie sub-types) - used as an auto-generated FAL destination subfolder name, so
     * a set's files land in a per-document-number folder rather than one flat folder shared by
     * every uchwała/zarządzenie ever confirmed.
     *
     * @return string|null null under the same conditions as build()
     */
    public static function buildNumberYear(string $type, string $text): ?string
    {
        if ($type === self::DEAN_WEIZ_TYPE) {
            $identifier = self::extractDeanIdentifier($text);

            return $identifier !== null ? self::DEAN_WEIZ_FOLDER_PREFIX . $identifier : null;
        }

        $components = self::extractNumberAndYear($type, $text);
        if ($components === null) {
            return null;
        }

        return (self::FOLDER_PREFIXES[$type] ?? '') . $components[0] . $components[1];
    }

    /**
     * The subfolder that belongs to an (editor-approved) slug, for types whose folder follows
     * the slug: "zarzadzenie-dziekana-weiz-01-2026-27" -> "dziekan-weiz-01-2026-27". Lets the
     * review screen's suggestion pick up the editor's slug correction. null for other types or
     * a slug without the expected prefix.
     */
    public static function folderFromSlug(string $type, string $slug): ?string
    {
        if ($type !== self::DEAN_WEIZ_TYPE || !str_starts_with($slug, self::DEAN_WEIZ_SLUG_PREFIX)) {
            return null;
        }
        $identifier = substr($slug, strlen(self::DEAN_WEIZ_SLUG_PREFIX));

        return preg_match('/^[a-z0-9][a-z0-9-]*$/', $identifier) === 1 ? self::DEAN_WEIZ_FOLDER_PREFIX . $identifier : null;
    }

    /**
     * Puts the type prefix on an AI-generated slug that left it out ("zarzadzenie-01-2026-27"
     * for a dean's order would collide with a rector's order of the same number). Other types
     * and slugs that already carry the prefix are returned unchanged.
     */
    public static function normalizeSlug(string $type, string $slug): string
    {
        if ($type !== self::DEAN_WEIZ_TYPE || str_starts_with($slug, self::DEAN_WEIZ_SLUG_PREFIX)) {
            return $slug;
        }
        if (preg_match('/^zarzadzenie-(\d.*)$/', $slug, $matches) === 1) {
            return self::DEAN_WEIZ_SLUG_PREFIX . $matches[1];
        }

        return $slug;
    }

    /**
     * "01-2026-27" from "Zarządzenie nr 01/2026/27 Dziekana Wydziału Ekonomii i Zarządzania":
     * the number token of the dean heading, split on anything that isn't a letter or digit.
     * null when the heading carries no number (e.g. only "Zarządzenie Dziekana WEiZ" in a file
     * name) - no guess from other "nr" mentions.
     */
    private static function extractDeanIdentifier(string $text): ?string
    {
        // The file name usually comes first and often has no number ("Zarządzenie Dziekana WEiZ
        // - Komisje.pdf"), so take the first heading occurrence that does carry one.
        preg_match_all(TypeClassifier::DEAN_WEIZ_HEADING_PATTERN, TypeClassifier::normalize($text), $matches);
        foreach ($matches[1] ?? [] as $numberToken) {
            $parts = preg_split('/[^a-z0-9]+/', $numberToken, -1, PREG_SPLIT_NO_EMPTY);
            if ($parts !== false && $parts !== []) {
                return implode('-', $parts);
            }
        }

        return null;
    }

    /**
     * @return array{0: string, 1: string}|null [number, year] or null if the type isn't
     *         slug-able or no "nr X" + a 4-digit year could both be found in the text
     */
    private static function extractNumberAndYear(string $type, string $text): ?array
    {
        if (!isset(self::TYPE_SLUGS[$type])) {
            return null;
        }

        if (preg_match('/\bnr\.?\s*(\d+)/iu', $text, $numberMatch) !== 1) {
            return null;
        }

        if (preg_match('/\b(20\d{2})\b/u', $text, $yearMatch) !== 1) {
            return null;
        }

        return [$numberMatch[1], $yearMatch[1]];
    }
}
