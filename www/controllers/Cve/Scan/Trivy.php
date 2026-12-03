<?php

namespace Controllers\Cve\Scan;

use Exception;

/**
 *  Trivy, the vulnerability scanner: update of its vulnerability database and scan of SBOMs
 *  Only the database update uses the network: the scans are run offline
 */
class Trivy
{
    private const BIN = '/usr/local/bin/trivy';
    private const TEMPLATE = ROOT . '/templates/cve/trivy.tpl';
    // The vulnerability database gives the time its next version is published (NextUpdate, 24 hours after it): it is downloaded
    // again once this time has passed, at most every 6 hours if the publication is late, and at least every 24 hours
    private const DB_MIN_AGE = 21600;
    private const DB_MAX_AGE = 86400;
    private const OPTIONS = ['--quiet', '--no-progress', '--disable-telemetry', '--skip-version-check'];
    private const SCAN_OPTIONS = ['--skip-db-update', '--skip-java-db-update', '--offline-scan', '--scanners', 'vuln'];

    /**
     *  Return the metadata of the current vulnerability database (Version, UpdatedAt, NextUpdate, DownloadedAt), empty if there is none
     *  UpdatedAt identifies the database: a package scanned with another database is scanned again
     */
    public static function getDbMetadata() : array
    {
        $dbDir = TRIVY_DIR . '/cache/db';

        if (!file_exists($dbDir . '/trivy.db') or !file_exists($dbDir . '/metadata.json')) {
            return [];
        }

        $metadata = json_decode((string) file_get_contents($dbDir . '/metadata.json'), true);

        return is_array($metadata) ? $metadata : [];
    }

    /**
     *  Return true if the vulnerability database must be downloaded: there is none, its next version has been published,
     *  or it has been downloaded more than 24 hours ago
     */
    public static function dbUpdateNeeded() : bool
    {
        $metadata = self::getDbMetadata();
        $downloadedAt = strtotime((string) ($metadata['DownloadedAt'] ?? ''));
        $nextUpdate = strtotime((string) ($metadata['NextUpdate'] ?? ''));

        if ($downloadedAt === false) {
            return true;
        }

        $age = time() - $downloadedAt;

        return $age > self::DB_MAX_AGE or ($nextUpdate !== false and time() > $nextUpdate and $age > self::DB_MIN_AGE);
    }

    /**
     *  Download the vulnerability database (from the repository set in the settings, through the proxy if set), then replace the current one
     *  It is downloaded into another directory: the current database is kept if the download fails
     */
    public static function updateDb() : void
    {
        $downloadDir = TRIVY_DIR . '/download';
        $dbDir = TRIVY_DIR . '/cache/db';

        self::removeDir($downloadDir);
        self::createDir(TRIVY_DIR . '/cache');

        $command = array_merge([self::BIN, 'sbom', '--download-db-only', '--cache-dir', $downloadDir], self::OPTIONS);

        if (!empty(CVE_SCAN_DB_REPOSITORY)) {
            array_push($command, '--db-repository', CVE_SCAN_DB_REPOSITORY);
        }

        $env = [];

        if (!empty(PROXY)) {
            $env = ['HTTPS_PROXY' => PROXY, 'HTTP_PROXY' => PROXY];
        }

        self::run($command, $env, TRIVY_DIR . '/download.log');

        if (!file_exists($downloadDir . '/db/trivy.db') or !file_exists($downloadDir . '/db/metadata.json')) {
            throw new Exception('the downloaded vulnerability database is incomplete');
        }

        // Replace the current database
        self::removeDir($dbDir . '.old');

        if (is_dir($dbDir) and !rename($dbDir, $dbDir . '.old')) {
            throw new Exception('could not move the current vulnerability database');
        }

        if (!rename($downloadDir . '/db', $dbDir)) {
            if (is_dir($dbDir . '.old')) {
                rename($dbDir . '.old', $dbDir);
            }

            throw new Exception('could not move the downloaded vulnerability database');
        }

        self::removeDir($dbDir . '.old');
        self::removeDir($downloadDir);
    }

    /**
     *  Scan a SBOM file for vulnerabilities, write them into the output file (see the template)
     */
    public static function scan(string $sbomFile, string $outputFile) : void
    {
        $command = array_merge(
            [self::BIN, 'sbom', '--cache-dir', TRIVY_DIR . '/cache'],
            self::SCAN_OPTIONS,
            self::OPTIONS,
            ['--format', 'template', '--template', '@' . self::TEMPLATE, '--output', $outputFile, $sbomFile]
        );

        self::run($command, [], $outputFile . '.log');
    }

    /**
     *  Return true if the distribution does not support an OS anymore (end of support: no more vulnerability data for it)
     *  Trivy tells it in its JSON report, from a scan of a SBOM with the OS only
     */
    public static function isEosl(string $family, string $version, string $workDir) : bool
    {
        $sbomFile = $workDir . '/os.json';
        $outputFile = $workDir . '/os-result.json';

        if (!file_put_contents($sbomFile, Sbom::get($family, $version, []))) {
            throw new Exception('could not write ' . $sbomFile);
        }

        $command = array_merge(
            [self::BIN, 'sbom', '--cache-dir', TRIVY_DIR . '/cache'],
            self::SCAN_OPTIONS,
            self::OPTIONS,
            ['--format', 'json', '--output', $outputFile, $sbomFile]
        );

        self::run($command, [], $outputFile . '.log');

        $report = json_decode((string) file_get_contents($outputFile), true);

        foreach ([$sbomFile, $outputFile, $outputFile . '.log'] as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }

        return ($report['Metadata']['OS']['EOSL'] ?? false) === true;
    }

    /**
     *  Run Trivy, throw an exception with the end of its output if it fails
     *  Its output goes to a log file, the process is waited for without polling its output (Controllers\Process polls it,
     *  which would keep a CPU busy during long scans)
     */
    private static function run(array $command, array $env, string $logFile) : void
    {
        if (file_put_contents($logFile, '') === false) {
            throw new Exception('could not write ' . $logFile);
        }

        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', $logFile, 'a'],
            2 => ['file', $logFile, 'a']
        ];

        $env = array_merge(['HOME' => TRIVY_DIR, 'PATH' => '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin'], $env);

        $process = proc_open($command, $descriptors, $pipes, TRIVY_DIR, $env);

        if (!is_resource($process)) {
            throw new Exception('could not run Trivy');
        }

        $exitCode = proc_close($process);
        $output = trim((string) file_get_contents($logFile));

        unlink($logFile);

        if ($exitCode != 0) {
            throw new Exception('Trivy exited with code ' . $exitCode . ($output !== '' ? ': ' . substr($output, -2000) : ''));
        }
    }

    /**
     *  Create a directory if it does not exist
     */
    private static function createDir(string $dir) : void
    {
        if (!is_dir($dir) and !mkdir($dir, 0770, true)) {
            throw new Exception('could not create directory ' . $dir);
        }
    }

    /**
     *  Remove a directory and its content, if it exists
     */
    private static function removeDir(string $dir) : void
    {
        if (!is_dir($dir)) {
            return;
        }

        if (!\Controllers\Filesystem\Directory::deleteRecursive($dir)) {
            throw new Exception('could not delete directory ' . $dir);
        }
    }
}
