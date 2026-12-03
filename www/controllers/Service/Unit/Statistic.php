<?php

namespace Controllers\Service\Unit;

use Controllers\Filesystem\Directory;
use Controllers\Filesystem\File;
use Controllers\App\Maintenance;
use Controllers\Update;
use Exception;
use DateTime;

class Statistic extends \Controllers\Service\Service
{
    private $repoController;
    private $repoStatController;
    private $debRepoStatController;
    private $rpmRepoStatController;
    private $repoListingController;
    private $repoSnapshotController;
    private $mirrorController;
    private $mirrorEnvController;
    private $mirrorStatController;

    public function __construct(string $unit)
    {
        parent::__construct($unit);

        $this->repoController = new \Controllers\Repo\Repo();
        $this->repoStatController = new \Controllers\Repo\Statistic\Statistic();
        $this->debRepoStatController = new \Controllers\Repo\Statistic\Deb();
        $this->rpmRepoStatController = new \Controllers\Repo\Statistic\Rpm();
        $this->repoListingController = new \Controllers\Repo\Listing();
        $this->repoSnapshotController = new \Controllers\Repo\Snapshot\Snapshot();
        $this->mirrorController = new \Controllers\Mirror\Mirror();
        $this->mirrorEnvController = new \Controllers\Mirror\Environment();
        $this->mirrorStatController = new \Controllers\Mirror\Statistic();
    }

    /**
     *  Clean old statistics
     */
    public function clean() : void
    {
        parent::log('Starting statistics cleaning task...');

        $this->repoStatController->clean(366);

        parent::log('Statistics cleaning task completed');
    }

    /**
     *  Generate statistics on repo size and repo package count
     */
    public function generate() : void
    {
        parent::log('Starting repositories statistics generation task...');

        // Get the list of all snapshots
        $snapshots = $this->repoSnapshotController->get();

        if (empty($snapshots)) {
            parent::log('No repository found, nothing to do');
            return;
        }

        try {
            $time = time();

            foreach ($snapshots as $snap) {
                // Get repository info
                $this->repoController->getAllById($snap['Id_repo'], $snap['Id'], '');

                if ($this->repoController->getPackageType() == 'rpm') {
                    if (file_exists(REPOS_DIR . '/rpm/' . $this->repoController->getName() . '/' . $this->repoController->getReleasever() . '/' . $snap['Date'])) {
                        // Calculate repo size in bytes
                        $snapSize = Directory::getSize(REPOS_DIR . '/rpm/' . $this->repoController->getName() . '/' . $this->repoController->getReleasever() . '/' . $snap['Date']);

                        // Calculate number of packages in the repo
                        $packagesCount = count(File::findRecursive(REPOS_DIR . '/rpm/' . $this->repoController->getName() . '/' . $this->repoController->getReleasever() . '/' . $snap['Date'], [], ['rpm']));
                    }
                }

                if ($this->repoController->getPackageType() == 'deb') {
                    if (file_exists(REPOS_DIR . '/deb/' . $this->repoController->getName() . '/' . $this->repoController->getDist() . '/' . $this->repoController->getSection() . '/' . $snap['Date'])) {
                        // Calculate repo size in bytes
                        $snapSize = Directory::getSize(REPOS_DIR . '/deb/' . $this->repoController->getName() . '/' . $this->repoController->getDist() . '/' . $this->repoController->getSection() . '/' . $snap['Date']);

                        // Calculate number of packages in the repo
                        $packagesCount = count(File::findRecursive(REPOS_DIR . '/deb/' . $this->repoController->getName() . '/' . $this->repoController->getDist() . '/' . $this->repoController->getSection() . '/' . $snap['Date'], [], ['deb']));
                    }
                }

                // Add repo size and package count to stats database
                if (!empty($snapSize)) {
                    $this->repoStatController->add($time, $snap['Date'], $snapSize, $packagesCount, $snap['Id_repo']);
                }
            }

            parent::log('Repositories statistics generation task completed');
        } catch (Exception $e) {
            throw new Exception('Error while generating repositories statistics: ' . $e->getMessage());
        }
    }

