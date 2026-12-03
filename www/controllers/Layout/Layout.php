<?php

namespace Controllers\Layout;

use Controllers\App\Session;

class Layout
{
    public function render(string $tab)
    {
        if ($tab == 'login') {
            $this->login();
        }

        if ($tab == 'logout') {
            $this->logout();
        }

        $class = '\Controllers\Layout\Tab' . '\\' . ucfirst($tab);

        /**
         *  Check that the tab exists before loading its class
         *  The autoloader throws an exception when a class file does not exist, unknown tabs must display the 404 page
         */
        $tabExists = (preg_match('/^[a-z0-9-]+$/', $tab) and file_exists(ROOT . '/controllers/Layout/Tab/' . ucfirst($tab) . '.php'));

        if ($tabExists and class_exists($class)) {
            ob_start();

            $class::render();

            $content = ob_get_clean();

            include_once(ROOT . '/views/layout.html.php');
        } else {
            $this->notFound();
        }
    }

    /**
     *  Render login page
     */
    private function login()
    {
        // Start the session: the login forms are sent with the anti-CSRF token of the session
        Session::start();
        session_write_close();

        include_once(ROOT . '/views/login-layout.html.php');

        exit();
    }

    /**
     *  Logout
     *  Destroy current session and redirect to login page
     */
    private function logout()
    {
        Session::start();
        session_write_close();

        /**
         *  Logout is only done from the logout form: POST request with the anti-CSRF token of the session
         *  Prevents another site from logging the user out (e.g. with a link or an image pointing to /logout)
         */
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' or !Session::validToken($_POST['token'] ?? null)) {
            header('Location: /');
            exit();
        }

        Session::destroy();

        // Redirect to login
        header('Location: /login');

        exit();
    }

    /**
     *  Render Not found page
     */
    private function notFound()
    {
        http_response_code(404);

        include_once(ROOT . '/public/custom_errors/custom_404.html');
    }
}
