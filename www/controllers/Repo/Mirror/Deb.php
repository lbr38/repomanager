<?php

namespace Controllers\Repo\Mirror;

/**
 *  Global notes for deb mirroring:
 *  - It is useless to create .completed files as checksum can be used to check if a package has been fully downloaded previously or not
 */

use Exception;
use Controllers\Process;
use Controllers\App\DebugMode;
use Controllers\Utils\Convert;
use Controllers\Utils\Validate;
use Controllers\Utils\Compress\Bzip2;
use Controllers\Utils\Compress\Gzip;
use Controllers\Utils\Compress\Xz;

class Deb extends \Controllers\Repo\Mirror\Mirror
{
    private $validReleaseFile;

    /**
     *  Download Release file
     */
    private function downloadReleaseFile(string $url) : void
    {
        $this->taskLogSubStepController->new('getting-release', 'GETTING INRELEASE / RELEASE FILE', 'From ' . $url . '/');

        // Try to download InRelease, Release and Release.gpg files
        foreach (['InRelease', 'Release', 'Release.gpg'] as $releaseFile) {
            if (!$this->download($url . '/' . $releaseFile, $this->workingDir . '/' . $releaseFile)) {
                // If the URL is not reachable, then continue to the next possible Release file
                continue;
            }
        }

        // Print an error and quit if no Release file has been found
        if (!file_exists($this->workingDir . '/InRelease') and !file_exists($this->workingDir . '/Release') and !file_exists($this->workingDir . '/Release.gpg')) {
            throw new Exception('No <code>InRelease</code> or <code>Release</code> file has been found in the source repository <code>' . $url . '/</code> (looked for <code>InRelease</code>, <code>Release</code> and <code>Release.gpg</code>). Is the URL of the repository correct?');
        }

        $this->taskLogSubStepController->completed();
    }

    /**
     *  Parse Release file to find :
     *   - Packages indices file location  (Packages / Packages.gz)
     *   - Sources packages file location  (Sources / Sources.gz)
     *   - Translation file location       (Translation-en / Translation-en.bz2)
     */
    private function parseReleaseFile(string $url) : void
    {
        // Process research of Packages indices for each arch
        foreach ($this->arch as $arch) {
            // If the arch is 'src' then the indices file is named 'Sources'
            if ($arch == 'src') {
                $this->taskLogSubStepController->new('searching-source-indices', 'SEARCHING FOR SOURCES INDICES FILE LOCATION');

                $validPackageLocations = [
                    $this->section . '/source/Sources',
                    $this->section . '/source/Sources.gz',
                    $this->section . '/source/Sources.bz2',
                    $this->section . '/source/Sources.xz',
                    'Sources',
                    'Sources.gz',
                    'Sources.bz2',
                    'Sources.xz'
                ];
            }

            // If the arch is not 'src' then the indices file is named 'Packages'
            if ($arch != 'src') {
                $this->taskLogSubStepController->new('searching-packages-indices-' . $arch, 'SEARCHING FOR PACKAGES INDICES FILE FOR ARCH ' . strtoupper($arch));

                $validPackageLocations = [
                    $this->section . '/binary-' . $arch . '/Packages',
                    $this->section . '/binary-' . $arch . '/Packages.gz',
                    $this->section . '/binary-' . $arch . '/Packages.bz2',
                    $this->section . '/binary-' . $arch . '/Packages.xz',
                    'Packages',
                    'Packages.gz',
                    'Packages.bz2',
                    'Packages.xz'
                ];
            }

            // Get InRelease / Release file content
            $content = file($this->workingDir . '/' . $this->validReleaseFile);

            /**
             *  Parse the whole file, searching for the desired lines
             *  Prefer the strongest available checksum algorithm (SHA512 > SHA256 > SHA1 > MD5)
             */
            $checksumPriority = [128 => 4, 64 => 3, 40 => 2, 32 => 1];
            $bestCandidate = null;
            $bestPriority = 0;
            $unreachableIndices = [];

            foreach ($content as $line) {
                // Clean line
                $line = trim($line);

                if (empty($line)) {
                    continue;
                }

                // Split line
                $splittedLine = explode(' ', $line);

                if (!in_array(end($splittedLine), $validPackageLocations)) {
                    if (DebugMode::enabled()) {
                        echo 'Ignoring line: ' . $line . PHP_EOL;
                    }

                    continue;
                }

                $hashLen = strlen($splittedLine[0]);
                $priority = $checksumPriority[$hashLen] ?? 0;

                // Ignore unknown hash lengths or hashes weaker than the current best
                if ($priority === 0 || $priority <= $bestPriority) {
                    continue;
                }

                $location = end($splittedLine);
                $checksum = $splittedLine[0];

                // Include this Packages.xx/Sources.xx file only if it does really exist on the remote server (sometimes it can be declared in Release but not exists...)
                try {
                    $this->httpRequestController->reachable([
                        'url' => $url . '/' . $location,
                        'sslCertificatePath' => $this->sslCustomCertificate,
                        'sslPrivateKeyPath' => $this->sslCustomPrivateKey,
                        'sslCaCertificatePath' => $this->sslCustomCaCertificate,
                        'basicAuthUsername' => $this->basicAuthUsername,
                        'basicAuthPassword' => $this->basicAuthPassword,
                        'proxy' => PROXY ?? null,
                    ]);
                } catch (Exception $e) {
                    $unreachableIndices[$url . '/' . $location] = $e->getMessage();

                    if (DebugMode::enabled()) {
                        echo $url . '/' . $location . ' is not reachable' . PHP_EOL;
                    }

                    // If the URL is not reachable, then try to find another Packages/Sources file
                    continue;
                }

                $bestCandidate = ['location' => $location, 'checksum' => $checksum];
                $bestPriority = $priority;
            }

            if ($bestCandidate !== null) {
                // If URL is reachable, then add the Packages/Sources file location to the global array
                if ($arch == 'src') {
                    $this->sourcesIndicesLocation[] = $bestCandidate;
                }
                if ($arch != 'src') {
                    $this->packagesIndicesLocation[] = $bestCandidate;
                }

                $this->taskLogSubStepController->completed();

                // Proceed to the next arch as a valid indices file has been found
                continue;
            }

            $indexName = $arch == 'src' ? 'Sources' : 'Packages';
            $indexDescription = '<code>' . $indexName . '</code> indices for architecture <code>' . htmlspecialchars($arch, ENT_QUOTES, 'UTF-8') . '</code> and component <code>' . htmlspecialchars($this->section, ENT_QUOTES, 'UTF-8') . '</code>';
            $releaseDescription = '<code>' . htmlspecialchars($this->validReleaseFile, ENT_QUOTES, 'UTF-8') . '</code>';

            if (!empty($unreachableIndices)) {
                $errors = [];

                foreach ($unreachableIndices as $indexUrl => $error) {
                    $errors[] = $indexUrl . ': ' . $error;
                }

                throw new Exception($indexDescription . ' are listed in ' . $releaseDescription . ', but none could be accessed.<br><pre class="codeblock">' . htmlspecialchars(implode(PHP_EOL, $errors), ENT_QUOTES, 'UTF-8') . '</pre>');
            }

            throw new Exception('No ' . $indexDescription . ' with a supported checksum is listed in ' . $releaseDescription . '.');
        }

        // Throw an error if no Packages indices file location has been found
        if (empty($this->packagesIndicesLocation)) {
            throw new Exception('No <code>Packages</code> indices file location has been found.');
        }
        if (in_array('src', $this->arch) and empty($this->sourcesIndicesLocation)) {
            throw new Exception('No <code>Sources</code> indices file location has been found.');
        }

        // Process research of Translation files for each requested translation language
        // if (!empty($this->translation)) {
        //     $this->taskLogSubStepController->new('searching-translation', 'SEARCHING FOR TRANSLATION FILE LOCATION');

        //     foreach ($this->translation as $translation) {
        //         /**
        //          *  Translation pattern to search in the Release file
        //          *  e.g: main/i18n/Translation-fr.bz2
        //          */
        //         $regex = $this->section . '/i18n/Translation-' . $translation . '.bz2';

        //         /**
        //          *  Parse the whole file, searching for the desired lines
        //          */
        //         foreach ($content as $line) {
        //             if (preg_match("#$regex$#", $line)) {
        //                 /**
        //                  *  Explode the line to separate hashes and location
        //                  */
        //                 $splittedLine = explode(' ', trim($line));

        //                 /**
        //                  *  We only need the location with its md5sum (32 characters long)
        //                  *  e.g: 35e89f49cdfaa179e552aee1d67c5cdb  2478327 main/i18n/Translation-fr.bz2
        //                  */
        //                 if (strlen($splittedLine[0]) == '32') {
        //                     $this->translationsLocation[] = ['location' => end($splittedLine), 'md5sum' => $splittedLine[0]];
        //                 }
        //             }
        //         }
        //     }

        //     /**
        //      *  Throw an error if no Translation file location has been found
        //      */
        //     if (empty($this->translationsLocation)) {
        //         throw new Exception('No <code>Translation</code> file location has been found. There may have no translation available for this repository.');
        //     }

        //     $this->taskLogSubStepController->completed();
        // }

        unset($content);
    }

