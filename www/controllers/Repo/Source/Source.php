<?php

namespace Controllers\Repo\Source;

use Exception;
use JsonException;
use Controllers\Utils\Validate;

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
     *  Add a new source repository
     */
    public function new(string $method, array $params): void
    {
        $gpgController = new \Controllers\Gpg();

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

        // If the method is manual, get the params template and rewrite it with the validated values
        if ($method == 'manual') {
            // Get params template for the specified type
            $template = $this->template($type);

            // Rewrite the template with the validated values
            $template['name'] = $name;
            $template['type'] = $type;
            $template['url'] = $url;
            $params = $template;
        }

        // Check if the method is an import method and rewrite the parameters accordingly
        if (preg_match('#^import-#', $method)) {
            $params['name'] = $name;
            $params['type'] = $type;
            $params['url'] = $url;
        }

        /**
         *  Import GPG keys if any
         *  Only if it is an import from a file
         */
        if (preg_match('#^import-#', $method)) {
            // Case it is a deb source repository
            if ($type == 'deb') {
                if (!empty($params['distributions'])) {
                    foreach ($params['distributions'] as $distributionId => $distribution) {
                        if (!empty($distribution['gpgkeys'])) {
                            $distributionGpgKeys = [];

                            foreach ($distribution['gpgkeys'] as $gpgKey) {
                                // Case the key is a fingerprint, the key has to be downloaded from a keyserver
                                if (!empty($gpgKey['fingerprint'])) {
                                    $fingerprints = $gpgController->importFromKeyserver($gpgKey['fingerprint']);
                                }

                                // Case the key is a URL
                                if (!empty($gpgKey['link'])) {
                                    $fingerprints = $gpgController->importFromUrl($gpgKey['link']);
                                }

                                if (empty($fingerprints)) {
                                    throw new Exception('no fingerprints found');
                                }

                                // Rewrite all the distribution gpg keys with the new ones
                                foreach ($fingerprints as $fingerprint) {
                                    // Ignore fingerprint if already exists in $distributionGpgKeys[]
                                    foreach ($distributionGpgKeys as $gpgKeyDefinition) {
                                        if (isset($gpgKeyDefinition['fingerprint']) and $gpgKeyDefinition['fingerprint'] == $fingerprint) {
                                            continue 2;
                                        }
                                    }

                                    $distributionGpgKeys[] = [
                                        'fingerprint' => $fingerprint
                                    ];
                                }
                            }

                            // Rewrite the distribution gpg keys with the new ones
                            $params['distributions'][$distributionId]['gpgkeys'] = $distributionGpgKeys;
                        }
                    }
                }
            }

            // Case it is a rpm source repository
            if ($type == 'rpm') {
                if (!empty($params['releasever'])) {
                    foreach ($params['releasever'] as $releaseverId => $releasever) {
                        if (!empty($releasever['gpgkeys'])) {
                            $releaseverGpgKeys = [];

                            foreach ($releasever['gpgkeys'] as $gpgKey) {
                                // Case the key is a fingerprint, the key has to be downloaded from a keyserver
                                if (!empty($gpgKey['fingerprint'])) {
                                    $fingerprints = $gpgController->importFromKeyserver($gpgKey['fingerprint']);
                                }

                                // Case the key is a URL, the key file has to be downloaded
                                if (!empty($gpgKey['link'])) {
                                    $fingerprints = $gpgController->importFromUrl($gpgKey['link']);
                                }

                                if (empty($fingerprints)) {
                                    throw new Exception('no fingerprints found');
                                }

                                // Rewrite all the release version gpg keys with the new ones
                                foreach ($fingerprints as $fingerprint) {
                                    // Ignore fingerprint if already exists in $releaseverGpgKeys[]
                                    foreach ($releaseverGpgKeys as $gpgKeyDefinition) {
                                        if (isset($gpgKeyDefinition['fingerprint']) and $gpgKeyDefinition['fingerprint'] == $fingerprint) {
                                            continue 2;
                                        }
                                    }

                                    $releaseverGpgKeys[] = [
                                        'fingerprint' => $fingerprint
                                    ];
                                }

                                // Update the releasever gpg keys in the parameters
                                $params['releasever'][$releaseverId]['gpgkeys'] = $releaseverGpgKeys;
                            }
                        }
                    }
                }
            }
        }

        // Case it is an arch source repository, GPG keys are defined for the whole source repository
        if (preg_match('#^import-#', $method) and $type == 'arch' and !empty($params['gpgkeys'])) {
            $gpgKeys = [];

            foreach ($params['gpgkeys'] as $gpgKey) {
                $fingerprints = [];

                if (!empty($gpgKey['fingerprint'])) {
                    $fingerprints = $gpgController->importFromKeyserver($gpgKey['fingerprint']);
                }

                if (!empty($gpgKey['link'])) {
                    $fingerprints = $gpgController->importFromUrl($gpgKey['link']);
                }

                if (empty($fingerprints)) {
                    throw new Exception('no fingerprints found');
                }

                foreach ($fingerprints as $fingerprint) {
                    $gpgKeys[$fingerprint] = ['fingerprint' => $fingerprint];
                }
            }

            $params['gpgkeys'] = array_values($gpgKeys);
        }

        // Case it is an alpine source repository, its indexes are signed with RSA keys (not GPG keys): they are stored in its definition
        if (preg_match('#^import-#', $method) and $type == 'alpine' and !empty($params['keys'])) {
            $params['keys'] = \Controllers\Repo\Source\Alpine::importKeys((array) $params['keys']);
        }

        // Case it is an openbsd source repository, its files lists are signed with signify keys: they are stored in its definition
        if (preg_match('#^import-#', $method) and $type == 'openbsd' and !empty($params['keys'])) {
            $params['keys'] = \Controllers\Repo\Source\Openbsd::importKeys((array) $params['keys']);
        }

        // Case it is a freebsd source repository, its indexes are signed with keys trusted by their fingerprint: the fingerprint files are stored in its definition
        if (preg_match('#^import-#', $method) and $type == 'freebsd' and !empty($params['keys'])) {
            $params['keys'] = \Controllers\Repo\Source\Freebsd::importKeys((array) $params['keys']);
        }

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
     *  Import a YAML file from the API
     */
    public function importYamlFromApi($yamlFile): void
    {
        try {
            // Get file content
            $content = file_get_contents($yamlFile);

            // If an error occurred while reading the file content, throw an exception
            if ($content === false) {
                throw new Exception('error while reading file content');
            }

            // Import source repositories from the YAML content
            $this->importYaml($content, 'import-api');
        } catch (Exception $e) {
            throw new Exception('Could not import source repositories: ' . $e->getMessage());
        }
    }

    /**
     *  Import source repositories from a YAML content
     */
    private function importYaml(string $content, string $importMethod): void
    {
        // Parse the YAML content
        $yaml = yaml_parse($content);

        // If the YAML content could not be parsed, throw an exception
        if ($yaml === false) {
            throw new Exception('error while reading list YAML content');
        }

        // Check that the YAML content is not empty
        if (empty($yaml)) {
            throw new Exception('YAML content is empty');
        }

        // Check that the 'repositories' field is specified
        if (empty($yaml['repositories'])) {
            throw new Exception("'repositories' field is empty");
        }

        /**
         *  For each source repository in the list, check that the name, URL and type are specified
         *  Then import the complete source repository details
         */
        foreach ($yaml['repositories'] as $repo) {
            if (empty($repo['name'])) {
                throw new Exception('source repository name is empty');
            }
            if (empty($repo['url'])) {
                throw new Exception('source repository URL is empty');
            }
            if (empty($repo['type'])) {
                throw new Exception('source repository type is empty');
            }
            if (!in_array($repo['type'], ['deb', 'rpm', 'arch', 'alpine', 'openbsd', 'freebsd'])) {
                throw new Exception('invalid source repository type');
            }

            // Case it is a deb source repository
            if ($repo['type'] == 'deb') {
                if (empty($repo['distributions'])) {
                    throw new Exception('source repository distributions is empty');
                }

                // Check that the components are specified
                foreach ($repo['distributions'] as $distribution) {
                    if (empty($distribution['components'])) {
                        throw new Exception('source repository distributions components is empty');
                    }
                }
            }

            // Case it is a rpm source repository
            if ($repo['type'] == 'rpm') {
                if (empty($repo['releasever'])) {
                    throw new Exception('source repository releasever is empty');
                }
            }

            // Case it is an arch source repository
            if ($repo['type'] == 'arch') {
                if (empty($repo['repos'])) {
                    throw new Exception('source repository repos is empty');
                }
            }

            // Case it is an alpine source repository: branches and repos are required if the URL contains $branch and $repo
            if ($repo['type'] == 'alpine') {
                if (empty($repo['branches']) and str_contains($repo['url'], '$branch')) {
                    throw new Exception('source repository branches is empty');
                }

                if (empty($repo['repos']) and str_contains($repo['url'], '$repo')) {
                    throw new Exception('source repository repos is empty');
                }
            }

            // Case it is an openbsd source repository
            if ($repo['type'] == 'openbsd') {
                if (empty($repo['versions'])) {
                    throw new Exception('source repository versions is empty');
                }
            }

            // Case it is a freebsd source repository, without versions nor architectures if its repositories are at the root of its URL (e.g. pfSense)
            if ($repo['type'] == 'freebsd') {
                if (empty($repo['versions']) and !empty($repo['archs'])) {
                    throw new Exception('source repository versions is empty');
                }

                if (empty($repo['repos'])) {
                    throw new Exception('source repository repos is empty');
                }
            }

            // If a repository with the same name already exists, then delete it before adding the new one
            if ($this->exists($repo['type'], $repo['name'])) {
                // Get the Id of the existing source repository
                $id = $this->getIdByTypeName($repo['type'], $repo['name']);

                // Delete the existing source repository
                $this->delete([$id]);
            }

            // Add the new source repository
            unset($repo['ignored-distributions']);
            $this->new($importMethod, $repo);
        }
    }

    /**
     *  Import list(s) of source repositories
     */
    public function import(array $lists): void
    {
        try {
            foreach ($lists as $sourceList) {
                $listFile = Validate::string($sourceList);

                /**
                 *  The list name is github/<type>/<name> (default list) or custom/<type>/<name> (custom list), as in the import panel
                 *  It is a path relative to the lists directory: reject any other path
                 */
                if (!preg_match('#^(github|custom)/[a-z0-9]+/[^/]+$#', $listFile) or str_contains($listFile, '..')) {
                    throw new Exception('invalid list name');
                }

                // If 'github/' string is found in the list name, then it is a default list
                if (preg_match('#^github/#', $listFile)) {
                    $listFile = str_replace('github/', '', $listFile);
                    $importMethod = 'import-github';

                    // Check that the list exists and load it
                    if (file_exists(DEFAULT_SOURCES_REPOS_LISTS_DIR . '/' . $listFile . '.yml') and is_readable(DEFAULT_SOURCES_REPOS_LISTS_DIR . '/' . $listFile . '.yml')) {
                        $content = file_get_contents(DEFAULT_SOURCES_REPOS_LISTS_DIR . '/' . $listFile . '.yml');
                    } else {
                        throw new Exception('specified list ' . basename($listFile) . '.yml not found');
                    }
                }

                // If 'custom/' string is found in the list name, then it is a custom list
                if (preg_match('#^custom/#', $listFile)) {
                    $listFile = str_replace('custom/', '', $listFile);
                    $importMethod = 'import-custom';

                    // Check that the list exists and load it
                    if (file_exists(CUSTOM_SOURCES_REPOS_LISTS_DIR . '/' . $listFile . '.yml') and is_readable(CUSTOM_SOURCES_REPOS_LISTS_DIR . '/' . $listFile . '.yml')) {
                        $content = file_get_contents(CUSTOM_SOURCES_REPOS_LISTS_DIR . '/' . $listFile . '.yml');
                    } else {
                        throw new Exception('specified list ' . basename($listFile) . '.yml not found');
                    }
                }

                if ($content === false) {
                    throw new Exception('error while reading list ' . $listFile);
                }

                $this->importYaml($content, $importMethod);
            }
        } catch (Exception $e) {
            throw new Exception('Could not import source repositories ' . $listFile . ': ' . $e->getMessage());
        }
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
