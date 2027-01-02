Operations are made from the **REPOSITORIES** tab, where repositories of all types are listed together. See [Repository types](/usage/repository-types/) for the differences between curated repositories, local repositories and mirrors.

Available operations by repository type:

| Operation | Curated | Local | Mirror |
|---|---|---|---|
| Create | Yes | Yes | Yes |
| [Update](#update-an-existing-curated-repository) / [Sync](#sync-a-mirror) | Update | Update | Sync |
| [Edit properties](#edit-repository-properties) | Yes | Yes | Yes |
| [Rename](#rename-a-repository) | Yes | Yes | No |
| [Point](#point-an-environment-to-a-snapshot) or [remove](#remove-an-environment) an environment | Yes | Yes | Yes |
| [Duplicate](#duplicate-a-repository) | Yes | Yes | No |
| [Delete a snapshot](#delete-a-repository-snapshot) | Yes | Yes | Yes |
| [Browse content](#browse-repository-content) | Yes | Yes | Yes |
| [Upload](#upload-packages-in-a-repository) or [delete](#delete-packages-from-a-repository) packages | Yes | Yes | No, snapshots are read-only |
| [Rebuild metadata](#rebuild-repository-metadata) | Yes | Yes | No, upstream metadata are kept |
| [Install on a client](#install-a-repository-on-a-client) | Yes | Yes | Yes |

## :material-plus-circle: Create a curated repository

From the **REPOSITORIES** tab:

**Step 1:** You must first add one or more source repositories to get packages from. See [Source repositories](/configuration/source-repositories/).

**Step 2:** Click the ``Create a new repository`` button to show the **NEW REPOSITORY** panel.

[![Create a curated repository](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/create-new-repository-btn.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/create-new-repository-btn.png)

**Step 3:** Select ``Curated`` as the repository type then complete all the required fields.

[![Create a curated repository](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/create-new-repository.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/create-new-repository.png)

**Step 4:** Click the `Execute now` button to launch the sync task.

!!! info
    The `REPOSITORY NAME` field is optional. If none is specified, the repository will have the same name as the source repository (e.g., if the source repository is named `nginx`, then the curated repository will also be named `nginx`).


## :material-plus-circle: Create a local repository

From the **REPOSITORIES** tab:

**Step 1:** Click the ``Create a new repository`` button to show the **NEW REPOSITORY** panel.

[![Create a local repository](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/create-new-repository-btn.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/create-new-repository-btn.png)

**Step 2:** Select ``Local`` as the repository type then complete all the required fields.

[![Create a local repository](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/create-new-local-repository.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/create-new-local-repository.png)

**Step 3:** Click the `Execute now` button to launch the repository creation task.

!!! info
    Local repositories are always empty when created. You must then add your own `rpm` or `deb` packages by uploading them. See [Upload package(s) in a repository](#upload-packages-in-a-repository).


## :material-plus-circle: Create a mirror

From the **REPOSITORIES** tab:

**Step 1:** Add the source repository to mirror from, if not already done. See [Source repositories](/configuration/source-repositories/). Import its GPG key (or its RSA keys for an alpine source repository, its signify keys for an openbsd one, its fingerprints for a freebsd one) if you want the upstream signature to be checked during the sync.

**Step 2:** Click the ``Create a new repository`` button, select ``Mirror`` as the repository type (Arch Linux, Alpine Linux, OpenBSD and FreeBSD repositories can only be mirrored, selecting the `arch`, `alpine`, `openbsd` or `freebsd` package type opens the mirror form directly) and fill in the form:

- **Name**: deb, rpm, arch, alpine, openbsd and freebsd mirrors are separated, mirrors of different package types can have the same name.
- **Source repository**.
- deb: the **distribution(s)** and the **components** to mirror. All selected distributions are mirrored together in the same tree and share the same `pool`, as upstream: clients select the distribution in their `sources.list` (see [Install a repository on a client](#install-a-repository-on-a-client)). The selected components are mirrored for each distribution. To manage distributions separately (different environments or sync schedules), create one mirror per distribution.
- rpm: the **release version**, which replaces `$releasever` in the source repository URL. Several mirrors can have the same name with different release versions (e.g. `nginx` for release versions `9` and `10`), they are published under `https://<FQDN>/mirror/rpm/<name>/<release version>/`.
- arch: the **repositories** to mirror (e.g. `core`, `extra`), which replace `$repo` in the source repository URL. All selected repositories are mirrored together, each one under `<repository>/os/<architecture>/`, as on Arch Linux mirrors.
- alpine: the **branch** (e.g. `v3.24`, `edge`), which replaces `$branch` in the source repository URL, and the **repositories** to mirror (e.g. `main`, `community`), which replace `$repo`. A mirror contains one branch: several mirrors can have the same name with different branches, they are published under `https://<FQDN>/mirror/alpine/<name>/<branch>/`. All selected repositories are mirrored together, each one under `<repository>/<architecture>/`. The branch and the repositories are only required if the source repository URL contains `$branch` and `$repo`: a source repository without them (e.g. Amazon Corretto) is mirrored as a single repository, clients use the mirror URL directly. A mirror without branch cannot have the same name as a mirror with a branch.
- openbsd: the **version(s)** to mirror (e.g. `7.9`, `8.0`) and the **content** of each version: packages and their updates (`pkg_add`), binary patches (`syspatch`), install sets (`sysupgrade`, network installs) and sources, all selected by default. All selected versions are mirrored together in the same tree, as on the official mirrors: clients set the mirror URL in `/etc/installurl`, and `sysupgrade` finds the next version in it. A client tool can only use the mirror if its content is mirrored. Versions, content and architectures can be edited later, see [Edit repository properties](#edit-repository-properties).
- freebsd: the **version(s)** to mirror (major versions, e.g. `14`, `15`) and the **repositories** of each version (e.g. `quarterly` for the packages, `kmods_quarterly_1` and `base_release_1` for the kernel modules and base system of FreeBSD 15.1: as in `/etc/pkg/FreeBSD.conf`, a release uses the ones of its minor version, the repositories without suffix are built for -STABLE). All selected versions and architectures are mirrored together in the same tree, as on pkg.FreeBSD.org: a directory per ABI (`FreeBSD:15:amd64/quarterly/`...), so that clients keep `${ABI}` in their repositories URL. A repository that does not exist for a version or an architecture is skipped with a note, the sync fails if a repository exists for none of them. Versions, repositories and architectures can be edited later, see [Edit repository properties](#edit-repository-properties).
    A source repository without versions nor architectures (e.g. pfSense CE) has its repositories at the root of its URL: only its **repositories** are selected (e.g. `pfSense_v2_9_2_amd64-core` and `pfSense_v2_9_2_amd64-pfSense_v2_9_2` for pfSense CE 2.9.2), they are mirrored at the root of the snapshot, with the same layout.
- **Architecture(s)** to mirror.
- **Check GPG signatures**: check the upstream signature with the GPG keys imported in Repomanager (recommended). For alpine mirrors, the indexes signature is checked with the RSA keys of the source repository. For openbsd mirrors, the files lists signature (`SHA256.sig`) is checked with the signify keys of the source repository. For freebsd mirrors, the indexes signature (`packagesite.pkg`, `data.pkg`) is checked with the fingerprints of the source repository, as pkg does.
- **Environment(s)**: optional, environments make the snapshot available to clients.
- **Description**, **tags**, **snapshots retention** and **group**: optional, as for other repository types. See [Edit repository properties](#edit-repository-properties).

[![Create a mirror](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/create-new-mirror.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/create-new-mirror.png)

**Step 3:** Click the `Execute now` button to launch the sync task.

??? note "How architectures are handled"
    - **deb**: only the indices and packages of the selected architectures are retrieved. `all` packages are always included. Select `src` to also mirror source packages.
    - **arch**: each selected architecture replaces `$arch` in the source repository URL. `any` packages are included in each architecture repository, as upstream.
    - **alpine**: each selected architecture is appended to the source repository URL, as apk does. Packages are retrieved from the directory of their own architecture, as apk clients do (official indexes only contain packages of the index architecture).
    - **openbsd**: architectures are platforms, as named by OpenBSD (e.g. `amd64`, `arm64`). Install sets and binary patches are mirrored under the platform name, packages under the architecture name of the platform, as upstream (e.g. `packages/aarch64/` for `arm64`). Not all platforms have packages, packages updates or binary patches: the sync prints a note for each missing directory.
    - **freebsd**: architectures are named as in the ABI of clients (e.g. `amd64`, `aarch64`), each version and architecture is mirrored in its ABI directory (e.g. `FreeBSD:15:amd64/`), as upstream. Not all versions have all architectures (e.g. no `i386` packages for FreeBSD 15): the sync prints a note for each missing repository. A source repository whose repositories are at the root of its URL (e.g. pfSense CE) has no architecture: the architecture is part of the repositories names.
    - **rpm**: if the source URL contains `$basearch`, one repository per selected architecture is mirrored under `<snapshot>/<arch>/` (`src` is mirrored under `SRPMS/`). There is no `noarch` repository: `noarch` packages are included in each architecture repository. If the source URL does not contain `$basearch`, the repository is mirrored as a whole, whatever the selected architectures.


## :material-autorenew: Update an existing curated repository

From the **REPOSITORIES** tab:

**Step 1:** Select the repository snapshot from which you want to update the curated repository.

[![Select a snapshot](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-snapshot.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-snapshot.png)

**Step 2:** Click the ``Update`` button.

**Step 3:** Specify the sync parameters.

[![Update repository](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/update-repository-2.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/update-repository-2.png)

**Step 4:** Click the `Execute now` button to launch the sync task.

Each update creates a new snapshot, even if the repository has already been updated the same day. Existing snapshots are never modified:

- The update always starts from the **latest snapshot** of the repository, whatever the selected snapshot.
- Unchanged packages are **hard linked** from the latest snapshot (`REPO_DEDUPLICATION` setting), only new packages are downloaded.
- Environments only switch to the new snapshot if they are selected in the update form. The other environments keep pointing to their snapshot.
- Unused snapshots are then deleted according to the [snapshots retention](#snapshots-retention).

A local repository can be updated the same way: a new snapshot is created with the packages of the latest snapshot, packages can then be uploaded to it.

Snapshots are stored in a directory named after their date and time (e.g. `2026-11-05_192530`) and are listed with their time (e.g. `05-11-2026 19:25`). Snapshots created before 6.5.0 keep their directory named after their date only (e.g. `2026-11-05`).


## :material-autorenew: Sync a mirror

From the **REPOSITORIES** tab:

**Step 1:** Click a snapshot of each mirror to sync to select it. Several mirrors can be synced at once, selecting several snapshots of the same mirror syncs it only once.

[![Select a mirror snapshot](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-mirror-snapshot.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-mirror-snapshot.png)

**Step 2:** Click the `Sync` button.

[![Mirror actions](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/mirror-actions.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/mirror-actions.png)

Optionally select the environment(s) to switch to the new snapshot once it is complete.

[![Sync a mirror](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/sync-mirror.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/sync-mirror.png)

**Step 3:** Click the `Execute now` button to launch the sync task.

Each sync creates a new snapshot:

- Unchanged files are **hard linked** from the latest snapshot, only new files are downloaded. A new snapshot of an unchanged mirror takes almost no disk space.
- Every downloaded file is checked against the checksums of the upstream metadata.
- If the upstream repository is updated during the sync, the sync is started again (up to 3 times) so that the snapshot is always consistent.
- Files that are no longer referenced upstream are not kept in the new snapshot.
- If a sync fails, the next one resumes from the files already retrieved.

Only one sync can run at a time on a mirror.

To keep a mirror up to date, schedule a recurring sync (hourly, daily, cron...) from the same panel. See [Scheduling tasks](/usage/scheduling/).


## :material-cog: Edit repository properties

From the **REPOSITORIES** tab, click the `Edit` button on the repository card to open the **EDIT REPOSITORY PROPERTIES** panel (**EDIT MIRROR PROPERTIES** for a mirror):

[![Edit button](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/edit-repository-btn.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/edit-repository-btn.png)

- **Source repository** (curated repositories only): the source repository used by the next updates.
- **Versions**, **content** and **architectures** (openbsd mirrors only): used by the next syncs, existing snapshots are not modified. Add the next OpenBSD version to the mirror before running `sysupgrade` on clients, so that they find it under the same URL, and remove the versions that are no longer used.
- **Versions**, **repositories** and **architectures** (freebsd mirrors only): used by the next syncs, existing snapshots are not modified. Add the next FreeBSD version, or the kernel modules and base system repositories of a new release (e.g. `kmods_quarterly_2` and `base_release_2` for FreeBSD 15.2), before upgrading clients, and remove the versions that are no longer used. A mirror of a source repository whose repositories are at the root of its URL (e.g. pfSense CE) only has repositories: add the ones of the next pfSense version before upgrading clients.
- **Snapshots retention**: see [Snapshots retention](#snapshots-retention).

[![Edit repository properties](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/edit-repository.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/edit-repository.png)

The **description** and **tags** are edited from the card itself: use the `+ Description` and `+ Tags` buttons, or double-click on the existing value. The repository can be moved to another group from the `Groups` panel.

### Snapshots retention

After each task, snapshots that are not used by any environment are deleted, except the most recent ones:

- By default, the number of unused snapshots to keep is the global `RETENTION` setting (see [Settings](/configuration/settings/#global-settings)).
- The **Snapshots retention** field overrides it for a repository. Leave it empty to use the global setting.
- **Keep all snapshots** disables the deletion of unused snapshots for this repository. Disk usage will grow with each update.

The retention can be set when creating the repository, or later from the `Edit` button.

**At least one unused snapshot is always kept** (the most recent one), even if the retention is `0`: it is usually the snapshot an environment has just been switched from, clients may still be reading it. Snapshots used by an environment are never deleted.

!!! note "Disk space"
    Since 6.5.0, an update no longer replaces the snapshot of the day: each update adds a snapshot, which is kept until the retention deletes it. Unchanged packages are hard linked between snapshots (`REPO_DEDUPLICATION` setting): a new snapshot only takes the space of its new packages, and the space of a package is freed when the last snapshot containing it is deleted. Lower the retention if disk space is limited.


## :material-rename: Rename a repository

Applies to curated and local repositories.

From the **REPOSITORIES** tab:

**Step 1:** Click the `Rename` button on the repository card.

[![Rename button](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/edit-repository-btn.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/edit-repository-btn.png)

**Step 2:** Specify the new name of the repository. Only the name changes: the release version (rpm), distribution and component (deb) are kept.

[![Rename a repository](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/rename-repository.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/rename-repository.png)

**Step 3:** Click the `Execute now` button to launch the renaming task, or schedule it.

!!! info
    - The whole repository is renamed, with all its snapshots.
    - The new name must not be used by another repository with the same release version (rpm) or the same distribution and component (deb).
    - As the name is part of the repository URL, update the configuration of the clients after renaming. See [Install a repository on a client](#install-a-repository-on-a-client).


## :material-arrow-left-top: Point an environment to a snapshot

From the **REPOSITORIES** tab:

**Step 1:** Select the repository snapshot you want to point an environment to.

[![Select a snapshot](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-snapshot.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-snapshot.png)

**Step 2:** Click the ``Point an environment`` button.

**Step 3:** Specify the environment that will point to the snapshot.

[![Point environment](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/point-environment.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/point-environment.png)

**Step 4:** Click the `Execute now` button to launch the task.

!!! info
    - A protected environment cannot be pointed to a repository snapshot.
    - Snapshots of several repositories can be selected at once. For mirrors, select only one snapshot per mirror, as an environment points to one snapshot per mirror.
    - Mirror environments are switched atomically: clients never get an error during the switch.


## :material-delete: Remove an environment

From the **REPOSITORIES** tab:

**Step 1:** Select the environment(s) you want to remove from a repository snapshot. Several environments, of one or several repositories, can be selected.

[![Remove environment](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/remove-environment.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/remove-environment.png)

**Step 2:** Click the ``Remove`` button. The environment URL is no longer available to clients.

!!! info
    A protected environment cannot be removed from a repository snapshot.


## :octicons-copy-16: Duplicate a repository

Applies to curated and local repositories.

From the **REPOSITORIES** tab:

**Step 1:** Select the repository snapshot you want to duplicate.

[![Select a snapshot](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-snapshot.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-snapshot.png)

**Step 2:** Click the ``Duplicate`` button.

**Step 3:** Specify the name of the new repository that will be created from the selected repository snapshot.

The release version (rpm) or the distribution (deb) of the new repository can also be changed, e.g. to duplicate a ``9`` repository into a ``9.9`` one with the same name. The component (deb) stays the same. A curated repository is then updated from the same source repository, with its own release version or distribution: the panel warns if the selected value is not defined in the source repository, as the updates of the new repository fail if the source repository does not provide it.

[![Duplicate a repository](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/duplicate-repository.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/duplicate-repository.png)

**Step 4:** Click the `Execute now` button to launch the duplication task.

The snapshot of the new repository keeps the date and time of the duplicated snapshot.


## :material-delete: Delete a repository snapshot

From the **REPOSITORIES** tab:

**Step 1:** Select the repository snapshot(s) you want to delete.

[![Select a snapshot](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-snapshot.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-snapshot.png)

**Step 2:** Click the ``Delete`` button.

**Step 3:** Click the `Execute now` button to launch the deletion task.

!!! info
    - A snapshot having a protected environment cannot be deleted.
    - Mirrors: environments pointing to a deleted snapshot are removed with it, their URL is no longer available to clients. The mirror is deleted with its last snapshot, with its scheduled tasks. For rpm, only the selected release version is deleted.


## :octicons-browser-16: Browse repository content

From the **REPOSITORIES** tab:

**Step 1:** Locate the repository snapshot you want to explore.

**Step 2:** Click on the snapshot date to browse its content: tree structure, files search, text files (e.g. `InRelease`, `repomd.xml`) preview and files download.

[![Browse a snapshot](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/browse-snapshot.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/browse-snapshot.png)

!!! info
    Mirror snapshots are read-only: packages cannot be uploaded or deleted, and metadata cannot be rebuilt.


## :material-file-upload: Upload package(s) in a repository

Applies to curated and local repositories.

From the **REPOSITORIES** tab:

**Step 1:** Locate the repository snapshot in which you want to upload package(s).

**Step 2:** Click on the snapshot date to browse its content.

[![Browse a snapshot](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/browse-snapshot.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/browse-snapshot.png)

**Step 3:** Click on the `Upload packages` button to open the **UPLOAD PACKAGES** panel.

[![Upload packages button](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/upload-packages-btn.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/upload-packages-btn.png)

**Step 4:** Select the packages from your local computer and click the `Upload package(s)` button to upload.

[![Upload packages](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/upload-packages.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/upload-packages.png)

**Step 5:** To take the new package(s) into account and make them visible from clients, click on the `Rebuild metadata` button to open the **REBUILD METADATA** panel.

[![Rebuild repository metadata button](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/rebuild-repository-metadata-btn.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/rebuild-repository-metadata-btn.png)

**Step 6:** Choose whether to sign the repository metadata if required, then click the `Execute` button to launch the rebuild process.

[![Rebuild repository metadata](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/rebuild-repository-metadata.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/rebuild-repository-metadata.png)

!!! info
    - If you need to increase the maximum upload size, consider increasing the `MAX_UPLOAD_SIZE` value when pulling the docker image (see [Prepare the environment variables](/getting-started/installation/#prepare-the-environment-variables)).
    - A `.deb` package must contain the architecture in its name (e.g. `nginx_1.23.3-1_amd64.deb`) otherwise it will not be recognized as a valid package.<br>Valid architectures are: `amd64`, `arm64`, `armel`, `armhf`, `i386`, `mips`, `mips64el`, `mipsel`, `ppc64el`, `s390x` and `all`.
    - A snapshot having a protected environment cannot be modified.


## :material-delete: Delete package(s) from a repository

Applies to curated and local repositories.

From the **REPOSITORIES** tab:

**Step 1:** Locate the repository snapshot in which you want to delete package(s).

**Step 2:** Click on the snapshot date to browse its content.

[![Browse a snapshot](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/browse-snapshot.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/browse-snapshot.png)

**Step 3:** Use the package dropdown list to search for the package(s) you need to delete, then use the checkbox to select them.

[![Delete packages](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/delete-packages.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/delete-packages.png)


**Step 4:** Click the `Delete` button to delete the selected packages.

**Step 5:** To take the changes into account, click on the `Rebuild metadata` button to open the **REBUILD METADATA** panel.

[![Rebuild repository metadata button](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/rebuild-repository-metadata-btn.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/rebuild-repository-metadata-btn.png)

**Step 6:** Choose whether to sign the repository metadata if required, then click the `Execute` button to launch the rebuild process.

[![Rebuild repository metadata](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/rebuild-repository-metadata.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/rebuild-repository-metadata.png)

!!! info
    A snapshot having a protected environment cannot be modified.


## :material-autorenew: Rebuild repository metadata

Applies to curated and local repositories.

From the **REPOSITORIES** tab:

**Step 1:** Select the repository snapshot you wish to rebuild.

[![Select a snapshot](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-snapshot.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-snapshot.png)

**Step 2:** Click the `Rebuild` button.

**Step 3:** Choose whether to sign the repository metadata if required. Click the `Execute now` button to launch the metadata rebuilding task.

[![Rebuild repository](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/rebuild-repository.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/rebuild-repository.png)


!!! info
    A snapshot having a protected environment cannot be rebuilt.


## :material-progress-clock: Follow a task

Every operation is executed by a task. From the **TASKS** tab, click on a task to display its steps and the log of each step (e.g. one line per package).

While the task is running, its page is updated every second:

- The running step is unfolded on its latest lines. It is folded once completed, unless it has failed.
- Scroll up in the log of the running step to read its previous lines: the updates are paused, and they are resumed once you scroll back down to the end of the log.
- Use the pause button, at the bottom right of the page, to pause the updates until you click on it again: the new lines are then only loaded when you scroll down. This choice is kept for the next tasks.

A step with more than 30 lines has a search field and labels above its lines:

- **Search**: type a package name, or part of it. If several words are typed, they must all be found, in any order.
- **Labels**: number of packages `downloaded`, `reused` (already retrieved, e.g. in the previous snapshot) or `ignored`, and number of `warnings` and `errors`. Click on a label to only display the corresponding lines, and click on it again to display all of them.


## :material-download: Install a repository on a client

Once a repository has been created, you can install it on a client to make it available for package installation.

From the **REPOSITORIES** tab:

**Step 1:** Select the repository snapshot(s) you wish to install.

[![Select a snapshot](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-snapshot.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/select-snapshot.png)

**Step 2:** Click the `Install` button. 

**Step 3:** Specify an environment to generate the installation command lines for.

[![Select a snapshot](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/install-repository.png)](https://assets.repomanager.net/repomanager/6.0.0/usage/operations/install-repository.png)

**Step 4:** Copy the command lines and paste them into your client terminal console.

### Mirrors

Clients use the mirror URL of an environment, and the **upstream GPG key** (not the Repomanager signing key). The `Install` panel also lists the GPG key fingerprints declared in the source repository, the key must be trusted on the host.

[![Install a mirror](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/install-mirror.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/operations/install-mirror.png)

=== "deb"

    Example for a `debian` mirror of the `bookworm`, `bookworm-updates`, `trixie` and `trixie-updates` distributions, `main` component, on the `prod` environment. All distributions are available under the same URL, as upstream:

    ```
    # Debian 12 hosts
    deb [signed-by=/usr/share/keyrings/debian-archive-keyring.gpg] https://<FQDN>/mirror/deb/debian/prod bookworm main
    deb [signed-by=/usr/share/keyrings/debian-archive-keyring.gpg] https://<FQDN>/mirror/deb/debian/prod bookworm-updates main

    # Debian 13 hosts
    deb [signed-by=/usr/share/keyrings/debian-archive-keyring.gpg] https://<FQDN>/mirror/deb/debian/prod trixie main
    deb [signed-by=/usr/share/keyrings/debian-archive-keyring.gpg] https://<FQDN>/mirror/deb/debian/prod trixie-updates main
    ```

    The distributions and components are the same as upstream.

=== "rpm"

    Example for `rocky-baseos` mirrors of release versions `9` and `10`, whose source URL contains `$basearch`, on the `prod` environment. As the release version is part of the URL, the same file can be used on all hosts, `dnf` replaces `$releasever` with the version of the host:

    ```ini
    [rocky-baseos-mirror]
    name=Rocky Linux BaseOS (mirror)
    baseurl=https://<FQDN>/mirror/rpm/rocky-baseos/$releasever/prod/$basearch
    gpgcheck=1
    gpgkey=file:///etc/pki/rpm-gpg/RPM-GPG-KEY-Rocky-$releasever
    enabled=1
    ```

    If the source URL does not contain `$basearch`, remove `/$basearch` from `baseurl`.

=== "arch"

    Example for an `archlinux` mirror of the `core`, `extra` and `multilib` repositories, `x86_64` architecture, on the `prod` environment. Whatever the layout of the source repository URL, the mirror always has the layout of Arch Linux mirrors, so the same `Server` line is used for all repositories, in `/etc/pacman.d/mirrorlist`:

    ```
    Server = https://<FQDN>/mirror/arch/archlinux/prod/$repo/os/$arch
    ```

    Or directly in `/etc/pacman.conf` for third-party repositories:

    ```ini
    [chaotic-aur]
    Server = https://<FQDN>/mirror/arch/chaotic-aur/prod/$repo/os/$arch
    ```

    Packages are checked by pacman with the upstream keyring, as usual (e.g. `archlinux-keyring`, `chaotic-keyring`).

=== "alpine"

    Example for an `alpine` mirror of the `v3.24` branch, `main` and `community` repositories, on the `prod` environment. Each repository is a line of `/etc/apk/repositories`, apk appends the architecture of the host to it:

    ```
    https://<FQDN>/mirror/alpine/alpine/v3.24/prod/main
    https://<FQDN>/mirror/alpine/alpine/v3.24/prod/community
    ```

    The indexes are checked by apk with the upstream RSA keys, installed in `/etc/apk/keys/` (the official Alpine Linux keys are installed by the `alpine-keys` package). The `Install` button also gives the commands to install the keys of the source repository.

=== "openbsd"

    Example for an `openbsd` mirror on the `prod` environment. The mirror URL replaces the one of `/etc/installurl`, as for an official mirror:

    ```
    echo 'https://<FQDN>/mirror/openbsd/openbsd/prod' > /etc/installurl
    ```

    `pkg_add`, `syspatch` and `sysupgrade` then use the mirror, according to its content. `sysupgrade` looks for the next OpenBSD version in the mirror: add it to the mirror versions beforehand (see [Edit repository properties](#edit-repository-properties)), `/etc/installurl` does not change. Packages, binary patches and install sets are checked with the upstream signify keys, installed in `/etc/signify/` by the base system. Firmwares are not part of OpenBSD mirrors: `fw_update` retrieves them from `firmware.openbsd.org`.

=== "freebsd"

    Example for a `freebsd` mirror of the FreeBSD 14 and 15 versions, with the `quarterly`, `kmods_quarterly_1` and `kmods_quarterly_5` repositories (packages, kernel modules of FreeBSD 15.1 and 14.5) on the `prod` environment. The mirror has the layout of pkg.FreeBSD.org: a repository is `<mirror URL>/${ABI}/<repository>`, pkg replaces `${ABI}` with the ABI of the host (e.g. `FreeBSD:15:amd64`), so the same configuration is used for every architecture.

    The official repositories are already declared in `/etc/pkg/FreeBSD.conf`: declaring a repository again with the same name only replaces the given settings, here its URL, with the signature settings of `FreeBSD.conf` in case the FreeBSD version of the host does not declare it (e.g. `FreeBSD-kmods` before FreeBSD 14.4). They stay enabled or disabled. As in `FreeBSD.conf`, a release uses the kernel modules and base system of its minor version: pkg replaces `${VERSION_MINOR}` with the minor version of the host. Their name depends on the FreeBSD version of the host:

    ```
    # FreeBSD 15.1 hosts
    mkdir -p /usr/local/etc/pkg/repos
    cat << 'EOF' > /usr/local/etc/pkg/repos/repomanager-freebsd.conf
    FreeBSD-ports: { url: "https://<FQDN>/mirror/freebsd/freebsd/prod/${ABI}/quarterly", mirror_type: "none", signature_type: "fingerprints", fingerprints: "/usr/share/keys/pkg" }
    FreeBSD-ports-kmods: { url: "https://<FQDN>/mirror/freebsd/freebsd/prod/${ABI}/kmods_quarterly_${VERSION_MINOR}", mirror_type: "none", signature_type: "fingerprints", fingerprints: "/usr/share/keys/pkg" }
    EOF

    # FreeBSD 14.5 hosts
    mkdir -p /usr/local/etc/pkg/repos
    cat << 'EOF' > /usr/local/etc/pkg/repos/repomanager-freebsd.conf
    FreeBSD: { url: "https://<FQDN>/mirror/freebsd/freebsd/prod/${ABI}/quarterly", mirror_type: "none", signature_type: "fingerprints", fingerprints: "/usr/share/keys/pkg" }
    FreeBSD-kmods: { url: "https://<FQDN>/mirror/freebsd/freebsd/prod/${ABI}/kmods_quarterly_${VERSION_MINOR}", mirror_type: "none", signature_type: "fingerprints", fingerprints: "/usr/share/keys/pkg" }
    EOF
    ```

    Then run `pkg update -f`. The here-document is quoted (`'EOF'`) so that the shell does not replace `${ABI}`. The indexes are checked by pkg with the fingerprints of the FreeBSD keys, installed in `/usr/share/keys/` by the base system: nothing to install. The `Install` button lists the minor versions available in the mirror for each version. For the base system of the FreeBSD 15 releases (`FreeBSD-base`, `base_release_<minor>`), it sets the fingerprints directory of the keys signing it (`/usr/share/keys/pkgbase-${VERSION_MAJOR}`); FreeBSD 14 has no official base system repository, its `base_*` repositories are listed as other repositories.

    For pfSense CE (e.g. a mirror of the `pfSense_v2_9_2_amd64-core` and `pfSense_v2_9_2_amd64-pfSense_v2_9_2` repositories), the repositories of `/usr/local/etc/pkg/repos/pfSense.conf` are declared again in a file read after it (pkg reads these files in alphabetical order), only their URL is replaced:

    ```
    # pfSense 2.9.2 (amd64) hosts
    mkdir -p /usr/local/etc/pkg/repos
    cat << 'EOF' > /usr/local/etc/pkg/repos/zz-repomanager-pfsense.conf
    pfSense-core: { url: "https://<FQDN>/mirror/freebsd/pfsense/prod/pfSense_v2_9_2_amd64-core", mirror_type: "none", signature_type: "fingerprints", fingerprints: "/usr/local/share/pfSense/keys/pkg" }
    pfSense: { url: "https://<FQDN>/mirror/freebsd/pfsense/prod/pfSense_v2_9_2_amd64-pfSense_v2_9_2", mirror_type: "none", signature_type: "fingerprints", fingerprints: "/usr/local/share/pfSense/keys/pkg" }
    EOF
    ```

    The URL of these repositories contains the pfSense version: before upgrading a host, add the repositories of the next version to the mirror and update this file. For a third-party source repository, the `Install` button gives a complete repository declaration and the commands to install the fingerprints of the source repository in `/usr/local/etc/pkg/fingerprints/<source>/trusted/`.

Mirrors cannot be added to [host profiles](/usage/hosts/#profiles), see [Mirrors limitations](/usage/repository-types/#mirrors-limitations).

<script data-goatcounter="https://repomanager.goatcounter.com/count" async src="//gc.zgo.at/count.js"></script>
