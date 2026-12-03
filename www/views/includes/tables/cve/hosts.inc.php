<?php
use \Controllers\Cve\Vulnerability;
use \Controllers\Layout\Table\Render as TableRender;
use \Controllers\Utils\Generate\Html\Icon; ?>

<div class="reloadable-table" table="<?= $table ?>" offset="<?= $reloadableTableOffset ?>">
    <p class="margin-top-15 margin-bottom-15 mediumopacity-cst"><?= $reloadableTableTotalItems ?> host<?= $reloadableTableTotalItems == 1 ? '' : 's' ?> affected</p>

    <?php
    if (!empty($reloadableTableContent)) : ?>
        <div class="flex flex-direction-column row-gap-10">
            <?php
            foreach ($reloadableTableContent as $item) :
                $level = (int) $item['Level'];
                $hostname = htmlspecialchars($hostnames[$item['Host_id']] ?? 'Unknown host #' . $item['Host_id'], ENT_QUOTES, 'UTF-8', false);
                $packages = htmlspecialchars($item['Packages'], ENT_QUOTES);
                $accent = match (true) {
                    $level >= 3 => 'accent-red',
                    $level == 2 => 'accent-yellow',
                    default     => ''
                }; ?>

                <div class="host-package-item grid vulnerability-item <?= $accent ?>">
                    <div class="flex align-item-center column-gap-10 min-width-0">
                        <?= Icon::os($item['Os_family'] . ' ' . $item['Os_version']) ?>

                        <div class="min-width-0">
                            <p class="copy"><a href="/host/<?= (int) $item['Host_id'] ?>" title="See the host"><?= $hostname ?></a></p>
                            <p class="font-size-12 lowopacity-cst vulnerability-packages" title="Affected packages: <?= $packages ?>"><?= htmlspecialchars($item['Packages_short'], ENT_QUOTES) ?></p>
                        </div>
                    </div>

                    <div class="flex align-item-center justify-end column-gap-10 min-width-0">
                        <div class="vulnerability-severity"><?= Vulnerability::severityLabel($level) ?></div>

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
