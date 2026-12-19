<?php
// The vulnerabilities database must not be opened when the scan is disabled (see Controllers\Cve\Vulnerability)
if (!\Controllers\Cve\Vulnerability::enabled()) {
    throw new Exception('the vulnerability scan is disabled');
}

$id = (int) __ACTUAL_URI__[2];
$vulnerabilityController = new \Controllers\Cve\Vulnerability();

// Scan state of the host, empty if it has not been scanned yet
$hostScan = $vulnerabilityController->getHostScan($id);

// State of the vulnerability database (date of the database, error of the last download)
$dbState = $vulnerabilityController->getDbState();

// Vulnerabilities printed: all of them or only those with a fix available (see the table)
$fixableOnly = ($_COOKIE['tables/host/vulnerabilities/fixable'] ?? '') == 'true';

unset($vulnerabilityController);
