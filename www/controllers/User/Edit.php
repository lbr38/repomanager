<?php
namespace Controllers\User;

use Exception;
use Controllers\App\Session;
use Controllers\History\Save as History;
use Controllers\History\Details;
use Controllers\Utils\Validate;

class Edit extends User
{
    public function __construct()
    {
        parent::__construct();
        $this->model = new \Models\User\Edit();
    }

    /**
     *  Edit user personal informations
     */
    public function edit(int $id, string $type, string $firstName = '', string $lastName = '', string $email = '') : void
    {
        $firstName = Validate::string($firstName);
        $lastName  = Validate::string($lastName);
        $email     = Validate::string($email);

        /**
         *  Check that user type is valid
         */
        if (!in_array($type, $this->validTypes)) {
            throw new Exception('Invalid user type');
        }

        /**
         *  Check that email is a valid email address
         */
        if (!empty($email)) {
            if (Validate::email($email) === false) {
                throw new Exception('Invalid email address format');
            }
        }

        /**
         *  Check that user exists
         */
        if (!$this->existsId($id)) {
            throw new Exception('User does not exist');
        }

        // Current informations, for history
        $before = $this->get($id);

        /**
         *  Update informations in database
         */
        $this->model->edit($id, $firstName, $lastName, $email);

        // SSO accounts informations are updated by the identity provider at each login, only log the changes made by local users
        if ($type == 'local') {
            $changes = Details::diff(
                ['first_name' => $before['First_name'] ?? '', 'last_name' => $before['Last_name'] ?? '', 'email' => $before['Email'] ?? ''],
                ['first_name' => $firstName, 'last_name' => $lastName, 'email' => $email]
            );

            if (!empty($changes)) {
                History::set('Personal informations modification', category: 'user', changes: $changes);
            }
        }

        /**
         *  Update sessions variables with new values
         */
        Session::set([
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'email'      => $email
        ]);
    }

    /**
     *  Change user password
     */
    public function changePassword(int $id, string $type, string $actualPassword, string $newPassword, string $newPasswordRetype) : void
    {
        /**
         *  Check that user type is valid
         */
        if (!in_array($type, $this->validTypes)) {
            throw new Exception('Invalid user type');
        }

        /**
         *  SSO users cannot change their password
         */
        if ($type != 'local') {
            throw new Exception('You are not allowed to change your password (not a local account)');
        }

        /**
         *  Check that user exists
         */
        if ($this->existsId($id) === false) {
            throw new Exception('User does not exist');
        }

        /**
         *  Check that the actual password is valid
         */
        $this->checkUsernamePwd($id, $actualPassword);

        /**
         *  Now checking that actual password matches actual password in database
         */

        /**
         *  Get actual hashed password in database
         */
        $actualPasswordHashed = $this->getHashedPasswordFromDb($id);

        /**
         *  If result is empty then it is anormal
         */
        if (empty($actualPasswordHashed)) {
            throw new Exception('An error occurred while checking user password');
        }

        /**
         *  Check that new specified password and its retype are the same
         */
        if ($newPassword !== $newPasswordRetype) {
            throw new Exception('New password and password confirm are different');
        }

        /**
         *  Check that new specified password is different that the actual one in database
         */
        if (password_verify($newPassword, $actualPasswordHashed)) {
            throw new Exception('New password must be different then the actual one');
        }

        /**
         *  Hashing new password
         */
        $newPasswordHashed = password_hash($newPassword, PASSWORD_BCRYPT);

        /**
         *  Update in database
         *  The user stays logged in with the current session only: its other sessions are no longer valid, their fingerprint is the one of
         *  the old password (see Session::check())
         *  The session is opened (hence locked) before the update: the requests sent at the same time with the current session (e.g. charts)
         *  wait for the new fingerprint, otherwise they would log the user out
         */
        Session::start();
        $this->updatePassword($id, $newPasswordHashed);
        Session::set(['fingerprint' => $this->fingerprint($newPasswordHashed)]);

        History::set('Password modification', category: 'user');

        /**
         *  Change the Id of the current session, in case it has been stolen
         *  Done last, as the requests still sent with the old Id are refused
         */
        Session::regenerate(renewSecrets: false);
    }

    /**
     *  Reset specified user password
     */
    public function resetPassword(string $id) : string
    {
        if (!IS_ADMIN) {
            throw new Exception('You are not allowed to execute this action.');
        }

        if (!$this->existsId($id)) {
            throw new Exception('Specified user does not exist');
        }

        /**
         *  Get username
         */
        $username = $this->getUsernameById($id);

        /**
         *  Get role
         */
        $role = $this->getRoleById($id);

        if (empty($username)) {
            throw new Exception('Specified user does not exist');
        }

        /**
         *  Super-administrator password cannot be reset
         */
        if ($role == 1) {
            throw new Exception('You are not allowed to reset a super-administrator password');
        }

        /**
         *  If the current user is not a superadmin (he's only an admin), then he cannot reset password of another admin
         */
        if (!IS_SUPERADMIN) {
            if ($role == 2) {
                throw new Exception('You are not allowed to reset password of another administrator');
            }
        }

        /**
         *  Generating a new password
         */
        $password = $this->generateRandomPassword();

        /**
         *  Hashing password with salt
         */
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

        if ($hashedPassword === false) {
            throw new Exception('Error while creating a new password for user ' . $username);
        }

        /**
         *  Adding new hashed password in database
         *  The sessions of the user are no longer valid (see Session::check())
         */
        $this->updatePassword($id, $hashedPassword);

        History::set('Reseted password of user <span class="label-white">' . $username . '</span>', category: 'user');

        /**
         *  Return new password
         */
        return $password;
    }

    /**
     *  Update user role, its sessions use the new role from their next request (see Session::check())
     */
    public function updateRole(int $id, int $role) : void
    {
        $this->model->updateRole($id, $role);
    }
}
