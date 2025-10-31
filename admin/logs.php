<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';

// 检查登录状态
requireLogin();

$db = new Database();

// 处理清空操作日志请求
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'clear_logs') {
    // 验证CSRF令牌
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'CSRF验证失败';
    } else {
        try {
            // 清空操作日志
            $stmt = $db->pdo->prepare("DELETE FROM operation_logs");
            $stmt->execute();
            
            // 记录清空操作
            $db->logOperation('清空操作日志', '管理员清空了所有操作日志记录');
            
            $success = '操作日志已成功清空';
        } catch (Exception $e) {
            $error = '清空操作日志失败：' . $e->getMessage();
        }
    }
}

// 获取当前主题设置和背景图
$theme = $db->getSetting('theme', 'light');
$admin_background_image = $db->getSetting('admin_background_image', '');

// 分页参数
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 20;
$offset = ($page - 1) * $per_page;

// 获取操作日志
$logs = $db->getOperationLogs($per_page, $offset);
$total_logs = $db->getTotalOperationLogs();
$total_pages = ceil($total_logs / $per_page);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>操作日志 - <?php echo getSiteName(); ?></title>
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
            background: #f8f9fa;
            <?php endif; ?>
            color: #333;
            transition: all 0.3s ease;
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
            background: rgba(255, 255, 255, 0.85);
            z-index: -1;
        }
        
        body.dark-theme::before {
            background: rgba(0, 0, 0, 0.75);
        }
        <?php endif; ?>
        
        .header {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 20px 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .header-content {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .logo {
            font-size: 24px;
            font-weight: bold;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .nav {
            background: white;
            border-bottom: 1px solid #dee2e6;
            padding: 0;
        }
        
        .nav-content {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
            display: flex;
            gap: 30px;
        }
        
        .nav-item {
            padding: 10px 0;
            color: #495057;
            text-decoration: none;
            border-bottom: 2px solid transparent;
            transition: all 0.3s ease;
            display: inline-block;
            margin-right: 20px;
        }
        
        .nav-item:hover,
        .nav-item.active {
            color: #667eea;
            border-bottom-color: #667eea;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }
        
        .section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            transition: all 0.3s ease;
        }
        
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #dee2e6;
        }
        
        .section-title {
            font-size: 20px;
            font-weight: 600;
            color: #333;
        }
        
        .btn {
            display: inline-block;
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 14px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            text-align: center;
            transition: all 0.3s ease;
        }
        
        .stat-number {
            font-size: 32px;
            font-weight: bold;
            color: #667eea;
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: #666;
            font-size: 14px;
        }
        
        .logs-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #dee2e6;
        }
        
        .logs-title {
            font-size: 20px;
            font-weight: 600;
            color: #333;
        }
        
        .log-item {
            display: flex;
            align-items: flex-start;
            padding: 15px;
            border-bottom: 1px solid #f1f3f4;
            transition: background-color 0.2s;
        }
        
        .log-item:hover {
            background-color: #f8f9fa;
        }
        
        .log-item:last-child {
            border-bottom: none;
        }
        
        .log-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 16px;
            flex-shrink: 0;
        }
        
        .log-icon.login {
            background: #e8f5e8;
            color: #2e7d32;
        }
        
        .log-icon.create {
            background: #e3f2fd;
            color: #1976d2;
        }
        
        .log-icon.edit {
            background: #fff3e0;
            color: #f57c00;
        }
        
        .log-icon.delete {
            background: #ffebee;
            color: #d32f2f;
        }
        
        .log-icon.password {
            background: #f3e5f5;
            color: #7b1fa2;
        }
        
        .log-icon.export {
            background: #e0f2f1;
            color: #00695c;
        }
        
        .log-icon.import {
            background: #fce4ec;
            color: #c2185b;
        }
        
        .log-content {
            flex: 1;
        }
        
        .log-action {
            font-weight: 600;
            color: #333;
            margin-bottom: 4px;
        }
        
        .log-details {
            color: #666;
            font-size: 14px;
            margin-bottom: 8px;
        }
        
        .log-meta {
            display: flex;
            gap: 15px;
            font-size: 12px;
            color: #999;
        }
        
        .log-time {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        .log-user {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        .log-ip {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin-top: 30px;
        }
        
        .pagination a,
        .pagination span {
            padding: 8px 12px;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            text-decoration: none;
            color: #495057;
            transition: all 0.3s ease;
        }
        
        .pagination a:hover {
            background: #e9ecef;
            border-color: #adb5bd;
        }
        
        .pagination .current {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }
        
        .pagination .disabled {
            color: #6c757d;
            background: #f8f9fa;
            border-color: #dee2e6;
            cursor: not-allowed;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #666;
        }
        
        .empty-state .icon {
            font-size: 48px;
            color: #ddd;
            margin-bottom: 20px;
        }
        
        /* 深色主题样式 */
        body.dark-theme {
            <?php if (!empty($admin_background_image)): ?>
            background: url('<?php echo htmlspecialchars($admin_background_image); ?>') center center / cover no-repeat fixed;
            <?php else: ?>
            background: #1a1a1a;
            <?php endif; ?>
            color: #e0e0e0;
        }
        
        .dark-theme .nav {
            background: #2d2d2d;
            border-bottom-color: #444;
        }
        
        .dark-theme .nav-item {
            color: #b0b0b0;
        }
        
        .dark-theme .section,
        .dark-theme .stat-card {
            background: #2d2d2d;
            color: #e0e0e0;
        }
        
        .dark-theme .section-header,
        .dark-theme .logs-header {
            border-bottom-color: #444;
        }
        
        .dark-theme .section-title,
        .dark-theme .logs-title {
            color: #f0f0f0;
        }
        
        .dark-theme .log-item {
            border-bottom-color: #333;
        }
        
        .dark-theme .log-item:hover {
            background-color: #333;
        }
        
        .dark-theme .log-action {
            color: #e0e0e0;
        }
        
        .dark-theme .log-details {
            color: #b0b0b0;
        }
        
        .dark-theme .pagination a,
        .dark-theme .pagination span {
            border-color: #444;
            color: #b0b0b0;
        }
        
        .dark-theme .pagination a:hover {
            background: #3a3a3a;
        }
        
        .dark-theme .pagination .disabled {
            color: #666;
            background: #2a2a2a;
            border-color: #444;
        }
        
        .dark-theme .empty-state {
            color: #999;
        }
        
        .dark-theme .empty-state .icon {
            color: #444;
        }
        
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        
        .btn-danger:hover {
            background: #c82333;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(220, 53, 69, 0.4);
        }
        
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 8px;
            font-size: 14px;
        }
        
        .alert-success {
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
        }
        
        .alert-danger {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
        }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 15% auto;
            padding: 30px;
            border-radius: 10px;
            width: 400px;
            max-width: 90%;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        }
        
        .modal-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 15px;
        }
        
        .modal-text {
            color: #666;
            margin-bottom: 25px;
            line-height: 1.5;
        }
        
        .modal-buttons {
            display: flex;
            gap: 10px;
            justify-content: center;
        }
        
        .dark-theme .modal-content {
            background-color: #2d2d2d;
        }
        
        .dark-theme .modal-title {
            color: #f0f0f0;
        }
        
        .dark-theme .modal-text {
            color: #b0b0b0;
        }
        
        .dark-theme .alert-success {
            color: #d1e7dd;
            background-color: #0f5132;
            border-color: #0a3622;
        }
        
        .dark-theme .alert-danger {
            color: #f8d7da;
            background-color: #842029;
            border-color: #721c24;
        }
        
        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            
            .nav-content {
                flex-direction: column;
                gap: 10px;
                padding: 15px 20px;
            }
            
            .nav-item {
                padding: 12px 16px;
                background: #f8f9fa;
                border-radius: 8px;
                margin: 0;
                text-align: center;
                border-bottom: none;
            }
            
            .dark-theme .nav-item {
                background: #3d3d3d;
            }
            
            .nav-item:hover,
            .nav-item.active {
                background: #667eea;
                color: white;
            }
            
            .logs-header {
                flex-direction: column;
                gap: 15px;
                align-items: stretch;
            }
            
            .log-item {
                flex-direction: column;
                gap: 10px;
            }
            
            .log-icon {
                align-self: flex-start;
                margin-right: 0;
            }
            
            .log-meta {
                flex-direction: column;
                gap: 8px;
            }
            
            .pagination {
                flex-wrap: wrap;
                gap: 5px;
            }
        }
    </style>
