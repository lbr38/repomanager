<?php

namespace Controllers\Utils;

use Exception;
use Generator;

/**
 *  FreeBSD package repositories (pkg)
 *
 *  A repository directory contains meta.conf, the description of the repository (format, packing format of the archives, names of the
 *  index files), and index archives (e.g. packagesite.pkg, data.pkg): tar archives, compressed according to the packing format (zstd for
 *  the official repositories), containing an index file (e.g. packagesite.yaml: one JSON object per package and per line, or data: a
 *  single JSON document) and, when the repository is signed with the 'fingerprints' signature type, signatures and public keys:
 *   - <name>.sig: the RSA signature (PKCS#1 v1.5, SHA256) of the SHA256 of the index file in hexadecimal
 *   - <name>.pub: the public key (PEM) of the signer
 *  Since pkg 2, both can be prefixed with the signer type ('$PKGSIGN:rsa$')
 *
 *  A client trusts a public key if the SHA256 (or SHA512) of its content is the fingerprint of one of the files of its trusted directory
 *  (e.g. /usr/share/keys/pkg/trusted/ on FreeBSD), as pkg does a single valid signature by a trusted key is enough.
 *  Repositories signed with the 'pubkey' signature type (a 'signature' entry, verified with a public key configured on clients) are not supported.
 *
 *  The checksum of a package ('sum' field of the index) is '<type>$<encoded hash>' (e.g. '2$...': BLAKE2b-512 encoded in base32), or the
 *  SHA256 of the package in hexadecimal for older repositories (see pkg_checksum.c)
 */
class Pkg
{
    // Checksum algorithm name of the packages, as used by the downloader (see Controllers\Download\Parallel)
    public const CHECKSUM_ALGO = 'freebsd-pkg';

    // Packing formats of the index archives (packing_format of meta.conf), also the extension of an archive when there is no .pkg archive
    public const PACKING_FORMATS = ['tzst', 'txz', 'tbz', 'tgz', 'tar'];

    // Checksum types (pkg_checksum_type_t) that can be computed: hash function and encoding of the hash
    // BLAKE2s cannot be computed with PHP: the packages with such a checksum are only verified by their size
    private const CHECKSUM_TYPES = [
        0  => ['sha256', 'base32-legacy'],
        1  => ['sha256', 'hex'],
        2  => ['blake2b', 'base32-legacy'],
        7  => ['sha512', 'base32-legacy'],
        8  => ['sha512', 'hex'],
        10 => ['blake2b', 'hex'],
        12 => ['sha256', 'base32'],
        13 => ['blake2b', 'base32']
    ];

    // Alphabet of the base32 encoding of the checksums (z-base-32)
    private const BASE32_ALPHABET = 'ybndrfg8ejkmcpqxot1uwisza345h769';

    // Decompression command of an archive, by magic number (an uncompressed tar archive has none)
    private const DECOMPRESSORS = [
        "\x28\xb5\x2f\xfd"         => '/usr/bin/zstd -dc',
        "\xfd\x37\x7a\x58\x5a\x00" => '/usr/bin/xz -dc',
        "\x1f\x8b"                 => '/usr/bin/gzip -dc',
        'BZh'                      => '/usr/bin/bzip2 -dc'
    ];

    // Same limits as pkg: number and size of the signature entries of an archive
    private const MAX_SIGNATURE_ENTRIES = 8;
    private const MAX_SIGNATURE_SIZE = 1024 * 1024;

    // Maximum size of an index file (66 MB for the official repositories)
    private const MAX_INDEX_SIZE = 2 * 1024 * 1024 * 1024;

    // Prefix of the signatures and public keys giving the signer type, since pkg 2
    private const SIGNER_PREFIX = '$PKGSIGN:';

    private const CHUNK_SIZE = 1024 * 1024;

