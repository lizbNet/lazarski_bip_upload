<?php

declare(strict_types=1);

namespace PrimeServices\LazarskiBipUpload\Analysis;

/**
 * Classifies a document set among the supported Polish institutional document types by
 * matching filename/text signals against real structural patterns of each type. Never forces
 * a guess: no signal found means type '' at confidence 0.
 *
 * "zarzadzenie" is further split by issuing authority - zarzadzenie_rektora,
 * zarzadzenie_prezydenta, or zarzadzenie_prezydenta_i_rektora when both are mentioned -
 * defaulting to zarzadzenie_rektora when the "zarządzenie" pattern matches but neither
 * authority keyword is found (matches this institution's most common case).
 *
 * A dean's order of the Wydział Ekonomii i Zarządzania (zarzadzenie_dziekana_weiz) is checked
 * before everything else, and only against the order's own heading ("Zarządzenie nr 01/2026/27
 * Dziekana Wydziału Ekonomii i Zarządzania", or "Zarządzenie Dziekana WEiZ" in a file name).
 * Dean's orders cite the Rektor and Senate resolutions in their body, and rector's orders talk
 * about deans all the time, so a loose keyword match would misfire in both directions.
 */
final class TypeClassifier
{
    private const PATTERNS = [
        'uchwala' => '/uchwal\w*/u',
        'zarzadzenie' => '/zarzadzeni\w*/u',
        'program_studiow' => '/(program\w*\s+studi\w*|plan\w*\s+studi\w*)/u',
    ];

    private const BOOST_PATTERNS = [
        'uchwala' => '/(\bnr\.?\s*\d+|\bsenat\w*|\brad\w*)/u',
        'program_studiow' => '/efekt\w*\s+uczeni/u',
    ];

    /**
     * Separator between heading words: whitespace in extracted text, "_" or "-" in file names.
     * The optional number token covers "nr 01/2026/27", "Nr 10(139)2020" and "nr-16-2020"; it
     * is lazy so that in a file name it stops before the "dziekana" that follows.
     */
    public const DEAN_HEADING_PREFIX = 'zarzadzeni\w*[\s_-]+(?:nr\.?[\s_-]*([0-9][0-9a-z\/()._-]*?)[\s_-]+)?dziekan\w*[\s_-]+';
    public const DEAN_WEIZ_HEADING_PATTERN = '/' . self::DEAN_HEADING_PREFIX . '(?:wydzialu[\s_-]+ekonomii[\s_-]+i[\s_-]+zarzadzania|weiz)\b/u';

    /**
     * Any "Zarządzenie [nr X] Dziekana|Rektora|Prezydenta" heading. The first one in the text
     * is the document's own (file name, then the heading on page 1); later ones are orders it
     * cites, amends or repeals.
     */
    private const ISSUER_HEADING_PATTERN = '/zarzadzeni\w*[\s_-]+(?:nr\.?[\s_-]*[0-9][0-9a-z\/()._-]*?[\s_-]+)?(dziekan|rektor|prezydent)\w*/u';

    private const PREZYDENT_PATTERN = '/\bprezydent\w*/u';
    private const REKTOR_PATTERN = '/\brektor\w*/u';

    private const BASE_CONFIDENCE = 65;
    private const BOOSTED_CONFIDENCE = 90;

