## Repository statistics

To enable repository **statistics and metrics**, see the `ENABLE REPOSITORIES STATISTICS` parameter in the [Statistics](/configuration/settings/#statistics) section from the **SETTINGS** tab.

From the **REPOSITORIES** tab:

**Step 1:** Locate the repository for which you want to visualize statistics.

**Step 2:** Click on the ``Release version`` or ``Distribution / Component`` of the repository, or on the name of a mirror, to access the statistics page: snapshots timeline and size, accesses over time by environment, access requests and top IP addresses.

The IP address of an access is the one of the client. Behind a reverse proxy, the proxy must be trusted by Repomanager (see the ``TRUSTED_PROXIES`` environment variable in [installation](/getting-started/installation/)), otherwise all the accesses are counted with the IP address of the proxy.

[![Repository statistics](https://assets.repomanager.net/repomanager/6.2.0/usage/stats-monitoring/view-stats.png)](https://assets.repomanager.net/repomanager/6.2.0/usage/stats-monitoring/view-stats.png)

For mirrors, the accesses of apt, dnf/yum, pacman, apk, OpenBSD (`pkg_add`, `syspatch`, `sysupgrade`) and FreeBSD (`pkg`) clients to the environments of the mirror are counted. As mirrors may be public and heavily used, keep in mind that each access request is stored in the statistics database (requests older than one year are deleted).

<script data-goatcounter="https://repomanager.goatcounter.com/count" async src="//gc.zgo.at/count.js"></script>
