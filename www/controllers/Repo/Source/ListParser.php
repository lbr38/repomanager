<?php

namespace Controllers\Repo\Source;

use Controllers\Exception\AppException;

/**
 *  Parse and check a source repositories list (YAML file), before it is uploaded or imported
 *
 *  A list contains source repositories of a single package type, see the templates in templates/source-repositories:
 *
 *      description: My repositories     <- displayed in the lists to import (optional)
 *      type: rpm                        <- package type of the list
 *      repositories:                    <- the source repositories
 *        - name: my-repository
 *          type: rpm
 *          url: https://...
 *          releasever:
 *            - name: '9'
 *
 *  The whole list is checked and all the errors are returned at once (AppException details), each one telling where the error is
 *  (source repository, release version, GPG key...), what is wrong and what is expected, so that the list can be fixed in one go
 *  Values are kept as written in the file (e.g. a release version 9.10 is not read as the number 9.1)
 */
class ListParser
{
    public const TYPES = ['deb', 'rpm', 'arch', 'alpine', 'openbsd', 'freebsd'];

    // Fields of the list
    private const LIST_FIELDS = ['description', 'type', 'repositories'];

    // Fields of a source repository, common to all the package types
    private const REPOSITORY_FIELDS = ['name', 'type', 'description', 'url', 'ssl-authentication', 'basic-authentication'];

    // Additional fields of a source repository, by package type ('ignored-distributions' is only used by the CI tests)
    private const TYPE_FIELDS = [
        'deb'     => ['distributions', 'non-compliant', 'ignored-distributions'],
        'rpm'     => ['releasever'],
        'arch'    => ['repos', 'archs', 'gpgkeys'],
        'alpine'  => ['branches', 'repos', 'archs', 'keys'],
        'openbsd' => ['versions', 'archs', 'keys'],
        'freebsd' => ['versions', 'repos', 'archs', 'keys']
    ];

    // Items of the arch, alpine, openbsd and freebsd source repositories with an end of life date (see Items::EOL_FIELDS)
    private const EOL_FIELDS = [
        'alpine'  => ['branches'],
        'openbsd' => ['versions'],
        'freebsd' => ['versions']
    ];

    // Fields of the release versions (rpm) and distributions (deb) written at the level of the source repository, with where they belong
    private const MISPLACED_FIELDS = [
        'rpm' => [
            'gpgkeys' => "GPG keys are listed in each release version, under 'releasever'",
            'archs'   => "architectures are listed in each release version, under 'releasever'",
            'eol'     => "the end of life date is set in each release version, under 'releasever'"
        ],
        'deb' => [
            'gpgkeys'    => "GPG keys are listed in each distribution, under 'distributions'",
            'components' => "components are listed in each distribution, under 'distributions'",
            'archs'      => "architectures are listed in each component of the distributions",
            'eol'        => "the end of life date is set in each distribution, under 'distributions'"
        ]
    ];

    // How the items of a field are written, for the messages
    private const ITEM_HINT = ", each one starting with '- name:'";

    // Characters allowed besides letters and digits
    private const NAME_CHARACTERS = ['-', '_'];
    private const DIST_CHARACTERS = ['-', '_', '.', '/'];
    private const ITEM_CHARACTERS = ['-', '_', '.'];
    // Same characters as a source repository added manually: ? and & for query strings, $ for variables (e.g. $releasever), @ and : for credentials
    private const URL_CHARACTERS = ['-', '_', '/', '.', '?', '&', '$', '@', ':'];

    private array $errors = [];

    /**
     *  Parse and check a list, return it with its source repositories ready to be imported:
     *  ['description' => ..., 'type' => ..., 'repositories' => [...]]
     *  Throw an AppException with all the errors found (a list of messages) if the list is invalid
     */
    public function parse(string $content): array
    {
        $this->errors = [];

        $list = $this->parseYaml($content);

        $description = $this->checkText($list, 'description', []);
        $type = $this->checkListType($list);
        $repositories = [];

        $this->checkUnknownFields($list, self::LIST_FIELDS, []);

        if (!array_key_exists('repositories', $list) or $list['repositories'] === null) {
            $this->error([], "'repositories' is missing: list the source repositories under 'repositories:', each one starting with '- name:'");
        } elseif (!$this->isList($list['repositories'])) {
            $this->error([], "'repositories' must be a list of source repositories, each one starting with '- name:'");
        } elseif (empty($list['repositories'])) {
            $this->error([], "'repositories' is empty: add at least one source repository");
        } elseif ($type !== null) {
            $repositories = $this->checkRepositories($list['repositories'], $type);
        }

        if (!empty($this->errors)) {
            throw new AppException($this->errors);
        }

        return [
            'description' => $description,
            'type'        => $type,
            'repositories' => $repositories
        ];
    }

