<section class="section-main reloadable-container" container="hosts/overview">
    <?php
    use \Controllers\Utils\Generate\Html\Color;
    use \Controllers\Utils\Generate\Html\Icon;

    if ($totalHosts >= 1) : ?>
        <h3>OVERVIEW</h3>

        <div class="grid grid-rfr-1-3 column-gap-20 row-gap-20 margin-bottom-20">
            <div class="kpi-card">
                <img src="/assets/icons/server.svg" class="icon-np icon-medium" />
                <div>
                    <p class="kpi-value"><?= $totalHosts ?></p>
                    <p class="mediumopacity-cst">Host<?= $totalHosts > 1 ? 's' : '' ?></p>
                </div>
            </div>

            <div id="hosts-compliant-kpi" class="kpi-card kpi-card-ajax" autoupdate="true">
                <img src="/assets/icons/loading.svg" class="icon-np icon-medium" />
                <div>
                    <p class="kpi-value">
                        <img src="/assets/icons/loading.svg" class="icon-np icon-small" />
                    </p>
                    <p class="mediumopacity-cst">Compliant hosts</p>
                </div>
            </div>

            <div id="hosts-uptodate-kpi" class="kpi-card kpi-card-ajax">
                <img src="/assets/icons/loading.svg" class="icon-np icon-medium" />
                <div>
                    <p class="kpi-value">
                        <img src="/assets/icons/loading.svg" class="icon-np icon-small" />
                    </p>
                    <p class="mediumopacity-cst">Up-to-date hosts</p>
                </div>
            </div>
        </div>

        <div class="grid grid-rfr-1-3 column-gap-20">
            <div class="div-generic-blue" style="grid-column: span 2;">
                <h6 class="margin-top-0">OPERATING SYSTEMS</h6>

                <div class="echart-container">
                    <div id="hosts-os-chart-loading" class="echart-loading">
                        <img src="/assets/icons/loading.svg" class="icon-np" />
                    </div>

                    <div id="hosts-os-chart" class="echart"></div>
                </div>
            </div>

            <div class="div-generic-blue">
                <h6 class="margin-top-0">ARCHITECTURES</h6>

                <div class="echart-container">
                    <div id="hosts-arch-chart-loading" class="echart-loading">
                        <img src="/assets/icons/loading.svg" class="icon-np" />
                    </div>

                    <div id="hosts-arch-chart" class="echart"></div>
                </div>
            </div>
        </div>

        <div class="grid grid-rfr-1-3 column-gap-20">
            <div class="div-generic-blue">
                <h6 class="margin-top-0">KERNELS</h6>
            
                <div class="grid grid-rfr-1-2 row-gap-5 column-gap-40 margin-15">
                    <?php
                    foreach ($kernels as $kernel) : ?>
                        <div class="hosts-charts-list-label flex justify-space-between align-item-center" chart-type="kernel" kernel="<?= $kernel['Kernel'] ?>">
                            <div class="flex column-gap-5 align-item-center">
                                <!-- square figure -->
                                <span style="background-color: <?= Color::random() ?>"></span>
                                <p class="font-size-14"><?= $kernel['Kernel'] ? $kernel['Kernel'] : 'Unknown' ?></p>
                            </div>
                            <p class="font-size-14"><?= $kernel['Count'] ?></p>
                        </div>
                        <?php
                    endforeach ?>
                </div>
            </div>

            <div class="div-generic-blue">
                <h6 class="margin-top-0">PROFILES</h6>
                <div class="grid grid-rfr-1-2 row-gap-5 column-gap-40 margin-15">
                    <?php
                    foreach ($profiles as $profile) : ?>
                        <div class="hosts-charts-list-label flex justify-space-between align-item-center" chart-type="profile" profile="<?= $profile['Profile'] ?>">
                            <div class="flex column-gap-5 align-item-center">
                                <!-- square figure -->
                                <span style="background-color: <?= Color::random() ?>"></span>
                                <p class="font-size-14"><?= $profile['Profile'] ? $profile['Profile'] : 'Unknown' ?></p>
                            </div>
                            <p class="font-size-14"><?= $profile['Count'] ?></p>
                        </div>
                        <?php
                    endforeach ?>
                </div>
            </div>

            <div class="div-generic-blue">
                <h6 class="margin-top-0">ENVIRONMENTS</h6>

                <div class="echart-container">
                    <div id="hosts-env-chart-loading" class="echart-loading">
                        <img src="/assets/icons/loading.svg" class="icon-np" />
                    </div>

                    <div id="hosts-env-chart" class="echart"></div>
                </div>
            </div>

            <div class="div-generic-blue">
                <h6 class="margin-top-0">AGENT STATUS</h6>

                <div class="echart-container">
                    <div id="hosts-agent-status-chart-loading" class="echart-loading">
                        <img src="/assets/icons/loading.svg" class="icon-np" />
                    </div>

                    <div id="hosts-agent-status-chart" class="echart"></div>
                </div>
            </div>

            <div class="div-generic-blue">
                <h6 class="margin-top-0">AGENT VERSION</h6>

                <div class="echart-container">
                    <div id="hosts-agent-version-chart-loading" class="echart-loading">
                        <img src="/assets/icons/loading.svg" class="icon-np" />
                    </div>

                    <div id="hosts-agent-version-chart" class="echart"></div>
                </div>
            </div>

            <div class="div-generic-blue relative">
                <h6 class="margin-top-0">HOSTS REQUIRING REBOOT</h6>
                
                <div id="hosts-requiring-reboot-chart" class="flex justify-center align-item-center">
                    <div>
                        <p><?= $rebootRequiredCount ?></p>
                    </div>

                    <?php
                    if ($rebootRequiredCount > 0) : ?>
                        <div id="hosts-requiring-reboot-chart-list">
                            <?php
                            foreach ($rebootRequiredList as $rebootRequiredHost) : ?>
                                <div class="flex align-item-center column-gap-10 div-generic-blue margin-bottom-0">
                                    <div>
                                        <?= Icon::os($rebootRequiredHost['Os']) ?>
                                    </div>

                                    <div class="flex flex-direction-column row-gap-4">
                                        <span class="copy">
                                            <a href="/host/<?= $rebootRequiredHost['Id'] ?>" target="_blank" rel="noopener noreferrer">
                                                <?= $rebootRequiredHost['Hostname'] ?>
                                            </a>
                                        </span>
                                        <span class="copy font-size-12 lowopacity-cst" title="<?= $rebootRequiredHost['Hostname'] ?> IP address"><?= $rebootRequiredHost['Ip'] ?></span>
                                    </div>
                                </div>
                                <?php
                            endforeach ?>
                        </div>
                        <?php
                    endif ?>
                </div>
            </div>
        </div>

        <script nonce="<?= \Controllers\App\Csp::nonce() ?>">
            $(document).ready(function() {
                EChart.recreate('bar', 'hosts-os-chart');
                EChart.recreate('nightingale', 'hosts-arch-chart');
                EChart.recreate('nightingale', 'hosts-env-chart');
                EChart.recreate('nightingale', 'hosts-agent-status-chart');
                EChart.recreate('nightingale', 'hosts-agent-version-chart');
            });
        </script>
        <?php
    endif; ?>
</section>
