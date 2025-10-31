<?php
// 系统状态检查页面
require_once '../includes/config.php';
require_once '../includes/database.php';

// 获取背景图设置
$db = new Database();
$admin_background_image = $db->getSetting('admin_background_image', '');

// 强制开启错误显示用于诊断
error_reporting(E_ALL);
ini_set('display_errors', 1);

$checks = [];
$overall_status = true;

// 检查PHP版本
$php_version = PHP_VERSION;
$php_ok = version_compare($php_version, '7.4.0', '>=');
$checks[] = [
    'name' => 'PHP版本',
    'status' => $php_ok,
    'message' => $php_ok ? "PHP $php_version (正常)" : "PHP $php_version (需要7.4+)",
    'details' => "当前版本: $php_version"
];
$overall_status = $overall_status && $php_ok;

// 检查PDO SQLite扩展
$pdo_sqlite = extension_loaded('pdo_sqlite');
$checks[] = [
    'name' => 'PDO SQLite扩展',
    'status' => $pdo_sqlite,
    'message' => $pdo_sqlite ? '已安装' : '未安装',
    'details' => $pdo_sqlite ? 'PDO SQLite扩展可用' : '需要安装PDO SQLite扩展'
];
$overall_status = $overall_status && $pdo_sqlite;

// 检查会话功能
$session_ok = function_exists('session_start');
$checks[] = [
    'name' => '会话支持',
    'status' => $session_ok,
    'message' => $session_ok ? '支持' : '不支持',
    'details' => $session_ok ? '会话功能正常' : '会话功能不可用'
];
$overall_status = $overall_status && $session_ok;

// 检查数据目录
$data_dir = __DIR__ . '/../data';
$data_dir_exists = is_dir($data_dir);
$data_dir_writable = $data_dir_exists && is_writable($data_dir);
$checks[] = [
    'name' => '数据目录',
    'status' => $data_dir_exists,
    'message' => $data_dir_exists ? '存在' : '不存在',
    'details' => "路径: $data_dir"
];
$checks[] = [
    'name' => '数据目录权限',
    'status' => $data_dir_writable,
    'message' => $data_dir_writable ? '可写' : '不可写',
    'details' => $data_dir_writable ? '权限正常' : '需要写入权限'
];
$overall_status = $overall_status && $data_dir_exists && $data_dir_writable;

// 检查数据库文件
$db_path = DB_PATH;
$db_exists = file_exists($db_path);
$db_readable = $db_exists && is_readable($db_path);
$db_writable = $db_exists && is_writable($db_path);
$checks[] = [
    'name' => '数据库文件',
    'status' => $db_exists,
    'message' => $db_exists ? '存在' : '不存在',
    'details' => "路径: $db_path"
];
if ($db_exists) {
    $checks[] = [
        'name' => '数据库权限',
        'status' => $db_readable && $db_writable,
        'message' => ($db_readable && $db_writable) ? '可读写' : '权限不足',
        'details' => "可读: " . ($db_readable ? '是' : '否') . ", 可写: " . ($db_writable ? '是' : '否')
    ];
}