    /**
     *  Parse the YAML content, return the list (array of fields)
     */
    private function parseYaml(string $content): array
    {
        if (trim($content) === '') {
            throw new AppException(['The file is empty']);
        }

        if (preg_match('//u', $content) !== 1) {
            throw new AppException(['The file is not a text file encoded in UTF-8']);
        }

        // Keep numbers, booleans and dates as written: the release version 9.10 would be read as the number 9.1
        $keepAsWritten = function ($value) {
            return $value;
        };

        $callbacks = [
            'tag:yaml.org,2002:int'       => $keepAsWritten,
            'tag:yaml.org,2002:float'     => $keepAsWritten,
            'tag:yaml.org,2002:bool'      => $keepAsWritten,
            'tag:yaml.org,2002:timestamp' => $keepAsWritten
        ];

        // The syntax error is reported as a PHP warning, with its line and column
        $syntaxError = '';

        set_error_handler(function (int $errno, string $errstr) use (&$syntaxError) {
            $syntaxError = $errstr;
            return true;
        });

        try {
            // Parse all the documents of the file (separated by ---), only one is expected
            $documents = yaml_parse($content, -1, $ndocs, $callbacks);
        } finally {
            restore_error_handler();
        }

        if ($documents === false) {
            throw new AppException([$this->syntaxErrorMessage($syntaxError, $content)]);
        }

        // Ignore empty documents (e.g. a '---' at the end of the file)
        $documents = array_values(array_filter((array) $documents, function ($document) {
            return $document !== null;
        }));

        if (empty($documents)) {
            throw new AppException(['The file is empty (it only contains comments)']);
        }

        if (count($documents) > 1) {
            throw new AppException(['The file contains ' . count($documents) . " YAML documents separated by '---': a list must contain a single document, starting with the 'description', 'type' and 'repositories' fields"]);
        }

        $list = $documents[0];

        // The issue reported most often: the source repositories written at the root of the file, without the list fields
        if ($this->isList($list)) {
            throw new AppException(["The file starts with a list of source repositories: it must start with the 'description', 'type' and 'repositories' fields (e.g. 'description: My repositories', 'type: rpm', 'repositories:'), the source repositories being listed under 'repositories:', indented. See the templates in the documentation"]);
        }

        if (!is_array($list)) {
            throw new AppException(["The file must contain the 'description', 'type' and 'repositories' fields, it contains a single value: " . $this->describe($list)]);
        }

        return $list;
    }

    /**
     *  Return the message of a YAML syntax error, from the PHP warning: e.g. 'yaml_parse(): scanning error encountered during parsing:
     *  found character that cannot start any token (line 5, column 1), context while scanning for the next token (line 5, column 1)'
     */
    private function syntaxErrorMessage(string $warning, string $content): string
    {
        if (!preg_match('/encountered during parsing: (.+?) \(line (\d+), column (\d+)\)/', $warning, $matches)) {
            return 'Invalid YAML syntax' . (empty($warning) ? '' : ': ' . htmlspecialchars(preg_replace('/^yaml_parse\(\): /', '', $warning)));
        }

        [, $problem, $line, $column] = $matches;

        $message = 'Invalid YAML syntax at line ' . $line . ', column ' . $column . ': ' . htmlspecialchars($problem);

        // Hints for the most common mistakes
        $lines = preg_split('/\r\n|\n|\r/', $content);
        $errorLine = $lines[(int) $line - 1] ?? '';

        if (str_contains($errorLine, "\t")) {
            $message .= ' (this line contains a tab: YAML indentation must be made of spaces)';
        } elseif (str_contains($problem, 'mapping values are not allowed')) {
            $message .= " (a value containing ': ' must be written between quotes, e.g. description: 'Repository: main')";
        } elseif (str_contains($problem, 'did not find expected')) {
            $message .= ' (check the indentation of this line and of the previous ones)';
        }

        return $message;
    }

    /**
     *  Check the package type of the list, return it or null if invalid
     */
    private function checkListType(array $list): string|null
    {
        $type = $list['type'] ?? null;

        if ($type === null or $type === '') {
            $this->error([], "'type' is missing: the package type of the list (" . implode(', ', self::TYPES) . ')');
            return null;
        }

        if (!is_string($type) or !in_array($type, self::TYPES, true)) {
            $this->error([], "'type' is invalid: " . $this->describe($type) . ' (expected: ' . implode(', ', self::TYPES) . ')');
            return null;
        }

        return $type;
    }

