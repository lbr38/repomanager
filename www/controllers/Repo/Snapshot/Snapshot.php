<?php

namespace Controllers\Repo\Snapshot;

use Controllers\Filesystem\Directory;
use Controllers\Utils\Convert;
use Controllers\Repo\Repo;
use JsonException;
use Exception;
use DateTime;

class Snapshot
{
    private $model;

    public function __construct()
    {
        $this->model = new \Models\Repo\Snapshot\Snapshot();
    }

    /**
     *  Return the list of all active snapshots
     */
    public function get(): array
    {
        return $this->model->get();
    }

    /**
     *  Return snapshot details by ID
      */
    public function getById(int $id): array
    {
        return $this->model->getById($id);
    }

    /**
     *  Return the directory name of a snapshot from its date and time
     *
     *  Two formats of snapshots coexist, and both must stay supported:
     *  - snapshots created since 6.5.0 have a time with seconds (H:i:s) and are stored in a directory named after their date and time
     *    (e.g. 2026-11-05_192530), as mirrors snapshots, so that a repository can be updated several times a day
     *  - snapshots created before 6.5.0 (one snapshot per day at most) have a time without seconds (H:i) and are stored in a directory
     *    named after their date only (e.g. 2026-11-05)
     *
     *  Legacy snapshots are never migrated or renamed: most instances still have some, often pointed by environments and used by their
     *  clients, and will keep them for an undetermined time (until they are deleted, by the user or by the retention). Renaming them
     *  would break the environments links and the URLs of their packages, so the format is deduced from the time of each snapshot.
     *  Always build a snapshot path with this method (or Repo::getSnapshotPath()), never from its date only.
     *  The time of a snapshot is never modified, so its directory name never changes.
     */
    public static function getDirName(string $date, string $time): string
    {
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $time)) {
            return $date . '_' . str_replace(':', '', $time);
        }

        return $date;
    }

    /**
     *  Return a human readable snapshot label from its date and time, as for mirrors snapshots (e.g. 05-11-2026 19:25)
     *  Only hours and minutes are displayed, so the label is the same for both time formats (H:i:s and legacy H:i, see getDirName())
     */
    public static function getLabel(string $date, string $time = ''): string
    {
        $dateTime = DateTime::createFromFormat('Y-m-d', $date);
        $label = $dateTime === false ? $date : $dateTime->format('d-m-Y');

        if (!empty($time)) {
            $label .= ' ' . substr($time, 0, 5);
        }

        return $label;
    }

    /**
     *  Return the list of unused snapshots for the specified repo Id, except the most recent ones to keep
     */
    private function getUnused(int $repoId, int $retention) : array
    {
        return $this->model->getUnused($repoId, $retention);
    }

    /**
     *  Return the size of a snapshot by ID
     *  Human-readable format if $human is true, otherwise return size in bytes
     *  Can return null if the snapshot size is not yet calculated
     */
    public function getSize(int $snapId, bool $human = false): int|string|null
    {
        return $this->model->getSize($snapId, $human);
    }

    /**
     *  Return the last insert row ID in database
     */
    public function getLastInsertRowID()
    {
        return $this->model->getLastInsertRowID();
    }

    /**
     *  Add a snapshot in database
     */
    public function add(string $date, string $time, string $gpgSignature, array $arch, array $advancedParams, string $type, string $status, int $repoId): void
    {
        // Convert advanced params to JSON string
        try {
            $advancedParams = json_encode($advancedParams, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Exception('Error while encoding advanced parameters to JSON: ' . $e->getMessage());
        }

        $this->model->add($date, $time, $gpgSignature, $arch, $advancedParams, $type, $status, $repoId);
    }

    /**
     *  Update snapshot GPG signature in the database
     */
    public function updateGpgSignature(int $snapId, string $gpgSignature): void
    {
        $this->model->updateGpgSignature($snapId, $gpgSignature);
    }

    /**
     *  Delete a snapshot and its environments from the database
     */
    public function delete(int $snapId): void
    {
        $this->model->delete($snapId);
    }

    /**
     *  Update snapshot size in the database
     */
    public function updateSize(int $snapId, string $size): void
    {
        $this->model->updateSize($snapId, $size, Convert::sizeToHuman($size));
    }

    /**
     *  Update snapshot rebuild status in the database
     */
    public function updateRebuild(int $snapId, string $status): void
    {
        $this->model->updateRebuild($snapId, $status);
    }

    /**
     *  Update snapshot architectures in the database
     */
    public function updateArch(int $snapId, array $arch): void
    {
        $this->model->updateArch($snapId, $arch);
    }

    /**
     *  Update snapshot advanced parameters in the database
     */
    public function updateAdvancedParams(int $snapId, array $advancedParams): void
    {
        // Convert advanced params to JSON string
        try {
            $advancedParams = json_encode($advancedParams, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Exception('Error while encoding advanced parameters to JSON: ' . $e->getMessage());
        }

        $this->model->updateAdvancedParams($snapId, $advancedParams);
    }

    /**
     *  Return the protected environments pointing to the snapshot
     */
    public function getProtectedEnvs(int $snapId): array
    {
        $envs = (new \Controllers\Repo\Environment())->getBySnapId($snapId);

        return array_values(array_intersect($envs, (new \Controllers\Environment())->getProtected()));
    }

    /**
     *  Clean unused snapshots and return a message
     *  Snapshots used by an environment are never deleted. As for mirrors, at least one unused snapshot is always kept, even if the retention is 0:
     *  the most recent one, which is the snapshot an update without environment has just created, or the one an environment has just been switched from
     */
    public function clean(int $repoId) : string
    {
        $returnOutput = '';
        $removedSnaps = [];
        $removedSnapsError = [];
        $removedSnapsFinalArray = [];
        $repoController = new Repo();
        $scheduledTaskController = new \Controllers\Task\Scheduled();

        // Get repository details
        $repoController->getAllById($repoId);
        $repoName       = $repoController->getName();
        $packageType    = $repoController->getPackageType();

        if ($packageType == 'deb') {
            $repoDist       = $repoController->getDist();
            $repoSection    = $repoController->getSection();
        }

        if ($packageType == 'rpm') {
            $repoReleasever = $repoController->getReleasever();
        }

        // Repository retention, or global retention if not set
        $retention = Retention::get($repoController->getRetention());

        // All unused snapshots must be kept
        if ($retention === null) {
            return 'Retention is set to keep all snapshots';
        }

        // Get the list of unused snapshots for this repository, except the most recent ones to keep (at least one)
        $unusedSnapshots = $this->getUnused($repoId, max($retention, 1));

        // Process each snapshots
        foreach ($unusedSnapshots as $unusedSnapshot) {
            $snapId            = $unusedSnapshot['snapId'];
            $snapDateFormatted = self::getLabel($unusedSnapshot['Date'], $unusedSnapshot['Time']);
            $snapshotPath      = $repoController->getPath() . '/' . self::getDirName($unusedSnapshot['Date'], $unusedSnapshot['Time']);
            $successful        = false;

            if (is_dir($snapshotPath)) {
                $successful = Directory::deleteRecursive($snapshotPath);
            }

            if ($packageType == 'rpm') {
                // Delete the parent directories if they are empty
                if (Directory::isEmpty(REPOS_DIR . '/rpm/' . $repoName . '/' . $repoReleasever)) {
                    Directory::deleteRecursive(REPOS_DIR . '/rpm/' . $repoName . '/' . $repoReleasever);
                }

                if (Directory::isEmpty(REPOS_DIR . '/rpm/' . $repoName)) {
                    Directory::deleteRecursive(REPOS_DIR . '/rpm/' . $repoName);
                }
            }

            if ($packageType == 'deb') {
                // Delete the parent directories if they are empty
                if (Directory::isEmpty(REPOS_DIR . '/deb/' . $repoName . '/' . $repoDist . '/' . $repoSection)) {
                    Directory::deleteRecursive(REPOS_DIR . '/deb/' . $repoName . '/' . $repoDist . '/' . $repoSection);
                }

                if (Directory::isEmpty(REPOS_DIR . '/deb/' . $repoName . '/' . $repoDist)) {
                    Directory::deleteRecursive(REPOS_DIR . '/deb/' . $repoName . '/' . $repoDist);
                }

                if (Directory::isEmpty(REPOS_DIR . '/deb/' . $repoName)) {
                    Directory::deleteRecursive(REPOS_DIR . '/deb/' . $repoName);
                }
            }

            // If there was an error during deletion
            if (!$successful) {
                if ($packageType == 'rpm') {
                    $removedSnapsError[] = 'Error while deleting snapshot <span class="label-white">' . $repoName . '</span>⸺<span class="label-black">' . $snapDateFormatted . '</span>';
                }
                if ($packageType == 'deb') {
                    $removedSnapsError[] = 'Error while deleting snapshot <span class="label-white">' . $repoName . ' ❯ ' . $repoDist . ' ❯ ' . $repoSection . '</span>⸺<span class="label-black">' . $snapDateFormatted . '</span>';
                }

                // Move on to the next snapshot (and therefore do not change the status of the snapshot in the database since it could not be deleted)
                continue;
            }

            // Case where the snapshot has been successfully deleted
            if ($packageType == 'rpm') {
                $removedSnaps[] = '<span class="label-white">' . $repoName . ' ❯ ' . $repoReleasever . '</span>⸺<span class="label-black">' . $snapDateFormatted . '</span> snapshot has been deleted';
            }

            if ($packageType == 'deb') {
                $removedSnaps[] = '<span class="label-white">' . $repoName . ' ❯ ' . $repoDist . ' ❯ ' . $repoSection . '</span>⸺<span class="label-black">' . $snapDateFormatted . '</span> snapshot has been deleted';
            }

            // Delete the snapshot and its environments from the database
            $this->delete($snapId);

            // Delete any scheduled tasks that were using this snapshot
            try {
                $scheduledTaskController->deleteBySnapId($snapId);
            } catch (Exception $e) {
                $removedSnapsError[] = 'Error while deleting scheduled tasks using snapshot <span class="label-white">' . $repoName . '</span>⸺<span class="label-black">' . $snapDateFormatted . '</span>: ' . $e->getMessage();
            }
        }

        // Delete the repository from the database if it has no snapshot left
        $repoController->deleteIfEmpty($repoId);

        // Merge the two arrays containing deletion or error messages
        if (!empty($removedSnapsError)) {
            $removedSnapsFinalArray = array_merge($removedSnapsFinalArray, $removedSnapsError);
        }

        if (!empty($removedSnaps)) {
            $removedSnapsFinalArray = array_merge($removedSnapsFinalArray, $removedSnaps);
        }

        // If messages have been retrieved, then we forge the message that will be displayed in the log
        if (!empty($removedSnapsFinalArray)) {
            $returnOutput = '<div class="flex flex-direction-column row-gap-10">';

            foreach ($removedSnapsFinalArray as $removedSnap) {
                $returnOutput .= '<p class="wordbreakall">' . $removedSnap . '</p>';
            }

            $returnOutput .= '</div>';
        }

        if (!empty($removedSnapsError)) {
            throw new Exception($returnOutput);
        }

        return $returnOutput;
    }

    /**
     *  Return true if a snapshot with the specified ID exists
     */
    public function exists(int $id) : bool
    {
        return $this->model->exists($id);
    }

    /**
     *  Return true if a task is queued or running for the specified snapshot
     */
    public function taskRunning(int $snapId) : bool
    {
        return $this->model->taskRunning($snapId);
    }

    /**
     *  Return the difference between two snapshots (list of added, removed and common packages)
     */
    public function diff(int $snapId1, int $snapId2): array
    {
        $repoController = new Repo();
        $diff = [
            'added' => [],
            'removed' => []
        ];

        // Check if both snapshots exist
        if (!$this->exists($snapId1)) {
            throw new Exception('Unknown snapshot ID #' . $snapId1);
        }

        if (!$this->exists($snapId2)) {
            throw new Exception('Unknown snapshot ID #' . $snapId2);
        }

        // Get snapshot #1 package type
        $repoController->getAllById(null, $snapId1);
        $packageType1 = $repoController->getPackageType();

        // Get snapshot #2 package type
        $repoController->getAllById(null, $snapId2);
        $packageType2 = $repoController->getPackageType();

        // Quit if the two snapshots do not have the same package type
        if ($packageType1 != $packageType2) {
            throw new Exception('Cannot compare snapshots with different package types');
        }

        // Get snapshot #1 packages list
        $snapshotPackageController1 = new Package($snapId1);
        $packagesList1 = $snapshotPackageController1->list();

        // Get snapshot #2 packages list
        $snapshotPackageController2 = new Package($snapId2);
        $packagesList2 = $snapshotPackageController2->list();

        unset($repoController, $snapshotPackageController1, $snapshotPackageController2);

        // Compare the two snapshots packages list to get the list of added, removed and common packages
        $diff['added'] = array_values(array_udiff($packagesList2, $packagesList1, function ($a, $b) {
            return strcmp($a['relative-path'], $b['relative-path']);
        }));

        $diff['removed'] = array_values(array_udiff($packagesList1, $packagesList2, function ($a, $b) {
            return strcmp($a['relative-path'], $b['relative-path']);
        }));

        return $diff;
    }
}
