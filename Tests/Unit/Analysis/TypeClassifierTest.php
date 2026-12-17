<?php

declare(strict_types=1);

use PrimeServices\LazarskiBipUpload\Analysis\TypeClassifier;

require_once dirname(__DIR__, 3) . '/Classes/Analysis/TypeSuggestion.php';
require_once dirname(__DIR__, 3) . '/Classes/Analysis/TypeClassifier.php';

$assertions = 0;

function assertTrue(bool $condition, string $message): void
{
    global $assertions;
    if (!$condition) {
        throw new RuntimeException('Failed: ' . $message);
    }
    $assertions++;
}

// --- uchwała, boosted by "nr" + "senatu" ---
$result = TypeClassifier::classify('Uchwała nr 15 2024 Senatu Uczelni w sprawie zmian');
assertTrue($result->type === 'uchwala', 'Must classify as uchwala');
assertTrue($result->confidence === 90, 'Boost pattern (nr + senat) must raise confidence to 90');

// --- uchwała without boost signals, lower confidence ---
$result = TypeClassifier::classify('uchwala o zmianie regulaminu');
assertTrue($result->type === 'uchwala', 'Must still classify as uchwala without boost words');
assertTrue($result->confidence === 65, 'No boost pattern must leave confidence at base level (65)');

// --- zarządzenie Rektora: split by issuing authority ---
$result = TypeClassifier::classify('Zarzadzenie Rektora ws. organizacji roku akademickiego');
assertTrue($result->type === 'zarzadzenie_rektora', 'Must classify as zarzadzenie_rektora when "rektor" is mentioned');
assertTrue($result->confidence === 90, 'A recognized issuing authority must raise confidence to 90');

// --- zarządzenie Prezydenta ---
$result = TypeClassifier::classify('Zarzadzenie Prezydenta Uczelni Lazarskiego ws. oplat');
assertTrue($result->type === 'zarzadzenie_prezydenta', 'Must classify as zarzadzenie_prezydenta when only "prezydent" is mentioned');
assertTrue($result->confidence === 90, 'A recognized issuing authority must raise confidence to 90');

// --- zarządzenie Prezydenta i Rektora: both authorities mentioned ---
$result = TypeClassifier::classify('Zarzadzenie Prezydenta i Rektora Uczelni Lazarskiego ws. czegos');
assertTrue($result->type === 'zarzadzenie_prezydenta_i_rektora', 'Must classify as the joint sub-type when both authorities are mentioned');
assertTrue($result->confidence === 90, 'Both authorities mentioned must also count as a confidence boost');

// --- zarządzenie with no issuing authority keyword at all: defaults to Rektora, base confidence ---
$result = TypeClassifier::classify('Zarzadzenie w sprawie czegos bez wskazania organu');
assertTrue($result->type === 'zarzadzenie_rektora', 'No issuing authority keyword must default to zarzadzenie_rektora');
assertTrue($result->confidence === 65, 'No issuing authority keyword must leave confidence at base level (65)');

// --- program studiów, no "nr" required ---
$result = TypeClassifier::classify('Program studiow kierunek Informatyka 2024');
assertTrue($result->type === 'program_studiow', 'Must classify as program_studiow');

// --- diacritic-folded matching: "uchwała" (real diacritics) must match the same as "uchwala" ---
$result = TypeClassifier::classify('UCHWAŁA Senatu nr 3');
assertTrue($result->type === 'uchwala', 'Diacritics and case must be folded before matching');
assertTrue($result->confidence === 90, 'Boost detection must also work after diacritic folding');

// --- no signal at all: never force a guess ---
$result = TypeClassifier::classify('raport finansowy za rok 2023');
assertTrue($result->type === '', 'No recognizable signal must yield an empty (unknown) type');
assertTrue($result->confidence === 0, 'Unknown type must carry zero confidence');

// --- multiple text sources combined (filename + extracted text) ---
$result = TypeClassifier::classify('dokument.docx', 'w sprawie planu studiow drugiego stopnia');
assertTrue($result->type === 'program_studiow', 'Signal in a later text argument must still be found');


// --- dean's order, WEiZ: real heading of order 01/2026/27 (letterhead first, cites the Rektor) ---
$deanSample = 'kontakt@lazarski.edu.pl www.lazarski.pl ul. Świeradowska 43 Strona 1 z 4 '
    . 'Zarządzenie nr 01/2026/27 Dziekana Wydziału Ekonomii i Zarządzania z dnia 16 listopada 2026 r. '
    . 'w sprawie powołania Wydziałowych Komisji ds. Jakości Kształcenia. Na podstawie zarządzenia Rektora '
    . 'nr 4/2026 oraz uchwały Senatu zarządza się, co następuje';
