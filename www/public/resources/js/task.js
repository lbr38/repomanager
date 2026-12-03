/**
 *  Show / hide the fields according to the selected package type (rpm or deb)
 */
function newRepoFormPrintFields()
{
    // Retrieve the value of the 'repoType' radio button
    const repoType = $('.task-form-params[action="create"]').find('input:radio[name="repo-type"]:checked').val();

    // Retrieve the value of the 'package-type' radio button
    const packageType = $('.task-form-params[action="create"]').find('input:radio[name="package-type"]:checked').val();

    // Match the form block accent color with the selected package type
    $('.task-form-params[action="create"]').removeClass('form-block-accent-blue form-block-accent-red').addClass(packageType == 'deb' ? 'form-block-accent-red' : 'form-block-accent-blue');

    // Hide all fields
    $('.task-form-params').find('[field-type]').hide();

    // Depending on the type of repo and packages selected, display only the fields related to this type of repo and packages
    $('.task-form-params').find('[field-type~=' + repoType + '][field-type~=' + packageType + ']').show();

    // A curated repository needs a source repository: without source for the selected package type, only the warning is shown, the rest of the
    // form, scheduling and button are hidden
    const form = $('.task-form-params[action="create"]').not('[domain="mirror"]');
    const noSource = repoType == 'curated' && form.find('select.task-param[param-name="source"][package-type="' + packageType + '"]').length == 0;

    form.find('.form-require-source').toggleClass('hide', noSource);
    form.siblings('.task-schedule-form-params, br, .task-confirm-btn').toggleClass('hide', noSource);
}

/**
 *  Warn when several rpm architectures are selected, as per-arch metadata files are not merged
 */
function newRepoFormArchWarning()
{
    // Selecting noarch or src alongside a single arch is the common case, don't warn for it
    const archs = ($('select.task-param[param-name="arch"][package-type="rpm"]').val() || []).filter(arch => !['noarch', 'src'].includes(arch));

    $('#rpm-multiple-archs-warning').toggleClass('hide', archs.length < 2);
}

/**
 *  Event: show / hide task inputs depending on the selected repo type or package type
 */
$(document).on('change','input:radio[name="repo-type"], input:radio[name="package-type"]',function () {
    newRepoFormPrintFields();
});

/**
 *  Event: warn when several rpm architectures are selected
 */
$(document).on('change','select.task-param[param-name="arch"][package-type="rpm"]',function () {
    newRepoFormArchWarning();
});

/**
 *  Event: show / hide task inputs depending on the selected schedule type
 */
$(document).on('change','input:radio[param-name="schedule-type"]',function () {
    // Get task id if a task-id attribute is defined in the form (it's the case with scheduled tasks edit form)
    const taskId = $(this).attr('task-id') ? $(this).attr('task-id') : null;

    // If a task id is defined, then target only the form with this task id
    if (taskId != null) {
        var form = '.task-schedule-form-params[task-id="' + taskId + '"]';
        var uniqueInput = 'input:radio[param-name="schedule-type"][value="unique"][task-id="' + taskId + '"]';
        var recurringInput = 'input:radio[param-name="schedule-type"][value="recurring"][task-id="' + taskId + '"]';
    } else {
        var form = '.task-schedule-form-params';
        var uniqueInput = 'input:radio[param-name="schedule-type"][value="unique"]';
        var recurringInput = 'input:radio[param-name="schedule-type"][value="recurring"]';
    }

    // Case it is a unique task
    if ($(uniqueInput).is(":checked")) {
        $(form).find('.task-schedule-unique-input').show();
        $(form).find('.task-schedule-time-input').show();
        $(form).find('.task-schedule-recurring-frequency-input').hide();
        $(form).find('.task-schedule-recurring-day-input').hide();
        $(form).find('.task-schedule-recurring-monthly-input').hide();
        $(form).find('.task-schedule-recurring-cron-input').hide();
        $(form).find('.task-schedule-reminder-input').show();
        $(form).find('input[type="checkbox"][param-name="schedule-notify-error"]').prop('checked', true);
        $(form).find('input[type="checkbox"][param-name="schedule-notify-success"]').prop('checked', true);
    }

    // Case it is a recurring task
    if ($(recurringInput).is(":checked")) {
        $(form).find('.task-schedule-recurring-frequency-input').show();
        $(form).find('.task-schedule-unique-input').hide();
        $(form).find('.task-schedule-recurring-cron-input').hide();
        // Hourly and daily tasks always run within the day, a reminder days before would never be sent
        $(form).find('.task-schedule-reminder-input').toggle(!['hourly', 'daily'].includes($(form).find('select[param-name="schedule-frequency"]').val()));
        // Disable notification on success by default for recurring tasks to avoid spamming users with notifications
        $(form).find('input[type="checkbox"][param-name="schedule-notify-error"]').prop('checked', true);
        $(form).find('input[type="checkbox"][param-name="schedule-notify-success"]').prop('checked', false);
    }
}).trigger('change');

