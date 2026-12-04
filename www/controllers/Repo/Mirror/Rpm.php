<?php

namespace Controllers\Repo\Mirror;

use Exception;
use SimpleXMLElement;
use XMLReader;
use Controllers\Gpg;
use Controllers\Process;
use Controllers\Utils\Compress\Bzip2;
use Controllers\Utils\Compress\Gzip;
use Controllers\Utils\Compress\Xz;
use Controllers\Utils\Compress\Zstd;

class Rpm extends \Controllers\Repo\Mirror\Mirror
{
    private $archUrls = [];
    // Log substeps are keyed by identifier, so each URL needs its own suffix to avoid overwriting
    private $urlIndex = 0;
    // Per-arch metadata files are not merged: the first URL providing each type wins
    private $metadataRetrievedFrom = [];
    private $updateInfoLocation;
    private $updateInfoChecksum;
    private $modulesLocation;
    private $modulesChecksum;
    private $compsLocation;
    private $compsChecksum;

    /**
     *  Download repomd.xml file
     */
    private function downloadRepomd(string $url) : void
    {
        $this->taskLogSubStepController->new('getting-repomd-' . $this->urlIndex, 'GETTING REPOMD.XML', 'From ' . $url . '/repodata/repomd.xml');

        if (!$this->download($url . '/repodata/repomd.xml', $this->workingDir . '/repomd.xml')) {
            throw new Exception('Could not download <code>repomd.xml</code>');
        }

        $this->taskLogSubStepController->completed();
    }

    /**
     *  Download primary.xml packages list file
     */
    private function downloadPrimary(string $url) : void
    {
        $this->taskLogSubStepController->new('getting-primary-' . $this->urlIndex, 'GETTING PRIMARY.XML.GZ', 'From ' . htmlspecialchars($url . '/' . $this->primaryLocation));

        if (!$this->download($url . '/' . $this->primaryLocation, $this->workingDir . '/primary.xml.gz')) {
            throw new Exception('Could not download <code>primary.xml.gz</code>');
        }

        // Check that downloaded file checksum is the same as the provided checksum from repomd.xml
        if (!$this->checksum($this->workingDir . '/primary.xml.gz', $this->primaryChecksum)) {
            throw new Exception('<code>primary.xml.gz</code> checksum does not match provided checksum');
        }

        $this->taskLogSubStepController->completed();
    }

    /**
     *  Download comps.xml file
     */
    private function downloadComps(string $url) : void
    {
        // Quit if there is no comps.xml file to download
        if (empty($this->compsLocation) or empty($this->compsChecksum)) {
            return;
        }

        $this->taskLogSubStepController->new('getting-comps-' . $this->urlIndex, 'GETTING COMPS.XML', 'From ' . htmlspecialchars($url . '/' . $this->compsLocation));

        // If sync of comps.xml is disabled, skip it
        if ($this->advancedParams['metadata-sync']['comps'] == 'false') {
            $this->taskLogSubStepController->completed('Skipping (sync disabled)');
            return;
        }

        if (isset($this->metadataRetrievedFrom['comps'])) {
            $this->taskLogSubStepController->completed('Skipping (already retrieved from ' . $this->metadataRetrievedFrom['comps'] . ')');
            return;
        }

        // Download with a temporary compressed name if the remote file is compressed, to avoid it being compressed twice later
        $compsExtension = pathinfo($this->compsLocation, PATHINFO_EXTENSION);

        // The location comes from the remote repomd.xml file, the extension must only contain letters and numbers
        if (!preg_match('/^[a-zA-Z0-9]+$/', $compsExtension)) {
            throw new Exception('Invalid comps.xml file extension: ' . htmlspecialchars($compsExtension));
        }
        $compsTargetName = 'comps.xml' . ($compsExtension != 'xml' ? '.' . $compsExtension : '');

        if (!$this->download($url . '/' . $this->compsLocation, $this->workingDir . '/' . $compsTargetName)) {
            throw new Exception('Could not download <code>' . $compsTargetName . '</code>');
        }

        // Check that downloaded file checksum is the same as the provided checksum from repomd.xml
        if (!$this->checksum($this->workingDir . '/' . $compsTargetName, $this->compsChecksum)) {
            throw new Exception('<code>' . $compsTargetName . '</code> checksum does not match provided checksum');
        }

        // Uncompress the file to a plain comps.xml based on its actual mime type
        $mime = mime_content_type($this->workingDir . '/' . $compsTargetName);

        try {
            // If mime type is not xml or plain text, we need to uncompress it based on its actual type
            if (!in_array($mime, ['text/xml', 'application/xml', 'text/plain'], true)) {
                if ($mime == 'application/gzip') {
                    // If the file does not end with .gz, rename it to comps.xml.gz before uncompressing
                    if ($compsTargetName != 'comps.xml.gz') {
                        if (!rename($this->workingDir . '/' . $compsTargetName, $this->workingDir . '/comps.xml.gz')) {
                            throw new Exception('Could not rename <code>' . $compsTargetName . '</code> to <code>comps.xml.gz</code>');
                        }
                        $compsTargetName = 'comps.xml.gz';
                    }
                    Gzip::uncompress($this->workingDir . '/comps.xml.gz');
                } elseif ($mime == 'application/x-bzip2') {
                    Bzip2::uncompress($this->workingDir . '/' . $compsTargetName, $this->workingDir . '/comps.xml');
                } elseif ($mime == 'application/x-xz') {
                    Xz::uncompress($this->workingDir . '/' . $compsTargetName, $this->workingDir . '/comps.xml');
                } elseif ($mime == 'application/zstd') {
                    // If the file does not end with .zst, rename it to comps.xml.zst before uncompressing
                    if ($compsTargetName != 'comps.xml.zst') {
                        if (!rename($this->workingDir . '/' . $compsTargetName, $this->workingDir . '/comps.xml.zst')) {
                            throw new Exception('Could not rename <code>' . $compsTargetName . '</code> to <code>comps.xml.zst</code>');
                        }
                        $compsTargetName = 'comps.xml.zst';
                    }
                    Zstd::uncompress($this->workingDir . '/comps.xml.zst');
                } else {
                    throw new Exception('Unsupported compression type for <code>' . $compsTargetName . '</code>');
                }
            }
        } catch (Exception $e) {
            throw new Exception('Error while uncompressing <code>' . $compsTargetName . '</code><br><pre class="codeblock">' . htmlspecialchars($e->getMessage()) . '</pre>');
        }

        // Delete the original compressed file
        if ($compsTargetName != 'comps.xml' and file_exists($this->workingDir . '/' . $compsTargetName)) {
            if (!unlink($this->workingDir . '/' . $compsTargetName)) {
                throw new Exception('Could not delete <code>' . $this->workingDir . '/' . $compsTargetName . '</code>');
            }
        }

        $this->metadataRetrievedFrom['comps'] = $url;

        $this->taskLogSubStepController->completed();
    }

