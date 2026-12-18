<?php

declare(strict_types=1);

use PrimeServices\LazarskiBipUpload\Analysis\IdentifierSlugBuilder;

require_once dirname(__DIR__, 3) . '/Classes/Analysis/TypeSuggestion.php';
require_once dirname(__DIR__, 3) . '/Classes/Analysis/TypeClassifier.php';
require_once dirname(__DIR__, 3) . '/Classes/Analysis/IdentifierSlugBuilder.php';

$assertions = 0;

function assertTrue(bool $condition, string $message): void
{
    global $assertions;
    if (!$condition) {
        throw new RuntimeException('Failed: ' . $message);
    }
    $assertions++;
}

assertTrue(
    IdentifierSlugBuilder::build('uchwala', 'UCHWAŁA NR 31/2026 SENATU UCZELNI ŁAZARSKIEGO z dnia 25 czerwca 2026 r. w sprawie ...') === 'uchwala-31-2026',
    'Must extract a short "type-number-year" slug from a real identifier line'
);
assertTrue(
    IdentifierSlugBuilder::build('zarzadzenie', 'Zarządzenie nr 7/2024 Rektora z dnia 3 stycznia 2024 r.') === 'zarzadzenie-7-2024',
    'Must work for the legacy zarzadzenie value too, with a lowercase "nr"'
);
assertTrue(
    IdentifierSlugBuilder::build('zarzadzenie_rektora', 'Zarządzenie nr 7/2024 Rektora z dnia 3 stycznia 2024 r.') === 'zarzadzenie-7-2024',
    'zarzadzenie_rektora must produce the same shared "zarzadzenie" page-slug prefix'
);
assertTrue(
    IdentifierSlugBuilder::build('zarzadzenie_prezydenta', 'Zarządzenie nr 9/2025 Prezydenta z dnia 1 lutego 2025 r.') === 'zarzadzenie-9-2025',
    'zarzadzenie_prezydenta must also produce the shared "zarzadzenie" page-slug prefix (issuer doesn\'t change the URL shape)'
);
assertTrue(
    IdentifierSlugBuilder::build('zarzadzenie_prezydenta_i_rektora', 'Zarządzenie nr 3/2025 Prezydenta i Rektora z dnia 1 marca 2025 r.') === 'zarzadzenie-3-2025',
    'zarzadzenie_prezydenta_i_rektora must also produce the shared "zarzadzenie" page-slug prefix'
);
assertTrue(
    IdentifierSlugBuilder::build('uchwala', 'Nr. 12 z roku 2025') === 'uchwala-12-2025',
    'The "nr" marker may have a trailing period before the number'
);

// --- program_studiow is never sluggable this way (no numbered identifier convention) ---
assertTrue(
    IdentifierSlugBuilder::build('program_studiow', 'Program studiów nr 5 z 2025 roku') === null,
    'program_studiow must never produce an identifier-style slug, regardless of text content'
);

// --- unknown/empty type ---
assertTrue(
    IdentifierSlugBuilder::build('', 'uchwała nr 1 z 2025 roku') === null,
    'An unknown/empty type must not produce a slug'
);

// --- missing number ---
assertTrue(
    IdentifierSlugBuilder::build('uchwala', 'Uchwała Senatu z dnia 25 czerwca 2026 r. w sprawie czegoś') === null,
    'Must return null when no "nr X" pattern is found'
);

// --- missing year ---
assertTrue(
    IdentifierSlugBuilder::build('uchwala', 'Uchwała nr 31 Senatu w sprawie czegoś') === null,
    'Must return null when no 4-digit year (20xx) is found'
);