/**
 *  Event: show / hide task inputs depending on the schedule frequency
 */
$(document).on('change','select.task-param[param-name="schedule-frequency"]',function () {
    const frequency = $(this).val();

    // Get task id if a task-id attribute is defined in the form (it's the case with scheduled tasks edit form)
    const taskId = $(this).attr('task-id') ? $(this).attr('task-id') : null;

    // If a task id is defined, then target only the form with this task id
    if (taskId != null) {
        var form = '.task-schedule-form-params[task-id="' + taskId + '"]';
    } else {
        var form = '.task-schedule-form-params';
    }

    $(form).find('.task-schedule-reminder-input').toggle(!['hourly', 'daily'].includes(frequency));

    if (frequency == 'hourly') {
        $(form).find('.task-schedule-recurring-day-input').hide();
        $(form).find('.task-schedule-time-input').hide();
        $(form).find('.task-schedule-recurring-monthly-input').hide();
        $(form).find('.task-schedule-recurring-cron-input').hide();
    }

    if (frequency == 'daily') {
        $(form).find('.task-schedule-recurring-day-input').hide();
        $(form).find('.task-schedule-time-input').show();
        $(form).find('.task-schedule-recurring-monthly-input').hide();
        $(form).find('.task-schedule-recurring-cron-input').hide();
    }

    if (frequency == 'weekly') {
        $(form).find('.task-schedule-recurring-day-input').show();
        $(form).find('.task-schedule-time-input').show();
        $(form).find('.task-schedule-recurring-monthly-input').hide();
        $(form).find('.task-schedule-recurring-cron-input').hide();
    }

    if (frequency == 'monthly') {
        $(form).find('.task-schedule-recurring-monthly-input').show();
        $(form).find('.task-schedule-time-input').show();
        $(form).find('.task-schedule-recurring-day-input').hide();
        $(form).find('.task-schedule-recurring-cron-input').hide();
    }

    if (frequency == 'cron') {
        $(form).find('.task-schedule-recurring-cron-input').show();
        $(form).find('.task-schedule-recurring-day-input').hide();
        $(form).find('.task-schedule-time-input').hide();
        $(form).find('.task-schedule-recurring-monthly-input').hide();
    }
}).trigger('change');

/**
 *  Event: click on a snap-container to select the snapshot
 *  Do not trigger if the user clicked on a link (<a>) or an environment tag (.snap-env)
 */
$(document).on('click', '.snap-container', function (e) {
    // Ignore clicks on links, environment tags/containers, or the checkbox itself
    if ($(e.target).closest('a, .snap-env-container, .snap-env, input[name="checkbox-repo"]').length) {
        return;
    }

    // Find the checkbox inside this container and toggle it
    var checkbox = $(this).find('input[name="checkbox-repo"]');

    if (checkbox.length) {
        checkbox.click();
    }
});

/**
 *  Event: toggle selected state on snap-container when checkbox is checked/unchecked
 */
$(document).on('change', 'input[name="checkbox-repo"]', function () {
    var container = $(this).closest('.snap-container');

    if ($(this).is(':checked')) {
        container.addClass('snap-selected');
    } else {
        container.removeClass('snap-selected');
    }
});

/**
 *  Event: when a checkbox is checked/unchecked
 */
