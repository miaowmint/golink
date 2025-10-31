<?php
// 配置文件

// 数据库配置
define('DB_PATH', __DIR__ . '/../data/database.db');

// 站点配置
define('SITE_URL', 'http://' . $_SERVER['HTTP_HOST']);

// 安全配置
define('SESSION_TIMEOUT', 3600); // 会话超时时间（秒）

// 获取调试模式设置
function getDebugMode() {
    static $debug_mode = null;
    if ($debug_mode === null) {
        try {
            $pdo = new PDO('sqlite:' . DB_PATH);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $stmt = $pdo->prepare("SELECT value FROM settings WHERE key = 'debug_mode'");
            $stmt->execute();
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $debug_mode = $result ? ($result['value'] === '1') : false; // 默认关闭调试
        } catch (Exception $e) {
            $debug_mode = false; // 如果数据库不可用，默认关闭调试
        }
    }
    return $debug_mode;
}

// 调试配置
define('DEBUG_MODE', getDebugMode());

// 错误报告设置
if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    ini_set('log_errors', 1);
    ini_set('error_log', __DIR__ . '/../data/error.log');
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// 确保数据目录存在
$data_dir = __DIR__ . '/../data';
if (!is_dir($data_dir)) {
    if (!mkdir($data_dir, 0755, true)) {
        if (DEBUG_MODE) {
            die('无法创建数据目录: ' . $data_dir . ' - 请检查文件权限');
        } else {
            die('系统初始化失败');
        }
    }
}

// 启动会话
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 调试函数
function debug_log($message, $data = null) {
    if (!DEBUG_MODE) return;
    
    $log_message = '[' . date('Y-m-d H:i:s') . '] ' . $message;
    if ($data !== null) {
        $log_message .= ' - Data: ' . print_r($data, true);
    }
    $log_message .= PHP_EOL;
    
    $log_file = __DIR__ . '/../data/debug.log';
    file_put_contents($log_file, $log_message, FILE_APPEND | LOCK_EX);
}

// 异常处理
function handleException($exception) {
    if (DEBUG_MODE) {
        echo '<div style="background:#f8d7da;color:#721c24;padding:20px;margin:20px;border-radius:8px;">';
        echo '<h3>系统异常</h3>';
        echo '<p><strong>错误信息:</strong> ' . htmlspecialchars($exception->getMessage()) . '</p>';
        echo '<p><strong>文件:</strong> ' . htmlspecialchars($exception->getFile()) . '</p>';
        echo '<p><strong>行号:</strong> ' . $exception->getLine() . '</p>';
        echo '<p><strong>堆栈跟踪:</strong></p>';
        echo '<pre>' . htmlspecialchars($exception->getTraceAsString()) . '</pre>';
        echo '</div>';
    } else {
        echo '<div style="background:#f8d7da;color:#721c24;padding:20px;margin:20px;border-radius:8px;">';
        echo '<h3>系统错误</h3>';
        echo '<p>系统遇到了一个错误，请稍后重试。</p>';
        echo '</div>';
    }
    
    debug_log('Exception: ' . $exception->getMessage(), [
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
        'trace' => $exception->getTraceAsString()
    ]);
}

set_exception_handler('handleException');

debug_log('Config loaded successfully');
?>