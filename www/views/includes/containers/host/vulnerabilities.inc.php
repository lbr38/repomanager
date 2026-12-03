<?php
use \Controllers\Cve\Vulnerability;
use \Controllers\Cve\Scan\Coverage;
use \Controllers\Layout\Table\Render as TableRender;

// The packages of the host have been scanned (the vulnerability database is downloaded, the host has an inventory that can be scanned)
$scanned = ($dbState['updated'] !== '' and Vulnerability::scanned($hostScan)); ?>

<section id="host-vulnerabilities" class="section-main reloadable-container" container="host/vulnerabilities">
    <div class="div-generic-blue">
        <div class="flex flex-wrap justify-space-between row-gap-5 margin-bottom-20">
            <div>
                <h6 class="margin-top-0">VULNERABILITIES</h6>
                <p class="note">Known vulnerabilities (CVEs) of the packages installed from the repositories of the OS.</p>
            </div>

            <?php
            if ($scanned) :
                $total = $hostScan['Critical'] + $hostScan['High'] + $hostScan['Medium'] + $hostScan['Low'] + $hostScan['Unknown']; ?>
                <div>
                    <div class="advanced-switch-field switch-field">
                        <input type="radio" id="host-vulnerabilities-all-switch" name="host-vulnerabilities-view" <?= $fixableOnly ? '' : 'checked' ?> />
                        <label for="host-vulnerabilities-all-switch" class="host-vulnerabilities-filter-btn" fixable="false" title="<?= $total ?> vulnerabilit<?= $total == 1 ? 'y' : 'ies' ?> on this host">
                            <span>All</span>
                            <strong><?= $total ?></strong>
                        </label>

                        <input type="radio" id="host-vulnerabilities-fixable-switch" name="host-vulnerabilities-view" <?= $fixableOnly ? 'checked' : '' ?> />
                        <label for="host-vulnerabilities-fixable-switch" class="host-vulnerabilities-filter-btn" fixable="true" title="<?= $hostScan['Fixable'] ?> vulnerabilit<?= $hostScan['Fixable'] == 1 ? 'y' : 'ies' ?> fixed by the distribution (the update may not be in the repositories of the host yet)">
                            <span>Fix available</span>
                            <strong><?= $hostScan['Fixable'] ?></strong>
                        </label>
                    </div>
                </div>
                <?php
            endif ?>
        </div>

        <?php
        // The vulnerability database has not been downloaded yet
        if ($dbState['updated'] === '') : ?>
            <div class="empty-state">
                <p class="empty-state-title">Not scanned yet</p>
                <p class="note">The packages are scanned once the vulnerability database is downloaded.</p>
            </div>
            <?php
            if ($dbState['error'] !== '') : ?>
                <div class="note-warning">
                    <img src="/assets/icons/warning.svg" />
                    <p>The download of the vulnerability database failed: <?= htmlspecialchars($dbState['error']) ?></p>
                </div>
                <?php
            endif;

        // The host has not been checked yet (e.g. added less than a minute ago)
        elseif (empty($hostScan)) : ?>
            <div class="empty-state">
                <p class="empty-state-title">Not scanned yet</p>
                <p class="note">The packages of this host will be scanned within a minute.</p>
            </div>
            <?php
        elseif ($hostScan['Coverage'] == Coverage::NO_INVENTORY) : ?>
            <div class="empty-state">
                <p class="empty-state-title">No packages inventory</p>
                <p class="note">The host has not sent its packages inventory yet. Request package information from the host to scan its packages.</p>
            </div>
            <?php
        elseif ($hostScan['Coverage'] == Coverage::AGENT_UPGRADE) : ?>
            <div class="empty-state">
                <p class="empty-state-title">Agent upgrade required</p>
                <p class="note">The packages of this host can be scanned once its agent (linupdate) is upgraded to version 3.18.0 or later: older versions do not send the source package of each package, which the vulnerabilities of this OS refer to.</p>
            </div>
            <?php
        elseif ($hostScan['Coverage'] == Coverage::UNSUPPORTED_OS) : ?>
            <div class="empty-state">
                <p class="empty-state-title">OS not supported</p>
                <p class="note">The vulnerability scan supports Debian, Ubuntu, Red Hat Enterprise Linux, CentOS Linux, Rocky Linux, AlmaLinux and Oracle Linux.</p>
            </div>
            <?php
        else :
            // The number of vulnerabilities by severity and by fix state is printed above the list (see the table), as filters
            if ($hostScan['Reboot'] > 0) : ?>
                <div class="note-warning">
                    <img src="/assets/icons/warning.svg" />
                    <p>Reboot required: <?= $hostScan['Reboot'] ?> vulnerabilit<?= $hostScan['Reboot'] == 1 ? 'y' : 'ies' ?> of the running kernel (<?= htmlspecialchars($hostScan['Kernel']) ?>) <?= $hostScan['Reboot'] == 1 ? 'is' : 'are' ?> fixed by a newer kernel installed.</p>
                </div>
                <?php
            endif;

            if ($hostScan['Eosl'] == 'true') : ?>
                <div class="note-warning">
                    <img src="/assets/icons/warning.svg" />
                    <p>This version of the OS is no longer supported by its distribution: its vulnerabilities are not tracked anymore, the results may be incomplete.</p>
                </div>
                <?php
            endif;

            if ($hostScan['Coverage'] == Coverage::PARTIAL) : ?>
                <div class="note-warning">
                    <img src="/assets/icons/warning.svg" />
                    <p>Partial scan: the agent of this host (linupdate older than 3.18.0) does not send the module of the packages, the packages installed from modules are not scanned. Upgrade linupdate to 3.18.0 or later for a full scan.</p>
                </div>
                <?php
            endif ?>

            <p class="note margin-top-15">
                <?php
                echo $hostScan['Packages_scanned'] . ' of the ' . $hostScan['Packages'] . ' installed packages scanned';

                if ($hostScan['Packages_scanned'] < $hostScan['Packages']) {
                    echo ' (packages from third-party repositories are not scanned)';
                }

                echo ', inventory of ' . date('d-m-Y H:i', strtotime($hostScan['Inventory_date'] . ' ' . $hostScan['Inventory_time']));
                echo ', vulnerability database of ' . date('d-m-Y H:i', strtotime($dbState['updated'])) . '.'; ?>
            </p>

            <div class="margin-top-15">
                <?php TableRender::render('host/vulnerabilities'); ?>
            </div>
            <?php
        endif ?>
    </div>
</section>
