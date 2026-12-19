<?php
// The vulnerabilities database must not be opened when the scan is disabled (see Controllers\Cve\Vulnerability)
if (!\Controllers\Cve\Vulnerability::enabled()) {
    throw new Exception('the vulnerability scan is disabled');
}

$vulnerabilityController = new \Controllers\Cve\Vulnerability();

// Number of vulnerabilities by severity and with a fix available
$summary = $vulnerabilityController->getSummary();

// State of the vulnerability database (date of the database, error of the last download)
$dbState = $vulnerabilityController->getDbState();

// Hosts scanned, and hosts not scanned by reason (e.g. agent upgrade required)
$hosts = (new \Controllers\Host\Listing())->get();
$hostsScan = $vulnerabilityController->getHostsScan();
$hostsScanned = 0;
$hostsNotScanned = [];

foreach ($hosts as $host) {
    $hostScan = $hostsScan[$host['Id']] ?? [];

    if (\Controllers\Cve\Vulnerability::scanned($hostScan)) {
        $hostsScanned++;
        continue;
    }

    $hostsNotScanned[\Controllers\Cve\Vulnerability::notScannedReason($hostScan)][] = $host;
}

// Number of days recorded (history charts, see Controllers\Cve\Scan\Report)
$historyRecords = (new \Controllers\Cve\Scan\Report())->countRecords();

// Vulnerabilities printed: all of them or only those with a fix available (see the table)
$fixableOnly = ($_COOKIE['tables/cves/list/fixable'] ?? '') == 'true';

unset($vulnerabilityController, $hostsScan, $hostScan, $host);
