<?php
// 认证相关函数

// 检查是否已登录
function isLoggedIn() {
    return isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
}

// 检查是否需要首次设置
function needsInitialSetup() {
    try {
        require_once 'database.php';
        $db = new Database();
        
        // 检查是否有任何用户存在
        $users = $db->getAllUsers();
        return empty($users);
    } catch (Exception $e) {
        debug_log('Auth: Error checking initial setup', ['error' => $e->getMessage()]);
        return true; // 如果数据库出错，假设需要初始设置
    }
}

// 创建初始管理员账户
function createInitialAdmin($username, $password) {
    debug_log('Auth: Creating initial admin', ['username' => $username]);
    
    if (empty($username) || empty($password)) {
        return ['success' => false, 'message' => '用户名和密码不能为空'];
    }
    
    if (strlen($username) < 3) {
        return ['success' => false, 'message' => '用户名至少需要3个字符'];
    }
    
    if (strlen($password) < 6) {
        return ['success' => false, 'message' => '密码至少需要6个字符'];
    }
    
    try {
        require_once 'database.php';
        $db = new Database();
        
        // 确保这是首次设置
        if (!needsInitialSetup()) {
            return ['success' => false, 'message' => '系统已经初始化，无法重复设置'];
        }
        
        // 创建管理员账户
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $result = $db->updateUser($username, $hashed_password);
        
        if ($result) {
            $user = $db->getUserByUsername($username);
            $db->logOperation($user['id'], '系统初始化', 'user', $user['id'], '创建初始管理员账户');
            
            debug_log('Auth: Initial admin created successfully', ['username' => $username]);
            return ['success' => true, 'message' => '管理员账户创建成功'];
        } else {
            return ['success' => false, 'message' => '创建账户失败'];
        }
        
    } catch (Exception $e) {
        debug_log('Auth: Error creating initial admin', ['error' => $e->getMessage()]);
        return ['success' => false, 'message' => '系统错误: ' . $e->getMessage()];
    }
}

// 登录验证
function login($username, $password) {
    debug_log('Auth: Login attempt', ['username' => $username]);
    
    if (empty($username) || empty($password)) {
        debug_log('Auth: Login failed - empty credentials');
        return false;
    }
    
    try {
        require_once 'database.php';
        $db = new Database();
        
        // 验证用户密码
        $user = $db->verifyUserPassword($username, $password);
        if ($user) {
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_username'] = $username;
            $_SESSION['admin_user_id'] = $user['id'];
            $_SESSION['login_time'] = time();
            
            // 记录登录日志
            $db->logOperation($user['id'], '用户登录', 'user', $user['id'], '成功登录系统');
            
            debug_log('Auth: Login successful', ['username' => $username, 'user_id' => $user['id']]);
            return true;
        }
        
    } catch (Exception $e) {
        debug_log('Auth: Login error', ['error' => $e->getMessage()]);
    }
    
    debug_log('Auth: Login failed - invalid credentials', ['username' => $username]);
    return false;
}

// 退出登录
function logout() {
    session_unset();
    session_destroy();
    session_start();
}

// 检查会话是否过期
function checkSessionTimeout() {
    if (isLoggedIn() && isset($_SESSION['login_time'])) {
        if (time() - $_SESSION['login_time'] > SESSION_TIMEOUT) {
            logout();
            return false;
        }
        // 更新最后活动时间
        $_SESSION['login_time'] = time();
    }
    return true;
}

// 要求登录
function requireLogin() {
    if (!checkSessionTimeout() || !isLoggedIn()) {
        header('Location: /admin/login.php');
        exit;
    }
}

// 生成安全的密码哈希
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

// 验证密码
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

// 获取当前登录用户名
function getCurrentUser() {
    return $_SESSION['admin_username'] ?? null;
}

// 获取当前登录用户ID
function getCurrentUserId() {
    return $_SESSION['admin_user_id'] ?? null;
}

// 获取当前用户完整信息
function getCurrentUserInfo() {
    if (!isLoggedIn()) {
        return null;
    }
    
    try {
        require_once 'database.php';
        $db = new Database();
        return $db->getUserByUsername(getCurrentUser());
    } catch (Exception $e) {
        debug_log('Auth: Failed to get current user info', ['error' => $e->getMessage()]);
        return null;
    }
}
?>