<?php
use \Controllers\Update;
use \Controllers\App\Maintenance;

if (Update::running() or Maintenance::running()) :
    if (Update::running()) {
        $title = 'UPDATE RUNNING';
        $message = 'Reposerver is currently being updated. Please try again later.';
    }

    if (Maintenance::running()) {
        $title = 'MAINTENANCE';
        $message = 'Reposerver is under maintenance. Please try again later.';
    }

    // Do not display maintenance page on /status page
    if (__ACTUAL_URI__[1] != 'status') : ?>
        <div id="maintenance-container">
            <div id="maintenance">
                <h3 class="margin-top-0"><?= $title ?></h3>
                <p><?= $message ?></p>
                <br>
                <button id="maintenance-refresh-btn" class="btn-medium-green">Refresh</button>
            </div>
        </div>
        <?php
    endif;
    unset($title, $message);
endif;
