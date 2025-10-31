<?php
try {
    // 短链接跳转工具 - 主入口文件
    require_once 'includes/config.php';
    debug_log('Index: Config loaded');
    
    require_once 'includes/database.php';
    debug_log('Index: Database class loaded');
    
    require_once 'includes/functions.php';
    debug_log('Index: Functions loaded');

    // 初始化数据库
    $db = new Database();
    debug_log('Index: Database initialized');

    // 获取请求的路径
    $request_uri = $_SERVER['REQUEST_URI'];
    $path = trim(parse_url($request_uri, PHP_URL_PATH), '/');
    debug_log('Index: Processing request', ['uri' => $request_uri, 'path' => $path]);

    // 如果是根目录访问，重定向到管理后台
    if (empty($path)) {
        debug_log('Index: Root access, redirecting to admin');
        header('Location: /admin/');
        exit;
    }

    // 查找短链接
    $link = $db->getLinkByShort($path);
    debug_log('Index: Link lookup result', ['path' => $path, 'found' => $link ? 'yes' : 'no']);

    if ($link) {
        // 检查链接是否被禁用
        if (!$link['is_active']) {
            debug_log('Index: Link disabled, showing 404');
            include 'templates/404.php';
            exit;
        }
        
        // 记录访问统计
        $db->recordVisit($link['id'], $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT'] ?? '', $_SERVER['HTTP_REFERER'] ?? '');
        debug_log('Index: Visit recorded', ['link_id' => $link['id']]);
        
        // 检查链接是否过期
        if ($link['expires_at'] && strtotime($link['expires_at']) < time()) {
            debug_log('Index: Link expired, showing 404');
            include 'templates/404.php';
            exit;
        }
        
        // 获取跳转延迟设置
        $redirect_delay = $db->getSetting('redirect_delay', '3');
        
        // 如果延迟时间为0，直接跳转
        if ($redirect_delay == 0) {
            debug_log('Index: Direct redirect (delay=0)');
            header('Location: ' . $link['original_url']);
            exit;
        }
        
        // 显示跳转页面
        debug_log('Index: Showing redirect page');
        include 'templates/redirect.php';
    } else {
        // 显示404页面
        debug_log('Index: Link not found, showing 404');
        include 'templates/404.php';
    }
    
} catch (Exception $e) {
    debug_log('Index: Exception occurred', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
    
    if (DEBUG_MODE) {
        echo '<div style="background:#f8d7da;color:#721c24;padding:20px;margin:20px;border-radius:8px;">';
        echo '<h3>系统错误</h3>';
        echo '<p><strong>错误信息:</strong> ' . htmlspecialchars($e->getMessage()) . '</p>';
        echo '<p><strong>文件:</strong> ' . htmlspecialchars($e->getFile()) . '</p>';
        echo '<p><strong>行号:</strong> ' . $e->getLine() . '</p>';
        echo '<p><strong>请求路径:</strong> ' . htmlspecialchars($_SERVER['REQUEST_URI'] ?? 'N/A') . '</p>';
        echo '</div>';
    } else {
        include 'templates/404.php';
    }
}
?>
