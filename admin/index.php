<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

// 检查登录状态
requireLogin();

$db = new Database();

// 处理删除链接请求
if (isset($_POST['delete_link'])) {
    $link_id = (int)$_POST['link_id'];
    if ($db->deleteLink($link_id)) {
        $success_message = '链接删除成功';
    } else {
        $error_message = '链接删除失败';
    }
}

// 获取统计数据
$stats = $db->getStats();

// 分页参数
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;
$total_links = $db->getTotalLinks();
$pagination = paginate($total_links, $per_page, $page);

// 获取链接列表
$links = $db->getAllLinks($per_page, $pagination['offset']);

// 获取当前主题设置和背景图
$theme = $db->getSetting('theme', 'light');
$admin_background_image = $db->getSetting('admin_background_image', '');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理后台 - <?php echo getSiteName(); ?></title>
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
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            transition: transform 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
        }
        
        .stat-icon.blue { background: linear-gradient(135deg, #667eea, #764ba2); }
        .stat-icon.green { background: linear-gradient(135deg, #56ab2f, #a8e6cf); }
        .stat-icon.orange { background: linear-gradient(135deg, #f093fb, #f5576c); }
        .stat-icon.purple { background: linear-gradient(135deg, #4facfe, #00f2fe); }
        
        .stat-icon svg {
            width: 24px;
            height: 24px;
            fill: white;
        }
        
        .stat-number {
            font-size: 32px;
            font-weight: bold;
            color: #333;
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: #666;
            font-size: 14px;
        }
        
        .section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            margin-bottom: 30px;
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
        
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        
        .btn-danger:hover {
            background: #c82333;
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
        }
        
        .table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }
        
        .table th,
        .table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #dee2e6;
        }
        
        .table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #495057;
        }
        
        .table tr:hover {
            background: #f8f9fa;
        }
        
        .link-url {
            max-width: 300px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        
        .short-link {
            color: #667eea;
            font-weight: 500;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin-top: 20px;
        }
        
        .pagination a,
        .pagination span {
            padding: 8px 12px;
            border: 1px solid #dee2e6;
            border-radius: 5px;
            text-decoration: none;
            color: #495057;
        }
        
        .pagination a:hover {
            background: #e9ecef;
        }
        
        .pagination .current {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }
        
        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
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
        
        .dark-theme .section-header {
            border-bottom-color: #444;
        }
        
        .dark-theme .section-title {
            color: #f0f0f0;
        }
        
        .dark-theme .stat-number {
            color: #f0f0f0;
        }
        
        .dark-theme .stat-label {
            color: #b0b0b0;
        }
        
        .dark-theme .table th {
            background: #3d3d3d;
            color: #e0e0e0;
        }
        
        .dark-theme .table td {
            border-bottom-color: #444;
        }
        
        .dark-theme .table tr:hover {
            background: #3a3a3a;
        }
        
        .dark-theme .pagination a,
        .dark-theme .pagination span {
            border-color: #444;
            color: #b0b0b0;
        }
        
        .dark-theme .pagination a:hover {
            background: #3a3a3a;
        }
        
        .dark-theme .alert-success {
            background: #1e4d3a;
            color: #a8d4b8;
            border-color: #2d5a3d;
        }
        
        .dark-theme .alert-danger {
            background: #4d1e1e;
            color: #d4a8a8;
            border-color: #5a2d2d;
        }
        
        /* 弹窗样式 */
        .toast {
            position: fixed;
            top: 20px;
            right: 20px;
            background: #28a745;
            color: white;
            padding: 12px 20px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            transform: translateX(100%);
            transition: transform 0.3s ease;
            z-index: 1000;
            font-weight: 500;
            min-width: 200px;
        }
        
        .toast.show {
            transform: translateX(0);
        }
        
        .toast.error {
            background: #dc3545;
        }
        
        .dark-theme .toast {
            background: #198754;
        }
        
        .dark-theme .toast.error {
            background: #b02a37;
        }
        
        /* 确认对话框样式 */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1001;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }
        
        .modal-overlay.show {
            opacity: 1;
            visibility: visible;
        }
        
        .modal {
            background: white;
            border-radius: 12px;
            padding: 25px;
            max-width: 400px;
            width: 90%;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            transform: scale(0.8);
            transition: transform 0.3s ease;
        }
        
        .modal-overlay.show .modal {
            transform: scale(1);
        }
        
        .modal-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 15px;
            color: #333;
        }
        
        .modal-content {
            color: #666;
            margin-bottom: 20px;
            line-height: 1.5;
        }
        
        .modal-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
        }
        
        .dark-theme .modal {
            background: #2d2d2d;
        }
        
        .dark-theme .modal-title {
            color: #f0f0f0;
        }
        
        .dark-theme .modal-content {
            color: #b0b0b0;
        }
        
        /* 移动端响应式样式 */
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
            
            .container {
                padding: 20px 15px;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 15px;
                margin-bottom: 25px;
            }
            
            .stat-card {
                padding: 20px 15px;
                text-align: center;
            }
            
            .stat-icon {
                width: 40px;
                height: 40px;
                margin: 0 auto 12px;
            }
            
            .stat-number {
                font-size: 24px;
            }
            
            .stat-label {
                font-size: 12px;
            }
            
            .section {
                padding: 20px 15px;
                margin-bottom: 20px;
            }
            
            .section-header {
                flex-direction: column;
                gap: 15px;
                align-items: stretch;
                text-align: center;
            }
            
            .section-title {
                font-size: 18px;
            }
            
            /* 移动端表格优化 */
            .table-container {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
                margin: 0 -15px;
                padding: 0 15px;
            }
            
            .table {
                font-size: 13px;
                min-width: 600px;
            }
            
            .table th,
            .table td {
                padding: 8px 6px;
                white-space: nowrap;
            }
            
            .link-url {
                max-width: 120px;
                font-size: 12px;
            }
            
            
            /* 移动端分页优化 */
            .pagination {
                flex-wrap: wrap;
                gap: 5px;
                margin-top: 15px;
            }
            
            .pagination a,
            .pagination span {
                padding: 6px 10px;
                font-size: 13px;
                min-width: 35px;
                text-align: center;
            }
            
            /* 移动端弹窗优化 */
            .toast {
                top: 10px;
                right: 10px;
                left: 10px;
                width: auto;
                min-width: auto;
                font-size: 14px;
                padding: 10px 15px;
                transform: translateY(-100%);
            }
            
            .toast.show {
                transform: translateY(0);
            }
            
            .modal {
                margin: 20px;
                padding: 20px;
                max-width: none;
                width: auto;
            }
            
            .modal-title {
                font-size: 16px;
            }
            
            .modal-content {
                font-size: 14px;
            }
            
            .modal-actions {
                flex-direction: column;
                gap: 8px;
            }
            
            .modal-actions .btn {
                width: 100%;
                justify-content: center;
            }
            
        }
        
        /* 小屏幕设备优化 */
        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .stat-card {
                padding: 15px;
            }
            
            .table {
                font-size: 12px;
                min-width: 500px;
            }
            
            .table th,
            .table td {
                padding: 6px 4px;
            }
            
            .link-url {
                max-width: 100px;
            }
            
            .section-title {
                font-size: 16px;
            }
            
            .btn {
                font-size: 13px;
                padding: 8px 16px;
            }
            
            .btn-sm {
                padding: 6px 12px;
                font-size: 12px;
            }
            
        }
        
        /* 横屏模式优化 */
        @media (max-width: 768px) and (orientation: landscape) {
            .stats-grid {
                grid-template-columns: repeat(4, 1fr);
            }
            
            .stat-card {
                padding: 15px 10px;
            }
            
            .stat-number {
                font-size: 20px;
            }
            
            .stat-label {
                font-size: 11px;
            }
        }
    </style>
</head>
<body class="<?php echo $theme === 'dark' ? 'dark-theme' : ''; ?>">
    <header class="header">
        <div class="header-content">
            <div class="logo"><?php echo getSiteName(); ?></div>
            <div class="user-info">
                <span>欢迎，<?php echo htmlspecialchars($_SESSION['admin_username']); ?></span>
                <a href="logout.php" class="btn btn-sm" style="background: rgba(255,255,255,0.2); color: white;">退出</a>
            </div>
        </div>
    </header>
    
    <nav class="nav">
        <div class="nav-content">
            <a href="index.php" class="nav-item active">仪表盘</a>
            <a href="links.php" class="nav-item">链接管理</a>
            <a href="visit_logs.php" class="nav-item">访问统计</a>
            <a href="logs.php" class="nav-item">操作日志</a>
            <a href="settings.php" class="nav-item">系统设置</a>
        </div>
    </nav>
    
    <div class="container">
        <?php if (isset($success_message)): ?>
        <div class="alert alert-success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
        <div class="alert alert-danger"><?php echo $error_message; ?></div>
        <?php endif; ?>
        
        <!-- 统计卡片 -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon blue">
                    <svg viewBox="0 0 24 24">
                        <path d="M3.9,12C3.9,10.29 5.29,8.9 7,8.9H11V7H7A5,5 0 0,0 2,12A5,5 0 0,0 7,17H11V15.1H7C5.29,15.1 3.9,13.71 3.9,12M8,13H16V11H8V13M17,7H13V8.9H17C18.71,8.9 20.1,10.29 20.1,12C20.1,13.71 18.71,15.1 17,15.1H13V17H17A5,5 0 0,0 22,12A5,5 0 0,0 17,7Z" />
                    </svg>
                </div>
                <div class="stat-number"><?php echo formatNumber($stats['total_links']); ?></div>
                <div class="stat-label">总链接数</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon green">
                    <svg viewBox="0 0 24 24">
                        <path d="M12,2A10,10 0 0,0 2,12A10,10 0 0,0 12,22A10,10 0 0,0 22,12A10,10 0 0,0 12,2M7.07,18.28C7.5,17.38 10.12,16.5 12,16.5C13.88,16.5 16.5,17.38 16.93,18.28C15.57,19.36 13.86,20 12,20C10.14,20 8.43,19.36 7.07,18.28M18.36,16.83C16.93,15.09 13.46,14.5 12,14.5C10.54,14.5 7.07,15.09 5.64,16.83C4.62,15.5 4,13.82 4,12C4,7.59 7.59,4 12,4C16.41,4 20,7.59 20,12C20,13.82 19.38,15.5 18.36,16.83M12,6C10.06,6 8.5,7.56 8.5,9.5C8.5,11.44 10.06,13 12,13C13.94,13 15.5,11.44 15.5,9.5C15.5,7.56 13.94,6 12,6M12,11A1.5,1.5 0 0,1 10.5,9.5A1.5,1.5 0 0,1 12,8A1.5,1.5 0 0,1 13.5,9.5A1.5,1.5 0 0,1 12,11Z" />
                    </svg>
                </div>
                <div class="stat-number"><?php echo formatNumber($stats['total_clicks']); ?></div>
                <div class="stat-label">总点击数</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon orange">
                    <svg viewBox="0 0 24 24">
                        <path d="M12,20A8,8 0 0,0 20,12A8,8 0 0,0 12,4A8,8 0 0,0 4,12A8,8 0 0,0 12,20M12,2A10,10 0 0,1 22,12A10,10 0 0,1 12,22C6.47,22 2,17.5 2,12A10,10 0 0,1 12,2M12.5,7V12.25L17,14.92L16.25,16.15L11,13V7H12.5Z" />
                    </svg>
                </div>
                <div class="stat-number"><?php echo formatNumber($stats['today_clicks']); ?></div>
                <div class="stat-label">今日点击</div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon purple">
                    <svg viewBox="0 0 24 24">
                        <path d="M16,6L18.29,8.29L13.41,13.17L9.41,9.17L2,16.59L3.41,18L9.41,12L13.41,16L19.71,9.71L22,12V6H16Z" />
                    </svg>
                </div>
                <div class="stat-number"><?php echo count($stats['popular_links']); ?></div>
                <div class="stat-label">热门链接</div>
            </div>
        </div>
        
        <!-- 最近链接 -->
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">最近创建的链接</h2>
                <div>
                    <a href="links.php?action=create" class="btn btn-primary">创建新链接</a>
                    <a href="links.php?action=bulk" class="btn btn-secondary" style="margin-left:10px;">批量导入</a>
                </div>
            </div>
            
            <?php if (empty($links)): ?>
            <p style="text-align: center; color: #666; padding: 40px;">暂无链接数据</p>
            <?php else: ?>
            <div class="table-container">
                <table class="table">
                    <thead>
                        <tr>
                            <th>短链接</th>
                            <th>原始链接</th>
                            <th>标题</th>
                            <th>点击数</th>
                            <th>创建时间</th>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($links as $link): ?>
                        <tr>
                            <td>
                                <span class="short-link"><?php echo htmlspecialchars($link['short_code']); ?></span>
                            </td>
                            <td>
                                <div class="link-url" title="<?php echo htmlspecialchars($link['original_url']); ?>">
                                    <?php echo htmlspecialchars($link['original_url']); ?>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($link['title'] ?: '无标题'); ?></td>
                            <td><?php echo formatNumber($link['clicks']); ?></td>
                            <td><?php echo formatTime($link['created_at']); ?></td>
                            <td>
                                <a href="links.php?action=edit&id=<?php echo $link['id']; ?>" class="btn btn-sm btn-primary" style="margin-right: 5px;">编辑</a>
                                <button type="button" class="btn btn-danger btn-sm" 
                                        onclick="confirmDeleteLink(<?php echo $link['id']; ?>, '<?php echo htmlspecialchars($link['short_code']); ?>')">
                                    删除
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- 分页 -->
            <?php if ($pagination['total_pages'] > 1): ?>
            <div class="pagination">
                <?php if ($pagination['has_prev']): ?>
                <a href="?page=<?php echo $pagination['current_page'] - 1; ?>">上一页</a>
                <?php endif; ?>
                
                <?php for ($i = 1; $i <= $pagination['total_pages']; $i++): ?>
                    <?php if ($i == $pagination['current_page']): ?>
                    <span class="current"><?php echo $i; ?></span>
                    <?php else: ?>
                    <a href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                
                <?php if ($pagination['has_next']): ?>
                <a href="?page=<?php echo $pagination['current_page'] + 1; ?>">下一页</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
        
        <!-- 热门链接 -->
        <?php if (!empty($stats['popular_links'])): ?>
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">热门链接排行</h2>
            </div>
            
            <div class="table-container">
                <table class="table">
                    <thead>
                        <tr>
                            <th>排名</th>
                            <th>短链接</th>
                            <th>原始链接</th>
                            <th>标题</th>
                            <th>点击数</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stats['popular_links'] as $index => $link): ?>
                        <tr>
                            <td><?php echo $index + 1; ?></td>
                            <td>
                                <span class="short-link"><?php echo htmlspecialchars($link['short_code']); ?></span>
                            </td>
                            <td>
                                <div class="link-url" title="<?php echo htmlspecialchars($link['original_url']); ?>">
                                    <?php echo htmlspecialchars($link['original_url']); ?>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($link['title'] ?: '无标题'); ?></td>
                            <td><?php echo formatNumber($link['clicks']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <script>
        // 显示弹窗提示
        function showToast(message, type = 'success') {
            // 移除已存在的弹窗
            const existingToast = document.querySelector('.toast');
            if (existingToast) {
                existingToast.remove();
            }
            
            // 创建新弹窗
            const toast = document.createElement('div');
            toast.className = `toast ${type}`;
            toast.textContent = message;
            document.body.appendChild(toast);
            
            // 显示弹窗
            setTimeout(() => toast.classList.add('show'), 100);
            
            // 3秒后隐藏弹窗
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }
        
        // 显示确认对话框
        function showConfirmDialog(title, message, onConfirm) {
            // 移除已存在的对话框
            const existingModal = document.querySelector('.modal-overlay');
            if (existingModal) {
                existingModal.remove();
            }
            
            // 创建对话框HTML
            const modalHTML = `
                <div class="modal-overlay">
                    <div class="modal">
                        <div class="modal-title">${title}</div>
                        <div class="modal-content">${message}</div>
                        <div class="modal-actions">
                            <button class="btn btn-secondary" onclick="hideConfirmDialog()">取消</button>
                            <button class="btn btn-danger" onclick="confirmAction()">确定</button>
                        </div>
                    </div>
                </div>
            `;
            
            document.body.insertAdjacentHTML('beforeend', modalHTML);
            
            // 显示对话框
            const modal = document.querySelector('.modal-overlay');
            setTimeout(() => modal.classList.add('show'), 10);
            
            // 保存确认回调
            window.currentConfirmCallback = onConfirm;
        }
        
        // 隐藏确认对话框
        function hideConfirmDialog() {
            const modal = document.querySelector('.modal-overlay');
            if (modal) {
                modal.classList.remove('show');
                setTimeout(() => modal.remove(), 300);
            }
            window.currentConfirmCallback = null;
        }
        
        // 执行确认操作
        function confirmAction() {
            if (window.currentConfirmCallback) {
                window.currentConfirmCallback();
            }
            hideConfirmDialog();
        }
        
        // 确认删除链接
        function confirmDeleteLink(linkId, shortCode) {
            showConfirmDialog(
                '确认删除',
                `确定要删除短链接 "${shortCode}" 吗？<br><br>此操作不可恢复！`,
                function() {
                    // 创建并提交删除表单
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.innerHTML = `
                        <input type="hidden" name="link_id" value="${linkId}">
                        <input type="hidden" name="delete_link" value="1">
                    `;
                    document.body.appendChild(form);
                    form.submit();
                }
            );
        }
        
        // 点击对话框外部关闭
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('modal-overlay')) {
                hideConfirmDialog();
            }
        });
        
        // 显示成功/错误消息
        <?php if (isset($success_message)): ?>
        document.addEventListener('DOMContentLoaded', function() {
            showToast('<?php echo addslashes($success_message); ?>');
        });
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
        document.addEventListener('DOMContentLoaded', function() {
            showToast('<?php echo addslashes($error_message); ?>', 'error');
        });
        <?php endif; ?>
    </script>
</body>
</html>
