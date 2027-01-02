<?php
[$noStepTitle, $noStepNote] = match ($taskInfo['Status']) {
    'queued'  => ['Task queued', 'This task is waiting for its turn, its progress will be displayed here as soon as it starts.'],
    'running' => ['Task starting', 'The progress of this task will be displayed here in a moment.'],
    default   => ['No log', 'No log found for this task.']
}; ?>

<div class="empty-state">
    <p class="empty-state-title"><?= $noStepTitle ?></p>
    <p class="note"><?= $noStepNote ?></p>
</div>
