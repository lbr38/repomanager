<?php
/**
 *  Lines of a step: the latest ones if it is unfolded (running step followed by the page, or step that failed), otherwise the first ones
 *  'more-before' and 'more-after' tell the page if there are others to load when the user scrolls
 */
$moreBefore = ($open and $content['more']);
$moreAfter = (!$open and ($content['more'] or $step['Status'] == 'running')); ?>

<div class="task-step-content <?= !empty($content['toolbar']) ? 'task-step-content-long' : '' ?> <?= $open ? '' : 'hide' ?>" task-id="<?= $taskId ?>" step="<?= $step['Id'] ?>" status="<?= $step['Status'] ?>">
    <?= $content['toolbar'] ?>

    <div class="task-sub-step-container" more-before="<?= $moreBefore ? 'true' : 'false' ?>" more-after="<?= $moreAfter ? 'true' : 'false' ?>">
        <?= $content['lines'] ?>
    </div>

    <div>
        <div class="step-content-btns">
            <div class="round-btn-green step-top-btn" title="Go to the top">
                <img src="/assets/icons/top.svg" class="icon" />
            </div>

            <div class="round-btn-green step-up-btn" title="Go up">
                <img src="/assets/icons/up.svg" class="icon" />
            </div>

            <div class="round-btn-green step-down-btn" title="Go down">
                <img src="/assets/icons/down.svg" class="icon" />
            </div>

            <div class="round-btn-green step-bottom-btn" title="Go to the bottom">
                <img src="/assets/icons/bottom.svg" class="icon" />
            </div>
        </div>
    </div>
</div>
