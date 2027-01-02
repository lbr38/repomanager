/**
 *  Event: stop task
 */
$(document).on('click','.stop-task-btn',function (e) {
    // Prevent parent to be triggered
    e.stopPropagation();

    myalert.print('Stopping task...');

    ajaxRequest(
        // Controller:
        'task',
        // Action:
        'stop',
        // Data:
        {
            id: $(this).attr('task-id')
        },
        // Print success alert:
        true,
        // Print error alert:
        true
    ).then(function () {
        mycontainer.reload('tasks/tasks');
        mycontainer.reload('tasks/log');
    });
});