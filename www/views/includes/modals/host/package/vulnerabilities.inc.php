<?php
use \Controllers\Cve\Vulnerability;

// Known vulnerabilities of a package installed, the most severe first (see Package::generateVulnerabilities())
$installed = 'in the version installed' . ($packageVersion !== '' ? ' (' . htmlspecialchars($packageVersion, ENT_QUOTES) . ')' : ''); ?>

<h6 class="margin-top-0">VULNERABILITIES</h6>

<?php
if ($vulnerabilitiesCount == 0) : ?>
    <p class="note">No known vulnerability <?= $installed ?>.</p>
    <?php
else : ?>
    <p class="note"><?= $vulnerabilitiesCount ?> known vulnerabilit<?= $vulnerabilitiesCount == 1 ? 'y' : 'ies' ?> <?= $installed ?><?= $vulnerabilitiesCount > count($vulnerabilities) ? ', the ' . count($vulnerabilities) . ' most severe:' : ':' ?></p>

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
    endif;
endif ?>
