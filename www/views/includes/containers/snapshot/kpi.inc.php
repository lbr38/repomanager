<section class="section-main reloadable-container" container="snapshot/kpi">
    <h3>SNAPSHOT</h3>

    <?php
    // Mirror snapshot label and accent are defined in the vars file
    if (!$isMirror && $repoController->getPackageType() == 'rpm') {
        $repository = $repoController->getName() . ' ❯ ' . $repoController->getReleasever();
        $accent = 'blue';
    }
    if (!$isMirror && $repoController->getPackageType() == 'deb') {
        $repository = $repoController->getName() . ' ❯ ' . $repoController->getDist() . ' ❯ ' . $repoController->getSection();
        $accent = 'red';
    }

    $class = 'grid-rfr-1-4';

    if (in_array($rebuild, ['needed', 'running'])) {
        $class = 'grid-rfr-1-5';

        if ($rebuild == 'needed') {
            $title = 'Repository snapshot content has been modified, metadata rebuild is required';
            $icon = 'warning';
            $text = 'Rebuild required';
            $kpiAccent = 'yellow';
        }

        if ($rebuild == 'running') {
            $title = 'A task is running on this repository snapshot';
            $icon = 'loading';
            $text = 'Rebuild running';
            $kpiAccent = 'cyan';
        }
    } ?>

    <div class="grid <?= $class ?> column-gap-20 row-gap-20 margin-bottom-15">
        <div class="kpi-card accent-<?= $accent ?>"<?= $isMirror ? '' : ' data-tooltip-template' ?>>
            <img src="/assets/icons/package.svg" class="icon-np icon-medium" />
            <div>
                <div class="flex flex-wrap align-item-center column-gap-5 row-gap-5">
                    <a href="<?= $repoUrl ?>" title="Go to the <?= $isMirror ? 'mirror' : 'repository' ?> page"><span class="label-white"><?= $isMirror ? htmlspecialchars($repository) : $repository ?></span></a>
                    <?php
                    // Environments pointing to this snapshot
                    if (!$isMirror) {
                        foreach ($snapshotEnvs as $env) {
                            echo \Controllers\Utils\Generate\Html\Label::envtag($env);
                        }
                    } ?>
                </div>
                <p class="mediumopacity-cst"><?= $isMirror ? 'Mirror' : 'Repository' ?></p>
            </div>

            <?php
            if (!$isMirror) : ?>
                <template>
                    <p class="tooltip-title">Snapshot</p>
                    <div class="tooltip-properties">
                        <span class="tooltip-property-label">Type</span>
                        <span class="tooltip-property-value"><?= htmlspecialchars($repoController->getType()) ?></span>
                        <?php
                        if ($repoController->getType() != 'local') : ?>
                            <span class="tooltip-property-label">Source</span>
                            <span class="tooltip-property-value"><?= htmlspecialchars($repoController->getSource()) ?></span>
                            <?php
                        endif;

                        if (!empty($repoController->getArch())) : ?>
                            <span class="tooltip-property-label">Architecture</span>
                            <span class="tooltip-property-value"><?= htmlspecialchars(implode(', ', $repoController->getArch())) ?></span>
                            <?php
                        endif;

                        if (!empty($repoController->getDescription())) : ?>
                            <span class="tooltip-property-label">Description</span>
                            <span class="tooltip-property-value"><?= htmlspecialchars($repoController->getDescription()) ?></span>
                            <?php
                        endif ?>
                        <span class="tooltip-property-label">GPG signature</span>
                        <span class="tooltip-property-value"><?= $repoController->getSigned() == 'true' ? 'Signed' : 'Unsigned' ?></span>
                        <span class="tooltip-property-label">Environments</span>
                        <span class="tooltip-property-value"><?= empty($snapshotEnvs) ? 'None' : htmlspecialchars(implode(', ', $snapshotEnvs)) ?></span>
                    </div>
                </template>
                <?php
            endif ?>
        </div>

        <div class="kpi-card">
            <?php
            // Previous (older) snapshot
            if (!empty($previousSnapshot)) : ?>
                <a href="<?= $previousSnapshot['url'] ?>" class="kpi-card-nav kpi-card-nav-previous" title="Previous snapshot (<?= $previousSnapshot['date'] ?>)">❮</a>
                <?php
            endif ?>

            <img src="/assets/icons/calendar.svg" class="icon-np icon-medium" />
            <div>
                <p class="kpi-value"><?= $dateFormatted ?></p>
                <p class="mediumopacity-cst">Date</p>
            </div>

            <?php
            // Next (more recent) snapshot
            if (!empty($nextSnapshot)) : ?>
                <a href="<?= $nextSnapshot['url'] ?>" class="kpi-card-nav kpi-card-nav-next" title="Next snapshot (<?= $nextSnapshot['date'] ?>)">❯</a>
                <?php
            endif ?>
        </div>

        <div class="kpi-card">
            <img src="/assets/icons/save.svg" class="icon-np icon-medium" />
            <div>
                <p class="kpi-value"><?= $repoSize ?></p>
                <p class="mediumopacity-cst">Size</p>
            </div>
        </div>

        <div class="kpi-card">
            <img src="/assets/icons/package.svg" class="icon-np icon-medium" />
            <div>
                <p class="kpi-value"><?= $packagesCount ?></p>
                <p class="mediumopacity-cst">Packages</p>
            </div>
        </div>

        <?php
        if (in_array($rebuild, ['needed', 'running'])) : ?>
            <div class="kpi-card kpi-accent-<?= $kpiAccent ?>">
                <img src="/assets/icons/<?= $icon ?>.svg" class="icon-np icon-medium" />
                <div>
                    <p class="kpi-value" title="<?= $title ?>"><?= $text ?></p>
                    <p class="mediumopacity-cst">Metadata</p>
                </div>
            </div>
            <?php
        endif ?>
    </div>
</section>