$result = TypeClassifier::classify('01_2026_27_Zarządzenie Dziekana WEiZ – Komisje ds. Jakości Kształcenia.pdf', $deanSample);
assertTrue($result->type === 'zarzadzenie_dziekana_weiz', 'A WEiZ dean heading must win over the Rektor and uchwała mentions in the body');
assertTrue($result->confidence === 90, 'A matched dean heading must be high confidence');

// --- dean's order, WEiZ: file name only (scan without a text layer) ---
$result = TypeClassifier::classify('01_2026_27_Zarządzenie Dziekana WEiZ – Komisje ds. Jakości Kształcenia.pdf');
assertTrue($result->type === 'zarzadzenie_dziekana_weiz', '"Zarządzenie Dziekana WEiZ" in a file name must be enough');
$result = TypeClassifier::classify('zarzadzenie-nr-3-2026-dziekana-weiz-ula-z-dnia-1-12-2026.pdf');
assertTrue($result->type === 'zarzadzenie_dziekana_weiz', 'A hyphenated file name with a number before "dziekana" must match');

// --- legacy number format "Nr 10(139)2020" with the full faculty name ---
$result = TypeClassifier::classify('Zarządzenie Nr 10(139)2020 Dziekana Wydziału Ekonomii i Zarządzania Uczelni Łazarskiego z dnia 22 czerwca 2020r.');
assertTrue($result->type === 'zarzadzenie_dziekana_weiz', 'The "10(139)2020" number format must not break the heading match');

// --- negative: rector's order that talks about deans a lot (43/2026 on production) ---
$result = TypeClassifier::classify('Zarządzenie nr 43/2026 Rektora Akademii Łazarskiego z dnia 24 listopada 2026 r. W sprawie nadania '
    . '„Procedury dyplomowania" Listę promotorów przygotowuje Prodziekan. Termin określa Komunikat Dziekana. '
    . 'Decyzję podejmuje Dziekan Wydziału Ekonomii i Zarządzania.');
assertTrue($result->type === 'zarzadzenie_rektora', 'Dean mentions in a rector\'s order body must not make it a dean\'s order');

// --- negative: Prezydent fee order naming WEiZ ---
$result = TypeClassifier::classify('Zarządzenie nr 18/2023 Prezydenta Uczelni Łazarskiego w sprawie wysokości opłat czesnego dla studentów '
    . 'rozpoczynających studia na Wydziale Ekonomii i Zarządzania');
assertTrue($result->type === 'zarzadzenie_prezydenta', 'The faculty name alone must not make it a dean\'s order');

// --- another faculty's dean: no type, even though the body cites the Rektor ---
$result = TypeClassifier::classify('Zarządzenie Nr 10(139)2020 Dziekana Wydziału Prawa i Administracji Uczelni Łazarskiego. '
    . 'Działając na podstawie § 45 Statutu oraz zarządzenia Rektora');
assertTrue($result->type === '' && $result->confidence === 0, 'A WPiA dean\'s order must get no suggested type, not zarzadzenie_rektora');
$result = TypeClassifier::classify('zarzadzenie-nr-16-2020-dziekana-wm-ula-z-dnia-22-09-2020.pdf');
assertTrue($result->type === '', 'A WM dean\'s order known only by its file name must get no suggested type');

// --- negative: rector's order that repeals a WEiZ dean's order ---
$result = TypeClassifier::classify('Zarządzenie nr 50/2026 Rektora Akademii Łazarskiego w sprawie uchylenia '
    . 'Zarządzenia nr 3/2026 Dziekana Wydziału Ekonomii i Zarządzania');
assertTrue($result->type === 'zarzadzenie_rektora', 'A dean heading cited inside a rector\'s order must not change its type');

// --- dean's order without a file name signal, citing a rector's order later ---
$result = TypeClassifier::classify('scan.pdf', 'Zarządzenie nr 02/2026/27 Dziekana WEiZ z dnia 1 grudnia 2026 r. '
    . 'Na podstawie Zarządzenia nr 4/2026 Rektora Akademii Łazarskiego');
assertTrue($result->type === 'zarzadzenie_dziekana_weiz', 'The document\'s own (first) heading must decide');

echo sprintf("%d TypeClassifier assertions passed.\n", $assertions);
