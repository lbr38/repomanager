<?php
use \Controllers\Cve\Vulnerability;
use \Controllers\Layout\Table\Render as TableRender; ?>

<input type="text" id="cves-search" class="margin-bottom-10" autocomplete="off" placeholder="Search CVE or package" value="<?= !empty($_COOKIE['tables/cves/list/search']) ? htmlspecialchars($_COOKIE['tables/cves/list/search'], ENT_QUOTES) : '' ?>">

<div class="reloadable-table" table="<?= $table ?>" offset="<?= $reloadableTableOffset ?>">
    <?php
    // Name of the severity filtered, if any (e.g. 'critical '), and description of the fix available filter
    $levelName = $level === null ? '' : strtolower(Vulnerability::severity($level)) . ' ';
    $filtersText = $fixableOnly ? ' with a fix available' : ''; ?>

    <div class="flex flex-wrap align-item-center column-gap-10 row-gap-5 margin-top-15 margin-bottom-15">
        <p class="mediumopacity-cst">
            <?= $reloadableTableTotalItems . ' ' . $levelName . 'vulnerabilit' . ($reloadableTableTotalItems == 1 ? 'y' : 'ies') . ($search !== '' ? ' found' : '') . $filtersText ?>
        </p>

        <?php
        /**
         *  Number of vulnerabilities found by severity: the labels are clickable to print only the vulnerabilities of a severity,
         *  the active filter is highlighted and can be clicked again to be removed (same as the vulnerabilities of a host)
         *  The label of the active filter is kept when the search finds none, so that the filter can still be removed
         */
        foreach ([4, 3, 2, 1, 0] as $labelLevel) {
            $count = $levels[$labelLevel] ?? 0;
            $severity = strtolower(Vulnerability::severity($labelLevel));

            if ($count == 0 and $labelLevel !== $level) {
                continue;
            }

            echo '<span class="' . Vulnerability::severityClass($labelLevel) . ' label-medium cves-level-btn pointer' . (($level !== null and $level !== $labelLevel) ? ' opacity-30' : '') . '" level="' . $labelLevel . '" title="' . ($level === $labelLevel ? 'Show all the vulnerabilities' : 'Show the ' . $severity . ' vulnerabilities only') . '">' . $count . ' ' . $severity . '</span>';
        } ?>
    </div>

    <?php
    if (empty($reloadableTableContent)) : ?>
        <div class="empty-state">
            <p class="empty-state-title">No vulnerability</p>
            <p class="note">
                <?php
                if ($search !== '') {
                    echo 'No ' . $levelName . 'vulnerability' . $filtersText . ' matches the search.';
                } elseif ($level !== null or $fixableOnly) {
                    echo 'No ' . $levelName . 'vulnerability' . $filtersText . ' on the hosts.';
                } else {
                    echo 'No known vulnerability in the packages of the hosts scanned.';
                } ?>
            </p>
        </div>
        <?php
    else : ?>
        <div class="flex flex-direction-column row-gap-10">
            <?php
            foreach ($reloadableTableContent as $item) :
                $level = (int) $item['Level'];
                $hosts = (int) $item['Hosts'];
                $fixableHosts = (int) $item['Fixable_hosts'];
                $packages = explode(',', (string) $item['Packages']);
                $accent = match (true) {
                    $level >= 3 => 'accent-red',
                    $level == 2 => 'accent-yellow',
                    default     => ''
                }; ?>

                <div class="host-package-item grid vulnerability-item <?= $accent ?>">
                    <div class="flex align-item-center column-gap-10 min-width-0">
                        <div class="vulnerability-severity"><?= Vulnerability::severityLabel($level) ?></div>

                        <div class="min-width-0">
                            <p class="copy"><a href="/cve/<?= rawurlencode($item['Id']) ?>" title="See the vulnerability details and the hosts affected"><?= htmlspecialchars($item['Id'], ENT_QUOTES) ?></a></p>

                            <?php
                            if (!empty($item['Title'])) : ?>
                                <p class="note"><?= htmlspecialchars($item['Title'], ENT_QUOTES) ?></p>
                                <?php
                            endif ?>

                            <p class="font-size-12 lowopacity-cst vulnerability-packages" title="Affected packages: <?= htmlspecialchars(implode(', ', $packages), ENT_QUOTES) ?>">
                                <?= htmlspecialchars(implode(', ', array_slice($packages, 0, 5)), ENT_QUOTES) . (count($packages) > 5 ? ' and ' . (count($packages) - 5) . ' more' : '') ?>
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap align-item-center justify-end column-gap-10 row-gap-5 min-width-0">
                        <span class="label-white" title="Hosts affected"><?= $hosts ?> host<?= $hosts > 1 ? 's' : '' ?></span>

                        <?php
                        if ($fixableHosts > 0) : ?>
                            <span class="label-white" title="Hosts for which the distribution has fixed this vulnerability">Fix available on <?= $fixableHosts ?></span>
                            <?php
                        endif ?>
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
