<?php

namespace Kanboard\Plugin\Registration\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Notification\MailNotification;

/**
 * Register Controller
 *
 * @package  controller
 * @author   Frederic Guillot
 */
class Register extends BaseController
{
    /**
     * Lifetime of an activation link, in seconds (48 hours)
     *
     * @var integer
     */
    const TOKEN_LIFETIME = 172800;

    /**
     * Display the form to choose a password from the activation link
     *
     * Opening the link changes nothing: mail scanners fetch links, and only
     * the person who controls the mailbox may choose the password.
     *
     * @access public
     * @param array $errors
     */
    public function activate(array $errors = array())
    {
        $token = $this->request->getStringParam('token');
        $user_id = $this->request->getIntegerParam('user_id');

        if (! $this->hasValidToken($user_id, $token)) {
            return $this->refuseActivation();
        }

        $user = $this->userModel->getById($user_id);

        return $this->response->html($this->helper->layout->app('Registration:register/activate', array(
            'user' => $user,
            'user_id' => $user_id,
            'token' => $token,
            'errors' => $errors,
            'values' => array(), // Never write the submitted passwords back into the page
            'title' => t('Activate your account'),
            'no_layout' => true,
        )));
    }

    /**
     * Set the password and activate the account
     *
     * @access public
     */
    public function confirm()
    {
        $token = $this->request->getStringParam('token');
        $user_id = $this->request->getIntegerParam('user_id');

        if (! $this->hasValidToken($user_id, $token)) {
            return $this->refuseActivation();
        }

        // getValues() returns nothing when the CSRF token is invalid, so the validation fails.
        $values = $this->request->getValues();
        list($valid, $errors) = $this->registrationValidator->validateActivation($values);

        if (! $valid) {
            return $this->activate($errors);
        }

        if (! $this->userModel->update(array('id' => $user_id, 'password' => $values['password'], 'is_active' => 1))) {
            return $this->activate(array('password' => array(t('Unable to activate your account'))));
        }

        $this->userMetadataModel->remove($user_id, 'registration_token');
        $this->userMetadataModel->remove($user_id, 'registration_token_expiration');
        $this->userMetadataModel->remove($user_id, 'registration_ip');

        $this->flash->success(t('Your account is activated, you can now sign in.'));
        return $this->response->redirect($this->helper->url->to('AuthController', 'login'));
    }

    /**
     * Display the form to create a new user
     *
     * @access public
     * @param array $values
     * @param array $errors
     */
    public function create(array $values = array(), array $errors = array())
    {
        $this->response->html($this->helper->layout->app('Registration:register/create', array(
            'timezones' => $this->timezoneModel->getTimezones(true),
            'languages' => $this->languageModel->getLanguages(true),
            'errors' => $errors,
            'values' => $values,
            'title' => t('Sign up'),
            'no_layout' => true,
        )));
    }

    /**
     * Validate and save a new user
     *
     * @access public
     */
    public function save()
    {
        $input = $this->request->getValues();
        $values = array();

        // Copy only the fields of the sign-up form: the rest of the users table (role, api_access_token, password...) must not be set here.
        foreach (array('username', 'name', 'email', 'timezone', 'language', 'notifications_enabled') as $field) {
            if (array_key_exists($field, $input)) {
                $values[$field] = $input[$field];
            }
        }

        list($valid, $errors) = $this->registrationValidator->validateCreation($values);
        $ip = $this->request->getIpAddress();

        if ($valid && $this->registrationModel->countRecentRegistrations($ip) >= REGISTRATION_MAX_SIGNUPS_PER_IP) {
            $valid = false;
            $this->flash->failure(t('Too many sign-ups from your network, try again later.'));
        }

        if ($valid && $this->registrationModel->hasPendingRegistration($values['email'])) {
            $valid = false;
            $errors = array('email' => array(t('A sign-up with this email address is waiting for activation: use the link in that email, or try again after it expires.')));
        }

        if ($valid) {
            $values['is_active'] = 0;
            $user_id = $this->userModel->create($values);

            if ($user_id !== false) {
                $this->postCreation($values, $user_id, $ip);
                $this->flash->success(t('Check your email to activate your account.'));
                return $this->response->redirect($this->helper->url->to('AuthController', 'login'));
            } else {
                $errors = array('username' => array(t('Unable to create your account')));
            }
        }

        return $this->create($values, $errors);
    }

    /**
     * Create token and send email
     *
     * @access private
     * @param  array   $values
     * @param  integer $user_id
     * @param  string  $ip
     */
    private function postCreation(array $values, $user_id, $ip)
    {
        $token = $this->token->getToken();

        // Saved together so they share the same changed_on timestamp, used by the sign-up limits.
        $this->userMetadataModel->save($user_id, array(
            'registration_token' => $token,
            'registration_token_expiration' => time() + self::TOKEN_LIFETIME,
            'registration_ip' => $ip,
        ));

        if (! empty($values['notifications_enabled'])) {
            $this->userNotificationTypeModel->saveSelectedTypes($user_id, array(MailNotification::TYPE));
        }

        $values['id'] = $user_id;

        $this->emailClient->send(
            $values['email'],
            ! empty($values['name']) ? $values['name'] : $values['username'],
            e('Email verification'),
            $this->template->render('Registration:email/verification', array('user' => $values, 'token' => $token))
        );
    }

    /**
     * Check the activation token of a pending registration
     *
     * @access private
     * @param  integer $user_id
     * @param  mixed   $token
     * @return bool
     */
    private function hasValidToken($user_id, $token)
    {
        $expected = (string) $this->userMetadataModel->get($user_id, 'registration_token');
        $expiration = $this->userMetadataModel->get($user_id, 'registration_token_expiration');

        // An empty stored token means there is no pending registration for this user.
        if ($expected === '' || ! is_string($token) || ! hash_equals($expected, $token)) {
            return false;
        }

        // A missing expiration (registration made before links expired) counts as expired.
        return ctype_digit((string) $expiration) && (int) $expiration > time();
    }

    /**
     * Send the visitor back to the login page
     *
     * @access private
     */
    private function refuseActivation()
    {
        $this->flash->failure(t('This activation link is invalid or has expired.'));
        return $this->response->redirect($this->helper->url->to('AuthController', 'login'));
    }
}