    public static function classify(string ...$texts): TypeSuggestion
    {
        $folded = self::normalize(implode(' ', $texts));

        $ownIssuer = self::ownIssuer($folded);
        if ($ownIssuer === 'dziekan') {
            if (self::isOwnHeadingWeizDean($folded)) {
                return new TypeSuggestion(
                    'zarzadzenie_dziekana_weiz',
                    self::BOOSTED_CONFIDENCE,
                    'Matched the heading of an order issued by the Dean of the Wydział Ekonomii i Zarządzania.'
                );
            }

            // Another faculty's dean: there is no type for it yet, and falling through would
            // suggest zarzadzenie_rektora at high confidence (the body cites the Rektor). An
            // empty suggestion makes the editor choose.
            return new TypeSuggestion('', 0, 'Order of a dean of another faculty; no document type exists for it yet.');
        }

        foreach (self::PATTERNS as $type => $pattern) {
            if (preg_match($pattern, $folded) !== 1) {
                continue;
            }

            if ($type === 'zarzadzenie') {
                return self::classifyZarzadzenie($folded);
            }

            $confidence = self::BASE_CONFIDENCE;
            if (isset(self::BOOST_PATTERNS[$type]) && preg_match(self::BOOST_PATTERNS[$type], $folded) === 1) {
                $confidence = self::BOOSTED_CONFIDENCE;
            }

            return new TypeSuggestion(
                $type,
                $confidence,
                sprintf('Matched "%s" naming pattern in the document text.', $type)
            );
        }

        return new TypeSuggestion('', 0, 'No recognizable Polish document-type signal was found.');
    }

    private static function classifyZarzadzenie(string $folded): TypeSuggestion
    {
        $hasPrezydent = preg_match(self::PREZYDENT_PATTERN, $folded) === 1;
        $hasRektor = preg_match(self::REKTOR_PATTERN, $folded) === 1;

        if ($hasPrezydent && $hasRektor) {
            return new TypeSuggestion(
                'zarzadzenie_prezydenta_i_rektora',
                self::BOOSTED_CONFIDENCE,
                'Matched "zarzadzenie" naming pattern, issued jointly by the Prezydent and Rektor.'
            );
        }
        if ($hasPrezydent) {
            return new TypeSuggestion(
                'zarzadzenie_prezydenta',
                self::BOOSTED_CONFIDENCE,
                'Matched "zarzadzenie" naming pattern, issued by the Prezydent.'
            );
        }
        if ($hasRektor) {
            return new TypeSuggestion(
                'zarzadzenie_rektora',
                self::BOOSTED_CONFIDENCE,
                'Matched "zarzadzenie" naming pattern, issued by the Rektor.'
            );
        }

        return new TypeSuggestion(
            'zarzadzenie_rektora',
            self::BASE_CONFIDENCE,
            'Matched "zarzadzenie" naming pattern; no issuing authority keyword found, defaulting to Rektor.'
        );
    }

    /**
     * True when the first issuer heading in the text is a WEiZ dean's: a rector's order that
     * repeals "Zarządzenie nr 3/2026 Dziekana WEiZ" stays a rector's order, and a dean's order
     * citing "zarządzenia Rektora nr 4/2026" further down stays a dean's order.
     */
    /**
     * 'dziekan', 'rektor', 'prezydent' from the first issuer heading in the text, or null.
     */
    private static function ownIssuer(string $folded): ?string
    {
        return preg_match(self::ISSUER_HEADING_PATTERN, $folded, $issuer) === 1 ? $issuer[1] : null;
    }

    private static function isOwnHeadingWeizDean(string $folded): bool
    {
        if (preg_match(self::ISSUER_HEADING_PATTERN, $folded, $issuer, PREG_OFFSET_CAPTURE) !== 1 || $issuer[1][0] !== 'dziekan') {
            return false;
        }
        $offset = $issuer[0][1];

        return preg_match(self::DEAN_WEIZ_HEADING_PATTERN, $folded, $dean, PREG_OFFSET_CAPTURE, $offset) === 1
            && $dean[0][1] === $offset;
    }

    /**
     * Lower-cased, diacritics folded: the form every pattern in this class is written against.
     * Public so IdentifierSlugBuilder can read the dean heading with the same rules.
     */
    public static function normalize(string $text): string
    {
        return self::foldDiacritics(mb_strtolower($text, 'UTF-8'));
    }

    private static function foldDiacritics(string $text): string
    {
        static $map = [
            'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n',
            'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
        ];

        return strtr($text, $map);
    }
}
