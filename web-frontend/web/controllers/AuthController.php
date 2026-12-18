<?php

require_once 'BaseController.php';
require_once dirname(__DIR__) . '/models/Auth.php';
require_once dirname(__DIR__) . '/models/UserModel.php';

class AuthController extends BaseController {
    private $auth;
    
    public function __construct() {
        parent::__construct();
        $this->auth = new Auth();
    }
    
    public function requireAuth() {
        return $this->auth->requireLogin();
    }
    
    /**
     * Require user to have a specific role
     * 
     * @param string $role The required role
     * @return bool True if user has the required role
     */
    public function requireRole($role) {
        return $this->auth->requireRole($role);
    }
    
    public function getCurrentUser() {
        return $this->auth->getCurrentUser();
    }
    
    public function login($username, $password) {
        return $this->auth->login($username, $password);
    }
    
    public function logout() {
        return $this->auth->logout();
    }
    
    public function changePassword($currentPassword, $newPassword) {
        return $this->auth->changePassword($currentPassword, $newPassword);
    }
}