// 尝试数据库连接
$db_connection = false;
$db_error = '';
try {
    $pdo = new PDO('sqlite:' . $db_path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db_connection = true;
    
    // 检查表是否存在
    $tables = ['links', 'stats', 'settings'];
    foreach ($tables as $table) {
        $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='$table'");
        $table_exists = $stmt->fetch() !== false;
        $checks[] = [
            'name' => "数据表: $table",
            'status' => $table_exists,
            'message' => $table_exists ? '存在' : '不存在',
            'details' => $table_exists ? '表结构正常' : '需要初始化'
        ];
    }
    
} catch (Exception $e) {
    $db_error = $e->getMessage();
}

$checks[] = [
    'name' => '数据库连接',
    'status' => $db_connection,
    'message' => $db_connection ? '正常' : '失败',
    'details' => $db_connection ? '数据库连接成功' : "错误: $db_error"
];
$overall_status = $overall_status && $db_connection;

// 检查核心文件
$core_files = [
    'includes/config.php',
    'includes/database.php',
    'includes/functions.php',
    'includes/auth.php',
    'admin/login.php',
    'admin/index.php'
];

foreach ($core_files as $file) {
    $file_path = __DIR__ . '/../' . $file;
    $file_exists = file_exists($file_path);
    $checks[] = [
        'name' => "核心文件: $file",
        'status' => $file_exists,
        'message' => $file_exists ? '存在' : '缺失',
        'details' => "路径: $file_path"
    ];
    $overall_status = $overall_status && $file_exists;
}

// 检查.htaccess文件
$htaccess_path = __DIR__ . '/../.htaccess';
$htaccess_exists = file_exists($htaccess_path);
$checks[] = [
    'name' => '.htaccess文件',
    'status' => $htaccess_exists,
    'message' => $htaccess_exists ? '存在' : '缺失',
    'details' => $htaccess_exists ? '伪静态规则文件存在' : '可能影响URL重写'
];

// 检查服务器环境
$server_info = [
    'SERVER_SOFTWARE' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
    'DOCUMENT_ROOT' => $_SERVER['DOCUMENT_ROOT'] ?? 'Unknown',
    'REQUEST_URI' => $_SERVER['REQUEST_URI'] ?? 'Unknown',
    'HTTP_HOST' => $_SERVER['HTTP_HOST'] ?? 'Unknown'
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>系统状态检查</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            <?php if (!empty($admin_background_image)): ?>
            background: url('<?php echo htmlspecialchars($admin_background_image); ?>') center center / cover no-repeat fixed;
            <?php else: ?>
            background: #f8f9fa;
            <?php endif; ?>
            color: #333;
            line-height: 1.6;
        }
        
        .container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .header {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 30px;
            text-align: center;
        }
        
        .status-overview {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        
        .status-badge {
            display: inline-block;
            padding: 10px 20px;
            border-radius: 25px;
            font-weight: bold;
            font-size: 18px;
        }
        
        .status-ok {
            background: #d4edda;
            color: #155724;
        }
        
        .status-error {
            background: #f8d7da;
            color: #721c24;
        }
        
        .checks-grid {
            display: grid;
            gap: 20px;
        }
        
        .check-item {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border-left: 4px solid #dee2e6;
        }
        
        .check-item.success {
            border-left-color: #28a745;
        }
        
        .check-item.error {
            border-left-color: #dc3545;
        }
        
        .check-name {
            font-weight: bold;
            font-size: 16px;
            margin-bottom: 8px;
        }
        
        .check-status {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
            margin-bottom: 8px;
        }
        
        .check-status.ok {
            background: #d4edda;
            color: #155724;
        }
        
        .check-status.fail {
            background: #f8d7da;
            color: #721c24;
        }
        
        .check-details {
            color: #666;
            font-size: 14px;
        }
        
        .server-info {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-top: 30px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 10px;
            margin-top: 15px;
        }
        
        .info-label {
            font-weight: bold;
            color: #495057;
        }
        
        .info-value {
            color: #666;
            word-break: break-all;
        }
        
        .actions {
            text-align: center;
            margin-top: 30px;
        }
        
        .btn {
            display: inline-block;
            padding: 12px 24px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-weight: 500;
            margin: 0 10px;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        @media (max-width: 768px) {
            .container {
                padding: 15px;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
                gap: 5px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>系统状态检查</h1>
            <p>诊断短链接系统的运行状态</p>
        </div>
        
        <div class="status-overview">
            <h2>总体状态</h2>
            <div style="margin-top: 15px;">
                <span class="status-badge <?php echo $overall_status ? 'status-ok' : 'status-error'; ?>">
                    <?php echo $overall_status ? '✓ 系统正常' : '✗ 发现问题'; ?>
                </span>
            </div>
            <?php if (!$overall_status): ?>
            <p style="margin-top: 15px; color: #721c24;">
                系统检测到一些问题，请查看下方详细信息并进行修复。
            </p>
            <?php endif; ?>
        </div>
        
        <div class="checks-grid">
            <?php foreach ($checks as $check): ?>
            <div class="check-item <?php echo $check['status'] ? 'success' : 'error'; ?>">
                <div class="check-name"><?php echo htmlspecialchars($check['name']); ?></div>
                <div class="check-status <?php echo $check['status'] ? 'ok' : 'fail'; ?>">
                    <?php echo $check['status'] ? '✓ ' : '✗ '; ?>
                    <?php echo htmlspecialchars($check['message']); ?>
                </div>
                <div class="check-details"><?php echo htmlspecialchars($check['details']); ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        
        <div class="server-info">
            <h3>服务器信息</h3>
            <div class="info-grid">
                <?php foreach ($server_info as $key => $value): ?>
                <div class="info-label"><?php echo htmlspecialchars($key); ?>:</div>
                <div class="info-value"><?php echo htmlspecialchars($value); ?></div>
                <?php endforeach; ?>
                <div class="info-label">当前时间:</div>
                <div class="info-value"><?php echo date('Y-m-d H:i:s'); ?></div>
                <div class="info-label">调试模式:</div>
                <div class="info-value"><?php echo DEBUG_MODE ? '开启' : '关闭'; ?></div>
            </div>
        </div>
        
        <div class="actions">
            <a href="login.php" class="btn">返回登录</a>
            <a href="?refresh=1" class="btn">刷新检查</a>
        </div>
    </div>
</body>
</html>