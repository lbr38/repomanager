<?php

namespace Controllers\Repo\Task;

use Exception;

class Rebuild extends \Controllers\Task\Execution
{
    use \Controllers\Repo\Package\Sign;
    use \Controllers\Repo\Metadata\Create;
    use \Controllers\Repo\Task\Finalize;

    private $packagesToSign = 'all';
    private $rebuilding = false;

    public function __construct(string $taskId)
    {
        parent::__construct($taskId, 'rebuild');

        // Execute the task
        try {
            $this->execute();
        } catch (Exception $e) {
            $this->status = 'error';
            $this->error = $e->getMessage();

            // If an error occurred during the rebuild, mark the snapshot metadata rebuild as needed
            if ($this->rebuilding) {
                $this->repoSnapshotController->updateRebuild($this->repoController->getSnapId(), 'needed');
            }

            // Throw back the exception to be caught by the main script
            throw new Exception($e->getMessage());
        } finally {
            // End the task
            $this->end();
        }
    }

    /**
     *  Rebuild repository metadata
     */
    public function execute(): void
    {
        $this->taskLogStepController->new('checking', 'CHECKING');
        $this->taskLogSubStepController->new('checking-snapshot', 'CHECKING SNAPSHOT');
        $this->checkSnapshotProtection('rebuilt');
        $this->taskLogSubStepController->completed();
        $this->taskLogStepController->completed();

        // Set snapshot metadata rebuild state in database
        $this->rebuilding = true;
        $this->repoSnapshotController->updateRebuild($this->repoController->getSnapId(), 'running');

        // Sign repository / packages
        $this->signPackage();

        // Create repository and symlinks
        $this->createMetadata();

        // Finalize repository (update database, clean temporary files, etc.)
        $this->finalize();
    }
}