    /**
     *  Parse the content of a meta.conf file (UCL: 'key = value;' lines), return its values by key
     */
    public static function readMeta(string $content): array
    {
        $meta = [];

        foreach (preg_split('/\R/', $content) as $line) {
            if (preg_match('/^\s*([A-Za-z_]+)\s*[=:]\s*"?([^";]*)"?\s*;?\s*$/', $line, $matches)) {
                $meta[strtolower($matches[1])] = trim($matches[2]);
            }
        }

        return $meta;
    }

    /**
     *  Read an index archive: extract its index file ($member) into $outputDir and return the signatures it contains:
     *   - file: path of the extracted index file, null if the archive does not contain it
     *   - date: modification time of the index file (timestamp), when the repository was built
     *   - signatures: signatures and public keys by name ('<name>.sig' and '<name>.pub' entries): ['sig' => ..., 'pub' => ...]
     *   - pubkeySigned: true if the archive is signed with the 'pubkey' signature type ('signature' entry)
     *  $member must be a file name, without directory
     */
    public static function readIndexArchive(string $archive, string $member, string $outputDir): array
    {
        $result = ['file' => null, 'date' => null, 'signatures' => [], 'pubkeySigned' => false];
        $signatureEntries = 0;
        $archiveStream = self::openArchive($archive);
        $stream = $archiveStream['stream'];
        $longName = null;

        try {
            while (($header = self::read($stream, 512)) !== '') {
                if (strlen($header) < 512) {
                    throw new Exception('truncated archive');
                }

                // End of archive
                if (trim($header, "\0") === '') {
                    break;
                }

                $name = rtrim(substr($header, 0, 100), "\0");
                $type = $header[156];
                $size = self::entrySize($header);
                $padding = (int) (ceil($size / 512) * 512) - $size;

                // POSIX ustar prefix of long names
                if (substr($header, 257, 5) === 'ustar' and trim(substr($header, 345, 155), "\0") !== '') {
                    $name = rtrim(substr($header, 345, 155), "\0") . '/' . $name;
                }

                // Pax extended header and GNU long name: the name of the next entry
                if ($type === 'x' or $type === 'L') {
                    if ($size > self::MAX_SIGNATURE_SIZE) {
                        throw new Exception('invalid archive entry');
                    }

                    $content = self::read($stream, $size + $padding);

                    if ($type === 'L') {
                        $longName = rtrim(substr($content, 0, $size), "\0");
                    } elseif (preg_match('/^[0-9]+ path=(.*)$/m', substr($content, 0, $size), $matches)) {
                        $longName = $matches[1];
                    }
                    continue;
                }

                if ($longName !== null) {
                    $name = $longName;
                    $longName = null;
                }

                $name = preg_replace('#^\./#', '', $name);

                // Only regular files are read
                if ($type !== '0' and $type !== "\0") {
                    self::skip($stream, $size + $padding);
                    continue;
                }

                if ($name === $member) {
                    if ($result['file'] !== null) {
                        throw new Exception('duplicate entry ' . htmlspecialchars($member));
                    }

                    if ($size > self::MAX_INDEX_SIZE) {
                        throw new Exception('index file is too large');
                    }

                    $result['file'] = $outputDir . '/' . $member;
                    $result['date'] = (int) octdec(trim(substr($header, 136, 12), "\0 "));
                    self::copy($stream, $result['file'], $size);
                    self::skip($stream, $padding);
                    continue;
                }

                $isSignature = (str_ends_with($name, '.sig') or str_ends_with($name, '.pub'));

                if ($isSignature or $name === 'signature') {
                    if (++$signatureEntries > self::MAX_SIGNATURE_ENTRIES) {
                        throw new Exception('too many signature entries');
                    }

                    if ($size <= 0 or $size > self::MAX_SIGNATURE_SIZE) {
                        throw new Exception('invalid signature entry size');
                    }

                    $content = substr(self::read($stream, $size + $padding), 0, $size);

                    if ($name === 'signature') {
                        $result['pubkeySigned'] = true;
                        continue;
                    }

                    $result['signatures'][substr($name, 0, -4)][str_ends_with($name, '.sig') ? 'sig' : 'pub'] = $content;
                    continue;
                }

                self::skip($stream, $size + $padding);
            }

            // Read the end of the archive (padding blocks), so that the decompression command ends normally
            do {
                $chunk = self::read($stream, self::CHUNK_SIZE);
            } while ($chunk !== '');
        } finally {
            self::closeArchive($archiveStream);
        }

        return $result;
    }

