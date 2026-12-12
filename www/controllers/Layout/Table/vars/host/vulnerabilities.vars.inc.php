<?php
// The vulnerabilities database must not be opened when the scan is disabled (see Controllers\Cve\Vulnerability)
if (!\Controllers\Cve\Vulnerability::enabled()) {
    throw new Exception('the vulnerability scan is disabled');
}

$id = (int) __ACTUAL_URI__[2];
$vulnerabilityController = new \Controllers\Cve\Vulnerability();
$reloadableTableOffset = 0;
$search = '';
$level = null;
$state = null;

// Retrieve offset from cookie if exists
if (!empty($_COOKIE['tables/host/vulnerabilities/offset']) and is_numeric($_COOKIE['tables/host/vulnerabilities/offset'])) {
    $reloadableTableOffset = (int) $_COOKIE['tables/host/vulnerabilities/offset'];
}

// Retrieve search filter from cookie if exists
if (!empty($_COOKIE['tables/host/vulnerabilities/search'])) {
    $search = \Controllers\Utils\Validate::string($_COOKIE['tables/host/vulnerabilities/search']);
}

// Print all the vulnerabilities or only those with a fix available
$fixableOnly = ($_COOKIE['tables/host/vulnerabilities/fixable'] ?? '') == 'true';

// Print only the vulnerabilities of a severity level (see the severity labels of the table)
if (isset($_COOKIE['tables/host/vulnerabilities/level']) and in_array($_COOKIE['tables/host/vulnerabilities/level'], ['0', '1', '2', '3', '4'], true)) {
    $level = (int) $_COOKIE['tables/host/vulnerabilities/level'];
}

// Print only the vulnerabilities in a state for the host, e.g. fixed by an update (see the state labels of the table and HostState)
if (in_array($_COOKIE['tables/host/vulnerabilities/state'] ?? '', ['update', 'reboot', 'pending', 'not-running'], true)) {
    $state = $_COOKIE['tables/host/vulnerabilities/state'];
}

/**
 *  Number of vulnerabilities found (search and fix available filters) by severity level and by state, for the labels of the table:
 *  each row of labels counts the vulnerabilities of the filter selected in the other row, e.g. the severities of those fixed by
 *  an update. The total is the number of vulnerabilities of both filters
 */
$levels = [];
$states = [];
$reloadableTableTotalItems = 0;

foreach ($vulnerabilityController->countByLevelAndState($id, $search, $fixableOnly) as $countLevel => $countStates) {
    foreach ($countStates as $countState => $count) {
        $levelMatch = ($level === null or $countLevel === $level);
        $stateMatch = ($state === null or $countState === $state);

        if ($stateMatch) {
            $levels[$countLevel] = ($levels[$countLevel] ?? 0) + $count;
        }

        if ($levelMatch and $countState !== '') {
            $states[$countState] = ($states[$countState] ?? 0) + $count;
        }

        if ($levelMatch and $stateMatch) {
            $reloadableTableTotalItems += $count;
        }
    }
}

// If offset is out of range, reset it to 0
if ($reloadableTableOffset >= $reloadableTableTotalItems) {
    $reloadableTableOffset = 0;
}

// Get list of vulnerabilities, with offset and optional search filter
$reloadableTableContent = $vulnerabilityController->getByHost($id, $search, $fixableOnly, $reloadableTableOffset, level: $level, state: $state);

// Count total pages for the pagination
$reloadableTableTotalPages = (int) ceil($reloadableTableTotalItems / 10);

// Calculate current page number
$reloadableTableCurrentPage = (int) ceil($reloadableTableOffset / 10) + 1;

unset($vulnerabilityController);