    /**
     *  Parse Packages indices file to find .deb packages location
     */
    private function parsePackagesIndiceFile(string $url) : void
    {
        $this->taskLogSubStepController->new('retrieving-deb-packages-list', 'RETRIEVING DEB PACKAGES LIST');

        // Process research for each Package file (could have multiple if multiple archs have been specified)
        foreach ($this->packagesIndicesLocation as $packageIndice) {
            $packageIndicesLocation = $packageIndice['location'];
            $packageIndicesUrl = $url . '/' . Convert::toUrlPath($packageIndicesLocation);
            $packageIndicesChecksum = $packageIndice['checksum'];
            $packageIndicesName = preg_split('#/#', $packageIndicesLocation);
            $packageIndicesName = end($packageIndicesName);

            // Download Packages.xx file using its location
            if (!$this->download($packageIndicesUrl, $this->workingDir . '/' . $packageIndicesName)) {
                throw new Exception('Error while downloading <code>' . htmlspecialchars($packageIndicesName, ENT_QUOTES, 'UTF-8') . '</code> indices file: <code>' . htmlspecialchars($packageIndicesUrl, ENT_QUOTES, 'UTF-8') . '</code>');
            }

            // Then check that the Packages.xx file's checksum matches the one that what specified in Release file
            if (!$this->checksum($this->workingDir . '/' . $packageIndicesName, $packageIndicesChecksum)) {
                throw new Exception('<code>' . htmlspecialchars($packageIndicesName, ENT_QUOTES, 'UTF-8') . '</code> indices file\'s checksum does not match the checksum specified in the <code>Release</code> file ' . htmlspecialchars($packageIndicesChecksum, ENT_QUOTES, 'UTF-8'));
            }

            // Get the file extension of the Packages.xx file (.gz, .bz2 or .xz)
            $packagesIndicesFileExtension = pathinfo($this->workingDir . '/' . $packageIndicesName, PATHINFO_EXTENSION);

            // Quit if the file extension is not supported (.gz, .bz2 or .xz)
            if (!in_array($packagesIndicesFileExtension, ['', 'gz', 'bz2', 'xz'])) {
                throw new Exception('Unsupported file extension <code>' . htmlspecialchars($packagesIndicesFileExtension, ENT_QUOTES, 'UTF-8') . '</code> for <code>Packages</code> indices file. Please contact the developer to add support for this file extension.');
            }

            // Uncompress Packages.xx if it is compressed (.gz, .xz or .bz2)
            try {
                if ($packagesIndicesFileExtension == 'gz') {
                    Gzip::uncompress($this->workingDir . '/' . $packageIndicesName);
                } else if ($packagesIndicesFileExtension == 'xz') {
                    Xz::uncompress($this->workingDir . '/' . $packageIndicesName);
                } else if ($packagesIndicesFileExtension == 'bz2') {
                    Bzip2::uncompress($this->workingDir . '/' . $packageIndicesName, $this->workingDir . '/Packages');
                }
            } catch (Exception $e) {
                throw new Exception('Error while uncompressing <code>' . htmlspecialchars($packageIndicesName, ENT_QUOTES, 'UTF-8') . '</code><br><pre class="codeblock copy">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>');
            }

            // Get all .deb packages location from the uncompressed Packages file
            $handle = fopen($this->workingDir . '/Packages', 'r');

            if ($handle) {
                $fields = [];

                // Packages are blocks of "Field: value" lines separated by a blank line
                do {
                    $line = fgets($handle);

                    if ($line !== false and trim($line) !== '') {
                        // Continuation lines (leading space or tab, e.g. Description) do not match and are ignored
                        if (preg_match('/^([^\s:]+):\s*(.*)$/', $line, $matches)) {
                            // Field names are case-insensitive (e.g. MD5sum or MD5Sum)
                            $fields[strtolower($matches[1])] = trim($matches[2]);
                        }

                        continue;
                    }

                    // End of block: blank line, or EOF for the last block
                    // Strongest checksum first, old repositories (e.g. Debian potato) only provide MD5sum
                    $checksum = $fields['sha512'] ?? $fields['sha256'] ?? $fields['sha1'] ?? $fields['md5sum'] ?? '';

                    if (!empty($fields['filename']) and !empty($checksum)) {
                        $this->debPackagesLocation[] = [
                            'name'     => $fields['package'] ?? '',
                            'arch'     => $fields['architecture'] ?? '',
                            // Filename may start with './'
                            'location' => preg_replace('/^\.\//', '', $fields['filename']),
                            'checksum' => $checksum,
                        ];
                    }

                    $fields = [];
                } while ($line !== false);

                fclose($handle);
            }

            // Delete Packages file once it has been parsed
            if (file_exists($this->workingDir . '/Packages')) {
                if (!unlink($this->workingDir . '/Packages')) {
                    throw new Exception('Cannot delete <code>' . $this->workingDir . '/Packages' . '</code> file');
                }
            }
        }

        /**
         *  Quit if no packages have been found
         *  Ignore it if DEB_ALLOW_EMPTY_REPO is set to true, which means that no package will be downloaded for this arch (https://github.com/lbr38/repomanager/issues/255)
         */
        if (DEB_ALLOW_EMPTY_REPO == 'false') {
            if (empty($this->debPackagesLocation)) {
                throw new Exception('No packages found in <code>Packages</code> indices file');
            }
        }

        // Filter packages to keep only the X latest versions if 'keep-latest' is set
        if (!empty($this->advancedParams['packages']['keep-latest'])) {
            $this->debPackagesLocation = $this->keepLatestVersions($this->debPackagesLocation, (int) $this->advancedParams['packages']['keep-latest']);
        }

        $this->taskLogSubStepController->completed(count($this->debPackagesLocation) . ' package' . (count($this->debPackagesLocation) > 1 ? 's' : '') . ' found');
    }

