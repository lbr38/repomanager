<?php
use \Controllers\Layout\Table\Render as TableRender;
use \Controllers\Utils\Generate\Html\Icon;
use \Controllers\Cve\Vulnerability; ?>

<input type="text" id="installed-packages-search" class="margin-bottom-10" autocomplete="off" placeholder="Search package" value="<?= !empty($_COOKIE['tables/host/installed-packages/search']) ? htmlspecialchars($_COOKIE['tables/host/installed-packages/search'], ENT_QUOTES) : '' ?>">

<div class="reloadable-table" table="<?= $table ?>" offset="<?= $reloadableTableOffset ?>">
    <div class="flex flex-wrap justify-space-between align-item-center column-gap-10">
        <div class="flex flex-wrap align-item-center column-gap-10 row-gap-5 margin-top-15 margin-bottom-15">
            <p class="mediumopacity-cst">
                <?php
                if ($highOnly) {
                    echo $reloadableTableTotalItems . ' package' . ($reloadableTableTotalItems != 1 ? 's' : '') . ' with high or critical vulnerabilities' . ($search !== '' ? ' found' : '');
                } elseif ($vulnerableOnly) {
                    echo $reloadableTableTotalItems . ' vulnerable package' . ($reloadableTableTotalItems != 1 ? 's' : '') . ($search !== '' ? ' found' : '');
                } elseif ($search !== '') {
                    echo $reloadableTableTotalItems . ' package' . ($reloadableTableTotalItems != 1 ? 's' : '') . ' found';
                } else {
                    echo $reloadableTableTotalItems . ' package' . ($reloadableTableTotalItems != 1 ? 's' : '') . ' inventoried';
                } ?>
            </p>

            <?php
            // Summary of the vulnerabilities of the packages, or why they have not been scanned
            if ($vulnerabilityScanned) {
                /**
                 *  Packages with a high or critical vulnerability: the label is clickable to print only these packages, and can be
                 *  clicked again to remove the filter. It is kept when the search finds none, so that the filter can still be removed
                 */
                if ($highLevelPackages > 0 or $highOnly) {
                    echo '<span class="label-red label-medium installed-packages-high-btn pointer" title="' . ($highOnly ? 'Show all the packages' : 'Show only the ' . $highLevelPackages . ' package' . ($highLevelPackages > 1 ? 's' : '') . ' with a high or critical vulnerability (the packages of the kernels not running are not counted)') . '">' . $highLevelPackages . ' with high or critical vulnerabilities</span>';
                }

                if ($packagesNotScanned > 0) {
                    echo '<span class="font-size-13 mediumopacity-cst" title="Packages not scanned for vulnerabilities (e.g. packages from third-party repositories)">' . $packagesNotScanned . ' not scanned</span>';
                }
            } elseif ($vulnerabilityScan !== '') {
                echo '<span class="font-size-13 mediumopacity-cst">Vulnerabilities: ' . htmlspecialchars($vulnerabilityScan) . '</span>';
            } ?>
        </div>

        <?php
        // Print all the packages or only the vulnerable ones
        if ($vulnerabilityScanned) : ?>
            <div class="advanced-switch-field switch-field">
                <input type="radio" id="installed-packages-all-switch" name="installed-packages-view" <?= $vulnerableOnly ? '' : 'checked' ?> />
                <label for="installed-packages-all-switch" class="installed-packages-filter-btn" vulnerable="false" title="All the packages<?= $search !== '' ? ' found' : '' ?>">
                    <span>All</span>
                    <strong><?= $packagesCount ?></strong>
                </label>

                <input type="radio" id="installed-packages-vulnerable-switch" name="installed-packages-view" <?= $vulnerableOnly ? 'checked' : '' ?> />
                <label for="installed-packages-vulnerable-switch" class="installed-packages-filter-btn" vulnerable="true" title="Packages installed with known vulnerabilities<?= $search !== '' ? ', found' : '' ?>">
                    <span>Vulnerable</span>
                    <strong><?= $vulnerablePackagesCount ?></strong>
                </label>
            </div>
            <?php
        endif ?>
    </div>

    <?php
    if (empty($reloadableTableContent) and $highOnly) : ?>
        <div class="empty-state">
            <p class="empty-state-title">No package with high or critical vulnerabilities</p>
            <p class="note"><?= $search !== '' ? 'No package with high or critical vulnerabilities matches the search.' : 'No high or critical vulnerability in the packages scanned.' ?></p>
        </div>
        <?php
    elseif (empty($reloadableTableContent) and $vulnerableOnly) : ?>
        <div class="empty-state">
            <p class="empty-state-title">No vulnerable package</p>
            <p class="note"><?= $search !== '' ? 'No vulnerable package matches the search.' : 'No known vulnerability in the packages scanned.' ?></p>
        </div>
        <?php
    elseif (empty($reloadableTableContent) and $search === '') : ?>
        <div class="empty-state">
            <p class="empty-state-title">No package inventoried</p>
            <p class="note">There are no packages inventoried at the moment.</p>
        </div>
        <?php
    else : ?>
        <div class="flex flex-direction-column row-gap-10">
            <?php
            foreach ($reloadableTableContent as $item) :
                $packageName    = htmlspecialchars($item['Name'], ENT_QUOTES);
                $packageVersion = htmlspecialchars($item['Version'], ENT_QUOTES); ?>
                <div class="host-package-item host-package-item-installed flex flex-wrap get-package-timeline pointer" hostid="<?= $id ?>" packagename="<?= $packageName ?>" packageversion="<?= $packageVersion ?>" title="See package history<?= !empty($item['Vulnerabilities']) ? ' and vulnerabilities' : '' ?>">
                    <div class="flex align-item-center column-gap-10 min-width-0">
                        <?= Icon::product($item['Name']); ?>

                        <div>
                            <p class="copy">
                                <?php
                                if ($item['State'] == 'removed' or $item['State'] == 'purged') {
                                    echo '<span class="redtext">' . $packageName . ' (uninstalled)</span>';
                                } else {
                                    echo $packageName;
                                } ?>
                            </p>
                            <p class="font-size-12 lowopacity-cst copy"><?= $packageVersion ?></p>
                        </div>
                    </div>

                    <?php
                    // Vulnerabilities of the package (see Vulnerability::packageState())
                    if (!empty($item['Vulnerabilities'])) : ?>
                        <div class="flex align-item-center justify-end column-gap-10">
                            <?= Vulnerability::packageState($item['Vulnerabilities']) ?>
                        </div>
                        <?php
                    endif ?>
                </div>
                <?php
            endforeach; ?>
        </div>

        <div class="flex justify-end margin-top-10">
            <?php
            if ($reloadableTableTotalItems > 0) {
                TableRender::paginationBtn($reloadableTableCurrentPage, $reloadableTableTotalPages);
            } ?>
        </div>
        <?php
    endif ?>
</div>
