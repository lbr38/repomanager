<?php
$icon = null;
$message = '';

// If the step is running
if ($step['Status'] == 'running') {
    $icon = 'loading.svg';
    $message = 'Running' . (!empty($progress) ? ' (' . $progress . ')' : '');
}

// If the step has an error
if ($step['Status'] == 'error') {
    $icon = 'error.svg';
    $message = 'Error';
}

// If the step is stopped
if ($step['Status'] == 'stopped') {
    $icon = 'warning-red.svg';
    $message = 'Task stopped by the user';
}

// If the step has a warning
if ($step['Status'] == 'warning') {
    $icon = 'warning.svg';
    $message = 'Completed with warnings';
}

// If the step is completed
if ($step['Status'] == 'completed') {
    $icon = 'check.svg';
    $message = 'Completed';
}

// If a custom message is set, use it
if (!empty($step['Message'])) {
    $message = $step['Message'];
} ?>

<div class="task-step <?= $hasLines ? 'show-step-content-btn pointer' : '' ?> <?= $open ? 'step-open' : '' ?>" task-id="<?= $taskId ?>" step="<?= $step['Id'] ?>" status="<?= $step['Status'] ?>">
    <div class="task-step-title">
        <!-- Step title -->
        <p><?= $step['Title'] ?></p>

        <!-- Step status -->
        <div class="task-step-status">
            <div class="flex column-gap-10 align-item-center">
                <?php
                if ($icon != null) {
                    echo '<img src="/assets/icons/' . $icon . '" class="icon-np" />';
                }

                echo '<p>' . $message . '</p>'; ?>
            </div>
        </div>

        <!-- Step duration -->
        <div class="flex flex-direction-column row-gap-5 align-item-right justify-end">
            <?php
            echo '<p class="font-size-13">' . \Controllers\Utils\Convert::microtimeToTime($step['Start']) . '</p>';

            // The duration of the running step is updated every second by the page
            if ($step['Status'] == 'running' and $taskRunning) {
                $elapsed = max(0, microtime(true) - $step['Start']);
                echo '<p class="font-size-13 task-live-duration" timer="step-' . $step['Id'] . '" elapsed="' . round($elapsed, 1) . '">' . \Controllers\Utils\Convert::microtimeToHuman($elapsed) . '</p>';
            } elseif (!empty($step['Duration'])) {
                echo '<p class="font-size-13">' . \Controllers\Utils\Convert::microtimeToHuman($step['Duration']) . '</p>';
            } ?>
        </div>
    </div>
</div>