    /**
     *  Parse Sources indices file to find .dsc/tar.gz/tar.xz source packages location
     */
    private function parseSourcesIndiceFile(string $url) : void
    {
        // Ignore this function if no 'src' arch has been specified
        if (!in_array('src', $this->arch)) {
            return;
        }

        $this->taskLogSubStepController->new('retrieving-source-packages-list', 'RETRIEVING SOURCE PACKAGES LIST');

        // Process research for each Sources file
        foreach ($this->sourcesIndicesLocation as $sourcesIndice) {
            $sourcesIndicesLocation = $sourcesIndice['location'];
            $sourcesIndicesUrl = $url . '/' . Convert::toUrlPath($sourcesIndicesLocation);
            $sourcesIndexChecksum = $sourcesIndice['checksum'];
            $sourcesIndicesName = preg_split('#/#', $sourcesIndicesLocation);
            $sourcesIndicesName = end($sourcesIndicesName);

            // Download Sources file using its location
            if (!$this->download($sourcesIndicesUrl, $this->workingDir . '/' . $sourcesIndicesName)) {
                throw new Exception('Error while downloading <code>' . htmlspecialchars($sourcesIndicesName, ENT_QUOTES, 'UTF-8') . '</code> indices file: <code>' . htmlspecialchars($sourcesIndicesUrl, ENT_QUOTES, 'UTF-8') . '</code>');
            }

            // Then check that the Sources.xx file's checksum matches the one that what specified in Release file
            if (!$this->checksum($this->workingDir . '/' . $sourcesIndicesName, $sourcesIndexChecksum)) {
                throw new Exception('<code>' . htmlspecialchars($sourcesIndicesName, ENT_QUOTES, 'UTF-8') . '</code> indices file\'s checksum does not match the checksum specified in the <code>Release</code> file ' . htmlspecialchars($sourcesIndexChecksum, ENT_QUOTES, 'UTF-8'));
            }

            // Get the file extension of the Sources.xx file (.gz, .xz or .bz2)
            $sourcesIndicesFileExtension = pathinfo($this->workingDir . '/' . $sourcesIndicesName, PATHINFO_EXTENSION);

            // Quit if the file extension is not supported (.gz, .xz or .bz2)
            if (!in_array($sourcesIndicesFileExtension, ['', 'gz', 'bz2', 'xz'])) {
                throw new Exception('Unsupported file extension <code>' . htmlspecialchars($sourcesIndicesFileExtension, ENT_QUOTES, 'UTF-8') . '</code> for <code>Sources</code> indices file. Please contact the developer to add support for this file extension.');
            }

            // Uncompress Sources.xx if it is compressed (.gz, .bz2 or .xz)
            try {
                if ($sourcesIndicesFileExtension == 'gz') {
                    Gzip::uncompress($this->workingDir . '/' . $sourcesIndicesName);
                } else if ($sourcesIndicesFileExtension == 'xz') {
                    Xz::uncompress($this->workingDir . '/' . $sourcesIndicesName);
                } else if ($sourcesIndicesFileExtension == 'bz2') {
                    Bzip2::uncompress($this->workingDir . '/' . $sourcesIndicesName, $this->workingDir . '/Sources');
                }
            } catch (Exception $e) {
                throw new Exception('Error while uncompressing <code>' . htmlspecialchars($sourcesIndicesName, ENT_QUOTES, 'UTF-8') . '</code><br><pre class="codeblock copy">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>');
            }

            // Get all .dsc/tar.gz/tar.xz source packages location from the Sources file
            $packageName = '';
            $directory = '';
            $packageLocation = '';
            $packageMd5 = '';
            $inFilesBlock = false;
            $packages = [];
            $handle = fopen($this->workingDir . '/Sources', 'r');

            // Read all lines from Sources file
            if ($handle) {
                while (($line = fgets($handle)) !== false) {
                    // If we are inside the Files: block, parse each file entry line
                    if ($inFilesBlock) {
                        if (preg_match('/^ [a-f0-9]{32}/', $line)) {
                            $packageLine = explode(' ', $line);

                            // Second field is the md5sum of the package
                            if (!empty($packageLine[1]) and Validate::md5($packageLine[1])) {
                                $packageMd5 = trim($packageLine[1]);
                            }

                            // Fourth field is the filename of the package
                            if (!empty($packageLine[3]) and preg_match('/^.*\.(asc|bz2|dsc|gz|xz)$/i', $packageLine[3])) {
                                $packageLocation = trim($packageLine[3]);
                            }

                            if (!empty($packageLocation) and !empty($packageMd5)) {
                                $packages[] = ['location' => $packageLocation, 'md5sum' => $packageMd5];
                                $packageLocation = '';
                                $packageMd5 = '';
                            }

                            continue;
                        }

                        // Non-indented line signals end of Files: block — flush collected packages to global array
                        $inFilesBlock = false;

                        if (!empty($directory) and !empty($packages)) {
                            foreach ($packages as $package) {
                                $this->sourcesPackagesLocation[] = [
                                    'name'     => $packageName,
                                    'arch'     => 'src',
                                    'location' => $directory . '/' . $package['location'],
                                    'md5sum'   => $package['md5sum'],
                                ];
                            }
                        }

                        $packageName = '';
                        $directory = '';
                        $packages = [];
                    }

                    // Get source package name
                    if (preg_match('/^Package:\s+(.*)/im', $line)) {
                        $packageName = trim(str_replace('Package: ', '', $line));
                    }

                    // Get .dsc/tar.gz/tar.xz package directory location
                    if (preg_match('/^Directory:\s+(.*)/im', $line)) {
                        $directory = trim(str_replace('Directory: ', '', $line));
                    }

                    // Detect start of Files: block
                    if (preg_match('/^Files:$/im', $line)) {
                        $inFilesBlock = true;
                        $packages = [];
                    }
                }

                // Flush last package (in case the file ends while still in the Files: block)
                if (!empty($directory) and !empty($packages)) {
                    foreach ($packages as $package) {
                        $this->sourcesPackagesLocation[] = [
                            'name'     => $packageName,
                            'arch'     => 'src',
                            'location' => $directory . '/' . $package['location'],
                            'md5sum'   => $package['md5sum'],
                        ];
                    }
                }

                fclose($handle);
            }

            // Delete Sources file once it has been parsed
            if (file_exists($this->workingDir . '/Sources')) {
                if (!unlink($this->workingDir . '/Sources')) {
                    throw new Exception('Cannot delete <code>' . $this->workingDir . '/Sources' . '</code> file');
                }
            }
        }

        /**
         *  Quit if no source packages have been found
         *  Ignore it if DEB_ALLOW_EMPTY_REPO is set to true, which means that no package will be downloaded for this arch (https://github.com/lbr38/repomanager/issues/255)
         */
        if (DEB_ALLOW_EMPTY_REPO == 'false') {
            if (empty($this->sourcesPackagesLocation)) {
                throw new Exception('No packages found in <code>Sources</code> indices file');
            }
        }

        // Filter source packages to keep only the X latest versions if 'keep-latest' is set
        if (!empty($this->advancedParams['packages']['keep-latest'])) {
            $this->sourcesPackagesLocation = $this->keepLatestVersions($this->sourcesPackagesLocation, (int) $this->advancedParams['packages']['keep-latest']);
        }

        $this->taskLogSubStepController->completed(count($this->sourcesPackagesLocation) . ' source package' . (count($this->sourcesPackagesLocation) > 1 ? 's' : '') . ' found');
    }