$(document).on('click',"input[name=checkbox-repo]",function () {
    // Selecting a snapshot cancels any environment selection, as the two selections are mutually exclusive
    if ($(this).is(':checked')) {
        $('#repositories-list').find('.select-env-checkbox:checked').each(function () {
            $(this).prop('checked', false).trigger('change');
        });
    }

    // The buttons that will be displayed in the confirm box
    var buttons = [];

    // Retrieve checkbox's group id
    const groupId = $(this).attr('group-id');

    // Count the number of checked checkboxes
    const count_checked = $('#repositories-list').find('input[name=checkbox-repo]:checked').length;

    // If all checkboxes are unchecked then we hide all action buttons
    if (count_checked == 0) {
        myconfirmbox.close();
        $('#repositories-list').find('input[name=checkbox-repo]').removeAttr('style');
        $('#repositories-list').find('.snap-container').removeClass('snap-selected');
        $('.repos-list-group[group-id=' + groupId + ']').find('.repos-list-group-select-latest-btns').addClass('hide').hide();
        $('.repos-list-group[group-id=' + groupId + ']').find('.repos-list-select-all-btns').addClass('hide').hide();
        $('.repos-list-group-select-latest-btns[group-id="' + groupId + '"]').attr('status', '').find('input[type="checkbox"]').prop('checked', false);
        $('.repos-list-select-all-btns[group-id="' + groupId + '"]').attr('status', '').find('input[type="checkbox"]').prop('checked', false);
        return;
    }

    // Define confirm box buttons depending on the allowed actions
    if (myrepopermission.allowedAction('update')) {
        buttons.push(
            {
                'text': 'Update',
                'callback': function () {
                    executeAction('update')
                }
            }
        );
    }

    if (myrepopermission.allowedAction('duplicate')) {
        buttons.push(
            {
                'text': 'Duplicate',
                'callback': function () {
                    executeAction('duplicate');
                }
            }
        );
    }

    if (myrepopermission.allowedAction('env')) {
        buttons.push(
            {
                'text': 'Point an environment',
                'callback': function () {
                    executeAction('env');
                }
            }
        );
    }

    if (myrepopermission.allowedAction('rebuild')) {
        buttons.push(
            {
                'text': 'Rebuild',
                'callback': function () {
                    executeAction('rebuild');
                }
            }
        );
    }

    // Install is always allowed by default
    buttons.push(
        {
            'text': 'Install',
            'callback': function () {
                executeAction('install')
            }
        }
    );

    if (myrepopermission.allowedAction('delete')) {
        buttons.push(
            {
                'text': 'Delete',
                'color': 'red',
                'callback': function () {
                    executeAction('delete');
                }
            }
        );
    }

    myconfirmbox.print(
        {
            'title': 'Execute an action',
            'message': count_checked + ' snapshot' + (count_checked > 1 ? 's' : '') + ' selected',
            'id': 'repo-actions-confirm-box',
            'buttons': buttons
        }
    );

    // Show 'select all latest snapshots' buttons
    $('.repos-list-group[group-id=' + groupId + ']').find('.repos-list-group-select-latest-btns').removeClass('hide').css('display', 'flex');
    $('.repos-list-group[group-id=' + groupId + ']').find('.repos-list-select-all-btns').removeClass('hide').css('display', 'flex');

    /**
     *  If there is at least 1 checkbox checked then we display all the other checkboxes
     *  All checked checkboxes are set to opacity = 1
     */
    $('#repositories-list').find('input[name=checkbox-repo]').css("visibility", "visible");
    $('#repositories-list').find('input[name=checkbox-repo]:checked').css("opacity", "1");

    syncRepoGroupSelectionButtons(groupId);
});

/**
 *  Count the selected snapshots of a repositories group, repositories and mirrors snapshots
 */
function countRepoGroupSelection(groupId)
{
    return $('.repos-list-group[group-id=' + groupId + ']').find('input[name=checkbox-repo]:checked, .mirror-snap-container.snap-selected').length;
}

function syncRepoGroupSelectionButtons(groupId)
{
    // Keep both buttons in sync when a group has no selected snapshots.
    if (countRepoGroupSelection(groupId) === 0) {
        $('.repos-list-group-select-latest-btns[group-id="' + groupId + '"]').attr('status', '').find('input[type="checkbox"]').prop('checked', false);
        $('.repos-list-select-all-btns[group-id="' + groupId + '"]').attr('status', '').find('input[type="checkbox"]').prop('checked', false);
    }
}

/**
 *  Unselect all snapshots and environments of the repositories list
 */
/**
 *  Clear repositories selection
 *  closeConfirmBox: false when the caller prints its own confirm box right after, closing it would remove the new one at the end of the close animation
 */