    /**
     *  Check the source repositories of the list, return them ready to be imported
     */
    private function checkRepositories(array $repositories, string $listType): array
    {
        $checked = [];
        $names = [];

        foreach ($repositories as $index => $repository) {
            $location = ['Source repository #' . ($index + 1) . (is_array($repository) ? $this->nameOf($repository) : '')];

            if (!$this->isMap($repository)) {
                $this->error($location, "must contain the fields of the source repository ('name', 'type', 'url'...), found " . $this->describe($repository));
                continue;
            }

            $name = $this->checkName($repository, 'name', $location, self::NAME_CHARACTERS, 'letters, digits, - and _');

            // Two source repositories with the same name: the second one would replace the first one
            if ($name !== null) {
                if (isset($names[$name])) {
                    $this->error($location, $this->quote('name: ' . $name) . ' is already used by source repository #' . $names[$name] . ': each source repository must have its own name');
                } else {
                    $names[$name] = $index + 1;
                }
            }

            $this->checkRepositoryType($repository, $listType, $location);

            // The fields of the package type of the list are expected, even if the type of the source repository is wrong
            $this->checkUnknownFields($repository, array_merge(self::REPOSITORY_FIELDS, self::TYPE_FIELDS[$listType]), $location, self::MISPLACED_FIELDS[$listType] ?? []);

            $description = $this->checkText($repository, 'description', $location);
            $url = $this->checkUrl($repository, $location);

            $definition = $repository;
            $definition['name'] = $name;
            $definition['type'] = $listType;
            $definition['description'] = $description;
            $definition['url'] = $url;

            // Package type specific fields
            if ($listType == 'deb') {
                $definition = $this->checkDeb($definition, $location);
            }

            if ($listType == 'rpm') {
                $definition['releasever'] = $this->checkReleasevers($repository, $location);
            }

            if ($listType == 'arch') {
                $definition['repos'] = $this->checkItems($repository, 'repos', true, false, $location, 'list the repositories that replace $repo in the URL' . self::ITEM_HINT . ' (e.g. - name: core)');
                $definition['archs'] = $this->checkItems($repository, 'archs', false, false, $location, 'list the architectures' . self::ITEM_HINT . ' (e.g. - name: x86_64)');
                $definition['gpgkeys'] = $this->checkGpgKeys($repository, $location);
            }

            if ($listType == 'alpine') {
                // Branches and repositories replace $branch and $repo in the URL: they are only required if the URL contains them
                $definition['branches'] = $this->checkItems($repository, 'branches', str_contains((string) $url, '$branch'), true, $location, 'the URL contains $branch: list the branches that replace it' . self::ITEM_HINT . ' (e.g. - name: v3.22)');
                $definition['repos'] = $this->checkItems($repository, 'repos', str_contains((string) $url, '$repo'), false, $location, 'the URL contains $repo: list the repositories that replace it' . self::ITEM_HINT . ' (e.g. - name: main)');
                $definition['archs'] = $this->checkItems($repository, 'archs', false, false, $location, 'list the architectures' . self::ITEM_HINT . ' (e.g. - name: x86_64)');
                $definition['keys'] = $this->checkKeys($repository, $location);
            }

            if ($listType == 'openbsd') {
                $definition['versions'] = $this->checkItems($repository, 'versions', true, true, $location, 'list the OpenBSD versions' . self::ITEM_HINT . " (e.g. - name: '7.7')");
                $definition['archs'] = $this->checkItems($repository, 'archs', false, false, $location, 'list the architectures' . self::ITEM_HINT . ' (e.g. - name: amd64)');
                $definition['keys'] = $this->checkKeys($repository, $location);
            }

            if ($listType == 'freebsd') {
                // Without versions nor architectures, the repositories are at the root of the URL (e.g. pfSense)
                $definition['versions'] = $this->checkItems($repository, 'versions', !empty($repository['archs']), true, $location, 'list the FreeBSD versions' . self::ITEM_HINT . " (e.g. - name: '15'), required with architectures");
                $definition['repos'] = $this->checkItems($repository, 'repos', true, false, $location, 'list the repositories' . self::ITEM_HINT . ' (e.g. - name: quarterly)');
                $definition['archs'] = $this->checkItems($repository, 'archs', false, false, $location, 'list the architectures' . self::ITEM_HINT . ' (e.g. - name: amd64)');
                $definition['keys'] = $this->checkKeys($repository, $location);
            }

            $definition = $this->checkSslAuthentication($definition, $location);
            $definition = $this->checkBasicAuthentication($definition, $location);

            // Empty optional fields are not stored
            foreach (['gpgkeys', 'keys', 'archs', 'branches', 'repos', 'versions'] as $field) {
                if (array_key_exists($field, $definition) and empty($definition[$field]) and !array_key_exists($field, $repository)) {
                    unset($definition[$field]);
                }
            }

            $checked[] = $definition;
        }

        return $checked;
    }

    /**
     *  Check the package type of a source repository: the type of the list
     */
    private function checkRepositoryType(array $repository, string $listType, array $location): void
    {
        $type = $repository['type'] ?? null;

        if ($type === null or $type === '') {
            $this->error($location, "'type' is missing: it must be " . $this->quote($listType) . ', the type of the list');
            return;
        }

        if ($type !== $listType) {
            $this->error($location, "'type' is " . $this->describe($type) . ' but the type of the list is ' . $this->quote($listType) . ': a list contains source repositories of a single type');
        }
    }