    /**
     *  Check Release file GPG signature
     */
    private function checkReleaseGPGSignature() : void
    {
        // List of possible Release files to check
        $releaseFiles = [
            [
                'name' => 'InRelease',
                'signature' => ''
            ],
            [
                'name' => 'Release',
                'signature' => 'Release.gpg'
            ]
        ];

        // If signature check is disabled, then just set a valid Release file
        if ($this->checkSignature == 'false') {
            foreach ($releaseFiles as $releaseFile) {
                if (!file_exists($this->workingDir . '/' . $releaseFile['name'])) {
                    continue;
                }

                $this->validReleaseFile = $releaseFile['name'];
                break;
            }

            // If no valid Release file has been found, throw an error
            if (empty($this->validReleaseFile)) {
                throw new Exception('No valid <code>InRelease</code> or <code>Release</code> file found. Please ensure that the remote repository is correctly built.');
            }

            return;
        }

        // If signature check is enabled, then look for a valid Release file
        foreach ($releaseFiles as $releaseFile) {
            if (!file_exists($this->workingDir . '/' . $releaseFile['name'])) {
                continue;
            }

            $this->taskLogSubStepController->new('checking-' . $releaseFile['name'] . 'gpg-signature', 'CHECKING ' . strtoupper($releaseFile['name']) . ' FILE GPG SIGNATURE');

            // Check that GPG signature is valid (signed with a known key)
            try {
                if (!empty($releaseFile['signature'])) {
                    $this->checkGPGSignature($this->workingDir . '/' . $releaseFile['signature'], $this->workingDir . '/' . $releaseFile['name']);
                } else {
                    $this->checkGPGSignature($this->workingDir . '/' . $releaseFile['name']);
                }

                // If file's signature is valid, then set file as the valid Release file and quit the loop
                $this->validReleaseFile = $releaseFile['name'];

                $this->taskLogSubStepController->completed('GPG signature is valid');

                break;
            } catch (Exception $e) {
                if (DEB_INVALID_SIGNATURE == 'error') {
                    throw new Exception('GPG signature check failed: ' . $e->getMessage());
                }

                if (DEB_INVALID_SIGNATURE == 'ignore') {
                    $this->taskLogSubStepController->warning($e->getMessage());
                    continue;
                }
            }
        }

        // If no valid Release file has been found, throw an error
        if (empty($this->validReleaseFile)) {
            throw new Exception('No <code>InRelease</code> or <code>Release</code> file found with a valid GPG signature. Please check that you have imported the GPG key used to sign the repository.');
        }
    }

