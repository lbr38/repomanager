<?php

namespace Controllers\Mirror\Sync;

use Controllers\Utils\Pkg;
use Exception;

/**
 *  Mirroring of FreeBSD package repositories (pkg)
 *
 *  The source URL is the root of a pkg mirror (e.g. https://pkg.freebsd.org): it contains a directory per ABI (FreeBSD:<version>:<arch>,
 *  e.g. FreeBSD:14:amd64) with the repositories of this ABI (e.g. quarterly, latest, kmods_quarterly, base_release_1). A mirror is a subset
 *  of this tree, with the same layout, so that clients only replace the host of the repositories URL and keep ${ABI} in it:
 *  <mirror URL>/${ABI}/quarterly. Several versions and architectures are mirrored together: a client uses the directory of its own ABI.
 *  Some source repositories have their repositories at the root of their URL, without ABI directory (e.g. pfSense: pfSense_v2_9_2_amd64-core):
 *  they have no versions nor architectures, their mirrors only contain repositories, at the root of the snapshot (see Mirror::isFlatFreebsdSource()).
 *
 *  Each repository directory contains (see Controllers\Utils\Pkg):
 *   - meta.conf (and meta, a copy of it): the format of the repository and the names of its index archives
 *   - the index archives (data.pkg and packagesite.pkg): the list of the packages with their path, size and checksum, signed
 *   - the packages, in All/ (All/Hashed/ for the official repositories: their file name contains their checksum) or Hashed/
 *   - Latest/: copies of the pkg and pkg-devel packages under a fixed name, pkg.pkg is retrieved by pkg bootstrap with its signature (pkg.pkg.sig),
 *     only in the packages repositories (the base system repositories contain the pkg package but have no Latest/ directory)
 *
 *  The index archives are signed with RSA keys whose public key is in the archive: as pkg does with the 'fingerprints' signature type, a key
 *  is trusted if its fingerprint is one of the fingerprints of the source repository (the files of /usr/share/keys/pkg/trusted/ on clients).
 *  Upstream files are copied as is: clients verify them with the fingerprints already installed by FreeBSD.
 *  A repository missing for a version or an architecture (e.g. kmods_quarterly_4 for FreeBSD 15) is skipped with a note.
 */
class Freebsd extends Sync
{
    // Packages copied in Latest/ under a fixed name, used to install pkg on a new system (pkg bootstrap)
    private const BOOTSTRAP_PACKAGES = ['pkg', 'pkg-devel'];

    // Trusted fingerprints of the source repository (fingerprint => key name)
    private array $fingerprints = [];

    // Index archives parsed (relative path => checksum), to detect upstream changes
    private array $indexes = [];

    /**
     *  Set source repository definition, with its trusted fingerprints
     */
    public function setSource(array $definition): void
    {
        parent::setSource($definition);

        $keys = [];

        foreach ($definition['keys'] ?? [] as $key) {
            if (!empty($key['name']) and !empty($key['content'])) {
                $keys[$key['name']] = $key['content'];
            }
        }

        $this->fingerprints = Pkg::getFingerprints($keys);
    }

