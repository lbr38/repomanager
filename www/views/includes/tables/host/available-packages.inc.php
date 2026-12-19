<?php
use \Controllers\Layout\Table\Render as TableRender;
use \Controllers\Utils\Generate\Html\Icon;
use \Controllers\Utils\Convert;
use \Controllers\Cve\Vulnerability; ?>

<?php
// Search in the available updates, printed when there are some
if ($availableTotal > 0) : ?>
    <input type="text" id="available-packages-search" class="margin-bottom-10" autocomplete="off" placeholder="Search package or repository" value="<?= !empty($_COOKIE['tables/host/available-packages/search']) ? htmlspecialchars($_COOKIE['tables/host/available-packages/search'], ENT_QUOTES) : '' ?>">
    <?php
endif ?>

<div class="reloadable-table" table="<?= $table ?>" offset="<?= $reloadableTableOffset ?>">
    <?php
    if ($availableTotal == 0) : ?>
        <div class="empty-state">
            <p class="empty-state-title">No available updates</p>
            <p class="note">There are no available package updates at the moment.</p>
        </div>
        <?php
    endif;

    if ($availableTotal > 0) :
        // Name of the updates filtered, if any (singular, plural)
        [$filterName, $filterNames] = match ($filter) {
            'security' => ['security update', 'security updates'],
            'regular'  => ['regular update', 'regular updates'],
            'fixing'   => ['update fixing vulnerabilities', 'updates fixing vulnerabilities'],
            default    => ['package update', 'package updates']
        }; ?>

        <div class="flex justify-space-between align-item-center">
            <div class="flex flex-wrap align-item-center column-gap-10 row-gap-5 margin-top-15 margin-bottom-15">
                <p class=" mediumopacity-cst"><?=  $reloadableTableTotalItems ?> package<?= $reloadableTableTotalItems != 1 ? 's' : '' ?> <?= $search !== '' ? 'found' : 'to update' ?></p>

                <?php
                /**
                 *  Number of updates found by type: the labels are clickable to print only the updates of a type, the active filter
                 *  is highlighted and can be clicked again to be removed
                 *  The label of the active filter is kept when the search finds none, so that the filter can still be removed
                 */
                $filterLabel = function (string $type, int $count, string $class, string $text, string $title) use ($filter) : string {
                    if ($count == 0 and $filter != $type) {
                        return '';
                    }

                    return '<span class="' . $class . ' label-medium available-packages-filter-btn pointer' . (($filter != '' and $filter != $type) ? ' opacity-30' : '') . '" filter="' . $type . '" title="' . ($filter == $type ? 'Show all the updates' : $title) . '">' . $count . ' ' . $text . '</span>';
                };

                echo $filterLabel('security', $securityUpdates, 'label-yellow', 'security update' . ($securityUpdates != 1 ? 's' : ''), 'Show the security updates only');
                echo $filterLabel('regular', $regularUpdates, 'label-white', 'regular update' . ($regularUpdates != 1 ? 's' : ''), 'Show the regular updates only');

                // Updates fixing known vulnerabilities of the host (see the vulnerability scan)
                echo $filterLabel('fixing', $fixingUpdates, Vulnerability::severityClass($fixingLevel), 'fixing vulnerabilities', 'Show only the ' . $fixingUpdates . ' update' . ($fixingUpdates > 1 ? 's' : '') . ' fixing known vulnerabilities of the host (highest severity: ' . strtolower(Vulnerability::severity($fixingLevel)) . ')');

        if ($packageUpdateRunning) {
            echo '<img src="/assets/icons/loading.svg" class="icon-np" title="A package update is running" />';
        } ?>
            </div>

            <?php
            // If there is no package update already running, display the select all button
            // The button selects all the packages listed (all the pages), except those excluded by the profile (see the selection in events/host/actions.js)
            if (IS_ADMIN and !$packageUpdateRunning and !empty($reloadableTableContent)) :
                $selectAllTitle = 'Select the ' . count($selectAllPackages) . ' package' . (count($selectAllPackages) != 1 ? 's' : '') . ' listed, on all the pages' . (count($selectAllPackages) < $reloadableTableTotalItems ? ' (the packages excluded by the profile are not selected)' : ''); ?>
                <div class="select-all-btn btn-fit-tr align-item-center column-gap-8 pointer available-package-select-all" host-id="<?= $id ?>" packages="<?= htmlspecialchars(json_encode($selectAllPackages), ENT_QUOTES) ?>" title="<?= $selectAllTitle ?>">
                    <span>Select all</span>
                    <input type="checkbox" title="<?= $selectAllTitle ?>" aria-hidden="true" tabindex="-1" />
                </div>
                <?php
            endif ?>
        </div>
        <?php
    endif;

    if ($availableTotal > 0 and empty($reloadableTableContent)) : ?>
        <div class="empty-state">
            <p class="empty-state-title">No <?= $filterName ?></p>
            <p class="note"><?= $search !== '' ? 'No ' . $filterName . ' matches the search.' : 'There are no ' . $filterNames . ' at the moment.' ?></p>
        </div>
        <?php
    endif;

    if (!empty($reloadableTableContent)) : ?>
        <div class="flex flex-direction-column row-gap-10">
            <?php
            foreach ($reloadableTableContent as $item) :
                $class = '';
                $title = 'Regular update, click to select';
                $excluded = ($item['Excluded'] !== '');
                $securityUpdate = Convert::toBool($item['Security'] ?? false);

                if ($securityUpdate) {
                    $class = 'accent-yellow';
                    $title = 'Security update, click to select';
                }

                // Package excluded by the profile of the host, always or on a major update (see the table vars)
                if ($excluded) {
                    $class .= ' host-package-excluded';
                    $title = 'This package is marked as excluded' . ($item['Excluded'] == 'major' ? ' on major update' : '') . ' in the profile configuration, click to select anyway';
                }

                if ($packageUpdateRunning) {
                    $class .= ' host-package-update-running nopointer';
                    $title = 'An update is currently running, please wait until it finishes';
                }

                // Values sent by the host, escaped before being printed
                $packageName           = htmlspecialchars($item['Name'], ENT_QUOTES);
                $packageVersion        = htmlspecialchars($item['Version'], ENT_QUOTES);
                $packageCurrentVersion = htmlspecialchars($item['Current_version'] ?? '', ENT_QUOTES);
                $packageRepository     = htmlspecialchars($item['Repository'] ?? '', ENT_QUOTES); ?>

                <div class="host-package-item grid grid-rfr-1-2 pointer <?= $class ?>" title="<?= $title ?>">
                    <div class="flex align-item-center column-gap-10">
                        <?= Icon::product($item['Name']) ?>

                        <div class="get-package-timeline" hostid="<?= $id ?>" packagename="<?= $packageName ?>">
                            <p class="copy pointer" title="Click to see <?= $packageName ?> package timeline"><?= $packageName ?></p>

                            <?php
                            if (!empty($item['Repository'])) : ?>
                                <p class="note wordbreakall copy" title="Repository: <?= $packageRepository ?>"><?= $packageRepository ?></p>
                                <?php
                            endif;

                            // Vulnerabilities of the version installed and those fixed by the update (see Vulnerability::updateState())
                            if (isset($updates[$item['Name']])) : ?>
                                <div class="flex flex-wrap align-item-center column-gap-10 row-gap-5 margin-top-5 pointer">
                                    <?= Vulnerability::updateState($updates[$item['Name']]) ?>
                                </div>
                                <?php
                            endif ?>
                        </div>
                    </div>

                    <div class="flex align-item-center justify-end column-gap-10 min-width-0">
                        <div class="host-package-versions copy flex relative padding-left-30 min-width-0" title="<?= $securityUpdate ? 'Security update available' : 'Update available' ?>: <?= $packageCurrentVersion ?> ❯ <?= $packageVersion ?>">
                            <span class="label-white text-ellipsis"><?= $packageCurrentVersion ?> ❯ <?= $packageVersion ?></span>
                        </div>

                        <?php
                        // The packages selected are checked by the script below (see the selection in events/host/actions.js)
                        if (IS_ADMIN) {
                            // If there is no package update already running, add the checkbox
                            if (!$packageUpdateRunning) { ?>
                                <input type="checkbox" class="available-package-checkbox <?= $excluded ? 'checkbox-warning' : '' ?>" host-id="<?= $id ?>" package="<?= $packageName ?>" version="<?= $packageVersion ?>" <?= $excluded ? 'excluded="true"' : 'excluded="false"' ?> title="<?= $title ?>" />
                                <?php
                            }
                        } ?>
                    </div>
                </div>
                <?php
            endforeach; ?>
            
            <div class="flex justify-end margin-top-10">
                <?php TableRender::paginationBtn($reloadableTableCurrentPage, $reloadableTableTotalPages); ?>
            </div>

            <script nonce="<?= \Controllers\App\Csp::nonce() ?>">
                $(function() {
                    // Check the packages selected and the 'Select all' button (see the selection in events/host/actions.js)
                    restoreAvailablePackagesSelection();
                });
            </script>
        </div>
        <?php
    endif ?>
</div>
