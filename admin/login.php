<?php
try {
    require_once '../includes/config.php';
    debug_log('Login page: Config loaded');
    
    require_once '../includes/functions.php';
    debug_log('Login page: Functions loaded');
    
    require_once '../includes/auth.php';
    debug_log('Login page: Auth loaded');
    
    require_once '../includes/database.php';
    $db = new Database();
    $admin_background_image = $db->getSetting('admin_background_image', '');

    // 检查是否需要初始设置
    if (needsInitialSetup()) {
        debug_log('Login page: System needs initial setup, redirecting');
        header('Location: setup.php');
        exit;
    }

    // 如果已经登录，重定向到管理首页
    if (isLoggedIn()) {
        debug_log('Login page: User already logged in, redirecting');
        header('Location: index.php');
        exit;
    }

    $error = '';
    $debug_info = [];

    // 处理登录请求
    if ($_POST) {
        debug_log('Login page: Processing POST request', $_POST);
        
        $username = isset($_POST['username']) ? cleanInput($_POST['username']) : '';
        $password = $_POST['password'] ?? '';
        
        $debug_info[] = '接收到登录请求';
        $debug_info[] = '用户名: ' . $username;
        $debug_info[] = '密码长度: ' . strlen($password);
        
        if (empty($username) || empty($password)) {
            $error = '请输入用户名和密码';
            $debug_info[] = '错误: 用户名或密码为空';
        } else {
            debug_log('Login page: Attempting login', ['username' => $username]);
            
            if (login($username, $password)) {
                debug_log('Login page: Login successful, redirecting');
                $debug_info[] = '登录成功，正在跳转...';
                header('Location: index.php');
                exit;
            } else {
                $error = '用户名或密码错误';
                $debug_info[] = '错误: 用户名或密码不正确';
                debug_log('Login page: Login failed', ['provided_username' => $username]);
            }
        }
    }
    
    debug_log('Login page: Displaying login form');
    
} catch (Exception $e) {
    debug_log('Login page: Exception occurred', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
    if (DEBUG_MODE) {
        $error = '系统错误: ' . $e->getMessage();
    } else {
        $error = '系统错误，请稍后重试';
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理员登录 - <?php echo getSiteName(); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            <?php if (!empty($admin_background_image)): ?>
            background: url('<?php echo htmlspecialchars($admin_background_image); ?>') center center / cover no-repeat fixed;
            <?php else: ?>
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            <?php endif; ?>
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        <?php if (!empty($admin_background_image)): ?>
        /* 背景图片时添加半透明遮罩 */
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: -1;
        }
        <?php endif; ?>
        
        .login-container {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            width: 100%;
            max-width: 400px;
            animation: slideUp 0.6s ease-out;
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .logo {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .logo-icon {
            width: 80px;
            height: 80px;
            margin: 0 auto 20px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .logo-icon svg {
            width: 40px;
            height: 40px;
            fill: white;
        }
        
        h1 {
            color: #333;
            font-size: 28px;
            text-align: center;
            margin-bottom: 10px;
        }
        
        .subtitle {
            text-align: center;
            color: #666;
            margin-bottom: 30px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
        }
        
        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e1e5e9;
            border-radius: 10px;
            font-size: 16px;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }
        
        input[type="text"]:focus,
        input[type="password"]:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .btn:active {
            transform: translateY(0);
        }
        
        .error {
            background: #f8d7da;
            color: #721c24;
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #f5c6cb;
        }
        
        .footer {
            text-align: center;
            margin-top: 30px;
            color: #666;
            font-size: 14px;
        }
        
        .security-info {
            background: #e3f2fd;
            border: 1px solid #bbdefb;
            border-radius: 8px;
            padding: 12px;
            margin-top: 20px;
            font-size: 14px;
            color: #1565c0;
        }
        
        .debug-info {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 20px;
            font-size: 13px;
            color: #856404;
        }
        
        .debug-info h4 {
            margin-bottom: 8px;
            color: #856404;
        }
        
        .debug-info ul {
            margin: 0;
            padding-left: 20px;
        }
        
        .debug-info li {
            margin-bottom: 4px;
        }
        
        @media (max-width: 480px) {
            .login-container {
                margin: 20px;
                padding: 30px 20px;
            }
            
            h1 {
                font-size: 24px;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="logo">
            <div class="logo-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M12,1L3,5V11C3,16.55 6.84,21.74 12,23C17.16,21.74 21,16.55 21,11V5L12,1M12,7C13.4,7 14.8,8.6 14.8,10V11.5C15.4,11.5 16,12.4 16,13V16C16,17.4 15.4,18 14.8,18H9.2C8.6,18 8,17.4 8,16V13C8,12.4 8.6,11.5 9.2,11.5V10C9.2,8.6 10.6,7 12,7M12,8.2C11.2,8.2 10.5,8.7 10.5,10V11.5H13.5V10C13.5,8.7 12.8,8.2 12,8.2Z" />
                </svg>
            </div>
            <h1>管理员登录</h1>
            <p class="subtitle"><?php echo getSiteName(); ?></p>
        </div>
        
        <?php if ($error): ?>
        <div class="error">
            <?php echo htmlspecialchars($error); ?>
        </div>
        <?php endif; ?>
        
        <?php if (DEBUG_MODE && !empty($debug_info)): ?>
        <div class="debug-info">
            <h4>调试信息:</h4>
            <ul>
                <?php foreach ($debug_info as $info): ?>
                <li><?php echo htmlspecialchars($info); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
        
        <form method="POST" action="">
            <div class="form-group">
                <label for="username">用户名</label>
                <input type="text" id="username" name="username" required 
                       value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"
                       autocomplete="username">
            </div>
            
            <div class="form-group">
                <label for="password">密码</label>
                <input type="password" id="password" name="password" required
                       autocomplete="current-password">
            </div>
            
            <button type="submit" class="btn">登录</button>
        </form>
        
        <div class="footer">
            <p>&copy; <?php echo date('Y'); ?> <?php echo getSiteName(); ?></p>
            <?php if (DEBUG_MODE): ?>
            <p><a href="system-check.php" style="color: #667eea;">系统状态检查</a></p>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        // 自动聚焦到用户名输入框
        document.addEventListener('DOMContentLoaded', function() {
            const usernameInput = document.getElementById('username');
            if (usernameInput && !usernameInput.value) {
                usernameInput.focus();
            } else {
                document.getElementById('password').focus();
            }
        });
        
        // 回车键提交表单
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                const form = document.querySelector('form');
                if (form) {
                    form.submit();
                }
            }
        });
    </script>
</body>
</html>