function clearReposSelection(closeConfirmBox = true)
{
    const list = $('#repositories-list');

    list.find('input[name=checkbox-repo]').prop('checked', false).removeAttr('style');
    list.find('.snap-container').removeClass('snap-selected');
    list.find('.select-env-checkbox').prop('checked', false);
    list.find('.snap-env-container').removeClass('env-selected');

    $('.repos-list-group-select-latest-btns, .repos-list-select-all-btns').attr('status', '').addClass('hide').hide().css({'opacity': '', 'filter': ''}).find('input[type="checkbox"]').prop('checked', false);

    if (closeConfirmBox) {
        myconfirmbox.close();
    }
}

function executeAction(action)
{
    var repos = [];

    /**
     *  Loop through all checked repos and retrieve their id
     */
    $('#repositories-list').find('input[name=checkbox-repo]:checked').each(function () {
        var obj = {};

        /**
         *  Retrieving the repo id and status
         */
        obj['repo-id'] = $(this).attr('repo-id');
        obj['snap-id'] = $(this).attr('snap-id');
        obj['env-id'] = $(this).attr('env-id');
        obj['repo-status'] = $(this).attr('repo-status');

        repos.push(obj);
    });

    /**
     *  Execute the selected action
     */
    var repos = JSON.stringify(repos);

    /**
     *  If the action is 'install', then get the install panel
     */
    if (action == 'install') {
        mypanel.get('repos/install', {
            repos: repos
        });
    /**
     *  Otherwise, get the task panel for the selected action
     */
    } else {
        mypanel.get('repos/task', {
            action: action,
            repos: repos
        });
    }

    // Remove checked checkboxes from sessionStorage to avoid re-executing an action on the same repos
    mysessionstorage.removeStartWith('checkbox/')
}

/**
 *  Event: Click on snapshots selection buttons ('latest' or 'all')
 */
$(document).on('click', '.repos-list-group-select-latest-btns, .repos-list-select-all-btns', function () {
    var latestRepoId = '';
    const button = $(this);
    const isLatestButton = $(this).hasClass('repos-list-group-select-latest-btns');
    const buttonSelector = isLatestButton ? '.repos-list-group-select-latest-btns' : '.repos-list-select-all-btns';
    const oppositeButtonSelector = isLatestButton ? '.repos-list-select-all-btns' : '.repos-list-group-select-latest-btns';

    // Retrieve group Id
    const groupId = $(this).attr('group-id');
    const group = $('.repos-list-group[group-id=' + groupId + ']');

    // Retrieve all repos in the group
    const reposCheckboxes = group.find('input[name=checkbox-repo]');

    // Retrieve select status
    const status = $(this).attr('status');

    // The buttons select the mirrors snapshots of the group when it only has mirrors, or when a mirrors selection is in progress
    // (the repositories and mirrors selections are mutually exclusive, see events/mirror/actions.js)
    const hasMirrors = group.find('.mirror-snap-container').length > 0;
    const mirrorSelection = $('.mirror-snap-container.snap-selected, .mirror-env-container.env-selected').length > 0;
    const mirrors = hasMirrors && (reposCheckboxes.length == 0 || mirrorSelection);

    // Selecting clears the selection of the other type: ask the user to confirm first, the click is replayed if they continue
    if (status != 'selected') {
        const confirmClear = mirrors ? mirrorConfirmClearReposSelection : mirrorConfirmClearSelection;

        if (confirmClear(function () {
            button.trigger('click');
        })) {
            return;
        }
    }

    // If current status is not 'selected', then select snapshots according to button type
    if (status != 'selected') {
        if (mirrors) {
            mirrorSelectGroupSnapshots(groupId, isLatestButton, true);
        } else {
            reposCheckboxes.each(function () {
                if (isLatestButton) {
                    // The latest snap is the first snap in the list for each repo.
                    if ($(this).attr('repo-id') != latestRepoId) {
                        if (!$(this).is(':checked')) {
                            $(this).click();
                        }
                    } else {
                        // Make sure only latest snapshots remain selected.
                        if ($(this).is(':checked')) {
                            $(this).click();
                        }
                    }
                } else {
                    // Select all snapshots.
                    if (!$(this).is(':checked')) {
                        $(this).click();
                    }
                }

                latestRepoId = $(this).attr('repo-id');
            });
        }

        // Set status
        $(buttonSelector + '[group-id="' + groupId + '"]').attr('status', 'selected');
        $(oppositeButtonSelector + '[group-id="' + groupId + '"]').attr('status', '').find('input[type="checkbox"]').prop('checked', false);

        // Make sure the active selection button is visible and checked.
        $(buttonSelector + '[group-id="' + groupId + '"]').removeClass('hide').css('display', 'flex');
        $(buttonSelector + '[group-id="' + groupId + '"]').css('opacity', '1');
        $(buttonSelector + '[group-id="' + groupId + '"]').css('filter', 'initial');
        $(buttonSelector + '[group-id="' + groupId + '"]').find('input[type="checkbox"]').prop('checked', true);

        return;
    }

    // Otherwise, uncheck all checkboxes in the group
    if (mirrors) {
        mirrorSelectGroupSnapshots(groupId, isLatestButton, false);
    } else {
        reposCheckboxes.each(function () {
            if ($(this).is(':checked')) {
                $(this).click();
            }
        });
    }

    // Set status and visual state on both buttons when no selection remains.
    syncRepoGroupSelectionButtons(groupId);

    if (countRepoGroupSelection(groupId) === 0) {
        $('.repos-list-group-select-latest-btns[group-id="' + groupId + '"]').addClass('hide').hide().css('opacity', '').css('filter', '');
        $('.repos-list-select-all-btns[group-id="' + groupId + '"]').addClass('hide').hide().css('opacity', '').css('filter', '');
    }
});