    /**
     *  Check GPG signature of specified file
     */
    private function checkGPGSignature(string $signedFile, string $clearFile = '') : void
    {
        // Check that signature file exists
        if (!file_exists($signedFile)) {
            throw new Exception('No ' . basename($signedFile) . ' signed file found. Are you sure that the remote repository is signed?');
        }

        // If a clear file has been specified, check that it exists
        if (!empty($clearFile) and !file_exists($clearFile)) {
            throw new Exception('No ' . basename($clearFile) . ' clear file found. Are you sure that the remote repository is signed?');
        }

        /**
         *  If a clear file exists (e.g. Release) then specify it as second argument, as suggested by gpgv:
         *    Please remember that the signature file (.sig or .asc)
         *    should be the first file given on the command line.
         *  e.g. gpgv --homedir /var/lib/repomanager/.gnupg/ Release.gpg Release
         *
         *  Keys are imported in trustedkeys.gpg, it must be specified: gpgv reads trustedkeys.kbx by default when it exists
         */
        if (!empty($clearFile)) {
            $myprocess = new Process('/usr/bin/gpgv --homedir ' . GPGHOME . ' --keyring ' . GPGHOME . '/trustedkeys.gpg ' . escapeshellarg($signedFile) . ' ' . escapeshellarg($clearFile));
        } else {
            $myprocess = new Process('/usr/bin/gpgv --homedir ' . GPGHOME . ' --keyring ' . GPGHOME . '/trustedkeys.gpg ' . escapeshellarg($signedFile));
        }

        $myprocess->execute();
        $output = $myprocess->getOutput();
        $myprocess->close();

        // If 'Can't check signature: No public key' is found in the output, then the GPG key is not imported
        if (preg_match("/Can't check signature: No public key/", $output)) {
            throw new Exception('No GPG key could verify the signature of <code>' . basename($signedFile) . '</code> file. Please check that you have imported the GPG key used to sign the repository.<br><pre class="codeblock">' . htmlspecialchars($output, ENT_QUOTES, 'UTF-8') . '</pre>');
        }

        // If 'BAD signature from' is found in the output, then the signature is invalid / broken
        if (preg_match("/BAD signature from/", $output)) {
            throw new Exception('Invalid signature of <code>' . basename($signedFile) . '</code> file: <br><pre class="codeblock">' . htmlspecialchars($output, ENT_QUOTES, 'UTF-8') . '</pre>');
        }

        // Else if the exit code is not 0, then print the error message
        if ($myprocess->getExitCode() != 0) {
            throw new Exception('Invalid signature or no GPG key could verify the signature of <code>' . basename($signedFile) . '</code> file: <br><pre class="codeblock">' . htmlspecialchars($output, ENT_QUOTES, 'UTF-8') . '</pre>');
        }
    }

