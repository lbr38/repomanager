<?php
use \Controllers\Utils\Convert;

$id = __ACTUAL_URI__[2];
$hostController = new \Controllers\Host\Host();
$hostPackageController = new \Controllers\Host\Package\Package($id);
$hostRequestController = new \Controllers\Host\Request();
$profileController = new \Controllers\Profile();
$reloadableTableOffset = 0;
$packageExcluded = [];
$packageExcludedMajor = [];
$search = '';
$filter = '';

// Retrieve offset from cookie if exists
if (!empty($_COOKIE['tables/host/available-packages/offset']) and is_numeric($_COOKIE['tables/host/available-packages/offset'])) {
    $reloadableTableOffset = (int) $_COOKIE['tables/host/available-packages/offset'];
}

// Retrieve search filter from cookie if exists
if (!empty($_COOKIE['tables/host/available-packages/search'])) {
    $search = \Controllers\Utils\Validate::string($_COOKIE['tables/host/available-packages/search']);
}

// Print only the security updates, the regular updates or the updates fixing vulnerabilities (see the labels of the table)
if (in_array($_COOKIE['tables/host/available-packages/filter'] ?? '', ['security', 'regular', 'fixing'], true)) {
    $filter = $_COOKIE['tables/host/available-packages/filter'];
}

// Get host informations
$host = $hostController->get($id);

// Get the list of all the available packages updates, the search, the filter and the pagination are applied below
$availablePackages = $hostPackageController->getAvailable();

// Total count of available packages updates, before the search
$availableTotal = count($availablePackages);

// Check if there is a package update running
$packageUpdateRunning = $hostRequestController->isPackageUpdateRequestRunning($id);

/**
 *  If the host has non-empty informations (the host is not a new host or is not resetted)
 *  Then retrieve the profile configuration
 */
if (!empty($host['Profile'])) {
    // Get the host profile configuration to retrieve the list of packages that are excluded
    try {
        $profileConfiguration = $profileController->getProfileConfiguration($host['Profile']);

        // Get the list of packages that are excluded from updates
        $packageExcluded = array_filter(explode(',', $profileConfiguration['Package_exclude']));

        // Get the list of packages that are excluded from major updates
        $packageExcludedMajor = array_filter(explode(',', $profileConfiguration['Package_exclude_major']));
    } catch (Exception $e) {
        // intentionally ignored
    }
}

/**
 *  Vulnerabilities of the packages to update and those fixed by the updates, when the vulnerability scan is enabled (the
 *  vulnerabilities database must not be opened otherwise)
 *  $updates: by package name (see Vulnerability::getUpdatesByHost()), the updates fixing vulnerabilities are counted in $fixingUpdates
 */
$updates = [];

if (\Controllers\Cve\Vulnerability::enabled()) {
    $vulnerabilityController = new \Controllers\Cve\Vulnerability();
    $updates = $vulnerabilityController->getUpdatesByHost((int) $id, array_column($availablePackages, 'Name'));

    unset($vulnerabilityController);
}

/**
 *  Updates found by the search (in the name, the versions and the repository), counted by type for the labels of the table
 *  (security, regular, fixing vulnerabilities, the filter is not applied), then filtered by the label selected
 *  $selectAllPackages: the updates listed (all the pages) selected by the 'Select all' button, except those excluded by the profile
 */
$securityUpdates = 0;
$regularUpdates = 0;
$fixingUpdates = 0;
$fixingLevel = 0;
$items = [];
$selectAllPackages = [];

foreach ($availablePackages as $item) {
    if ($search !== '') {
        $found = false;

        foreach ([$item['Name'], $item['Current_version'] ?? '', $item['Version'], $item['Repository'] ?? ''] as $value) {
            if (stripos((string) $value, $search) !== false) {
                $found = true;
                break;
            }
        }

        if (!$found) {
            continue;
        }
    }

    $security = Convert::toBool($item['Security'] ?? false);
    $fixing = ($updates[$item['Name']]['Fixes'] ?? 0) > 0;

    if ($security) {
        $securityUpdates++;
    } else {
        $regularUpdates++;
    }

    if ($fixing) {
        $fixingUpdates++;
        $fixingLevel = max($fixingLevel, $updates[$item['Name']]['Fixes_level']);
    }

    if (($filter == 'security' and !$security) or ($filter == 'regular' and $security) or ($filter == 'fixing' and !$fixing)) {
        continue;
    }

    /**
     *  Package excluded from the updates by the profile of the host: always, or on a major update
     *  Same rule as linupdate: the update is major if the first part of the version (before the first dot, epoch included) differs
     */
    $item['Excluded'] = '';

    if (\Controllers\Profile::matchExclusion($item['Name'], $packageExcluded)) {
        $item['Excluded'] = 'always';
    } elseif (explode('.', (string) $item['Current_version'])[0] !== explode('.', (string) $item['Version'])[0] and \Controllers\Profile::matchExclusion($item['Name'], $packageExcludedMajor)) {
        $item['Excluded'] = 'major';
    }

    if ($item['Excluded'] === '') {
        $selectAllPackages[] = ['name' => $item['Name'], 'available_version' => $item['Version']];
    }

    $items[] = $item;
}

$reloadableTableTotalItems = count($items);

// If offset is out of range, reset it to 0
if ($reloadableTableOffset >= $reloadableTableTotalItems) {
    $reloadableTableOffset = 0;
}

$reloadableTableContent = array_slice($items, $reloadableTableOffset, 10);

// Count total pages for the pagination
$reloadableTableTotalPages = (int) ceil($reloadableTableTotalItems / 10);

// Calculate current page number
$reloadableTableCurrentPage = (int) ceil($reloadableTableOffset / 10) + 1;

unset($hostController, $hostPackageController, $hostRequestController, $profileController, $host, $profileConfiguration, $availablePackages, $items);
