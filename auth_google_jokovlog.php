<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  System.auth_google_jokovlog
 * @author      Jokovlog | Joko Supriyanto | Universitas Siber Muhamadiyah
 * @copyright   Copyright (C) 2025 Jokovlog. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

// =================================================================
// JOOMLA & PHP BACKWARD COMPATIBILITY LAYER
// =================================================================
if (!class_exists('Joomla\CMS\Factory')) {
    class_alias('JFactory', 'Joomla\CMS\Factory');
    class_alias('JUri', 'Joomla\CMS\Uri\Uri');
    class_alias('JRoute', 'Joomla\CMS\Router\Route');
    class_alias('JUser', 'Joomla\CMS\User\User');
    class_alias('JUserHelper', 'Joomla\CMS\User\UserHelper');
    class_alias('JPlugin', 'Joomla\CMS\Plugin\CMSPlugin');
}
if (version_compare(JVERSION, '4.0', '<')) {
    // For Joomla 3, Event class is different
    class_alias('JEvent', 'Joomla\Event\Event');
}
// =================================================================

use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Router\Route;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserHelper;
use Joomla\Event\Event;
use Joomla\CMS\Uri\Uri;

/**
 * Class PlgSystemAuth_google_jokovlog
 */
class PlgSystemAuth_google_jokovlog extends CMSPlugin
{
    /**
     * @return string
     */
    private function getLoginButtonHtml()
    {
        $clientId = $this->params->get('google_client_id');
        if (empty($clientId)) {
            return '';
        }

        $app = Factory::getApplication();
        $state = 'site';

        if ($app->isAdmin()) {
            $redirectUri = rtrim(Uri::root(), '/') . '/administrator/index.php?option=com_ajax&plugin=auth_google_jokovlog&group=system&format=json';
            $state = 'admin';
        } else {
            $redirectUri = rtrim(Uri::root(), '/') . '/index.php?option=com_ajax&plugin=auth_google_jokovlog&group=system&format=json';
        }

        $googleAuthUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'response_type' => 'code',
            'client_id'     => $clientId,
            'redirect_uri'  => $redirectUri,
            'scope'         => 'openid email profile',
            'access_type'   => 'online',
            'prompt'        => 'select_account',
            'state'         => $state,
        ]);
        $html = '<div class="google-login-button" style="text-align:center; margin: 1rem 0; padding: 1rem 0; border-top: 1px solid #eee;">';
        $html .= '<a href="' . htmlspecialchars($googleAuthUrl, ENT_QUOTES, 'UTF-8') . '" style="display:block; margin: 0 auto; width: 220px; height: 46px; background-image: url(\'https://developers.google.com/identity/images/btn_google_signin_dark_normal_web.png\'); background-size: contain; background-repeat: no-repeat; background-position: center;"></a>';
        $html .= '</div>';
        return $html;
    }

    public function onBeforeCompileHead()
    {
        $app = Factory::getApplication();
        $googleButtonHtml = $this->getLoginButtonHtml();

        if (!empty($googleButtonHtml)) {
            $moduleTarget    = $this->params->get('module_target', '.mod-login__options');
            $componentTarget = $this->params->get('component_target', '.com-users-login__reset');
            $adminTarget     = $this->params->get('admin_target', '.mt-4');
            $escapedHtml = json_encode($googleButtonHtml);

            $script = "
                document.addEventListener('DOMContentLoaded', function() {
                    var buttonHtml = " . $escapedHtml . ";
                    var moduleTarget = document.querySelector('" . $moduleTarget . "');
                    if (moduleTarget) {
                        moduleTarget.insertAdjacentHTML('beforebegin', buttonHtml);
                    }
                    var componentTarget = document.querySelector('" . $componentTarget . "');
                    if (componentTarget) {
                        componentTarget.insertAdjacentHTML('beforebegin', buttonHtml);
                    }
                    var adminTarget = document.querySelector('" . $adminTarget . "');
                    if (adminTarget) {
                        adminTarget.insertAdjacentHTML('beforebegin', buttonHtml);
                    }
                });
            ";
            
            $app->getDocument()->addScriptDeclaration($script);
        }
    }
    
    public function onContentPrepare($context, &$row, &$params, $page = 0)
    {
        if (!isset($row->text) || strpos($row->text, '{google_login}') === false) {
            return;
        }
        $row->text = str_replace('{google_login}', $this->getLoginButtonHtml(), $row->text);
    }
    
    /**
     * @param string $title
     * @param string $message
     * @return void
     */
    private function displayErrorPage($title, $message)
    {
        ob_clean();
        include __DIR__ . '/tmpl/error.php';
        Factory::getApplication()->close();
    }
    
    public function onAjaxAuth_google_jokovlog()
    {
        $app = Factory::getApplication();
        $input = $app->input;
        $code = $input->get('code', '', 'string');
        $state = $input->get('state', 'site', 'string');

        $isAdministratorContext = ($state === 'admin');
        $redirectUri = rtrim(Uri::root(), '/') . ($isAdministratorContext ? '/administrator' : '') . '/index.php?option=com_ajax&plugin=auth_google_jokovlog&group=system&format=json';

        if (empty($code)) {
            $this->displayErrorPage('Authentication Failed', 'Google did not provide an authorization code. Please try again.');
            return;
        }

        $clientId = $this->params->get('google_client_id');
        $clientSecret = $this->params->get('google_client_secret');
        
        $tokenUrl = 'https://oauth2.googleapis.com/token';
        $tokenParams = ['code' => $code, 'client_id' => $clientId, 'client_secret' => $clientSecret, 'redirect_uri' => $redirectUri, 'grant_type' => 'authorization_code'];
        
        $ch = curl_init();
        curl_setopt_array($ch, [CURLOPT_URL => $tokenUrl, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($tokenParams), CURLOPT_RETURNTRANSFER => true, CURLOPT_FAILONERROR => true, CURLOPT_SSL_VERIFYPEER => true]);
        $tokenResponse = curl_exec($ch);
        
        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            $this->displayErrorPage('Communication Error', 'Failed to connect to Google server for verification. Details: ' . $error);
            return;
        }
        curl_close($ch);
        
        $tokenData = json_decode($tokenResponse, true);
        if (empty($tokenData['access_token'])) {
            $this->displayErrorPage('Invalid Token', 'Failed to get access token from Google. The response from the server is invalid.');
            return;
        }
        
        $userInfoUrl = 'https://www.googleapis.com/oauth2/v3/userinfo';
        $ch = curl_init();
        curl_setopt_array($ch, [CURLOPT_URL => $userInfoUrl, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tokenData['access_token']]]);
        $userInfoResponse = curl_exec($ch);
        curl_close($ch);

        $userInfo = json_decode($userInfoResponse, true);
        
        if (empty($userInfo['email'])) {
            $this->displayErrorPage('User Information Failed to Load', 'Unable to retrieve your profile information from Google.');
            return;
        }
        
        $allowedList = trim($this->params->get('allowed_google_accounts', ''));
        if (!empty($allowedList)) {
            $userEmail = $userInfo['email'];
            $allowedEntries = array_map('trim', explode(',', $allowedList));
            $isAllowed = false;

            foreach ($allowedEntries as $entry) {
                if (strpos($entry, '@') === 0) {
                    if (substr($userEmail, -strlen($entry)) === $entry) {
                        $isAllowed = true;
                        break;
                    }
                } elseif (strtolower($userEmail) === strtolower($entry)) {
                    $isAllowed = true;
                    break;
                }
            }

            if (!$isAllowed) {
                $this->displayErrorPage('Login Denied', 'Your Google account is not authorized to access this site.');
                return;
            }
        }
        
        $user = $this->getUserByEmailFromDb($userInfo['email']);
        if (!$user) {
            if (!$this->params->get('allow_user_creation', 0)) {
                $this->displayErrorPage('Login Failed', 'This Google account is not registered on our site. New user registration via Google is currently disabled.');
                return;
            }
            $user = $this->createUser($userInfo);
        }
        
        if (!$user || !$user->id) {
             $this->displayErrorPage('Account Error', 'Failed to log in or create a new account for you. Please contact the administrator.');
            return;
        }
        
        $this->loginUser($user, $isAdministratorContext);
    }
    
    /**
     * @param string $email
     * @return User|null
     */
    private function getUserByEmailFromDb($email)
    {
        $db = Factory::getDbo();
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__users'))
            ->where($db->quoteName('email') . ' = ' . $db->quote($email));
        $db->setQuery($query);
        try {
            $userId = $db->loadResult();
        } catch (\Exception $e) {
            return null;
        }
        if ($userId) {
            return User::getInstance((int) $userId);
        }
        return null;
    }

    /**
     * @param array $userInfo
     * @return User|null
     */
    private function createUser($userInfo)
    {
        $user = new User();
        $username = $userInfo['email'];
        if (UserHelper::getUserId($username)) {
            $username = UserHelper::generateRandomPassword(8) . '_' . $username; // Make username unique if email exists
        }

        $defaultGroupId = 2; // Registered

        $userData = [
            'name'      => $userInfo['name'],
            'username'  => $username,
            'email'     => $userInfo['email'],
            'password'  => UserHelper::hashPassword(UserHelper::genRandomPassword(16)),
            'groups'    => [$defaultGroupId],
            'block'     => 0,
            'sendEmail' => 0
        ];

        if (!$user->bind($userData) || !$user->save()) {
           return null;
        }
        return $user;
    }
    
    /**
     * @param User $user
     * @param bool $isAdministratorContext
     * @return void
     */
    private function loginUser($user, $isAdministratorContext)
    {
        if ($user->block) {
            $this->displayErrorPage('Login Denied', 'Your account has been blocked. Please contact the administrator.');
            return;
        }
        if ($user->activation) {
             $this->displayErrorPage('Login Rejected', 'Your account has not been activated. Please check your email.');
            return;
        }
        
        if ($isAdministratorContext && !$user->authorise('core.login.admin')) {
            $this->displayErrorPage('Login Denied', 'You do not have permission to access the administrator area.');
            return;
        }
        
        $app = Factory::getApplication();
        
        // Simulate login to get user state loaded
        $app->login(
            ['username' => $user->username],
            ['silent' => true]
        );
        $app->checkSession();

        // Prepare event data
        $options = [
            'clientid' => $isAdministratorContext ? 1 : 0,
            'silent' => true,
            'remember' => false
        ];
        
        if (version_compare(JVERSION, '4.0', '<')) {
            // Joomla 3 expects an array representation of the user.
            $response = ['username' => $user->username];
            
            // =================================================================
            // FIX: Use the application object to trigger the event for J3
            // =================================================================
            $app->triggerEvent('onUserLogin', [$response, $options]);
            // =================================================================

        } else {
            // Joomla 4 and 5 use an Event object and expect the User object.
            $eventData = ['user' => $user, 'options' => $options];
            $this->getDispatcher()->dispatch('onUserLogin', new Event('onUserLogin', $eventData));
        }

        // Finalize session
        $session = Factory::getSession();
        $session->set('user', $user);
        
        if (method_exists($user, 'setLastVisit')) {
            $user->setLastVisit();
            $user->save(true);
        }
        
        $returnUrl = $isAdministratorContext ? 'index.php?option=com_cpanel' : 'index.php?option=com_users&view=profile';
        $app->redirect(Route::_($returnUrl, false));
    }
}