    /**
     *  Download deb packages
     */
    private function downloadDebPackages($url) : void
    {
        // Define package relative dir
        $relativeDir = 'pool/' . $this->section;

        // Target directory in which packages will be downloaded
        $absoluteDir = $this->workingDir . '/' . $relativeDir;

        // Create directory in which packages will be downloaded
        if (!is_dir($absoluteDir)) {
            if (!mkdir($absoluteDir, 0770, true)) {
                throw new Exception('Cannot create directory: <code>' . $absoluteDir . '</code>');
            }
        }

        if (!empty($this->debPackagesLocation)) {
            // Print URL from which packages are downloaded
            $this->taskLogSubStepController->new('downloading-packages', 'DOWNLOADING PACKAGES', 'From ' . $url);

            // Count total packages to print progression during syncing
            $totalPackages = count($this->debPackagesLocation);
            $packageCounter = 0;

            // Download each package and check its md5
            foreach ($this->debPackagesLocation as $debPackage) {
                $debPackageLocation = $debPackage['location'];
                $debPackageUrl = $url . '/' . Convert::toUrlPath($debPackageLocation);
                $debPackageChecksum = $debPackage['checksum'];
                $debPackageName = preg_split('#/#', $debPackageLocation);
                $debPackageName = end($debPackageName);
                $packageCounter++;

                // Output package to download to log file
                $this->taskLogSubStepController->new('downloading-package-' . $packageCounter, 'DOWNLOADING PACKAGE (' . $packageCounter . '/' . $totalPackages . ')', htmlspecialchars($debPackageUrl, ENT_QUOTES, 'UTF-8'));

                // Before downloading package, check if there is enough disk space left (2GB minimum)
                if (disk_free_space(REPOS_DIR) < 2000000000) {
                    throw new Exception('Low disk space: repository storage has reached 2GB (minimum) of free space left. Task automatically stopped.');
                }

                /**
                 *  If a list of package(s) to include has been provided, check if the package is in the list
                 *  If not, skip the package
                 */
                if (!empty($this->advancedParams['packages']['include'])) {
                    $isIn = false;

                    foreach ($this->advancedParams['packages']['include'] as $packageToInclude) {
                        // Convert any '*' to '.*' for regex matching, only if preceded or followed by alphabetic character(s) and not if already '.*'
                        $packageToInclude = preg_replace('/(?<!\.)\*/', '.*', $packageToInclude);

                        if (preg_match('/^' . $packageToInclude . '/', $debPackageName)) {
                            $isIn = true;
                        }
                    }

                    // If package is not in the list of packages to include, skip it
                    if (!$isIn) {
                        $this->taskLogSubStepController->warning('Not in the list of packages to include (ignoring)');
                        continue;
                    }
                }

                /**
                 *  If a list of package(s) to exclude has been provided, check if the package is in the list
                 *  If so, skip the package
                 */
                if (!empty($this->advancedParams['packages']['exclude'])) {
                    $isIn = false;

                    foreach ($this->advancedParams['packages']['exclude'] as $packageToExclude) {
                        // Convert any '*' to '.*' for regex matching, only if preceded or followed by alphabetic character(s) and not if already '.*'
                        $packageToExclude = preg_replace('/(?<!\.)\*/', '.*', $packageToExclude);

                        if (preg_match('/^' . $packageToExclude . '/', $debPackageName)) {
                            $isIn = true;
                        }
                    }

                    // If package is in the list of packages to exclude, skip it
                    if ($isIn) {
                        $this->taskLogSubStepController->warning('In the list of packages to exclude (ignoring)');
                        continue;
                    }
                }

                /**
                 *  Check that package naming respects the Debian package naming convention
                 *  It must ends with _<arch>.deb, if not then rename it
                 *  e.g. elasticsearch deb repository has a package named 'filebeat-8.0.0-amd64.deb'. In this case arch is incorrect and should use underscore instead of dash.
                 */

                /**
                 *  If package does not have arch in its name, use the arch specified in the Packages indices file
                 *  e.g. rudesktop-server-stable-2.9.1147.deb -> rudesktop-server-stable-2.9.1147_amd64.deb
                 *  If the arch is not specified or is not valid, ignore the package
                 */
                if (!preg_match('/[-._](amd64|x64|arm64|armel|armhf|i386|mips|mips64el|mipsel|ppc64el|s390x|all)\.deb$/', $debPackageName)) {
                    if (!preg_match('/^(amd64|arm64|armel|armhf|i386|mips|mips64el|mipsel|ppc64el|s390x|all)$/', $debPackage['arch'])) {
                        $this->taskLogSubStepController->warning('Package does not have a valid arch in its name or in the Packages indices file (ignoring)');
                        continue;
                    }

                    $debPackageName = preg_replace('/\.deb$/', '_' . $debPackage['arch'] . '.deb', $debPackageName);
                }

                /**
                 *  Rename package if arch is not correctly specified in its name
                 *  e.g. filebeat-8.0.0-amd64.deb -> filebeat-8.0.0_amd64.deb
                 *  e.g. filebeat-8.0.0.amd64.deb -> filebeat-8.0.0_amd64.deb
                 */
                $debPackageName = preg_replace('/[-.]amd64.deb$/', '_amd64.deb', $debPackageName);
                $debPackageName = preg_replace('/[-.]x64.deb$/', '_amd64.deb', $debPackageName); // Some repositories use x64 instead of amd64 (e.g. opensearch)
                $debPackageName = preg_replace('/[-.]arm64.deb$/', '_arm64.deb', $debPackageName);
                $debPackageName = preg_replace('/[-.]armel.deb$/', '_armel.deb', $debPackageName);
                $debPackageName = preg_replace('/[-.]armhf.deb$/', '_armhf.deb', $debPackageName);
                $debPackageName = preg_replace('/[-.]i386.deb$/', '_i386.deb', $debPackageName);
                $debPackageName = preg_replace('/[-.]mips.deb$/', '_mips.deb', $debPackageName);
                $debPackageName = preg_replace('/[-.]mips64el.deb$/', '_mips64el.deb', $debPackageName);
                $debPackageName = preg_replace('/[-.]mipsel.deb$/', '_mipsel.deb', $debPackageName);
                $debPackageName = preg_replace('/[-.]ppc64el.deb$/', '_ppc64el.deb', $debPackageName);
                $debPackageName = preg_replace('/[-.]s390x.deb$/', '_s390x.deb', $debPackageName);
                $debPackageName = preg_replace('/[-.]all.deb$/', '_all.deb', $debPackageName);

                /**
                 *  Check if file does not already exists before downloading it (e.g. copied from a previously snapshot)
                 *  Or if resuming from a previous run (.completed file exists)
                 */
                if (file_exists($absoluteDir . '/' . $debPackageName)) {
                    // Check that .completed file exists, if so, skip the package
                    // if (file_exists($absoluteDir . '/' . $debPackageName . '.completed')) {
                    //     $this->taskLogSubStepController->completed('Already exists (resuming from previous run)');
                    //     continue;
                    // }

                    // Otherwise check that checksum matches, if so, skip the package
                    if ($this->checksum($absoluteDir . '/' . $debPackageName, $debPackageChecksum)) {
                        $this->taskLogSubStepController->completed('Already exists (ignoring)');
                        continue;
                    }
                }

                // Check if package already exists in the previous snapshot
                if (isset($this->previousSnapshotDirPath)) {
                    if (file_exists($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $debPackageName)) {
                        if (!file_exists($absoluteDir . '/' . $debPackageName)) {
                            // If deduplication is enabled, create a hard link to the package
                            if (REPO_DEDUPLICATION) {
                                if (!link($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $debPackageName, $absoluteDir . '/' . $debPackageName)) {
                                    throw new Exception('Cannot create hard link to package: ' . htmlspecialchars($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $debPackageName, ENT_QUOTES, 'UTF-8'));
                                }

                                $this->taskLogSubStepController->completed('Linked to previous snapshot');
                            // If deduplication is not enabled, copy the package from the previous snapshot
                            } else {
                                if (!copy($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $debPackageName, $absoluteDir . '/' . $debPackageName)) {
                                    throw new Exception('Cannot copy package from previous snapshot: ' . htmlspecialchars($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $debPackageName, ENT_QUOTES, 'UTF-8'));
                                }

                                $this->taskLogSubStepController->completed('Copied from previous snapshot');
                            }
                        }

                        // Create a .completed file to indicate that the package has been downloaded
                        $this->createCompletedFile($absoluteDir . '/' . $debPackageName);

                        continue;
                    }
                }

                // Download
                if (!$this->download($debPackageUrl, $absoluteDir . '/' . $debPackageName, MIRRORING_PACKAGE_DOWNLOAD_RETRIES)) {
                    throw new Exception('Error while downloading package');
                }

                // Check that downloaded deb package's sha256 matches the sha256 specified by the Packages file
                if (!$this->checksum($absoluteDir . '/' . $debPackageName, $debPackageChecksum)) {
                    $message = 'Checksum of the downloaded package does not match the checksum indicated by the source repository metadata';

                    // If the MIRRORING_PACKAGE_CHECKSUM_FAILURE setting is set to 'error', then throw an exception
                    if (MIRRORING_PACKAGE_CHECKSUM_FAILURE == 'error') {
                        throw new Exception($message);
                    }

                    // If the MIRRORING_PACKAGE_CHECKSUM_FAILURE setting is set to 'ignore', then we ignore the package (delete it) and continue
                    if (MIRRORING_PACKAGE_CHECKSUM_FAILURE == 'ignore') {
                        $this->taskLogSubStepController->warning($message . ', ignoring package (deleting it) and continuing');

                        // Delete the package
                        if (file_exists($absoluteDir . '/' . $debPackageName)) {
                            unlink($absoluteDir . '/' . $debPackageName);
                        }

                        continue;
                    }

                    // If the MIRRORING_PACKAGE_CHECKSUM_FAILURE setting is set to 'keep', then we keep the package anyway and continue
                    if (MIRRORING_PACKAGE_CHECKSUM_FAILURE == 'keep') {
                        $this->taskLogSubStepController->warning($message . ', keeping package anyway');
                        continue;
                    }

                    unset($message);
                }

                // Print OK if package has been downloaded and verified successfully
                $this->taskLogSubStepController->completed();
            }

            // Set the main substep as completed
            $this->taskLogSubStepController->completed('', 'downloading-packages');
        }

        unset($totalPackages, $packageCounter);

        // Clear memory
        $this->debPackagesLocation = [];
    }