    /**
     *  Check the URL of a source repository, return it without its trailing slash
     */
    private function checkUrl(array $repository, array $location): string|null
    {
        $url = $repository['url'] ?? null;

        if ($url === null or (is_string($url) and trim($url) === '')) {
            $this->error($location, "'url' is missing: the URL of the source repository (http:// or https://)");
            return null;
        }

        if (!is_string($url)) {
            $this->error($location, "'url' must be a URL, found " . $this->describe($url));
            return null;
        }

        $url = rtrim(trim($url), '/');

        if (!preg_match('#^https?://.+#', $url)) {
            $this->error($location, "'url' must start with http:// or https://, found " . $this->quote($url));
            return null;
        }

        $invalid = $this->invalidCharacters($url, self::URL_CHARACTERS);

        if (!empty($invalid)) {
            $this->error($location, "'url' contains characters that are not allowed: " . implode(' ', $invalid) . ' (allowed: letters, digits and ' . implode(' ', self::URL_CHARACTERS) . ')');
            return null;
        }

        return $url;
    }

    /**
     *  Check the fields of a deb source repository: distributions, their components and GPG keys
     */
    private function checkDeb(array $definition, array $location): array
    {
        unset($definition['ignored-distributions']);

        // Repository that does not follow the standard Debian repository structure
        if (array_key_exists('non-compliant', $definition)) {
            $nonCompliant = $definition['non-compliant'];

            if (!in_array($nonCompliant, ['true', 'false', null], true)) {
                $this->error($location, "'non-compliant' must be true or false, found " . $this->describe($nonCompliant));
            }

            $definition['non-compliant'] = $nonCompliant === 'true' ? 'true' : 'false';
        }

        $distributions = $this->checkList($definition, 'distributions', true, $location, "list the distributions" . self::ITEM_HINT . ' (e.g. - name: bookworm)');
        $names = [];

        foreach ($distributions as $index => $distribution) {
            $distributionLocation = array_merge($location, ['distributions #' . ($index + 1) . (is_array($distribution) ? $this->nameOf($distribution) : '')]);

            if (!$this->isMap($distribution)) {
                $this->error($distributionLocation, $this->writeAsName($distribution, 'distribution') . ", followed by its 'components'");
                continue;
            }

            $this->checkUnknownFields($distribution, ['name', 'description', 'eol', 'components', 'gpgkeys'], $distributionLocation);

            $name = $this->checkName($distribution, 'name', $distributionLocation, self::DIST_CHARACTERS, 'letters, digits, - _ . and /');
            $this->checkDuplicate($names, $name, $distributionLocation, 'distribution');

            $distributions[$index]['name'] = $name;
            $distributions[$index]['description'] = $this->checkText($distribution, 'description', $distributionLocation);
            $this->checkEol($distribution, $distributionLocation);

            // Components of the distribution (e.g. main, contrib)
            $components = $this->checkList($distribution, 'components', true, $distributionLocation, "list the components" . self::ITEM_HINT . ' (e.g. - name: main)');
            $componentNames = [];

            foreach ($components as $componentIndex => $component) {
                $componentLocation = array_merge($distributionLocation, ['components #' . ($componentIndex + 1) . (is_array($component) ? $this->nameOf($component) : '')]);

                if (!$this->isMap($component)) {
                    $this->error($componentLocation, $this->writeAsName($component, 'component'));
                    continue;
                }

                $this->checkUnknownFields($component, ['name', 'description', 'archs'], $componentLocation);

                $componentName = $this->checkName($component, 'name', $componentLocation, self::NAME_CHARACTERS, 'letters, digits, - and _');
                $this->checkDuplicate($componentNames, $componentName, $componentLocation, 'component');

                $components[$componentIndex]['name'] = $componentName;
                $components[$componentIndex]['description'] = $this->checkText($component, 'description', $componentLocation);

                if (array_key_exists('archs', $component)) {
                    $components[$componentIndex]['archs'] = $this->checkArchList($component, $componentLocation);
                }
            }

            $distributions[$index]['components'] = $components;

            if (array_key_exists('gpgkeys', $distribution)) {
                $distributions[$index]['gpgkeys'] = $this->checkGpgKeys($distribution, $distributionLocation);
            }
        }

        $definition['distributions'] = $distributions;

        return $definition;
    }

