<?php
use \Controllers\Mirror\Mirror;

$mirrorSnapshotController = new \Controllers\Mirror\Snapshot();
$sourceController = new \Controllers\Repo\Source\Source();
$mirrorEnvController = new \Controllers\Mirror\Environment();

/**
 *  Installation configuration of each selected mirror
 *  Clients use the environment URL of the mirror: commands are templates in which __ENV__ is replaced by the selected environment (see events/mirror/actions.js)
 */
$installs = [];

foreach ($mirrorSnapshotController->getSelection($item['snapshots'] ?? '') as $selected) {
    $mirror = $selected['mirror'];
    $snapshot = $selected['snapshot'];

    // Snapshot date, as in the repositories installation panel, with the time as a mirror can have several snapshots a day
    $date = DateTime::createFromFormat('Y-m-d', $snapshot['Date'])->format('d-m-Y') . ' ' . substr($snapshot['Time'], 0, 5);

    // The configuration only depends on the mirror, several snapshots of the same mirror give the same commands
    if (isset($installs[$mirror['Id']])) {
        $installs[$mirror['Id']]['dates'][] = $date;
        $installs[$mirror['Id']]['snapIds'][] = $snapshot['Id'];
        continue;
    }

    // Environments of the mirror and the snapshot they point to, to warn if the selected environment does not point to a selected snapshot
    $envs = [];

    foreach ($mirrorEnvController->getByMirrorId((int) $mirror['Id']) as $env => $envSnapId) {
        $envSnapshot = $mirrorSnapshotController->getById((int) $envSnapId);

        if (!empty($envSnapshot)) {
            $envs[$env] = ['id' => $envSnapshot['Id'], 'date' => DateTime::createFromFormat('Y-m-d', $envSnapshot['Date'])->format('d-m-Y') . ' ' . substr($envSnapshot['Time'], 0, 5)];
        }
    }

    $params = Mirror::getParams($mirror);
    $name = REPO_CONF_FILES_PREFIX . $mirror['Name'];
    // Mirror base URL, based on the URL used by the user's browser
    $url = __SERVER_URL__ . Mirror::URL_PATH . '/' . Mirror::getDirOf($mirror) . '/__ENV__';
    $commands = [];

    // GPG keys declared in the source repository, clients must trust them as they check the upstream signature
    $fingerprints = [];
    $source = $sourceController->get($mirror['Package_type'], $mirror['Source']);
    $definition = json_decode($source['Definition'] ?? '', true) ?: [];
    $keysDefinitions = [];

    if ($mirror['Package_type'] == 'deb') {
        foreach ($definition['distributions'] ?? [] as $distribution) {
            if (in_array($distribution['name'] ?? '', $params['dists'] ?? [])) {
                $keysDefinitions = array_merge($keysDefinitions, $distribution['gpgkeys'] ?? []);
            }
        }
    }

    if ($mirror['Package_type'] == 'rpm') {
        foreach ($definition['releasever'] ?? [] as $releasever) {
            if (($releasever['name'] ?? '') == $mirror['Releasever']) {
                $keysDefinitions = array_merge($keysDefinitions, $releasever['gpgkeys'] ?? []);
            }
        }
    }

    if ($mirror['Package_type'] == 'arch') {
        $keysDefinitions = $definition['gpgkeys'] ?? [];
    }

    foreach ($keysDefinitions as $key) {
        if (!empty($key['fingerprint'])) {
            $fingerprints[] = $key['fingerprint'];
        }
    }

    if ($mirror['Package_type'] == 'deb') {
        // Flat (non-compliant) repositories have no distribution
        $dists = empty($params['dists']) ? ['./'] : $params['dists'];
        $components = empty($params['dists']) ? '' : implode(' ', $params['components'] ?? []);

        $legacy = 'cat << EOF > /etc/apt/sources.list.d/' . $name . '.list' . PHP_EOL;
        foreach ($dists as $dist) {
            $legacy .= trim('deb ' . $url . ' ' . $dist . ' ' . $components) . PHP_EOL;
        }
        $legacy .= 'EOF';

        $deb822 = 'cat << EOF > /etc/apt/sources.list.d/' . $name . '.sources' . PHP_EOL;
        $deb822 .= 'Types: deb' . PHP_EOL;
        $deb822 .= 'URIs: ' . $url . PHP_EOL;
        $deb822 .= 'Suites: ' . implode(' ', $dists) . PHP_EOL;
        if ($components !== '') {
            $deb822 .= 'Components: ' . $components . PHP_EOL;
        }
        $deb822 .= 'Enabled: yes' . PHP_EOL;
        $deb822 .= 'EOF';

        $commands = ['legacy' => $legacy, 'deb822' => $deb822];
    }

    if ($mirror['Package_type'] == 'rpm') {
        // Repositories mirrored per architecture have no repodata directory at the root of the snapshot
        $snapshotPath = Mirror::getSnapshotPath(Mirror::getDirOf($mirror), $snapshot['Date'], $snapshot['Time']);
        $baseurl = $url . (is_dir($snapshotPath . '/repodata') ? '' : '/$basearch');

        $rpm = 'cat << EOF > /etc/yum.repos.d/' . $name . '.repo' . PHP_EOL;
        $rpm .= '[' . $name . '___ENV__]' . PHP_EOL;
        $rpm .= 'name=' . $mirror['Name'] . ' mirror on ' . __SERVER_HOST__ . PHP_EOL;
        $rpm .= 'baseurl=' . str_replace('$basearch', '\$basearch', $baseurl) . PHP_EOL;
        $rpm .= 'enabled=1' . PHP_EOL;
        $rpm .= 'gpgcheck=1' . PHP_EOL;
        $rpm .= 'EOF';

        $commands = ['rpm' => $rpm];
    }

    if ($mirror['Package_type'] == 'arch') {
        // Arch Linux repositories are declared in pacman.conf, official ones (core, extra...) usually already exist and include the mirrorlist
        $pacman = '';
        foreach ($params['repos'] ?? [] as $repo) {
            $pacman .= '[' . $repo . ']' . PHP_EOL;
            $pacman .= 'Server = ' . $url . '/$repo/os/$arch' . PHP_EOL . PHP_EOL;
        }

        $commands = ['arch' => trim($pacman)];
    }

    if ($mirror['Package_type'] == 'alpine') {
        // Each repository is a line of /etc/apk/repositories, apk appends the architecture to it
        // A mirror without repositories is a single repository, at the root of the snapshot
        $apk = 'cat << EOF > /etc/apk/repositories' . PHP_EOL;
        foreach (!empty($params['repos']) ? $params['repos'] : [''] as $repo) {
            $apk .= $url . ($repo === '' ? '' : '/' . $repo) . PHP_EOL;
        }
        $apk .= 'EOF';

        // Indexes are signed with RSA keys, installed on clients as /etc/apk/keys/<key name>
        $keys = '';
        foreach ($definition['keys'] ?? [] as $key) {
            if (!empty($key['name']) and !empty($key['link'])) {
                $keys .= 'wget -q -O ' . escapeshellarg('/etc/apk/keys/' . $key['name']) . ' ' . escapeshellarg($key['link']) . PHP_EOL;
            }
        }

        $commands = ['alpine' => $apk, 'keys' => trim($keys)];
    }

    if ($mirror['Package_type'] == 'openbsd') {
        // The mirror URL is the root of the OpenBSD tree, as for an official mirror: pkg_add, syspatch and sysupgrade find their directories in it
        $commands = ['openbsd' => 'echo ' . escapeshellarg($url) . ' > /etc/installurl'];

        // Client tools that can use the mirror, according to its contents
        $tools = ['packages' => 'pkg_add', 'syspatch' => 'syspatch', 'sets' => 'sysupgrade'];
        $commands['tools'] = array_values(array_intersect_key($tools, array_flip($params['content'] ?? [])));
    }

    if ($mirror['Package_type'] == 'freebsd') {
        // The mirror has the layout of its source repository: <mirror URL>/${ABI}/<repository> as on pkg.FreeBSD.org (pkg replaces ${ABI} with the
        // ABI of the host), or <mirror URL>/<repository> for a flat mirror, without versions (e.g. pfSense, see Mirror::isFlatFreebsdSource())
        // The configuration is written in a quoted here-document, so that the shell does not replace ${ABI}
        $flat = empty($params['versions']);
        $reposUrl = $flat ? $url : $url . '/${ABI}';
        $configFile = '/usr/local/etc/pkg/repos/' . $name . '.conf';
        $official = (!$flat and preg_match('#^https?://([^/@]+\.)?freebsd\.org(:[0-9]+)?(/|$)#i', $definition['url'] ?? ''));
        $pfsense = ($flat and preg_match('#^https?://([^/@]+\.)?(netgate\.com|pfsense\.org)(:[0-9]+)?(/|$)#i', $definition['url'] ?? ''));
        $commands = ['mode' => $official ? 'official' : ($pfsense ? 'pfsense' : 'third-party'), 'flat' => $flat, 'configs' => [], 'keys' => '', 'others' => []];

        if ($official) {
            // The official repositories are declared in /etc/pkg/FreeBSD.conf, with the fingerprints installed by FreeBSD: a repository declared again
            // with the same name only replaces the given settings (pkg.conf), its URL here, with the signature settings of FreeBSD.conf in case the
            // FreeBSD version of the host does not declare it (e.g. FreeBSD-kmods before 14.4). Their name depends on the FreeBSD version of the host.
            // The first mirrored repository of each kind is used: packages (quarterly or latest), kernel modules (kmods_*) and base system (base_*,
            // FreeBSD 15 and later). As in FreeBSD.conf, the kernel modules and base system of a release are the ones of its minor version
            // (e.g. kmods_quarterly_1 for FreeBSD 15.1): kmods_quarterly_${VERSION_MINOR}, base_release_${VERSION_MINOR}
            $snapshotPath = Mirror::getSnapshotPath(Mirror::getDirOf($mirror), $snapshot['Date'], $snapshot['Time']);

            foreach ($params['versions'] as $version) {
                $names = (int) $version >= 15 ? ['ports' => 'FreeBSD-ports', 'kmods' => 'FreeBSD-ports-kmods', 'base' => 'FreeBSD-base'] : ['ports' => 'FreeBSD', 'kmods' => 'FreeBSD-kmods'];
                $lines = [];
                $minors = [];

                // Repositories retrieved for this version (a repository that does not exist upstream for a version is skipped by the sync)
                $retrieved = array_map('basename', glob($snapshotPath . '/FreeBSD:' . $version . ':*/*', GLOB_ONLYDIR) ?: []);

                foreach ($params['repos'] ?? [] as $repo) {
                    if (!in_array($repo, $retrieved)) {
                        continue;
                    }

                    $kind = in_array($repo, ['quarterly', 'latest']) ? 'ports' : (str_starts_with($repo, 'kmods_') ? 'kmods' : (str_starts_with($repo, 'base_') ? 'base' : null));

                    if ($kind === null or !isset($names[$kind])) {
                        $commands['others'][$repo] = $reposUrl . '/' . $repo;
                        continue;
                    }

                    // Repository of a minor version, the host uses the one of its own minor version
                    $path = $repo;

                    if (preg_match('/^(kmods_quarterly|kmods_latest|base_release)_([0-9]+)$/', $repo, $matches)) {
                        $path = $matches[1] . '_${VERSION_MINOR}';
                    }

                    if (isset($lines[$kind])) {
                        if ($lines[$kind]['path'] == $path and isset($matches[2])) {
                            $minors[] = $version . '.' . $matches[2];
                        }

                        continue;
                    }

                    if ($path != $repo) {
                        $minors[] = $version . '.' . $matches[2];
                    }

                    // The base system of the releases is signed with the keys of their major version (pkgbase-<version>), the other repositories with the pkg keys
                    $keysDir = str_starts_with($repo, 'base_release_') ? '/usr/share/keys/pkgbase-${VERSION_MAJOR}' : '/usr/share/keys/pkg';

                    $lines[$kind] = [
                        'path' => $path,
                        'line' => $names[$kind] . ': { url: "' . $reposUrl . '/' . $path . '", mirror_type: "none", signature_type: "fingerprints", fingerprints: "' . $keysDir . '" }'
                    ];
                }

                if (!empty($lines)) {
                    // Hosts of the minor versions available in the mirror if it contains repositories of minor versions, of the major version otherwise
                    $minors = array_unique($minors);
                    natsort($minors);

                    $commands['configs']['FreeBSD ' . (empty($minors) ? $version : implode(', ', $minors))] = 'mkdir -p /usr/local/etc/pkg/repos' . PHP_EOL . "cat << 'EOF' > " . $configFile . PHP_EOL . implode(PHP_EOL, array_column($lines, 'line')) . PHP_EOL . 'EOF';
                }
            }

            unset($snapshotPath, $version, $names, $lines, $minors, $retrieved, $repo, $kind, $path, $matches, $keysDir);
        } elseif ($pfsense) {
            // pfSense declares its repositories in /usr/local/etc/pkg/repos/pfSense.conf, with a URL containing the pfSense version and the architecture:
            // pfSense-core (base system and kernel, pfSense_<version>_<arch>-core) and pfSense (packages, pfSense_<version>_<arch>-pfSense_<version>).
            // They are declared again in a file read after pfSense.conf (files are read in alphabetical order), only their URL is replaced.
            $configFile = '/usr/local/etc/pkg/repos/zz-' . $name . '.conf';

            foreach ($params['repos'] ?? [] as $repo) {
                if (!preg_match('/^pfSense_v([0-9_]+)_([A-Za-z0-9]+)-(core|pfSense_.+)$/', $repo, $matches)) {
                    $commands['others'][$repo] = $reposUrl . '/' . $repo;
                    continue;
                }

                $label = 'pfSense ' . str_replace('_', '.', $matches[1]) . ' (' . $matches[2] . ')';
                $repoName = $matches[3] == 'core' ? 'pfSense-core' : 'pfSense';

                $commands['configs'][$label][$repoName] = $repoName . ': { url: "' . $reposUrl . '/' . $repo . '", mirror_type: "none", signature_type: "fingerprints", fingerprints: "/usr/local/share/pfSense/keys/pkg" }';
            }

            // pfSense-core first, as in pfSense.conf
            foreach ($commands['configs'] as $label => $lines) {
                krsort($lines);

                $commands['configs'][$label] = 'mkdir -p /usr/local/etc/pkg/repos' . PHP_EOL . "cat << 'EOF' > " . $configFile . PHP_EOL . implode(PHP_EOL, $lines) . PHP_EOL . 'EOF';
            }

            unset($repo, $matches, $label, $repoName, $lines);
        } else {
            // Third-party repositories are declared with the fingerprints of the source repository, installed in /usr/local/etc/pkg/fingerprints/<source>/trusted/
            $fingerprintsDir = '/usr/local/etc/pkg/fingerprints/' . $mirror['Source'];

            foreach ($definition['keys'] ?? [] as $key) {
                if (!empty($key['name']) and !empty($key['content'])) {
                    $commands['keys'] .= "cat << 'EOF' > " . $fingerprintsDir . '/trusted/' . $key['name'] . PHP_EOL . trim($key['content']) . PHP_EOL . 'EOF' . PHP_EOL;
                }
            }

            if ($commands['keys'] !== '') {
                $commands['keys'] = 'mkdir -p ' . $fingerprintsDir . '/trusted' . PHP_EOL . trim($commands['keys']);
            }

            $config = '';

            foreach ($params['repos'] ?? [] as $repo) {
                $config .= $mirror['Name'] . '-' . $repo . ': {' . PHP_EOL;
                $config .= '  url: "' . $reposUrl . '/' . $repo . '",' . PHP_EOL;
                $config .= '  mirror_type: "none",' . PHP_EOL;
                $config .= $commands['keys'] !== '' ? '  signature_type: "fingerprints",' . PHP_EOL . '  fingerprints: "' . $fingerprintsDir . '",' . PHP_EOL : '  signature_type: "none",' . PHP_EOL;
                $config .= '  enabled: yes' . PHP_EOL . '}' . PHP_EOL;
            }

            $commands['configs'][''] = 'mkdir -p /usr/local/etc/pkg/repos' . PHP_EOL . "cat << 'EOF' > " . $configFile . PHP_EOL . $config . 'EOF';

            unset($fingerprintsDir, $key, $config, $repo);
        }
    }

    $installs[$mirror['Id']] = [
        'mirror'       => $mirror,
        'dates'        => [$date],
        'snapIds'      => [$snapshot['Id']],
        'envs'         => $envs,
        'label'        => Mirror::getFullLabel($mirror),
        'accent'       => Mirror::getAccent($mirror['Package_type']),
        'commands'     => $commands,
        'fingerprints' => array_unique($fingerprints),
        'multipleDists' => count($params['dists'] ?? []) > 1,
        'mirrorlist'   => $mirror['Package_type'] == 'arch' ? 'Server = ' . $url . '/$repo/os/$arch' : ''
    ];
}

$packagesTypes = array_unique(array_column(array_column($installs, 'mirror'), 'Package_type'));

unset($mirrorSnapshotController, $mirrorEnvController, $sourceController, $selected);