    /**
     *  Download deb source packages
     */
    private function downloadDebSourcesPackages($url) : void
    {
        // Ignore this function if no 'src' arch has been specified
        if (!in_array('src', $this->arch)) {
            return;
        }

        // Define package relative dir
        $relativeDir = 'pool/' . $this->section;

        // Target directory in which packages will be downloaded
        $absoluteDir = $this->workingDir . '/' . $relativeDir;

        // Create directory in which packages will be downloaded
        if (!is_dir($absoluteDir)) {
            if (!mkdir($absoluteDir, 0770, true)) {
                throw new Exception('Cannot create directory: <code>' . $absoluteDir . '</code>');
            }
        }

        if (!empty($this->sourcesPackagesLocation)) {
            // Print URL from which source packages are downloaded
            $this->taskLogSubStepController->new('downloading-sources-packages', 'DOWNLOADING SOURCES PACKAGES', 'From ' . $url);

            // Count total packages to print progression during syncing
            $totalPackages = count($this->sourcesPackagesLocation);
            $packageCounter = 0;

            // Download each source package and check its md5
            foreach ($this->sourcesPackagesLocation as $sourcePackage) {
                $sourcePackageLocation = $sourcePackage['location'];
                $sourcePackageUrl = $url . '/' . Convert::toUrlPath($sourcePackageLocation);
                $sourcePackageMd5 = $sourcePackage['md5sum'];
                $sourcePackageName = preg_split('#/#', $sourcePackageLocation);
                $sourcePackageName = end($sourcePackageName);
                $packageCounter++;

                // Output source package to download to log file
                $this->taskLogSubStepController->new('downloading-source-package-' . $packageCounter, 'DOWNLOADING SOURCE PACKAGE (' . $packageCounter . '/' . $totalPackages . ')', htmlspecialchars($sourcePackageLocation, ENT_QUOTES, 'UTF-8'));

                /**
                 *  Check if file does not already exists in the working dir before downloading it (e.g. when a package has multiple possible archs, it can have
                 *  been downloaded or linked already from another arch)
                 *  Or if resuming from a previous run (.completed file exists)
                 */
                if (file_exists($absoluteDir . '/' . $sourcePackageName)) {
                    // Check that .completed file exists, if so, skip the package
                    if (file_exists($absoluteDir . '/' . $sourcePackageName . '.completed')) {
                        $this->taskLogSubStepController->completed('Already exists (resuming from previous run)');
                        continue;
                    }
                }

                // Before downloading package, check if there is enough disk space left (2GB minimum)
                if (disk_free_space(REPOS_DIR) < 2000000000) {
                    throw new Exception('Low disk space: repository storage has reached 2GB (minimum) of free space left. Task automatically stopped.');
                }

                // Check if package already exists in the previous snapshot
                if (isset($this->previousSnapshotDirPath)) {
                    if (file_exists($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $sourcePackageName)) {
                        if (!file_exists($absoluteDir . '/' . $sourcePackageName)) {
                            // If deduplication is enabled, create a hard link to the package
                            if (REPO_DEDUPLICATION) {
                                if (!link($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $sourcePackageName, $absoluteDir . '/' . $sourcePackageName)) {
                                    throw new Exception('Cannot create hard link to source package: ' . htmlspecialchars($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $sourcePackageName, ENT_QUOTES, 'UTF-8'));
                                }

                                $this->taskLogSubStepController->completed('Linked to previous snapshot');
                            // If deduplication is not enabled, copy the package from the previous snapshot
                            } else {
                                if (!copy($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $sourcePackageName, $absoluteDir . '/' . $sourcePackageName)) {
                                    throw new Exception('Cannot copy source package from previous snapshot: ' . htmlspecialchars($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $sourcePackageName, ENT_QUOTES, 'UTF-8'));
                                }

                                $this->taskLogSubStepController->completed('Copied from previous snapshot');
                            }
                        }

                        // Create a .completed file to indicate that the package has been downloaded
                        $this->createCompletedFile($absoluteDir . '/' . $sourcePackageName);

                        continue;
                    }
                }

                // Download
                if (!$this->download($sourcePackageUrl, $absoluteDir . '/' . $sourcePackageName, MIRRORING_PACKAGE_DOWNLOAD_RETRIES)) {
                    throw new Exception('Error while downloading source package');
                }

                // Check that downloaded source package's sha256 matches the sha256 specified by the Sources file
                if (!$this->checksum($absoluteDir . '/' . $sourcePackageName, $sourcePackageMd5)) {
                    $message = 'Checksum of the downloaded package does not match the checksum indicated by the source repository metadata';

                    // If the MIRRORING_PACKAGE_CHECKSUM_FAILURE setting is set to 'error', then throw an exception
                    if (MIRRORING_PACKAGE_CHECKSUM_FAILURE == 'error') {
                        throw new Exception($message);
                    }

                    // If the MIRRORING_PACKAGE_CHECKSUM_FAILURE setting is set to 'ignore', then we ignore the package (delete it) and continue
                    if (MIRRORING_PACKAGE_CHECKSUM_FAILURE == 'ignore') {
                        $this->taskLogSubStepController->warning($message . ', ignoring package (deleting it) and continuing');

                        // Delete the package
                        if (file_exists($absoluteDir . '/' . $sourcePackageName)) {
                            unlink($absoluteDir . '/' . $sourcePackageName);
                        }

                        continue;
                    }

                    // If the MIRRORING_PACKAGE_CHECKSUM_FAILURE setting is set to 'keep', then we keep the package anyway and continue
                    if (MIRRORING_PACKAGE_CHECKSUM_FAILURE == 'keep') {
                        $this->taskLogSubStepController->warning($message . ', keeping package anyway');
                        continue;
                    }

                    unset($message);
                }

                // Print OK if source package has been downloaded and verified successfully
                $this->taskLogSubStepController->completed();
            }

            // Set the main substep as completed
            $this->taskLogSubStepController->completed('', 'downloading-sources-packages');
        }

        unset($totalPackages, $packageCounter);

        // Clear memory
        $this->sourcesPackagesLocation = [];
    }

