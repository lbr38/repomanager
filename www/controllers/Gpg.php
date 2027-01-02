<?php

namespace Controllers;

use Exception;
use Controllers\Process;
use Controllers\Utils\Validate;
use Controllers\User\Permission\Repo as RepoPermission;

class Gpg
{
    private $length = 4096;
    private $name = 'Repomanager';
    private $description = 'Repomanager GPG signing key';
    private $passphrase = '';
    private $httpRequestController;

    public function __construct()
    {
        $this->httpRequestController = new \Controllers\HttpRequest();
    }

    /**
     *  Proceed full GPG configuration
     */
    public function init()
    {
        /**
         *  Create GPGHOME directory if not exists
         */
        if (!is_dir(GPGHOME)) {
            if (!mkdir(GPGHOME, 0700, true)) {
                throw new Exception('Cannot create GPG directory: ' . GPGHOME);
            }
        }

        /**
         *  'private-keys-v1.d' directory must exists or gnupg will print warning
         */
        if (!is_dir(GPGHOME . '/private-keys-v1.d')) {
            if (!mkdir(GPGHOME . '/private-keys-v1.d', 0700, true)) {
                throw new Exception('Cannot create directory: ' . GPGHOME . '/private-keys-v1.d');
            }
        }

        /**
         *  Create GPG pubkey export directory
         */
        if (!is_dir(REPOS_DIR . '/gpgkeys')) {
            if (!mkdir(REPOS_DIR . '/gpgkeys', 0770, true)) {
                throw new Exception('Cannot create directory: ' . REPOS_DIR . '/gpgkeys');
            }
        }

        $this->generateTrustedKeys();
        $this->generateSigningKey();
        $this->exportSigningKey();
        $this->generateRpmMacros();

        /**
         *  Additionnal configuration for gpg
         */
        if (!file_exists(GPGHOME . '/gpg.conf')) {
            /**
             *  Configure gpg.conf (pinentry-mode loopback)
             */
            if (!file_put_contents(GPGHOME . '/gpg.conf', 'pinentry-mode loopback' . PHP_EOL . 'passphrase-file ' . PASSPHRASE_FILE)) {
                throw new Exception('Cannot write to: ' . GPGHOME . '/gpg.conf');
            }
        }
    }

    /**
     *  Generate trustedkeys.gpg file if not exists
     */
    private function generateTrustedKeys()
    {
        if (file_exists(GPGHOME . '/trustedkeys.gpg')) {
            return;
        }

        $myprocess = new Process("/usr/bin/gpg --homedir " . GPGHOME . " --no-default-keyring --keyring " . GPGHOME . "/trustedkeys.gpg --fingerprint");
        $myprocess->execute();
        $content = $myprocess->getOutput();
        $myprocess->close();

        if ($myprocess->getExitCode() != 0) {
            throw new Exception(GPGHOME . "/trustedkeys.gpg file generation has failed: " . $content);
        }
    }

    /**
     *  Return an array with all editors GPG pub keys that were imported into repomanager keyring
     */
    public static function getTrustedKeys()
    {
        $knownGpgKeys = [];

        $myprocess = new Process("/usr/bin/gpg --homedir " . GPGHOME . " --no-default-keyring --keyring " . GPGHOME . "/trustedkeys.gpg --list-key --fixed-list-mode --with-colons --with-fingerprint | sed 's/^pub/\\npub/g' | grep -v '^tru:'");
        $myprocess->execute();
        $content = trim($myprocess->getOutput());
        $myprocess->close();

        /**
         *  Parsing retrieved content
         */
        if (!empty($content)) {
            $gpgKeys = explode(PHP_EOL.PHP_EOL, $content);

            foreach ($gpgKeys as $gpgKey) {
                $gpgKeyId = '';
                $gpgKeyName = '';
                $gpgKey = explode(PHP_EOL, $gpgKey);

                foreach ($gpgKey as $gpgKeyRow) {
                    /**
                     *  Get GPG key Id from fpr row
                     */
                    if (preg_match('/^fpr:/', $gpgKeyRow)) {
                        $gpgKeyId = preg_split('/:/', $gpgKeyRow);
                        $gpgKeyId = trim($gpgKeyId[9]);
                    }

                    /**
                     *  Retrieve GPG key name from uid row
                     */
                    if (preg_match('/^uid:/', $gpgKeyRow)) {
                        $gpgKeyName = preg_split('/:/', $gpgKeyRow);
                        $gpgKeyName = trim($gpgKeyName[9]);
                    }

                    /**
                     *  If both name and Id have been found, had them to the global array
                     */
                    if (!empty($gpgKeyId) and !empty($gpgKeyName)) {
                        $knownGpgKeys[] = ['id' => $gpgKeyId, 'name' => $gpgKeyName];

                        /**
                         *  Only reset Id because a key can have one name (uid) and multiple Id, so do not reset the name until the next key
                         */
                        $gpgKeyId = '';
                    }
                }
            }
        }

        unset($content, $gpgKeys);

        /**
         *  Sort keys array by name
         */
        array_multisort(array_column($knownGpgKeys, 'name'), SORT_ASC|SORT_NATURAL|SORT_FLAG_CASE, $knownGpgKeys);

        return $knownGpgKeys;
    }

