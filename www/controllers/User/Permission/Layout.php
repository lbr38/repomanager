<?php

namespace Controllers\User\Permission;

/**
 *  Permissions required to get the layout items: containers, tables, panels, charts and KPIs
 *  The tabs check the user permissions before rendering their items, but the items can also be requested directly with ajax
 *  (see ajax/general.php, ajax/chart.php and ajax/kpi.php): each item requires the same permission as the tab displaying it
 */
class Layout
{
    /**
     *  Permission required by the items, by name prefix (containers, tables and panels are named after their directory)
     *  Items matching no prefix are available to all users: they only show what the user is allowed to view (e.g. the repositories list),
     *  or check a finer permission themselves (e.g. the repositories and mirrors panels check the action in their vars file)
     */
    private const PREFIXES = [
        // Administration tabs
        'history/'       => 'admin',
        'settings/'      => 'admin',
        'status/'        => 'admin',
        'system-'        => 'admin',
        // Hosts tabs
        'host/'          => 'hosts',
        'hosts/'         => 'hosts',
        'host-'          => 'hosts',
        'hosts-'         => 'hosts',
        // Vulnerabilities tabs (vulnerabilities of the hosts packages)
        'cves/'          => 'hosts',
        'cve/'           => 'hosts',
        'cves-'          => 'hosts',
        // Tasks tabs
        'tasks/'         => 'tasks',
        // Repository statistics tab
        'repo/'          => 'view-stats',
        'stats/'         => 'view-stats',
        'repo-'          => 'view-stats',
        // Snapshot tab
        'snapshot/'      => 'browse',
        // Source repositories panels
        'repos/sources/' => 'edit-source'
    ];

    /**
     *  Check if the user is allowed to get the specified item
     *  The name must have been validated before (see isValidName()): the prefixes are compared with the name as it is
     */
    public static function allowed(string $name): bool
    {
        foreach (self::PREFIXES as $prefix => $permission) {
            if (!str_starts_with($name, $prefix)) {
                continue;
            }

            return match ($permission) {
                'admin' => IS_ADMIN,
                'hosts' => Host::allowed(),
                'tasks' => Task::allowed(),
                default => Repo::allowedAction($permission)
            };
        }

        return true;
    }

    /**
     *  Check that an item name is valid: lowercase letters, numbers and hyphens, with slashes between directories
     *  A name like '/settings/users' must be refused: it does not start with the prefix of its directory, but still leads to the item file once the path is resolved
     */
    public static function isValidName(string $name): bool
    {
        return preg_match('#^[a-z0-9-]+(/[a-z0-9-]+)*$#', $name) === 1;
    }
}
