<?php
// The vulnerabilities database must not be opened when the scan is disabled (see Controllers\Cve\Vulnerability)
if (!\Controllers\Cve\Vulnerability::enabled()) {
    throw new Exception('the vulnerability scan is disabled');
}

// Vulnerability Id from the URI (/cve/<id>)
$vulnerabilityId = rawurldecode((string) (__ACTUAL_URI__[2] ?? ''));

if (!preg_match('/^[A-Za-z0-9._:+-]{1,64}$/', $vulnerabilityId)) {
    throw new Exception('invalid vulnerability ID');
}

$vulnerabilityController = new \Controllers\Cve\Vulnerability();
$reloadableTableOffset = 0;

// Retrieve offset from cookie if exists
if (!empty($_COOKIE['tables/cve/hosts/offset']) and is_numeric($_COOKIE['tables/cve/hosts/offset'])) {
    $reloadableTableOffset = (int) $_COOKIE['tables/cve/hosts/offset'];
}

// Get total count of hosts affected
$reloadableTableTotalItems = $vulnerabilityController->countAffectedHosts($vulnerabilityId);

// If offset is out of range, reset it to 0
if ($reloadableTableOffset >= $reloadableTableTotalItems) {
    $reloadableTableOffset = 0;
}

// Get list of hosts affected, with offset
$reloadableTableContent = $vulnerabilityController->getAffectedHosts($vulnerabilityId, $reloadableTableOffset);

// Names of the hosts, by Id
$hostnames = array_column((new \Controllers\Host\Listing())->get(), 'Hostname', 'Id');

// Count total pages for the pagination
$reloadableTableTotalPages = (int) ceil($reloadableTableTotalItems / 10);

// Calculate current page number
$reloadableTableCurrentPage = (int) ceil($reloadableTableOffset / 10) + 1;

unset($vulnerabilityController);