    /**
     *  Return the keys of the trusted keyring with their details, one entry per primary key (sorted by name):
     *  name (first user Id), user Ids, fingerprint, algorithm, creation and expiration dates (timestamps), validity and subkeys
     *  Validity is the one of the gpg colon listing: 'e' (expired), 'r' (revoked), 'd' (disabled), 'i' (invalid), otherwise valid
     */
    public static function getTrustedKeysDetails(): array
    {
        $keys = [];
        $key = null;
        $current = null;

        $myprocess = new Process('/usr/bin/gpg --homedir ' . GPGHOME . ' --no-default-keyring --keyring ' . GPGHOME . '/trustedkeys.gpg --list-keys --with-colons --with-fingerprint');
        $myprocess->execute();
        $content = trim($myprocess->getOutput());
        $myprocess->close();

        foreach (explode(PHP_EOL, $content) as $line) {
            $fields = explode(':', $line);

            // Primary key (pub) or subkey (sub): validity, length, algorithm, key Id, creation and expiration dates, capabilities, curve
            if ($fields[0] == 'pub' or $fields[0] == 'sub') {
                $details = [
                    'keyid'        => $fields[4] ?? '',
                    'fingerprint'  => '',
                    'validity'     => $fields[1] ?? '',
                    'algo'         => self::getAlgoName($fields[3] ?? '', $fields[2] ?? '', $fields[16] ?? ''),
                    'created'      => (int) ($fields[5] ?? 0),
                    'expires'      => (int) ($fields[6] ?? 0),
                    'capabilities' => $fields[11] ?? ''
                ];

                if ($fields[0] == 'pub') {
                    if ($key !== null) {
                        $keys[] = $key;
                    }

                    $key = $details + ['name' => '', 'uids' => [], 'subkeys' => []];
                    $current = 'pub';
                } elseif ($key !== null) {
                    $key['subkeys'][] = $details;
                    $current = 'sub';
                }

                continue;
            }

            // Fingerprint of the previous primary key or subkey
            if ($fields[0] == 'fpr' and $key !== null) {
                if ($current == 'pub' and empty($key['fingerprint'])) {
                    $key['fingerprint'] = $fields[9] ?? '';
                }

                if ($current == 'sub' and !empty($key['subkeys']) and empty($key['subkeys'][array_key_last($key['subkeys'])]['fingerprint'])) {
                    $key['subkeys'][array_key_last($key['subkeys'])]['fingerprint'] = $fields[9] ?? '';
                }

                continue;
            }

            // User Id (special characters such as ':' are escaped as \xHH)
            if ($fields[0] == 'uid' and $key !== null) {
                $uid = preg_replace_callback('/\\\\x([0-9a-fA-F]{2})/', function ($matches) {
                    return chr(hexdec($matches[1]));
                }, $fields[9] ?? '');

                $key['uids'][] = ['uid' => $uid, 'validity' => $fields[1] ?? ''];

                if (empty($key['name'])) {
                    $key['name'] = $uid;
                }
            }
        }

        if ($key !== null) {
            $keys[] = $key;
        }

        usort($keys, function ($a, $b) {
            return strnatcasecmp($a['name'], $b['name']);
        });

        return $keys;
    }

