<?php
use \Controllers\Cve\Vulnerability;
use \Controllers\Layout\Table\Render as TableRender; ?>

<section class="section-main reloadable-container" container="cve/details">
    <h3 class="copy"><?= htmlspecialchars($vulnerabilityId, ENT_QUOTES) ?></h3>

    <?php
    if (empty($details)) : ?>
        <div class="div-generic-blue">
            <div class="empty-state">
                <p class="empty-state-title">Unknown vulnerability</p>
                <p class="note">No host is affected by this vulnerability. See the <a href="/cves">vulnerabilities of the hosts</a>.</p>
            </div>
        </div>
        <?php
    else :
        $level = (int) $details['Level'];
        $cvss = Vulnerability::cvss($details);
        $mainCvss = Vulnerability::cvssMain($cvss);
        $cvssText = empty($mainCvss) ? [] : Vulnerability::cvssText($mainCvss['vector']);
        $published = $details['Published_date'] !== '' ? date('d-m-Y', strtotime($details['Published_date'])) : '';
        $modified = $details['Modified_date'] !== '' ? date('d-m-Y', strtotime($details['Modified_date'])) : '';
        $references = Vulnerability::references($details); ?>

        <div class="grid grid-rfr-1-4 column-gap-20 row-gap-20 margin-bottom-20">
            <div class="kpi-card<?= $level >= 3 ? ' accent-red' : ($level == 2 ? ' accent-yellow' : '') ?>" title="Highest severity given by the distributions of the hosts affected">
                <img src="/assets/icons/<?= $level == 4 ? 'cve-red' : ($level == 3 ? 'cve-yellow' : 'cve') ?>.svg" class="icon-np icon-medium" />
                <div>
                    <p class="kpi-value"><?= Vulnerability::severity($level) ?></p>
                    <p class="mediumopacity-cst">Severity</p>
                </div>
            </div>

            <div class="kpi-card"<?= empty($cvss) ? ' title="No CVSS score given for this vulnerability"' : ' data-tooltip-template' ?>>
                <img src="/assets/icons/shield-warning.svg" class="icon-np icon-medium" />
                <div>
                    <p class="kpi-value<?= empty($mainCvss) ? ' mediumopacity-cst' : '' ?>"><?= empty($mainCvss) ? 'Unknown' : number_format($mainCvss['score'], 1) ?></p>
                    <p class="mediumopacity-cst">CVSS score<?= empty($mainCvss) ? '' : ' (' . htmlspecialchars($mainCvss['source'], ENT_QUOTES) . ')' ?></p>
                </div>

                <?php
                // All the scores by source, the one displayed first
                if (!empty($cvss)) : ?>
                    <template>
                        <p class="tooltip-title">CVSS scores</p>
                        <div class="tooltip-properties">
                            <?php
                            foreach ([$mainCvss['source'] => $cvss[$mainCvss['source']]] + $cvss as $source => $score) : ?>
                                <span class="tooltip-property-label"><?= htmlspecialchars((string) $source, ENT_QUOTES) ?></span>
                                <span class="tooltip-property-value"><?= number_format($score['score'], 1) . ' ' . htmlspecialchars($score['vector'], ENT_QUOTES) ?></span>
                                <?php
                            endforeach ?>
                        </div>
                    </template>
                    <?php
                endif ?>
            </div>

            <div class="kpi-card">
                <img src="/assets/icons/calendar.svg" class="icon-np icon-medium" />
                <div>
                    <p class="kpi-value<?= $published === '' ? ' mediumopacity-cst' : '' ?>"><?= $published === '' ? 'Unknown' : $published ?></p>
                    <p class="mediumopacity-cst">Published</p>
                </div>
            </div>

            <div class="kpi-card">
                <img src="/assets/icons/time.svg" class="icon-np icon-medium" />
                <div>
                    <p class="kpi-value<?= $modified === '' ? ' mediumopacity-cst' : '' ?>"><?= $modified === '' ? 'Unknown' : $modified ?></p>
                    <p class="mediumopacity-cst">Last modified</p>
                </div>
            </div>
        </div>

        <div class="div-generic-blue">
            <h6 class="margin-top-0">DESCRIPTION</h6>

            <?php
            if (!empty($details['Title'])) : ?>
                <p class="margin-bottom-10"><?= htmlspecialchars($details['Title'], ENT_QUOTES) ?></p>
                <?php
            endif ?>

            <p class="mediumopacity-cst"><?= $details['Description'] !== '' ? Vulnerability::description($details['Description']) : 'No description available.' ?></p>

            <?php
            // How the vulnerability can be exploited and its impact, in plain language (CVSS vector of the score displayed)
            if (!empty($cvssText)) :
                $cvssTitle = htmlspecialchars('According to the CVSS vector of ' . $mainCvss['source'] . ': ' . $mainCvss['vector'], ENT_QUOTES); ?>
                <h6>ATTACK</h6>
                <p class="mediumopacity-cst" title="<?= $cvssTitle ?>"><?= $cvssText['attack'] . ($cvssText['conditions'] === '' ? '' : ', ' . $cvssText['conditions']) ?></p>

                <h6>IMPACT</h6>
                <p class="mediumopacity-cst" title="<?= $cvssTitle ?>"><?= $cvssText['impact'] . ($cvssText['impact_on'] === '' ? '' : ' on ' . $cvssText['impact_on']) ?></p>
                <?php
            endif;

            if (!empty($references)) : ?>
                <h6>REFERENCES</h6>

                <div class="flex flex-direction-column align-item-start row-gap-5">
                    <?php
                    // The first references only (the main page of the vulnerability first), the others on demand
                    foreach ($references as $i => $url) : ?>
                        <a href="<?= htmlspecialchars($url, ENT_QUOTES) ?>" class="wordbreakall font-size-13<?= $i >= 5 ? ' cve-reference-hidden hide' : '' ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars($url, ENT_QUOTES) ?></a>
                        <?php
                    endforeach;

                    if (count($references) > 5) : ?>
                        <span class="label-white lowopacity pointer cve-references-more-btn" more="+<?= count($references) - 5 ?>" title="Show all the references">+<?= count($references) - 5 ?></span>
                        <?php
                    endif ?>
                </div>
                <?php
            endif ?>
        </div>

        <div class="div-generic-blue">
            <h6 class="margin-top-0">AFFECTED HOSTS</h6>
            <p class="note">Hosts with packages affected by this vulnerability.</p>

            <?php TableRender::render('cve/hosts'); ?>
        </div>
        <?php
    endif ?>
</section>
