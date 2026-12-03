<?php

namespace Controllers\Repo\Source;

use Controllers\Utils\Pkg;

/**
 *  FreeBSD source repository: the root of a pkg mirror (e.g. https://pkg.freebsd.org), containing a directory per ABI (FreeBSD:<version>:<arch>)
 *  Its versions (e.g. 15), repositories (e.g. quarterly, kmods_quarterly) and architectures (e.g. amd64) can be edited (see Items)
 *
 *  The indexes are signed with RSA keys, trusted by their fingerprint: clients have the fingerprint files of the trusted keys in
 *  /usr/share/keys/pkg/trusted/ (and /usr/share/keys/pkgbase-<version>/trusted/ for the base system). These files are stored in the
 *  definition of the source repository (see Keys), and only them are used to verify its signatures.
 */
class Freebsd extends Items
{
    use Keys;

    protected const TYPE = 'freebsd';

    protected const FIELDS = [
        'versions' => 'Version',
        'repos'    => 'Repository',
        'archs'    => 'Architecture'
    ];

    // Versions have an end of life date
    protected const EOL_FIELDS = ['versions'];

    /**
     *  Check a key name: the name of the fingerprint file (e.g. pkg.freebsd.org.2013102301)
     */
    protected static function checkKeyName(string $name): void
    {
        Pkg::checkKeyName($name);
    }

    /**
     *  Check a key content: a fingerprint file (function and fingerprint of the public key)
     */
    protected static function checkKeyContent(string $content): void
    {
        Pkg::readFingerprint($content);
    }
}