    /**
     *  Return a readable name of a public key algorithm (gpg colon listing algorithm number, key length and curve name)
     */
    private static function getAlgoName(string $algo, string $length, string $curve): string
    {
        $names = [
            '1'  => 'RSA',
            '2'  => 'RSA',
            '3'  => 'RSA',
            '16' => 'Elgamal',
            '17' => 'DSA',
            '18' => 'ECDH',
            '19' => 'ECDSA',
            '20' => 'Elgamal',
            '22' => 'EdDSA'
        ];

        $name = $names[$algo] ?? 'Algorithm ' . $algo;

        if (!empty($curve)) {
            return $name . ' (' . $curve . ')';
        }

        return $name . ' ' . $length . ' bits';
    }

    /**
     *  Generate GPG signing key
     */
    private function generateSigningKey()
    {
        /**
         *  Quit if key already exists
         */
        if (file_exists(GPGHOME . '/pubring.gpg') or file_exists(GPGHOME . '/pubring.kbx')) {
            return;
        }

        /**
         *  Quit if no key Id is specified
         */
        if (empty(GPG_SIGNING_KEYID)) {
            throw new Exception('Cannot generate GPG signing key without specified key Id.');
        }

        /**
         *  Generate random passphrase
         */
        $this->passphrase = \Controllers\Utils\Random::strongString(64);

        /**
         *  Generate template
         */
        $template  = 'Key-Type: RSA' . PHP_EOL;
        $template .= 'Key-Length: ' . $this->length . PHP_EOL;
        $template .= 'Key-Usage: sign' . PHP_EOL;
        $template .= 'Name-Real: ' . $this->name . PHP_EOL;
        $template .= 'Name-Comment: ' . $this->description . PHP_EOL;
        $template .= 'Name-Email: ' . GPG_SIGNING_KEYID . PHP_EOL;
        $template .= 'Expire-Date: 0' . PHP_EOL;
        $template .= 'Passphrase: ' . $this->passphrase . PHP_EOL;

        if (!file_put_contents(TEMP_DIR . '/gpg-template-file', $template)) {
            throw new Exception('Cannot write to: ' . TEMP_DIR . '/gpg-template-file');
        }

        /**
         *  Generate key
         */
        $myprocess = new Process('gpg2 --batch --gen-key --homedir ' . GPGHOME . ' --no-permission-warning ' . TEMP_DIR . '/gpg-template-file');
        $myprocess->execute();
        $content = $myprocess->getOutput();
        $myprocess->close();

        /**
         *  If key generation failed, remove pubring files
         */
        if ($myprocess->getExitCode() != 0) {
            if (file_exists(GPGHOME . '/pubring.gpg')) {
                unlink(GPGHOME . '/pubring.gpg');
            }
            if (file_exists(GPGHOME . '/pubring.kbx')) {
                unlink(GPGHOME . '/pubring.kbx');
            }

            throw new Exception("GPG signing key generation failed: " . $content);
        }

        /**
         *  Write passphrase to file
         */
        if (!file_put_contents(PASSPHRASE_FILE, $this->passphrase)) {
            throw new Exception('Cannot write passphrase to: ' . PASSPHRASE_FILE);
        }

        unset($template, $myprocess);
    }