    /**
     *  Download translation packages
     */
    // private function downloadTranslation()
    // {
    //     if (empty($this->translationsLocation)) {
    //         return;
    //     }

    //     /**
    //      *  Create directory in which packages will be downloaded
    //      */
    //     mkdir($this->workingDir . '/translations', 0770, true);

    //     /**
    //      *  Download each package and check its md5
    //      */
    //     foreach ($this->translationsLocation as $translation) {
    //         $translationLocation = $translation['location'];
    //         $translationMd5 = $translation['md5sum'];
    //         $translationName = preg_split('#/#', $translationLocation);
    //         $translationName = end($translationName);
    //         $translationUrl = $url . '/' . $translationLocation;

    //         /**
    //          *  Output package to download to log file
    //          */
    //         $this->taskLogSubStepController->new('downloading-translation', 'DOWNLOADING TRANSLATION', $translationUrl);

    //         /**
    //          *  Download
    //          */
    //         if (!$this->download($translationUrl, $this->workingDir . '/translations/' . $translationName)) {
    //             throw new Exception('Error while downloading translation');
    //         }

    //         /**
    //          *  Check that downloaded deb package's md5 matches the md5sum specified by the Release file
    //          */
    //         if (md5_file($this->workingDir . '/translations/' . $translationName) != $translationMd5) {
    //             throw new Exception('Checksum of the file does not match ' . $translationMd5);
    //         }

    //         /**
    //          *  Print OK if package has been downloaded and verified successfully
    //          */
    //         $this->taskLogSubStepController->completed();
    //     }

    //     unset($this->translationsLocation);
    // }

    /**
     *  Mirror a deb repository
     */
    public function mirror() : void
    {
        $this->initialize();

        // Default URL is the base URL
        $url = $this->url;

        // Replace $dist with the specified distribution in the URL (if any)
        $url = str_replace('$dist', $this->dist, $url);

        // Replace $component with the specified section in the URL (if any)
        $url = str_replace('$component', $this->section, $url);

        // The URL to download metadata is the previous formatted base URL
        $metadataUrl = $url;

        // By default, the metadata URL is the base URL followed by /dists/<distribution>, unless it is a non-compliant source (then do not append)
        if ($this->nonCompliantSource != 'true') {
            $metadataUrl = $url . '/dists/' . $this->dist;
        }

        // Try to download distant Release / InRelease file
        $this->downloadReleaseFile($metadataUrl);

        // Check Release GPG signature if enabled
        $this->checkReleaseGPGSignature();

        // Parse Release file to find Packages source files location
        $this->parseReleaseFile($metadataUrl);

        // Parse Packages indices file to find packages location
        $this->parsePackagesIndiceFile($metadataUrl);

        // Parse Sources indices file to find source packages location
        $this->parseSourcesIndiceFile($metadataUrl);

        // Download deb packages
        $this->downloadDebPackages($url);

        // Download source packages
        $this->downloadDebSourcesPackages($url);

        // Download translations
        // $this->downloadTranslation();

        // Clean remaining files
        $this->clean();
    }
}