    /**
     *  Parse access log and add repo access stats to database
     */
    public function parseLogs() : void
    {
        $path = '/var/log/nginx/repomanager_access.log';
        $nextSettingsCheck = time() + 5;

        /**
         *  Quit if stats are disabled
         */
        if (parent::getSettings('STATS_ENABLED') != 'true') {
            parent::logDebug('Repositories stats are disabled, quitting access log parsing task');
            return;
        }

        /**
         *  Check if the access log file exists
         */
        if (!file_exists($path)) {
            throw new Exception('Access log file ' . $path . ' does not exist');
        }

        /**
         *  Check if the access log file is readable
         */
        if (!is_readable($path)) {
            throw new Exception('Access log file ' . $path . ' is not readable');
        }

        parent::log('Starting access log parsing task');

        /**
         *  Open the access log file
         */
        $file = fopen($path, 'r');
        fseek($file, 0, SEEK_END);
        $inode = fstat($file)['ino'];
        $size = filesize($path);

        /**
         *  Parse the access log file
         *  If the file is deleted and recreated (or rotated), the inode will change, so we need to reopen the file
         *  If the file is truncated, the size will be smaller than the previous one, so we need to reopen the file
         */
        while (true) {
            /**
             *  Get and check settings every 5 seconds to make sure that stats are still enabled
             */
            if (time() >= $nextSettingsCheck) {
                /**
                 *  Break if stats have been disabled
                 */
                if (parent::getSettings('STATS_ENABLED') != 'true') {
                    parent::log('Repositories stats are disabled, quitting access log parsing task');
                    break;
                }

                $nextSettingsCheck = (time() + 5);
            }

            /**
             *  Wait if a repomanager update or maintenance is running
             */
            while (Update::running() or Maintenance::running()) {
                parent::logDebug('An update or maintenance is in progress, pausing access log parsing task');
                sleep(5);
                continue;
            }

            // Clear file status cache to get the latest file info
            clearstatcache();

            if (!file_exists($path) || ($file = @fopen($path, 'r')) === false) {
                sleep(2);
                continue;
            }

            // Get current inode
            $currentInode = fstat($file)['ino'];

            // If current inode is different from the previous one, the file has been rotated or recreated
            if ($currentInode != $inode) {
                fclose($file);
                $file = fopen($path, 'r');
                fseek($file, 0, SEEK_END);
                $inode = $currentInode;
                $size = 0;
            }

            $currentSize = filesize($path);

            if ($currentSize < $size) {
                fclose($file);
                $file = fopen($path, 'r');
                fseek($file, 0, SEEK_END);
                $inode = fstat($file)['ino'];
                $size = 0;
            } else if ($currentSize > $size) {
                fseek($file, $size);

                while (!feof($file)) {
                    // Get line from access log file
                    $line = fgets($file);

                    // Skip line if it does not contain a repo access (pacman is used by Arch Linux mirrors clients, apk by Alpine Linux ones, with the libfetch user agent,
                    // pkg_add, syspatch and sysupgrade by OpenBSD ones, with the ftp(1) user agent, pkg by FreeBSD ones, with the pkg/<version> user agent)
                    if (!preg_match('/urlgrabber|libdnf|APT-CURL|APT-HTTP|pacman\/|libfetch\/|OpenBSD ftp|"pkg\/[0-9]/', $line)) {
                        continue;
                    }

                    parent::logDebug('Adding access log line to the queue: ' . trim($line));

                    // Add full log line to the queue in database
                    $this->repoStatController->addAccessToQueue($line);

                    unset($line);
                }

                $size = ftell($file);
            }

            pcntl_signal_dispatch();

            // 0.1 second
            usleep(100000);
        }
    }