    /**
     *  Retrieve the metadata of each repository of each selected version and architecture, then the packages
     */
    protected function syncFiles(): void
    {
        $versions = $this->params['versions'] ?? [];
        $repos = $this->params['repos'] ?? [];
        $archs = $this->params['arch'] ?? [];

        if (empty($repos)) {
            throw new Exception('At least one repository must be specified');
        }

        // Path of each repository to mirror, relative to the source URL: <ABI>/<repository>, or <repository> for a flat mirror (without versions
        // nor architectures, its repositories are at the root of the source URL, e.g. pfSense_v2_9_2_amd64-core)
        $paths = [];

        if (empty($versions)) {
            foreach ($repos as $repo) {
                $paths[$repo] = $repo;
            }
        } else {
            if (empty($archs)) {
                throw new Exception('At least one architecture must be specified');
            }

            foreach ($versions as $version) {
                foreach ($archs as $arch) {
                    foreach ($repos as $repo) {
                        $paths['FreeBSD:' . $version . ':' . $arch . '/' . $repo] = $repo;
                    }
                }
            }
        }

        $this->indexes = [];
        $packages = [];
        $bootstrap = [];
        $found = [];

        foreach ($paths as $path => $repo) {
            $substep = str_replace([':', '/', '.'], '-', $path);

            $this->taskLogSubStepController->new('retrieve-metadata-' . $substep, 'RETRIEVING INDEX (' . $path . ')', 'From ' . $this->url . '/' . $path);

            $index = $this->retrieveIndex($path);

            if ($index === null) {
                continue;
            }

            $found[$repo] = true;

            $this->taskLogSubStepController->new('parse-index-' . $substep, 'PARSING PACKAGES LIST (' . $path . ')');

            [$repoPackages, $repoBootstrap] = $this->parseIndex($path, $index);
            array_push($packages, ...$repoPackages);

            if ($repoBootstrap !== null) {
                $bootstrap[] = $repoBootstrap;
            }

            $this->taskLogSubStepController->completed(count($repoPackages) . ' package(s) found');
        }

        // A repository found for none of the versions and architectures is probably misspelled
        foreach ($repos as $repo) {
            if (!isset($found[$repo])) {
                if (empty($versions)) {
                    throw new Exception('Repository ' . htmlspecialchars($repo) . ' not found in the source repository. Please check the source repository URL and repositories.');
                }

                throw new Exception('Repository ' . htmlspecialchars($repo) . ' not found for any of the selected versions and architectures. Please check the source repository URL, versions, repositories and architectures.');
            }
        }

        $this->fetchPackages($packages);

        if (!empty($bootstrap)) {
            $this->fetchBootstrap($bootstrap);
        }
    }

    /**
     *  Return true if an index archive has changed upstream for any of the mirrored repositories
     */
    protected function upstreamChanged(): bool
    {
        $tempFile = $this->tempDir . '/index.check';

        foreach ($this->indexes as $path => $hash) {
            if (!$this->downloader->downloadFile($this->url . '/' . $path, $tempFile)) {
                return true;
            }

            $changed = hash_file('sha256', $tempFile) !== $hash;

            unlink($tempFile);

            if ($changed) {
                return true;
            }
        }

        return false;
    }

    /**
     *  Retrieve the metadata of a repository (meta.conf and the index archives) and verify the signature of the index archives
     *  Return the index file to parse (see parseIndex()), null if the repository does not exist upstream
     */
    private function retrieveIndex(string $path): array|null
    {
        $url = $this->url . '/' . $path;

        // Metadata files have no known checksum, they are always downloaded
        if (empty($this->fetch([$this->entry($path . '/meta.conf', $url . '/meta.conf')], true, true))) {
            $this->taskLogSubStepController->output('No ' . htmlspecialchars(basename($path)) . ' repository' . (str_contains($path, '/') ? ' for ' . htmlspecialchars(dirname($path)) : '') . ' in the source repository', 'note');
            $this->taskLogSubStepController->completed();
            return null;
        }

        $meta = Pkg::readMeta((string) file_get_contents($this->workingDir . '/' . $path . '/meta.conf'));
        $packingFormat = in_array($meta['packing_format'] ?? '', Pkg::PACKING_FORMATS) ? $meta['packing_format'] : 'txz';

        // Copy of meta.conf, present on the official repositories
        $this->fetch([$this->entry($path . '/meta', $url . '/meta')], true, true);

        // Index archives: clients retrieve the data archive, or the manifests archive (packagesite) if there is none
        // Each one is named <name>.pkg, or <name>.<packing format> for older repositories
        $archives = [
            'manifests' => [$meta['manifests_archive'] ?? 'packagesite', $meta['manifests'] ?? 'packagesite.yaml'],
            'data'      => isset($meta['data']) ? [$meta['data'], $meta['data']] : null
        ];

        $indexes = [];

        foreach (array_filter($archives) as $type => [$archiveName, $member]) {
            foreach ([$archiveName, $member] as $name) {
                if (!preg_match('/^[A-Za-z0-9_-][A-Za-z0-9._-]*$/', $name)) {
                    throw new Exception('Invalid file name in meta.conf of ' . htmlspecialchars($path) . ': ' . htmlspecialchars($name));
                }
            }

            foreach (array_unique(['pkg', $packingFormat]) as $extension) {
                $file = $path . '/' . $archiveName . '.' . $extension;

                if (!empty($this->fetch([$this->entry($file, $url . '/' . $archiveName . '.' . $extension)], true, true))) {
                    $indexes[$type] = $this->readIndexArchive($file, $member, $type);
                    break;
                }
            }
        }

        if (empty($indexes)) {
            throw new Exception('No index archive found in ' . htmlspecialchars($url) . ' (' . htmlspecialchars(($archives['data'][0] ?? $archives['manifests'][0]) . '.pkg') . ')');
        }

        // The manifests (one package per line) are parsed rather than the data (a single JSON document)
        $index = $indexes['manifests'] ?? $indexes['data'];

        $this->indexes[$index['archive']] = hash_file('sha256', $this->workingDir . '/' . $index['archive']);

        // Build date of the repository (modification time of the index file)
        if (!empty($index['date'])) {
            $this->taskLogSubStepController->output('Index date: ' . gmdate('Y-m-d H:i', $index['date']) . ' UTC');
        }

        $this->taskLogSubStepController->completed();

        return $index;
    }

