$(document).ready(function () {
    // Clear scroll position in local storage (lastScrollPosition)
    localStorage.removeItem('lastScrollPosition');
    localStorage.removeItem('scrollLock');
    localStorage.removeItem('autorefreshLock');

    // Start log scroll event listener
    scrollEventListener();

    // Start log autorefresh, with or without autoscroll
    autorefresh();
});

/**
 *  Event: show/hide step content
 */
$(document).on('click','.show-step-content-btn',function () {
    var taskId = $(this).attr('task-id');
    var step = $(this).attr('step');

    if ($('.task-step-content[task-id="' + taskId + '"][step="' + step + '"]').is(':visible')) {
        $('.task-step-content[task-id="' + taskId + '"][step="' + step + '"]').hide();
        $(this).removeClass('step-open');
    } else {
        $('.task-step-content[task-id="' + taskId + '"][step="' + step + '"]').css('display', 'grid');
        $(this).addClass('step-open');
    }
});

/**
 *  Event: view task process log (debug log)
 */
$(document).on('click','.view-task-process-log',function () {
    var id = $(this).attr('task-id');

    mymodal.loading();

    ajaxRequest(
        // Controller:
        'task',
        // Action:
        'get-task-process-log',
        // Data:
        {
            id: id
        },
        // Print success alert:
        false,
        // Print error alert:
        true
    ).then(function () {
        mymodal.print(jsonValue.message, 'Task #' + id + ' process log', true);
    }).catch(function () {
        mymodal.closeLoading();
    });
});

/**
 *  Event: enable / disable automatic scroll on log
 */
$(document).on('click','#autoscroll-btn',function () {
    var autoscroll = mycookie.get('autoscroll');

    // Enable autoscroll
    if (autoscroll == 'false') {
        enableAutoScroll();
    }

    // Disable autoscroll
    if (autoscroll == '' || autoscroll == 'true') {
        disableAutoScroll();
    }
});

/**
 *  Event: print all log (legacy logs)
 */
$(document).on('click','#display-log-btn',function () {
    var display = $(this).attr('display');

    if (display == 'true') {
        $('.getPackagesDiv').css('display', 'block');
        $('.signRepoDiv').css('display', 'block');
        $('.createRepoDiv').css('display', 'block');
        $('#display-log-btn').attr('display', 'false');
        $('#display-log-btn').attr('title', 'Hide details');
        $('#display-log-btn').find('img').attr('src', '/assets/icons/view.svg');
        $('.task-step-content').show();
    }

    if (display == 'false') {
        $('.getPackagesDiv').css('display', 'none');
        $('.signRepoDiv').css('display', 'none');
        $('.createRepoDiv').css('display', 'none');
        $('#display-log-btn').attr('display', 'true');
        $('#display-log-btn').attr('title', 'Show details');
        $('#display-log-btn').find('img').attr('src', '/assets/icons/view-off.svg');
        $('.task-step-content').hide();
    }
});

/**
 *  Event: go to the top in step log
 */
$(document).on('click','.step-top-btn',function () {
    // Retrieve task Id
    var taskId = $(this).attr('task-id');

    // Retrieve current step
    var step = $(this).attr('step');

    // Lock any other scroll from appending data
    localStorage.setItem('scrollLock', 'true');

    // Get logs from server
    // Server will return a html with the new logs
    ajaxRequest(
        // Controller:
        'task',
        // Action:
        'get-log-lines',
        // Data:
        {
            taskId: taskId,
            step: step,
            direction: 'top',
            key: ''
        },
        // Print success alert:
        false,
        // Print error alert:
        'console'
    ).then(function () {
        // If server returns logs, clear all and append them to the container, and set scroll bar position to 0
        if (jsonValue.message != '') {
            $('.task-step-content[task-id="' + taskId + '"][step="' + step + '"] .task-sub-step-container').html(jsonValue.message);
            $('.task-step-content[task-id="' + taskId + '"][step="' + step + '"]').scrollTop(0);
        }

        // Remove scroll lock
        localStorage.removeItem('scrollLock');
    });
});

/**
 *  Event: go to the bottom in step log
 */
