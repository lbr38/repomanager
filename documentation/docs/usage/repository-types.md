When creating a new repository from the **REPOSITORIES** tab, you must choose between three repository types:

| | Curated repository | Local repository | Mirror |
|---|---|---|---|
| **Package types** | `deb`, `rpm` | `deb`, `rpm` | `deb`, `rpm`, `arch`, `alpine`, `openbsd`, `freebsd` |
| **Content** | All or selected packages from a [source repository](/configuration/source-repositories/): one distribution + one component (deb), one release version (rpm) | Your own packages, uploaded manually | All packages of a source repository, copied as is: one or several distributions with all their selected components, sharing the same pool as upstream (deb), one release version with all its architectures (rpm), one or several repositories such as `core` and `extra` (arch), one branch with one or several repositories such as `main` and `community` (alpine), one or several versions with their packages, binary patches, install sets and sources (openbsd), one or several versions and architectures with their repositories such as `quarterly` and `kmods_quarterly` (freebsd) |
| **Package filtering** (include, exclude, keep latest versions) | Yes | No | No, all packages are mirrored |
| **Metadata** (`Release`, `Packages`, `repomd.xml`, `core.db`, `APKINDEX.tar.gz`, `SHA256.sig`, `packagesite.pkg`...) | Rebuilt by Repomanager | Rebuilt by Repomanager | Upstream files, byte for byte |
| **GPG key checked by clients** | Repomanager signing key | Repomanager signing key | **Upstream key** (e.g. Debian, Rocky Linux, nginx...) |
| **Packages upload, deletion, metadata rebuild** | Yes | Yes | No, snapshots are read-only |
| **Published under** | `https://<FQDN>/repo/` | `https://<FQDN>/repo/` | `https://<FQDN>/mirror/deb/<name>/<environment>/`<br>`https://<FQDN>/mirror/rpm/<name>/<release version>/<environment>/`<br>`https://<FQDN>/mirror/arch/<name>/<environment>/`<br>`https://<FQDN>/mirror/alpine/<name>/<branch>/<environment>/`<br>`https://<FQDN>/mirror/openbsd/<name>/<environment>/`<br>`https://<FQDN>/mirror/freebsd/<name>/<environment>/` |
| **Storage** | `repomanager-repo` volume | `repomanager-repo` volume | `repomanager-mirror` volume |
| **Use case** | Provide a controlled copy of an upstream repository: selected architectures and packages, signed with your own GPG key | Distribute internal or custom packages | Provide a public or internal mirror that clients use exactly as the upstream repository, with the upstream GPG key |

All types share the same features: snapshots, environments, groups, description and tags, scheduled tasks, statistics and permissions. They are listed together in the **REPOSITORIES** tab, the type is displayed on the right of each repository card (`local`, `curated` or `mirror`, next to the source repository).

Arch Linux, Alpine Linux, OpenBSD and FreeBSD repositories can only be mirrored.

To create a repository of each type, see [Operations on repositories](/usage/operations/).

!!! info "Curated repositories were named mirror repositories before 6.2.0"
    Before version `6.2.0`, curated repositories were named *mirror repositories*. Since `6.2.0`, a *mirror* is an upstream repository copied as is, with its original metadata and signatures.


## :material-filter: Curated repositories

Curated repositories are built from a [source repository](/configuration/source-repositories/): Repomanager retrieves all or only selected packages (include and exclude filters, latest versions only), then rebuilds the repository metadata and signs it with the Repomanager GPG key. Clients check packages with the Repomanager signing key.

