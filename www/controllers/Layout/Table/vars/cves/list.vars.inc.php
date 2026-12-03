<?php
// The vulnerabilities database must not be opened when the scan is disabled (see Controllers\Cve\Vulnerability)
if (!\Controllers\Cve\Vulnerability::enabled()) {
    throw new Exception('the vulnerability scan is disabled');
}

$vulnerabilityController = new \Controllers\Cve\Vulnerability();
$reloadableTableOffset = 0;
$search = '';

// Retrieve offset from cookie if exists
if (!empty($_COOKIE['tables/cves/list/offset']) and is_numeric($_COOKIE['tables/cves/list/offset'])) {
    $reloadableTableOffset = (int) $_COOKIE['tables/cves/list/offset'];
}

// Retrieve search filter from cookie if exists
if (!empty($_COOKIE['tables/cves/list/search'])) {
    $search = \Controllers\Utils\Validate::string($_COOKIE['tables/cves/list/search']);
}

// Print all the vulnerabilities or only those with a fix available
$fixableOnly = ($_COOKIE['tables/cves/list/fixable'] ?? '') == 'true';

// Get total count of vulnerabilities (filtered if a search is active)
$reloadableTableTotalItems = $vulnerabilityController->count($search, $fixableOnly);

// If offset is out of range, reset it to 0
if ($reloadableTableOffset >= $reloadableTableTotalItems) {
    $reloadableTableOffset = 0;
}

// Get list of vulnerabilities, with offset and optional search filter
$reloadableTableContent = $vulnerabilityController->get($search, $fixableOnly, $reloadableTableOffset);

// Count total pages for the pagination
$reloadableTableTotalPages = (int) ceil($reloadableTableTotalItems / 10);

// Calculate current page number
$reloadableTableCurrentPage = (int) ceil($reloadableTableOffset / 10) + 1;

unset($vulnerabilityController);
