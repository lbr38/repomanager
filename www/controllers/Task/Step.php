<?php

namespace Controllers\Task;

use Controllers\Task\Log\Step as LogStep;
use Controllers\Task\Log\SubStep as LogSubStep;
use Exception;

/**
 *  Steps of a task, as displayed on its page (/task/<id>): the header of each step and the lines of its log (its sub-steps)
 *
 *  A step can have tens of thousands of lines, so only a few of them are displayed: the first or the latest ones, then those
 *  requested by the page when the user scrolls, searches or filters them (see TaskLog.js)
 */
class Step
{
    // Number of lines displayed when a step is unfolded, and number of lines added when the user scrolls
    private const LINES = 30;
    private const SCROLL_LINES = 50;

    /**
     *  Results by which the lines of a step can be filtered (see \Models\Task\Log\SubStep)
     */
    private const FILTERS = [
        'downloaded' => ['class' => 'label-green', 'names' => ['downloaded', 'downloaded'], 'title' => 'Show downloaded packages only'],
        'reused'     => ['class' => 'label-white', 'names' => ['reused', 'reused'], 'title' => 'Show packages already retrieved only (e.g. in the previous snapshot)'],
        'ignored'    => ['class' => 'label-yellow', 'names' => ['ignored', 'ignored'], 'title' => 'Show ignored packages only'],
        'warning'    => ['class' => 'label-yellow', 'names' => ['warning', 'warnings'], 'title' => 'Show warnings only'],
        'error'      => ['class' => 'label-red', 'names' => ['error', 'errors'], 'title' => 'Show errors only']
    ];

    private $taskId;
    private $taskRunning;
    private $logStepController;
    private $logSubStepController;

    /**
     *  @param bool $taskRunning The task is running. If not, a step can still be 'running' in the log if the process of the task has crashed
     */
    public function __construct(int $taskId, bool $taskRunning = false)
    {
        // Opening the log of a task that has none would create it
        if (!self::exists($taskId)) {
            throw new Exception('No log file found for this task.');
        }

        $this->taskId = $taskId;
        $this->taskRunning = $taskRunning;
        $this->logStepController = new LogStep($taskId);
        $this->logSubStepController = new LogSubStep($taskId);
    }

    /**
     *  Return true if the task has a log
     *  It has none if it is waiting to be run, or if it only dispatches sub-tasks
     */
    public static function exists(int $taskId): bool
    {
        return file_exists(MAIN_LOGS_DIR . '/repomanager-task-' . $taskId . '-log.db');
    }

    /**
     *  Return the steps, as displayed when the page is loaded
     *  @param bool $follow The page follows the task: its running step is unfolded
     */
    public function getSteps(bool $follow): string
    {
        $html = '';

        foreach ($this->logStepController->get() as $step) {
            $html .= implode('', $this->renderStep($step, $follow));
        }

        return $html;
    }

    /**
     *  Return what has changed in the steps since they have been displayed
     *  @param array $displayed State of the displayed steps, by step Id:
     *  - 'status':  status displayed, 'running' as long as the end of the step has not been taken into account
     *  - 'lines':   true if lines of the step are displayed
     *  - 'follow':  true to get its latest lines
     *  - 'running': Ids of the lines displayed as running
     *  - 'search', 'filter': current search and filter
     */
    public function refresh(array $displayed, bool $follow): array
    {
        $steps = [];

        foreach ($this->logStepController->get() as $step) {
            $state = is_array($displayed[$step['Id']] ?? null) ? $displayed[$step['Id']] : [];

            // A step does not change anymore once ended
            if ($step['Status'] != 'running' and ($state['status'] ?? '') == $step['Status']) {
                continue;
            }

            $data = ['id' => $step['Id'], 'status' => $step['Status']];

            // New step, or first lines of the step
            if (empty($state['lines'])) {
                $steps[] = $data + $this->renderStep($step, $follow);
                continue;
            }

            $filter = is_string($state['filter'] ?? null) ? $state['filter'] : '';
            $search = is_string($state['search'] ?? null) ? $state['search'] : '';

            $data['header'] = $this->renderHeader($step, true);
            $data['updated'] = $this->getRunningLines($step['Id'], is_array($state['running'] ?? null) ? $state['running'] : []);

            // Latest lines, or only the final counts of the filters if the user is reading other lines when the step ends
            if (!empty($state['follow'])) {
                $data += $this->getLines($step['Id'], 'last', 0, $filter, $search);
            } elseif ($step['Status'] != 'running') {
                $data['toolbar'] = $this->renderToolbar($step['Id'], $filter, $search);
            }

            $steps[] = $data;
        }

        return $steps;
    }

