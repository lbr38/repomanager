<?php

namespace Controllers\Repo\Task;

use Exception;

class RemoveEnv extends \Controllers\Task\Execution
{
    public function __construct(string $taskId)
    {
        parent::__construct($taskId, 'removeEnv');

        // Execute the task
        try {
            $this->execute();
        } catch (Exception $e) {
            $this->status = 'error';
            $this->error = $e->getMessage();

            // Throw back the exception to be caught by the main script
            throw new Exception($e->getMessage());
        } finally {
            // End the task
            $this->end();
        }
    }

    /**
     *  Remove snapshot environment
     */
    public function execute(): void
    {
        $this->taskLogStepController->new('removing', 'REMOVING');
        $this->taskLogSubStepController->new('delete-symlink', 'DELETE SYMLINK');

        $this->checkEnvsProtection((array) $this->repoController->getEnv(), 'removed');

        // Define environment symlink
        $symlink = $this->repoController->getPath() . '/' . $this->repoController->getEnv();

        // Delete environment symlink
        if (file_exists($symlink)) {
            if (!unlink($symlink)) {
                throw new Exception('Failed to delete symlink: ' . $symlink);
            }
        }

        $this->taskLogSubStepController->completed();

        // Delete environment from database
        $this->taskLogSubStepController->new('update-database', 'UPDATE DATABASE');
        $this->repoEnvController->remove($this->repoController->getEnvId());
        $this->taskLogSubStepController->completed();

        $this->taskLogStepController->completed();
        $this->taskLogStepController->new('cleaning', 'CLEANING');

        // Clean unused snapshots
        $this->taskLogSubStepController->new('cleaning-snapshots', 'CLEANING SNAPSHOTS');
        $this->taskLogSubStepController->completed($this->repoSnapshotController->clean($this->repoController->getRepoId()));

        $this->taskLogStepController->completed();
    }
}
