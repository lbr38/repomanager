<?php

namespace Controllers\App;

class Session
{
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
            header('Location: /login');
            exit();
        }

        /**
         *  If session has reached 60min timeout then destroy the session and redirect to login page
         */
        if (isset($_SESSION['start_time']) && (time() - $_SESSION['start_time'] > SESSION_TIMEOUT)) {
            self::destroy();
            header('Location: /login');
            exit();
        }

        /**
         *  If the user has been deleted since the login then destroy the session and redirect to login page
         *  Checked for every role: the permissions of an administrator are not loaded from the database (see Permissions::load())
         */
        if (!self::userExists()) {
            self::destroy();
            header('Location: /login');
            exit();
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
     *  Generate a new session Id and delete the old session, to be called when the user logs in
     *  Prevents session fixation: an Id known before authentication can not be used once the user is authenticated
     */
    public static function regenerate(): void
    {
        self::start();

        session_regenerate_id(true);

        // New secrets for the authenticated session
        $_SESSION['token'] = bin2hex(random_bytes(32));
        $_SESSION['csp_nonce'] = base64_encode(random_bytes(18));

        session_write_close();
    }

    /**
     *  Return true if the user of the session still exists in database, a deleted user loses its sessions
     */
    public static function userExists(): bool
    {
        return (!empty($_SESSION['id']) and (new \Controllers\User\User())->existsId((int) $_SESSION['id']));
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