/**
 *  Event: Schedule a task
 */
$(document).on('click',".task-schedule-btn", function () {
    // Find parent task-form
    const form = $(this).parents('#task-form');

    // Change button text and color if schedule is checked
    if ($(this).is(':checked')) {
        form.find('.task-schedule-params').show();
        form.find('.task-confirm-btn').removeClass('btn-large-red');
        form.find('.task-confirm-btn').addClass('btn-large-green');
        form.find('.task-confirm-btn').html('Schedule');
    } else {
        form.find('.task-schedule-params').hide();
        form.find('.task-confirm-btn').removeClass('btn-large-green');
        form.find('.task-confirm-btn').addClass('btn-large-red');
        form.find('.task-confirm-btn').html('Execute now');
    }
});

/**
 *  Event: submit task form
 */
$(document).on('submit','#task-form',function (e) {
    e.preventDefault();

    // Main object that will contain the schedule parameters
    var scheduleObj = {};

    // Main array that will contain all the parameters of each repo to be processed (1 or more repos depending on the user's selection)
    var taskParams = [];

    // Retrieve the schedule parameters
    $(this).find('.task-schedule-form-params').each(function () {
        $(this).find('.task-param').each(function () {
            // Parameter name (input name)
            const name = $(this).attr('param-name');

            // If the input is a checkbox and it's checked then its value will be 'true' otherwise 'false'
            if ($(this).attr('type') == 'checkbox') {
                if ($(this).is(":checked")) {
                    var value = 'true';
                } else {
                    var value = 'false';
                }

            // If the input is a radio button then we only retrieve its value if it is checked, otherwise we move on to the next parameter
            } else if ($(this).attr('type') == 'radio') {
                if ($(this).is(":checked")) {
                    var value = $(this).val();
                } else {
                    return; // return is the equivalent of 'continue' for jquery loops .each()
                }
            // If the input is not a checkbox then we retrieve its value
            } else {
                var value = $(this).val();
            }

            scheduleObj[name] = value;
        });
    });

    // Retrieve the parameters entered in the form
    $(this).find('.task-form-params').each(function () {
        // Object that will contain the parameters entered in the form for this repo
        var obj = {};

        // Retrieve the task action
        obj['action'] = $(this).attr('action');

        // Mirrors tasks are identified by their domain and target a mirror Id
        if ($(this).attr('domain')) {
            obj['domain'] = $(this).attr('domain');

            if (obj['action'] != 'create') {
                obj['mirror-id'] = $(this).attr('mirror-id');
            }

            if ($(this).attr('mirror-snap-id')) {
                obj['mirror-snap-id'] = $(this).attr('mirror-snap-id');
            }

        // If action is not 'create' then we retrieve the snap id and env id
        } else if (obj['action'] != 'create') {
            obj['repo-id'] = $(this).attr('repo-id');
            obj['snap-id'] = $(this).attr('snap-id');
            obj['env-id']  = $(this).attr('env-id');
        }

        /**
         *  If action is 'create', retrieve the package type
         *  It will be used to get the correct parameters for the selected package type (rpm or deb)
         */
        if (obj['action'] == 'create') {
            packageType = $(this).find('.task-param[param-name="package-type"]:checked').val();
        }

        /**
         *  Retrieve the parameters entered by the user and push them into the object
         *  There is no associative array in js so we push an object.
         */
        $(this).find('.task-param').each(function () {
            /**
             *  If the input has an attribute 'package-type' ('create' form only)
             *  then only retrieve input value if its package type is the same as the selected package type
             *  Else continue to the next parameter
             */
            if (obj['action'] == 'create') {
                if ($(this).attr('package-type')) {
                    if ($(this).attr('package-type') != packageType && $(this).attr('package-type') != 'all') {
                        return; // continue
                    }
                }
            }

            // Retrieve the parameter name (input name) and its value (input value)
            var name = $(this).attr('param-name');

            // If the input is a checkbox and it is checked then its value will be 'true', otherwise 'false'
            if ($(this).attr('type') == 'checkbox') {
                if ($(this).is(":checked")) {
                    var value = 'true';
                } else {
                    var value = 'false';
                }

            // If the input is a radio button then we only retrieve its value if it is checked, otherwise we move on to the next parameter
            } else if ($(this).attr('type') == 'radio') {
                if ($(this).is(":checked")) {
                    var value = $(this).val();
                } else {
                    return; // return is the equivalent of 'continue' for jquery loops .each()
                }
            // If the input is not a checkbox then we retrieve its value
            } else {
                var value = $(this).val();
            }

            // If the parameter name contains dots, we create nested sub-objects accordingly
            if (name.includes('.')) {
                var parts = name.split('.');
                var ref = obj;
                for (var i = 0; i < parts.length; i++) {
                    if (i === parts.length - 1) {
                        ref[parts[i]] = value;
                    } else {
                        if (typeof ref[parts[i]] !== 'object' || ref[parts[i]] === null) {
                            ref[parts[i]] = {};
                        }
                        ref = ref[parts[i]];
                    }
                }
            } else {
                obj[name] = value;
            }
        });

        // Add the schedule parameters to the task itself
        obj['schedule'] = scheduleObj;

        // Push each repo parameter into the main array
        taskParams.push(obj);
    });

    // Convert the main array to JSON format and send it to php for verification of the parameters
    const taskParamsJson = JSON.stringify(taskParams);

    // for debug only
    // console.log(taskParamsJson);

    ajaxRequest(
        // Controller:
        'task',
        // Action:
        'validate-execute',
        // Data:
        {
            taskParams: taskParamsJson,
        },
        // Print success alert:
        true,
        // Print error alert:
        true,
    ).then(function () {
        mypanel.close();

        // Unselect all repositories and environments
        clearReposSelection();

        // A scheduled task does not trigger any server-side reload of the list, unlike an immediate one
        mycontainer.reload('repos/list');
        mycontainer.reload('repos/kpi');
    });

    return false;
});

