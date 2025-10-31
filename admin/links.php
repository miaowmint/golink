<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

// 检查登录状态
requireLogin();

$db = new Database();
$action = $_GET['action'] ?? 'list';
$success_message = '';
$error_message = '';

// 处理创建成功的提示消息
if (isset($_GET['created']) && $_GET['created'] == '1') {
    $success_message = '链接创建成功';
}

// 获取当前主题设置和背景图
$theme = $db->getSetting('theme', 'light');
$admin_background_image = $db->getSetting('admin_background_image', '');

// 处理编辑链接
if ($action === 'edit' && isset($_GET['id'])) {
    $link_id = (int)$_GET['id'];
    $link = $db->getLinkById($link_id);
    
    if (!$link) {
        $error_message = '链接不存在';
        $action = 'list';
    } elseif ($_POST) {
        $original_url = cleanInput($_POST['original_url'] ?? '');
        $short_code = cleanInput($_POST['short_code'] ?? '');
        $title = cleanInput($_POST['title'] ?? '');
        $description = cleanInput($_POST['description'] ?? '');
        $remark = cleanInput($_POST['remark'] ?? '');
        $expires_at = $_POST['expires_at'] ?? null;
        
        if (empty($original_url)) {
            $error_message = '请输入原始链接';
        } elseif (!isValidUrl($original_url)) {
            $error_message = '请输入有效的URL地址';
        } elseif ($short_code !== $link['short_code'] && $db->shortCodeExists($short_code)) {
            $error_message = '短码已存在，请使用其他短码';
        } else {
            if ($db->updateLink($link_id, $short_code, $original_url, $title, $description, $expires_at, $remark)) {
                $success_message = '链接更新成功';
                $link = $db->getLinkById($link_id); // 重新获取更新后的链接
                
                // 记录操作日志
                $user_id = $db->getUserIdByUsername($_SESSION['admin_username']);
                $db->logOperation($user_id, 'update_link', 'link', $link_id, '更新链接: ' . $short_code);
                
                // 编辑成功后返回列表页面
                header('Location: links.php');
                exit;
            } else {
                $error_message = '链接更新失败';
            }
        }
    }
}

// 处理创建链接
if ($action === 'create' && $_POST) {
    $original_url = cleanInput($_POST['original_url'] ?? '');
    $short_code = cleanInput($_POST['short_code'] ?? '');
    $title = cleanInput($_POST['title'] ?? '');
    $description = cleanInput($_POST['description'] ?? '');
    $remark = cleanInput($_POST['remark'] ?? '');
    $expires_at = $_POST['expires_at'] ?? null;
    
    if (empty($original_url)) {
        $error_message = '请输入原始链接';
    } elseif (!isValidUrl($original_url)) {
        $error_message = '请输入有效的URL地址';
    } else {
        // 如果没有指定短码，自动生成
        if (empty($short_code)) {
            do {
                $short_code = generateShortCode();
            } while ($db->shortCodeExists($short_code));
        } elseif ($db->shortCodeExists($short_code)) {
            $error_message = '短码已存在，请使用其他短码';
        }
        
        if (empty($error_message)) {
            if ($db->createLink($short_code, $original_url, $title, $description, $expires_at, $remark)) {
                $success_message = '链接创建成功';
                
                // 记录操作日志
                $user_id = $db->getUserIdByUsername($_SESSION['admin_username']);
                $db->logOperation($user_id, 'create_link', 'link', null, '创建链接: ' . $short_code);
                
                // 创建成功后重定向到列表页面
                header('Location: links.php?created=1');
                exit;
            } else {
                $error_message = '链接创建失败';
            }
        }
    }
}

