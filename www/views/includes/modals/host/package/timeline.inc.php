<?php
use \Controllers\Utils\Convert;
use \Controllers\Utils\Generate\Html\Label;
use \Controllers\Cve\Vulnerability;

// Known vulnerabilities of the package installed (see Package::generateTimeline())
if ($vulnerabilitiesCount > 0) : ?>
    <div class="div-generic-blue bck-blue-alt">
        <h6 class="margin-top-0">VULNERABILITIES</h6>
        <p class="note"><?= $vulnerabilitiesCount ?> known vulnerabilit<?= $vulnerabilitiesCount == 1 ? 'y' : 'ies' ?> in the version installed<?= $vulnerabilitiesCount > count($vulnerabilities) ? ', the ' . count($vulnerabilities) . ' most severe:' : ':' ?></p>

        <div class="flex flex-direction-column row-gap-10 margin-top-10">
            <?php
            foreach ($vulnerabilities as $item) :
                $level = (int) $item['Level'];
                $accent = match (true) {
                    $level >= 3 => 'accent-red',
                    $level == 2 => 'accent-yellow',
                    default     => ''
                }; ?>

                <div class="host-package-item grid vulnerability-item <?= $accent ?>">
                    <div class="flex align-item-center column-gap-10 min-width-0">
                        <div class="vulnerability-severity"><?= Vulnerability::severityLabel($level) ?></div>

                        <div class="min-width-0">
                            <p class="copy"><a href="/cve/<?= rawurlencode($item['Id']) ?>" title="See the vulnerability details"><?= htmlspecialchars($item['Id'], ENT_QUOTES) ?></a></p>

                            <?php
                            if (!empty($item['Title'])) : ?>
                                <p class="note"><?= htmlspecialchars($item['Title'], ENT_QUOTES) ?></p>
                                <?php
                            endif ?>
                        </div>
                    </div>

                    <div class="flex align-item-center justify-end column-gap-10 min-width-0">
                        <?= Vulnerability::fix($item) ?>
                    </div>
                </div>
                <?php
            endforeach ?>
        </div>

        <?php
        if ($vulnerabilitiesCount > count($vulnerabilities)) : ?>
            <p class="margin-top-15">
                <a href="#" class="host-package-vulnerabilities-btn" package="<?= htmlspecialchars($scannedName, ENT_QUOTES) ?>">See all the vulnerabilities of this package</a>
            </p>
            <?php
        endif ?>
    </div>

    <h6 class="margin-top-0">HISTORY</h6>
    <?php
endif ?>

<div class="timeline-wrapper">
    <div class="timeline-header">
        <h6>Date</h6>
        <h6>Version</h6>
        <h6>State</h6>
    </div>

    <div class="timeline">
        <?php
        foreach ($events as $event) :
            $securityUpdate = Convert::toBool($event['Security'] ?? false); ?>

            <div class="timeline-container timeline-state-<?= htmlspecialchars($event['State'], ENT_QUOTES) ?>">
                <div class="timeline-event">
                    <span class="timeline-pointer"></span>
                    <div class="timeline-date">
                        <p><?= DateTime::createFromFormat('Y-m-d', $event['Date'])->format('d-m-Y') ?></p>
                        <p class="lowopacity-cst"><?= htmlspecialchars($event['Time'], ENT_QUOTES) ?></p>
                    </div>

                    <div class="flex align-item-center column-gap-10" title="<?= $securityUpdate ? 'Security update' : 'Regular update' ?>">
                        <p class="copy">
                            <span class="label-<?= $securityUpdate ? 'yellow' : 'white' ?>"><?= htmlspecialchars($event['Version'], ENT_QUOTES) ?></span>
                        </p>
                    </div>

                    <div>
                        <?= Label::packageState($event['State']) ?>
                    </div>
                </div>
            </div>
            <?php
        endforeach ?>
    </div>
</div>