    /**
     *  Export GPG signing key
     */
    private function exportSigningKey()
    {
        /**
         *  If file exists but is empty, delete it
         */
        if (file_exists(REPOS_DIR . '/gpgkeys/repomanager.asc') && filesize(REPOS_DIR . '/gpgkeys/repomanager.asc') == 0) {
            unlink(REPOS_DIR . '/gpgkeys/repomanager.asc');
        }

        if (!file_exists(REPOS_DIR . '/gpgkeys/repomanager.asc') and !empty(GPG_SIGNING_KEYID)) {
            $myprocess = new Process(
                '/usr/bin/gpg2 --no-permission-warning --homedir ' . escapeshellarg(GPGHOME)
                . ' --export -a ' . escapeshellarg(GPG_SIGNING_KEYID)
                . ' > ' . escapeshellarg(REPOS_DIR . '/gpgkeys/repomanager.asc') . ' 2>/dev/null'
            );
            $myprocess->execute();
            $content = $myprocess->getOutput();
            $myprocess->close();

            /**
             *  If pubkey export failed, delete file
             */
            if ($myprocess->getExitCode() != 0) {
                if (file_exists(REPOS_DIR . '/gpgkeys/repomanager.asc')) {
                    unlink(REPOS_DIR . '/gpgkeys/repomanager.asc');
                }

                throw new Exception("GPG pubkey export failed: " . $content);
            }
        }
    }

    /**
     *  Generate GPG macros file for RPM
     */
    private function generateRpmMacros()
    {
        if (!is_dir(DATA_DIR . '/.rpm')) {
            if (!mkdir(DATA_DIR . '/.rpm', 0770, true)) {
                throw new Exception('Cannot create directory: ' . DATA_DIR . '/.rpm');
            }
        }

        /**
         *  Additionnal configuration for GPG
         */
        if (!file_exists(MACROS_FILE)) {
            $configuration = '%__gpg /usr/bin/gpg2' . PHP_EOL;
            $configuration .= '%_gpg_path ' . GPGHOME . PHP_EOL;
            $configuration .= '%_gpg_name ' . GPG_SIGNING_KEYID . PHP_EOL;
            $configuration .= '%_gpg_passphrase_file ' . PASSPHRASE_FILE . PHP_EOL;
            $configuration .= '%__gpg_sign_cmd %{__gpg} gpg --no-verbose --no-armor --batch --pinentry-mode loopback --passphrase-file %{_gpg_passphrase_file} %{?_gpg_digest_algo:--digest-algo %{_gpg_digest_algo}} --no-secmem-warning -u "%{_gpg_name}" -sbo %{__signature_filename} %{__plaintext_filename}';

            if (!file_put_contents(MACROS_FILE, $configuration)) {
                throw new Exception('Cannot write to ' . MACROS_FILE);
            }
        }
    }

    /**
     *  Import a GPG key from URL, fingerprint or plain text
     *  Return an array with all fingerprints found in the GPG key
     */
    public function import(string $gpgKeyUrl, string $gpgKeyFingerprint, string $gpgKeyPlainText)
    {
        // Check user permissions
        if (!RepoPermission::allowedAction('edit-source')) {
            throw new Exception('You are not allowed to import a GPG key');
        }

        $gpgKeyUrl = Validate::string($gpgKeyUrl);
        $gpgKeyFingerprint = Validate::string($gpgKeyFingerprint);
        $gpgKeyPlainText = Validate::string($gpgKeyPlainText);

        /**
         *  If more than one parameter is specified, quit
         */
        if (!empty($gpgKeyUrl) and !empty($gpgKeyFingerprint)) {
            throw new Exception('Cannot import GPG key from URL and fingerprint at the same time');
        }
        if (!empty($gpgKeyUrl) and !empty($gpgKeyPlainText)) {
            throw new Exception('Cannot import GPG key from URL and plain text at the same time');
        }
        if (!empty($gpgKeyFingerprint) and !empty($gpgKeyPlainText)) {
            throw new Exception('Cannot import GPG key from fingerprint and plain text at the same time');
        }

        /**
         *  If gpg key starts with http(s):// then it is a link
         *  Otherwise it is a fingerprint
         */
        if (!empty($gpgKeyUrl) and !preg_match('#^http(s)?://#', $gpgKeyUrl)) {
            throw new Exception('Invalid URL');
        }

        /**
         *  If the user specified a URL in the fingerprint field, quit
         */
        if (!empty($gpgKeyFingerprint) and preg_match('#^http(s)?://#', $gpgKeyFingerprint)) {
            throw new Exception('Invalid fingerprint');
        }

        try {
            /**
             *  Import GPG key from URL
             */
            if (!empty($gpgKeyUrl)) {
                $fingerprints = $this->importFromUrl($gpgKeyUrl);
            }

            /**
             *  Import GPG key from fingerprint
             */
            if (!empty($gpgKeyFingerprint)) {
                $fingerprints = $this->importFromKeyserver($gpgKeyFingerprint);
            }

            /**
             *  Import GPG key from plain text
             */
            if (!empty($gpgKeyPlainText)) {
                $fingerprints = $this->importPlainText($gpgKeyPlainText);
            }

            if (empty($fingerprints)) {
                throw new Exception('no fingerprints found in the GPG key');
            }
        } catch (Exception $e) {
            throw new Exception('Error while importing GPG key: ' . $e->getMessage());
        }

        return $fingerprints;
    }

