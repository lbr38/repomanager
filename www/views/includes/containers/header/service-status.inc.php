<div class="reloadable-container width-100" container="header/service-status">
    <?php
    // Do not display the message if an update is running because it is normal that the service is not running during an update
    if (!\Controllers\Service\Service::isRunning() and !\Controllers\Update::running()) : ?>
        <section class="section-main">
            <div class="div-generic-blue accent-red flex column-gap-10">
                <img src="/assets/icons/error.svg" class="icon-np" />

                <div class="flex-1 min-width-0">
                    <h6 class="margin-top-0">SERVICE NOT RUNNING</h6>
                    <p>Scheduled tasks and the other background operations are not executed.</p>
                    <p class="note"><?= IS_ADMIN ? 'Restart the container to start the service again.' : 'Please contact the administrator.' ?></p>
                </div>
            </div>
        </section>
        <?php
    endif ?>
</div>