$(document).on('click','.step-bottom-btn',function () {
    // Retrieve task Id
    var taskId = $(this).attr('task-id');

    // Retrieve current step
    var step = $(this).attr('step');

    // Lock any other scroll from appending data
    localStorage.setItem('scrollLock', 'true');

    // Get logs from server
    // Server will return a html with the new logs
    ajaxRequest(
        // Controller:
        'task',
        // Action:
        'get-log-lines',
        // Data:
        {
            taskId: taskId,
            step: step,
            direction: 'bottom',
            key: ''
        },
        // Print success alert:
        false,
        // Print error alert:
        'console'
    ).then(function () {
        // If server returns logs, clear all and append them to the container, and set scroll bar position to 0 from the bottom
        if (jsonValue.message != '') {
            $('.task-step-content[task-id="' + taskId + '"][step="' + step + '"] .task-sub-step-container').html(jsonValue.message);
            $('.task-step-content[task-id="' + taskId + '"][step="' + step + '"]').scrollTop($('.task-step-content[task-id="' + taskId + '"][step="' + step + '"]')[0].scrollHeight);
        }

        // Remove scroll lock
        localStorage.removeItem('scrollLock');

        // Enable autoscroll
        enableAutoScroll()
    });
});

/**
 *  Event: go up in step log
 */
$(document).on('click','.step-up-btn',function () {
    // Retrieve task Id
    var taskId = $(this).attr('task-id');

    // Retrieve current step
    var step = $(this).attr('step');

    // Move scroll bar up
    $('.task-step-content[task-id="' + taskId + '"][step="' + step + '"]').scrollTop($('.task-step-content[task-id="' + taskId + '"][step="' + step + '"]').scrollTop() - 100);
});

/**
 *  Event: go down in step log
 */
$(document).on('click','.step-down-btn',function () {
    // Retrieve task Id
    var taskId = $(this).attr('task-id');

    // Retrieve current step
    var step = $(this).attr('step');

    // Move scroll bar down
    $('.task-step-content[task-id="' + taskId + '"][step="' + step + '"]').scrollTop($('.task-step-content[task-id="' + taskId + '"][step="' + step + '"]').scrollTop() + 100);
});

/**
 *  Event: click on a selectable task item to toggle its hidden checkbox
 */
$(document).on('click', '.task-item-selectable', function (e) {
    // Prevent parent to be triggered
    e.stopPropagation(e);

    // Ignore clicks on action icons and the details button
    if ($(e.target).closest('.show-scheduled-task-info-btn, .toggle-subtasks-btn, .relaunch-task-btn, .stop-task-btn, .task-checkbox-input, .view-task-log-btn').length) {
        return;
    }

    // Find the hidden checkbox inside this task item and toggle it
    var checkbox = $(this).find('.task-checkbox-input');

    if (checkbox.length) {
        // click() toggles the native checked state + fires click and change events
        checkbox.click();
    }
});

/**
 *  Event: show or hide the sub-tasks of a parent task
 */
$(document).on('click','.toggle-subtasks-btn',function (e) {
    // Prevent parent to be triggered
    e.stopPropagation();

    var subTasksSelector = '.task-item-children[task-id="' + $(this).attr('task-id') + '"]';
    var subTasks = $(subTasksSelector);

    subTasks.toggle();

    if (subTasks.is(':visible')) {
        $(this).addClass('subtasks-expanded').attr('title', 'Collapse sub-tasks');
        // Keep track of the expanded state so it survives a container reload (see reloadOpenedClosedElements())
        sessionStorage.setItem(subTasksSelector + '/opened', 'true');
    } else {
        $(this).removeClass('subtasks-expanded').attr('title', 'Expand sub-tasks');
        sessionStorage.setItem(subTasksSelector + '/opened', 'false');
    }
});

/**
 *  Event: show or hide scheduled task informations
 */
$(document).on('click','.show-scheduled-task-info-btn',function (e) {
    // Prevent parent to be triggered
    e.stopPropagation();

    var taskId = $(this).attr('task-id');

    /**
     *  Show or hide task informations
     */
    $('.scheduled-task-info[task-id="' + taskId + '"]').toggle();
});