    /**
     *  Extract the index file of an index archive and verify its signature if required, return the index details:
     *  archive (relative path), file (path of the extracted index file), type (manifests or data) and date (see Pkg::readIndexArchive())
     */
    private function readIndexArchive(string $archive, string $member, string $type): array
    {
        $outputDir = $this->tempDir . '/' . str_replace([':', '/'], '-', $archive);

        if (!is_dir($outputDir) and !mkdir($outputDir, 0770, true)) {
            throw new Exception('Could not create directory ' . $outputDir);
        }

        try {
            $index = Pkg::readIndexArchive($this->workingDir . '/' . $archive, $member, $outputDir);
        } catch (Exception $e) {
            throw new Exception('Could not read <code>' . htmlspecialchars($archive) . '</code>: ' . $e->getMessage());
        }

        if ($index['file'] === null) {
            throw new Exception('<code>' . htmlspecialchars($archive) . '</code> does not contain the <code>' . htmlspecialchars($member) . '</code> index');
        }

        if ($this->checkSignature) {
            if (empty($index['signatures'])) {
                if ($index['pubkeySigned']) {
                    throw new Exception('<code>' . htmlspecialchars($archive) . '</code> is signed with the pubkey signature type (a public key configured on clients), only the fingerprints signature type is supported. Disable the signature check to mirror this repository: pkg verifies the signature on clients.');
                }

                throw new Exception('<code>' . htmlspecialchars($archive) . '</code> is not signed by the source repository. Disable the signature check to mirror an unsigned repository.');
            }

            try {
                $signer = Pkg::verifySignatures($index['file'], $index['signatures'], $this->fingerprints);
            } catch (Exception $e) {
                throw new Exception('Could not verify the signature of <code>' . htmlspecialchars($archive) . '</code>: ' . $e->getMessage());
            }

            $this->taskLogSubStepController->output('Signature of ' . htmlspecialchars(basename($archive)) . ' verified: ' . htmlspecialchars($signer));
        }

        return ['archive' => $archive, 'file' => $index['file'], 'type' => $type, 'date' => $index['date']];
    }

    /**
     *  Parse the index file of a repository, return the packages to retrieve and the bootstrap packages to copy in Latest/
     *  As clients do, a package is retrieved from its repository path (e.g. All/Hashed/<name>-<version>~<checksum>.pkg)
     */
    private function parseIndex(string $path, array $index): array
    {
        $packages = [];
        $bootstrap = [];
        $unsupported = 0;

        $entries = $index['type'] == 'manifests' ? Pkg::readPackagesite($index['file']) : Pkg::readData($index['file']);

        foreach ($entries as $package) {
            $repoPath = $package['repopath'] ?? $package['path'] ?? '';

            if (!is_string($repoPath) or $repoPath === '') {
                throw new Exception('Package without path in the index of ' . htmlspecialchars($path));
            }

            $repoPath = $this->normalizePath($repoPath);

            foreach (explode('/', $repoPath) as $segment) {
                if (!preg_match('/^[A-Za-z0-9._+~$,@=%-]+$/', $segment) or $segment === '..') {
                    throw new Exception('Invalid package path in the index of ' . htmlspecialchars($path) . ': ' . htmlspecialchars($repoPath));
                }
            }

            $size = isset($package['pkgsize']) && is_int($package['pkgsize']) ? $package['pkgsize'] : null;
            $hash = null;
            $algo = null;

            if (!empty($package['sum']) and is_string($package['sum']) and Pkg::isSupportedChecksum($package['sum'])) {
                $hash = $package['sum'];
                $algo = Pkg::CHECKSUM_ALGO;
            } else {
                $unsupported++;
            }

            $url = $this->url . '/' . $path . '/' . implode('/', array_map('rawurlencode', explode('/', $repoPath)));
            $entry = $this->entry($path . '/' . $repoPath, $url, $size, $hash, $algo);
            $packages[] = $entry;

            if (in_array($package['name'] ?? '', self::BOOTSTRAP_PACKAGES, true)) {
                $bootstrap[$package['name']][] = $entry;
            }
        }

        // The extracted index is not needed anymore
        unlink($index['file']);

        if ($unsupported > 0) {
            $this->taskLogSubStepController->output($unsupported . ' package(s) without supported checksum: only their size is verified', 'note');
        }

        return [$packages, $this->getBootstrapFiles($path, $bootstrap)];
    }