    /**
     *  Download modules.yaml file
     */
    private function downloadModules(string $url) : void
    {
        // Quit if there is no modules.yaml file to download
        if (empty($this->modulesLocation) or empty($this->modulesChecksum)) {
            return;
        }

        $this->taskLogSubStepController->new('getting-modules-' . $this->urlIndex, 'GETTING MODULES', 'From ' . htmlspecialchars($url . '/' . $this->modulesLocation));

        // If sync of modules.yaml is disabled, skip it
        if ($this->advancedParams['metadata-sync']['modules'] == 'false') {
            $this->taskLogSubStepController->completed('Skipping (sync disabled)');
            return;
        }

        if (isset($this->metadataRetrievedFrom['modules'])) {
            $this->taskLogSubStepController->completed('Skipping (already retrieved from ' . $this->metadataRetrievedFrom['modules'] . ')');
            return;
        }

        // Get modules file extension
        $modulesFileExtension = pathinfo($this->modulesLocation, PATHINFO_EXTENSION);

        // Quit if the file extension is not supported (.gz, .bz2 or .xz)
        if (!in_array($modulesFileExtension, ['gz', 'bz2', 'xz', 'zst', 'yaml'])) {
            throw new Exception('Unsupported file extension <code>' . htmlspecialchars($modulesFileExtension) . '</code> for <code>modules</code> file. Please contact the developer to add support for this file extension.');
        }

        /**
         *  Download the modules file with a temporary compressed name, then uncompress it to a plain modules.yaml file
         */
        $modulesFileTargetName = 'modules.yaml' . ($modulesFileExtension != 'yaml' ? '.' . $modulesFileExtension : '');

        // Download modules file
        if (!$this->download($url . '/' . $this->modulesLocation, $this->workingDir . '/' . $modulesFileTargetName)) {
            throw new Exception('Could not download <code>' . $modulesFileTargetName . '</code> file');
        }

        // Check that downloaded file checksum is the same as the provided checksum from repomd.xml
        if (!$this->checksum($this->workingDir . '/' . $modulesFileTargetName, $this->modulesChecksum)) {
            throw new Exception('<code>' . $modulesFileTargetName . '</code> checksum does not match provided checksum');
        }

        // Uncompress the modules file to a plain modules.yaml based on its actual mime type
        $mime = mime_content_type($this->workingDir . '/' . $modulesFileTargetName);

        try {
            if ($mime == 'application/gzip') {
                Gzip::uncompress($this->workingDir . '/' . $modulesFileTargetName);
            } elseif ($mime == 'application/x-bzip2') {
                Bzip2::uncompress($this->workingDir . '/' . $modulesFileTargetName, $this->workingDir . '/modules.yaml');
            } elseif ($mime == 'application/x-xz') {
                Xz::uncompress($this->workingDir . '/' . $modulesFileTargetName, $this->workingDir . '/modules.yaml');
            } elseif ($mime == 'application/zstd') {
                Zstd::uncompress($this->workingDir . '/' . $modulesFileTargetName);
            } elseif ($mime == 'text/plain') {
                // Already a plain yaml file, nothing to do
            } else {
                throw new Exception('MIME type not supported: ' . $mime . '. Please contact the developer to add support for this MIME type.');
            }
        } catch (Exception $e) {
            throw new Exception('Error while uncompressing <code>' . $modulesFileTargetName . '</code><br><pre class="codeblock">' . htmlspecialchars($e->getMessage()) . '</pre>');
        }

        // Delete original compressed file if it was not already a plain yaml file
        if ($mime != 'text/plain' and file_exists($this->workingDir . '/' . $modulesFileTargetName)) {
            if (!unlink($this->workingDir . '/' . $modulesFileTargetName)) {
                throw new Exception('Could not delete <code>' . $this->workingDir . '/' . $modulesFileTargetName . '</code>');
            }
        }

        $this->metadataRetrievedFrom['modules'] = $url;

        $this->taskLogSubStepController->completed();
    }

