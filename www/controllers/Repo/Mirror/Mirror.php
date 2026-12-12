<?php

namespace Controllers\Repo\Mirror;

use Exception;

class Mirror
{
    // Delay in seconds before the first download retry, multiplied by the retry number for the next ones (5, 10, 15...)
    private const RETRY_DELAY = 5;

    protected $taskId;
    protected $url;
    protected $nonCompliantSource = 'false';
    protected $dist;
    protected $section;
    protected $releasever;
    protected $arch;
    protected $checkSignature = 'true';
    protected $gpgKeyUrl;
    protected $primaryLocation;
    protected $primaryChecksum;
    protected $packagesIndicesLocation = [];
    protected $sourcesIndicesLocation = [];
    protected $debPackagesLocation = [];
    protected $sourcesPackagesLocation = [];
    protected $rpmPackagesLocation = [];
    protected $packagesToSign = [];
    protected $workingDir;
    protected $outputFile;
    protected $sslCustomCertificate;
    protected $sslCustomPrivateKey;
    protected $sslCustomCaCertificate;
    protected $basicAuthUsername;
    protected $basicAuthPassword;
    protected $curlHandle;
    protected $previousSnapshotDirPath;
    protected $advancedParams = [];

    protected $taskLogStepController;
    protected $taskLogSubStepController;
    protected $httpRequestController;

    public function __construct(int $taskId)
    {
        $this->taskId = $taskId;
        $this->taskLogStepController = new \Controllers\Task\Log\Step($taskId);
        $this->taskLogSubStepController = new \Controllers\Task\Log\SubStep($taskId);
        $this->httpRequestController = new \Controllers\HttpRequest();

        // Set working dir
        $this->workingDir = REPOS_DIR . '/temporary-task-' . $taskId;
    }

    public function setTaskId(string $taskId) : void
    {
        $this->taskId = $taskId;
    }

    public function setUrl(string $url) : void
    {
        $this->url = $url;
    }

    public function setNonCompliantSource(string $nonCompliantSource) : void
    {
        $this->nonCompliantSource = $nonCompliantSource;
    }

    public function setDist(string $dist) : void
    {
        $this->dist = $dist;
    }

    public function setSection(string $section) : void
    {
        $this->section = $section;
    }

    public function setReleasever(string $releasever) : void
    {
        $this->releasever = $releasever;
    }

    public function setArch(array $arch) : void
    {
        $this->arch = $arch;
    }

    public function setCheckSignature(string $checkSignature) : void
    {
        $this->checkSignature = $checkSignature;
    }

    public function setGpgKeyUrl(string $url) : void
    {
        $this->gpgKeyUrl = $url;
    }

    public function setSslCustomCertificate(string $path) : void
    {
        $this->sslCustomCertificate = $path;
    }

    public function setSslCustomPrivateKey(string $path) : void
    {
        $this->sslCustomPrivateKey = $path;
    }

    public function setSslCustomCaCertificate(string $path) : void
    {
        $this->sslCustomCaCertificate = $path;
    }

    public function setBasicAuth(string $username, string $password) : void
    {
        $this->basicAuthUsername = $username;
        $this->basicAuthPassword = $password;
    }

    public function setPreviousSnapshotDirPath(string $path) : void
    {
        $this->previousSnapshotDirPath = $path;
    }

    public function setAdvancedParams(array $advancedParams): void
    {
        $this->advancedParams = $advancedParams;
    }

    public function getPackagesToSign() : array
    {
        return $this->packagesToSign;
    }

    /**
     *  Initialize mirroring task
     */
    public function initialize() : void
    {
        /**
         *  Create working dir if not exist
         */
        if (!is_dir($this->workingDir)) {
            if (!mkdir($this->workingDir, 0770, true)) {
                throw new Exception('Cannot create temporary working directory');
            }
        }

        /**
         *  Initialize shared curl handle
         */
        $this->curlHandle = curl_init();
    }