// 处理批量导入
if ($action === 'bulk' && $_POST) {
    $raw = $_POST['urls'] ?? '';
    $lines = preg_split('/\r\n|\r|\n/', $raw);
    $results = [];
    $success_count = 0;
    $fail_count = 0;

    foreach ($lines as $idx => $line) {
        $url = trim($line);
        if ($url === '') {
            $results[] = ['line' => $idx + 1, 'url' => '', 'status' => 'skipped', 'message' => '空行，已跳过'];
            continue;
        }
        if (!isValidUrl($url)) {
            $results[] = ['line' => $idx + 1, 'url' => $url, 'status' => 'error', 'message' => 'URL格式无效'];
            $fail_count++;
            continue;
        }
        // 生成唯一短码（最多尝试10次）
        $short_code = '';
        $attempts = 0;
        do {
            $short_code = generateShortCode();
            $attempts++;
            if ($attempts > 10) break;
        } while ($db->shortCodeExists($short_code));
        if ($attempts > 10) {
            $results[] = ['line' => $idx + 1, 'url' => $url, 'status' => 'error', 'message' => '短码生成失败'];
            $fail_count++;
            continue;
        }

        try {
            $ok = $db->createLink($short_code, $url, '', '', null, '');
            if ($ok) {
                $success_count++;
                $results[] = ['line' => $idx + 1, 'url' => $url, 'status' => 'success', 'message' => '已创建: ' . $short_code];
                $user_id = $db->getUserIdByUsername($_SESSION['admin_username']);
                $db->logOperation($user_id, 'create_link', 'link', null, '批量创建链接: ' . $short_code);
            } else {
                $results[] = ['line' => $idx + 1, 'url' => $url, 'status' => 'error', 'message' => '数据库插入失败'];
                $fail_count++;
            }
        } catch (Exception $e) {
            $results[] = ['line' => $idx + 1, 'url' => $url, 'status' => 'error', 'message' => '异常: ' . $e->getMessage()];
            $fail_count++;
        }
    }

    $success_message = "批量导入完成：成功 {$success_count} 条，失败 {$fail_count} 条";
    $bulk_results = $results;
}

// 处理删除链接
if (isset($_POST['delete_link'])) {
    $link_id = (int)$_POST['link_id'];
    $link = $db->getLinkById($link_id);
    
    if ($db->deleteLink($link_id)) {
        $success_message = '链接删除成功';
        
        // 记录操作日志
        $user_id = $db->getUserIdByUsername($_SESSION['admin_username']);
        $db->logOperation($user_id, 'delete_link', 'link', $link_id, '删除链接: ' . ($link ? $link['short_code'] : $link_id));
    } else {
        $error_message = '链接删除失败';
    }
}

// 处理启用/禁用链接
if (isset($_POST['toggle_link_status'])) {
    $link_id = (int)$_POST['link_id'];
    $new_status = (int)$_POST['new_status'];
    $link = $db->getLinkById($link_id);
    
    if ($link) {
        if ($db->updateLinkStatus($link_id, $new_status)) {
            $status_text = $new_status ? '启用' : '禁用';
            $success_message = "链接{$status_text}成功";
            
            // 记录操作日志
            $user_id = $db->getUserIdByUsername($_SESSION['admin_username']);
            $db->logOperation($user_id, 'toggle_link_status', 'link', $link_id, "{$status_text}链接: " . $link['short_code']);
        } else {
            $error_message = '操作失败';
        }
    } else {
        $error_message = '链接不存在';
    }
}

// 分页参数
$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 15;
$total_links = $db->getTotalLinks();
$pagination = paginate($total_links, $per_page, $page);