// --- buildNumberYear(): concatenates number+year without a type prefix or separators ---
assertTrue(
    IdentifierSlugBuilder::buildNumberYear('uchwala', 'UCHWAŁA NR 31/2026 SENATU UCZELNI ŁAZARSKIEGO z dnia 25 czerwca 2026 r.') === '312026',
    'Must concatenate number and year with no separator, for use as a FAL subfolder name'
);
assertTrue(
    IdentifierSlugBuilder::buildNumberYear('zarzadzenie', 'Zarządzenie nr 7/2024 Rektora z dnia 3 stycznia 2024 r.') === 'rektor-72024',
    'The legacy zarzadzenie value must default to the "rektor-" authority prefix'
);
assertTrue(
    IdentifierSlugBuilder::buildNumberYear('zarzadzenie_rektora', 'Zarządzenie nr 7/2024 Rektora z dnia 3 stycznia 2024 r.') === 'rektor-72024',
    'zarzadzenie_rektora must produce a "rektor-" prefixed auto-folder name'
);
assertTrue(
    IdentifierSlugBuilder::buildNumberYear('zarzadzenie_prezydenta', 'Zarządzenie nr 9/2025 Prezydenta z dnia 1 lutego 2025 r.') === 'prezydent-92025',
    'zarzadzenie_prezydenta must produce a "prezydent-" prefixed auto-folder name'
);
assertTrue(
    IdentifierSlugBuilder::buildNumberYear('zarzadzenie_prezydenta_i_rektora', 'Zarządzenie nr 3/2025 Prezydenta i Rektora z dnia 1 marca 2025 r.') === 'prezydent-rektor-32025',
    'zarzadzenie_prezydenta_i_rektora must produce a "prezydent-rektor-" prefixed auto-folder name'
);
assertTrue(
    IdentifierSlugBuilder::buildNumberYear('uchwala', 'UCHWAŁA NR 31/2026 SENATU UCZELNI ŁAZARSKIEGO z dnia 25 czerwca 2026 r.') === '312026',
    'uchwala must never get an authority prefix (only one sub-type exists)'
);
assertTrue(
    IdentifierSlugBuilder::buildNumberYear('program_studiow', 'Program studiów nr 5 z 2025 roku') === null,
    'program_studiow must never produce an auto-folder name either'
);
assertTrue(
    IdentifierSlugBuilder::buildNumberYear('uchwala', 'Uchwała Senatu z dnia 25 czerwca 2026 r. w sprawie czegoś') === null,
    'Must return null when no "nr X" pattern is found'
);


// --- dean's order, WEiZ: identifier from the heading, kept whole, with separators ---
$deanText = '01_2026_27_Zarządzenie Dziekana WEiZ – Komisje.pdf Strona 1 z 4 Zarządzenie nr 01/2026/27 Dziekana Wydziału '
    . 'Ekonomii i Zarządzania z dnia 16 listopada 2026 r. Na podstawie zarządzenia Rektora Nr 4/2026';
assertTrue(
    IdentifierSlugBuilder::build('zarzadzenie_dziekana_weiz', $deanText) === 'zarzadzenie-dziekana-weiz-01-2026-27',
    'Dean slug must carry the type prefix and the full academic-year identifier'
);
assertTrue(
    IdentifierSlugBuilder::buildNumberYear('zarzadzenie_dziekana_weiz', $deanText) === 'dziekan-weiz-01-2026-27',
    'Dean subfolder must use the separator format'
);
assertTrue(
    IdentifierSlugBuilder::build('zarzadzenie_dziekana_weiz', 'Zarządzenie Dziekana WEiZ w sprawie komisji. Zarządzenie Rektora nr 4/2026') === null,
    'Without a number in the dean heading there must be no slug, not one built from a cited order'
);
assertTrue(
    IdentifierSlugBuilder::build('zarzadzenie_dziekana_weiz', 'zarzadzenie-nr-3-2026-dziekana-weiz.pdf') === 'zarzadzenie-dziekana-weiz-3-2026',
    'A hyphenated file name must yield the number too'
);

// --- folder follows an approved dean slug ---
assertTrue(
    IdentifierSlugBuilder::folderFromSlug('zarzadzenie_dziekana_weiz', 'zarzadzenie-dziekana-weiz-02-2026-27') === 'dziekan-weiz-02-2026-27',
    'An approved dean slug must map to its subfolder'
);
assertTrue(IdentifierSlugBuilder::folderFromSlug('zarzadzenie_rektora', 'zarzadzenie-43-2026') === null, 'Other types keep their own folder rule');
assertTrue(IdentifierSlugBuilder::folderFromSlug('zarzadzenie_dziekana_weiz', 'komisje-jakosci') === null, 'A dean slug without the prefix gives no folder');

// --- AI slug without the dean prefix gets it ---
assertTrue(
    IdentifierSlugBuilder::normalizeSlug('zarzadzenie_dziekana_weiz', 'zarzadzenie-01-2026-27') === 'zarzadzenie-dziekana-weiz-01-2026-27',
    'An AI slug missing the dean prefix must be corrected'
);
assertTrue(
    IdentifierSlugBuilder::normalizeSlug('zarzadzenie_dziekana_weiz', 'zarzadzenie-dziekana-weiz-01-2026-27') === 'zarzadzenie-dziekana-weiz-01-2026-27',
    'A correct dean slug must stay as it is'
);
assertTrue(IdentifierSlugBuilder::normalizeSlug('zarzadzenie_rektora', 'zarzadzenie-43-2026') === 'zarzadzenie-43-2026', 'Other types are untouched');

echo sprintf("%d IdentifierSlugBuilder assertions passed.\n", $assertions);
