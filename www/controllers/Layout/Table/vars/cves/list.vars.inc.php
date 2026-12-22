<?php
// The vulnerabilities database must not be opened when the scan is disabled (see Controllers\Cve\Vulnerability)
if (!\Controllers\Cve\Vulnerability::enabled()) {
    throw new Exception('the vulnerability scan is disabled');
}

$vulnerabilityController = new \Controllers\Cve\Vulnerability();
$reloadableTableOffset = 0;
$search = '';
$level = null;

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

// Print only the vulnerabilities of a severity level (see the severity labels of the table)
if (isset($_COOKIE['tables/cves/list/level']) and in_array($_COOKIE['tables/cves/list/level'], ['0', '1', '2', '3', '4'], true)) {
    $level = (int) $_COOKIE['tables/cves/list/level'];
}

// Number of vulnerabilities found (search and fix available filters) by severity level, for the labels of the table
$levels = $vulnerabilityController->countByLevel($search, $fixableOnly);

// Total count of vulnerabilities, of the severity level filtered if any
$reloadableTableTotalItems = $level === null ? array_sum($levels) : ($levels[$level] ?? 0);

// If offset is out of range, reset it to 0
if ($reloadableTableOffset >= $reloadableTableTotalItems) {
    $reloadableTableOffset = 0;
}

// Get list of vulnerabilities, with offset and optional filters
$reloadableTableContent = $vulnerabilityController->get($search, $fixableOnly, $reloadableTableOffset, $level);

// Count total pages for the pagination
$reloadableTableTotalPages = (int) ceil($reloadableTableTotalItems / 10);

// Calculate current page number
$reloadableTableCurrentPage = (int) ceil($reloadableTableOffset / 10) + 1;

unset($vulnerabilityController);
