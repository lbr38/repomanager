<?php
use \Controllers\User\Permission\Task as TaskPermission;
use \Controllers\Layout\Table\Render as TableRender;
use \Controllers\Utils\Generate\Html\Label;
use \Controllers\Task\Task; ?>

<div class="reloadable-table" table="<?= $table ?>" offset="<?= $reloadableTableOffset ?>">
    <?php
    // Done tasks table is also printed when the search returns no task, so that the search can be changed
    if (!empty($reloadableTableContent) or !empty($doneSearchActive)) : ?>
        <div class="flex align-item-center column-gap-20 margin-bottom-15">

            <div class="flex align-item-center column-gap-15">
                <h6 class="margin-top-0 margin-bottom-0"><?= strtoupper($taskTableType) ?></h6>
                <?php
                // Print total tasks count for scheduled and queued tasks
                if (in_array($taskTableType, ['running', 'scheduled', 'queued'])) {
                    echo '<span class="label-count label-medium">' . $reloadableTableTotalItems . '</span>';
                }

                // Print successful and failed tasks count for done tasks
                if ($taskTableType == 'done') {
                    // Labels are clickable to filter tasks by status, the active filter is highlighted and can be clicked again to be removed
                    // The label of the active filter is kept when the search returns no task, so that the filter can still be removed
                    if ($successfulCount > 0 or $statusFilter == 'successful') {
                        echo '<span class="label-green label-medium done-tasks-filter-btn pointer' . ($statusFilter == 'failed' ? ' opacity-30' : '') . '" status="successful" title="' . ($statusFilter == 'successful' ? 'Show all tasks' : 'Show successful tasks only') . '">' . $successfulCount . ' successful</span>';
                    }
                    if ($failedCount > 0 or $statusFilter == 'failed') {
                        echo '<span class="label-red label-medium done-tasks-filter-btn pointer' . ($statusFilter == 'successful' ? ' opacity-30' : '') . '" status="failed" title="' . ($statusFilter == 'failed' ? 'Show all tasks' : 'Show failed tasks only') . '">' . $failedCount . ' failed</span>';
                    }

                    // Button opening the search bar, or closing it and clearing the search
                    $doneSearchOpened = ($doneSearch['opened'] or $doneSearchActive);
                    echo '<img src="/assets/icons/search.svg" class="icon-mediumopacity done-tasks-search-btn" title="' . ($doneSearchOpened ? 'Close and clear search' : 'Search tasks') . '" />';
                } ?>
            </div>

            <?php
            // Print Select all checkbox for scheduled and queued tasks if there are more than 1 task
            if (in_array($taskTableType, ['scheduled', 'queued']) and $reloadableTableTotalItems > 1) : ?>
                <div class="select-all-btn task-select-all-btns btn-fit-tr align-item-center column-gap-8 pointer" checkbox-id="<?= $taskTableType . '-task' ?>" title="Select all">
                    <span>Select all</span>
                    <input type="checkbox" class="select-all-checkbox" checkbox-id="<?= $taskTableType . '-task' ?>" title="Select all" aria-hidden="true" tabindex="-1" />
                </div>
                <?php
            endif ?>
        </div>

        <?php
        /**
         *  Search bar of done tasks, hidden until the user opens it
         *  Its values are restored from the search cookie so that they are kept when the tasks list is reloaded
         */
        if ($taskTableType == 'done') : ?>
            <div id="done-tasks-search" class="margin-bottom-15 <?= $doneSearchOpened ? '' : 'hide' ?>">
                <div class="flex align-item-center column-gap-10 flex-wrap">
                    <input id="done-tasks-search-input" class="flex-1" type="text" maxlength="200" value="<?= htmlspecialchars($doneSearch['query'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Search by repository name, distribution, component, release version or #task id" title="Search by repository name, distribution, component, release version or #task id" />

                    <select id="done-tasks-search-domain" class="done-tasks-search-select" title="Filter by target type">
                        <option value="">All types</option>
                        <option value="repo" <?= $doneSearch['domain'] == 'repo' ? 'selected' : '' ?>>Repositories</option>
                        <option value="mirror" <?= $doneSearch['domain'] == 'mirror' ? 'selected' : '' ?>>Mirrors</option>
                    </select>

                    <select id="done-tasks-search-action" class="done-tasks-search-select" title="Filter by action">
                        <option value="">All actions</option>
                        <?php
                        foreach (\Controllers\Task\Listing::SEARCH_ACTIONS as $searchAction => $searchActionLabel) : ?>
                            <option value="<?= $searchAction ?>" <?= $doneSearch['action'] == $searchAction ? 'selected' : '' ?>><?= $searchActionLabel ?></option>
                            <?php
                        endforeach ?>
                    </select>

                    <select id="done-tasks-search-user" class="done-tasks-search-select" title="Filter by user who launched the task">
                        <option value="">All users</option>
                        <?php
                        foreach ($doneSearchUsers as $doneSearchUser) : ?>
                            <option value="<?= htmlspecialchars($doneSearchUser, ENT_QUOTES, 'UTF-8') ?>" <?= $doneSearch['user'] === $doneSearchUser ? 'selected' : '' ?>><?= htmlspecialchars($doneSearchUser, ENT_QUOTES, 'UTF-8') ?></option>
                            <?php
                        endforeach ?>
                    </select>
                </div>
            </div>
            <?php
        endif;

        if (empty($reloadableTableContent)) : ?>
            <p class="note">No task matches your search.</p>
            <?php
        endif ?>

        <div class="flex flex-direction-column row-gap-10">
            <?php
            // Parent tasks have no status of their own, their real status is a summary of their sub-tasks statuses
            $subTasksSummaries = $taskListingController->getSubTasksSummaries(array_column($reloadableTableContent, 'Id'));

            foreach ($reloadableTableContent as $item) :
                $taskAccent = '';

                // Retrieve task parameters
                try {
                    $taskRawParams = json_decode($item['Raw_params'], true, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException $e) {
                    echo '<p class="note">Error decoding task #' . $item['Id'] . ' parameters: ' . $e->getMessage() . '</p>';
                    continue;
                }

                /**
                 *  Tasks targeting repositories or mirrors the user is not allowed to view are listed without their details
                 *  They are still listed, so that the counts and the pagination of the lists remain right
                 */
                if (!TaskPermission::allowedToView($taskRawParams, $item['Launched_by'])) : ?>
                    <div class="task-item" task-id="<?= $item['Id'] ?>" title="Task on a repository you are not allowed to view">
                        <div class="flex align-item-center column-gap-20">
                            <span class="task-item-id">#<?= $item['Id'] ?></span>
                            <p class="note">Task on a repository you are not allowed to view</p>
                        </div>
                    </div>
                    <?php
                    continue;
                endif;

                $subTasksSummary = $subTasksSummaries[$item['Id']] ?? [];
                $itemStatus = !empty($subTasksSummary) ? $subTasksSummary['status'] : $item['Status'];

                /**
                 *  Sub-tasks of a parent task only exist in database once the task has been executed,
                 *  until then they are only described by the parent task parameters
                 */
                $subTasks = $taskListingController->getByParentId($item['Id']);
                $hasSubTasks = (!empty($subTasks) or !empty($taskRawParams['tasks']));

                // Id of the task that relaunched this task, if any
                $relaunchTaskId = $taskController->getRelaunchTaskId($item['Id']);

                // Determine status accent color
                if ($itemStatus == 'done') {
                    $taskAccent = 'accent-green';
                } elseif ($itemStatus == 'error' or $itemStatus == 'stopped') {
                    $taskAccent = 'accent-red';
                } elseif ($itemStatus == 'running') {
                    $taskAccent = 'accent-cyan';
                } elseif ($itemStatus == 'queued') {
                    $taskAccent = 'accent-yellow';
                } elseif ($itemStatus == 'scheduled') {
                    $taskAccent = 'accent-orange';
                }

                // Determine action title and icon
                $actionTitle = Task::generateLiteralAction($item);
                $title = $actionTitle['title'];
                $icon  = $actionTitle['icon'];

                // Determine click behavior class
                $actionBtn = in_array($item['Status'], ['scheduled', 'queued', 'disabled']) ? 'task-item-selectable' : ''; ?>

                <div class="task-item <?= $taskAccent ?> <?= $actionBtn ?> <?= !empty($relaunchTaskId) ? 'task-item-relaunched' : '' ?> pointer" task-id="<?= $item['Id'] ?>" title="<?= in_array($item['Status'], ['scheduled', 'queued', 'disabled']) ? 'Click to select' : 'View task details' ?>">
                    <a <?= in_array($item['Status'], ['scheduled', 'queued', 'disabled']) ? '' : 'href="/task/' . $item['Id'] . '"'; ?> target="_blank" rel="noopener noreferrer">
                        <div class="flex align-item-center column-gap-20">
                            <?php
                            // Checkbox for scheduled/queued tasks (hidden like snap checkboxes)
                            if (in_array($item['Status'], ['scheduled', 'queued', 'disabled'])) :
                                if (TaskPermission::allowedAction('delete')) : ?>
                                    <input type="checkbox" class="task-checkbox-input child-checkbox" checkbox-id="<?= $taskTableType ?>-task" checkbox-data-attribute="task-id" task-id="<?= $item['Id'] ?>" title="Select task" />
                                    <?php
                                endif;
                            endif ?>

                            <img class="icon-np <?= $itemStatus != 'running' ? 'lowopacity-cst' : '' ?>" src="/assets/icons/<?= $icon ?>" title="<?= $title ?>" />

                            <div class="flex flex-direction-column row-gap-5">
                                <div class="flex align-item-center column-gap-6">
                                    <span class="task-item-id">#<?= $item['Id'] ?></span>

                                    <?php
                                    // Date and time for immediate tasks
                                    if (!empty($item['Date']) and !empty($item['Time'])) : ?>
                                        <span class="dot mediumopacity-cst">●</span>
                                        <span class="task-item-date"><?= $item['Status'] == 'scheduled' ? 'Last execution: ' : '' ?><?= DateTime::createFromFormat('Y-m-d', $item['Date'])->format('d-m-Y') ?> <?= $item['Time'] ?></span>
                                        <?php
                                    endif;

                                    // User who launched the task
                                    if (!empty($item['Launched_by'])) : ?>
                                        <span class="dot mediumopacity-cst">●</span>
                                        <span class="task-item-launched-by" title="Launched by <?= htmlspecialchars($item['Launched_by'], ENT_QUOTES, 'UTF-8') ?>"><img src="/assets/icons/user.svg" class="icon-small mediumopacity-cst" /><?= htmlspecialchars($item['Launched_by'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php
                                    endif;

                                    // Link between a task and its relaunch
                                    if (!empty($item['Relaunched_from_task_id'])) : ?>
                                        <span class="dot mediumopacity-cst">●</span>
                                        <span class="task-item-relaunch" title="This task is a relaunch of task #<?= $item['Relaunched_from_task_id'] ?>"><img src="/assets/icons/update.svg" class="icon-small mediumopacity-cst" />Relaunch of #<?= $item['Relaunched_from_task_id'] ?></span>
                                        <?php
                                    endif;

                                    if (!empty($relaunchTaskId)) : ?>
                                        <span class="dot mediumopacity-cst">●</span>
                                        <span class="task-item-relaunch" title="This task has been relaunched by task #<?= $relaunchTaskId ?>"><img src="/assets/icons/update.svg" class="icon-small mediumopacity-cst" />Relaunched by #<?= $relaunchTaskId ?></span>
                                        <?php
                                    endif;

                                    if ($item['Status'] == 'queued') : ?>
                                        <span class="label-yellow label-medium">Pending</span>
                                        <?php
                                    endif;

                                    // Schedule info for scheduled tasks
                                    if ($item['Type'] == 'scheduled') : ?>
                                        <div class="task-item-schedule flex align-item-center column-gap-8">
                                            <span class="dot mediumopacity-cst">●</span>
                                            <span class="mediumopacity-cst">
                                                <?php
                                                if ($taskRawParams['schedule']['schedule-type'] == 'unique') {
                                                    echo 'Scheduled on ' . DateTime::createFromFormat('Y-m-d', $taskRawParams['schedule']['schedule-date'])->format('d-m-Y') . ' ' . $taskRawParams['schedule']['schedule-time'] . ':00';
                                                }
                                                if ($taskRawParams['schedule']['schedule-type'] == 'recurring') {
                                                    $scheduleTime = ' at ' . htmlspecialchars($taskRawParams['schedule']['schedule-time'] ?? '', ENT_QUOTES, 'UTF-8') . ':00';

                                                    if ($taskRawParams['schedule']['schedule-frequency'] == 'hourly') {
                                                        echo 'Hourly';
                                                    }
                                                    if ($taskRawParams['schedule']['schedule-frequency'] == 'daily') {
                                                        echo 'Daily' . $scheduleTime;
                                                    }
                                                    if ($taskRawParams['schedule']['schedule-frequency'] == 'weekly') {
                                                        echo 'Weekly' . $scheduleTime;
                                                    }
                                                    if ($taskRawParams['schedule']['schedule-frequency'] == 'monthly') {
                                                        echo 'Monthly' . $scheduleTime;
                                                    }
                                                    if ($taskRawParams['schedule']['schedule-frequency'] == 'cron') {
                                                        echo 'Cron: ' . htmlspecialchars($taskRawParams['schedule']['schedule-cron'] ?? '', ENT_QUOTES, 'UTF-8');
                                                    }
                                                } ?>
                                            </span>

                                            <?php
                                            // If task date schedule is in the past, print a label
                                            if (!empty($taskRawParams['schedule']['schedule-date']) and !empty($taskRawParams['schedule']['schedule-time']) and $item['Status'] == 'scheduled') {
                                                $taskDateTime = DateTime::createFromFormat('Y-m-d H:i:s', $taskRawParams['schedule']['schedule-date'] . ' ' . $taskRawParams['schedule']['schedule-time'] . ':00');
                                                $now = new DateTime();

                                                if ($taskDateTime < $now) {
                                                    echo '<span class="label-red" title="This task is scheduled in the past and will not be executed">Past schedule</span>';
                                                }
                                            }

                                            // If the task is scheduled, queued or disabled, print a button to view its parameters
                                            if (in_array($item['Status'], ['scheduled', 'queued', 'disabled']) and $item['Type'] == 'scheduled') {
                                                echo '<img class="icon-mediumopacity show-scheduled-task-info-btn" src="/assets/icons/view.svg" task-id="' . $item['Id'] . '" title="Show task details" />';
                                            }

                                            // If the task is disabled, print a label
                                            if ($item['Status'] == 'disabled') : ?>
                                                <span class="label-white">Disabled</span>
                                                <?php
                                            endif; ?>
                                        </div>
                                        <?php
                                    endif ?>
                                </div>

                                <span class="task-item-action mediumopacity-cst"><?= $title ?></span>
                            </div>
                        </div>
                    </a>

                    <div class="task-item-repo">
                        <?php
                        // If the task has sub-tasks, print a summary of their results
                        if (!empty($subTasksSummary)) {
                            if ($subTasksSummary['status'] == 'error') {
                                $subTasksLabel = 'label-red';
                            } elseif ($subTasksSummary['status'] == 'running') {
                                $subTasksLabel = 'label-yellow';
                            } else {
                                $subTasksLabel = 'label-green';
                            }

                            echo '<a href="/task/' . $item['Id'] . '"><span class="' . $subTasksLabel . '" title="' . $subTasksSummary['success'] . ' sub-task(s) succeeded out of ' . $subTasksSummary['total'] . ', click to view">' . $subTasksSummary['success'] . '/' . $subTasksSummary['total'] . '</span></a>';
                        }

                        // When the task has sub-tasks, the repositories badge acts as the expand/collapse button
                        if ($hasSubTasks) {
                            echo '<span class="label-white toggle-subtasks-btn" task-id="' . $item['Id'] . '" title="Expand sub-tasks">' . $taskController->getRepo($item['Id']) . '</span>';
                        } else {
                            echo '<span class="label-white nopointer" title="Target repository(ies)">' . $taskController->getRepo($item['Id']) . '</span>';
                        }

                        if (in_array($taskRawParams['action'], ['env', 'removeEnv'])) {
                            // A parent task has no environment of its own: print the environments of its sub-tasks
                            $taskEnvs = [];

                            foreach (isset($taskRawParams['env']) ? [$taskRawParams] : ($taskRawParams['tasks'] ?? []) as $envParams) {
                                if (is_string($envParams['env'] ?? null)) {
                                    $taskEnvs[] = $envParams['env'];
                                }

                                if (is_array($envParams['env'] ?? null)) {
                                    $taskEnvs = array_merge($taskEnvs, $envParams['env']);
                                }
                            }

                            foreach (array_unique($taskEnvs) as $env) {
                                echo Label::envtag($env);
                            }
                        } ?>
                    </div>

                    <div class="task-item-status">
                        <?php
                        // Show the relaunch button only if the task is not a parent task and has not already been relaunched
                        if (!$hasSubTasks and empty($relaunchTaskId) and ($item['Status'] == 'error' or $item['Status'] == 'stopped') and !empty($item['Id'])) {
                            if (TaskPermission::allowedAction('relaunch')) {
                                echo '<img class="icon-mediumopacity relaunch-task-btn" src="/assets/icons/update.svg" task-id="' . $item['Id'] . '" title="Relaunch this task" />';
                            }
                        }

                        if ($item['Status'] == 'running' or $item['Status'] == 'queued') {
                            /**
                             *  If the task is running without process and is not a parent task, display a warning icon
                             *  A queued task never has a process, it is started by the queue when a slot is available
                             */
                            if ($item['Status'] == 'running' and !$hasSubTasks and !Task::processRunning($item['Id'])) {
                                echo '<img src="/assets/icons/warning-red.svg" class="icon-np" task-id="' . $item['Id'] . '" title="No running process found for this task, the process might have crashed, the task will be marked as failed shortly" />';
                            }

                            if (TaskPermission::allowedAction('stop')) {
                                echo '<img src="/assets/icons/stop.svg" class="icon-mediumopacity stop-task-btn" task-id="' . $item['Id'] . '" title="Stop task" />';
                            }
                        } ?>
                    </div>
                </div>

                <?php
                // Print the sub-tasks of a parent task, so that all the repositories it targets are grouped under it
                if (!empty($subTasks)) : ?>
                    <div class="task-item-children" task-id="<?= $item['Id'] ?>">
                        <?php
                        foreach ($subTasks as $subTask) :
                            $subTaskAccent = 'yellow';
                            $subTaskRawParams = json_decode($subTask['Raw_params'] ?? '', true);

                            // Same as above, a visible task can have sub-tasks the user is not allowed to view (e.g. on a deleted repository)
                            if (!TaskPermission::allowedToView($subTaskRawParams, $subTask['Launched_by'])) : ?>
                                <div class="task-item-child div-generic-blue" title="Task on a repository you are not allowed to view">
                                    <div class="flex align-item-center column-gap-20">
                                        <span class="task-item-id">#<?= $subTask['Id'] ?></span>
                                        <p class="note">Task on a repository you are not allowed to view</p>
                                    </div>
                                </div>
                                <?php
                                continue;
                            endif;

                            // A sub-task that has been relaunched is replaced by its relaunch, so it is dimmed
                            $subTaskRelaunchId = $taskController->getRelaunchTaskId($subTask['Id']);

                            if ($subTask['Status'] == 'done') {
                                $subTaskAccent = 'green';
                            } elseif ($subTask['Status'] == 'error' or $subTask['Status'] == 'stopped') {
                                $subTaskAccent = 'red';
                            } elseif ($subTask['Status'] == 'running') {
                                $subTaskAccent = 'cyan';
                            } ?>

                            <div class="task-item-child div-generic-blue accent-<?= $subTaskAccent ?> <?= !empty($subTaskRelaunchId) ? 'task-item-relaunched' : '' ?>">
                                <a class="flex align-item-center column-gap-15" href="/task/<?= $subTask['Id'] ?>" title="View sub-task #<?= $subTask['Id'] ?> details" target="_blank" rel="noopener noreferrer">
                                    <?php
                                    if ($subTask['Status'] == 'running') {
                                        echo '<img class="icon-np" src="/assets/icons/loading.svg" title="Running" />';
                                    } ?>

                                    <div class="flex align-item-center column-gap-6">
                                        <span class="task-item-id">#<?= $subTask['Id'] ?></span>

                                        <?php
                                        if (!empty($subTask['Date']) and !empty($subTask['Time'])) : ?>
                                            <span class="dot mediumopacity-cst">●</span>
                                            <span class="task-item-date"><?= DateTime::createFromFormat('Y-m-d', $subTask['Date'])->format('d-m-Y') ?> <?= $subTask['Time'] ?></span>
                                            <?php
                                        endif;

                                        if (!empty($subTask['Launched_by'])) : ?>
                                            <span class="dot mediumopacity-cst">●</span>
                                            <span class="task-item-launched-by" title="Launched by <?= htmlspecialchars($subTask['Launched_by'], ENT_QUOTES, 'UTF-8') ?>"><img src="/assets/icons/user.svg" class="icon-small mediumopacity-cst" /><?= htmlspecialchars($subTask['Launched_by'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php
                                        endif;

                                        if (!empty($subTask['Relaunched_from_task_id'])) : ?>
                                            <span class="dot mediumopacity-cst">●</span>
                                            <span class="task-item-relaunch" title="This task is a relaunch of task #<?= $subTask['Relaunched_from_task_id'] ?>"><img src="/assets/icons/update.svg" class="icon-small mediumopacity-cst" />Relaunch of #<?= $subTask['Relaunched_from_task_id'] ?></span>
                                            <?php
                                        endif;

                                        if (!empty($subTaskRelaunchId)) : ?>
                                            <span class="dot mediumopacity-cst">●</span>
                                            <span class="task-item-relaunch" title="This task has been relaunched by task #<?= $subTaskRelaunchId ?>"><img src="/assets/icons/update.svg" class="icon-small mediumopacity-cst" />Relaunched by #<?= $subTaskRelaunchId ?></span>
                                            <?php
                                        endif ?>
                                    </div>
                                </a>

                                <div class="task-item-repo">
                                    <span class="label-white"><?= $taskController->getRepo($subTask['Id']) ?></span>
                                    <?php
                                    // Print the environment(s) of the sub-task, as for its parent task
                                    if (in_array($taskRawParams['action'], ['env', 'removeEnv'])) {
                                        foreach ((array) ($subTaskRawParams['env'] ?? []) as $env) {
                                            if (is_string($env) and $env != '') {
                                                echo Label::envtag($env);
                                            }
                                        }
                                    } ?>
                                </div>

                                <div class="task-item-status">
                                    <?php
                                    if ($subTask['Status'] == 'running' or $subTask['Status'] == 'queued') {
                                        // If the task is running without process, display a warning icon (a queued task never has a process)
                                        if ($subTask['Status'] == 'running' and !Task::processRunning($subTask['Id'])) {
                                            echo '<img src="/assets/icons/warning-red.svg" class="icon-np" task-id="' . $subTask['Id'] . '" title="No running process found for this task, the process might have crashed, the task will be marked as failed shortly" />';
                                        }

                                        if (TaskPermission::allowedAction('stop')) {
                                            echo '<span title="Stop task" class="stop-task-btn" task-id="' . $subTask['Id'] . '"><img src="/assets/icons/stop.svg" class="icon-mediumopacity"></span>';
                                        }
                                    }

                                    if (empty($subTaskRelaunchId) and ($subTask['Status'] == 'error' or $subTask['Status'] == 'stopped')) {
                                        if (TaskPermission::allowedAction('relaunch')) {
                                            echo '<img class="icon-mediumopacity relaunch-task-btn" src="/assets/icons/update.svg" task-id="' . $subTask['Id'] . '" title="Relaunch this task" />';
                                        }
                                    } ?>
                                </div>
                            </div>
                            <?php
                        endforeach ?>
                    </div>
                    <?php
                elseif (!empty($taskRawParams['tasks'])) : ?>
                    <div class="task-item-children" task-id="<?= $item['Id'] ?>">
                        <?php
                        $subTasksCount = count($taskRawParams['tasks']);

                        foreach ($taskRawParams['tasks'] as $subTaskIndex => $subTaskParams) :
                            if (!TaskPermission::allowedToView($subTaskParams, $item['Launched_by'])) : ?>
                                <div class="task-item-child div-generic-blue" title="Task on a repository you are not allowed to view">
                                    <div class="flex align-item-center column-gap-20">
                                        <span class="task-item-id mediumopacity-cst"><?= ($subTaskIndex + 1) . '/' . $subTasksCount ?></span>
                                        <p class="note">Task on a repository you are not allowed to view</p>
                                    </div>
                                </div>
                                <?php
                                continue;
                            endif;

                            // Sub-task does not exist yet, it is only described by the parent task parameters
                            $subTaskRepo = $taskController->getRepoFromParams($subTaskParams, false);
                            $subTaskRepoLabel = is_array($subTaskRepo) ? ($subTaskRepo['label'] ?? $subTaskRepo['name']) : $subTaskRepo;
                            $subTaskSnapshotDate = is_array($subTaskRepo) ? ($subTaskRepo['snapshot-date'] ?? '') : '';
                            $subTaskSnapshotTime = is_array($subTaskRepo) ? ($subTaskRepo['snapshot-time'] ?? '') : ''; ?>

                            <div class="task-item-child div-generic-blue accent-orange">
                                <div class="flex align-item-center column-gap-6">
                                    <img src="/assets/icons/time.svg" class="icon-small mediumopacity-cst" title="Pending, will be executed with the parent task" />
                                    <span class="task-item-id mediumopacity-cst"><?= ($subTaskIndex + 1) . '/' . $subTasksCount ?></span>
                                    <?php
                                    if (!empty($subTaskSnapshotDate)) : ?>
                                        <span class="dot mediumopacity-cst">●</span>
                                        <span class="task-item-date mediumopacity-cst" title="Date of the targeted snapshot"><?= ($subTaskParams['action'] ?? $taskRawParams['action']) == 'update' ? 'Current snapshot: ' : 'Snapshot: ' ?><?= \Controllers\Repo\Snapshot\Snapshot::getLabel($subTaskSnapshotDate, $subTaskSnapshotTime) ?></span>
                                        <?php
                                    endif ?>
                                </div>

                                <div class="task-item-repo">
                                    <span class="label-white"><?= $subTaskRepoLabel ?></span>
                                    <?php
                                    if (in_array($taskRawParams['action'], ['env', 'removeEnv'])) {
                                        foreach ((array) ($subTaskParams['env'] ?? []) as $env) {
                                            if (is_string($env) and $env != '') {
                                                echo Label::envtag($env);
                                            }
                                        }
                                    } ?>
                                </div>
                            </div>
                            <?php
                        endforeach ?>
                    </div>
                    <?php
                endif ?>

                <?php
                // If task is scheduled, print task info div
                if ($item['Type'] == 'scheduled') : ?>
                    <div class="scheduled-task-info div-generic-blue margin-bottom-10 hide" task-id="<?= $item['Id'] ?>">
                        <div class="grid grid-2">
                            <div>
                                <h6 class="margin-top-0">SCHEDULE TYPE</h6>
                                <?php
                                if ($taskRawParams['schedule']['schedule-type'] == 'unique') : ?>
                                    <p>Single execution</p>
                                    <?php
                                endif;
                                if ($taskRawParams['schedule']['schedule-type'] == 'recurring') : ?>
                                    <p>Recurring execution</p>
                                    <?php
                                endif ?>
                            </div>

                            <div>
                                <?php
                                if ($taskRawParams['schedule']['schedule-type'] == 'unique') : ?>
                                    <h6 class="margin-top-0">SCHEDULE DATE</h6>
                                    <p><?= DateTime::createFromFormat('Y-m-d', $taskRawParams['schedule']['schedule-date'])->format('d-m-Y') . ' ' . $taskRawParams['schedule']['schedule-time'] . ':00' ?></p>
                                    <?php
                                endif;
                                if ($taskRawParams['schedule']['schedule-type'] == 'recurring') : ?>
                                    <h6 class="margin-top-0">SCHEDULE FREQUENCY</h6>
                                    <p>
                                        <?php
                                        if ($taskRawParams['schedule']['schedule-frequency'] == 'hourly') {
                                            echo 'Every hour';
                                        }
                                        if ($taskRawParams['schedule']['schedule-frequency'] == 'daily') {
                                            echo 'Every day at ' . $taskRawParams['schedule']['schedule-time'] . ':00';
                                        }
                                        if ($taskRawParams['schedule']['schedule-frequency'] == 'weekly') {
                                            echo 'Every week on ' . implode(', ', $taskRawParams['schedule']['schedule-day']) . ' at ' . $taskRawParams['schedule']['schedule-time'] . ':00';
                                        }
                                        if ($taskRawParams['schedule']['schedule-frequency'] == 'monthly') {
                                            echo 'Every ' . $taskRawParams['schedule']['schedule-monthly-day-position'] . ' ' . $taskRawParams['schedule']['schedule-monthly-day'] . ' of the month at ' . $taskRawParams['schedule']['schedule-time'] . ':00';
                                        }
                                        if ($taskRawParams['schedule']['schedule-frequency'] == 'cron') {
                                            echo 'Cron: ' . htmlspecialchars($taskRawParams['schedule']['schedule-cron'] ?? '', ENT_QUOTES, 'UTF-8');
                                        } ?>
                                    </p>
                                    <?php
                                endif ?>
                            </div>
                        </div>

                        <?php
                        if ($taskRawParams['action'] == 'duplicate') : ?>
                            <h6>DUPLICATE TO</h6>
                            <p>
                                <?php
                                // Release version (rpm) or distribution (deb) of the new repository (tasks created before they could be changed only have a name)
                                echo $taskRawParams['name'];

                                if (!empty($taskRawParams['releasever'])) {
                                    echo ' ❯ ' . $taskRawParams['releasever'];
                                }
                                if (!empty($taskRawParams['dist'])) {
                                    echo ' ❯ ' . $taskRawParams['dist'] . ' ❯ ' . ($taskRawParams['repo-info']['section'] ?? '');
                                } ?>
                            </p>
                            <?php
                        endif;

                        if ($taskRawParams['action'] == 'rename') : ?>
                            <h6>RENAME TO</h6>
                            <p><?= $taskRawParams['name'] ?></p>
                            <?php
                        endif ?>

                        <div class="grid grid-2">
                            <?php
                            if (!empty($taskRawParams['arch'])) : ?>
                                <div>
                                    <h6>ARCHITECTURE</h6>
                                    <div class="flex align-item-center row-gap-5 column-gap-5">
                                        <?php
                                        foreach ($taskRawParams['arch'] as $architecture) {
                                            echo '<p>' . Label::white($architecture) . '</p>';
                                        } ?>
                                    </div>
                                </div>
                                <?php
                            endif;

                            if (!empty($taskRawParams['env'])) : ?>
                                <div>
                                    <h6>ENVIRONMENT</h6>
                                    <div class="flex align-item-center row-gap-5 column-gap-5">
                                        <?php
                                        foreach ($taskRawParams['env'] as $env) {
                                            echo '<p>' . Label::envtag($env) . '</p>';
                                        } ?>
                                    </div>
                                </div>
                                <?php
                            endif ?>
                        </div>

                        <div class="grid grid-2">
                            <?php
                            if (!empty($taskRawParams['gpg-check'])) : ?>
                                <div>
                                    <h6>CHECK GPG SIGNATURES</h6>
                                    <div class="flex align-item-center column-gap-5">
                                        <?php
                                        if ($taskRawParams['gpg-check'] == 'true') {
                                            echo '<img src="/assets/icons/check.svg" class="icon" />';
                                            echo '<span>Enabled</span>';
                                        } else {
                                            echo '<img src="/assets/icons/error.svg" class="icon" />';
                                            echo '<span>Disabled</span>';
                                        } ?>
                                    </div>
                                </div>
                                <?php
                            endif;

                            if (!empty($taskRawParams['gpg-sign'])) : ?>
                                <div>
                                    <h6>SIGN WITH GPG</h6>
                                    <div class="flex align-item-center column-gap-5">
                                        <?php
                                        if ($taskRawParams['gpg-sign'] == 'true') {
                                            echo '<img src="/assets/icons/check.svg" class="icon" />';
                                            echo '<span>Enabled</span>';
                                        } else {
                                            echo '<img src="/assets/icons/error.svg" class="icon" />';
                                            echo '<span>Disabled</span>';
                                        } ?>
                                    </div>
                                </div>
                                <?php
                            endif ?>
                        </div>

                        <div class="grid grid-2">
                            <div>
                                <h6>NOTIFY ON TASK ERROR</h6>
                                <div class="flex align-item-center column-gap-5">
                                    <?php
                                    if ($taskRawParams['schedule']['schedule-notify-error'] == 'true') {
                                        echo '<img src="/assets/icons/check.svg" class="icon" />';
                                        echo '<span>Enabled</span>';
                                    } else {
                                        echo '<img src="/assets/icons/error.svg" class="icon" />';
                                        echo '<span>Disabled</span>';
                                    } ?>
                                </div>
                            </div>

                            <div>
                                <h6>NOTIFY ON TASK SUCCESS</h6>
                                <div class="flex align-item-center column-gap-5">
                                    <?php
                                    if ($taskRawParams['schedule']['schedule-notify-success'] == 'true') {
                                        echo '<img src="/assets/icons/check.svg" class="icon" />';
                                        echo '<span>Enabled</span>';
                                    } else {
                                        echo '<img src="/assets/icons/error.svg" class="icon" />';
                                        echo '<span>Disabled</span>';
                                    } ?>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-2">
                            <div>
                                <h6>SEND A REMINDER</h6>
                                <p>
                                    <?php
                                    if (empty($taskRawParams['schedule']['schedule-reminder'])) {
                                        echo 'None';
                                    } else {
                                        foreach ($taskRawParams['schedule']['schedule-reminder'] as $reminder) {
                                            if ($reminder == 1) {
                                                echo '1 day before<br>';
                                            } else {
                                                echo $reminder . ' days before<br>';
                                            }
                                        }
                                    } ?>
                                </p>
                            </div>

                            <div>
                                <h6>CONTACT</h6>
                                <p>
                                    <?php
                                    if (empty($taskRawParams['schedule']['schedule-recipient'])) {
                                        echo 'None';
                                    } else {
                                        foreach ($taskRawParams['schedule']['schedule-recipient'] as $recipient) {
                                            echo $recipient . '<br>';
                                        }
                                    } ?>
                                </p>
                            </div>
                        </div>
                    </div>
                    <?php
                endif;
            endforeach; ?>
        </div>

        <div class="flex justify-end margin-top-10">
            <?php TableRender::paginationBtn($reloadableTableCurrentPage, $reloadableTableTotalPages); ?>
        </div>

        <br><br>

        <?php
    endif;

    unset($checkboxId, $tableClass, $headerColor, $actionBtn, $taskRawParams, $item); ?>
</div>