    /**
     *  Download specified distant file
     */
    public function download(string $url, string $savePath, int $retries = 3) : bool
    {
        $currentRetry = 0;

        while (true) {
            try {
                // Check if the URL is reachable
                try {
                    $this->httpRequestController->reachable([
                        'url'                  => $url,
                        'connectTimeout'       => 15,
                        'timeout'              => MIRRORING_PACKAGE_DOWNLOAD_TIMEOUT,
                        'proxy'                => PROXY ?? null,
                        'sslCertificatePath'   => $this->sslCustomCertificate ?? null,
                        'sslPrivateKeyPath'    => $this->sslCustomPrivateKey ?? null,
                        'sslCaCertificatePath' => $this->sslCustomCaCertificate ?? null,
                        'basicAuthUsername'    => $this->basicAuthUsername ?? null,
                        'basicAuthPassword'    => $this->basicAuthPassword ?? null,
                        // Use http version to 1.1 to avoid curl error 16 (fix https://github.com/lbr38/repomanager/issues/127)
                        'http1.1'              => true
                    ]);
                } catch (Exception $e) {
                    throw new Exception('URL ' . $url . ' is not reachable: ' . $e->getMessage());
                }

                // Download
                try {
                    $this->httpRequestController->get([
                        'url'                  => $url,
                        'save'                 => $savePath,
                        'connectTimeout'       => 15,
                        'timeout'              => MIRRORING_PACKAGE_DOWNLOAD_TIMEOUT,
                        'proxy'                => PROXY ?? null,
                        'sslCertificatePath'   => $this->sslCustomCertificate ?? null,
                        'sslPrivateKeyPath'    => $this->sslCustomPrivateKey ?? null,
                        'sslCaCertificatePath' => $this->sslCustomCaCertificate ?? null,
                        'basicAuthUsername'    => $this->basicAuthUsername ?? null,
                        'basicAuthPassword'    => $this->basicAuthPassword ?? null,
                        // Use http version to 1.1 to avoid curl error 16 (fix https://github.com/lbr38/repomanager/issues/127)
                        'http1.1'              => true
                    ]);
                } catch (Exception $e) {
                    throw new Exception('error while downloading file: ' . $e->getMessage());
                }
            } catch (Exception $e) {
                // A missing file is not a transient error, it is not retried (e.g. optional InRelease / Release.gpg files)
                if (str_contains($e->getMessage(), '404 file not found')) {
                    // The message can contain the URL of the file, which comes from the source repository metadata: escape it
                    $this->taskLogSubStepController->output('Download failed: ' . htmlspecialchars($e->getMessage()), 'note');
                    return false;
                }

                // If download has failed, print a warning and retry if current retry is less than the maximum number of retries
                if ($currentRetry != $retries) {
                    $currentRetry++;

                    // Wait before retrying, longer at each retry, so that a short network or server outage does not exhaust all retries
                    $delay = self::RETRY_DELAY * $currentRetry;

                    $this->taskLogSubStepController->output('Download failed: ' . htmlspecialchars($e->getMessage()), 'warning');
                    $this->taskLogSubStepController->output('Retrying (' . $currentRetry . '/' . $retries . ') in ' . $delay . ' seconds...', 'note');

                    sleep($delay);
                    continue;
                }

                return false;
            }

            // If download was successful, break the loop
            break;
        }

        return true;
    }

    /**
     *  Check if a file has the expected checksum
     */
    protected function checksum(string $file, string $expectedChecksum) : bool
    {
        /**
         *  Check if expected checksum matches the file checksum
         *  Try with sha512, sha256, sha1, then md5
         */
        if (hash_file('sha512', $file) != $expectedChecksum) {
            if (hash_file('sha256', $file) != $expectedChecksum) {
                if (hash_file('sha1', $file) != $expectedChecksum) {
                    if (hash_file('md5', $file) != $expectedChecksum) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /**
     *  Create .completed file to indicate that downloading is complete
     */
    protected function createCompletedFile(string $path) : void
    {
        if (file_exists($path . '.completed')) {
            return;
        }

        if (!touch($path . '.completed')) {
            throw new Exception('Cannot create .completed file for ' . $path);
        }
    }

    /**
     *  Filter a packages array to keep only the X latest versions per package name + arch.
     *  Relies on the order of packages in the source metadata file (primary.xml for RPM,
     *  Packages for DEB), which in practice is the build/version order for a given package name.
     *  Each package in $packages must contain at least 'name' and 'arch' keys.
     */
    protected function keepLatestVersions(array $packages, int $keepLatest): array
    {
        if ($keepLatest < 1 || empty($packages)) {
            return $packages;
        }

        // Group packages by name + arch (preserves original metadata order within each group)
        $grouped = [];
        foreach ($packages as $package) {
            $key = ($package['name'] ?? '') . '|' . ($package['arch'] ?? '');
            $grouped[$key][] = $package;
        }

        // Keep only the X last entries of each group (assumes metadata lists them oldest -> newest)
        $filtered = [];
        foreach ($grouped as $group) {
            foreach (array_slice($group, -$keepLatest) as $package) {
                $filtered[] = $package;
            }
        }

        return $filtered;
    }

    /**
     *  Clean remaining files in working directory
     */
    public function clean() : void
    {
        if (file_exists($this->workingDir . '/primary.xml')) {
            unlink($this->workingDir . '/primary.xml');
        }
        if (file_exists($this->workingDir . '/primary.xml.gz')) {
            unlink($this->workingDir . '/primary.xml.gz');
        }
        if (file_exists($this->workingDir . '/repomd.xml')) {
            unlink($this->workingDir . '/repomd.xml');
        }
        if (file_exists($this->workingDir . '/InRelease')) {
            unlink($this->workingDir . '/InRelease');
        }
        if (file_exists($this->workingDir . '/Release')) {
            unlink($this->workingDir . '/Release');
        }
        if (file_exists($this->workingDir . '/Release.gpg')) {
            unlink($this->workingDir . '/Release.gpg');
        }
        if (file_exists($this->workingDir . '/Packages.gz')) {
            unlink($this->workingDir . '/Packages.gz');
        }
        if (file_exists($this->workingDir . '/Packages')) {
            unlink($this->workingDir . '/Packages');
        }
        if (file_exists($this->workingDir . '/Sources')) {
            unlink($this->workingDir . '/Sources');
        }
    }
}