    /**
     *  Return the Latest/ directory of a repository containing the pkg package, null otherwise: the signature of pkg (Latest/pkg.pkg.sig) and the
     *  bootstrap packages, verified with the checksum of the index (a package listed several times in the index is not copied)
     */
    private function getBootstrapFiles(string $path, array $bootstrap): array|null
    {
        if (!isset($bootstrap['pkg']) or count($bootstrap['pkg']) != 1) {
            return null;
        }

        $latest = ['packages' => []];

        foreach ($bootstrap as $name => $entries) {
            if (count($entries) != 1) {
                continue;
            }

            $file = 'Latest/' . $name . '.' . pathinfo($entries[0]['path'], PATHINFO_EXTENSION);

            $latest['packages'][$name] = array_merge($entries[0], ['path' => $path . '/' . $file, 'url' => $this->url . '/' . $path . '/' . $file]);
        }

        $latest['signature'] = $this->entry($latest['packages']['pkg']['path'] . '.sig', $latest['packages']['pkg']['url'] . '.sig');

        return $latest;
    }

    /**
     *  Retrieve the files of the Latest/ directories (pkg bootstrap)
     *  The source repository provides a Latest/ directory if it contains the signature of pkg, retrieved by pkg bootstrap: the base system
     *  repositories contain the pkg package but have no Latest/ directory (their CDN answers 403 for a missing file, it is not an error)
     *  The bootstrap packages are verified with the checksum of the index, the signature of pkg with the fingerprints of the source repository
     */
    private function fetchBootstrap(array $directories): void
    {
        $this->taskLogSubStepController->new('retrieve-bootstrap', 'DOWNLOADING BOOTSTRAP PACKAGES', 'Latest/ directories: pkg package used by pkg bootstrap and its signature');

        if ($this->metadataOnly()) {
            $this->taskLogSubStepController->completed(count($directories) . ' Latest/ director(ies) found, not retrieved (metadata only)', 'retrieve-bootstrap');
            return;
        }

        $packages = [];
        $signatures = [];

        foreach ($directories as $latest) {
            $signature = $latest['signature'];

            // The signature has no known checksum, it is always downloaded
            if (!$this->downloader->downloadFile($signature['url'], $this->workingDir . '/' . $signature['path'])) {
                $this->taskLogSubStepController->output('No ' . htmlspecialchars(basename($signature['path'])) . ' in ' . htmlspecialchars(dirname($signature['path'])) . ' in the source repository: not mirrored', 'note');
                continue;
            }

            $this->addExpected($signature['path']);
            $signatures[] = $signature;
            array_push($packages, ...array_values($latest['packages']));
        }

        if (empty($signatures)) {
            $this->taskLogSubStepController->completed('No Latest/ directory in the source repository');
            return;
        }

        // Their name does not change: a file of the previous snapshot can only be reused after verifying its checksum
        $present = $this->fetch($packages, true, false, true);
        $summary = $this->fetchSummary();

        foreach ($signatures as $signature) {
            $signed = substr($signature['path'], 0, -strlen('.sig'));

            if (!in_array($signed, $present) or !$this->checkSignature) {
                continue;
            }

            try {
                $signer = Pkg::verifyBootstrapSignature($this->workingDir . '/' . $signed, $this->workingDir . '/' . $signature['path'], $this->fingerprints);
            } catch (Exception $e) {
                throw new Exception('Could not verify the signature of <code>' . htmlspecialchars($signed) . '</code>: ' . $e->getMessage());
            }

            $this->taskLogSubStepController->output('Signature of ' . htmlspecialchars($signed) . ' verified: ' . htmlspecialchars($signer));
        }

        $this->taskLogSubStepController->completed(count($present) . ' bootstrap package(s): ' . $summary, 'retrieve-bootstrap');
    }
}