/**
 *  Event: toggle selected state on task-item when its hidden checkbox is toggled
 */
$(document).on('change', '.task-checkbox-input', function () {
    var container = $(this).closest('.task-item');

    if ($(this).is(':checked')) {
        container.addClass('task-selected');
    } else {
        container.removeClass('task-selected');
    }
});

/**
 *  Event: relaunch task
 */
$(document).on('click','.relaunch-task-btn',function (e) {
    // Prevent parent to be triggered
    e.stopPropagation();

    // Check if the button has a redirect attribute
    const redirect = $(this).attr('redirect') ? true : false;

    myalert.print('Relaunching task...');

    ajaxRequest(
        // Controller:
        'task',
        // Action:
        'relaunch',
        // Data:
        {
            id: $(this).attr('task-id')
        },
        // Print success alert:
        false,
        // Print error alert:
        true
    ).then(function () {
        // Get the new task Id from the server response
        const id = jsonValue.message && jsonValue.message.id ? jsonValue.message.id : null;

        if (!id) {
            myalert.print('Could not retrieve the new task Id', 'error');
            return;
        }

        myalert.print('Task has been relaunched using the same parameters', 'success');

        if (!redirect) {
            return;
        }

        setTimeout(function () {
            // Redirect to the newly relaunched task
            window.location.href = '/task/' + id;
        }, 1500);
        
    });
});
/**
 *  Event: click on successful/failed label to filter done tasks by status
 *  Clicking again on the active filter removes it
 */
$(document).on('click','.done-tasks-filter-btn',function () {
    var status = $(this).attr('status');

    // Delete offset cookie to reset pagination to the first page after reloading tasks list
    mycookie.delete('tables/tasks/list-done/offset');

    // Set or remove the status cookie for PHP to load the right content
    if (mycookie.get('tables/tasks/list-done/status') == status) {
        mycookie.delete('tables/tasks/list-done/status');
    } else {
        mycookie.set('tables/tasks/list-done/status', status, 1);
    }

    mytable.reload('tasks/list-done');
});

/**
 *  Event: click on the search button of done tasks, to open the search bar, or to close it and clear the search
 */
$(document).on('click','.done-tasks-search-btn',function () {
    const searchBar = $('#done-tasks-search');

    if (searchBar.hasClass('hide')) {
        saveDoneTasksSearch(true);
        searchBar.removeClass('hide');
        $(this).attr('title', 'Close and clear search');
        $('#done-tasks-search-input').focus();
        return;
    }

    // Reload the tasks list only if there was something searched
    const searched = $('#done-tasks-search-input').val().trim() !== '' || $('#done-tasks-search-domain').val() !== '' || $('#done-tasks-search-action').val() !== '' || $('#done-tasks-search-user').val() !== '';

    saveDoneTasksSearch(false);

    if (searched) {
        mytable.reload('tasks/list-done');
        return;
    }

    searchBar.addClass('hide');
    $(this).attr('title', 'Search tasks');
});

/**
 *  Event: typing in the search input of done tasks
 *  The search is saved at once, so that a reload of the tasks list in the meantime keeps it,
 *  but the tasks list is only reloaded once the user has stopped typing
 */
var doneTasksSearchTimeout;

$(document).on('input','#done-tasks-search-input',function () {
    saveDoneTasksSearch(true);

    clearTimeout(doneTasksSearchTimeout);
    doneTasksSearchTimeout = setTimeout(function () {
        mytable.reload('tasks/list-done');
    }, 400);
});

/**
 *  Event: press Escape in the search input of done tasks to clear the searched text
 */
$(document).on('keydown','#done-tasks-search-input',function (e) {
    if (e.key === 'Escape' && $(this).val() !== '') {
        $(this).val('').trigger('input');
    }
});

/**
 *  Event: select a target type, an action or a user to filter done tasks
 */
$(document).on('change','.done-tasks-search-select',function () {
    saveDoneTasksSearch(true);

    clearTimeout(doneTasksSearchTimeout);
    mytable.reload('tasks/list-done');
});