    /**
     *  Import a file-based GPG key
     */
    private function importRawContent(string $fileContent): array
    {
        /**
         *  Quit if user tries to import a GPG from url
         */
        if (preg_match('#http(s)?://#', $fileContent)) {
            throw new Exception('GPG key must be specified in ASCII text format');
        }

        /**
         *  Quit if the user tries to import a file on the system
         */
        if (file_exists($fileContent)) {
            throw new Exception('GPG key must be specified in ASCII text format');
        }

        /**
         *  Create a temporary file with the ASCII text, each import has its own file as several keys can be imported at the same time
         */
        $gpgTempFile = tempnam(TEMP_DIR, 'gpgkey-');

        if ($gpgTempFile === false) {
            throw new Exception('could not initialize GPG import');
        }

        try {
            if (!file_put_contents($gpgTempFile, $fileContent)) {
                throw new Exception('could not initialize GPG import');
            }

            /**
             *  First, extract the fingerprints from the GPG key (there could be one or multiple)
             *  gpg warnings are ignored, they would be read as fingerprints (an invalid key is reported by the import below)
             */
            $myprocess = new Process("/usr/bin/gpg --homedir " . GPGHOME . " --no-default-keyring --keyring " . GPGHOME . "/trustedkeys.gpg --show-keys --with-fingerprint --with-colons " . $gpgTempFile . " 2>/dev/null | grep '^fpr' | cut -d: -f10");
            $myprocess->execute();
            $content = $myprocess->getOutput();
            $myprocess->close();

            if ($myprocess->getExitCode() != 0) {
                throw new Exception('could not retrieve fingerprint(s) from GPG key: <br><br><pre class="codeblock">' . htmlspecialchars($content) . '</pre>');
            }

            /**
             *  Output will print all fingerprints on multiple lines (one per fingerprint)
             */
            $fingerprints = empty($content) ? [] : explode(PHP_EOL, $content);

            /**
             *  Import file into the repomanager trusted keyring
             */
            $myprocess = new Process('/usr/bin/gpg --no-default-keyring --keyring ' . GPGHOME . '/trustedkeys.gpg --import ' . $gpgTempFile);
            $myprocess->execute();
            $content = $myprocess->getOutput();
            $myprocess->close();

            if ($myprocess->getExitCode() != 0) {
                throw new Exception('<pre class="codeblock margin-top-5">' . htmlspecialchars($content) . '</pre>');
            }

            return $fingerprints;
        } finally {
            /**
             *  Delete temp file
             */
            if (!unlink($gpgTempFile)) {
                throw new Exception('cannot delete temporary file: ' . $gpgTempFile);
            }
        }
    }

    /**
     *  Import a plain text GPG key
     */
    public function importPlainText(string $gpgKey): array
    {
        $gpgKey = Validate::string($gpgKey);

        /**
         *  Check if the ASCII text contains invalid characters
         */
        if (!Validate::alphaNumeric($gpgKey, ['-', '=', '+', '/', ' ', ':', '.', '(', ')', "\n", "\r"])) {
            throw new Exception('ASCII GPG key contains invalid characters');
        }

        return $this->importRawContent($gpgKey);
    }