    /**
     *  Verify the signatures of an index file (see readIndexArchive()) with the trusted fingerprints (fingerprint => key name), return the
     *  name of the key that verified a signature
     *  As pkg does: every signature must have its public key, at least one of the public keys must be trusted, and a signature made with a
     *  trusted key must be valid
     */
    public static function verifySignatures(string $file, array $signatures, array $fingerprints): string
    {
        if (empty($signatures)) {
            throw new Exception('No signature found');
        }

        $trusted = [];
        $untrusted = [];

        foreach ($signatures as $name => $signature) {
            if (empty($signature['sig'])) {
                throw new Exception('No signature for the public key ' . htmlspecialchars($name) . '.pub');
            }

            if (empty($signature['pub'])) {
                throw new Exception('No public key for the signature ' . htmlspecialchars($name) . '.sig');
            }

            $keyName = self::trustedKey(self::removeSignerPrefix($signature['pub'])[1], $fingerprints);

            if ($keyName === null) {
                $untrusted[] = '<code>' . hash('sha256', self::removeSignerPrefix($signature['pub'])[1]) . '</code>';
                continue;
            }

            $trusted[$keyName] = $signature;
        }

        if (empty($trusted)) {
            throw new Exception('No fingerprint of the source repository matches the signing key (SHA256 fingerprint ' . implode(', ', $untrusted) . '). Please add the fingerprint of the signing key to the source repository.');
        }

        foreach ($trusted as $keyName => $signature) {
            if (self::verify($file, $signature['sig'], $signature['pub'])) {
                return $keyName;
            }
        }

        throw new Exception('Invalid signature by key <code>' . htmlspecialchars(implode(', ', array_keys($trusted))) . '</code>');
    }

    /**
     *  Verify the signature of a package used by pkg bootstrap (Latest/pkg.pkg.sig: 'SIGNATURE', the signature, 'CERT', the public key
     *  and 'END' lines) with the trusted fingerprints, return the name of the key that verified it
     */
    public static function verifyBootstrapSignature(string $file, string $signatureFile, array $fingerprints): string
    {
        $content = file_get_contents($signatureFile);

        if ($content === false) {
            throw new Exception('Could not read ' . basename($signatureFile));
        }

        // As pkg bootstrap reads it: the line ending the signature is not part of it, the public key ends with its last line
        $certPosition = strpos($content, "\nCERT\n");

        if (!str_starts_with($content, "SIGNATURE\n") or $certPosition === false) {
            throw new Exception('Invalid signature file ' . basename($signatureFile));
        }

        $signature = substr($content, strlen("SIGNATURE\n"), $certPosition - strlen("SIGNATURE\n"));
        $cert = substr($content, $certPosition + strlen("\nCERT\n"));
        $endPosition = strpos("\n" . $cert, "\nEND\n");

        if ($endPosition === false) {
            throw new Exception('Invalid signature file ' . basename($signatureFile));
        }

        return self::verifySignatures($file, ['bootstrap' => ['sig' => $signature, 'pub' => substr($cert, 0, $endPosition)]], $fingerprints);
    }

    /**
     *  Return the packages of a packagesite.yaml index file (one JSON object per line), one by one
     */
    public static function readPackagesite(string $path): Generator
    {
        $file = fopen($path, 'r');

        if ($file === false) {
            throw new Exception('Could not open ' . basename($path));
        }

        try {
            while (($line = fgets($file)) !== false) {
                $line = trim($line);

                if ($line === '') {
                    continue;
                }

                $package = json_decode($line, true);

                if (!is_array($package)) {
                    throw new Exception('Invalid package entry in ' . basename($path));
                }

                yield $package;
            }
        } finally {
            fclose($file);
        }
    }

