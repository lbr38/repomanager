<?php
use \Controllers\User\Permission\Host as HostPermission;
use \Controllers\Utils\Generate\Html\Label;
use \Controllers\Utils\Generate\Html\Icon;
use \Controllers\Utils\Convert;
use \Controllers\Host\Package\Package;
use \Controllers\Cve\Vulnerability;

// Description and tags of the hosts can be edited in place from their line (see views/includes/host/)
$canEditHost = HostPermission::allowedAction('edit');
$hostLine = true; ?>

<section class="section-main reloadable-container" container="hosts/list">
    <div class="flex justify-space-between margin-top-50 margin-bottom-40">
        <h3 class="margin-0">HOSTS</h3>

        <div>
            <?php
            // Collapse all groups button, only useful when there are at least 2 groups
            if ($hostGroupsCount > 1) : ?>
                <div id="hide-all-host-groups" class="slide-btn mediumopacity" state="visible" title="Hide all host groups">
                    <img src="/assets/icons/view.svg" />
                    <span>Collapse all</span>
                </div>
                <?php
            endif;

            if ($totalHosts > 0) :
                // Default to compact view if no cookie is set
                $currentView = isset($_COOKIE['hosts/compact-view']) ? $_COOKIE['hosts/compact-view'] : "1";

                if ($currentView == "1") : // Compact view active ?>
                    <div id="compact-view-btn" class="slide-btn mediumopacity" title="Show more details">
                        <img src="/assets/icons/plus.svg" />
                        <span>More details</span>
                    </div>
                    <?php
                else : // Full view active ?>
                    <div id="compact-view-btn" class="slide-btn mediumopacity" title="Show less details">
                        <img src="/assets/icons/minus.svg" />
                        <span>Less details</span>
                    </div>
                    <?php
                endif;
            endif;

            if (HostPermission::allowedAction('edit-profiles')) : ?>
                <div class="slide-btn get-panel-btn mediumopacity" panel="hosts/profiles" title="Manage hosts profiles">
                    <img src="/assets/icons/profile.svg" />
                    <span>Profiles</span>
                </div>
                <?php
            endif;

            if (HostPermission::allowedAction('edit-groups') and $totalHosts > 0) : ?>
                <div class="slide-btn get-panel-btn mediumopacity" panel="hosts/groups/list" title="Manage hosts groups">
                    <img src="/assets/icons/folder.svg" />
                    <span>Groups</span>
                </div>
                <?php
            endif;

            // Display settings are per user: every user can open the panel, compliance settings are only shown to users allowed to edit them
            if ($totalHosts > 0) : ?>
                <div class="slide-btn get-panel-btn mediumopacity" panel="hosts/settings" title="Edit display settings">
                    <img src="/assets/icons/cog.svg" />
                    <span>Settings</span>
                </div>
                <?php
            endif ?>
        </div>
    </div>

    <?php
    if ($totalHosts == 0) : ?>
        <div class="empty-state">
            <p class="empty-state-title">No host registered yet!</p>
            <p class="note">Install <b>linupdate</b> on your hosts to register them to Repomanager. This page will display dashboards and informations about the hosts and their packages (installed, available, updated...).</p>
            <div class="empty-state-actions">
                <a href="https://github.com/lbr38/linupdate" target="_blank" rel="noopener noreferrer"><button type="button" class="btn-fit-tr">Linupdate GitHub</button></a>
                <a href="https://github.com/lbr38/linupdate/wiki/Module:-reposerver#quick-setup-example" target="_blank" rel="noopener noreferrer"><button type="button" class="btn-fit-tr">Linupdate quick setup</button></a>
            </div>
        </div>
        <?php
    endif;

    if ($totalHosts >= 1) : ?>
        <div>
            <div class="margin-bottom-30">
                <div class="flex align-item-center column-gap-8 margin-bottom-5">
                    <h6 class="margin-top-0 search-host-tooltip">SEARCH</h6>
                    <img src="/assets/icons/info.svg" class="icon-small icon-np lowopacity search-host-tooltip" />
                    <p id="search-host-count" class="note hide"></p>
                </div>

                <div class="search-input-container">
                    <input type="text" id="search-host-input" autocomplete="off" spellcheck="false" placeholder="Hostname, IP, OS... or package=nginx" title="Search hosts by any field, filter by host attributes (os=, env=, ...) or by installed package (package=)" />
                    <img id="search-host-clear" src="/assets/icons/close.svg" class="search-input-clear icon-small pointer lowopacity hide" title="Clear search" />
                    <div id="search-host-suggestions" class="search-suggestions hide"></div>
                </div>
            </div>

            <div class="flex justify-self-end margin-bottom-10 margin-right-10">
                <?php
                if ($totalHosts > 1) : ?>
                    <div id="select-all-hosts" class="select-all-btn btn-fit-tr align-item-center column-gap-8 pointer" title="Select all hosts">
                        <span>Select all hosts</span>
                        <input type="checkbox" title="Select all hosts" aria-hidden="true" tabindex="-1" />
                    </div>
                    <?php
                endif ?>
            </div>
        </div>

        <div id="hosts-search" class="align-item-center column-gap-5 hide">
            <img src="/assets/icons/loading.svg" class="icon-np" />
            <p class="note">Searching...</p>
        </div>

        <div id="hosts">
            <?php
            if (!empty($hostGroupsList)) : ?>
                <div class="groups-container <?= $rowByRow ? 'groups-container-row-by-row' : '' ?>">
                    <?php
                    foreach ($hostGroupsList as $group) :
                        // Retrieve the list of hosts in the group
                        $hostsList = $hostListingController->getByGroup($group['Name']);

                        // If it's the default group 'Default' and it has no host then we ignore its display
                        if ($group['Name'] == "Default" and empty($hostsList)) {
                            continue;
                        } ?>
                        <input type='hidden' name='groupname' value='<?=$group['Name']?>'>
        
                        <div class="hosts-group-container veil-on-reload margin-bottom-40">
                            <?php
                            // Print the group name except if it's the Default group
                            if ($group['Name'] == 'Default') {
                                $groupName = 'Ungrouped';
                            } else {
                                $groupName = $group['Name'];
                            }

                            // Count number of hosts in the group
                            $hostsCount = count($hostsList);

                            // Generate count message
                            if ($hostsCount < 2) {
                                $countMessage = $hostsCount . ' host';
                            } else {
                                $countMessage = $hostsCount . ' hosts';
                            } ?>

                            <div class="hosts-group-header">
                                <div class="hosts-group-header-left">
                                    <?= \Controllers\Group\Icon::html($group['Icon'] ?? null, 'icon-np') ?>
                                    <span class="hosts-group-header-name hide-host-group pointer" state="visible" title="Collapse group <?= $groupName ?>"><?= $groupName ?></span>
                                    <span class="label-count"><?= $hostsCount ?></span>
                                </div>

                                <?php
                                if ($hostsCount > 0) : ?>
                                    <div class="select-all-btn select-group-hosts-btn btn-fit-tr align-item-center column-gap-8 pointer hide" group="<?= $group['Name'] ?>" title="Select all hosts in this group">
                                        <span>Select all</span>
                                        <input class="select-group-hosts-checkbox" type="checkbox" group="<?= $group['Name'] ?>" aria-hidden="true" tabindex="-1" />
                                    </div>
                                    <?php
                                endif ?>
                            </div>

                            <?php
                            // Print the hosts of the group
                            if (!empty($hostsList)) : ?>
                                <div class="hosts-group-content">
                                    <div class="flex flex-direction-column row-gap-10">
                                
                                    <?php
                                    // Process the hosts list
                                    foreach ($hostsList as $host) :
                                        $id = $host['Id'];
                                        $hostname = 'unknown';
                                        $ip = 'unknown';
                                        $os = 'unknown';
                                        $osVersion = 'unknown';
                                        $osFamily = 'unknown';
                                        $type = 'unknown';
                                        $kernel = 'unknown';
                                        $arch = 'unknown';
                                        $profile = 'unknown';
                                        $env = 'unknown';
                                        $agentVersion = 'unknown';
                                        $rebootRequired = 'unknown';
                                        $agentStatus = 'unknown';
                                        $requestInfo = null;
                                        $responseDetails = null;
                                        $compliantIcon = 'check.svg';
                                        $compliantTitle = 'Host is compliant';
                                        $hostScan = $hostsScan[$id] ?? [];

                                        if (!empty($host['Hostname'])) {
                                            $hostname = $host['Hostname'];
                                        }
                                        if (!empty($host['Ip'])) {
                                            $ip = $host['Ip'];
                                        }
                                        $publicIp = htmlspecialchars($host['Public_ip'] ?? '');
                                        $description = $host['Description'] ?? '';
                                        $tags = !empty($host['Tags']) ? explode(',', $host['Tags']) : [];
                                        if (!empty($host['Os'])) {
                                            $os = $host['Os'];
                                        }
                                        if (!empty($host['Os_version'])) {
                                            $osVersion = $host['Os_version'];
                                        }
                                        if (!empty($host['Os_family'])) {
                                            $osFamily = $host['Os_family'];
                                        }
                                        if (!empty($host['Type'])) {
                                            $type = $host['Type'];
                                        }
                                        if (!empty($host['Kernel'])) {
                                            $kernel = $host['Kernel'];
                                        }
                                        if (!empty($host['Arch'])) {
                                            $arch = $host['Arch'];
                                        }
                                        if (!empty($host['Profile'])) {
                                            $profile = $host['Profile'];
                                        }
                                        if (!empty($host['Env'])) {
                                            $env = $host['Env'];
                                        }
                                        if (!empty($host['Agent_version'])) {
                                            $agentVersion = $host['Agent_version'];
                                        }
                                        if (!empty($host['Reboot_required'])) {
                                            $rebootRequired = $host['Reboot_required'];
                                        }
                                        // Agent status: running only if the agent is connected to Repomanager (requests can be sent to the host)
                                        $agentStatus = \Controllers\Host\AgentStatus::get($host, $connectedHostIds);

                                        // Last known status message
                                        $agentLastSendStatusMsg = 'state on ' . DateTime::createFromFormat('Y-m-d', $host['Online_status_date'])->format('d-m-Y') . ' ' . $host['Online_status_time'];

                                        // Open the dedicated database of the host from its ID to be able to retrieve additional information
                                        $hostPackageController = new Package($id);

                                        // Retrieve the total number of installed packages
                                        $packagesInstalledTotal = $hostPackageController->countInstalled();

                                        // Retrieve the last pending request (if there is one)
                                        $lastPendingRequest = $hostRequestController->getLastPendingRequest($id);

                                        // Determine host compliance
                                        $compliance = $hostComplianceController->get($host, $hostPackageController);
                                        $packagesAvailableTotal = $compliance['available_updates_count'];
                                        $latestUpdate = $compliance['latest_update'];

                                        unset($hostPackageController);

                                        $class = '';
                                        if (!$compliance['compliant']) {
                                            $compliantIcon = 'shield-warning.svg';
                                            $compliantTitle = 'Host is not compliant: ' . strtolower($compliance['reason']);
                                        }

                                        // Print the host informations
                                        // Here the <div> will contain all the host informations in order to be able to search on it (input 'search a host')
                                        $hostAccent = $agentStatus === 'running' ? 'host-accent-green' : 'host-accent-red'; ?>

                                        <div class="div-generic-blue host-line host-meta-scope <?= $hostAccent ?>" hostid="<?= $id ?>" hostname="<?= $hostname ?>" os="<?= $os ?>" os_version="<?= $osVersion ?>" os_family="<?= $osFamily ?>" type="<?= $type ?>" kernel="<?= $kernel ?>" arch="<?= $arch ?>" profile="<?= $profile ?>" env="<?= $env ?>" agent-status="<?= $agentStatus ?>" agent-version="<?= $agentVersion ?>" reboot_required="<?= $rebootRequired ?>" compliant="<?= Convert::toString($compliance['compliant']) ?>" tags="<?= htmlspecialchars(implode(',', $tags)) ?>" title="<?= $agentStatus !== 'running' ? 'Agent ' . $agentStatus . ', not connected to Repomanager (' . $agentLastSendStatusMsg . ')' : 'Agent is running and connected to Repomanager' ?>">
                                            <div class="width-100 overflowx-auto overflowy-hidden">
                                                <?php
                                                if ($compactView) : ?>
                                                    <div class="hosts-compact-view">
                                                        <div class="hosts-compact-identity flex align-item-center column-gap-10 min-width-0">
                                                            <?= Icon::os($os); ?>

                                                            <div class="min-width-0">
                                                                <div class="flex align-item-center column-gap-10 min-width-0">
                                                                    <p title="<?= $hostname ?>" class="copy flex align-item-center min-width-0">
                                                                        <a href="/host/<?= $id ?>" class="text-ellipsis min-width-0" target="_blank" rel="noopener noreferrer">
                                                                            <b><?= $hostname ?></b>
                                                                        </a>
                                                                    </p>

                                                                    <?php
                                                                    include(ROOT . '/views/includes/host/description-tags-btns.inc.php'); ?>
                                                                </div>
                                                                <p class="font-size-12 mediumopacity-cst copy" title="IP address"><?= $ip ?></p>
                                                                <?php
                                                                if (!empty($publicIp)) : ?>
                                                                    <p class="font-size-12 mediumopacity-cst copy" title="Public IP address"><?= $publicIp ?></p>
                                                                    <?php
                                                                endif ?>
                                                            </div>
                                                        </div>

                                                        <div class="hosts-compact-os flex flex-direction-column row-gap-2 min-width-0">
                                                            <p class="font-size-13 text-ellipsis" title="OS: <?= ucfirst($os) . ' ' . $osVersion ?>"><?= ucfirst($os) . ' ' . $osVersion ?></p>
                                                            <p class="font-size-10 font-family-archivo mediumopacity-cst text-ellipsis" title="Type: <?= $type ?>"><b><?= strtoupper($type) ?></b></p>
                                                        </div>

                                                        <a href="/host/<?= $id ?>" class="hosts-compact-packages" target="_blank" rel="noopener noreferrer">
                                                            <div class="flex align-item-center column-gap-10" title="Packages : <?= $packagesInstalledTotal . ' installed, ' . $packagesAvailableTotal . ' available' ?>">
                                                                <img src="/assets/icons/package.svg" class="icon-medium mediumopacity-cst" />
                                                                <span class="font-size-13 mediumopacity" title="<?= $packagesInstalledTotal . ' package(s) installed on this host' ?>"><?= $packagesInstalledTotal ?></span>

                                                                <?php
                                                                if ($packagesAvailableTotal > 0) {
                                                                    if ($packagesAvailableTotal >= $complianceThresholdCount) {
                                                                        $class = 'label-red';
                                                                    } else {
                                                                        $class = 'label-tr';
                                                                    }

                                                                    echo '<span class="' . $class . ' font-size-13" title="' . $packagesAvailableTotal . ' package update(s) available on this host">' . $packagesAvailableTotal . '</span>';
                                                                } ?>
                                                            </div>
                                                        </a>

                                                        <div class="hosts-compact-alerts">
                                                            <?php
                                                            if ($rebootRequired == 'true') {
                                                                echo '<img src="/assets/icons/reboot-yellow.svg" class="icon-np" title="Reboot required" />';
                                                            }

                                                            if (!$compliance['compliant']) {
                                                                echo '<img src="/assets/icons/' . $compliantIcon . '" class="icon-np" title="' . $compliantTitle . '" />';
                                                            }

                                                            // Critical or high vulnerabilities in the host packages
                                                            if (in_array(Vulnerability::highestLevel($hostScan), [3, 4], true)) {
                                                                echo '<a href="/host/' . $id . '" target="_blank" rel="noopener noreferrer"><img src="/assets/icons/' . (Vulnerability::highestLevel($hostScan) == 4 ? 'cve-red.svg' : 'cve-yellow.svg') . '" class="icon-np" title="Vulnerabilities: ' . Vulnerability::summary($hostScan) . '" /></a>';
                                                            } ?>
                                                        </div>
                                                    </div>
                                                    <?php
                                                endif;

                                                if (!$compactView) : ?>
                                                    <div class="flex align-item-center column-gap-10 margin-bottom-15">
                                                        <?= Icon::os($os); ?>
                                                        <div>
                                                            <div class="flex flex-wrap align-item-center column-gap-10">
                                                                <p class="copy">
                                                                    <a href="/host/<?= $id ?>" class="wordbreakall" target="_blank" rel="noopener noreferrer">
                                                                        <b><?= $hostname ?></b>
                                                                    </a>
                                                                </p>

                                                                <?php
                                                                include(ROOT . '/views/includes/host/description-tags-btns.inc.php'); ?>
                                                            </div>
                                                            <p class="font-size-12 mediumopacity-cst copy" title="IP address"><?= $ip ?></p>
                                                            <?php
                                                            if (!empty($publicIp)) : ?>
                                                                <p class="font-size-12 mediumopacity-cst copy" title="Public IP address"><?= $publicIp ?></p>
                                                                <?php
                                                            endif ?>
                                                        </div>
                                                    </div>

                                                    <div class="hosts-full-view-fields">
                                                        <div>
                                                            <h6 class="margin-top-0">OS</h6>
                                                            <p class="mediumopacity-cst copy"><?= ucfirst($os) . ' ' . $osVersion ?></p>
                                                        </div>
                                                        
                                                        <div>
                                                            <h6 class="margin-top-0">TYPE</h6>
                                                            <p class="mediumopacity-cst copy"><?= $type ?></p>
                                                        </div>

                                                        <div>
                                                            <h6 class="margin-top-0">KERNEL</h6>
                                                            <p class="mediumopacity-cst copy"><?= $kernel ?></p>
                                                        </div>

                                                        <div>
                                                            <h6 class="margin-top-0">ARCH</h6>
                                                            <p class="mediumopacity-cst copy"><?= $arch ?></p>
                                                        </div>

                                                        <div>
                                                            <h6 class="margin-top-0">PROFILE</h6>
                                                            <p class="mediumopacity-cst copy"><?= $profile ?></p>
                                                        </div>

                                                        <div>
                                                            <h6 class="margin-top-0">ENVIRONMENT</h6>
                                                            <p class="copy">
                                                                <?= Label::envtag($env) ?>
                                                            </p>
                                                        </div>

                                                        <div>
                                                            <h6 class="margin-top-0">AGENT VERSION</h6>
                                                            <p class="copy"><span class="label-white"><?= $agentVersion ?></span></p>
                                                        </div>

                                                        <div>
                                                            <h6 class="margin-top-0">AGENT STATUS</h6>
                                                            <p class="flex align-item-center column-gap-5">
                                                                <?php
                                                                // Same icons and labels as on the host page
                                                                $agentStatusTitle = match ($agentStatus) {
                                                                    'running'       => 'Running',
                                                                    'disabled'      => 'Disabled',
                                                                    'stopped'       => 'Stopped',
                                                                    'seems-stopped' => 'Seems stopped',
                                                                    default         => 'Unknown'
                                                                };

                                                                echo '<img src="/assets/icons/' . ($agentStatus == 'running' ? 'check.svg' : 'warning-red.svg') . '" class="icon-np" />';
                                                                echo '<span class="mediumopacity-cst">' . $agentStatusTitle . '</span>'; ?>
                                                            </p>
                                                        </div>

                                                        <div>
                                                            <h6 class="margin-top-0">REBOOT REQUIRED</h6>
                                                            <p class="flex align-item-center column-gap-5">
                                                                <?php
                                                                if ($rebootRequired == 'true') {
                                                                    echo '<img src="/assets/icons/warning.svg" class="icon-np" />';
                                                                    echo '<span>Yes</span>';
                                                                } else {
                                                                    echo '<span class="mediumopacity-cst">No</span>';
                                                                } ?>
                                                            </p>
                                                        </div>

                                                        <div>
                                                            <h6 class="margin-top-0"><?= $layoutPackagesTitle ?> INSTALLED</h6>
                                                            <p title="<?= $packagesInstalledTotal . ' package(s) installed on this host' ?>">
                                                                <span class="label-white"><?= $packagesInstalledTotal ?></span>
                                                            </p>
                                                        </div>

                                                        <div>
                                                            <h6 class="margin-top-0"><?= $layoutPackagesTitle ?> AVAILABLE</h6>
                                                            <p title="<?= $packagesAvailableTotal . ' package update(s) available on this host' ?>">
                                                                <?php
                                                                if ($packagesAvailableTotal >= $complianceThresholdCount) {
                                                                    echo '<span class="label-red">' . $packagesAvailableTotal . '</span>';
                                                                } else {
                                                                    echo '<span class="label-white">' . $packagesAvailableTotal . '</span>';
                                                                } ?>
                                                            </p>
                                                        </div>

                                                        <div>
                                                            <h6 class="margin-top-0">COMPLIANCE</h6>
                                                            <?php
                                                            // Excluded hosts are always compliant, the reason says it
                                                            if (!$compliance['compliant']) {
                                                                $complianceLabel = 'Not compliant';
                                                            } elseif (!empty($compliance['reason'])) {
                                                                $complianceLabel = 'Excluded';
                                                                $compliantTitle = $compliance['reason'];
                                                            } else {
                                                                $complianceLabel = 'Compliant';
                                                            } ?>
                                                            <p class="flex align-item-center column-gap-5" title="<?= $compliantTitle ?>">
                                                                <img src="/assets/icons/<?= $compliance['compliant'] ? 'shield.svg' : 'shield-warning.svg' ?>" class="icon-np" />
                                                                <span class="<?= $compliance['compliant'] ? 'mediumopacity-cst' : '' ?>"><?= $complianceLabel ?></span>
                                                            </p>
                                                        </div>

                                                        <?php
                                                        if ($vulnerabilityScanEnabled) : ?>
                                                            <div class="hosts-vulnerabilities-cell">
                                                                <h6 class="margin-top-0">VULNERABILITIES</h6>
                                                                <?= Vulnerability::hostLabels($hostScan) ?>
                                                            </div>
                                                            <?php
                                                        endif ?>
                                                    </div>
                                                
                                                    <div>
                                                        <?php
                                                        // Last request status
                                                        if (!empty($lastPendingRequest)) :
                                                            // Retrieve and decode JSON data
                                                            $requestJson = json_decode($lastPendingRequest['Request'], true);

                                                            // Request name
                                                            $request = $requestJson['request'];

                                                            // Request data
                                                            if (isset($requestJson['data'])) {
                                                                $requestData = $requestJson['data'];
                                                            }

                                                            // Only if not a 'disconnect' request
                                                            if ($request != 'disconnect') :
                                                                // Response data
                                                                if (!empty($lastPendingRequest['Response_json'])) {
                                                                    $responseJson = json_decode($lastPendingRequest['Response_json'], true);
                                                                }

                                                                // Request status
                                                                if ($lastPendingRequest['Status'] == 'new') {
                                                                    $requestStatus = 'Pending';
                                                                    $requestStatusIcon = 'pending.svg';
                                                                }
                                                                if ($lastPendingRequest['Status'] == 'sent') {
                                                                    $requestStatus = 'Sent';
                                                                    $requestStatusIcon = 'pending.svg';
                                                                }
                                                                if ($lastPendingRequest['Status'] == 'received') {
                                                                    $requestStatus = 'Received';
                                                                    $requestStatusIcon = 'pending.svg';
                                                                }
                                                                if ($lastPendingRequest['Status'] == 'running') {
                                                                    $requestStatus = 'Running';
                                                                    $requestStatusIcon = 'loading.svg';
                                                                }
                                                                if ($lastPendingRequest['Status'] == 'canceled') {
                                                                    $requestStatus = 'Canceled';
                                                                    $requestStatusIcon = 'warning-red.svg';
                                                                }
                                                                if ($lastPendingRequest['Status'] == 'failed') {
                                                                    $requestStatus = 'Failed';
                                                                    $requestStatusIcon = 'error.svg';
                                                                }
                                                                if ($lastPendingRequest['Status'] == 'completed') {
                                                                    $requestStatus = 'Completed';
                                                                    $requestStatusIcon = 'check.svg';
                                                                }

                                                                // Request info
                                                                $requestInfo = $lastPendingRequest['Info'];

                                                                // Request title
                                                                if ($request == 'request-general-infos') {
                                                                    $requestTitle = 'Requested the host to send its general information';
                                                                    $requestTitleShort = 'Request general information';
                                                                }
                                                                if ($request == 'request-packages-infos') {
                                                                    $requestTitle = 'Requested the host to send its package information';
                                                                    $requestTitleShort = 'Request package information';
                                                                }
                                                                if ($request == 'request-packages-update') {
                                                                    $requestTitle = 'Request to update a list of package(s)';
                                                                    $requestTitleShort = 'Request to update a list of package(s)';

                                                                    if (!empty($requestJson['packages'])) {
                                                                        $requestDetails = count($requestJson['packages']) . ' package(s) to install';
                                                                    }
                                                                }
                                                                if ($request == 'request-all-packages-update') {
                                                                    $requestTitle = 'Requested the host to update all of its packages';
                                                                    $requestTitleShort = 'Request to update all packages';

                                                                    if (!empty($responseJson)) {
                                                                        // If there was no packages to update
                                                                        if ($responseJson['update']['status'] == 'nothing-to-do') {
                                                                            $responseDetails = 'No packages to update';
                                                                        }

                                                                        // If there was packages to update, retrieve the number of packages updated
                                                                        if ($responseJson['update']['status'] == 'done' or $responseJson['update']['status'] == 'failed') {
                                                                            $successCount = $responseJson['update']['success']['count'];
                                                                            $failedCount  = $responseJson['update']['failed']['count'];

                                                                            // If the update was successful
                                                                            if ($responseJson['update']['status'] == 'done') {
                                                                                $requestStatus = 'Successful';
                                                                                $requestStatusIcon = 'check.svg';
                                                                            }

                                                                            // If the update failed
                                                                            if ($responseJson['update']['status'] == 'failed') {
                                                                                $requestStatus = 'Failed with errors';
                                                                                $requestStatusIcon = 'error.svg';
                                                                            }

                                                                            // If there was packages updated AND packages failed
                                                                            if ($successCount >= 1 and $failedCount >= 1) {
                                                                                $requestStatus = 'Partial success';
                                                                                $requestStatusIcon = 'warning.svg';
                                                                            }

                                                                            // If there was no packages updated AND packages failed
                                                                            if ($successCount == 0 and $failedCount >= 1) {
                                                                                $requestStatus = 'Failed';
                                                                                $requestStatusIcon = 'error.svg';
                                                                            }

                                                                            // Build a short info message
                                                                            $responseDetails = $successCount . ' package(s) updated, ' . $failedCount . ' failed';

                                                                            // Retrieve the list of packages updated
                                                                            // $successPackages = $responseJson['update']['success']['packages'];

                                                                            // Retrieve the list of packages failed
                                                                            // $failedPackages = $responseJson['update']['failed']['packages'];
                                                                        }
                                                                    }
                                                                }

                                                                // Only print the request title if it was executed less than 1h ago
                                                                if (strtotime($lastPendingRequest['Date'] . ' ' . $lastPendingRequest['Time']) >= strtotime(date('Y-m-d H:i:s') . ' - 1 hour')) : ?>
                                                                    <h6>LAST REQUEST</h6>
                                                                    <div class="flex align-item-center column-gap-5">
                                                                        <?php
                                                                        if (!empty($requestStatusIcon)) {
                                                                            if (str_ends_with($requestStatusIcon, '.svg')) {
                                                                                echo '<img src="/assets/icons/' . $requestStatusIcon . '" class="icon-np" title="' . $requestStatus . '" />';
                                                                            } else {
                                                                                echo '<span class="' . $requestStatusIcon . '" title="' . $requestStatus . '"></span> ';
                                                                            }
                                                                        } ?>
                                                                        <p class="mediumopacity-cst" title="<?= $requestTitle ?>">
                                                                            <?php
                                                                            echo $requestTitleShort;

                                                                            if (!empty($requestInfo)) {
                                                                                echo ' - ' . htmlspecialchars($requestInfo, ENT_QUOTES);
                                                                            }

                                                                            if (!empty($responseDetails)) {
                                                                                echo ' - ' . htmlspecialchars($responseDetails, ENT_QUOTES);
                                                                            } ?>
                                                                        </p>                                                                            
                                                                    </div>
                                                                    <?php
                                                                endif;
                                                            endif;
                                                        endif ?>
                                                    </div>
                                                    <?php
                                                endif;

                                                // Description (one line, full text in tooltip) and tags, same place in compact and full views
                                                // Always present for users allowed to edit them, hidden while the host has none
                                                if ($canEditHost or !empty($description) or !empty($tags)) : ?>
                                                    <div class="host-line-meta<?= empty($description) && empty($tags) ? ' hide' : '' ?>">
                                                        <?php
                                                        include(ROOT . '/views/includes/host/description-tags.inc.php'); ?>
                                                    </div>
                                                    <?php
                                                endif ?>

                                                <div class="host-additionnal-info"></div>
                                            </div>

                                            <input type="checkbox" class="js-host-checkbox" name="checkbox-host[]" group="<?= $group['Name'] ?>" value="<?= $id ?>" title="Select <?= $hostname ?>">
                                        </div>
                                        <?php
                                    endforeach; ?>
                                    </div>
                                </div>
                                <?php
                            else : ?>
                                <div class="hosts-group-content">
                                    <div class="empty-state hosts-table-empty">
                                        <p class="empty-state-title">No host in this group yet!</p>
                                    </div>
                                </div>
                                <?php
                            endif ?>
                        </div>
                        <?php
                    endforeach ?>
                </div>
                <?php
            endif ?>
        </div>
        <?php
    endif; ?>
</section>
