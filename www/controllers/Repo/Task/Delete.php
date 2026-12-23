<?php

namespace Controllers\Repo\Task;

use Controllers\Filesystem\Directory;
use Exception;

class Delete extends \Controllers\Task\Execution
{
    private $scheduledTaskController;

    public function __construct(string $taskId)
    {
        parent::__construct($taskId, 'delete');

        $this->scheduledTaskController = new \Controllers\Task\Scheduled();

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
     *  Delete a repository snapshot
     */
    public function execute(): void
    {
        $deleted = true;

        $this->taskLogStepController->new('deleting', 'DELETING');
        $this->taskLogSubStepController->new('deleting', 'DELETING REPOSITORY SNAPSHOT');

        // Check that repository snapshot still exists
        if (!$this->repoController->existsSnapId($this->repoController->getSnapId())) {
            throw new Exception('<span class="label-black">' . $this->repoController->getSnapshotLabel() . '</span> repository snapshot does not exist anymore');
        }

        $this->checkSnapshotProtection('deleted');

        // Define snapshot directory
        $snapshotPath = $this->repoController->getSnapshotPath();

        // Delete snapshot directory
        if (is_dir($snapshotPath)) {
            $deleted = Directory::deleteRecursive($snapshotPath);
        }

        if (!$deleted) {
            throw new Exception('Cannot delete <span class="label-black">' . $this->repoController->getSnapshotLabel() . ' snapshot</span>');
        }

        $this->taskLogSubStepController->new('cleaning', 'CLEANING');

        // Retrieve environment Ids pointing to this snapshot
        $envIds = $this->repoController->getEnvIdBySnapId($this->repoController->getSnapId());
        $removedEnvs = [];

        // Delete each environment pointing to this snapshot
        if (!empty($envIds)) {
            foreach ($envIds as $envId) {
                $repoController = new \Controllers\Repo\Repo();
                $repoController->getAllById('', '', $envId);

                $link = $repoController->getPath() . '/' . $repoController->getEnv();

                // If a symbolic link of this environment pointed to the deleted snapshot then delete the symbolic link
                if (is_link($link)) {
                    if (readlink($link) == $repoController->getSnapshotDirName()) {
                        if (!unlink($link)) {
                            throw new Exception('Could not remove existing symlink ' . $link);
                        }
                    }
                }

                $removedEnvs[] = $repoController->getEnv();

                unset($repoController);
            }
        }

        if (!empty($removedEnvs)) {
            $this->taskLogSubStepController->output(ucfirst(strip_tags(\Controllers\Environment::nameList($removedEnvs))) . (count($removedEnvs) > 1 ? ' removed, their URLs are' : ' removed, its URL is') . ' no longer available to clients');
        }

        // Delete any scheduled tasks that were using this snapshot
        $this->scheduledTaskController->deleteBySnapId($this->repoController->getSnapId());

        $this->taskLogSubStepController->new('updating-database', 'UPDATING DATABASE');

        // Delete the snapshot and its environments from the database, then the repository if it has no snapshot left
        $this->repoSnapshotController->delete($this->repoController->getSnapId());
        $this->repoController->deleteIfEmpty($this->repoController->getRepoId());

        if (!$this->repoController->existsId($this->repoController->getRepoId())) {
            $this->taskLogSubStepController->output('No snapshot left, repository ' . htmlspecialchars($this->repoController->getLabel()) . ' deleted');
        }

        // Delete the parent directories if they are empty
        if ($this->repoController->getPackageType() == 'rpm') {
            Directory::deleteIfEmpty([
                REPOS_DIR . '/rpm/' . $this->repoController->getName() . '/' . $this->repoController->getReleasever(),
                REPOS_DIR . '/rpm/' . $this->repoController->getName()
            ]);
        }

        if ($this->repoController->getPackageType() == 'deb') {
            Directory::deleteIfEmpty([
                REPOS_DIR . '/deb/' . $this->repoController->getName() . '/' . $this->repoController->getDist() . '/' . $this->repoController->getSection(),
                REPOS_DIR . '/deb/' . $this->repoController->getName() . '/' . $this->repoController->getDist(),
                REPOS_DIR . '/deb/' . $this->repoController->getName()
            ]);
        }

        $this->taskLogSubStepController->completed();
        $this->taskLogStepController->completed();
    }
}