A curated repository covers one distribution and one component (deb) or one release version (rpm). Each update creates a new snapshot, see [Update an existing curated repository](/usage/operations/#update-an-existing-curated-repository).

Curated repositories are stored in the `repomanager-repo` volume (`/home/repo` inside the container).


## :material-upload: Local repositories

Local repositories contain your own packages. They are created empty, then packages are uploaded from the web interface or the API (see [Upload package(s) in a repository](/usage/operations/#upload-packages-in-a-repository)). As for curated repositories, the metadata is rebuilt and signed by Repomanager.

Local repositories are stored in the `repomanager-repo` volume (`/home/repo` inside the container).


## :material-content-copy: Mirrors

Mirrors are meant to provide **public or internal mirrors** that clients use exactly as they would use the upstream repository. Nothing is rebuilt: metadata and signatures are the upstream ones, so clients keep checking packages with the **upstream GPG key**, not with the Repomanager signing key.

A mirror can cover several distributions (deb), repositories (arch, alpine), versions (openbsd) or versions, architectures and repositories (freebsd, or only repositories for a source repository whose repositories are at the root of its URL, such as pfSense CE) at once. Each sync creates a new snapshot, see [Sync a mirror](/usage/operations/#sync-a-mirror).

Mirrors are stored in the `repomanager-mirror` volume (`/home/mirror` inside the container). See [Standard installation](/getting-started/installation/) and [Backup and restore](/administration/backup-restore/#mirrors).

### Mirrors limitations

- deb: the `$component` variable is not supported in the source repository URL, and the `$dist` variable requires a single distribution.
- deb: installer files (`debian-installer`, udebs) are not mirrored.
- rpm: only `baseurl` source repositories are supported (no `metalink` or `mirrorlist`).
- rpm: many repositories do not sign `repomd.xml`. In this case the sync prints a warning and packages signatures are checked by clients (`gpgcheck=1`).
- rpm: packages declared with a `xml:base` attribute in the upstream metadata are downloaded by clients from that URL, not from the mirror. The sync prints a warning in this case.
- arch: most repositories, including Arch Linux official ones, do not sign their database (`<repo>.db.sig`). In this case the sync prints a note, the snapshot is labelled `Unsigned database`, and packages signatures (`.sig` files, mirrored with the packages) are checked by pacman on clients.
- arch: the `<repo>.db.tar.gz` and `<repo>.files.tar.gz` aliases of upstream mirrors are not created, pacman only uses `<repo>.db` and `<repo>.files`.
- alpine: only the apk v2 index format (`APKINDEX.tar.gz`) is supported, as used by Alpine Linux up to now. The apk v3 index format (`Packages.adb`) is not supported yet.
- alpine: the indexes signature is verified during the sync with the RSA keys of the source repository. Packages are verified by their size and the checksum of their control part, as listed in the index; apk verifies the rest of the package on clients.
- openbsd: only releases are supported, not snapshots (their packages are rebuilt with the same file names).
- openbsd: firmwares are not part of OpenBSD mirrors, `fw_update` always retrieves them from `firmware.openbsd.org`.
- openbsd: `pkg_add` lists the packages from the directory page: an `index.html` listing the files is generated in each packages directory, whatever the directory listing setting below.
- freebsd: only the repositories signed with the `fingerprints` signature type (as the official ones) can be verified during the sync. A repository signed with the `pubkey` signature type (a public key configured on clients) is mirrored with the signature check disabled, pkg verifies it on clients.
- freebsd: the indexes signature is verified with the fingerprints of the source repository. Packages are verified by their size and checksum, as listed in the index (BLAKE2s checksums cannot be computed: such packages are only verified by their size).
- freebsd: the `Latest/` directory (`pkg.pkg` used by `pkg bootstrap`, its signature and `pkg-devel.pkg`) is mirrored when the source repository provides the signature of pkg (`Latest/pkg.pkg.sig`), as the official packages repositories do. The base system repositories have no `Latest/` directory.
- freebsd: a whole repository is mirrored for each selected version and architecture, e.g. about 170 GB for the `quarterly` packages of `FreeBSD:14:amd64`. A repository missing for a version or an architecture is skipped with a note.
- freebsd: a release uses the kernel modules and the base system of its minor version (`kmods_quarterly_<minor>`, `base_release_<minor>`, e.g. `kmods_quarterly_1` for FreeBSD 15.1), as in `/etc/pkg/FreeBSD.conf`: mirror the ones of the releases of your hosts, and the ones of the next release before upgrading them. The repositories without suffix (`kmods_quarterly`, `kmods_latest`) are built for the -STABLE branch: pkg refuses them on a release built before them (`repository contains packages for wrong OS version`).
- freebsd: pfSense CE repositories are at the root of the source repository URL, a pair of repositories per pfSense version (`pfSense_v2_9_2_amd64-core` for the base system and kernel, `pfSense_v2_9_2_amd64-pfSense_v2_9_2` for the packages). Add the ones of the next pfSense version to the mirror, and update the configuration of the hosts, before upgrading them.
- freebsd: OPNsense is not supported. Its packages repositories are pkg repositories, but its updater (`opnsense-update`) also retrieves the base system and kernel sets from the same mirror (`sets/` directory, next to the packages repositories). These files are not part of a pkg repository, they have no index and their names are computed by the updater: they cannot be mirrored as is, and most OPNsense updates would fail with a mirror.
- Directory listing of `/mirror/` is disabled by default, see [Enable repository web browsing](/reference/miscellaneous/#enable-repository-web-browsing).
- Mirrors cannot be added to [host profiles](/usage/hosts/#profiles): hosts configured from a profile (e.g. with linupdate) do not get the mirrors configuration automatically, configure them with the commands of the `Install` button (see [Install a repository on a client](/usage/operations/#install-a-repository-on-a-client)).
- As mirrors may be public and heavily used, keep in mind that each access request is stored in the statistics database when statistics are enabled (requests older than one year are deleted).

<script data-goatcounter="https://repomanager.goatcounter.com/count" async src="//gc.zgo.at/count.js"></script>
