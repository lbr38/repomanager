<?php
use \Controllers\Cve\Vulnerability;
use \Controllers\Layout\Table\Render as TableRender; ?>

<input type="text" id="host-vulnerabilities-search" class="margin-bottom-10" autocomplete="off" placeholder="Search CVE or package" value="<?= !empty($_COOKIE['tables/host/vulnerabilities/search']) ? htmlspecialchars($_COOKIE['tables/host/vulnerabilities/search'], ENT_QUOTES) : '' ?>">

<div class="reloadable-table" table="<?= $table ?>" offset="<?= $reloadableTableOffset ?>">
    <?php
    /**
     *  Fix states of the vulnerabilities for the host (see HostState): label class, label text, description of the vulnerabilities
     *  in this state (title of the label, text of the number of vulnerabilities printed)
     */
    $stateLabels = [
        'update'      => ['label-green', 'update available', 'fixed by the updates available in the repositories of the host', 'fixed by an update'],
        'reboot'      => ['label-yellow', 'reboot required', 'of the running kernel, fixed by a newer kernel installed: reboot the host on it', 'fixed by a reboot'],
        'pending'     => ['label-white', 'not in repositories', 'fixed by the distribution, not in the repositories of the host yet (e.g. a mirror to update)', 'with a fix not in the repositories'],
        'not-running' => ['label-white', 'kernel not running', 'only affecting kernels installed but not running: uninstalling these kernels removes them', 'only affecting kernels not running']
    ];

    // Name of the severity filtered, if any (e.g. 'critical '), and description of the other filters (e.g. ' with a fix available')
    $levelName = $level === null ? '' : strtolower(Vulnerability::severity($level)) . ' ';
    $filters = [];

    if ($fixableOnly) {
        $filters[] = 'with a fix available';
    }

    if ($state !== null) {
        $filters[] = $stateLabels[$state][3];
    }

    $filtersText = empty($filters) ? '' : ' ' . implode(', ', $filters); ?>

    <div class="flex flex-direction-column row-gap-10 margin-top-15 margin-bottom-15">
        <div class="flex flex-wrap align-item-center column-gap-10 row-gap-5">
            <p class="mediumopacity-cst">
                <?= $reloadableTableTotalItems . ' ' . $levelName . 'vulnerabilit' . ($reloadableTableTotalItems == 1 ? 'y' : 'ies') . ($search !== '' ? ' found' : '') . $filtersText ?>
            </p>

            <?php
            /**
             *  Number of vulnerabilities found by severity: the labels are clickable to print only the vulnerabilities of a severity,
             *  the active filter is highlighted and can be clicked again to be removed
             *  The label of the active filter is kept when the search finds none, so that the filter can still be removed
             */
            foreach ([4, 3, 2, 1, 0] as $labelLevel) {
                $count = $levels[$labelLevel] ?? 0;
                $severity = strtolower(Vulnerability::severity($labelLevel));

                if ($count == 0 and $labelLevel !== $level) {
                    continue;
                }

                echo '<span class="' . Vulnerability::severityClass($labelLevel) . ' label-medium host-vulnerabilities-level-btn pointer' . (($level !== null and $level !== $labelLevel) ? ' opacity-30' : '') . '" level="' . $labelLevel . '" title="' . ($level === $labelLevel ? 'Show all the vulnerabilities' : 'Show the ' . $severity . ' vulnerabilities only') . '">' . $count . ' ' . $severity . '</span>';
            } ?>
        </div>

        <?php
        // Number of vulnerabilities found by fix state, clickable the same way (printed if any vulnerability has a state)
        $stateButtons = '';

        foreach ($stateLabels as $labelState => [$class, $text, $description]) {
            $count = $states[$labelState] ?? 0;

            if ($count == 0 and $labelState !== $state) {
                continue;
            }

            $stateButtons .= '<span class="' . $class . ' label-medium host-vulnerabilities-state-btn pointer' . (($state !== null and $state !== $labelState) ? ' opacity-30' : '') . '" state="' . $labelState . '" title="' . ($state === $labelState ? 'Show all the vulnerabilities' : 'Show only the vulnerabilities ' . $description) . '">' . $count . ' ' . $text . '</span>';
        }

        if ($stateButtons !== '') : ?>
            <div class="flex flex-wrap align-item-center column-gap-10 row-gap-5">
                <p class="mediumopacity-cst">Fix:</p>
                <?= $stateButtons ?>
            </div>
            <?php
        endif ?>
    </div>

    <?php
    if (empty($reloadableTableContent)) : ?>
        <div class="empty-state">
            <p class="empty-state-title">No vulnerability</p>
            <p class="note">
                <?php
                if ($search !== '') {
                    echo 'No ' . $levelName . 'vulnerability' . $filtersText . ' matches the search.';
                } elseif ($level !== null or $filtersText !== '') {
                    echo 'No ' . $levelName . 'vulnerability' . $filtersText . ' on this host.';
                } else {
                    echo 'No known vulnerability in the packages scanned.';
                } ?>
            </p>
        </div>
        <?php
    else : ?>
        <div class="flex flex-direction-column row-gap-10">
            <?php
            foreach ($reloadableTableContent as $item) :
                $level = (int) $item['Level'];
                $vulnerabilityId = htmlspecialchars($item['Id'], ENT_QUOTES);
                $packages = htmlspecialchars($item['Packages'], ENT_QUOTES);
                $accent = match (true) {
                    $level >= 3 => 'accent-red',
                    $level == 2 => 'accent-yellow',
                    default     => ''
                }; ?>

                <div class="host-package-item grid vulnerability-item <?= $accent ?>">
                    <div class="flex align-item-center column-gap-10 min-width-0">
                        <div class="vulnerability-severity"><?= Vulnerability::severityLabel($level) ?></div>

                        <div class="min-width-0">
                            <p class="copy"><a href="/cve/<?= rawurlencode($item['Id']) ?>" title="See the vulnerability details"><?= $vulnerabilityId ?></a></p>

                            <?php
                            if (!empty($item['Title'])) : ?>
                                <p class="note"><?= htmlspecialchars($item['Title'], ENT_QUOTES) ?></p>
                                <?php
                            endif ?>

                            <p class="font-size-12 lowopacity-cst vulnerability-packages" title="Affected packages: <?= $packages ?>"><?= htmlspecialchars($item['Packages_short'], ENT_QUOTES) ?></p>
                        </div>
                    </div>

                    <div class="flex align-item-center justify-end column-gap-10 min-width-0">
                        <?= Vulnerability::fix($item) ?>
                    </div>
                </div>
                <?php
            endforeach; ?>
        </div>

        <div class="flex justify-end margin-top-10">
            <?php TableRender::paginationBtn($reloadableTableCurrentPage, $reloadableTableTotalPages); ?>
        </div>
        <?php
    endif ?>
</div>
