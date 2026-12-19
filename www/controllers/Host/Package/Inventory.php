<?php

namespace Controllers\Host\Package;

/**
 *  Current inventory of the packages installed on a host, as sent by the linupdate agent
 *  It is replaced by each inventory sent by the host, and is used to scan the packages of the host for vulnerabilities
 */
class Inventory
{
    private $model;
    private $hostId;

    public function __construct(int $hostId)
    {
        $this->model = new \Models\Host\Package\Inventory($hostId);
        $this->hostId = $hostId;
    }

    /**
     *  Replace the inventory by the packages sent by the host (OS family of the host: Debian or Redhat)
     *  linupdate >= 3.18.0 sends the details of each package ('full' format), older versions only their name and version ('legacy')
     *  An empty list is ignored: the current inventory is kept
     */
    public function set(array $packages, string $osFamily) : void
    {
        $inventory = [];
        $format = 'legacy';

        foreach ($packages as $package) {
            $package = self::parse($package, $osFamily);

            if ($package === null) {
                continue;
            }

            if ($package['format'] == 'full') {
                $format = 'full';
            }

            $inventory[] = $package;
        }

        if (empty($inventory)) {
            return;
        }

        $this->model->replace($inventory, $format);

        // The packages of the host are scanned again for vulnerabilities
        \Controllers\Cve\Scan\Scan::queue($this->hostId);
    }

    /**
     *  Return the information of the current inventory: Format (full, legacy), Date and Time it has been received
     *  Empty if no inventory has been received since Repomanager 6.5.0
     */
    public function getInfo() : array
    {
        return $this->model->getInfo();
    }

    /**
     *  Return the packages of the current inventory, sorted by name
     */
    public function get() : array
    {
        return $this->model->get();
    }

    /**
     *  Return a package sent by the host as it is stored in the inventory, null if its name or version is missing
     *  Format of the package: 'full' if it comes with its details (linupdate >= 3.18.0), 'legacy' otherwise
     *  - deb: a package of a foreign architecture is named 'name:arch', the architecture of the others is unknown in the legacy format
     *  - rpm: the version is '[epoch:]version-release.arch', the architecture is removed from it
     */
    public static function parse(mixed $package, string $osFamily) : array|null
    {
        if (!is_array($package)) {
            return null;
        }

        // Values are stored as sent by the host (they are escaped when printed)
        $value = fn (string $key) => (isset($package[$key]) and is_scalar($package[$key])) ? trim((string) $package[$key]) : '';

        $name    = $value('name');
        $version = $value('version');
        $arch    = $value('arch');

        if ($name === '' or $version === '') {
            return null;
        }

        // The details of the package come with the architecture, then the vendor (rpm) or the maintainer (deb)
        $full = array_key_exists('arch', $package);
        $rpm  = $full ? array_key_exists('vendor', $package) : $osFamily == 'Redhat';

        if ($rpm) {
            if ($arch !== '' and str_ends_with($version, '.' . $arch)) {
                $version = substr($version, 0, -strlen('.' . $arch));
            } elseif ($arch === '' and preg_match('/^(.+-.+)\.([^.]+)$/', $version, $matches)) {
                // Legacy format: the architecture is the last part of the version
                $version = $matches[1];
                $arch = $matches[2];
            }
        } elseif (str_contains($name, ':')) {
            // Package of a foreign architecture, e.g. libc6:i386 (a deb package name cannot contain a colon)
            [$name, $nameArch] = explode(':', $name, 2);

            if ($arch === '') {
                $arch = $nameArch;
            }
        }

        return [
            'format'           => $full ? 'full' : 'legacy',
            'name'             => $name,
            'arch'             => $arch,
            'version'          => $version,
            'source_name'      => $value('source_name'),
            'source_version'   => $value('source_version'),
            'maintainer'       => $value('maintainer'),
            'vendor'           => $value('vendor'),
            'modularity_label' => $value('modularity_label')
        ];
    }
}
