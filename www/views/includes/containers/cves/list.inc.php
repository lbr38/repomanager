<?php
use \Controllers\Layout\Table\Render as TableRender; ?>

<section class="section-main reloadable-container" container="cves/list">
    <h3>VULNERABILITIES</h3>

    <div class="grid grid-rfr-1-4 column-gap-20 row-gap-20 margin-bottom-20">
        <div class="kpi-card" title="Vulnerabilities of critical severity on the hosts">
            <img src="/assets/icons/cve-red.svg" class="icon-np icon-medium" />
            <div>
                <p class="kpi-value"><?= $summary['levels'][4] ?></p>
                <p class="mediumopacity-cst">Critical</p>
            </div>
        </div>

        <div class="kpi-card" title="Vulnerabilities of high severity on the hosts">
            <img src="/assets/icons/cve-yellow.svg" class="icon-np icon-medium" />
            <div>
                <p class="kpi-value"><?= $summary['levels'][3] ?></p>
                <p class="mediumopacity-cst">High</p>
            </div>
        </div>

        <div class="kpi-card" title="Vulnerabilities fixed by the distribution for at least one host">
            <img src="/assets/icons/update.svg" class="icon-np icon-medium" />
            <div>
                <p class="kpi-value"><?= $summary['fixable'] ?></p>
                <p class="mediumopacity-cst">Fix available</p>
            </div>
        </div>

        <div class="kpi-card" title="Hosts whose packages have been scanned">
            <img src="/assets/icons/server.svg" class="icon-np icon-medium" />
            <div>
                <p class="kpi-value"><?= $hostsScanned ?> / <?= count($hosts) ?></p>
                <p class="mediumopacity-cst">Hosts scanned</p>
            </div>
        </div>
    </div>

    <div class="div-generic-blue">
        <div class="flex flex-wrap justify-space-between row-gap-5 margin-bottom-20">
            <div>
                <h6 class="margin-top-0">VULNERABILITIES OF THE HOSTS</h6>
                <p class="note">
                    Known vulnerabilities (CVEs) of the packages installed on the hosts from the repositories of their OS.
                    <?php
                    if ($dbState['updated'] !== '') {
                        echo 'Vulnerability database of ' . date('d-m-Y H:i', strtotime($dbState['updated'])) . '.';
                    } ?>
                </p>
            </div>

            <?php
            if ($summary['total'] > 0) : ?>
                <div>
                    <div class="advanced-switch-field switch-field">
                        <input type="radio" id="cves-all-switch" name="cves-view" <?= $fixableOnly ? '' : 'checked' ?> />
                        <label for="cves-all-switch" class="cves-filter-btn" fixable="false" title="<?= $summary['total'] ?> vulnerabilit<?= $summary['total'] == 1 ? 'y' : 'ies' ?> on the hosts">
                            <span>All</span>
                            <strong><?= $summary['total'] ?></strong>
                        </label>

                        <input type="radio" id="cves-fixable-switch" name="cves-view" <?= $fixableOnly ? 'checked' : '' ?> />
                        <label for="cves-fixable-switch" class="cves-filter-btn" fixable="true" title="<?= $summary['fixable'] ?> vulnerabilit<?= $summary['fixable'] == 1 ? 'y' : 'ies' ?> fixed by the distribution for at least one host">
                            <span>Fix available</span>
                            <strong><?= $summary['fixable'] ?></strong>
                        </label>
                    </div>
                </div>
                <?php
            endif ?>
        </div>

        <?php
        if ($dbState['updated'] === '') : ?>
            <div class="note-info">
                <img src="/assets/icons/info.svg" />
                <p>The vulnerability database has not been downloaded yet: the packages of the hosts are scanned once it is downloaded.</p>
            </div>
            <?php
        endif;

        if ($dbState['error'] !== '') : ?>
            <div class="note-warning">
                <img src="/assets/icons/warning.svg" />
                <p>The last download of the vulnerability database failed<?= $dbState['updated'] !== '' ? ', the current database is used' : '' ?>: <?= htmlspecialchars($dbState['error']) ?></p>
            </div>
            <?php
        endif;

        // Hosts not scanned, by reason (10 hosts printed at most for each)
        foreach ($hostsNotScanned as $reason => $notScannedHosts) :
            $links = [];

            foreach (array_slice($notScannedHosts, 0, 10) as $host) {
                $links[] = '<a href="/host/' . $host['Id'] . '">' . htmlspecialchars($host['Hostname'], ENT_QUOTES, 'UTF-8', false) . '</a>';
            }

            if (count($notScannedHosts) > 10) {
                $links[] = (count($notScannedHosts) - 10) . ' more';
            } ?>

            <div class="note-info">
                <img src="/assets/icons/info.svg" />
                <p><?= count($notScannedHosts) ?> host<?= count($notScannedHosts) > 1 ? 's' : '' ?> not scanned, <?= $reason ?>: <?= implode(', ', $links) ?></p>
            </div>
            <?php
        endforeach;

        if ($dbState['updated'] !== '') : ?>
            <div class="margin-top-15">
                <?php TableRender::render('cves/list'); ?>
            </div>
            <?php
        endif ?>
    </div>
</section>
