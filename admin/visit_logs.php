<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';

// 检查登录状态
requireLogin();

$db = new Database();


// 获取当前主题设置和背景图
$theme = $db->getSetting('theme', 'light');
$admin_background_image = $db->getSetting('admin_background_image', '');

// 分页参数
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 20;
$offset = ($page - 1) * $per_page;

// 筛选参数
$link_id = $_GET['link_id'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$ip_filter = $_GET['ip_filter'] ?? '';
$referer_filter = $_GET['referer_filter'] ?? '';

// 构建查询条件
$where_conditions = [];
$params = [];

if (!empty($link_id)) {
    $where_conditions[] = "s.link_id = ?";
    $params[] = $link_id;
}

if (!empty($date_from)) {
    $where_conditions[] = "DATE(s.visited_at) >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $where_conditions[] = "DATE(s.visited_at) <= ?";
    $params[] = $date_to;
}

if (!empty($ip_filter)) {
    $where_conditions[] = "s.ip_address LIKE ?";
    $params[] = "%$ip_filter%";
}

if (!empty($referer_filter)) {
    $where_conditions[] = "s.referer LIKE ?";
    $params[] = "%$referer_filter%";
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// 获取访问记录
$sql = "
    SELECT s.*, l.short_code, l.original_url, l.title 
    FROM stats s 
    LEFT JOIN links l ON s.link_id = l.id 
    $where_clause
    ORDER BY s.visited_at DESC 
    LIMIT ? OFFSET ?
";
$params[] = $per_page;
$params[] = $offset;

$stmt = $db->pdo->prepare($sql);
$stmt->execute($params);
$visits = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 获取总记录数
$count_sql = "
    SELECT COUNT(*) 
    FROM stats s 
    LEFT JOIN links l ON s.link_id = l.id 
    $where_clause
";
$count_params = array_slice($params, 0, -2); // 移除 LIMIT 和 OFFSET 参数
$stmt = $db->pdo->prepare($count_sql);
$stmt->execute($count_params);
$total_visits = $stmt->fetchColumn();
$total_pages = ceil($total_visits / $per_page);

// 获取所有链接用于筛选
$all_links = $db->getAllLinks(1000);

// 获取统计数据
$stats_sql = "
    SELECT 
        COUNT(*) as total_visits,
        COUNT(DISTINCT s.ip_address) as unique_visitors,
        COUNT(DISTINCT s.link_id) as visited_links,
        COUNT(CASE WHEN DATE(s.visited_at) = DATE('now') THEN 1 END) as today_visits
    FROM stats s
    LEFT JOIN links l ON s.link_id = l.id
    $where_clause
";
$stmt = $db->pdo->prepare($stats_sql);
$stmt->execute($count_params);
$summary_stats = $stmt->fetch(PDO::FETCH_ASSOC);

// 设备类型统计
function getDeviceType($user_agent) {
    if (empty($user_agent)) return '未知';
    
    if (preg_match('/Mobile|Android|iPhone|iPad|iPod|BlackBerry|Windows Phone/i', $user_agent)) {
        if (preg_match('/iPad/i', $user_agent)) return '平板';
        return '手机';
    }
    return '桌面';
}

// 浏览器统计
function getBrowserName($user_agent) {
    if (empty($user_agent)) return '未知';
    
    $browsers = [
        'Chrome' => '/Chrome\/[\d.]+/i',
        'Firefox' => '/Firefox\/[\d.]+/i',
        'Safari' => '/Version\/[\d.]+.*Safari/i',
        'Edge' => '/Edg\/[\d.]+/i',
        'Opera' => '/OPR\/[\d.]+/i',
        'Internet Explorer' => '/MSIE [\d.]+/i'
    ];
    
    foreach ($browsers as $name => $pattern) {
        if (preg_match($pattern, $user_agent)) {
            return $name;
        }
    }
    
    return '其他';
}

// 操作系统检测
function getOperatingSystem($user_agent) {
    if (empty($user_agent)) return '未知';
    
    $os_array = [
        'Windows 11' => '/Windows NT 10.0.*Win64.*x64/i',
        'Windows 10' => '/Windows NT 10.0/i',
        'Windows 8.1' => '/Windows NT 6.3/i',
        'Windows 8' => '/Windows NT 6.2/i',
        'Windows 7' => '/Windows NT 6.1/i',
        'macOS' => '/Mac OS X/i',
        'Linux' => '/Linux/i',
        'Android' => '/Android/i',
        'iOS' => '/iPhone|iPad|iPod/i'
    ];
    
    foreach ($os_array as $os => $pattern) {
        if (preg_match($pattern, $user_agent)) {
            return $os;
        }
    }
    
    return '其他';
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>访问统计 - <?php echo getSiteName(); ?></title>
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
        
        .filter-form {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .filter-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
        }
        
        .form-label {
            font-weight: 500;
            margin-bottom: 5px;
            color: #333;
        }
        
        .form-control {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 2px rgba(102, 126, 234, 0.2);
        }
        
        .filter-actions {
            display: flex;
            gap: 10px;
        }
        
        .visit-item {
            display: flex;
            align-items: flex-start;
            padding: 15px;
            border-bottom: 1px solid #f1f3f4;
            transition: background-color 0.2s;
        }
        
        .visit-item:hover {
            background-color: #f8f9fa;
        }
        
        .visit-item:last-child {
            border-bottom: none;
        }
        
        .visit-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-size: 16px;
            flex-shrink: 0;
            background: #e3f2fd;
            color: #1976d2;
        }
        
        .visit-content {
            flex: 1;
        }
        
        .visit-link {
            font-weight: 600;
            color: #333;
            margin-bottom: 4px;
        }
        
        .visit-url {
            color: #666;
            font-size: 14px;
            margin-bottom: 8px;
            word-break: break-all;
        }
        
        .visit-meta {
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 10px;
            font-size: 12px;
            color: #999;
        }
        
        @media (max-width: 1200px) {
            .visit-meta {
                grid-template-columns: repeat(3, 1fr);
            }
        }
        
        .meta-item {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        .device-badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 500;
        }
        
        .device-mobile {
            background: #e8f5e8;
            color: #2e7d32;
        }
        
        .device-desktop {
            background: #e3f2fd;
            color: #1976d2;
        }
        
        .device-tablet {
            background: #fff3e0;
            color: #f57c00;
        }
        
        .device-unknown {
            background: #f5f5f5;
            color: #666;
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
        
        .dark-theme .section-header {
            border-bottom-color: #444;
        }
        
        .dark-theme .section-title {
            color: #f0f0f0;
        }
        
        .dark-theme .filter-form {
            background: #333;
        }
        
        .dark-theme .form-control {
            background: #2d2d2d;
            border-color: #444;
            color: #e0e0e0;
        }
        
        .dark-theme .visit-item {
            border-bottom-color: #333;
        }
        
        .dark-theme .visit-item:hover {
            background-color: #333;
        }
        
        .dark-theme .visit-link {
            color: #e0e0e0;
        }
        
        .dark-theme .visit-url {
            color: #b0b0b0;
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
            
            .filter-row {
                grid-template-columns: 1fr;
            }
            
            .filter-actions {
                flex-direction: column;
            }
            
            .visit-item {
                flex-direction: column;
                gap: 10px;
            }
            
            .visit-icon {
                align-self: flex-start;
                margin-right: 0;
            }
            
            .section-header {
                flex-direction: column;
                gap: 15px;
                align-items: stretch;
                text-align: center;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 15px;
            }
            
            .stat-card {
                padding: 20px 15px;
            }
            
            .stat-number {
                font-size: 24px;
            }
            
            .visit-meta {
                grid-template-columns: 1fr;
                gap: 8px;
            }
            
            .meta-item {
                justify-content: flex-start;
                padding: 4px 0;
                border-bottom: 1px solid #f0f0f0;
            }
            
            .meta-item:last-child {
                border-bottom: none;
            }
            
            .pagination {
                flex-wrap: wrap;
                gap: 5px;
            }
            
            .pagination a,
            .pagination span {
                padding: 10px 12px;
                min-width: 40px;
                text-align: center;
            }
        }
        
        @media (max-width: 480px) {
            .container {
                padding: 20px 15px;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .section {
                padding: 20px 15px;
            }
            
            .filter-row {
                gap: 10px;
            }
            
            .form-control {
                padding: 10px 12px;
                font-size: 16px; /* 防止iOS缩放 */
            }
            
            .visit-item {
                padding: 12px;
            }
            
            .visit-content {
                margin-left: 0;
            }
            
            .visit-link {
                font-size: 16px;
                margin-bottom: 8px;
            }
            
            .visit-url {
                font-size: 13px;
                margin-bottom: 10px;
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
            <a href="visit_logs.php" class="nav-item active">访问统计</a>
            <a href="logs.php" class="nav-item">操作日志</a>
            <a href="settings.php" class="nav-item">系统设置</a>
        </div>
    </nav>

    <div class="container">
        <!-- 统计概览 -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo number_format($summary_stats['total_visits']); ?></div>
                <div class="stat-label">总访问量</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo number_format($summary_stats['unique_visitors']); ?></div>
                <div class="stat-label">独立访客</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo number_format($summary_stats['visited_links']); ?></div>
                <div class="stat-label">访问链接数</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo number_format($summary_stats['today_visits']); ?></div>
                <div class="stat-label">今日访问</div>
            </div>
        </div>

        <div class="section">
            <div class="section-header">
                <h2 class="section-title">访问记录</h2>
                <div>
                    <a href="index.php" class="btn btn-secondary btn-sm">返回首页</a>
                </div>
            </div>
            
            <!-- 筛选表单 -->
            <form method="GET" class="filter-form">
                <div class="filter-row">
                    <div class="form-group">
                        <label class="form-label">选择链接</label>
                        <select name="link_id" class="form-control">
                            <option value="">全部链接</option>
                            <?php foreach ($all_links as $link): ?>
                            <option value="<?php echo $link['id']; ?>" <?php echo $link_id == $link['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($link['short_code']); ?> - <?php echo htmlspecialchars($link['title'] ?: $link['original_url']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">开始日期</label>
                        <input type="date" name="date_from" value="<?php echo htmlspecialchars($date_from); ?>" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">结束日期</label>
                        <input type="date" name="date_to" value="<?php echo htmlspecialchars($date_to); ?>" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">IP地址</label>
                        <input type="text" name="ip_filter" value="<?php echo htmlspecialchars($ip_filter); ?>" placeholder="输入IP地址" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">来源网站</label>
                        <input type="text" name="referer_filter" value="<?php echo htmlspecialchars($referer_filter); ?>" placeholder="输入来源网站" class="form-control">
                    </div>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">筛选</button>
                    <a href="visit_logs.php" class="btn btn-secondary">重置</a>
                </div>
            </form>
            
            <?php if (empty($visits)): ?>
            <div class="empty-state">
                <div class="icon">📊</div>
                <h3>暂无访问记录</h3>
                <p>没有找到符合条件的访问记录</p>
            </div>
            <?php else: ?>
            <div class="visits-list">
                <?php foreach ($visits as $visit): ?>
                <div class="visit-item">
                    <div class="visit-icon">
                        🔗
                    </div>
                    <div class="visit-content">
                        <div class="visit-link">
                            <?php echo htmlspecialchars($visit['short_code'] ?: '已删除链接'); ?>
                            <?php if ($visit['title']): ?>
                            - <?php echo htmlspecialchars($visit['title']); ?>
                            <?php endif; ?>
                        </div>
                        <div class="visit-url"><?php echo htmlspecialchars($visit['original_url'] ?: '链接已删除'); ?></div>
                        <div class="visit-meta">
                            <div class="meta-item">
                                🕒 <?php echo formatTime($visit['visited_at']); ?>
                            </div>
                            <div class="meta-item">
                                🌐 <?php echo htmlspecialchars($visit['ip_address']); ?>
                            </div>
                            <div class="meta-item">
                                💻 <?php echo getBrowserName($visit['user_agent']); ?>
                            </div>
                            <div class="meta-item">
                                🖥️ <?php echo getOperatingSystem($visit['user_agent']); ?>
                            </div>
                            <div class="meta-item">
                                <span class="device-badge device-<?php echo strtolower(getDeviceType($visit['user_agent'])); ?>">
                                    <?php echo getDeviceType($visit['user_agent']); ?>
                                </span>
                            </div>
                            <div class="meta-item">
                                🔗 来源: <?php 
                                if ($visit['referer']) {
                                    echo htmlspecialchars(parse_url($visit['referer'], PHP_URL_HOST) ?: $visit['referer']);
                                } else {
                                    echo '直接访问';
                                }
                                ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($page > 1): ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => 1])); ?>">首页</a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">上一页</a>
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
                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>"><?php echo $i; ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                
                <?php if ($page < $total_pages): ?>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">下一页</a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $total_pages])); ?>">末页</a>
                <?php else: ?>
                    <span class="disabled">下一页</span>
                    <span class="disabled">末页</span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    
</body>
</html>
