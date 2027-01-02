<div class="reloadable-container width-100" container="header/general-log-messages">
    <?php
    /**
     *  Print info or error logs if any
     *  Only to administrators: logs can contain internal details (paths, commands output...)
     */
    if (IS_ADMIN and LOG > 0) : ?>
        <section class="section-main">
            <div class="div-generic-blue <?= in_array('error', array_column(LOG_MESSAGES, 'Type')) ? 'accent-red' : 'accent-blue' ?>">
                <div class="flex align-item-center column-gap-10">
                    <h6 class="margin-0">LOG MESSAGES</h6>
                    <span class="label-count"><?= LOG ?></span>
                </div>

                <?php
                if (LOG > count(LOG_MESSAGES)) {
                    echo '<p class="note">Only the ' . count(LOG_MESSAGES) . ' most recent messages are displayed.</p>';
                } ?>

                <div class="flex flex-direction-column row-gap-15 margin-top-15">
                    <?php
                    foreach (LOG_MESSAGES as $log) : ?>
                        <div class="flex column-gap-10">
                            <img src="/assets/icons/<?= $log['Type'] == 'error' ? 'error' : 'check' ?>.svg" class="icon-np" />

                            <div class="flex-1 min-width-0">
                                <div class="flexrc d-align-item-center justify-space-between column-gap-50 row-gap-5">
                                    <div class="min-width-0">
                                        <p class="wrapanywhere"><?= htmlspecialchars($log['Message']) ?></p>
                                        <p class="note"><?= DateTime::createFromFormat('Y-m-d', $log['Date'])->format('d-m-Y') . ' ' . $log['Time'] ?> <span class="dot mediumopacity-cst">●</span> <?= htmlspecialchars($log['Component']) ?></p>
                                    </div>

                                    <div class="flex column-gap-15">
                                        <?php
                                        if (!empty($log['Details'])) : ?>
                                            <div class="flex align-item-center column-gap-5 mediumopacity pointer general-log-show-info-btn" log-id="<?= $log['Id'] ?>" title="More info">
                                                <img src="/assets/icons/info.svg" class="icon" />
                                                <p class="nowrap">More info</p>
                                            </div>
                                            <?php
                                        endif ?>

                                        <div class="flex align-item-center column-gap-5 mediumopacity pointer general-log-acquit-btn" log-id="<?= $log['Id'] ?>" title="Mark as read">
                                            <img src="/assets/icons/enabled.svg" class="icon" />
                                            <p class="nowrap">Mark as read</p>
                                        </div>
                                    </div>
                                </div>

                                <?php
                                if (!empty($log['Details'])) {
                                    echo '<pre class="codeblock general-log-details margin-top-10 hide" log-id="' . $log['Id'] . '">' . htmlspecialchars($log['Details']) . '</pre>';
                                } ?>
                            </div>
                        </div>
                        <?php
                    endforeach ?>
                </div>
            </div>
        </section>
        <?php
    endif ?>
</div>
