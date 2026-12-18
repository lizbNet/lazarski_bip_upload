<?php

declare(strict_types=1);

use PrimeServices\LazarskiBipUpload\Domain\Model\DocumentSet;
use PrimeServices\LazarskiBipUpload\Service\AutoFolderResolver;

$vendorAutoload = null;
for ($dir = __DIR__; $dir !== ($parent = dirname($dir)); $dir = $parent) {
    if (is_file($dir . '/vendor/autoload.php')) {
        $vendorAutoload = $dir . '/vendor/autoload.php';
        break;
    }
}
require_once $vendorAutoload;

$assertions = 0;

function assertTrue(bool $condition, string $message): void
{
    global $assertions;
    if (!$condition) {
        throw new RuntimeException('Failed: ' . $message);
    }
    $assertions++;
}

function makeSet(string $suggested, string $approved = '', bool $include = true): DocumentSet
{
    $set = new DocumentSet();
    $set->setSuggestedAutoFolder($suggested);
    $set->setApprovedAutoFolder($approved);
    $set->setIncludeAutoFolder($include);

    return $set;
}

// --- untouched set: the suggestion is used ---
$set = makeSet('rektor-432026');
assertTrue(AutoFolderResolver::effectiveName($set) === 'rektor-432026', 'With no override the suggestion must be the effective name');
assertTrue(AutoFolderResolver::finalFolderIdentifier($set, '/dokumenty/zarzadzenia/') === '/dokumenty/zarzadzenia/rektor-432026/', 'Suggestion must be appended to the base folder');

// --- editor override wins over the (wrong) suggestion ---
$set = makeSet('rektor-252026', 'rektor-272026');
assertTrue(AutoFolderResolver::resolve($set) === 'rektor-272026', 'An editor override must replace the suggested name');

// --- no suggestion at all (set 33 on production): the editor can still type one ---
$set = makeSet('', 'rektor-432026');
assertTrue(AutoFolderResolver::finalFolderIdentifier($set, '/dokumenty/zarzadzenia') === '/dokumenty/zarzadzenia/rektor-432026/', 'A typed name must work even without a suggestion, and the base folder must not need a trailing slash');

// --- nothing suggested, nothing typed: base folder untouched ---
$set = makeSet('');
assertTrue(AutoFolderResolver::finalFolderIdentifier($set, '/dokumenty/zarzadzenia/') === '/dokumenty/zarzadzenia/', 'No name at all must leave the base folder as it is');

// --- checkbox off: no subfolder, even with a suggestion and an override ---
$set = makeSet('rektor-432026', 'rektor-442026', false);
assertTrue(AutoFolderResolver::resolve($set) === '', 'Unchecking the box must switch the subfolder off');
assertTrue(AutoFolderResolver::effectiveName($set) === 'rektor-442026', 'The input must still show the override while the box is off, so re-checking it restores the name');

// --- sanitizing: one path segment, no traversal ---
assertTrue(AutoFolderResolver::sanitize('../../etc') === 'etc', 'Dots and slashes must be stripped');
assertTrue(AutoFolderResolver::sanitize(' dziekan-weiz-01-2026-27 ') === 'dziekan-weiz-01-2026-27', 'A valid name must survive unchanged apart from trimming');
assertTrue(AutoFolderResolver::sanitize('zarządzenie 1/2026') === 'zarzdzenie12026', 'Spaces, slashes and diacritics must be dropped');
$set = makeSet('', '../secret');
assertTrue(AutoFolderResolver::finalFolderIdentifier($set, '/dokumenty/') === '/dokumenty/secret/', 'A stored override must be sanitized again before use');


// --- dean's order: the suggestion follows the (corrected) slug ---
$set = new DocumentSet();
$set->setSuggestedType('zarzadzenie_dziekana_weiz');
$set->setSuggestedSlug('zarzadzenie-dziekana-weiz-01-2026-27');
$set->setSuggestedAutoFolder('dziekan-weiz-01-2026-27');
$set->setApprovedSlug('zarzadzenie-dziekana-weiz-02-2026-27');
assertTrue(AutoFolderResolver::suggest($set) === 'dziekan-weiz-02-2026-27', 'An editor\'s slug correction must carry over to the dean subfolder');
$set->setApprovedAutoFolder('dziekan-weiz-inny');
assertTrue(AutoFolderResolver::resolve($set) === 'dziekan-weiz-inny', 'An explicit override still wins over the slug-derived name');

// --- other types ignore the slug ---
$set = new DocumentSet();
$set->setSuggestedType('zarzadzenie_rektora');
$set->setApprovedSlug('zarzadzenie-43-2026');
$set->setSuggestedAutoFolder('rektor-252026');
assertTrue(AutoFolderResolver::suggest($set) === 'rektor-252026', 'Non-dean types keep the analysis-time suggestion');

echo sprintf("%d AutoFolderResolver assertions passed.\n", $assertions);