    /**
     *  Check the release versions of a rpm source repository
     */
    private function checkReleasevers(array $repository, array $location): array
    {
        $releasevers = $this->checkList($repository, 'releasever', true, $location, "list the release versions" . self::ITEM_HINT . " (e.g. - name: '9')");
        $names = [];

        foreach ($releasevers as $index => $releasever) {
            $releaseverLocation = array_merge($location, ['releasever #' . ($index + 1) . (is_array($releasever) ? $this->nameOf($releasever) : '')]);

            if (!$this->isMap($releasever)) {
                $this->error($releaseverLocation, $this->writeAsName($releasever, 'release version'));
                continue;
            }

            $this->checkUnknownFields($releasever, ['name', 'description', 'eol', 'archs', 'gpgkeys'], $releaseverLocation);

            $name = $this->checkName($releasever, 'name', $releaseverLocation, self::DIST_CHARACTERS, 'letters, digits, - _ . and /');
            $this->checkDuplicate($names, $name, $releaseverLocation, 'release version');

            $releasevers[$index]['name'] = $name;
            $releasevers[$index]['description'] = $this->checkText($releasever, 'description', $releaseverLocation);
            $this->checkEol($releasever, $releaseverLocation);

            if (array_key_exists('archs', $releasever)) {
                $releasevers[$index]['archs'] = $this->checkArchList($releasever, $releaseverLocation);
            }

            if (array_key_exists('gpgkeys', $releasever)) {
                $releasevers[$index]['gpgkeys'] = $this->checkGpgKeys($releasever, $releaseverLocation);
            }
        }

        return $releasevers;
    }

    /**
     *  Check the items of an arch, alpine, openbsd or freebsd source repository field (e.g. repos, archs, branches, versions):
     *  each item is a name, a description and, for some fields, an end of life date (see Items)
     *  $hint: what the items are and how they are written, for the messages
     */
    private function checkItems(array $repository, string $field, bool $required, bool $hasEol, array $location, string $hint): array
    {
        $items = $this->checkList($repository, $field, $required, $location, $hint);
        $names = [];
        $fields = $hasEol ? ['name', 'description', 'eol'] : ['name', 'description'];

        foreach ($items as $index => $item) {
            $itemLocation = array_merge($location, [$field . ' #' . ($index + 1) . (is_array($item) ? $this->nameOf($item) : '')]);

            if (!$this->isMap($item)) {
                $this->error($itemLocation, $this->writeAsName($item, 'name'));
                continue;
            }

            $this->checkUnknownFields($item, $fields, $itemLocation);

            $name = $this->checkName($item, 'name', $itemLocation, self::ITEM_CHARACTERS, 'letters, digits, - _ and .');

            // Used as a directory name
            if ($name !== null and str_starts_with($name, '.')) {
                $this->error($itemLocation, "'name' cannot start with a dot");
            }

            $this->checkDuplicate($names, $name, $itemLocation, 'item');

            $items[$index]['name'] = $name;
            $items[$index]['description'] = $this->checkText($item, 'description', $itemLocation);

            if ($hasEol) {
                $items[$index]['eol'] = $this->checkEol($item, $itemLocation);
            }
        }

        return $items;
    }

    /**
     *  Check the architectures of a deb component or of a rpm release version: a list of names (e.g. - x86_64)
     */
    private function checkArchList(array $parent, array $location): array
    {
        $archs = $this->checkList($parent, 'archs', false, $location, 'list the architectures, each one on its own line (e.g. - x86_64)');

        foreach ($archs as $index => $arch) {
            if (!is_string($arch) or $arch === '') {
                $this->error($location, "'archs' #" . ($index + 1) . ' must be an architecture name (e.g. - x86_64), found ' . $this->describe($arch));
                continue;
            }

            $invalid = $this->invalidCharacters($arch, self::NAME_CHARACTERS);

            if (!empty($invalid)) {
                $this->error($location, 'architecture ' . $this->quote($arch) . ' contains characters that are not allowed: ' . implode(' ', $invalid) . ' (allowed: letters, digits, - and _)');
            }
        }

        return $archs;
    }

