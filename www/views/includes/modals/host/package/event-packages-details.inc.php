<?php
use \Controllers\Utils\Generate\Html\Icon;
use \Controllers\Utils\Convert;
use \Controllers\Utils\Generate\Html\Label;

$eventGroups = [];

foreach ($packages as $package) {
    // Ignore package with state 'inventored'
    if ($package['State'] == 'inventored') {
        continue;
    }

    $eventGroups[$package['Time']][] = $package;
} ?>

<div class="event-packages-list">
    <div class="event-packages-row event-packages-header">
        <h6>Time</h6>
        <h6>Package name</h6>
        <h6>Version</h6>
        <h6>State</h6>
        <h6 class="text-right">Event</h6>
    </div>

    <?php
    foreach ($eventGroups as $time => $timePackages) : ?>
        <div class="event-packages-group div-generic-blue bck-blue-alt margin-left-10 margin-right-10">
            <?php
            $firstRow = true;

            foreach ($timePackages as $package) :
                $securityUpdate = Convert::toBool($package['Security'] ?? false);
                $packageName    = htmlspecialchars($package['Name'], ENT_QUOTES);
                $packageVersion = htmlspecialchars($package['Version'], ENT_QUOTES); ?>

                <div class="event-packages-row">
                    <p class="event-packages-time"><?= $firstRow ? htmlspecialchars($time, ENT_QUOTES) : '' ?></p>

                    <div class="flex align-item-center column-gap-5 min-width-200 pointer get-package-timeline" hostid="<?= $this->hostId ?>" packagename="<?= $packageName ?>" title="See package history">
                        <?= Icon::product($package['Name']) ?>
                        <p class="copy"><?= $packageName ?></p>
                    </div>

                    <div class="flex align-item-center column-gap-10" title="<?= $securityUpdate ? 'Security update' : 'Regular update' ?>">
                        <p class="copy">
                            <span class="label-<?= $securityUpdate ? 'yellow' : 'white' ?>"><?= $packageVersion ?></span>
                        </p>
                    </div>

                    <p><?= Label::packageState($package['State']) ?></p>

                    <?php
                    // No event for a package removed without the package manager (e.g. rpm -e): the inventory of the host tells it
                    if (!empty($package['Id_event'])) : ?>
                        <p class="text-right event-btn pointer" host-id="<?= $this->hostId ?>" event-id="<?= $package['Id_event'] ?>">#<?= $package['Id_event'] ?></p>
                        <?php
                    else : ?>
                        <p class="text-right lowopacity-cst" title="No event: seen in the inventory of the host">-</p>
                        <?php
                    endif ?>
                </div>
                <?php
                $firstRow = false;
            endforeach ?>
        </div>
        <?php
    endforeach ?>
</div>
