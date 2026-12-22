<?php

namespace Controllers\App;

class Session
{
    /**
     *  Maximum lifetime of a session since the login, in seconds, even if it is active: the inactivity timeout may never be reached, as some
     *  pages send requests by themselves (e.g. charts), and the role of a SSO account is only updated when the user logs in again
     */
    private const MAX_LIFETIME = 43200; // 12 hours

    /**
     *  Start the session (if not already active) with secure options
     */
    public static function start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start([
                'cookie_secure'   => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on'),
                'cookie_httponly' => true,
                'cookie_samesite' => 'Lax',
                // Reject uninitialized session Ids (prevents session fixation with an Id chosen by an attacker)
                'use_strict_mode' => true,
            ]);
        }

        /**
         *  Secrets of the session, generated once:
         *  - anti-CSRF token, sent with the login and logout forms (the other forms are sent in ajax, with a header that another site can not add)
         *  - nonce of the Content-Security-Policy, allowing the inline scripts of the web interface (see Csp)
         */
        if (empty($_SESSION['token'])) {
            $_SESSION['token'] = bin2hex(random_bytes(32));
        }

        if (empty($_SESSION['csp_nonce'])) {
            $_SESSION['csp_nonce'] = base64_encode(random_bytes(18));
        }
    }

    /**
     *  Start and check actual session
     */
    public static function load()
    {
        /**
         *  Start session
         */
        self::start();

        /**
         *  If username and role session variables are empty then redirect to login page
         *  The session is kept: it is the session of a visitor that is not logged in, it contains the token of the login form
         */
        if (empty($_SESSION['username']) or empty($_SESSION['role'])) {
            session_write_close();
            self::redirectToLogin();
        }

        /**
         *  If the session is no longer valid then destroy the session and redirect to login page
         */
        if (!self::check()) {
            self::destroy();
            self::redirectToLogin();
        }

        /**
         *  Define the new session start time (or renew the current session)
         */
        $_SESSION['start_time'] = time();

        /**
         *  Release the session file lock immediately
         *  Otherwise PHP keeps an exclusive lock on the session file for the whole request duration, which serializes all the concurrent
         *  requests of the same user (e.g. slow ajax calls would block every other action of the interface)
         *  Any code that needs to persist new session variables must use Session::set()
         */
        session_write_close();
    }

    /**
     *  Redirect to login page and exit
     *  An ajax request gets an error instead, as it can not display the login page: the web interface then reloads the current page (see general.js)
     */
    private static function redirectToLogin(): never
    {
        if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest') {
            // Leave the session cookie of the browser unchanged: it may already contain a new valid Id, if it has just been renewed (see regenerate())
            header_remove('Set-Cookie');
            header('Content-Type: application/json');
            http_response_code(401);

            echo json_encode(['response_code' => 401, 'message' => 'Your session has expired, please log in again']);

            exit();
        }

        header('Location: /login');

        exit();
    }

    /**
     *  Update session variables
     *  The session is closed right after being loaded, so it must be reopened to persist any change
     */
    public static function set(array $variables) : void
    {
        self::start();

        foreach ($variables as $name => $value) {
            $_SESSION[$name] = $value;
        }

        session_write_close();
    }

    /**
     *  Generate a new session Id and delete the old session, to be called when the user logs in or changes its password
     *  Prevents session fixation: an Id known before authentication can not be used once the user is authenticated
     *  The secrets must be kept if the user stays on the current page, as this page uses them
     */
    public static function regenerate(bool $renewSecrets = true): void
    {
        self::start();

        session_regenerate_id(true);

        // New secrets for the authenticated session
        if ($renewSecrets) {
            $_SESSION['token'] = bin2hex(random_bytes(32));
            $_SESSION['csp_nonce'] = base64_encode(random_bytes(18));
        }

        session_write_close();
    }

    /**
     *  Return true if the session is the one of a logged in user and is still valid. It is no longer valid if:
     *  - it has reached the inactivity timeout or the maximum lifetime
     *  - the user has been deleted or its password has changed since the login
     *  The role of the session is also updated, as it may have changed since the login: the permissions are based on it (see Permissions::load())
     */
    public static function check(): bool
    {
        if (empty($_SESSION['id']) or empty($_SESSION['username']) or empty($_SESSION['role'])) {
            return false;
        }

        $timeout = (int) SESSION_TIMEOUT;

        if (time() - ($_SESSION['start_time'] ?? 0) > $timeout) {
            return false;
        }

        // The maximum lifetime is never shorter than the inactivity timeout, which can be set to more than 12 hours
        if (time() - ($_SESSION['login_time'] ?? 0) > max(self::MAX_LIFETIME, $timeout)) {
            return false;
        }

        $user = (new \Controllers\User\User())->getCredentials((int) $_SESSION['id']);

        if ($user === null or !hash_equals($user['fingerprint'], $_SESSION['fingerprint'] ?? '')) {
            return false;
        }

        $_SESSION['role'] = $user['role'];

        return true;
    }

    /**
     *  Return the anti-CSRF token of the session
     */
    public static function token(): string
    {
        return $_SESSION['token'] ?? '';
    }

    /**
     *  Return true if the specified value is the anti-CSRF token of the session
     */
    public static function validToken(mixed $token): bool
    {
        return (is_string($token) and !empty($_SESSION['token']) and hash_equals($_SESSION['token'], $token));
    }

    /**
     *  Destroy the session (logout)
     */
    public static function destroy(): void
    {
        self::start();

        // Empty the session array
        $_SESSION = [];

        // Delete the session cookie
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }

        // Destroy the session
        session_destroy();
    }
}