    /**
     *  Download updateinfo.xml.gz file
     */
    private function downloadUpdateInfo(string $url) : void
    {
        // Quit if there is no updateinfo.xml.gz file to download
        if (empty($this->updateInfoLocation) or empty($this->updateInfoChecksum)) {
            return;
        }

        $this->taskLogSubStepController->new('getting-updateinfo-' . $this->urlIndex, 'GETTING UPDATEINFO.XML.GZ', 'From ' . htmlspecialchars($url . '/' . $this->updateInfoLocation));

        // If sync of updateinfo.xml.gz is disabled, skip it
        if ($this->advancedParams['metadata-sync']['updateinfo'] == 'false') {
            $this->taskLogSubStepController->completed('Skipping (sync disabled)');
            return;
        }

        if (isset($this->metadataRetrievedFrom['updateinfo'])) {
            $this->taskLogSubStepController->completed('Skipping (already retrieved from ' . $this->metadataRetrievedFrom['updateinfo'] . ')');
            return;
        }

        // Get updateinfo file extension
        $updateInfoFileExtension = pathinfo($this->updateInfoLocation, PATHINFO_EXTENSION);

        // Quit if the file extension is not supported (.gz, .bz2, .xz, .xml or .zst)
        if (!in_array($updateInfoFileExtension, ['gz', 'bz2', 'xz', 'xml', 'zst'])) {
            throw new Exception('Unsupported file extension <code>' . htmlspecialchars($updateInfoFileExtension) . '</code> for <code>updateinfo</code> file. Please contact the developer to add support for this file extension.');
        }

        /**
         *  Keep the file in its original (compressed) state, but give it a fixed target name so it can be
         *  found and added to the metadata by modifyrepo_c later. No need to uncompress it.
         */
        $updateInfoFileTargetName = 'updateinfo.xml' . ($updateInfoFileExtension != 'xml' ? '.' . $updateInfoFileExtension : '');

        // Download updateinfo file
        if (!$this->download($url . '/' . $this->updateInfoLocation, $this->workingDir . '/' . $updateInfoFileTargetName)) {
            throw new Exception('Could not download <code>' . $updateInfoFileTargetName . '</code>');
        }

        // Check that downloaded file checksum is the same as the provided checksum from repomd.xml
        if (!$this->checksum($this->workingDir . '/' . $updateInfoFileTargetName, $this->updateInfoChecksum)) {
            throw new Exception('<code>' . $updateInfoFileTargetName . '</code> checksum does not match provided checksum');
        }

        $this->metadataRetrievedFrom['updateinfo'] = $url;

        $this->taskLogSubStepController->completed();
    }

    /**
     *  Parsing repomd.xml to get database location
     */
    private function parseRepoMd() : void
    {
        $this->taskLogSubStepController->new('parsing-repomd-' . $this->urlIndex, 'PARSING REPOMD.XML');

        // Values found for the previous URL must not leak into this one
        $this->primaryLocation = $this->primaryChecksum = null;
        $this->compsLocation = $this->compsChecksum = null;
        $this->modulesLocation = $this->modulesChecksum = null;
        $this->updateInfoLocation = $this->updateInfoChecksum = null;

        if (!file_exists($this->workingDir . '/repomd.xml')) {
            throw new Exception('Could not parse <code>' . $this->workingDir . '/repomd.xml</code>: File not found');
        }

        // Convert repomd.xml XML content to JSON to PHP array for a simpler parsing
        try {
            $xml = new SimpleXMLElement(file_get_contents($this->workingDir . '/repomd.xml'), LIBXML_PARSEHUGE);
            $jsonArray = json_decode(json_encode($xml), true);
            unset($xml);
        } catch (Exception $e) {
            throw new Exception('Could not parse ' . $this->workingDir . '/repomd.xml: ' . $e->getMessage());
        }

        gc_collect_cycles();

        foreach ($jsonArray['data'] as $data) {
            if (isset($data['@attributes'])) {
                /**
                 *  Find an array with attribute 'type' equals to 'primary'
                 *  This array will contains location to the primary package list xml file
                 *  e.g
                 *
                 * Array
                 * (
                 *     [revision] => 1661873831
                 *     [data] => Array
                 *         (
                 *              [1] => Array
                 *                 (
                 *                     [@attributes] => Array
                 *                         (
                 *                             [type] => primary
                 *                         )
                 *                     [checksum] => 247192a75689c2205dafa6665b4dbf114fc641858dcb446c644aa934858108b2
                 *                     [open-checksum] => 5f114045145909f9243d6687e8267c3cabfd3866b7f48a4a0da3d450895a56a5
                 *                     [location] => Array
                 *                         (
                 *                             [@attributes] => Array
                 *                                 (
                 *                                     [href] => repodata/247192a75689c2205dafa6665b4dbf114fc641858dcb446c644aa934858108b2-primary.xml.gz
                 *                                 )
                 *                          )
                 *                     [timestamp] => 1661873832
                 *                     [size] => 31711
                 *                     [open-size] => 493575
                 *                 )
                 *
                 */
                if ($data['@attributes']['type'] == 'primary') {
                    $this->primaryLocation = $data['location']['@attributes']['href'];
                    $this->primaryChecksum = $data['checksum'];

                    // If $data['checksum'] is an array with multiple checksums found (sha, sha256, sha512), then just keep the first of them.
                    if (is_array($data['checksum'])) {
                        $this->primaryChecksum = $data['checksum'][0];
                    // Else if $data['checksum'] is a string
                    } else {
                        $this->primaryChecksum = $data['checksum'];
                    }
                }

                /**
                 *  Retrieve comps.xml location
                 *  Find an attribute 'type' equals to 'group', if exists
                 */
                if ($data['@attributes']['type'] == 'group') {
                    $this->compsLocation = $data['location']['@attributes']['href'];
                    $this->compsChecksum = $data['checksum'];

                    // If $data['checksum'] is an array with multiple checksums found (sha, sha256, sha512), then just keep the first of them.
                    if (is_array($data['checksum'])) {
                        $this->compsChecksum = $data['checksum'][0];
                    // Else if $data['checksum'] is a string
                    } else {
                        $this->compsChecksum = $data['checksum'];
                    }
                }

                /**
                 *  Retrieve modules.yaml location
                 *  Find an attribute 'type' equals to 'modules', if exists
                 */
                if ($data['@attributes']['type'] == 'modules') {
                    $this->modulesLocation = $data['location']['@attributes']['href'];
                    $this->modulesChecksum = $data['checksum'];

                    // If $data['checksum'] is an array with multiple checksums found (sha, sha256, sha512), then just keep the first of them.
                    if (is_array($data['checksum'])) {
                        $this->modulesChecksum = $data['checksum'][0];
                    // Else if $data['checksum'] is a string
                    } else {
                        $this->modulesChecksum = $data['checksum'];
                    }
                }

                /**
                 *  Retrieve updateinfo.xml.gz location
                 *  Find an attribute 'type' equals to 'updateinfo', if exists
                 */
                if ($data['@attributes']['type'] == 'updateinfo') {
                    $this->updateInfoLocation = $data['location']['@attributes']['href'];
                    $this->updateInfoChecksum = $data['checksum'];

                    // If $data['checksum'] is an array with multiple checksums found (sha, sha256, sha512), then just keep the first of them.
                    if (is_array($data['checksum'])) {
                        $this->updateInfoChecksum = $data['checksum'][0];
                    // Else if $data['checksum'] is a string
                    } else {
                        $this->updateInfoChecksum = $data['checksum'];
                    }
                }
            }
        }

        // If location and checksum could not be found, throw an error
        if (empty($this->primaryLocation) or empty($this->primaryChecksum)) {
            throw new Exception('Could not find location of the package list file');
        }

        $this->taskLogSubStepController->completed();

        unset($jsonArray, $data);
    }