// 获取链接列表
$links = $db->getAllLinks($per_page, $pagination['offset']);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>链接管理 - <?php echo getSiteName(); ?></title>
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
        
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group.full-width {
            grid-column: 1 / -1;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
        }
        
        input[type="text"],
        input[type="url"],
        input[type="datetime-local"],
        textarea {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e1e5e9;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }
        
        input:focus,
        textarea:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        textarea {
            resize: vertical;
            min-height: 80px;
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
        
        /* 两行布局样式 */
        .link-row-main {
            border-bottom: none;
        }
        
        .link-row-detail {
            border-top: none;
            background: #f8f9fa;
        }
        
        .link-row-detail td {
            padding: 8px 12px;
            font-size: 12px;
            color: #666;
        }
        
        .detail-content {
            display: flex;
            gap: 20px;
        }
        
        .detail-item {
            flex: 1;
        }
        
        .detail-label {
            font-weight: 500;
            color: #495057;
            margin-right: 5px;
        }
        
        .link-url {
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        
        .link-description {
            max-width: 150px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        
        .short-code-cell {
            min-width: 120px;
            max-width: 150px;
        }
        
        .title-cell {
            max-width: 120px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        
        .clicks-cell {
            min-width: 60px;
            text-align: center;
        }
        
        .status-cell {
            min-width: 70px;
            text-align: center;
        }
        
        .time-cell {
            min-width: 100px;
            font-size: 12px;
        }
        
        .actions-cell {
            min-width: 180px;
            text-align: center;
        }
        
        .short-link {
            color: #667eea;
            font-weight: 500;
            font-family: 'Courier New', monospace;
        }
        
        .copy-btn {
            background: #28a745;
            color: white;
            border: none;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            cursor: pointer;
            margin-left: 8px;
        }
        
        .copy-btn:hover {
            background: #218838;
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
        
        .status-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-expired {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-disabled {
            background: #f8f9fa;
            color: #6c757d;
            border: 1px solid #dee2e6;
        }
        
        .btn-warning {
            background: #ffc107;
            color: #212529;
        }
        
        .btn-warning:hover {
            background: #e0a800;
        }
        
        .btn-success {
            background: #28a745;
            color: white;
        }
        
        .btn-success:hover {
            background: #218838;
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
        
        .dark-theme .section {
            background: #2d2d2d;
            color: #e0e0e0;
        }
        
        .dark-theme .section-header {
            border-bottom-color: #444;
        }
        
        .dark-theme .section-title {
            color: #f0f0f0;
        }
        
        .dark-theme label {
            color: #e0e0e0;
        }
        
        .dark-theme input[type="text"],
        .dark-theme input[type="url"],
        .dark-theme input[type="datetime-local"],
        .dark-theme textarea {
            background: #3d3d3d;
            border-color: #555;
            color: #e0e0e0;
        }
        
        .dark-theme input:focus,
        .dark-theme textarea:focus {
            background: #4d4d4d;
            border-color: #667eea;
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
        
        .dark-theme .link-row-detail {
            background: #3a3a3a;
        }
        
        .dark-theme .link-row-detail td {
            color: #b0b0b0;
        }
        
        .dark-theme .detail-label {
            color: #e0e0e0;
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
            z-index: 1000;
            transform: translateX(400px);
            transition: transform 0.3s ease;
            font-weight: 500;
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
        
        /* 移动端卡片布局 */
        .mobile-cards {
            display: none;
        }
        
        .mobile-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            border-left: 4px solid #667eea;
        }
        
        .dark-theme .mobile-card {
            background: #2d2d2d;
            border-left-color: #667eea;
        }
        
        .mobile-card-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .mobile-card-code {
            font-family: 'Courier New', monospace;
            font-weight: bold;
            color: #667eea;
            font-size: 16px;
            word-break: break-all;
        }
        
        .mobile-card-status {
            flex-shrink: 0;
        }
        
        .mobile-card-info {
            margin-bottom: 15px;
        }
        
        .mobile-card-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
            flex-wrap: wrap;
            gap: 5px;
        }
        
        .mobile-card-label {
            font-weight: 500;
            color: #666;
            font-size: 13px;
            min-width: 60px;
        }
        
        .dark-theme .mobile-card-label {
            color: #b0b0b0;
        }
        
        .mobile-card-value {
            flex: 1;
            text-align: right;
            word-break: break-all;
            font-size: 14px;
        }
        
        .mobile-card-url {
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            direction: rtl;
            text-align: left;
        }
        
        .mobile-card-description {
            background: #f8f9fa;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 15px;
            border-left: 3px solid #dee2e6;
        }
        
        .dark-theme .mobile-card-description {
            background: #3a3a3a;
            border-left-color: #555;
        }
        
        .mobile-card-desc-item {
            margin-bottom: 8px;
        }
        
        .mobile-card-desc-item:last-child {
            margin-bottom: 0;
        }
        
        .mobile-card-desc-label {
            font-weight: 500;
            color: #495057;
            font-size: 12px;
            display: block;
            margin-bottom: 4px;
        }
        
        .dark-theme .mobile-card-desc-label {
            color: #e0e0e0;
        }
        
        .mobile-card-desc-content {
            font-size: 13px;
            line-height: 1.4;
            color: #666;
            word-wrap: break-word;
        }
        
        .dark-theme .mobile-card-desc-content {
            color: #b0b0b0;
        }
        
        .mobile-card-desc-content.truncated {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        
        .mobile-card-expand-btn {
            background: none;
            border: none;
            color: #667eea;
            font-size: 12px;
            cursor: pointer;
            padding: 0;
            margin-top: 4px;
            text-decoration: underline;
        }
        
        .mobile-card-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            justify-content: flex-start;
        }
        
        .mobile-card-actions .btn {
            flex: 1;
            min-width: 70px;
            text-align: center;
            font-size: 12px;
            padding: 8px 12px;
        }
        
        .mobile-copy-btn {
            background: #28a745;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12px;
            cursor: pointer;
            flex: 1;
            min-width: 60px;
        }
        
        .mobile-copy-btn:hover {
            background: #218838;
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
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .section-header {
                flex-direction: column;
                gap: 15px;
                align-items: stretch;
                text-align: center;
            }
            
            /* 隐藏桌面表格，显示移动端卡片 */
            .table:not(.results-table) {
                display: none;
            }
            .table.results-table { display: table; font-size: 13px; }
            .table-container { overflow-x: auto; -webkit-overflow-scrolling: touch; }
            
            .mobile-cards {
                display: block;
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
            
            .modal {
                width: 95%;
                margin: 20px;
            }
            
            .toast {
                right: 10px;
                left: 10px;
                transform: translateY(-100px);
            }
            
            .toast.show {
                transform: translateY(0);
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
            <a href="index.php" class="nav-item">仪表盘</a>
            <a href="links.php" class="nav-item active">链接管理</a>
            <a href="visit_logs.php" class="nav-item">访问统计</a>
            <a href="logs.php" class="nav-item">操作日志</a>
            <a href="settings.php" class="nav-item">系统设置</a>
        </div>
    </nav>
    
    <div class="container">
        <?php if ($success_message): ?>
        <div class="alert alert-success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
        <div class="alert alert-danger"><?php echo $error_message; ?></div>
        <?php endif; ?>
        
        <?php if ($action === 'create'): ?>
        <!-- 创建链接表单 -->
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">创建新链接</h2>
                <a href="links.php" class="btn btn-secondary">返回列表</a>
            </div>
            
            <form method="POST" action="">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="original_url">原始链接 *</label>
                        <input type="url" id="original_url" name="original_url" required 
                               placeholder="https://example.com"
                               value="<?php echo htmlspecialchars($_POST['original_url'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="short_code">自定义短码（可选）</label>
                        <input type="text" id="short_code" name="short_code" 
                               placeholder="留空自动生成"
                               pattern="[a-zA-Z0-9]+"
                               title="只能包含字母和数字"
                               value="<?php echo htmlspecialchars($_POST['short_code'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="title">标题（可选）</label>
                        <input type="text" id="title" name="title" 
                               placeholder="链接标题"
                               value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="expires_at">过期时间（可选）</label>
                        <input type="datetime-local" id="expires_at" name="expires_at"
                               value="<?php echo $_POST['expires_at'] ?? ''; ?>">
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="description">描述（可选）</label>
                        <textarea id="description" name="description" 
                                  placeholder="在中间页显示的描述信息"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="remark">备注（可选）</label>
                        <textarea id="remark" name="remark" 
                                  placeholder="管理员备注信息，仅在管理界面显示"><?php echo htmlspecialchars($_POST['remark'] ?? ''); ?></textarea>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">创建链接</button>
                <a href="links.php" class="btn btn-secondary">取消</a>
            </form>
        </div>
        
        <?php elseif ($action === 'bulk'): ?>
        <!-- 批量导入表单 -->
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">批量导入短链接</h2>
                <a href="links.php" class="btn btn-secondary">返回列表</a>
            </div>
            <form method="POST" action="?action=bulk">
                <div class="form-group full-width">
                    <label for="urls">每行一个URL</label>
                    <textarea id="urls" name="urls" placeholder="https://example.com/page1\nhttps://example.com/page2" style="min-height:200px;"><?php echo htmlspecialchars($_POST['urls'] ?? ''); ?></textarea>
                </div>
                <button type="submit" class="btn btn-primary">开始导入</button>
                <a href="links.php" class="btn btn-secondary">取消</a>
            </form>
        </div>

        <?php if (isset($bulk_results)): ?>
        <script>
            // 提交后自动滚动到结果区域，移动端更友好
            document.addEventListener('DOMContentLoaded', function () {
                const results = document.getElementById('bulk-results');
                if (results) {
                    results.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        </script>
        <div class="section" id="bulk-results">
            <div class="section-header">
                <h2 class="section-title">导入结果</h2>
            </div>
            <div class="table-container">
                <table class="table results-table">
                    <thead>
                        <tr>
                            <th>行号</th>
                            <th>URL</th>
                            <th>状态</th>
                            <th>信息</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bulk_results as $row): ?>
                        <tr>
                            <td><?php echo (int)$row['line']; ?></td>
                            <td><div class="link-url" title="<?php echo htmlspecialchars($row['url']); ?>"><?php echo htmlspecialchars($row['url']); ?></div></td>
                            <td><?php echo htmlspecialchars($row['status']); ?></td>
                            <td><?php echo htmlspecialchars($row['message']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php elseif ($action === 'edit' && isset($link)): ?>
        <!-- 编辑链接表单 -->
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">编辑链接</h2>
                <a href="links.php" class="btn btn-secondary">返回列表</a>
            </div>
            
            <form method="POST" action="">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="original_url">原始链接 *</label>
                        <input type="url" id="original_url" name="original_url" required 
                               placeholder="https://example.com"
                               value="<?php echo htmlspecialchars($_POST['original_url'] ?? $link['original_url']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="short_code">短码 *</label>
                        <input type="text" id="short_code" name="short_code" required
                               pattern="[a-zA-Z0-9]+"
                               title="只能包含字母和数字"
                               value="<?php echo htmlspecialchars($_POST['short_code'] ?? $link['short_code']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="title">标题（可选）</label>
                        <input type="text" id="title" name="title" 
                               placeholder="链接标题"
                               value="<?php echo htmlspecialchars($_POST['title'] ?? $link['title']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="expires_at">过期时间（可选）</label>
                        <input type="datetime-local" id="expires_at" name="expires_at"
                               value="<?php echo $_POST['expires_at'] ?? ($link['expires_at'] ? date('Y-m-d\TH:i', strtotime($link['expires_at'])) : ''); ?>">
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="description">描述（可选）</label>
                        <textarea id="description" name="description" 
                                  placeholder="在中间页显示的描述信息"><?php echo htmlspecialchars($_POST['description'] ?? $link['description']); ?></textarea>
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="remark">备注（可选）</label>
                        <textarea id="remark" name="remark" 
                                  placeholder="管理员备注信息，仅在管理界面显示"><?php echo htmlspecialchars($_POST['remark'] ?? ($link['remark'] ?? '')); ?></textarea>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">保存修改</button>
                <a href="links.php" class="btn btn-secondary">取消</a>
            </form>
        </div>
        
        <?php else: ?>
        <!-- 链接列表 -->
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">链接管理 (共 <?php echo $total_links; ?> 个)</h2>
                <div>
                    <a href="links.php?action=create" class="btn btn-primary">创建新链接</a>
                    <a href="links.php?action=bulk" class="btn btn-secondary" style="margin-left:10px;">批量导入</a>
                </div>
            </div>
            
            <?php if (empty($links)): ?>
            <div style="text-align: center; padding: 60px; color: #666;">
                <svg width="64" height="64" viewBox="0 0 24 24" fill="#ccc" style="margin-bottom: 20px;">
                    <path d="M3.9,12C3.9,10.29 5.29,8.9 7,8.9H11V7H7A5,5 0 0,0 2,12A5,5 0 0,0 7,17H11V15.1H7C5.29,15.1 3.9,13.71 3.9,12M8,13H16V11H8V13M17,7H13V8.9H17C18.71,8.9 20.1,10.29 20.1,12C20.1,13.71 18.71,15.1 17,15.1H13V17H17A5,5 0 0,0 22,12A5,5 0 0,0 17,7Z" />
                </svg>
                <h3>暂无链接</h3>
                <p>点击上方按钮创建您的第一个短链接</p>
            </div>
            <?php else: ?>
            <!-- 桌面端表格布局 -->
            <table class="table">
                <thead>
                    <tr>
                        <th class="short-code-cell">短链接</th>
                        <th>原始链接</th>
                        <th class="title-cell">标题</th>
                        <th class="clicks-cell">点击数</th>
                        <th class="status-cell">状态</th>
                        <th class="time-cell">创建时间</th>
                        <th class="actions-cell">操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($links as $link): ?>
                    <?php 
                    $is_expired = $link['expires_at'] && strtotime($link['expires_at']) < time();
                    $full_url = SITE_URL . '/' . $link['short_code'];
                    ?>
                    <!-- 第一行：主要信息 -->
                    <tr class="link-row-main">
                        <td class="short-code-cell">
                            <span class="short-link"><?php echo htmlspecialchars($link['short_code']); ?></span>
                            <button class="copy-btn" onclick="copyToClipboard('<?php echo $full_url; ?>')">复制</button>
                        </td>
                        <td>
                            <div class="link-url" title="<?php echo htmlspecialchars($link['original_url']); ?>">
                                <?php echo htmlspecialchars($link['original_url']); ?>
                            </div>
                        </td>
                        <td class="title-cell" title="<?php echo htmlspecialchars($link['title'] ?: '无标题'); ?>">
                            <?php echo htmlspecialchars($link['title'] ?: '无标题'); ?>
                        </td>
                        <td class="clicks-cell"><?php echo formatNumber($link['clicks']); ?></td>
                        <td class="status-cell">
                            <?php if ($is_expired): ?>
                                <span class="status-badge status-expired">已过期</span>
                            <?php elseif ($link['is_active']): ?>
                                <span class="status-badge status-active">已启用</span>
                            <?php else: ?>
                                <span class="status-badge status-disabled">已禁用</span>
                            <?php endif; ?>
                        </td>
                        <td class="time-cell"><?php echo formatTime($link['created_at']); ?></td>
                        <td class="actions-cell">
                            <a href="links.php?action=edit&id=<?php echo $link['id']; ?>" class="btn btn-primary btn-sm">编辑</a>
                            <?php if (!$is_expired): ?>
                                <?php if ($link['is_active']): ?>
                                    <button type="button" class="btn btn-warning btn-sm" 
                                            onclick="toggleLinkStatus(<?php echo $link['id']; ?>, 0, '<?php echo htmlspecialchars($link['short_code']); ?>')">
                                        禁用
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-success btn-sm" 
                                            onclick="toggleLinkStatus(<?php echo $link['id']; ?>, 1, '<?php echo htmlspecialchars($link['short_code']); ?>')">
                                        启用
                                    </button>
                                <?php endif; ?>
                            <?php endif; ?>
                            <a href="<?php echo $full_url; ?>" target="_blank" class="btn btn-sm btn-secondary">访问</a>
                            <button type="button" class="btn btn-danger btn-sm" 
                                    onclick="confirmDeleteLink(<?php echo $link['id']; ?>, '<?php echo htmlspecialchars($link['short_code']); ?>')">
                                删除
                            </button>
                        </td>
                    </tr>
                    <!-- 第二行：描述和备注 -->
                    <tr class="link-row-detail">
                        <td colspan="7">
                            <div class="detail-content">
                                <div class="detail-item">
                                    <span class="detail-label">描述:</span>
                                    <span><?php echo htmlspecialchars($link['description'] ?: '无描述'); ?></span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">备注:</span>
                                    <span><?php echo htmlspecialchars(($link['remark'] ?? '') ?: '无备注'); ?></span>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <!-- 移动端卡片布局 -->
            <div class="mobile-cards">
                <?php foreach ($links as $link): ?>
                <?php 
                $is_expired = $link['expires_at'] && strtotime($link['expires_at']) < time();
                $full_url = SITE_URL . '/' . $link['short_code'];
                $description = $link['description'] ?: '无描述';
                $remark = ($link['remark'] ?? '') ?: '无备注';
                ?>
                <div class="mobile-card">
                    <div class="mobile-card-header">
                        <div class="mobile-card-code"><?php echo htmlspecialchars($link['short_code']); ?></div>
                        <div class="mobile-card-status">
                            <?php if ($is_expired): ?>
                                <span class="status-badge status-expired">已过期</span>
                            <?php elseif ($link['is_active']): ?>
                                <span class="status-badge status-active">已启用</span>
                            <?php else: ?>
                                <span class="status-badge status-disabled">已禁用</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="mobile-card-info">
                        <div class="mobile-card-row">
                            <span class="mobile-card-label">原始链接:</span>
                            <span class="mobile-card-value mobile-card-url" title="<?php echo htmlspecialchars($link['original_url']); ?>">
                                <?php echo htmlspecialchars($link['original_url']); ?>
                            </span>
                        </div>
                        <div class="mobile-card-row">
                            <span class="mobile-card-label">标题:</span>
                            <span class="mobile-card-value"><?php echo htmlspecialchars($link['title'] ?: '无标题'); ?></span>
                        </div>
                        <div class="mobile-card-row">
                            <span class="mobile-card-label">点击数:</span>
                            <span class="mobile-card-value"><?php echo formatNumber($link['clicks']); ?></span>
                        </div>
                        <div class="mobile-card-row">
                            <span class="mobile-card-label">创建时间:</span>
                            <span class="mobile-card-value"><?php echo formatTime($link['created_at']); ?></span>
                        </div>
                    </div>
                    
                    <?php if ($description !== '无描述' || $remark !== '无备注'): ?>
                    <div class="mobile-card-description">
                        <?php if ($description !== '无描述'): ?>
                        <div class="mobile-card-desc-item">
                            <div class="mobile-card-desc-label">描述:</div>
                            <div class="mobile-card-desc-content <?php echo strlen($description) > 50 ? 'truncated' : ''; ?>" 
                                 data-full-text="<?php echo htmlspecialchars($description); ?>">
                                <?php echo htmlspecialchars(strlen($description) > 50 ? substr($description, 0, 50) . '...' : $description); ?>
                            </div>
                            <?php if (strlen($description) > 50): ?>
                            <button class="mobile-card-expand-btn" onclick="toggleMobileText(this)">展开</button>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($remark !== '无备注'): ?>
                        <div class="mobile-card-desc-item">
                            <div class="mobile-card-desc-label">备注:</div>
                            <div class="mobile-card-desc-content <?php echo strlen($remark) > 50 ? 'truncated' : ''; ?>" 
                                 data-full-text="<?php echo htmlspecialchars($remark); ?>">
                                <?php echo htmlspecialchars(strlen($remark) > 50 ? substr($remark, 0, 50) . '...' : $remark); ?>
                            </div>
                            <?php if (strlen($remark) > 50): ?>
                            <button class="mobile-card-expand-btn" onclick="toggleMobileText(this)">展开</button>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <div class="mobile-card-actions">
                        <button class="mobile-copy-btn" onclick="copyToClipboard('<?php echo $full_url; ?>')">复制链接</button>
                        <a href="links.php?action=edit&id=<?php echo $link['id']; ?>" class="btn btn-primary btn-sm">编辑</a>
                        <?php if (!$is_expired): ?>
                            <?php if ($link['is_active']): ?>
                                <button type="button" class="btn btn-warning btn-sm" 
                                        onclick="toggleLinkStatus(<?php echo $link['id']; ?>, 0, '<?php echo htmlspecialchars($link['short_code']); ?>')">
                                    禁用
                                </button>
                            <?php else: ?>
                                <button type="button" class="btn btn-success btn-sm" 
                                        onclick="toggleLinkStatus(<?php echo $link['id']; ?>, 1, '<?php echo htmlspecialchars($link['short_code']); ?>')">
                                    启用
                                </button>
                            <?php endif; ?>
                        <?php endif; ?>
                        <a href="<?php echo $full_url; ?>" target="_blank" class="btn btn-sm btn-secondary">访问</a>
                        <button type="button" class="btn btn-danger btn-sm" 
                                onclick="confirmDeleteLink(<?php echo $link['id']; ?>, '<?php echo htmlspecialchars($link['short_code']); ?>')">
                            删除
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <!-- 分页 -->
            <?php if ($pagination['total_pages'] > 1): ?>
            <div class="pagination">
                <?php if ($pagination['has_prev']): ?>
                <a href="?page=<?php echo $pagination['current_page'] - 1; ?>">上一页</a>
                <?php endif; ?>
                
                <?php 
                $start = max(1, $pagination['current_page'] - 2);
                $end = min($pagination['total_pages'], $pagination['current_page'] + 2);
                ?>
                
                <?php if ($start > 1): ?>
                <a href="?page=1">1</a>
                <?php if ($start > 2): ?>
                <span>...</span>
                <?php endif; ?>
                <?php endif; ?>
                
                <?php for ($i = $start; $i <= $end; $i++): ?>
                    <?php if ($i == $pagination['current_page']): ?>
                    <span class="current"><?php echo $i; ?></span>
                    <?php else: ?>
                    <a href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
                
                <?php if ($end < $pagination['total_pages']): ?>
                <?php if ($end < $pagination['total_pages'] - 1): ?>
                <span>...</span>
                <?php endif; ?>
                <a href="?page=<?php echo $pagination['total_pages']; ?>"><?php echo $pagination['total_pages']; ?></a>
                <?php endif; ?>
                
                <?php if ($pagination['has_next']): ?>
                <a href="?page=<?php echo $pagination['current_page'] + 1; ?>">下一页</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php endif; ?>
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
        
        // 复制到剪贴板
        function copyToClipboard(text) {
            const btn = event.target;
            
            // 优先尝试现代API
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function() {
                    console.log('现代API复制成功');
                    showToast('链接已复制到剪贴板');
                    updateCopyButton(btn, true);
                }).catch(function(err) {
                    console.log('现代API复制失败，尝试传统方法:', err);
                    fallbackCopy(text, btn);
                });
            } else {
                console.log('现代API不可用，使用传统方法');
                fallbackCopy(text, btn);
            }
        }
        
        // 传统复制方法
        function fallbackCopy(text, btn) {
            const textArea = document.createElement('textarea');
            textArea.value = text;
            textArea.style.position = 'fixed';
            textArea.style.left = '-999999px';
            textArea.style.top = '-999999px';
            textArea.style.opacity = '0';
            document.body.appendChild(textArea);
            textArea.focus();
            textArea.select();
            
            try {
                const successful = document.execCommand('copy');
                console.log('execCommand copy result:', successful);
                
                // 直接信任execCommand的返回值
                if (successful) {
                    showToast('链接已复制到剪贴板');
                    updateCopyButton(btn, true);
                } else {
                    showToast('复制失败，请手动复制', 'error');
                    updateCopyButton(btn, false);
                }
                
            } catch (err) {
                console.error('传统复制方法失败:', err);
                showToast('复制失败，请手动复制', 'error');
                updateCopyButton(btn, false);
            } finally {
                document.body.removeChild(textArea);
            }
        }
        
        // 更新复制按钮状态
        function updateCopyButton(btn, success) {
            const originalText = btn.textContent;
            const originalBg = btn.style.background;
            
            if (success) {
                btn.textContent = '已复制';
                btn.style.background = '#28a745';
            } else {
                btn.textContent = '复制失败';
                btn.style.background = '#dc3545';
            }
            
            setTimeout(function() {
                btn.textContent = originalText;
                btn.style.background = originalBg;
            }, 2000);
        }
        
        // 自动生成短码
        // 自动生成短码
        document.getElementById('original_url')?.addEventListener('blur', function() {
            const shortCodeInput = document.getElementById('short_code');
            const titleInput = document.getElementById('title');
            
            if (shortCodeInput && !shortCodeInput.value && this.value) {
                // 尝试从URL中提取标题
                if (titleInput && !titleInput.value) {
                    try {
                        const url = new URL(this.value);
                        const domain = url.hostname.replace('www.', '');
                        titleInput.value = domain;
                    } catch (e) {
                        // 忽略错误
                    }
                }
            }
        });
        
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
        
        // 切换链接状态
        function toggleLinkStatus(linkId, newStatus, shortCode) {
            const action = newStatus ? '启用' : '禁用';
            const statusText = newStatus ? '启用后，用户可以正常访问此短链接' : '禁用后，用户将无法访问此短链接';
            
            showConfirmDialog(
                `确认${action}`,
                `确定要${action}短链接 "${shortCode}" 吗？<br><br>${statusText}`,
                function() {
                    // 创建并提交状态切换表单
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.innerHTML = `
                        <input type="hidden" name="link_id" value="${linkId}">
                        <input type="hidden" name="new_status" value="${newStatus}">
                        <input type="hidden" name="toggle_link_status" value="1">
                    `;
                    document.body.appendChild(form);
                    form.submit();
                }
            );
        }
        
        // 表单验证（仅在创建/编辑表单存在时启用）
        document.querySelector('form')?.addEventListener('submit', function(e) {
            const originalUrlInput = document.getElementById('original_url');
            // 如果不存在创建/编辑表单的原始链接输入框，跳过验证（例如批量导入表单）
            if (!originalUrlInput) {
                return;
            }

            const originalUrl = originalUrlInput.value;
            const shortCode = document.getElementById('short_code')?.value;
            
            if (!originalUrl) {
                showToast('请输入原始链接', 'error');
                e.preventDefault();
                return;
            }
            
            if (shortCode && !/^[a-zA-Z0-9]+$/.test(shortCode)) {
                showToast('短码只能包含字母和数字', 'error');
                e.preventDefault();
                return;
            }
        });
        
        // 移动端文本展开/收起功能
        function toggleMobileText(button) {
            const contentDiv = button.previousElementSibling;
            const fullText = contentDiv.getAttribute('data-full-text');
            const isExpanded = !contentDiv.classList.contains('truncated');
            
            if (isExpanded) {
                // 收起
                const shortText = fullText.length > 50 ? fullText.substring(0, 50) + '...' : fullText;
                contentDiv.textContent = shortText;
                contentDiv.classList.add('truncated');
                button.textContent = '展开';
            } else {
                // 展开
                contentDiv.textContent = fullText;
                contentDiv.classList.remove('truncated');
                button.textContent = '收起';
            }
        }
        
        // 点击对话框外部关闭
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('modal-overlay')) {
                hideConfirmDialog();
            }
        });
    </script>
</body>
</html>