    /**
     *  Return the packages of a data index file (a JSON document with a 'packages' list)
     */
    public static function readData(string $path): Generator
    {
        $content = file_get_contents($path);

        if ($content === false) {
            throw new Exception('Could not read ' . basename($path));
        }

        $data = json_decode($content, true);
        unset($content);

        if (!is_array($data) or !isset($data['packages']) or !is_array($data['packages'])) {
            throw new Exception('Invalid index ' . basename($path));
        }

        foreach ($data['packages'] as $package) {
            if (is_array($package)) {
                yield $package;
            }
        }
    }

    /**
     *  Return true if the checksum of a package ('sum' field of the index) can be verified
     */
    public static function isSupportedChecksum(string $sum): bool
    {
        return self::parseChecksum($sum) !== null;
    }

    /**
     *  Return true if the file matches the checksum of a package ('sum' field of the index)
     */
    public static function verifyChecksum(string $path, string $sum): bool
    {
        $checksum = self::parseChecksum($sum);

        if ($checksum === null) {
            throw new Exception('Unsupported checksum type');
        }

        [$function, $encoding, $expected] = $checksum;

        $digest = self::hashFile($function, $path);

        if ($encoding == 'hex') {
            return hash_equals(strtolower($expected), bin2hex($digest));
        }

        return hash_equals($expected, $encoding == 'base32' ? self::base32($digest) : self::base32Legacy($digest));
    }

    /**
     *  Check a key name: the name of the fingerprint file in the trusted directory of clients (e.g. pkg.freebsd.org.2013102301)
     */
    public static function checkKeyName(string $name): void
    {
        if ($name === '' or str_starts_with($name, '.') or !Validate::alphaNumericHyphen($name, ['.'])) {
            throw new Exception('Invalid key name ' . htmlspecialchars($name) . ', it must be the name of the fingerprint file (e.g. pkg.freebsd.org.2013102301)');
        }
    }

    /**
     *  Read a fingerprint file, as installed in the trusted directory of clients (function: "sha256" and fingerprint: "<hash>" lines),
     *  return the hash function and the fingerprint (lowercase)
     */
    public static function readFingerprint(string $content): array
    {
        $values = self::readMeta($content);
        $function = strtolower($values['function'] ?? '');
        $fingerprint = strtolower($values['fingerprint'] ?? '');
        $lengths = ['sha256' => 64, 'sha512' => 128];

        if (!isset($lengths[$function]) or strlen($fingerprint) != $lengths[$function] or !ctype_xdigit($fingerprint)) {
            throw new Exception('Invalid fingerprint file, a file with function: "sha256" and fingerprint: "..." lines is expected, the fingerprint being the SHA256 of the public key (as in /usr/share/keys/pkg/trusted/ on FreeBSD)');
        }

        return ['function' => $function, 'fingerprint' => $fingerprint];
    }

    /**
     *  Return the trusted fingerprints of fingerprint files (key name => content), as fingerprint => key name
     *  An invalid fingerprint file is ignored
     */
    public static function getFingerprints(array $keys): array
    {
        $fingerprints = [];

        foreach ($keys as $name => $content) {
            try {
                $fingerprints[self::readFingerprint($content)['fingerprint']] = $name;
            } catch (Exception $e) {
                continue;
            }
        }

        return $fingerprints;
    }

    /**
     *  Return the name of the key trusting a public key: its SHA256 or SHA512 is one of the trusted fingerprints, null otherwise
     */
    private static function trustedKey(string $publicKey, array $fingerprints): string|null
    {
        foreach (['sha256', 'sha512'] as $function) {
            $fingerprint = hash($function, $publicKey);

            if (isset($fingerprints[$fingerprint])) {
                return $fingerprints[$fingerprint];
            }
        }

        return null;
    }

