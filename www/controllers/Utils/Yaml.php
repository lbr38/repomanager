<?php

namespace Controllers\Utils;

use Exception;

class Yaml
{
    /**
     *  Parse a YAML content, see yaml_parse() for the parameters
     *  If its syntax is invalid, an exception is thrown with a message ready to be displayed: where the error is, and how to fix the most common mistakes
     */
    public static function parse(string $content, int $position = 0, array $callbacks = []): mixed
    {
        // The syntax error is reported as a PHP warning, with its line and column
        $syntaxError = '';

        set_error_handler(function (int $errno, string $errstr) use (&$syntaxError) {
            $syntaxError = $errstr;
            return true;
        });

        try {
            $data = yaml_parse($content, $position, $ndocs, $callbacks);
        } finally {
            restore_error_handler();
        }

        if ($data === false) {
            throw new Exception(self::syntaxErrorMessage($syntaxError, $content));
        }

        return $data;
    }

    /**
     *  Return the message of a YAML syntax error, from the PHP warning: e.g. 'yaml_parse(): scanning error encountered during parsing:
     *  found character that cannot start any token (line 5, column 1), context while scanning for the next token (line 5, column 1)'
     */
    private static function syntaxErrorMessage(string $warning, string $content): string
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
}
