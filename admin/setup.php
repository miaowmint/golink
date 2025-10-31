<?php
try {
    require_once '../includes/config.php';
    debug_log('Setup page: Config loaded');
    
    require_once '../includes/functions.php';
    debug_log('Setup page: Functions loaded');
    
    require_once '../includes/auth.php';
    debug_log('Setup page: Auth loaded');

    // 如果已经有用户存在，重定向到登录页面
    if (!needsInitialSetup()) {
        debug_log('Setup page: System already initialized, redirecting to login');
        header('Location: login.php');
        exit;
    }

    $error = '';
    $success = '';

    // 处理设置请求
    if ($_POST) {
        debug_log('Setup page: Processing POST request', $_POST);
        
        $username = isset($_POST['username']) ? cleanInput($_POST['username']) : '';
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        if (empty($username) || empty($password) || empty($confirm_password)) {
            $error = '请填写所有字段';
        } elseif ($password !== $confirm_password) {
            $error = '两次输入的密码不一致';
        } else {
            $result = createInitialAdmin($username, $password);
            
            if ($result['success']) {
                $success = $result['message'];
                debug_log('Setup page: Initial setup successful');
                // 3秒后自动跳转到登录页面
                header('refresh:3;url=login.php');
            } else {
                $error = $result['message'];
                debug_log('Setup page: Setup failed', ['error' => $error]);
            }
        }
    }
    
    debug_log('Setup page: Displaying setup form');
    
} catch (Exception $e) {
    debug_log('Setup page: Exception occurred', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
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
    <title>系统初始化 - <?php echo getSiteName(); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .setup-container {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            width: 100%;
            max-width: 450px;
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
            line-height: 1.5;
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
        
        .success {
            background: #d4edda;
            color: #155724;
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #c3e6cb;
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
        
        .password-requirements {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 20px;
            font-size: 14px;
            color: #856404;
        }
        
        .password-requirements ul {
            margin: 8px 0 0 20px;
        }
        
        .password-requirements li {
            margin-bottom: 4px;
        }
        
        @media (max-width: 480px) {
            .setup-container {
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
    <div class="setup-container">
        <div class="logo">
            <div class="logo-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M12,2A10,10 0 0,0 2,12A10,10 0 0,0 12,22A10,10 0 0,0 22,12A10,10 0 0,0 12,2M11,16.5L6.5,12L7.91,10.59L11,13.67L16.59,8.09L18,9.5L11,16.5Z" />
                </svg>
            </div>
            <h1>系统初始化</h1>
            <p class="subtitle">欢迎使用 <?php echo getSiteName(); ?>！<br>请设置管理员账户以完成系统初始化。</p>
        </div>
        
        <?php if ($success): ?>
        <div class="success">
            <strong>设置成功！</strong><br>
            <?php echo htmlspecialchars($success); ?><br>
            <small>页面将在3秒后自动跳转到登录页面...</small>
        </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="error">
            <?php echo htmlspecialchars($error); ?>
        </div>
        <?php endif; ?>
        
        <?php if (!$success): ?>
        <div class="password-requirements">
            <strong>密码要求：</strong>
            <ul>
                <li>用户名至少3个字符</li>
                <li>密码至少6个字符</li>
                <li>建议使用字母、数字和特殊字符组合</li>
            </ul>
        </div>
        
        <form method="POST" action="">
            <div class="form-group">
                <label for="username">管理员用户名</label>
                <input type="text" id="username" name="username" required 
                       value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"
                       autocomplete="username" minlength="3">
            </div>
            
            <div class="form-group">
                <label for="password">管理员密码</label>
                <input type="password" id="password" name="password" required
                       autocomplete="new-password" minlength="6">
            </div>
            
            <div class="form-group">
                <label for="confirm_password">确认密码</label>
                <input type="password" id="confirm_password" name="confirm_password" required
                       autocomplete="new-password" minlength="6">
            </div>
            
            <button type="submit" class="btn">创建管理员账户</button>
        </form>
        <?php endif; ?>
        
        <div class="footer">
            <p>&copy; <?php echo date('Y'); ?> <?php echo getSiteName(); ?></p>
            <p><a href="system-check.php" style="color: #667eea;">系统状态检查</a></p>
        </div>
    </div>
    
    <script>
        // 自动聚焦到用户名输入框
        document.addEventListener('DOMContentLoaded', function() {
            const usernameInput = document.getElementById('username');
            if (usernameInput) {
                usernameInput.focus();
            }
        });
        
        // 密码确认验证
        document.addEventListener('DOMContentLoaded', function() {
            const password = document.getElementById('password');
            const confirmPassword = document.getElementById('confirm_password');
            
            function validatePassword() {
                if (password.value !== confirmPassword.value) {
                    confirmPassword.setCustomValidity('密码不一致');
                } else {
                    confirmPassword.setCustomValidity('');
                }
            }
            
            if (password && confirmPassword) {
                password.addEventListener('change', validatePassword);
                confirmPassword.addEventListener('keyup', validatePassword);
            }
        });
    </script>
</body>
</html>