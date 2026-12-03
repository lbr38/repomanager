<?php
use \Controllers\Layout\Table\Render as TableRender;
use \Controllers\Utils\Generate\Html\Icon;
use \Controllers\Utils\Generate\Html\Label;
use \Controllers\Utils\Convert; ?>

<div class="reloadable-table" table="<?= $table ?>" offset="<?= $reloadableTableOffset ?>">
    <?php
    if (empty($reloadableTableContent)) : ?>
        <div class="empty-state">
            <p class="empty-state-title">Nothing for now!</p>
            <p class="note">No requests have been sent to the host yet.</p>
        </div>
        <?php
    endif;

    if (!empty($reloadableTableContent)) : ?>
        <div class="flex flex-direction-column row-gap-10">
            <?php
            foreach ($reloadableTableContent as $item) :
                $requestJson = json_decode($item['Request'], true);
                $responseJson = !empty($item['Response_json']) ? json_decode($item['Response_json'], true) : null;
                $request = $requestJson['request'] ?? '';
                $requestData = $requestJson['data'] ?? [];
                $requestedPackages = $requestData['packages'] ?? [];
                $updateParams = $requestData['update-params'] ?? [];
                $update = $responseJson['update'] ?? [];
                $states = [];
                $packageLists = [];

                /**
                 *  Request status
                 */
                [$status, $accent] = match ($item['Status']) {
                    'new'       => ['Pending', ''],
                    'sent'      => ['Sent', ''],
                    'received'  => ['Received', ''],
                    'running'   => ['Running', ''],
                    'canceled'  => ['Canceled', 'red'],
                    'failed'    => ['Failed', 'red'],
                    'completed' => ['Completed', 'green'],
                    default     => [ucfirst(htmlspecialchars($item['Status'], ENT_QUOTES)), ''],
                };

                /**
                 *  Request title
                 */
                $packagesCount = count($requestedPackages);

                $requestTitle = match ($request) {
                    'request-general-infos'       => 'Get general information',
                    'request-packages-infos'      => 'Get package information',
                    'request-all-packages-update' => 'Update all packages',
                    'request-packages-update'     => $packagesCount > 0 ? 'Update ' . $packagesCount . ' package' . ($packagesCount > 1 ? 's' : '') : 'Update packages',
                    default                       => htmlspecialchars($request, ENT_QUOTES),
                };

                /**
                 *  Update options: only the enabled ones are shown
                 */
                $dryRun = Convert::toBool((string) ($updateParams['dry-run'] ?? '')) === true;
                $options = [];

                foreach (['dry-run' => 'Dry run', 'full-upgrade' => 'Full upgrade', 'ignore-exclusions' => 'Ignore exclusions', 'keep-config-files' => 'Keep config files'] as $param => $label) {
                    if (Convert::toBool((string) ($updateParams[$param] ?? '')) === true) {
                        $options[] = Label::state($label);
                    }
                }

                /**
                 *  Update result
                 */
                if (($update['status'] ?? '') == 'nothing-to-do') {
                    $status = 'Nothing to update';
                }

                if (in_array($update['status'] ?? '', ['done', 'failed'])) {
                    $successCount = (int) ($update['success']['count'] ?? 0);
                    $failedCount  = (int) ($update['failed']['count'] ?? 0);

                    if ($successCount > 0 and $failedCount > 0) {
                        [$status, $accent] = ['Partial success', 'yellow'];
                    } elseif ($failedCount > 0 or $update['status'] == 'failed') {
                        [$status, $accent] = ['Failed', 'red'];
                    } else {
                        [$status, $accent] = ['Successful', 'green'];
                    }

                    if ($successCount > 0) {
                        $states[] = Label::state($dryRun ? 'Would update' : 'Updated', 'yellow', $successCount);
                    }

                    if ($failedCount > 0) {
                        $states[] = Label::state('Failed', 'red', $failedCount);
                    }

                    // Packages updated (or that would be updated in dry run) and failed, printed in the details
                    if (!empty($update['success']['packages'])) {
                        $packageLists[] = [
                            'icon' => 'update-yellow.svg',
                            'title' => count($update['success']['packages']) . ' package' . (count($update['success']['packages']) > 1 ? 's' : '') . ($dryRun ? ' would be updated (dry run)' : ' updated'),
                            'packages' => $update['success']['packages'],
                            'status' => 'success'
                        ];
                    }

                    if (!empty($update['failed']['packages'])) {
                        $packageLists[] = [
                            'icon' => 'warning-red.svg',
                            'title' => count($update['failed']['packages']) . ' package' . (count($update['failed']['packages']) > 1 ? 's' : '') . ' failed',
                            'packages' => $update['failed']['packages'],
                            'status' => 'failed'
                        ];
                    }
                }

                // Without a result, print the packages requested
                if (empty($packageLists) and $packagesCount > 0) {
                    $packages = [];

                    // Version requested (name=version in the update panel), or version available when the packages were selected
                    // in the list of the packages to update (requests sent by older versions)
                    foreach ($requestedPackages as $package) {
                        $packages[$package['name']] = ['version' => $package['target_version'] ?? $package['available_version'] ?? ''];
                    }

                    $packageLists[] = [
                        'icon' => 'package.svg',
                        'title' => $packagesCount . ' package' . ($packagesCount > 1 ? 's' : '') . ' requested',
                        'packages' => $packages,
                        'status' => ''
                    ];
                }

                $states = array_merge($states, $options);

                /**
                 *  Row class: status accent, details on click
                 */
                $class = 'host-request-item';

                if (!empty($accent)) {
                    $class .= ' request-accent-' . $accent;
                }

                if ($item['Status'] == 'running') {
                    $class .= ' request-running';
                }

                if (!empty($packageLists)) {
                    $class .= ' request-show-more-info-btn pointer';
                } ?>

                <div class="<?= $class ?>" request-id="<?= $item['Id'] ?>">
                    <?php
                    // Running request: a dash goes around the item, made of segments that fade from its head to its tail
                    if ($item['Status'] == 'running') : ?>
                        <svg class="request-running-border" aria-hidden="true" style="--segments: 20">
                            <?php
                            for ($i = 0; $i < 20; $i++) : ?>
                                <rect pathLength="100" style="--i: <?= $i ?>" />
                                <?php
                            endfor ?>
                        </svg>
                        <?php
                    endif ?>

                    <div class="host-request-name">
                        <p><b><?= DateTime::createFromFormat('Y-m-d', $item['Date'])->format('d-m-Y') ?></b> <span class="lowopacity-cst"><?= $item['Time'] ?></span></p>
                        <p class="lowopacity-cst"><?= $requestTitle ?></p>
                    </div>

                    <?php
                    if (!empty($states) or !empty($item['Info'])) : ?>
                        <div class="host-request-states flex flex-wrap align-item-center column-gap-15 row-gap-5">
                            <?php
                            if (!empty($states)) : ?>
                                <div class="package-states"><?= implode('', $states) ?></div>
                                <?php
                            endif;

                            if (!empty($item['Info'])) : ?>
                                <p class="note"><?= htmlspecialchars($item['Info'], ENT_QUOTES) ?></p>
                                <?php
                            endif ?>
                        </div>
                        <?php
                    endif ?>

                    <p class="host-request-status font-size-13"><?= $status ?></p>

                    <div class="host-request-actions">
                        <?php
                        if (file_exists(WS_REQUESTS_LOGS_DIR . '/request-' . $item['Id'] . '.log')) : ?>
                            <img class="icon-lowopacity request-show-log-btn" request-id="<?= $item['Id'] ?>" src="/assets/icons/view.svg" title="Show global log">
                            <?php
                        endif;

                        if ($item['Status'] == 'new') : ?>
                            <img class="icon-lowopacity cancel-request-btn" src="/assets/icons/delete.svg" request-id="<?= $item['Id'] ?>" title="Cancel request">
                            <?php
                        endif;

                        if (!empty($packageLists)) : ?>
                            <img class="icon-lowopacity request-details-chevron" request-id="<?= $item['Id'] ?>" src="/assets/icons/down.svg" title="Show details">
                            <?php
                        endif ?>
                    </div>
                </div>

                <?php
                /**
                 *  Details: packages updated and failed, or packages requested
                 */
                if (!empty($packageLists)) : ?>
                    <div class="request-details details-div hide margin-bottom-10" request-id="<?= $item['Id'] ?>">
                        <?php
                        foreach ($packageLists as $packageList) :
                            $icon = $packageList['icon'];
                            $title = $packageList['title'];
                            include(ROOT . '/views/includes/labels/label-icon-tr.inc.php'); ?>

                            <div class="host-request-packages margin-top-10 margin-bottom-15">
                                <?php
                                foreach ($packageList['packages'] as $package => $details) :
                                    $packageName = htmlspecialchars($package, ENT_QUOTES); ?>
                                    <div class="host-request-package">
                                        <div class="flex align-item-center column-gap-10 min-width-0">
                                            <?= Icon::product($package) ?>

                                            <div class="min-width-0">
                                                <p class="get-package-timeline pointer wordbreakall copy" hostid="<?= $id ?>" packagename="<?= $packageName ?>" title="See package timeline"><?= $packageName ?></p>
                                                <p class="lowopacity-cst font-size-12 wordbreakall copy"><?= htmlspecialchars($details['version'] ?? '', ENT_QUOTES) ?></p>
                                            </div>
                                        </div>

                                        <?php
                                        if (!empty($details['log'])) : ?>
                                            <img class="icon-lowopacity request-show-package-log-btn" request-id="<?= $item['Id'] ?>" package="<?= $packageName ?>" status="<?= $packageList['status'] ?>" src="/assets/icons/view.svg" title="Show package log" />
                                            <?php
                                        endif ?>
                                    </div>
                                    <?php
                                endforeach ?>
                            </div>
                            <?php
                        endforeach ?>
                    </div>
                    <?php
                endif;
            endforeach;

            unset($icon, $title, $packageList, $packageLists, $package, $packages, $details); ?>
        </div>

        <div class="flex justify-end margin-top-10">
            <?php TableRender::paginationBtn($reloadableTableCurrentPage, $reloadableTableTotalPages); ?>
        </div>
        <?php
    endif ?>
</div>