    /**
     *  Check the GPG keys of a deb distribution, a rpm release version or an arch source repository
     *  Each key is given by its fingerprint (downloaded from a keyserver) or by the URL of the key file
     */
    private function checkGpgKeys(array $parent, array $location): array
    {
        $gpgKeys = $this->checkList($parent, 'gpgkeys', false, $location, "list the GPG keys, each one written '- fingerprint: &lt;fingerprint&gt;' or '- link: &lt;URL of the key file&gt;'");

        foreach ($gpgKeys as $index => $gpgKey) {
            $keyLocation = array_merge($location, ['gpgkeys #' . ($index + 1)]);

            if (!$this->isMap($gpgKey)) {
                $this->error($keyLocation, "must be written '- fingerprint: &lt;fingerprint&gt;' or '- link: &lt;URL of the key&gt;', found " . $this->describe($gpgKey));
                continue;
            }

            $this->checkUnknownFields($gpgKey, ['fingerprint', 'link'], $keyLocation);

            $fingerprint = $gpgKey['fingerprint'] ?? null;
            $link = $gpgKey['link'] ?? null;

            // e.g. the '- fingerprint:' or '- link:' line of the templates left empty
            if (($fingerprint === null or $fingerprint === '') and ($link === null or $link === '')) {
                if (array_key_exists('fingerprint', $gpgKey)) {
                    $this->error($keyLocation, "'fingerprint' is empty: write the fingerprint of the GPG key, or remove this line");
                } elseif (array_key_exists('link', $gpgKey)) {
                    $this->error($keyLocation, "'link' is empty: write the URL of the GPG key file, or remove this line");
                } else {
                    $this->error($keyLocation, "'fingerprint' or 'link' is missing");
                }

                continue;
            }

            if (!empty($fingerprint) and !empty($link)) {
                $this->error($keyLocation, "contains both 'fingerprint' and 'link': write each GPG key on its own line ('- fingerprint: ...' or '- link: ...')");
                continue;
            }

            if (!empty($fingerprint)) {
                $normalized = is_string($fingerprint) ? strtoupper(preg_replace('/^0x/i', '', str_replace(' ', '', trim($fingerprint)))) : '';

                if (!preg_match('/^([0-9A-F]{16}|[0-9A-F]{40})$/', $normalized)) {
                    $this->error($keyLocation, "'fingerprint' is not a GPG key fingerprint: " . $this->describe($fingerprint) . ' (expected 40 hexadecimal characters, e.g. A7236886F3CCCAAD148A27F80E98404D386FA1D9)');
                }
            }

            if (!empty($link) and (!is_string($link) or !preg_match('#^https?://.+#', trim($link)))) {
                $this->error($keyLocation, "'link' must be the URL of the GPG key file, starting with http:// or https://, found " . $this->describe($link));
            }
        }

        return $gpgKeys;
    }

    /**
     *  Check the public keys of an alpine, openbsd or freebsd source repository: downloaded from their link, or given with their name and content
     */
    private function checkKeys(array $repository, array $location): array
    {
        $keys = $this->checkList($repository, 'keys', false, $location, "list the keys, each one written '- link: &lt;URL of the key&gt;'");

        foreach ($keys as $index => $key) {
            $keyLocation = array_merge($location, ['keys #' . ($index + 1)]);

            if (!$this->isMap($key)) {
                $this->error($keyLocation, "must be written '- link: &lt;URL of the key&gt;', found " . $this->describe($key));
                continue;
            }

            $this->checkUnknownFields($key, ['link', 'name', 'content'], $keyLocation);

            $link = $key['link'] ?? null;
            $content = $key['content'] ?? null;

            if (!empty($content)) {
                if (!is_string($content)) {
                    $this->error($keyLocation, "'content' must be the content of the key, found " . $this->describe($content));
                }

                if (empty($key['name'])) {
                    $this->error($keyLocation, "'name' is missing: a key given by its 'content' must have a name, the name of the key file");
                }

                continue;
            }

            if ($link === null or $link === '') {
                $this->error($keyLocation, "'link' is empty: write the URL of the key, or remove this key");
                continue;
            }

            if (!is_string($link) or !preg_match('#^https?://.+#', trim($link))) {
                $this->error($keyLocation, "'link' must be the URL of the key, starting with http:// or https://, found " . $this->describe($link));
            }

            if (array_key_exists('name', $key) and $key['name'] !== null and !is_string($key['name'])) {
                $this->error($keyLocation, "'name' must be the name of the key file, found " . $this->describe($key['name']));
            }
        }

        return $keys;
    }

    /**
     *  Check the SSL authentication of a source repository (certificate, private key and CA certificate), drop the empty values
     *  The templates contain the first line of each one: they must be pasted entirely, or the section removed
     */
    private function checkSslAuthentication(array $definition, array $location): array
    {
        if (!array_key_exists('ssl-authentication', $definition)) {
            return $definition;
        }

        $ssl = $definition['ssl-authentication'];
        $sslLocation = array_merge($location, ['ssl-authentication']);
        $values = [];

        if ($ssl !== null and !$this->isMap($ssl)) {
            $this->error($sslLocation, "must contain the 'certificate', 'private-key' and 'ca-certificate' fields, found " . $this->describe($ssl));
            unset($definition['ssl-authentication']);
            return $definition;
        }

        foreach ((array) $ssl as $field => $value) {
            if (!in_array($field, ['certificate', 'private-key', 'ca-certificate'], true)) {
                continue;
            }

            if ($value === null or $value === '') {
                continue;
            }

            if (!is_string($value)) {
                $this->error($sslLocation, $this->quote($field) . ' must be in PEM format (text), found ' . $this->describe($value));
                continue;
            }

            if (!preg_match('/-----BEGIN [A-Z0-9 ]+-----.+-----END [A-Z0-9 ]+-----/s', $value)) {
                $this->error($sslLocation, $this->quote($field) . " is incomplete: paste it entirely, from its '-----BEGIN' line to its '-----END' line, or remove the 'ssl-authentication' section if the source repository does not require it");
                continue;
            }

            $values[$field] = $value;
        }

        $this->checkUnknownFields((array) $ssl, ['certificate', 'private-key', 'ca-certificate'], $sslLocation);

        if (empty($values)) {
            unset($definition['ssl-authentication']);
        } else {
            $definition['ssl-authentication'] = $values;
        }

        return $definition;
    }