    /**
     *  Verify a signature made with a public key: pkg signs the SHA256 of the file in hexadecimal
     */
    private static function verify(string $file, string $signature, string $publicKey): bool
    {
        [$signatureType, $signature] = self::removeSignerPrefix($signature);
        [$keyType, $publicKey] = self::removeSignerPrefix($publicKey);

        if ($signatureType !== 'rsa' or $keyType !== 'rsa') {
            throw new Exception('Unsupported signature type ' . htmlspecialchars($signatureType !== 'rsa' ? $signatureType : $keyType) . ', only RSA signatures are supported');
        }

        $key = openssl_pkey_get_public($publicKey);

        if ($key === false) {
            throw new Exception('Invalid public key in the index archive');
        }

        $hash = hash_file('sha256', $file);

        if ($hash === false) {
            throw new Exception('Could not read ' . basename($file));
        }

        $result = openssl_verify($hash, $signature, $key, OPENSSL_ALGO_SHA256);

        if ($result === -1 or $result === false) {
            throw new Exception('Could not verify the signature: ' . htmlspecialchars((string) openssl_error_string()));
        }

        return $result === 1;
    }

    /**
     *  Return the signer type and the data of a signature or a public key, without the '$PKGSIGN:<type>$' prefix (RSA without prefix)
     */
    private static function removeSignerPrefix(string $data): array
    {
        if (str_starts_with($data, self::SIGNER_PREFIX)) {
            $end = strpos($data, '$', strlen(self::SIGNER_PREFIX));

            // Malformed prefix: read as if there was no prefix, as pkg does
            if ($end !== false) {
                return [substr($data, strlen(self::SIGNER_PREFIX), $end - strlen(self::SIGNER_PREFIX)), substr($data, $end + 1)];
            }
        }

        return ['rsa', $data];
    }

    /**
     *  Return the hash function, the encoding and the expected hash of a checksum, null if it cannot be verified
     */
    private static function parseChecksum(string $sum): array|null
    {
        // Older repositories: SHA256 in hexadecimal, without type
        if (!str_contains($sum, '$')) {
            return (strlen($sum) == 64 and ctype_xdigit($sum)) ? ['sha256', 'hex', $sum] : null;
        }

        [$type, $hash] = explode('$', $sum, 2);

        if (!ctype_digit($type) or !isset(self::CHECKSUM_TYPES[(int) $type]) or $hash === '') {
            return null;
        }

        return array_merge(self::CHECKSUM_TYPES[(int) $type], [$hash]);
    }

    /**
     *  Return the binary hash of a file, BLAKE2b-512 is computed with libsodium (not provided by the hash extension)
     */
    private static function hashFile(string $function, string $path): string
    {
        if ($function != 'blake2b') {
            $digest = hash_file($function, $path, true);

            if ($digest === false) {
                throw new Exception('Could not read ' . basename($path));
            }

            return $digest;
        }

        $file = fopen($path, 'rb');

        if ($file === false) {
            throw new Exception('Could not read ' . basename($path));
        }

        try {
            $state = sodium_crypto_generichash_init('', SODIUM_CRYPTO_GENERICHASH_BYTES_MAX);

            while (($chunk = fread($file, self::CHUNK_SIZE)) !== false and $chunk !== '') {
                sodium_crypto_generichash_update($state, $chunk);
            }
        } finally {
            fclose($file);
        }

        return sodium_crypto_generichash_final($state, SODIUM_CRYPTO_GENERICHASH_BYTES_MAX);
    }

    /**
     *  Encode a hash in base32 (z-base-32 alphabet), most significant bits first (*_ZBASE32 checksum types)
     */
    private static function base32(string $data): string
    {
        $output = '';
        $buffer = 0;
        $bits = 0;

        foreach (unpack('C*', $data) as $byte) {
            $buffer = (($buffer << 8) | $byte) & 0xFFFF;
            $bits += 8;

            while ($bits >= 5) {
                $bits -= 5;
                $output .= self::BASE32_ALPHABET[($buffer >> $bits) & 0x1F];
            }
        }

        if ($bits > 0) {
            $output .= self::BASE32_ALPHABET[($buffer << (5 - $bits)) & 0x1F];
        }

        return $output;
    }

