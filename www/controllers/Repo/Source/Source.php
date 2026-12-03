<?php

namespace Controllers\Repo\Source;

use Exception;
use JsonException;
use Controllers\Utils\Validate;
use Controllers\Exception\AppException;

class Source
{
    private $model;
    protected int $id;
    protected array $currentDefinition;

    public function __construct(int|null $id = null)
    {
        $this->model = new \Models\Repo\Source\Source();

        // If a source Id is provided
        if (!is_null($id)) {
            // Check if the source repository exists
            if (!$this->existsId($id)) {
                throw new Exception('Source repository #' . $id . ' does not exist');
            }

            $this->id = $id;

            // Get current source repository definition
            $this->currentDefinition = $this->getDefinition($id);
        }
    }

    /**
     *  Get source repository
     */
    public function get(string $sourceType, string $sourceName): array
    {
        return $this->model->get($sourceType, $sourceName);
    }

    /**
     *  Get source repo Id from its type and name
     */
    public function getIdByTypeName(string $type, string $name): int
    {
        return $this->model->getIdByTypeName($type, $name);
    }

    /**
     *  Get source repo definition from its Id
     */
    public function getDefinition(string $id): array
    {
        try {
            return json_decode($this->model->getDefinition($id), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Exception('Failed to decode source repository definition: ' . $e->getMessage());
        }
    }

    /**
     *  List all source repositories
     */
    public function listAll(string|null $type = null, bool $withOffset = false, int $offset = 0, string $search = ''): array
    {
        return $this->model->listAll($type, $withOffset, $offset, $search);
    }

    /**
     *  Count source repositories by type (e.g. ['deb' => 3, 'rpm' => 5]), optionally only the ones matching a search
     */
    public function countByType(string $search = ''): array
    {
        return $this->model->countByType($search);
    }

    /**
     *  Add a new source repository manually (source repositories lists are imported with importList())
     */
    public function new(string $method, array $params): void
    {
        if (empty($params['name'])) {
            throw new Exception('Source repository name is empty');
        }
        if (empty($params['url'])) {
            throw new Exception('Source repository URL is empty');
        }
        if (empty($params['type'])) {
            throw new Exception('Source repository type is empty');
        }

        $name = Validate::string($params['name']);
        $type = Validate::string($params['type']);
        $url = trim($params['url']);
        $url = stripslashes($url);

        // Remove latest slash from URL if exists
        if (substr($url, -1) == '/') {
            $url = substr($url, 0, -1);
        }

        // Check that source repo name is valid
        if (!Validate::alphaNumericHyphen($name)) {
            throw new Exception('Source repository name cannot contain special characters except hyphen and underscore');
        }

        // Check that type is valid
        if (!in_array($type, ['deb', 'rpm', 'arch', 'alpine', 'openbsd', 'freebsd'])) {
            throw new Exception('Invalid source repository type');
        }

        \Controllers\Task\Form\Param\PackageType::checkEnabled($type);

        // Check that URL starts with http(s)://
        if (!preg_match('#^https?://#', $url)) {
            throw new Exception('Specified URL must start with <b>http(s)://</b>');
        }

        // Check that URL is valid
        if (!Validate::alphaNumericHyphen($url, ['http://', 'https://', '/', '.', '?', '&', '$', '@', ':'])) {
            throw new Exception('Specified URL contains invalid characters');
        }

        // Check if a source repository with the same name already exists
        if ($this->exists($type, $name) === true) {
            throw new Exception($name . ' source repository already exists');
        }

        // Get the params template for the specified type and rewrite it with the validated values
        $template = $this->template($type);
        $template['name'] = $name;
        $template['type'] = $type;
        $template['url'] = $url;
        $params = $template;

        // Add source repository in database
        try {
            $this->model->new(json_encode($params, JSON_THROW_ON_ERROR), $method);
        } catch (JsonException $e) {
            throw new Exception('Could not encode source repository definition: ' . $e->getMessage());
        }
    }

    /**
     *  Edit a source repository
     */
    public function edit(int $id, array $params): void
    {
        $description = '';
        $sslCertificate = '';
        $sslPrivateKey = '';
        $sslCaCertificate = '';

        // Check that the source repository with the specified Id exists
        if (!$this->existsId($id)) {
            throw new Exception('Source repository does not exist');
        }

        // Check that the 'name' field is specified
        if (empty($params['name'])) {
            throw new Exception('Source repository name is empty');
        }

        if (!Validate::alphaNumericHyphen($params['name'])) {
            throw new Exception('Source repository name cannot contain special characters except hyphen and underscore');
        }

        // Check that the 'type' field is specified
        if (empty($params['type'])) {
            throw new Exception('Source repository type is empty');
        }

        if (!in_array($params['type'], ['deb', 'rpm', 'arch', 'alpine', 'openbsd', 'freebsd'])) {
            throw new Exception('Invalid source repository type');
        }

        // Check if a source repository with the same name already exists
        if ($this->exists($params['type'], $params['name'])) {
            // Retrieve the Id of the source repository with the same name
            $testId = $this->getIdByTypeName($params['type'], $params['name']);

            // Check if the source repository with the same name is different from the one being edited
            if ($testId !== false and $testId != $id) {
                throw new Exception($params['name'] . ' source repository already exists');
            }
        }

        /**
         *  Format specified URL
         *  Delete spaces
         *  Delete anti-slash
         */
        $url = trim($params['url']);
        $url = stripslashes($url);

        // Remove latest slash from URL if exists
        if (substr($url, -1) == '/') {
            $url = substr($url, 0, -1);
        }

        /**
         *  Check that URL is valid
         *  Allow ? and & characters for query strings
         *  Allow $ character for variables (e.g $releasever)
         *  Allow @ and : character for basic authentification (e.g http://user:password@url)
         */
        if (!Validate::alphaNumericHyphen($url, ['http://', 'https://', '/', '.', '?', '&', '$', '@', ':'])) {
            throw new Exception('specified URL contains invalid characters');
        }

        // Ensure the URL starts with http(s)://
        if (!preg_match('#^https?://#', $url)) {
            throw new Exception('specified URL must start with <b>http(s)://</b>');
        }

        // Validate non-compliant value if specified
        if (!empty($params['non-compliant']) and !in_array($params['non-compliant'], ['true', 'false'])) {
            throw new Exception('invalid non-compliant value');
        }

        if (!empty($params['description'])) {
            $description = Validate::string($params['description']);
        }

        // Validate SSL certificate file if specified
        if (!empty($params['ssl-certificate'])) {
            $sslCertificate = Validate::string($params['ssl-certificate']);
        }

        // Validate SSL private key file if specified
        if (!empty($params['ssl-private-key'])) {
            $sslPrivateKey = Validate::string($params['ssl-private-key']);
        }

        // Validate SSL CA certificate file if specified
        if (!empty($params['ssl-ca-certificate'])) {
            $sslCaCertificate = Validate::string($params['ssl-ca-certificate']);
        }

        // Get the current source repository parameters
        $currentParams = $this->getDefinition($id);

        // Modify current params with new ones
        $currentParams['name'] = $params['name'];
        $currentParams['type'] = $params['type'];
        $currentParams['url'] = $url;
        $currentParams['description'] = $description;
        $currentParams['ssl-authentication']['certificate'] = $sslCertificate;
        $currentParams['ssl-authentication']['private-key'] = $sslPrivateKey;
        $currentParams['ssl-authentication']['ca-certificate'] = $sslCaCertificate;

        /**
         *  Basic authentication
         *  Credentials are stored as is (not HTML encoded) as they are sent to the source repository
         *  If the username is empty, credentials are removed
         */
        $basicAuthUsername = trim($params['basic-auth-username'] ?? '');
        $basicAuthPassword = $params['basic-auth-password'] ?? '';

        if (empty($basicAuthUsername)) {
            unset($currentParams['basic-authentication']);
        } else {
            // A colon is not allowed in a basic authentication username (RFC 7617)
            if (str_contains($basicAuthUsername, ':')) {
                throw new Exception('Basic authentication username cannot contain a colon');
            }

            $currentParams['basic-authentication'] = [
                'username' => $basicAuthUsername,
                'password' => $basicAuthPassword
            ];
        }

        // Additional param for deb source repos
        if ($params['type'] == 'deb') {
            $currentParams['non-compliant'] = $params['non-compliant'];
        }

        try {
            $this->model->edit($id, json_encode($currentParams, JSON_THROW_ON_ERROR));
        } catch (JsonException $e) {
            throw new Exception('Could not encode source repository definition: ' . $e->getMessage());
        }
    }

    /**
     *  Delete a source repository
     */
    public function delete(array $sourcesId): void
    {
        foreach ($sourcesId as $id) {
            // Check that source repo exists
            if (!$this->existsId($id)) {
                throw new Exception('Source repository with Id ' . $id . ' does not exist');
            }

            // Delete
            $this->model->delete($id);
        }
    }

    /**
     *  Import a source repositories list sent to the API (YAML file), entirely or not at all (see importRepositories())
     *  Throw an AppException with all the errors of the list if it is invalid
     */
    public function importYamlFromApi($yamlFile): void
    {
        $title = 'Could not import source repositories, nothing was imported';

        try {
            $content = file_get_contents($yamlFile);

            // If an error occurred while reading the file content, throw an exception
            if ($content === false) {
                throw new Exception('error while reading file content');
            }

            $this->importRepositories((new ListParser())->parse($content), 'import-api');
        } catch (AppException $e) {
            throw new AppException(array_merge([$title . ':'], $e->getDetails()));
        } catch (Exception $e) {
            throw new Exception($title . ': ' . $e->getMessage());
        }
    }

    /**
     *  Import a source repositories list, predefined (github/<type>/<file>) or custom (custom/<type>/<file>), entirely or not at all
     *  (see importRepositories()). Return the number of source repositories imported
     *  Throw an AppException with all the errors of the list if it is invalid
     */
    public function importList(string $name): int
    {
        $list = (new Lists())->read($name);

        return $this->importRepositories($list, str_starts_with($name, 'github/') ? 'import-github' : 'import-custom');
    }

    /**
     *  Import source repositories lists (e.g. default lists imported at startup), each one entirely or not at all
     *  The valid lists are imported, then an exception listing the errors of the other lists is thrown
     */
    public function import(array $lists): void
    {
        $errors = [];

        foreach ($lists as $list) {
            try {
                $this->importList((string) $list);
            } catch (AppException $e) {
                $errors[] = 'Could not import source repositories list ' . $list . ': ' . implode(PHP_EOL, $e->getDetails() ?: [$e->getMessage()]);
            } catch (Exception $e) {
                $errors[] = 'Could not import source repositories list ' . $list . ': ' . $e->getMessage();
            }
        }

        // The messages are written for the web interface (HTML): they are printed as plain text by the CLI scripts
        if (!empty($errors)) {
            throw new Exception(html_entity_decode(strip_tags(implode(PHP_EOL, $errors)), ENT_QUOTES));
        }
    }

    /**
     *  Import the source repositories of a list checked by ListParser, entirely or not at all:
     *  - the keys of each source repository are imported first (GPG keys into the trusted keyring, alpine, openbsd and freebsd keys
     *    into its definition): the first error stops the import, with the source repository and the key concerned
     *  - then all the source repositories are saved at once: each one replaces the source repository of the same name, if any
     *  An existing source repository is therefore never deleted nor modified if the import fails
     *  Return the number of source repositories imported
     */
    private function importRepositories(array $list, string $method): int
    {
        \Controllers\Task\Form\Param\PackageType::checkEnabled($list['type']);

        $sources = [];

        foreach ($list['repositories'] as $index => $definition) {
            try {
                $definition = $this->importKeys($definition);
            } catch (Exception $e) {
                throw new Exception('Source repository #' . ($index + 1) . ' (' . htmlspecialchars($definition['name']) . '), ' . $e->getMessage());
            }

            try {
                $sources[] = [
                    'type' => $definition['type'],
                    'name' => $definition['name'],
                    'definition' => json_encode($definition, JSON_THROW_ON_ERROR)
                ];
            } catch (JsonException $e) {
                throw new Exception('Could not encode source repository ' . htmlspecialchars($definition['name']) . ' definition: ' . $e->getMessage());
            }
        }

        $this->model->import($sources, $method);

        return count($sources);
    }

    /**
     *  Import the keys of a source repository of a list, return its definition with the keys imported:
     *  - GPG keys of the deb distributions, rpm release versions and arch source repositories: imported into the trusted keyring,
     *    replaced in the definition by the fingerprints of the keys (a key file can contain several keys)
     *  - keys of the alpine, openbsd and freebsd source repositories: downloaded and stored in the definition
     *  Error messages start with the item concerned (e.g. "releasever #1 (9), gpgkeys #2 (https://...): ...")
     */
    private function importKeys(array $definition): array
    {
        if ($definition['type'] == 'deb') {
            foreach ($definition['distributions'] as $id => $distribution) {
                if (!empty($distribution['gpgkeys'])) {
                    $definition['distributions'][$id]['gpgkeys'] = $this->importGpgKeys($distribution['gpgkeys'], 'distributions #' . ($id + 1) . ' (' . htmlspecialchars($distribution['name']) . '), ');
                }
            }
        }

        if ($definition['type'] == 'rpm') {
            foreach ($definition['releasever'] as $id => $releasever) {
                if (!empty($releasever['gpgkeys'])) {
                    $definition['releasever'][$id]['gpgkeys'] = $this->importGpgKeys($releasever['gpgkeys'], 'releasever #' . ($id + 1) . ' (' . htmlspecialchars($releasever['name']) . '), ');
                }
            }
        }

        // GPG keys of an arch source repository are defined for the whole source repository
        if ($definition['type'] == 'arch' and !empty($definition['gpgkeys'])) {
            $definition['gpgkeys'] = $this->importGpgKeys($definition['gpgkeys'], '');
        }

        /**
         *  Alpine indexes are signed with RSA keys, openbsd files lists with signify keys and freebsd indexes with keys trusted by
         *  their fingerprint: they are stored in the definition
         */
        if (in_array($definition['type'], ['alpine', 'openbsd', 'freebsd']) and !empty($definition['keys'])) {
            $controllers = ['alpine' => Alpine::class, 'openbsd' => Openbsd::class, 'freebsd' => Freebsd::class];

            try {
                $definition['keys'] = $controllers[$definition['type']]::importKeys((array) $definition['keys']);
            } catch (Exception $e) {
                throw new Exception('keys: ' . $e->getMessage());
            }
        }

        return $definition;
    }

    /**
     *  Import GPG keys given by their fingerprint (downloaded from a keyserver) or their link into the trusted keyring
     *  Return the fingerprints of the keys imported, as stored in the definition
     *  $location: the item the keys belong to, for the messages (e.g. "releasever #1 (9), ")
     */
    private function importGpgKeys(array $gpgKeys, string $location): array
    {
        $gpgController = new \Controllers\Gpg();
        $fingerprints = [];

        foreach ($gpgKeys as $index => $gpgKey) {
            $key = !empty($gpgKey['fingerprint']) ? trim($gpgKey['fingerprint']) : trim($gpgKey['link']);
            $keyLocation = $location . 'gpgkeys #' . ($index + 1) . ' (' . htmlspecialchars($key) . ')';

            try {
                if (!empty($gpgKey['fingerprint'])) {
                    $imported = $gpgController->importFromKeyserver($key);
                } else {
                    $imported = $gpgController->importFromUrl($key);
                }
            } catch (Exception $e) {
                throw new Exception($keyLocation . ': the GPG key could not be imported: ' . $e->getMessage());
            }

            $imported = array_filter(array_map('trim', $imported));

            if (empty($imported)) {
                throw new Exception($keyLocation . ': no GPG key found');
            }

            foreach ($imported as $fingerprint) {
                $fingerprints[$fingerprint] = ['fingerprint' => $fingerprint];
            }
        }

        return array_values($fingerprints);
    }

    /**
     *  Check if source repo exists in database
     */
    public function exists(string $type, string $name): bool
    {
        return $this->model->exists($type, $name);
    }

    /**
     *  Check if source repo exists in database
     */
    public function existsId(string $id): bool
    {
        return $this->model->existsId($id);
    }

    /**
     *  Edit source repository definition params
     */
    public function editDefinition(int $id, array $definition): void
    {
        try {
            $this->model->editDefinition($id, json_encode($definition, JSON_THROW_ON_ERROR));
        } catch (JsonException $e) {
            throw new Exception('Failed to edit source repository definition: ' . $e->getMessage());
        }
    }

    /**
     *  Return the params template for the specified type
     */
    public function template(string $type): array
    {
        $template = [];

        if ($type == 'deb') {
            $template = [
                'name' => '',
                'type' => 'deb',
                'url' => '',
                'non-compliant' => 'false',
                'description' => '',
                'distributions' => [],
                'architectures' => [],
                'keyserver' => ''
            ];
        }

        if ($type == 'rpm') {
            $template = [
                'name' => '',
                'type' => 'rpm',
                'url' => '',
                'description' => '',
            ];
        }

        if ($type == 'arch') {
            $template = [
                'name' => '',
                'type' => 'arch',
                'url' => '',
                'description' => '',
                'repos' => [],
                // Same structure as repositories, so that architectures can be described and edited the same way
                'archs' => [['name' => 'x86_64', 'description' => '']]
            ];
        }

        if ($type == 'alpine') {
            $template = [
                'name' => '',
                'type' => 'alpine',
                'url' => '',
                'description' => '',
                'branches' => [],
                'repos' => [],
                'archs' => [['name' => 'x86_64', 'description' => '']],
                // RSA public keys used to verify the indexes signature (name, content and link)
                'keys' => []
            ];
        }

        if ($type == 'openbsd') {
            $template = [
                'name' => '',
                'type' => 'openbsd',
                'url' => '',
                'description' => '',
                'versions' => [],
                'archs' => [['name' => 'amd64', 'description' => '']],
                // Signify public keys used to verify the files lists signature (name, content and link)
                'keys' => []
            ];
        }

        if ($type == 'freebsd') {
            $template = [
                'name' => '',
                'type' => 'freebsd',
                'url' => '',
                'description' => '',
                'versions' => [],
                'repos' => [],
                'archs' => [['name' => 'amd64', 'description' => '']],
                // Fingerprint files of the keys trusted to verify the indexes signature (name, content and link)
                'keys' => []
            ];
        }

        return $template;
    }
}
