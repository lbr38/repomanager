<?php

namespace Controllers;

use Controllers\App\DebugMode;
use Exception;
use JsonException;

class HttpRequest
{
    private $ch;

    public function __construct()
    {
        // Initialize curl handle
        $this->ch = curl_init();
    }

    public function __destruct()
    {
        // Close curl handle
        if ($this->ch !== null) {
            curl_close($this->ch);
        }
    }

    /**
     *  Check if a URL is reachable
     */
    public function reachable(array $params) : string|array|null
    {
        // Perform a HEAD request to check URL reachability without downloading the response body
        try {
            $params['headRequest'] = true;

            return $this->get($params);
        } catch (Exception $e) {
            // Some servers don't support HEAD requests and return 405 Method Not Allowed, fall back to a standard GET request
            if (str_contains($e->getMessage(), '405')) {
                unset($params['headRequest']);
                $params['returnOutput'] = true;

                return $this->get($params);
            }

            throw $e;
        }
    }

    /**
     *  Perform a GET request
     *  Returns the result as a string or saves it to a file (and returns true)
     */
    public function get(array $params, bool $parseJson = false, string $jsonExtract = '') : string|array|null
    {
        $fp = null;

        try {
            // Enable HEAD mode when requested (check URL reachability without downloading the response body)
            $headRequest = !empty($params['headRequest']);

            // If the target must be saved as a file directly
            $saveToFile = !empty($params['save']);

            // If the output must be returned directly, parsed as JSON, or saved to a file, then capture the output
            $shouldCaptureOutput = (isset($params['returnOutput']) && $params['returnOutput'] === true) || $parseJson || !empty($params['outputToFile']);

            // Reset the handle to avoid leaking options between requests when the instance is reused.
            curl_reset($this->ch);

            // Set verbose output if debug mode is enabled
            if (DebugMode::enabled()) {
                curl_setopt($this->ch, CURLOPT_VERBOSE, true);
            }

            // Set URL
            curl_setopt($this->ch, CURLOPT_URL, $params['url']);

            // Set max connect timeout (default 10 seconds)
            curl_setopt($this->ch, CURLOPT_CONNECTTIMEOUT, isset($params['connectTimeout']) ? $params['connectTimeout'] : 10);

            // Set max transfer timeout (default 30 seconds)
            curl_setopt($this->ch, CURLOPT_TIMEOUT, isset($params['timeout']) ? $params['timeout'] : 30);

            // Use compression if supported
            curl_setopt($this->ch, CURLOPT_ENCODING, '');

            // Fail if http return code is >= 400
            curl_setopt($this->ch, CURLOPT_FAILONERROR, true);

            // Follow redirects
            curl_setopt($this->ch, CURLOPT_FOLLOWLOCATION, true);

            // Stream by default unless the caller explicitly needs the response body in memory.
            curl_setopt($this->ch, CURLOPT_RETURNTRANSFER, !$saveToFile && !$headRequest && $shouldCaptureOutput);

            // Keep headers out of the body and allow HEAD requests for reachability checks.
            curl_setopt($this->ch, CURLOPT_HEADER, false);
            curl_setopt($this->ch, CURLOPT_NOBODY, $headRequest);

            // Set proxy if specified
            if (!empty($params['proxy'])) {
                curl_setopt($this->ch, CURLOPT_PROXY, $params['proxy']);
            }

            // Set headers if specified
            if (!empty($params['headers']) && is_array($params['headers'])) {
                curl_setopt($this->ch, CURLOPT_HTTPHEADER, $params['headers']);
            }

            // If a custom SSL certificate path is specified
            if (!empty($params['sslCertificatePath'])) {
                curl_setopt($this->ch, CURLOPT_SSLCERT, $params['sslCertificatePath']);
            }

            // If a custom SSL private key path is specified
            if (!empty($params['sslPrivateKeyPath'])) {
                curl_setopt($this->ch, CURLOPT_SSLKEY, $params['sslPrivateKeyPath']);
            }

            // If a custom CA certificate path is specified
            if (!empty($params['sslCaCertificatePath'])) {
                curl_setopt($this->ch, CURLOPT_CAINFO, $params['sslCaCertificatePath']);
            }

            // If basic authentication credentials are specified (not sent to other hosts on redirect)
            if (!empty($params['basicAuthUsername'])) {
                curl_setopt($this->ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
                curl_setopt($this->ch, CURLOPT_USERNAME, $params['basicAuthUsername']);
                curl_setopt($this->ch, CURLOPT_PASSWORD, $params['basicAuthPassword'] ?? '');
            }

            // If HTTP version 1.1 is requested
            if (isset($params['http1.1']) && $params['http1.1'] === true) {
                curl_setopt($this->ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
            }

            // Add a custom user agent to avoid being blocked by some servers
            curl_setopt($this->ch, CURLOPT_USERAGENT, 'Repomanager (+https://github.com/lbr38/repomanager)');

            // If the target must be saved as a file directly
            if ($saveToFile) {
                if ($headRequest) {
                    throw new Exception('save cannot be used with headRequest');
                }

                // Open the file for writing
                $fp = fopen($params['save'], "w");

                if ($fp === false) {
                    throw new Exception('Unable to open file for writing: ' . $params['save']);
                }

                // Set curl to write output directly to the file
                curl_setopt($this->ch, CURLOPT_FILE, $fp);
            }

            /**
             *  Execute curl request
             */

            // If the output must be returned directly, parsed as JSON, or saved to a file, then capture the output
            if ($shouldCaptureOutput) {
                if (!$output = curl_exec($this->ch)) {
                    throw new Exception($this->curlError());
                }
            } else {
                if (!curl_exec($this->ch)) {
                    throw new Exception($this->curlError());
                }
            }

            // Check that the http return code is 200 (the file has been downloaded)
            $status = curl_getinfo($this->ch);

            // If return code is not 200
            if ($status['http_code'] != 200) {
                throw new Exception($this->httpError($status['http_code']));
            }

            /**
             *  If the JSON must be parsed to extract specific values
             */
            if ($parseJson) {
                // Decode JSON
                try {
                    $output = json_decode($output, false, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException $e) {
                    throw new Exception('JSON decode error: ' . $e->getMessage());
                }

                // If a specific JSON parsing path is specified, extract that part of the JSON
                if (!empty($jsonExtract)) {
                    // Extract the desired part of the JSON
                    $output = array_column($output, $jsonExtract);

                    // For debug purposes, list all extracted values
                    /*foreach ($output as $value) {
                        CliLog::log('Tag: ' . $value);
                    }*/
                }
            }

            // Case the output must be written to a file
            if (!empty($params['outputToFile'])) {
                // If the output is a string, write it directly
                if (is_string($output)) {
                    $write = file_put_contents($params['outputToFile'], trim($output));
                }

                // If the output is an array or object, encode it as JSON
                if (is_array($output) || is_object($output)) {
                    try {
                        $write = file_put_contents($params['outputToFile'], json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                    } catch (JsonException $e) {
                        throw new Exception('JSON encode error: ' . $e->getMessage());
                    }
                }

                // If writing to the file failed
                if ($write === false) {
                    throw new Exception('unable to write to output file ' . $params['outputToFile']);
                }
            }

            // Case the target must be saved as a file directly
            if ($saveToFile) {
                // Reset option for next calls if handle is reused
                curl_setopt($this->ch, CURLOPT_FILE, null);
            }

            /**
             *  If the output must be returned directly
             *  It can be a string (raw output) or an array/object (decoded JSON) or parsed JSON
             */
            if (!empty($output)) {
                return $output;
            }

            return null;
        } catch (Exception $e) {
            throw new Exception('HTTP request error: ' . $e->getMessage());
        } finally {
            if (is_resource($fp)) {
                fclose($fp);
            }
        }
    }

    /**
     *  Return the error message of a failed curl request
     *  With CURLOPT_FAILONERROR, curl fails when the HTTP return code is >= 400: this code is then reported
     *  as an HTTP error, so that callers can recognize it (e.g. a missing file, which is not retried)
     */
    private function curlError() : string
    {
        if (curl_errno($this->ch) == CURLE_HTTP_RETURNED_ERROR) {
            return $this->httpError(curl_getinfo($this->ch, CURLINFO_RESPONSE_CODE));
        }

        return 'curl failed: ' . curl_error($this->ch);
    }

    /**
     *  Return the error message of an unexpected HTTP return code
     */
    private function httpError(int $code) : string
    {
        return match ($code) {
            404 => '404 file not found',
            403 => '403 access forbidden',
            default => 'HTTP return code is ' . $code
        };
    }
}