    /**
     *  Check the HTTP basic authentication of a source repository (username and password), dropped if the username is empty
     */
    private function checkBasicAuthentication(array $definition, array $location): array
    {
        if (!array_key_exists('basic-authentication', $definition)) {
            return $definition;
        }

        $auth = $definition['basic-authentication'];
        $authLocation = array_merge($location, ['basic-authentication']);

        if ($auth !== null and !$this->isMap($auth)) {
            $this->error($authLocation, "must contain the 'username' and 'password' fields, found " . $this->describe($auth));
            unset($definition['basic-authentication']);
            return $definition;
        }

        $this->checkUnknownFields((array) $auth, ['username', 'password'], $authLocation);

        $username = $auth['username'] ?? null;
        $password = $auth['password'] ?? null;

        if ($username === null or $username === '') {
            unset($definition['basic-authentication']);
            return $definition;
        }

        if (!is_string($username) or ($password !== null and !is_string($password))) {
            $this->error($authLocation, "'username' and 'password' must be text values");
            return $definition;
        }

        // A colon is not allowed in a basic authentication username (RFC 7617)
        if (str_contains($username, ':')) {
            $this->error($authLocation, "'username' cannot contain a colon");
        }

        $definition['basic-authentication'] = ['username' => trim($username), 'password' => $password ?? ''];

        return $definition;
    }

    /**
     *  Check a list field (e.g. releasever), return its items or an empty array if missing or invalid
     *  $hint: how the items are written, for the messages
     */
    private function checkList(array $parent, string $field, bool $required, array $location, string $hint): array
    {
        $value = $parent[$field] ?? null;

        if ($value === null) {
            if ($required) {
                $this->error($location, $this->quote($field) . ' is missing: ' . $hint);
            }

            return [];
        }

        if (!$this->isList($value)) {
            $this->error($location, $this->quote($field) . ' must be a list: ' . $hint . ', found ' . $this->describe($value));
            return [];
        }

        if (empty($value) and $required) {
            $this->error($location, $this->quote($field) . ' is empty: ' . $hint);
        }

        return $value;
    }

    /**
     *  Check a required name field, return it or null if invalid
     */
    private function checkName(array $parent, string $field, array $location, array $allowedCharacters, string $allowedDescription): string|null
    {
        $name = $parent[$field] ?? null;

        if ($name === null or (is_string($name) and trim($name) === '')) {
            $this->error($location, $this->quote($field) . ' is missing');
            return null;
        }

        if (!is_string($name)) {
            $this->error($location, $this->quote($field) . ' must be a name, found ' . $this->describe($name));
            return null;
        }

        $name = trim($name);
        $invalid = $this->invalidCharacters($name, $allowedCharacters);

        if (!empty($invalid)) {
            $this->error($location, $this->quote($field . ': ' . $name) . ' contains characters that are not allowed: ' . implode(' ', $invalid) . ' (allowed: ' . $allowedDescription . ')');
            return null;
        }

        return $name;
    }

    /**
     *  Check an optional text field (e.g. description), return it or an empty string
     *  The text is displayed in the web interface: HTML is not allowed
     */
    private function checkText(array $parent, string $field, array $location): string
    {
        $text = $parent[$field] ?? null;

        if ($text === null) {
            return '';
        }

        if (!is_string($text)) {
            $this->error($location, $this->quote($field) . ' must be a text, found ' . $this->describe($text));
            return '';
        }

        $invalid = array_values(array_intersect(['<', '>', '"'], $this->characters($text)));

        if (!empty($invalid)) {
            $this->error($location, $this->quote($field) . ' contains characters that are not allowed: ' . htmlspecialchars(implode(' ', array_unique($invalid))));
            return '';
        }

        return trim($text);
    }

    /**
     *  Check an optional end of life date, return it or an empty string
     */
    private function checkEol(array $parent, array $location): string
    {
        $eol = $parent['eol'] ?? null;

        if ($eol === null or $eol === '') {
            return '';
        }

        if (!is_string($eol) or !preg_match('/^\d{4}-\d{2}-\d{2}$/', $eol)) {
            $this->error($location, "'eol' must be a date written YYYY-MM-DD (e.g. 2030-06-30), found " . $this->describe($eol));
            return '';
        }

        return $eol;
    }