    /**
     *  Encode a hash in base32 (z-base-32 alphabet), least significant bits first, as the historical encoding of pkg (*_BASE32 checksum types)
     */
    private static function base32Legacy(string $data): string
    {
        $output = '';
        $buffer = 0;
        $bits = 0;

        foreach (unpack('C*', $data) as $byte) {
            $buffer |= $byte << $bits;
            $bits += 8;

            while ($bits >= 5) {
                $output .= self::BASE32_ALPHABET[$buffer & 0x1F];
                $buffer >>= 5;
                $bits -= 5;
            }
        }

        if ($bits > 0) {
            $output .= self::BASE32_ALPHABET[$buffer & 0x1F];
        }

        return $output;
    }

    /**
     *  Return the size of a tar entry from its header (octal, or base-256 for large entries)
     */
    private static function entrySize(string $header): int
    {
        $field = substr($header, 124, 12);

        if ((ord($field[0]) & 0x80) != 0) {
            $size = 0;

            for ($i = 1; $i < 12; $i++) {
                $size = ($size << 8) | ord($field[$i]);
            }

            return $size;
        }

        return (int) octdec(trim($field, "\0 "));
    }

    /**
     *  Open an archive for reading, uncompressed according to its magic number
     */
    private static function openArchive(string $path): array
    {
        $file = fopen($path, 'rb');

        if ($file === false) {
            throw new Exception('Could not open ' . basename($path));
        }

        $magic = (string) fread($file, 6);
        fclose($file);

        foreach (self::DECOMPRESSORS as $signature => $command) {
            if (str_starts_with($magic, $signature)) {
                $stream = popen($command . ' ' . escapeshellarg($path) . ' 2>/dev/null', 'r');

                if ($stream === false) {
                    throw new Exception('Could not uncompress ' . basename($path));
                }

                return ['stream' => $stream, 'compressed' => true, 'path' => $path];
            }
        }

        $stream = fopen($path, 'rb');

        if ($stream === false) {
            throw new Exception('Could not open ' . basename($path));
        }

        return ['stream' => $stream, 'compressed' => false, 'path' => $path];
    }

    /**
     *  Close an archive opened with openArchive()
     */
    private static function closeArchive(array $archive): void
    {
        if (!$archive['compressed']) {
            fclose($archive['stream']);
            return;
        }

        if (pclose($archive['stream']) != 0) {
            throw new Exception('Could not uncompress ' . basename($archive['path']));
        }
    }

    /**
     *  Read $length bytes from a stream (less at the end of the stream)
     */
    private static function read($stream, int $length): string
    {
        $data = '';

        while (strlen($data) < $length) {
            $chunk = fread($stream, min(self::CHUNK_SIZE, $length - strlen($data)));

            if ($chunk === false or $chunk === '') {
                break;
            }

            $data .= $chunk;
        }

        return $data;
    }

    /**
     *  Skip $length bytes of a stream
     */
    private static function skip($stream, int $length): void
    {
        while ($length > 0) {
            $chunk = self::read($stream, min(self::CHUNK_SIZE, $length));

            if ($chunk === '') {
                throw new Exception('truncated archive');
            }

            $length -= strlen($chunk);
        }
    }

    /**
     *  Copy $length bytes of a stream to a file
     */
    private static function copy($stream, string $path, int $length): void
    {
        $output = fopen($path, 'wb');

        if ($output === false) {
            throw new Exception('Could not open ' . $path . ' for writing');
        }

        try {
            while ($length > 0) {
                $chunk = self::read($stream, min(self::CHUNK_SIZE, $length));

                if ($chunk === '') {
                    throw new Exception('truncated archive');
                }

                if (fwrite($output, $chunk) === false) {
                    throw new Exception('Could not write ' . $path);
                }

                $length -= strlen($chunk);
            }
        } finally {
            fclose($output);
        }
    }
}