    /**
     *  Parse primary packages list file to find .rpm packages location and their checksum
     */
    private function parsePrimaryPackagesList(string $primaryFile, string $url) : void
    {
        $this->rpmPackagesLocation = [];

        $this->taskLogSubStepController->new('parsing-primary-' . $this->urlIndex, 'PARSING PACKAGES LIST', 'From ' . $primaryFile);

        /**
         *  Get primary.xml.gz mime type
         *  Sometimes it can be bzip2 instead of gzip even if the file extension is .gz (e.g. some Remi repos)
         */
        $mime = mime_content_type($primaryFile);

        // Uncompress primary.xml.gz
        try {
            /**
             *  Case mime type is application/x-bzip2 (.bz2 file)
             *  Uncompress to 'primary.xml'
             */
            if ($mime == 'application/x-bzip2') {
                Bzip2::uncompress($primaryFile, $this->workingDir . '/primary.xml');
            // Case mime type is application/x-xz (.xz file)
            } elseif ($mime == 'application/x-xz') {
                Xz::uncompress($primaryFile, $this->workingDir . '/primary.xml');
            // Case mime type is application/gzip (.gz file)
            } elseif ($mime == 'application/gzip') {
                Gzip::uncompress($primaryFile);
            // Case mime type is application/zstd (.zst file)
            } elseif ($mime == 'application/zstd') {
                Zstd::uncompress($primaryFile);
            // Case it's another mime type, throw an error
            } else {
                throw new Exception('MIME type not supported: ' . $mime . '. Please contact the developer to add support for this MIME type.');
            }
        } catch (Exception $e) {
            throw new Exception('Error while uncompressing <code>'. basename($primaryFile) . '</code><br><pre class="codeblock">' . htmlspecialchars($e->getMessage()) . '</pre>');
        }

        // primary.xml.gz has been uncompressed to primary.xml
        $primaryFile = $this->workingDir . '/primary.xml';

        // Check that primary.xml file exists
        if (!file_exists($primaryFile)) {
            throw new Exception('Could not parse ' . $primaryFile . ': File not found after uncompressing <code>primary.xml.gz</code>');
        }

        // Parse primary.xml file with XMLReader for lower memory consumption
        $reader = new XMLReader();

        if (!$reader->open($primaryFile, null, LIBXML_PARSEHUGE)) {
            throw new Exception('Could not open ' . $primaryFile . ' with XMLReader');
        }

        while ($reader->read()) {
            // When a <package> element is found
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'package') {
                $name = null;
                $arch = null;
                $location = null;
                $checksum = null;

                // Read until the end of the <package> element
                $depth = $reader->depth;
                while ($reader->read()) {
                    if ($reader->nodeType === XMLReader::END_ELEMENT && $reader->localName === 'package' && $reader->depth === $depth) {
                        break;
                    }

                    if ($reader->nodeType === XMLReader::ELEMENT) {
                        switch ($reader->localName) {
                            case 'name':
                                $name = $reader->readString();
                                break;

                            case 'arch':
                                $arch = $reader->readString();
                                break;

                            case 'location':
                                $location = $reader->getAttribute('href');
                                break;

                            case 'checksum':
                                $checksum = $reader->readString();
                                break;
                        }
                    }
                }

                // If package arch is not part of the archs selected by the user then skip it
                if (!in_array($arch, $this->arch)) {
                    continue;
                }

                // If package location was not found, throw an error
                if (!isset($location)) {
                    throw new Exception('Missing location (href) for package in primary.xml file');
                }

                // If package checksum was not found, throw an error
                if (!isset($checksum)) {
                    throw new Exception('Could not find checksum value for package ' . htmlspecialchars($location) . ' in primary.xml file');
                }

                // If package path, arch and checksum have been parsed, add them to the global rpm packages list array
                $this->rpmPackagesLocation[] = [
                    'name'     => $name,
                    'location' => $location,
                    'arch'     => $arch,
                    'checksum' => $checksum,
                ];
            }
        }