</head>
<body class="<?php echo $theme === 'dark' ? 'dark-theme' : ''; ?>">
    <header class="header">
        <div class="header-content">
            <div class="logo"><?php echo getSiteName(); ?></div>
            <div class="user-info">
                <span>欢迎，<?php echo htmlspecialchars(getCurrentUser()); ?></span>
                <a href="logout.php" class="btn btn-sm" style="background: rgba(255,255,255,0.2); color: white;">退出</a>
            </div>
        </div>
    </header>
    
    <nav class="nav">
        <div class="nav-content">
            <a href="index.php" class="nav-item">仪表盘</a>
            <a href="links.php" class="nav-item">链接管理</a>
            <a href="visit_logs.php" class="nav-item">访问统计</a>
            <a href="logs.php" class="nav-item active">操作日志</a>
            <a href="settings.php" class="nav-item">系统设置</a>
        </div>
    </nav>

    <div class="container">
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">操作日志</h2>
                <div>
                    <?php if (!empty($logs)): ?>
                    <button type="button" class="btn btn-danger btn-sm" onclick="confirmClearLogs()" style="background: #dc3545; margin-right: 10px;">清空日志</button>
                    <?php endif; ?>
                    <a href="index.php" class="btn btn-secondary btn-sm">返回首页</a>
                </div>
            </div>
            
            <?php if (isset($success)): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>
            
            <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-number"><?php echo number_format($total_logs); ?></div>
                    <div class="stat-label">总操作数</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $total_pages; ?></div>
                    <div class="stat-label">总页数</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo $page; ?></div>
                    <div class="stat-label">当前页</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?php echo count($logs); ?></div>
                    <div class="stat-label">本页记录</div>
                </div>
            </div>
            
            <?php if (empty($logs)): ?>
            <div class="empty-state">
                <div class="icon">📋</div>
                <h3>暂无操作记录</h3>
                <p>系统还没有记录任何操作日志</p>
            </div>
            <?php else: ?>
            <div class="logs-list">
                <?php foreach ($logs as $log): ?>
                <div class="log-item">
                    <div class="log-icon <?php 
                        echo match(true) {
                            str_contains($log['action'], '登录') => 'login',
                            str_contains($log['action'], '创建') => 'create',
                            str_contains($log['action'], '编辑') || str_contains($log['action'], '更新') => 'edit',
                            str_contains($log['action'], '删除') => 'delete',
                            str_contains($log['action'], '密码') => 'password',
                            str_contains($log['action'], '导出') => 'export',
                            str_contains($log['action'], '导入') => 'import',
                            default => 'create'
                        };
                    ?>">
                        <?php 
                        echo match(true) {
                            str_contains($log['action'], '登录') => '🔑',
                            str_contains($log['action'], '创建') => '➕',
                            str_contains($log['action'], '编辑') || str_contains($log['action'], '更新') => '✏️',
                            str_contains($log['action'], '删除') => '🗑️',
                            str_contains($log['action'], '密码') => '🔒',
                            str_contains($log['action'], '导出') => '📤',
                            str_contains($log['action'], '导入') => '📥',
                            default => '📝'
                        };
                        ?>
                    </div>
                    <div class="log-content">
                        <div class="log-action"><?php echo htmlspecialchars($log['action']); ?></div>
                        <?php if ($log['details']): ?>
                        <div class="log-details"><?php echo htmlspecialchars($log['details']); ?></div>
                        <?php endif; ?>
                        <div class="log-meta">
                            <span class="log-time">
                                🕒 <?php echo formatTime($log['created_at']); ?>
                            </span>
                            <span class="log-user">
                                👤 <?php echo htmlspecialchars($log['username'] ?? '系统'); ?>
                            </span>
                            <span class="log-ip">
                                🌐 <?php echo htmlspecialchars($log['ip_address']); ?>
                            </span>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?page=1">首页</a>
                    <a href="?page=<?php echo $page - 1; ?>">上一页</a>
                <?php else: ?>
                    <span class="disabled">首页</span>
                    <span class="disabled">上一页</span>
                <?php endif; ?>
                
                <?php
                $start = max(1, $page - 2);
                $end = min($total_pages, $page + 2);
                
                for ($i = $start; $i <= $end; $i++):
                ?>
                    <?php if ($i == $page): ?>
                        <span class="current"><?php echo $i; ?></span>
                    <?php else: ?>
                        <a href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                
                <?php if ($page < $total_pages): ?>
                    <a href="?page=<?php echo $page + 1; ?>">下一页</a>
                    <a href="?page=<?php echo $total_pages; ?>">末页</a>
                <?php else: ?>
                    <span class="disabled">下一页</span>
                    <span class="disabled">末页</span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- 确认清空对话框 -->
    <div id="clearLogsModal" class="modal">
        <div class="modal-content">
            <div class="modal-title">⚠️ 确认清空操作日志</div>
            <div class="modal-text">
                此操作将永久删除所有操作日志记录，且无法恢复。<br>
                您确定要继续吗？
            </div>
            <div class="modal-buttons">
                <button type="button" class="btn btn-danger" onclick="clearLogs()">确认清空</button>
                <button type="button" class="btn btn-secondary" onclick="closeClearLogsModal()">取消</button>
            </div>
        </div>
    </div>
    
    <!-- 隐藏的清空表单 -->
    <form id="clearLogsForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="clear_logs">
        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
    </form>
    
    <script>
        function confirmClearLogs() {
            document.getElementById('clearLogsModal').style.display = 'block';
        }
        
        function closeClearLogsModal() {
            document.getElementById('clearLogsModal').style.display = 'none';
        }
        
        function clearLogs() {
            document.getElementById('clearLogsForm').submit();
        }
        
        // 点击模态框外部关闭
        window.onclick = function(event) {
            const modal = document.getElementById('clearLogsModal');
            if (event.target === modal) {
                closeClearLogsModal();
            }
        }
        
        // ESC键关闭模态框
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeClearLogsModal();
            }
        });
    </script>
</body>
</html>
