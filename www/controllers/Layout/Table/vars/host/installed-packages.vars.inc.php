<?php
$id = __ACTUAL_URI__[2];
$hostPackageController = new \Controllers\Host\Package\Package($id);
$reloadableTableOffset = 0;
$search = '';

// Retrieve offset from cookie if exists
if (!empty($_COOKIE['tables/host/installed-packages/offset']) and is_numeric($_COOKIE['tables/host/installed-packages/offset'])) {
    $reloadableTableOffset = (int) $_COOKIE['tables/host/installed-packages/offset'];
}

// Retrieve search filter from cookie if exists
if (!empty($_COOKIE['tables/host/installed-packages/search'])) {
    $search = \Controllers\Utils\Validate::string($_COOKIE['tables/host/installed-packages/search']);
}

/**
 *  Vulnerabilities of the packages, when the vulnerability scan is enabled (the vulnerabilities database must not be opened otherwise)
 *  $vulnerablePackages: vulnerable packages of the host by key (see Vulnerability::packageKey()), null if the host is not scanned
 *  $vulnerabilityScan: summary of the scan of the host (see Vulnerability::summary()) when it is not scanned
 */
$vulnerablePackages = null;
$vulnerabilityScan = '';
$vulnerableOnly = false;
$highOnly = false;

if (\Controllers\Cve\Vulnerability::enabled()) {
    $vulnerabilityController = new \Controllers\Cve\Vulnerability();
    $hostScan = $vulnerabilityController->getHostScan((int) $id);

    $dbDownloaded = ($vulnerabilityController->getDbState()['updated'] !== '');

    // The packages of the host have been scanned (the vulnerability database is downloaded, the host has an inventory that can be scanned)
    if ($dbDownloaded and \Controllers\Cve\Vulnerability::scanned($hostScan)) {
        $vulnerablePackages = $vulnerabilityController->getPackagesByHost((int) $id);
        $osFamily = (string) ((new \Controllers\Host\Host())->get((int) $id)['Os_family'] ?? '');

        // Print all the packages or only the vulnerable ones
        $vulnerableOnly = ($_COOKIE['tables/host/installed-packages/vulnerable'] ?? '') == 'true';

        // Print only the packages with a high or critical vulnerability (see the label of the table)
        $highOnly = ($_COOKIE['tables/host/installed-packages/high'] ?? '') == 'true';
    } else {
        $vulnerabilityScan = ($dbDownloaded and !empty($hostScan)) ? \Controllers\Cve\Vulnerability::summary($hostScan) : 'not scanned yet';
    }

    unset($vulnerabilityController);
}

if ($vulnerablePackages === null) {
    // Get total count of inventoried packages (filtered if a search is active)
    $reloadableTableTotalItems = $hostPackageController->countInventory($search);

    // If offset is out of range, reset it to 0
    if ($reloadableTableOffset >= $reloadableTableTotalItems) {
        $reloadableTableOffset = 0;
    }

    // Get list of inventoried packages, with offset and optional search filter
    $reloadableTableContent = $hostPackageController->getInventory($search, true, $reloadableTableOffset);
} else {
    /**
     *  All the packages found, with the vulnerabilities of the installed ones, to count and filter the vulnerable packages
     *  The packages not scanned (e.g. from third-party repositories) have none
     */
    $packages = [];
    $vulnerableItems = [];
    $highItems = [];

    foreach ($hostPackageController->getInventory($search) as $item) {
        $item['Vulnerabilities'] = null;

        if ($item['State'] != 'removed' and $item['State'] != 'purged') {
            $item['Vulnerabilities'] = $vulnerablePackages[\Controllers\Cve\Vulnerability::packageKey($item['Name'], $item['Version'], $osFamily)] ?? null;
        }

        $packages[] = $item;

        if ($item['Vulnerabilities'] !== null) {
            $vulnerableItems[] = $item;

            // Packages with a high or critical vulnerability, except the packages of the kernels not running
            if ($item['Vulnerabilities']['Level'] >= 3 and $item['Vulnerabilities']['Not_running'] != 1) {
                $highItems[] = $item;
            }
        }
    }

    $packagesCount = count($packages);
    $vulnerablePackagesCount = count($vulnerableItems);
    $highLevelPackages = count($highItems);

    // The packages with a high or critical vulnerability are vulnerable: this filter applies with both views (all or vulnerable)
    if ($highOnly) {
        $items = $highItems;
    } elseif ($vulnerableOnly) {
        $items = $vulnerableItems;
    } else {
        $items = $packages;
    }
    $reloadableTableTotalItems = count($items);

    // If offset is out of range, reset it to 0
    if ($reloadableTableOffset >= $reloadableTableTotalItems) {
        $reloadableTableOffset = 0;
    }

    $reloadableTableContent = array_slice($items, $reloadableTableOffset, 10);

    // Packages not scanned by the vulnerability scan (e.g. from third-party repositories)
    $packagesNotScanned = max(0, (int) $hostScan['Packages'] - (int) $hostScan['Packages_scanned']);

    unset($packages, $vulnerableItems, $highItems, $items);
}

// Count total pages for the pagination
$reloadableTableTotalPages = (int) ceil($reloadableTableTotalItems / 10);

// Calculate current page number
$reloadableTableCurrentPage = (int) ceil($reloadableTableOffset / 10) + 1;

// The packages of the host have been scanned for vulnerabilities
$vulnerabilityScanned = ($vulnerablePackages !== null);

unset($hostPackageController, $vulnerablePackages, $hostScan);
