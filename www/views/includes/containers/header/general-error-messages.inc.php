<div class="reloadable-container width-100" container="header/general-error-messages">
    <?php
    /**
     *  Print the errors encountered while loading the configuration, if any
     *  Their details are only displayed to administrators: they contain server paths, and only administrators can fix them
     */
    if (__LOAD_GENERAL_ERROR > 0 or (IS_ADMIN and __LOAD_SETTINGS_YAML_ERROR > 0)) : ?>
        <section class="section-main">
            <div class="div-generic-blue accent-yellow flex column-gap-10">
                <img src="/assets/icons/warning.svg" class="icon-np" />

                <div class="flex-1 min-width-0">
                    <h6 class="margin-top-0">CONFIGURATION ERROR</h6>

                    <?php
                    if (!IS_ADMIN) : ?>
                        <p>Scheduled tasks are not executed and API requests are refused until the configuration is fixed.</p>
                        <p class="note">Please contact the administrator.</p>
                        <?php
                    endif;

                    if (IS_ADMIN) :
                        // Errors by consequence: an error in the app.yaml file does not block the scheduled tasks nor the API
                        $errors = array_filter([
                            'Scheduled tasks are not executed and API requests are refused until the following is fixed:' => __LOAD_ERROR_MESSAGES,
                            'The SSO settings of the <code>app.yaml</code> file are ignored until the following is fixed:' => __LOAD_SETTINGS_YAML_MESSAGES
                        ]); ?>

                        <div class="flex flex-direction-column row-gap-15">
                            <?php
                            foreach ($errors as $consequence => $messages) : ?>
                                <div>
                                    <p><?= $consequence ?></p>

                                    <div class="flex flex-direction-column row-gap-10 margin-top-10">
                                        <?php
                                        foreach ($messages as $error) : ?>
                                            <div class="flex column-gap-8">
                                                <p><span class="dot mediumopacity-cst">●</span></p>

                                                <div class="min-width-0">
                                                    <p class="wrapanywhere"><?= $error['message'] ?></p>
                                                    <p class="note"><?= $error['hint'] ?></p>
                                                </div>
                                            </div>
                                            <?php
                                        endforeach ?>
                                    </div>
                                </div>
                                <?php
                            endforeach ?>
                        </div>
                        <?php
                    endif ?>
                </div>
            </div>
        </section>
        <?php
    endif ?>
</div>