        $reader->close();

        // Other arch URLs may still provide packages, so only warn here
        if (empty($this->rpmPackagesLocation)) {
            $this->taskLogSubStepController->warning('No package found matching the selected architecture(s) (' . implode(', ', $this->arch) . ') on ' . $url);
            return;
        }

        // Filter packages to keep only the X latest versions if 'keep-latest' is set
        if (!empty($this->advancedParams['packages']['keep-latest'])) {
            $this->rpmPackagesLocation = $this->keepLatestVersions($this->rpmPackagesLocation, (int) $this->advancedParams['packages']['keep-latest']);
        }

        $this->taskLogSubStepController->completed(count($this->rpmPackagesLocation) . ' package' . (count($this->rpmPackagesLocation) > 1 ? 's' : '') . ' found');
    }

    /**
     *  Download rpm packages
     */
    private function downloadRpmPackages(string $url) : void
    {
        $this->taskLogSubStepController->new('downloading-packages-' . $this->urlIndex, 'DOWNLOADING PACKAGES', 'From ' . $url);

        // Create packages directory
        if (!is_dir($this->workingDir . '/packages')) {
            if (!mkdir($this->workingDir . '/packages', 0770, true)) {
                throw new Exception('Cannot create directory: ' . $this->workingDir . '/packages');
            }
        }

        // If GPG signature check is enabled, either use a distant http:// GPG key or use the repomanager keyring
        if ($this->checkSignature == 'true') {
            // Get all known editors GPG public keys imported into repomanager keyring
            $knownPublicKeys = Gpg::getTrustedKeys();

            // Filter to retrieve key Id column only
            $knownPublicKeys = array_column($knownPublicKeys, 'id');
        }

        // Count total packages to print progression during syncing
        $totalPackages = count($this->rpmPackagesLocation);
        $packageCounter = 0;
        $reusedPackages = 0;

        // Download each package and check its md5
        foreach ($this->rpmPackagesLocation as $rpmPackage) {
            // Retrieve package informations from $rpmPackagesLocation array (what has been parsed from primary.xml file)
            $rpmPackageLocation = $rpmPackage['location'];
            $rpmPackageArch     = $rpmPackage['arch'];
            $rpmPackageChecksum = $rpmPackage['checksum'];
            $rpmPackageName     = preg_split('#/#', $rpmPackageLocation);
            $rpmPackageName     = end($rpmPackageName);
            $packageCounter++;

            // Output package to download to log file
            $this->taskLogSubStepController->new('downloading-package-' . $this->urlIndex . '-' . $packageCounter, 'DOWNLOADING PACKAGE (' . $packageCounter . '/' . $totalPackages . ')', htmlspecialchars($url . '/' . $rpmPackageLocation));

            /**
             *  If a list of package(s) to include has been provided, check if the package is in the list
             *  If not, skip the package
             */
            if (!empty($this->advancedParams['packages']['include'])) {
                $isIn = false;

                foreach ($this->advancedParams['packages']['include'] as $packageToInclude) {
                    // Convert any '*' to '.*' for regex matching, only if preceded or followed by alphabetic character(s) and not if already '.*'
                    $packageToInclude = preg_replace('/(?<!\.)\*/', '.*', $packageToInclude);

                    if (preg_match('/^' . $packageToInclude . '/', $rpmPackageName)) {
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

                    if (preg_match('/^' . $packageToExclude . '/', $rpmPackageName)) {
                        $isIn = true;
                    }
                }

                // If package is in the list of packages to exclude, skip it
                if ($isIn) {
                    $this->taskLogSubStepController->warning('In the list of packages to exclude (ignoring)');
                    continue;
                }
            }

            // If no package arch has been found when parsing primary.xml file, throw an error
            if (empty($rpmPackageArch)) {
                throw new Exception('Invalid package architecture: an empty package architecture has been retrieved from distant repository metadata for package ' . htmlspecialchars($rpmPackageLocation));
            }

            // Check that package architecture is valid
            if (!in_array($rpmPackageArch, RPM_ARCHS)) {
                throw new Exception('Invalid package architecture: ' . htmlspecialchars($rpmPackageArch) . ' for package ' . htmlspecialchars($rpmPackageLocation));
            }

            // If package arch is 'src' then package will be downloaded in a 'SRPMS' directory to respect most of the RPM repositories architecture
            if ($rpmPackageArch == 'src') {
                $relativeDir = 'packages/SRPMS';

            // Else, package will be downloaded in a directory named after the package arch
            } else {
                $relativeDir = 'packages/' . $rpmPackageArch;
            }

            // Define absolute directory in which package will be downloaded
            $absoluteDir = $this->workingDir . '/' . $relativeDir;

            // Create directory in which package will be downloaded
            if (!is_dir($absoluteDir)) {
                if (!mkdir($absoluteDir, 0770, true)) {
                    throw new Exception('Cannot create directory: ' . $absoluteDir);
                }
            }

            /**
             *  Check if file does not already exists in the working dir before downloading it (e.g. when a package has multiple archs, it can have
             *  been downloaded or linked already from another arch)
             *  Or if resuming from a previous run (.completed file exists)
             */
            if (file_exists($absoluteDir . '/' . $rpmPackageName)) {
                // Check that .completed file exists, if so, skip the package
                if (file_exists($absoluteDir . '/' . $rpmPackageName . '.completed')) {
                    $this->taskLogSubStepController->completed('Already exists (resuming from previous run)');
                    continue;
                }
            }

            // Check if package already exists in the previous snapshot
            if (isset($this->previousSnapshotDirPath)) {
                if (file_exists($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $rpmPackageName)) {
                    if (!file_exists($absoluteDir . '/' . $rpmPackageName)) {
                        // If deduplication is enabled, create a hard link to the package
                        if (REPO_DEDUPLICATION) {
                            if (!link($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $rpmPackageName, $absoluteDir . '/' . $rpmPackageName)) {
                                throw new Exception('Cannot create hard link to package: ' . htmlspecialchars($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $rpmPackageName));
                            }

                            $this->taskLogSubStepController->completed('Linked to previous snapshot');
                        // If deduplication is not enabled, copy the package from the previous snapshot
                        } else {
                            if (!copy($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $rpmPackageName, $absoluteDir . '/' . $rpmPackageName)) {
                                throw new Exception('Cannot copy package from previous snapshot: ' . htmlspecialchars($this->previousSnapshotDirPath . '/' . $relativeDir . '/' . $rpmPackageName));
                            }

                            $this->taskLogSubStepController->completed('Copied from previous snapshot');
                        }

                        $reusedPackages++;
                    }

                    // Create a .completed file to indicate that the package has been downloaded
                    $this->createCompletedFile($absoluteDir . '/' . $rpmPackageName);

                    continue;
                }
            }

            // Before downloading package, check if there is enough disk space left (2GB minimum)
            if (disk_free_space(REPOS_DIR) < 2000000000) {
                throw new Exception('Low disk space: repository storage has reached 2GB (minimum) of free space left. Task automatically stopped.');
            }

            // Download package if it does not already exist
            if (!$this->download($url . '/' . $rpmPackageLocation, $absoluteDir . '/' . $rpmPackageName, MIRRORING_PACKAGE_DOWNLOAD_RETRIES)) {
                throw new Exception('Error while downloading package');
            }

            // Because the package is downloaded, remove any .signed file that could exist from a previous run, because the package has changed and must be signed again
            if (file_exists($absoluteDir . '/' . $rpmPackageName . '.signed')) {
                unlink($absoluteDir . '/' . $rpmPackageName . '.signed');
            }

            // Check that downloaded rpm package matches the checksum specified by the primary.xml file
            if (!$this->checksum($absoluteDir . '/' . $rpmPackageName, $rpmPackageChecksum)) {
                $message = 'Checksum of the downloaded package does not match the checksum indicated by the source repository metadata';


                // If the MIRRORING_PACKAGE_CHECKSUM_FAILURE setting is set to 'error', then throw an exception
                if (MIRRORING_PACKAGE_CHECKSUM_FAILURE == 'error') {
                    throw new Exception($message);
                }

                // If the MIRRORING_PACKAGE_CHECKSUM_FAILURE setting is set to 'ignore', then we ignore the package (delete it) and continue
                if (MIRRORING_PACKAGE_CHECKSUM_FAILURE == 'ignore') {
                    $this->taskLogSubStepController->warning($message . ', ignoring package (deleting it) and continuing');

                    // Delete the package
                    if (file_exists($absoluteDir . '/' . $rpmPackageName)) {
                        unlink($absoluteDir . '/' . $rpmPackageName);
                    }

                    continue;
                }

                // If the MIRRORING_PACKAGE_CHECKSUM_FAILURE setting is set to 'keep', then we keep the package anyway and continue
                if (MIRRORING_PACKAGE_CHECKSUM_FAILURE == 'keep') {
                    $this->taskLogSubStepController->warning($message . ', keeping package anyway');
                }

                unset($message);
            }

            /**
             *  Check rpm GPG signature if enabled
             *
             *  https://blog.remirepo.net/post/2020/03/13/Extension-rpminfo-pour-php
             *
             *  using rpm :
             *  rpm -q --qf "%|DSAHEADER?{%{DSAHEADER:pgpsig}}:{%|RSAHEADER?{%{RSAHEADER:pgpsig}}:{(none}|}| %{NVRA}\n" PACKAGE.rpm
             *  rpm --checksig PACKAGE.rpm
             */
            if ($this->checkSignature == 'true') {
                // Throw an error if there are no known GPG public keys because it is impossible to check for signature then
                if (empty($knownPublicKeys)) {
                    throw new Exception('Cannot check for package signature because there is no GPG public keys imported in Repomanager\'s keyring');
                }

                // Extract package header
                $myprocess = new Process('/usr/bin/rpm -qp --qf "%|DSAHEADER?{%{DSAHEADER:pgpsig}}:{%|RSAHEADER?{%{RSAHEADER:pgpsig}}:{(none}|}| %{NVRA}\n" ' . escapeshellarg($absoluteDir. '/' . $rpmPackageName));
                $myprocess->execute();
                $content = $myprocess->getOutput();
                $myprocess->close();

                // Parse package's GPG signing key Id from header content
                // Case no key ID has been found in the package header (missing signature)
                if (!preg_match('/key ID(.*) /i', $content, $matches)) {
                    // If RPM_MISSING_SIGNATURE is set to 'error', then throw an error
                    if (RPM_MISSING_SIGNATURE == 'error') {
                        throw new Exception('This package has no GPG signature (GPG signing key ID not found in the package header)');
                    }

                    // If RPM_MISSING_SIGNATURE is set to 'ignore', then just ignore the package (delete it because it has been downloaded, and process next package)
                    if (RPM_MISSING_SIGNATURE == 'ignore') {
                        $this->taskLogSubStepController->warning('This package has no GPG signature (GPG signing key ID not found in the package header) (ignoring package)');

                        // Delete package
                        if (!unlink($absoluteDir . '/' . $rpmPackageName)) {
                            throw new Exception('Error while deleting package <code>' . htmlspecialchars($absoluteDir . '/' . $rpmPackageName) . '</code>');
                        }

                        continue;
                    }

                    // If RPM_MISSING_SIGNATURE is set to 'download', then download the package anyway
                    if (RPM_MISSING_SIGNATURE == 'download') {
                        $this->taskLogSubStepController->warning('This package has no GPG signature (GPG signing key ID not found in the package header) (downloaded anyway)');

                        /**
                         *  Add package to the list of packages to sign (if signing is enabled).
                         *  This is the relative patch which is added, because the absolute path is just a temporary path (download-xxxx)
                         */
                        $this->packagesToSign[] = $relativeDir . '/' . $rpmPackageName;

                        // Create a .completed file to indicate that the package has been downloaded
                        $this->createCompletedFile($absoluteDir . '/' . $rpmPackageName);

                        continue;
                    }
                }

                // If there is a key ID in the package header, check if it is in the known public keys Id

                // Retrieve GPG signing key Id from $matches
                $keyId = trim($matches[1]);

                // Remove last ':' character
                $keyId = rtrim($keyId, ':');

                // Check if that key Id appears in known public keys Id
                // The key Id is read from the package header: quote it so that it can not alter the regular expression
                if (!preg_grep('/' . preg_quote($keyId, '/') . '$/i', $knownPublicKeys)) {
                    // If RPM_INVALID_SIGNATURE is set to 'error', then throw an error
                    if (RPM_INVALID_SIGNATURE == 'error') {
                        throw new Exception('GPG signature check failed (unknown GPG signing key ID: ' . htmlspecialchars($keyId) . ')');
                    }

                    // If RPM_INVALID_SIGNATURE is set to 'ignore', then just ignore the package (delete it because it has been downloaded, and process next package)
                    if (RPM_INVALID_SIGNATURE == 'ignore') {
                        $this->taskLogSubStepController->warning('GPG signature check failed (unknown GPG signing key ID: ' . htmlspecialchars($keyId) . ') (ignoring package)');

                        // Delete package
                        if (!unlink($absoluteDir. '/' . $rpmPackageName)) {
                            throw new Exception('Error while deleting package <code>' . htmlspecialchars($absoluteDir . '/' . $rpmPackageName) . '</code>');
                        }

                        continue;
                    }

                    // If RPM_INVALID_SIGNATURE is set to 'download', then download the package anyway
                    if (RPM_INVALID_SIGNATURE == 'download') {
                        $this->taskLogSubStepController->warning('GPG signature check failed (unknown GPG signing key ID: ' . htmlspecialchars($keyId) . ') (downloaded anyway)');

                        /**
                         *  Add package to the list of packages to sign (if signing is enabled).
                         *  This is the relative patch which is added, because the absolute path is just a temporary path (download-xxxx)
                         */
                        $this->packagesToSign[] = $relativeDir . '/' . $rpmPackageName;

                        // Create a .completed file to indicate that the package has been downloaded
                        $this->createCompletedFile($absoluteDir . '/' . $rpmPackageName);

                        continue;
                    }
                }
            }

            /**
             *  Add package to the list of packages to sign (if signing is enabled).
             *  This is the relative patch which is added, because the absolute path is just a temporary path (download-xxxx)
             */
            $this->packagesToSign[] = $relativeDir . '/' . $rpmPackageName;

            // Create a .completed file to indicate that the package has been downloaded and verified successfully
            $this->createCompletedFile($absoluteDir . '/' . $rpmPackageName);

            // Print OK if package has been downloaded and verified successfully
            $this->taskLogSubStepController->completed();

            unset($myprocess, $content, $keyId, $matches);
        }

        /**
         *  Packages reused from the previous snapshot are not downloaded again: their GPG signature is not checked again
         *  and they keep the signature they had in the previous snapshot (upstream key, or Repomanager key if it was signed)
         */
        if ($reusedPackages > 0) {
            if ($reusedPackages > 1) {
                $message = $reusedPackages . ' packages reused from the previous snapshot: their GPG signature is not checked again and they keep the signature they had in the previous snapshot (upstream key, or Repomanager key if it was signed)';
            } else {
                $message = '1 package reused from the previous snapshot: its GPG signature is not checked again and it keeps the signature it had in the previous snapshot (upstream key, or Repomanager key if it was signed)';
            }

            $this->taskLogSubStepController->output($message, 'note', 'downloading-packages-' . $this->urlIndex);
        }

        // Set the main substep as completed
        $this->taskLogSubStepController->completed('', 'downloading-packages-' . $this->urlIndex);

        unset($totalPackages, $packageCounter, $reusedPackages);

        // Clear memory
        $this->rpmPackagesLocation = [];
    }

    /**
     *  Mirror a rpm repository
     */
    public function mirror() : void
    {
        $this->initialize();

        // Quit if rpm is not present on the system and that signature check is enabled
        if ($this->checkSignature == 'true' and !file_exists('/usr/bin/rpm')) {
            throw new Exception('RPM binary is not present on the system (searched in <code>/usr/bin/rpm</code>)');
        }

        // A relaunched task reuses the previous working dir, remove the metadata files it may have left (including Metadata\Rpm temporary names)
        foreach (['comps.xml', 'modules.yaml*', 'updateinfo.xml*', 'tmp-comps', 'tmp-modules', 'tmp-updateinfo'] as $pattern) {
            foreach (glob($this->workingDir . '/' . $pattern) ?: [] as $file) {
                if (!unlink($file)) {
                    throw new Exception('Could not delete <code>' . $file . '</code>');
                }
            }
        }

        // Delete final slash if exist
        $this->url = rtrim($this->url, '/');

        /**
         *  First start by adding just the base URL to the array, with no arch in the URL (because some distant repos may have no arch in their URL)
         *  replacing '$releasever' with the specified releasever
         */
        $this->archUrls[] = str_replace('$releasever', $this->releasever, $this->url);

        /**
         *  Building all possibly URLs to explore, from the base URL, the releasever and all the archs selected by the user
         *  Loop through all the archs selected by the user to build all the possible URLs to explore
         */
        foreach ($this->arch as $arch) {
            // Replace $releasever variable in the URL if exists
            $url = str_replace('$releasever', $this->releasever, $this->url);

            // If there is a $basearch variable in the URL, replace it with the current arch
            if (preg_match('/\$basearch/i', $url)) {
                $this->archUrls[] = str_replace('$basearch', $arch, $url);

            // Else if there is no $basearch variable in the URL, just append the arch to the URL as this could be a possible URL to explore
            } else {
                $this->archUrls[] = $url . '/' . $arch;
            }
        }

        // If 'src' exists in the arch array
        if (in_array('src', $this->arch)) {
            // Replace $releasever variable in the URL if exists
            $url = str_replace('$releasever', $this->releasever, $url);

            // If there is a $basearch variable in the URL, replace it with 'SRPMS'
            if (preg_match('/\$basearch/i', $url)) {
                $this->archUrls[] = str_replace('$basearch', 'SRPMS', $url);
            // Else if there is no $basearch variable in the URL, just append 'SRPMS' to the URL as this could be a possible URL to explore
            } else {
                $this->archUrls[] = $url . '/SRPMS';
            }
        }

        /**
         *  Foreach arch URL, test if it is reachable and got a /repodata/repomd.xml file, else remove the URL from the array
         *  e.g. of $this->archUrls content:
         *  Array
         *  (
         *      [0] => http://nginx.org/packages/centos/7
         *      [1] => http://nginx.org/packages/centos/7/x86_64
         *      [2] => http://nginx.org/packages/centos/7/src
         *      [3] => http://nginx.org/packages/centos/7/SRPMS
         *  )
         */
        foreach ($this->archUrls as $url) {
            try {
                $this->httpRequestController->reachable([
                    'url' => $url . '/repodata/repomd.xml',
                    'sslCertificatePath' => $this->sslCustomCertificate,
                    'sslPrivateKeyPath' => $this->sslCustomPrivateKey,
                    'sslCaCertificatePath' => $this->sslCustomCaCertificate,
                    'basicAuthUsername' => $this->basicAuthUsername,
                    'basicAuthPassword' => $this->basicAuthPassword,
                    'proxy' => PROXY ?? null
                ]);
            } catch (Exception $e) {
                // If the URL is not reachable, add it to the errorUrls array
                $errorUrls[] = ['url' => $url, 'error' => $e->getMessage()];

                // Remove the unreachable URL from possible URLs array, others URLs will be tested
                if (($key = array_search($url, $this->archUrls)) !== false) {
                    unset($this->archUrls[$key]);
                }
            }
        }

        $this->taskLogSubStepController->new('retrieve-metadata', 'RETRIEVING METADATA AND PACKAGES FROM URL(s)');

        // Remove all empty subarray of $this->archUrls and print an error and quit if no valid/reachable URL has been found
        if (empty(array_filter($this->archUrls))) {
            $errorUrlsString = '';

            // For each URL that has been tested and returned an error, add it to the error message
            foreach ($errorUrls as $errorUrl) {
                $errorUrlsString .= '<p> 🠶 <span class="copy wordbreakall">' . htmlspecialchars($errorUrl['url']) . '</span></p>';
                $errorUrlsString .= '<p class="note">Error details: ' . htmlspecialchars($errorUrl['error']) . '</p>';
            }

            throw new Exception('No reachable URL found. The source repository URL might be incorrect, unreachable, require SSL authentication, has IP filtering or is non-existent. Tested URLs:<br>' . $errorUrlsString);
        }

        // If there was no error, print the URLs that will be used to retrieve packages
        foreach ($this->archUrls as $url) {
            $this->taskLogSubStepController->output(' 🠶 <span class="copy wordbreakall">' . htmlspecialchars($url) . '</span>');
        }

        $this->taskLogSubStepController->completed();

        $totalPackagesFound = 0;

        // Retrieve packages for each URL
        foreach ($this->archUrls as $url) {
            $this->urlIndex++;

            // Download repomd.xml
            $this->downloadRepomd($url);

            // Find primary, group and module files location
            $this->parseRepoMd();

            // Download primary.xml packages list file
            $this->downloadPrimary($url);

            // Download group files
            $this->downloadComps($url);

            // Download modules.yaml file
            $this->downloadModules($url);

            // Download updateinfo.xml.gz file
            $this->downloadUpdateInfo($url);

            // Parse primary packages list file
            $this->parsePrimaryPackagesList($this->workingDir . '/primary.xml.gz', $url);

            // Download rpm packages
            if (!empty($this->rpmPackagesLocation)) {
                $totalPackagesFound += count($this->rpmPackagesLocation);
                $this->downloadRpmPackages($url);
            }

            // Clean remaining files
            $this->clean();
        }

        if ($totalPackagesFound == 0) {
            throw new Exception('No package found matching the selected architecture(s) on any of the source repository URL(s)');
        }
    }
}
