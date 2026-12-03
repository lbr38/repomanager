<?php
$groupController = new \Controllers\Group\Host();
$hostController = new \Controllers\Host\Host();
$hostListingController = new \Controllers\Host\Listing();
$hostRequestController = new \Controllers\Host\Request();
$hostComplianceController = new \Controllers\Host\Compliance();

// Hosts whose agent is connected to Repomanager (agent status)
$connectedHostIds = \Controllers\Host\AgentStatus::getConnectedHostIds();
$compactView = true;

// Get total hosts
$totalHosts = count($hostListingController->get());

// Get hosts groups list
$hostGroupsList = $groupController->listAll(true);

// Count the number of groups that will be displayed (the 'Default' group is not displayed when it has no host)
$hostGroupsCount = 0;

foreach ($hostGroupsList as $group) {
    if ($group['Name'] == 'Default' and empty($hostListingController->getByGroup('Default'))) {
        continue;
    }

    $hostGroupsCount++;
}

// Get general hosts settings
$settings = $hostController->getSettings();

// Threshold of the maximum number of available update above which the host is considered as 'not compliant'
$complianceThresholdCount = $settings['compliance']['thresholds']['count'];

// Threshold of the latest update age in days above which the host is considered as 'not compliant'
$complianceThresholdDays = $settings['compliance']['thresholds']['days'];

// Get user preferences: host groups displayed on a single column (row by row) or on two columns
$userPreferences = (new \Controllers\User\Preference\Preference())->get($_SESSION['id']);
$rowByRow = $userPreferences['hosts']['list']['row-by-row'];

if (isset($_COOKIE['hosts/compact-view']) and $_COOKIE['hosts/compact-view'] == false) {
    $compactView = false;
}

// Layout variables depending on the view mode
if ($compactView) {
    $layoutPackagesTitle = 'PKG.';
    $layoutGridClass = 'grid-5';
} else {
    $layoutPackagesTitle = 'PACKAGES';
    $layoutGridClass = 'grid-4';
}

// Vulnerabilities of the hosts packages, by host Id, when the vulnerability scan is enabled
// An error must not prevent the hosts list from being printed: it is logged
$vulnerabilityScanEnabled = \Controllers\Cve\Vulnerability::enabled();
$hostsScan = [];

if ($vulnerabilityScanEnabled) {
    try {
        $hostsScan = (new \Controllers\Cve\Vulnerability())->getHostsScan();
    } catch (Exception $e) {
        \Controllers\Database\Log::error($e);
    }
}

unset($groupController, $settings, $group, $userPreferences);