    /**
     *  Return lines of a step, and whether there are others further
     *  @param string $position 'first' or 'last' lines of the step, or next lines 'before' or 'after' the line $lineId
     */
    public function getLines(int $stepId, string $position, int $lineId = 0, string $filter = '', string $search = ''): array
    {
        if (!in_array($position, ['first', 'last', 'before', 'after'])) {
            throw new Exception('Invalid position');
        }

        if ($filter !== '' and !array_key_exists($filter, self::FILTERS)) {
            throw new Exception('Invalid filter');
        }

        $scroll = in_array($position, ['before', 'after']);
        $limit = $scroll ? self::SCROLL_LINES : self::LINES;

        // Read one more line to know if there are others
        $lines = $this->logSubStepController->getLines($stepId, $position, $limit + 1, $lineId, $filter, $search);
        $more = count($lines) > $limit;

        if ($more) {
            $lines = in_array($position, ['last', 'before']) ? array_slice($lines, 1) : array_slice($lines, 0, $limit);
        }

        if ($scroll) {
            return ['lines' => $this->renderLines($lines), 'more' => $more];
        }

        return [
            'lines'   => empty($lines) ? '<p class="note">No package matches your search.</p>' : $this->renderLines($lines),
            'more'    => $more,
            'toolbar' => $this->renderToolbar($stepId, $filter, $search)
        ];
    }

    /**
     *  Return the lines displayed as running, in their current state
     *  They may be far above the latest ones: the sub-step 'DOWNLOADING PACKAGES' of a mirror runs during the whole download, and a
     *  large package may still be downloaded while the next ones are, in parallel
     */
    public function getRunningLines(int $stepId, array $ids): string
    {
        return !empty($ids) ? $this->renderLines($this->logSubStepController->getByIds($stepId, array_slice($ids, 0, 100))) : '';
    }

    /**
     *  Return the time elapsed since the task has started, in seconds, or null if it has no step yet
     */
    public function getElapsed(): float|null
    {
        $steps = $this->logStepController->get();

        return !empty($steps) ? max(0, microtime(true) - $steps[0]['Start']) : null;
    }

    /**
     *  Return the HTML of a step: its header, and its content if it has lines
     *  The running step is unfolded if the page follows the task, and so is a step that failed
     */
    private function renderStep(array $step, bool $follow): array
    {
        // A step has no line until its first sub-step starts
        if (!$this->logSubStepController->hasMoreThan($step['Id'], 0)) {
            return ['header' => $this->renderHeader($step, false), 'content' => ''];
        }

        $taskId = $this->taskId;
        $open = (in_array($step['Status'], ['error', 'stopped']) or ($follow and $step['Status'] == 'running'));
        $content = $this->getLines($step['Id'], $open ? 'last' : 'first');

        ob_start();
        include(ROOT . '/views/includes/containers/tasks/log/step-content.inc.php');

        return ['header' => $this->renderHeader($step, true, $open), 'content' => ob_get_clean()];
    }

    /**
     *  Return the HTML of the header of a step
     */
    private function renderHeader(array $step, bool $hasLines, bool $open = false): string
    {
        $taskId = $this->taskId;
        $taskRunning = $this->taskRunning;
        $progress = $step['Status'] == 'running' ? $this->logSubStepController->getProgress($step['Id']) : '';

        ob_start();
        include(ROOT . '/views/includes/containers/tasks/log/step.inc.php');

        return ob_get_clean();
    }

    /**
     *  Return the HTML of lines
     */
    private function renderLines(array $lines): string
    {
        ob_start();

        foreach ($lines as $line) {
            include(ROOT . '/views/includes/containers/tasks/log/substep.inc.php');
        }

        return ob_get_clean();
    }

    /**
     *  Return the HTML of the search field and filters of a step, or an empty string if it does not have enough lines to need them
     */
    private function renderToolbar(int $stepId, string $filter, string $search): string
    {
        if (!$this->logSubStepController->hasMoreThan($stepId, self::LINES)) {
            return '';
        }

        $filters = self::FILTERS;
        $results = $this->logSubStepController->countResults($stepId, $search);

        ob_start();
        include(ROOT . '/views/includes/containers/tasks/log/step-toolbar.inc.php');

        return ob_get_clean();
    }
}
