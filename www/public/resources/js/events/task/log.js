/**
 *  Initialize the log of the task once the page is loaded (then after each reload of its container, see container.config.js)
 */
$(document).ready(function () {
    mytasklog.init();

    // Durations of the task and of its running step (more often than every second, otherwise a second could be skipped)
    setInterval(() => mytasklog.tick(), 500);
});

/**
 *  Event: the tab becomes visible again, the log is not refreshed while it is hidden
 */
document.addEventListener('visibilitychange', () => mytasklog.schedule(0));

/**
 *  Event: the page or the log of a step is scrolled
 *  The scroll events of the elements do not bubble, so they are captured
 */
document.addEventListener('scroll', function (e) {
    if (e.target === document) {
        mytasklog.onPageScroll();
    } else if (e.target.classList.contains('task-step-content')) {
        mytasklog.onStepScroll($(e.target));
    }
}, { capture: true, passive: true });

/**
 *  Event: the user may be about to scroll (mouse wheel, touch, scrollbar or keyboard)
 */
['wheel', 'pointerdown', 'keydown'].forEach(event => document.addEventListener(event, () => mytasklog.stopAnimations(), { capture: true, passive: true }));

/**
 *  Event: the mouse wheel is used in the log of a step
 *  There is no scroll event if the log is already at its beginning or at its end, whereas other lines may have to be loaded
 */
document.addEventListener('wheel', function (e) {
    const box = $(e.target).closest('.task-step-content');

    if (box.length) {
        mytasklog.onStepScroll(box);
    }
}, { passive: true });

/**
 *  Event: show/hide step content
 */
$(document).on('click','.show-step-content-btn',function () {
    mytasklog.toggleStep($(this).attr('step'));
});

/**
 *  Event: enable / disable automatic refresh and scroll
 */
$(document).on('click','#autoscroll-btn',function () {
    mytasklog.toggleFollow();
});

/**
 *  Event: go to the top in step log
 */
$(document).on('click','.step-top-btn',function () {
    mytasklog.goTo($(this).closest('.task-step-content'), 'first');
});

/**
 *  Event: go to the bottom in step log
 */
$(document).on('click','.step-bottom-btn',function () {
    mytasklog.goTo($(this).closest('.task-step-content'), 'last');
});

/**
 *  Event: go up in step log
 */
$(document).on('click','.step-up-btn',function () {
    const box = $(this).closest('.task-step-content')[0];

    mytasklog.animate(box, box.scrollTop - 100);
});

/**
 *  Event: go down in step log
 */
$(document).on('click','.step-down-btn',function () {
    const box = $(this).closest('.task-step-content')[0];

    mytasklog.animate(box, box.scrollTop + 100);
});

/**
 *  Event: typing in the search input of a step, the lines are only searched once the user has stopped typing
 */
var taskStepSearchTimeout;

$(document).on('input','.task-step-search',function () {
    const box = $(this).closest('.task-step-content');

    clearTimeout(taskStepSearchTimeout);
    taskStepSearchTimeout = setTimeout(() => mytasklog.search(box), 400);
});

/**
 *  Event: press Escape in the search input of a step to clear the searched text
 */
$(document).on('keydown','.task-step-search',function (e) {
    if (e.key === 'Escape' && $(this).val() !== '') {
        $(this).val('').trigger('input');
    }
});

/**
 *  Event: click on a label (e.g. 'downloaded', 'ignored') to filter the lines of a step
 *  Clicking again on the active filter removes it
 */
$(document).on('click','.task-step-filter-btn',function () {
    mytasklog.filter($(this).closest('.task-step-content'), $(this).attr('filter'));
});