/**
 *  Event: Edit one or multiple scheduled tasks
 */
$(document).on('click','#edit-scheduled-tasks-btn',function () {
    var tasks = [];

    // Loop through all schedule forms and retrieve the parameters
    $('.task-schedule-form-params').each(function () {
        // Object that will contain the parameters of this task
        var obj = {
            id: $(this).attr('task-id'),
            schedule: {
                scheduled: 'true'
            }
        };

        // Retrieve the schedule parameters entered by the user and push them into the object
        $(this).find('.task-param').each(function () {
            // Retrieve the parameter name (input name) and its value (input value)
            var param_name = $(this).attr('param-name');

            // If the input is a checkbox and it is checked then its value will be 'true'
            // If it is not checked then its value will be 'false'
            if ($(this).attr('type') == 'checkbox') {
                if ($(this).is(":checked")) {
                    var param_value = 'true';
                } else {
                    var param_value = 'false';
                }

            // If the input is a radio button then we only retrieve its value if it is checked, otherwise we move on to the next parameter
            } else if ($(this).attr('type') == 'radio') {
                if ($(this).is(":checked")) {
                    var param_value = $(this).val();
                } else {
                    return; // return is the equivalent of 'continue' for jquery loops .each()
                }
            } else {
                // If the input is not a checkbox then we retrieve its value
                var param_value = $(this).val();
            }

            obj.schedule[param_name] = param_value;
        });

        // Push the schedule parameters of this task into the main array
        tasks.push(obj);
    });

    // Convert the main array to JSON format and send it to php for verification of the parameters
    tasks = JSON.stringify(tasks);

    // debug only
    // console.log(tasks);

    ajaxRequest(
        // Controller:
        'task',
        // Action:
        'edit-scheduled-tasks',
        // Data:
        {
            tasks: tasks,
        },
        // Print success alert:
        true,
        // Print error alert:
        true,
    ).then(function () {
        // Reload scheduled tasks list
        mytable.reload('tasks/list-scheduled');
    });
});