    /**
     *  Import a key from a URL
     *  Return an array with all fingerprints found in the GPG key
     */
    public function importFromUrl(string $url, int $connectTimeout = 10, int $timeout = 30): array
    {
        /**
         *  Quit if the URL is not valid
         */
        if (!preg_match('#http(s)?://#', $url)) {
            throw new Exception('Invalid URL');
        }

        // Download GPG key
        try {
            $output = $this->httpRequestController->get([
                'url'            => $url,
                'connectTimeout' => $connectTimeout,
                'timeout'        => $timeout,
                'proxy'          => PROXY ?? null,
                'returnOutput'   => true
            ]);

            if (empty($output)) {
                throw new Exception('empty gpg key response (downloaded file is empty)');
            }
        } catch (Exception $e) {
            throw new Exception('error while downloading GPG key at ' . $url . ': ' . $e->getMessage());
        }

        /**
         *  Import GPG key
         */
        return $this->importRawContent($output);
    }

    /**
     *  Import a key from its fingerprint (or long key Id), unless it is already in the trusted keyring
     *  Try keyserver.ubuntu.com first, then keys.openpgp.org
     *  Return an array with all fingerprints of the GPG key
     */
    public function importFromKeyserver(string $fingerprint): array
    {
        $fingerprint = strtoupper(preg_replace('/^0x/i', '', str_replace(' ', '', trim($fingerprint))));

        if (!preg_match('/^([0-9A-F]{16}|[0-9A-F]{40})$/', $fingerprint)) {
            throw new Exception('Invalid GPG key fingerprint: ' . $fingerprint);
        }

        $fingerprints = $this->getTrustedKeyFingerprints($fingerprint);

        if (!empty($fingerprints)) {
            return $fingerprints;
        }

        $urls = [
            'https://keyserver.ubuntu.com/pks/lookup?op=get&search=0x' . $fingerprint,
            'https://keys.openpgp.org/vks/v1/' . (strlen($fingerprint) == 40 ? 'by-fingerprint/' : 'by-keyid/') . $fingerprint
        ];

        $errors = [];

        foreach ($urls as $url) {
            try {
                return $this->importFromUrl($url, 10, 15);
            } catch (Exception $e) {
                $errors[] = $e->getMessage();
            }
        }

        throw new Exception(implode('<br>', $errors));
    }

    /**
     *  Return all fingerprints (primary key and subkeys) of a key from the trusted keyring, or an empty array if not found
     */
    private function getTrustedKeyFingerprints(string $fingerprint): array
    {
        $myprocess = new Process('/usr/bin/gpg --homedir ' . GPGHOME . ' --no-default-keyring --keyring ' . GPGHOME . '/trustedkeys.gpg --list-keys --with-colons --with-fingerprint ' . escapeshellarg('0x' . $fingerprint) . " 2>/dev/null | grep '^fpr' | cut -d: -f10");
        $myprocess->execute();
        $content = trim($myprocess->getOutput());
        $myprocess->close();

        if (empty($content)) {
            return [];
        }

        return explode(PHP_EOL, $content);
    }

    /**
     *  Delete a GPG key
     */
    public function delete(array $gpgKeysIds): void
    {
        // Check user permissions
        if (!RepoPermission::allowedAction('edit-source')) {
            throw new Exception('You are not allowed to delete a GPG key');
        }

        $idErrors = [];

        foreach ($gpgKeysIds as $id) {
            // A key Id or fingerprint, in hexadecimal: anything else could be read by gpg as an option
            if (!is_string($id) or !preg_match('/^[0-9A-Fa-f]{8,64}$/', $id)) {
                throw new Exception('Invalid GPG key Id');
            }

            // Deleting key from the keyring, using its ID
            $myprocess = new Process('/usr/bin/gpg --no-default-keyring --homedir ' . GPGHOME . ' --keyring ' . GPGHOME . '/trustedkeys.gpg --no-greeting --delete-key --batch --yes -- ' . escapeshellarg($id));
            $myprocess->execute();

            if ($myprocess->getExitCode() != 0) {
                $idErrors[] = $id;
            }

            $myprocess->close();
        }

        if (!empty($idErrors)) {
            throw new Exception('Error while deleting GPG key(s): ' . implode(', ', $idErrors));
        }
    }
}