    /**
     *  Process accesslog in the queue and add stats to database
     */
    public function processQueue() : void
    {
        while (true) {
            /**
             *  Break if stats have been disabled
             */
            if (parent::getSettings('STATS_ENABLED') != 'true') {
                parent::logDebug('Repositories stats are disabled, quitting access queue processing task');
                break;
            }

            /**
             *  Wait if a repomanager update or maintenance is running
             */
            while (Update::running() or Maintenance::running()) {
                parent::logDebug('An update or maintenance is in progress, pausing access logs processing task');
                sleep(5);
                continue;
            }

            /**
             *  Retrieve access log entries from the queue (100 entries max)
             */
            $queue = $this->repoStatController->getAccessQueue();

            /**
             *  Get all repos
             */
            $reposList = $this->repoListingController->list();

            /**
             *  Get the URI of each environment of each mirror
             */
            $mirrorsUris = $this->getMirrorsUris();

            if (empty($queue)) {
                parent::logDebug('No access log entries in the queue to process, exiting');
                break;
            }

            if (empty($reposList) and empty($mirrorsUris)) {
                parent::logDebug('No repository nor mirror found, exiting');
                break;
            }

            parent::log('Processing ' . count($queue) . ' access log entries from the queue...');

            /**
             *  Process access log entries
             */
            foreach ($queue as $line) {
                $id = $line['Id'];

                /**
                 *  Parse request
                 */
                $request = explode(' ', $line['Request']);

                // debug
                // echo print_r($request, true) . PHP_EOL;

                /**
                 *  Date and time
                 */
                $dateExplode = explode(':', str_replace('[', '', $request[3]));

                /**
                 *  Check if date is valid
                 *  If not, then delete the log line from the queue as it is invalid
                 */
                if (empty($dateExplode[0]) or !DateTime::createFromFormat('d/M/Y', $dateExplode[0])) {
                    /**
                     *  Delete the log line from the queue
                     */
                    $this->repoStatController->deleteFromQueue($id);
                    continue;
                }

                $date = DateTime::createFromFormat('d/M/Y', $dateExplode[0])->format('Y-m-d');
                $time = $dateExplode[1] . ':' . $dateExplode[2] . ':' . $dateExplode[3];
                $timestamp = strtotime($date . ' ' . $time);

                /**
                 *  Source IP
                 */
                $sourceIp = $request[0];

                /**
                 *  Source host from IP
                 */
                $sourceHost = gethostbyaddr($sourceIp);

                /**
                 *  Complete request
                 */
                $fullRequest = str_replace('"', '', $request[5] . ' ' . $request[6] . ' ' . $request[7]);

                /**
                 *  Request result
                 */
                $requestResult = $request[8];

                /**
                 *  Request grabber
                 */
                $requestGrabber = $request[12];

                /**
                 *  Case the request is made for a mirror
                 *  The URI of a mirror environment ends with a slash, so that an environment does not match another one starting with the same name
                 */
                if (str_contains($fullRequest, ' ' . \Controllers\Mirror\Mirror::URL_PATH . '/')) {
                    foreach ($mirrorsUris as $mirrorUri) {
                        if (str_contains($fullRequest, ' ' . $mirrorUri['uri'])) {
                            if (!empty($timestamp) and !empty($sourceHost) and !empty($sourceIp) and !empty($requestResult)) {
                                $this->mirrorStatController->addAccess($timestamp, $mirrorUri['mirrorId'], $mirrorUri['env'], $sourceHost, $sourceIp, $fullRequest, $requestResult);
                            }

                            $this->repoStatController->deleteFromQueue($id);
                            continue 2;
                        }
                    }

                    parent::logError('Could not find matching mirror for request #' . $id . ': ' . $fullRequest);
                    $this->repoStatController->deleteFromQueue($id);
                    continue;
                }

                /**
                 *  Loop through repos list until the repo called in the request is found
                 */
                foreach ($reposList as $repo) {
                    $releasever = '';
                    $dist = '';
                    $section = '';

                    /**
                     *  Continue if the repo snapshot has no environment, because stats are only generated for snapshots environments
                     */
                    if (empty($repo['envId'])) {
                        continue;
                    }

                    /**
                     *  Build repository URI path
                     */

                    /**
                     *  Case the repo is a deb repo
                     */
                    if ($repo['Package_type'] == 'deb') {
                        $repoUri = '/repo/deb/' . $repo['Name'] . '/' . $repo['Dist'] . '/' . $repo['Section'] . '/' . $repo['Env'];
                    }

                    /**
                     *  Case the repo is a rpm repo
                     */
                    if ($repo['Package_type'] == 'rpm') {
                        $repoUri = '/repo/rpm/' . $repo['Name'] . '/' . $repo['Releasever'] . '/' . $repo['Env'];
                    }

                    /**
                     *  Now if the repo URI is found in the request, it means that the request is made for this repo
                     */
                    if (preg_match('#' . $repoUri . '#', $fullRequest)) {
                        $name = $repo['Name'];
                        $env = $repo['Env'];

                        if ($repo['Package_type'] == 'rpm') {
                            $releasever = $repo['Releasever'];
                        }

                        if ($repo['Package_type'] == 'deb') {
                            $dist = $repo['Dist'];
                            $section = $repo['Section'];
                        }

                        // For debugging
                        // echo 'Date: ' . $date . PHP_EOL;
                        // echo 'Time: ' . $time . PHP_EOL;
                        // echo 'Source IP: ' . $sourceIp . PHP_EOL;
                        // echo 'Source host: ' . $sourceHost . PHP_EOL;
                        // echo 'Request: ' . $fullRequest . PHP_EOL;
                        // echo 'Request result: ' . $requestResult . PHP_EOL;
                        // echo 'Request grabber: ' . $requestGrabber . PHP_EOL;
                        // echo 'Type: ' . $repo['Package_type'] . PHP_EOL;
                        // echo 'Name: ' . $name . PHP_EOL;
                        // if (!empty($dist) and !empty($section)) {
                        //     echo 'Dist: ' . $dist . PHP_EOL;
                        //     echo 'Section: ' . $section . PHP_EOL;
                        // }
                        // echo 'Env: ' . $env . PHP_EOL . PHP_EOL;

                        /**
                         *  Add repo access log to database
                         */
                        if ($repo['Package_type'] == 'rpm') {
                            if (!empty($timestamp) and !empty($name) and !empty($releasever) and !empty($env) and !empty($sourceHost) and !empty($sourceIp) and !empty($fullRequest) and !empty($requestResult)) {
                                $this->rpmRepoStatController->addAccess($timestamp, $name, $releasever, $env, $sourceHost, $sourceIp, $fullRequest, $requestResult);
                            }
                        }

                        if ($repo['Package_type'] == 'deb') {
                            if (!empty($timestamp) and !empty($name) and !empty($dist) and !empty($section) and !empty($env) and !empty($sourceHost) and !empty($sourceIp) and !empty($fullRequest) and !empty($requestResult)) {
                                $this->debRepoStatController->addAccess($timestamp, $name, $dist, $section, $env, $sourceHost, $sourceIp, $fullRequest, $requestResult);
                            }
                        }

                        /**
                         *  Delete the log line from the queue now that it has been processed
                         */
                        $this->repoStatController->deleteFromQueue($id);

                        /**
                         *  Process the next log line
                         */
                        continue 2;
                    }
                }

                /**
                 *  If the request does not match any of the repo URI patterns, skip it
                 */
                parent::logError('Could not find matching repository for request #' . $id . ': ' . $fullRequest);

                /**
                 *  Delete the log line from the queue
                 */
                $this->repoStatController->deleteFromQueue($id);
            }

            parent::log('Access log queue processing completed');

            sleep(5);
        }
    }

    /**
     *  Return the URI of each environment of each mirror (e.g. /mirror/deb/debian/prod/), with the mirror Id and the environment
     */
    private function getMirrorsUris(): array
    {
        $uris = [];

        foreach ($this->mirrorController->get() as $mirror) {
            foreach (array_keys($this->mirrorEnvController->getByMirrorId($mirror['Id'])) as $env) {
                $uris[] = [
                    'uri'      => \Controllers\Mirror\Mirror::URL_PATH . '/' . \Controllers\Mirror\Mirror::getDirOf($mirror) . '/' . $env . '/',
                    'mirrorId' => $mirror['Id'],
                    'env'      => $env
                ];
            }
        }

        return $uris;
    }
}