/**
 *  Event: on source repository selection
 */
$(document).on('change','select[param-name="source"]',function () {
    /**
     *  Get package type and source
     */
    var packageType = $(this).attr('package-type');
    var source = $(this).val();

    /**
     *  Quit if no source selected
     */
    if (source == '') {
        return;
    }

    /**
     *  Get predefined values
     */

    // Case of a deb source
    if (packageType == 'deb') {
        // Get predefined distributions for the selected source
        ajaxRequest(
            // Controller:
            'repo/source/distribution',
            // Action:
            'get-predefined-distributions',
            // Data:
            {
                source: source
            },
            // Print success alert:
            false,
            // Print error alert:
            true
        ).then(function () {
            // Update select2 with the new values
            myselect2.update('.task-param[param-name="dist"]', jsonValue.message, 'Select distribution', true);
        });
    }

    // Case of a rpm source
    if (packageType == 'rpm') {
        // Get predefined release versions for the selected source
        ajaxRequest(
            // Controller:
            'repo/source/releasever',
            // Action:
            'get-predefined-releasevers',
            // Data:
            {
                source: source
            },
            // Print success alert:
            false,
            // Print error alert:
            true
        ).then(function () {
            // Update select2 with the new values
            myselect2.update('.task-param[param-name="releasever"]', jsonValue.message, 'Select release version', true);
        });
    }
}).trigger('change');

/**
 *  Event: on repository distribution selection
 */
$(document).on('change','select[param-name="dist"]',function () {
    // Get source and distribution values
    const source = $('select[param-name="source"][package-type="deb"]').val();
    const distribution = $(this).val();

    // Quit if no source selected
    if (source == '') {
        return;
    }

    // Quit if no distribution selected
    if (distribution == '') {
        return;
    }

    // Get predefined components for the selected distribution
    ajaxRequest(
        // Controller:
        'repo/source/component',
        // Action:
        'get-predefined-components',
        // Data:
        {
            source: source,
            distribution: distribution
        },
        // Print success alert:
        false,
        // Print error alert:
        true
    ).then(function () {
        // Update select2 with the new values
        myselect2.update('.task-param[param-name="section"]', jsonValue.message, 'Select component', true);
    });

}).trigger('change');

/**
 *  Event: on repository component selection
 */
$(document).on('change','select[param-name="section"]',function () {
    // Get source and distribution values
    const source = $('select[param-name="source"][package-type="deb"]').val();
    const distribution = $('select[param-name="dist"]').val();
    const components = $(this).val();

    // Quit if no source selected
    if (source == '') {
        return;
    }

    // Quit if no distribution selected
    if (distribution == '') {
        return;
    }

    // Quit if no component selected
    if (components == '') {
        return;
    }

    // Get predefined architectures for the selected component
    ajaxRequest(
        // Controller:
        'repo/source/component',
        // Action:
        'get-predefined-architectures',
        // Data:
        {
            source: source,
            distribution: distribution,
            component: components
        },
        // Print success alert:
        false,
        // Print error alert:
        true
    ).then(function () {
        // Update select2 with the new values
        myselect2.update('.task-param[param-name="arch"]', jsonValue.message, 'Select architecture', true);
    });
});

/**
 *  Event: on repository release version selection
 */
$(document).on('change','select[param-name="releasever"]',function () {
    // Get source and release version values
    const source = $('select[param-name="source"][package-type="rpm"]').val();
    const releasever = $(this).val();

    // Quit if no source selected
    if (source == '') {
        return;
    }

    // Quit if no release version selected
    if (releasever == '') {
        return;
    }

    // Get predefined architectures for the selected release version
    ajaxRequest(
        // Controller:
        'repo/source/releasever',
        // Action:
        'get-predefined-architectures',
        // Data:
        {
            source: source,
            releasever: releasever
        },
        // Print success alert:
        false,
        // Print error alert:
        true
    ).then(function () {
        // Update select2 with the new values
        myselect2.update('.task-param[param-name="arch"]', jsonValue.message, 'Select architecture', true);
        newRepoFormArchWarning();
    });
});