    /**
     *  Report a name used twice in the same list (e.g. two release versions '9')
     */
    private function checkDuplicate(array &$names, string|null $name, array $location, string $label): void
    {
        if ($name === null) {
            return;
        }

        if (in_array($name, $names, true)) {
            $this->error($location, 'the ' . $label . ' ' . $this->quote($name) . ' is defined twice');
            return;
        }

        $names[] = $name;
    }

    /**
     *  Report the unknown fields of a set of fields, e.g. a mistyped 'gpgkey' instead of 'gpgkeys'
     *  $misplaced: known fields that belong to another level, with where they belong (e.g. the GPG keys of a rpm release version)
     */
    private function checkUnknownFields(array $fields, array $expected, array $location, array $misplaced = []): void
    {
        foreach (array_keys($fields) as $field) {
            if (in_array($field, $expected, true)) {
                continue;
            }

            $field = (string) $field;
            $message = 'unknown field ' . $this->quote($field);
            $closest = $this->closest($field, $expected);

            if ($closest !== null) {
                $message .= ' (did you mean ' . $this->quote($closest) . '?)';
            } else {
                $closest = $this->closest($field, array_keys($misplaced));

                if ($closest !== null) {
                    $message .= ': ' . $misplaced[$closest];
                }
            }

            $this->error($location, $message . '. Expected fields: ' . implode(', ', $expected));
        }
    }

    /**
     *  Return the field the closest to a mistyped field (e.g. 'gpgkeys' for 'gpgkey'), or null if none is close enough
     */
    private function closest(string $field, array $fields): string|null
    {
        foreach ($fields as $candidate) {
            if (levenshtein(strtolower($field), $candidate) <= max(1, intdiv(strlen($field), 3))) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     *  Message for an item written as a single value instead of '- name: <value>' (e.g. '- main' instead of '- name: main')
     */
    private function writeAsName(mixed $item, string $label): string
    {
        if (is_string($item) and $item !== '') {
            return 'must be written ' . $this->quote('- name: ' . $item) . ' instead of ' . $this->quote('- ' . $item);
        }

        return "must be written '- name: &lt;" . $label . "&gt;', found " . $this->describe($item);
    }

    /**
     *  Return the characters of a value that are not letters, digits or one of the allowed characters (each one once)
     */
    private function invalidCharacters(string $value, array $allowedCharacters): array
    {
        $remaining = preg_replace('/[a-zA-Z0-9]/', '', str_replace($allowedCharacters, '', $value));
        $invalid = [];

        foreach (array_unique($this->characters($remaining)) as $character) {
            $invalid[] = $character === ' ' ? 'space' : htmlspecialchars($character);
        }

        return $invalid;
    }

    /**
     *  Return ' (name)' to locate an item by its name in the messages, or an empty string
     */
    private function nameOf(array $item): string
    {
        $name = $item['name'] ?? null;

        if (!is_string($name) or trim($name) === '') {
            return '';
        }

        return ' (' . htmlspecialchars($this->shorten(trim($name), 50)) . ')';
    }

    /**
     *  Return a value between quotes for the messages, escaped and shortened
     */
    private function quote(string $value): string
    {
        return "'" . htmlspecialchars($this->shorten($value, 80)) . "'";
    }

    /**
     *  Describe a value found in the file, for the messages
     */
    private function describe(mixed $value): string
    {
        if ($value === null) {
            return 'an empty value';
        }

        if (is_array($value)) {
            return $this->isList($value) ? 'a list' : 'a set of fields (' . htmlspecialchars($this->shorten(implode(', ', array_keys($value)), 80)) . ')';
        }

        return $this->quote((string) $value);
    }

    /**
     *  Return the characters of an UTF-8 text (the mbstring extension is not installed)
     */
    private function characters(string $text): array
    {
        return preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     *  Return a text shortened to $length characters, ending with '...' if it was longer
     */
    private function shorten(string $text, int $length): string
    {
        if (strlen($text) <= $length) {
            return $text;
        }

        $characters = $this->characters($text);

        if (count($characters) <= $length) {
            return $text;
        }

        return implode('', array_slice($characters, 0, $length - 3)) . '...';
    }

    /**
     *  Return true if the value is a YAML list (- item), not a set of fields
     */
    private function isList(mixed $value): bool
    {
        return is_array($value) and array_is_list($value);
    }

    /**
     *  Return true if the value is a set of fields (key: value)
     */
    private function isMap(mixed $value): bool
    {
        return is_array($value) and !empty($value) and !array_is_list($value);
    }

    /**
     *  Add an error, located in the list (e.g. ['Source repository #1 (my-repo)', 'releasever #2 (9)'])
     */
    private function error(array $location, string $message): void
    {
        if (empty($location)) {
            $this->errors[] = ucfirst($message);
            return;
        }

        $this->errors[] = implode(', ', $location) . ': ' . $message;
    }
}
