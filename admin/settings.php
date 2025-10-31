<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

// 检查登录状态
requireLogin();

$db = new Database();
$success_message = '';
$error_message = '';

// 获取当前用户信息
$current_user = getCurrentUser();
$user_info = $db->getUserByUsername($current_user);

// 处理各种表单提交
if ($_POST) {
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'basic_settings':
            // 基本设置
            $site_name = cleanInput($_POST['site_name'] ?? '');
            $redirect_delay = (int)($_POST['redirect_delay'] ?? 3);
            $show_target_url = isset($_POST['show_target_url']) ? '1' : '0';
            $debug_mode = isset($_POST['debug_mode']) ? '1' : '0';
            $theme = cleanInput($_POST['theme'] ?? 'light');
            $background_image = cleanInput($_POST['background_image'] ?? '');
            $admin_background_image = cleanInput($_POST['admin_background_image'] ?? '');
            $max_visit_logs = max(0, intval($_POST['max_visit_logs'] ?? 10000));
            $visit_logs_keep_days = max(0, intval($_POST['visit_logs_keep_days'] ?? 90));
            
            if (empty($site_name)) {
                $error_message = '站点名称不能为空';
            } elseif ($redirect_delay < 0 || $redirect_delay > 60) {
                $error_message = '跳转延迟必须在0-60秒之间';
            } else {
                $settings = [
                    'site_name' => $site_name,
                    'redirect_delay' => $redirect_delay,
                    'show_target_url' => $show_target_url,
                    'debug_mode' => $debug_mode,
                    'theme' => $theme,
                    'background_image' => $background_image,
                    'admin_background_image' => $admin_background_image,
                    'max_visit_logs' => $max_visit_logs,
                    'visit_logs_keep_days' => $visit_logs_keep_days
                ];
                
                $success = true;
                foreach ($settings as $key => $value) {
                    if (!$db->updateSetting($key, $value)) {
                        $success = false;
                        break;
                    }
                }
                
                if ($success) {
                    $user_id = $user_info ? $user_info['id'] : 1; // 使用默认ID 1如果用户信息不存在
                    $db->logOperation($user_id, 'update_settings', 'settings', null, '更新基本设置');
                    $success_message = '基本设置保存成功';
                } else {
                    $error_message = '基本设置保存失败';
                }
            }
            break;
            
        case 'change_account':
            // 修改账户信息
            $new_username = cleanInput($_POST['new_username'] ?? '');
            $current_password = $_POST['current_password'] ?? '';
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            
            if (empty($new_username)) {
                $error_message = '用户名不能为空';
            } elseif (empty($current_password)) {
                $error_message = '请输入当前密码';
            } elseif (!$db->verifyUserPassword($current_user, $current_password)) {
                $error_message = '当前密码错误';
            } elseif (!empty($new_password) && $new_password !== $confirm_password) {
                $error_message = '新密码两次输入不一致';
            } elseif (!empty($new_password) && strlen($new_password) < 6) {
                $error_message = '新密码长度不能少于6位';
            } else {
                $success = true;
                
                // 更新用户名
                if ($new_username !== $current_user) {
                    // 检查用户名是否已存在
                    if ($db->getUserByUsername($new_username)) {
                        $error_message = '用户名已存在';
                        $success = false;
                    } else {
                        if (!$db->updateUserUsername($new_username, $current_user)) {
                            $success = false;
                        } else {
                            $_SESSION['admin_username'] = $new_username;
                        }
                    }
                }
                
                // 更新密码
                if ($success && !empty($new_password)) {
                    if (!$db->updateUserPassword($new_username ?: $current_user, $new_password)) {
                        $success = false;
                    }
                }
                
                if ($success) {
                    $user_id = $user_info ? $user_info['id'] : 1;
                    $db->logOperation($user_id, 'update_account', 'user', $user_id, 
                        '更新账户信息: ' . ($new_username !== $current_user ? '用户名, ' : '') . 
                        (!empty($new_password) ? '密码' : ''));
                    $success_message = '账户信息更新成功';
                    // 重新获取用户信息
                    $current_user = getCurrentUser();
                    $user_info = $db->getUserByUsername($current_user);
                } else if (empty($error_message)) {
                    $error_message = '账户信息更新失败';
                }
            }
            break;
            
        case 'export_sqlite':
            // SQLite文件导出
            if (file_exists(DB_PATH)) {
                $user_id = $user_info ? $user_info['id'] : 1;
                $db->logOperation($user_id, 'export_data', 'database', null, 'SQLite文件导出');
                
                header('Content-Type: application/octet-stream');
                header('Content-Disposition: attachment; filename="shortlink_backup_' . date('Y-m-d_H-i-s') . '.db"');
                header('Content-Length: ' . filesize(DB_PATH));
                readfile(DB_PATH);
                exit;
            } else {
                $error_message = '数据库文件不存在';
            }
            break;
            
        case 'export_json':
            // JSON格式导出
            try {
                $json_data = $db->exportToJson();
                $user_id = $user_info ? $user_info['id'] : 1;
                $db->logOperation($user_id, 'export_data', 'database', null, 'JSON格式导出');
                
                header('Content-Type: application/json; charset=utf-8');
                header('Content-Disposition: attachment; filename="shortlink_backup_' . date('Y-m-d_H-i-s') . '.json"');
                echo $json_data;
                exit;
            } catch (Exception $e) {
                $error_message = 'JSON导出失败: ' . $e->getMessage();
            }
            break;
            
        case 'import_data':
            // 短链接数据导入
            if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
                $error_message = '请选择要导入的文件';
            } else {
                $file = $_FILES['import_file'];
                $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $import_mode = $_POST['import_mode'] ?? 'incremental';
                
                try {
                    if ($file_ext === 'json') {
                        $json_data = file_get_contents($file['tmp_name']);
                        $result = $db->importLinksFromJson($json_data, $import_mode);
                        
                        $user_id = $user_info ? $user_info['id'] : 1;
                        $mode_text = $import_mode === 'overwrite' ? '全覆盖模式' : '增量模式';
                        $db->logOperation($user_id, 'import_links', 'database', null, 
                            "短链接导入({$mode_text}): {$file['name']}, 导入{$result['imported']}条, 跳过{$result['skipped']}条");
                        
                        $success_message = "短链接数据导入成功！导入 {$result['imported']} 条记录，跳过 {$result['skipped']} 条重复记录";
                    } else {
                        $error_message = '不支持的文件格式，仅支持JSON格式';
                    }
                } catch (Exception $e) {
                    $error_message = '数据导入失败: ' . $e->getMessage();
                }
            }
            break;
    }
}

// 获取当前设置
$current_settings = [
    'site_name' => $db->getSetting('site_name', '短链接跳转工具'),
    'redirect_delay' => $db->getSetting('redirect_delay', '3'),
    'show_target_url' => $db->getSetting('show_target_url', '1'),
    'theme' => $db->getSetting('theme', 'light'),
    'debug_mode' => $db->getSetting('debug_mode', '0'),
    'background_image' => $db->getSetting('background_image', ''),
    'admin_background_image' => $db->getSetting('admin_background_image', '')
];

// 获取管理页面背景图
$admin_background_image = $db->getSetting('admin_background_image', '');

// 获取统计信息
$stats = $db->getStats();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>系统设置 - <?php echo getSiteName(); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        html, body {
            width: 100%;
            overflow-x: hidden;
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
            max-width: 1000px;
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
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid #dee2e6;
        }
        
        .section-title {
            font-size: 20px;
            font-weight: 600;
            color: #333;
            margin-bottom: 5px;
        }
        
        .section-description {
            color: #666;
            font-size: 14px;
        }
        
        .form-group {
            margin-bottom: 25px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
        }
        
        .label-description {
            font-size: 13px;
            color: #666;
            font-weight: normal;
            margin-top: 2px;
        }
        
        input[type="text"],
        input[type="password"],
        input[type="number"],
        input[type="file"],
        select,
        textarea {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e1e5e9;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: #f8f9fa;
            box-sizing: border-box;
        }
        
        input:focus,
        select:focus,
        textarea:focus {
            outline: none;
            border-color: #667eea;
            background: white;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 10px;
        }
        
        input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: #667eea;
        }
        
        .checkbox-label {
            margin: 0;
            font-weight: normal;
            cursor: pointer;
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
            margin-right: 10px;
            margin-bottom: 10px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
            margin: 0;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
        }
        
        .btn-success {
            background: #28a745;
            color: white;
            min-width: 120px;
        }
        
        .btn-success:hover {
            background: #218838;
        }
        
        .btn-warning {
            background: #ffc107;
            color: #212529;
            min-width: 120px;
        }
        
        .btn-warning:hover {
            background: #e0a800;
        }
        
        .btn-info {
            background: #17a2b8;
            color: white;
            min-width: 120px;
        }
        
        .btn-info:hover {
            background: #138496;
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
        
        .info-box {
            background: #e3f2fd;
            border: 1px solid #bbdefb;
            border-radius: 8px;
            padding: 15px;
            margin-top: 15px;
            font-size: 14px;
            color: #1565c0;
        }
        
        .warning-box {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 8px;
            padding: 15px;
            margin-top: 15px;
            font-size: 14px;
            color: #856404;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .stat-item {
            text-align: center;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 10px;
            transition: all 0.3s ease;
        }
        
        .stat-number {
            font-size: 24px;
            font-weight: bold;
            color: #667eea;
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: #666;
            font-size: 14px;
        }
        
        .data-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-top: 20px;
        }
        
        .action-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: left;
            transition: all 0.3s ease;
        }
        
        .action-header {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .action-icon {
            font-size: 24px;
            margin-right: 10px;
        }
        
        .action-title {
            font-size: 18px;
            font-weight: 600;
            margin: 0;
        }
        
        .action-description {
            color: #666;
            font-size: 14px;
            margin-bottom: 20px;
            line-height: 1.5;
        }
        
        .export-options {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .export-option {
            border: 2px dashed;
            border-radius: 8px;
            padding: 25px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            min-height: 100px;
            gap: 30px;
        }
        
        .export-option-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            margin-right: 20px;
        }
        
        .export-option .btn {
            min-width: 130px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            flex-shrink: 0;
        }
        
        .export-option form {
            display: flex;
            align-items: center;
        }
        
        .export-option.sqlite {
            border-color: #28a745;
            background: #f8fff9;
        }
        
        .export-option.json {
            border-color: #17a2b8;
            background: #f0f9ff;
        }
        
        .export-option-title {
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        .export-option-desc {
            font-size: 12px;
            color: #666;
            margin-bottom: 0;
            line-height: 1.3;
        }
        
        .import-option {
            border: 2px dashed #ffc107;
            border-radius: 8px;
            padding: 20px;
            background: #fffef8;
            text-align: center;
        }
        
        .import-option-title {
            font-weight: 600;
            margin-bottom: 10px;
            font-size: 14px;
        }
        
        .import-option-desc {
            font-size: 12px;
            color: #666;
            margin-bottom: 15px;
            line-height: 1.3;
        }
        
        /* 拖拽上传样式 */
        .drag-drop-area {
            border: 2px dashed #ccc;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #fafafa;
            position: relative;
            margin-bottom: 15px;
        }
        
        .drag-drop-area:hover,
        .drag-drop-area.drag-over {
            border-color: #667eea;
            background: #f0f4ff;
        }
        
        .drag-drop-content {
            pointer-events: none;
        }
        
        .drag-drop-icon {
            font-size: 32px;
            margin-bottom: 10px;
            color: #999;
        }
        
        .drag-drop-text {
            font-size: 14px;
            color: #666;
            margin-bottom: 5px;
        }
        
        .drag-drop-hint {
            font-size: 12px;
            color: #999;
        }
        
        .file-input-hidden {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
            box-sizing: border-box;
        }
        
        .selected-file {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            margin-top: 15px;
            background: #f8f9fa;
        }
        
        .file-info {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .file-icon {
            font-size: 20px;
        }
        
        .file-name {
            flex: 1;
            font-weight: 500;
            color: #333;
        }
        
        .file-size {
            font-size: 12px;
            color: #666;
        }
        
        .remove-file {
            background: #dc3545;
            color: white;
            border: none;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            cursor: pointer;
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .remove-file:hover {
            background: #c82333;
        }
        
        .reset-password-info {
            background: #e8f4fd;
            border: 1px solid #bee5eb;
            border-radius: 8px;
            padding: 15px;
            margin-top: 15px;
            font-size: 14px;
            color: #0c5460;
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
        
        /* 深色主题样式 */
        body.dark-theme {
            <?php if (!empty($admin_background_image)): ?>
            background: url('<?php echo htmlspecialchars($admin_background_image); ?>') center center / cover no-repeat fixed;
            <?php else: ?>
            background: #1a1a1a;
            <?php endif; ?>
            color: #e0e0e0;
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
        
        .dark-theme .nav {
            background: #2d2d2d;
            border-bottom-color: #444;
        }
        
        .dark-theme .nav-item {
            color: #b0b0b0;
        }
        
        .dark-theme .nav-item:hover {
            color: #667eea;
            border-bottom-color: #667eea;
        }
        
        .dark-theme .nav-item.active {
            color: #ffffff;
            border-bottom-color: #667eea;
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
        
        .dark-theme .section-description {
            color: #b0b0b0;
        }
        
        .dark-theme label {
            color: #e0e0e0;
        }
        
        .dark-theme .label-description {
            color: #b0b0b0;
        }
        
        .dark-theme input[type="text"],
        .dark-theme input[type="password"],
        .dark-theme input[type="number"],
        .dark-theme input[type="file"],
        .dark-theme select,
        .dark-theme textarea {
            background: #3d3d3d;
            border-color: #555;
            color: #e0e0e0;
        }
        
        .dark-theme input:focus,
        .dark-theme select:focus,
        .dark-theme textarea:focus {
            background: #4d4d4d;
            border-color: #667eea;
        }
        
        .dark-theme .action-card {
            background: #2d2d2d;
        }
        
        .dark-theme .export-option.sqlite {
            border-color: #28a745;
            background: #1a2e1f;
        }
        
        .dark-theme .export-option.json {
            border-color: #17a2b8;
            background: #1a2a2e;
        }
        
        .dark-theme .export-option .btn {
            min-width: 130px;
            height: 40px;
        }
        
        .dark-theme .import-option {
            border-color: #ffc107;
            background: #2e2a1a;
        }
        
        .dark-theme .action-description {
            color: #b0b0b0;
        }
        
        .dark-theme .export-option-title,
        .dark-theme .import-option-title {
            color: #e0e0e0;
        }
        
        .dark-theme .export-option-desc,
        .dark-theme .import-option-desc {
            color: #b0b0b0;
        }
        
        .dark-theme .drag-drop-area {
            background: #3d3d3d;
            border-color: #555;
        }
        
        .dark-theme .drag-drop-area:hover,
        .dark-theme .drag-drop-area.drag-over {
            background: #4d4d4d;
            border-color: #667eea;
        }
        
        .dark-theme .drag-drop-text {
            color: #b0b0b0;
        }
        
        .dark-theme .drag-drop-hint {
            color: #888;
        }
        
        .dark-theme .selected-file {
            background: #3d3d3d;
            border-color: #555;
        }
        
        .dark-theme .file-name {
            color: #e0e0e0;
        }
        
        .dark-theme .file-size {
            color: #b0b0b0;
        }
        
        .dark-theme .stat-item {
            background: #2d2d2d;
        }
        
        .dark-theme .stat-label {
            color: #b0b0b0;
        }
        
        .dark-theme .info-box {
            background: #2d4a5a;
            border-color: #4a6b7a;
            color: #b8d4e3;
        }
        
        .dark-theme .warning-box {
            background: #5a4a2d;
            border-color: #7a6b4a;
            color: #e3d4b8;
        }
        
        .dark-theme .reset-password-info {
            background: #2d4a5a;
            border-color: #4a6b7a;
            color: #b8d4e3;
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
        
        /* 填入按钮样式 */
        .fill-btn {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            background: #667eea;
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            user-select: none;
            z-index: 10;
        }
        
        .fill-btn:hover {
            background: #5a67d8;
            transform: translateY(-50%) scale(1.05);
        }
        
        .dark-theme .fill-btn {
            background: #667eea;
        }
        
        .dark-theme .fill-btn:hover {
            background: #5a67d8;
        }
        
        @media (max-width: 768px) {
            * {
                max-width: 100% !important;
                min-width: 0 !important;
            }
            
            html, body {
                width: 100% !important;
                overflow-x: hidden !important;
            }
            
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
                padding: 20px 10px;
                width: 100%;
                max-width: 100%;
                margin: 0;
                overflow-x: hidden;
            }
            
            .section {
                padding: 15px;
                margin: 0 0 20px 0;
                width: 100%;
                max-width: 100%;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .data-actions {
                grid-template-columns: 1fr;
            }
            
            .export-options {
                flex-direction: column;
            }
            
            .export-option {
                min-width: auto;
                flex-direction: column;
                gap: 15px;
                text-align: center;
                width: 100%;
                max-width: 100%;
            }
            
            .export-option-content {
                margin-right: 0;
                width: 100%;
            }
            
            .action-card {
                width: 100%;
                max-width: 100%;
                padding: 15px;
            }
            
            .btn-success,
            .btn-warning, 
            .btn-info {
                min-width: auto;
            }
            
            .export-option .btn {
                min-width: auto;
                width: 100%;
            }
            
            .drag-drop-area {
                padding: 15px;
                width: 100%;
                max-width: 100%;
            }
            
            .import-option {
                padding: 15px;
                width: 100%;
                max-width: 100%;
            }
            
            /* 确保所有输入框在移动端不会溢出 */
            input[type="text"],
            input[type="password"],
            input[type="number"],
            input[type="file"],
            select,
            textarea {
                max-width: 100% !important;
                min-width: 0 !important;
                width: 100% !important;
            }
            
            .selected-file {
                padding: 10px;
                width: 100%;
                max-width: 100%;
            }
            
            .file-info {
                flex-wrap: wrap;
                gap: 8px;
                width: 100%;
            }
            
            .file-name {
                word-break: break-all;
                min-width: 0;
                max-width: 100%;
            }
            
            .stats-grid {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }
            
            .stat-item {
                padding: 15px 10px;
                width: 100%;
            }
            
            .modal {
                width: 95%;
                max-width: 95%;
                margin: 0 auto;
            }
        }
    </style>
</head>
<body class="<?php echo $current_settings['theme'] === 'dark' ? 'dark-theme' : ''; ?>">
    <header class="header">
        <div class="header-content">
            <div class="logo"><?php echo getSiteName(); ?></div>
            <div class="user-info">
                <span>欢迎，<?php echo htmlspecialchars($current_user); ?></span>
                <a href="logout.php" class="btn btn-sm" style="background: rgba(255,255,255,0.2); color: white;">退出</a>
            </div>
        </div>
    </header>
    
    <nav class="nav">
        <div class="nav-content">
            <a href="index.php" class="nav-item">仪表盘</a>
            <a href="links.php" class="nav-item">链接管理</a>
            <a href="visit_logs.php" class="nav-item">访问统计</a>
            <a href="logs.php" class="nav-item">操作日志</a>
            <a href="settings.php" class="nav-item active">系统设置</a>
        </div>
    </nav>
    
    <div class="container">
        <?php if ($success_message): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                showToast('<?php echo addslashes($success_message); ?>');
            });
        </script>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                showToast('<?php echo addslashes($error_message); ?>', 'error');
            });
        </script>
        <?php endif; ?>
        
        <!-- 站点信息设置 -->
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">站点信息</h2>
                <p class="section-description">配置站点的基本信息和标识</p>
            </div>
            
            <form method="POST" action="">
                <input type="hidden" name="action" value="basic_settings">
                <!-- 保持其他设置不变 -->
                <input type="hidden" name="redirect_delay" value="<?php echo $current_settings['redirect_delay']; ?>">
                <?php if ($current_settings['show_target_url'] === '1'): ?>
                <input type="hidden" name="show_target_url" value="1">
                <?php endif; ?>
                <input type="hidden" name="theme" value="<?php echo htmlspecialchars($current_settings['theme']); ?>">
                <input type="hidden" name="background_image" value="<?php echo htmlspecialchars($current_settings['background_image']); ?>">
                <input type="hidden" name="admin_background_image" value="<?php echo htmlspecialchars($current_settings['admin_background_image']); ?>">
                <?php if ($current_settings['debug_mode'] === '1'): ?>
                <input type="hidden" name="debug_mode" value="1">
                <?php endif; ?>
                <input type="hidden" name="max_visit_logs" value="<?php echo htmlspecialchars($db->getSetting('max_visit_logs', '10000')); ?>">
                <input type="hidden" name="visit_logs_keep_days" value="<?php echo htmlspecialchars($db->getSetting('visit_logs_keep_days', '90')); ?>">
                
                <div class="form-group">
                    <label for="site_name">
                        站点名称
                        <div class="label-description">显示在页面标题和头部的站点名称</div>
                    </label>
                    <input type="text" id="site_name" name="site_name" required
                           value="<?php echo htmlspecialchars($current_settings['site_name']); ?>">
                </div>
                
                <button type="submit" class="btn btn-primary">保存站点信息</button>
            </form>
        </div>
        
        <!-- 跳转设置 -->
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">跳转设置</h2>
                <p class="section-description">配置短链接跳转相关参数</p>
            </div>
            
            <form method="POST" action="">
                <input type="hidden" name="action" value="basic_settings">
                <!-- 保持其他设置不变 -->
                <input type="hidden" name="site_name" value="<?php echo htmlspecialchars($current_settings['site_name']); ?>">
                <input type="hidden" name="theme" value="<?php echo htmlspecialchars($current_settings['theme']); ?>">
                <input type="hidden" name="background_image" value="<?php echo htmlspecialchars($current_settings['background_image']); ?>">
                <input type="hidden" name="admin_background_image" value="<?php echo htmlspecialchars($current_settings['admin_background_image']); ?>">
                <?php if ($current_settings['debug_mode'] === '1'): ?>
                <input type="hidden" name="debug_mode" value="1">
                <?php endif; ?>
                <input type="hidden" name="max_visit_logs" value="<?php echo htmlspecialchars($db->getSetting('max_visit_logs', '10000')); ?>">
                <input type="hidden" name="visit_logs_keep_days" value="<?php echo htmlspecialchars($db->getSetting('visit_logs_keep_days', '90')); ?>">
                
                <div class="form-group">
                    <label for="redirect_delay">
                        跳转延迟时间（秒）
                        <div class="label-description">用户在跳转页面停留的时间，设为0表示不经过跳转页面直接重定向</div>
                    </label>
                    <input type="number" id="redirect_delay" name="redirect_delay" 
                           min="0" max="60" required
                           value="<?php echo $current_settings['redirect_delay']; ?>">
                </div>
                
                <div class="form-group">
                    <label>显示选项</label>
                    <div class="checkbox-group">
                        <input type="checkbox" id="show_target_url" name="show_target_url" 
                               <?php echo $current_settings['show_target_url'] === '1' ? 'checked' : ''; ?>>
                        <label for="show_target_url" class="checkbox-label">
                            在跳转页面显示目标链接地址
                        </label>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">保存跳转设置</button>
            </form>
        </div>
        
        <!-- 外观设置 -->
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">外观设置</h2>
                <p class="section-description">配置界面主题和背景图片</p>
            </div>
            
            <form method="POST" action="">
                <input type="hidden" name="action" value="basic_settings">
                <!-- 保持其他设置不变 -->
                <input type="hidden" name="site_name" value="<?php echo htmlspecialchars($current_settings['site_name']); ?>">
                <input type="hidden" name="redirect_delay" value="<?php echo $current_settings['redirect_delay']; ?>">
                <?php if ($current_settings['show_target_url'] === '1'): ?>
                <input type="hidden" name="show_target_url" value="1">
                <?php endif; ?>
                <?php if ($current_settings['debug_mode'] === '1'): ?>
                <input type="hidden" name="debug_mode" value="1">
                <?php endif; ?>
                <input type="hidden" name="max_visit_logs" value="<?php echo htmlspecialchars($db->getSetting('max_visit_logs', '10000')); ?>">
                <input type="hidden" name="visit_logs_keep_days" value="<?php echo htmlspecialchars($db->getSetting('visit_logs_keep_days', '90')); ?>">
                
                <div class="form-group">
                    <label for="theme">
                        界面主题
                        <div class="label-description">选择管理后台的显示主题</div>
                    </label>
                    <select id="theme" name="theme">
                        <option value="light" <?php echo $current_settings['theme'] === 'light' ? 'selected' : ''; ?>>浅色主题</option>
                        <option value="dark" <?php echo $current_settings['theme'] === 'dark' ? 'selected' : ''; ?>>深色主题</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="background_image">
                        中间页背景图
                        <div class="label-description">跳转页面的背景图片链接，留空则使用默认背景</div>
                    </label>
                    <div style="position: relative;">
                        <input type="text" id="background_image" name="background_image" 
                               placeholder="例如：https://www.loliapi.com/acg/"
                               value="<?php echo htmlspecialchars($current_settings['background_image']); ?>">
                        <span class="fill-btn" onclick="fillUrl('background_image', 'https://www.loliapi.com/acg/')" 
                              id="fill_background_image" 
                              style="<?php echo !empty($current_settings['background_image']) ? 'display: none;' : ''; ?>">填入</span>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="admin_background_image">
                        管理页背景图
                        <div class="label-description">管理后台及登录页面的背景图片链接，留空则使用默认背景</div>
                    </label>
                    <div style="position: relative;">
                        <input type="text" id="admin_background_image" name="admin_background_image" 
                               placeholder="例如：https://www.loliapi.com/acg/"
                               value="<?php echo htmlspecialchars($current_settings['admin_background_image']); ?>">
                        <span class="fill-btn" onclick="fillUrl('admin_background_image', 'https://www.loliapi.com/acg/')" 
                              id="fill_admin_background_image" 
                              style="<?php echo !empty($current_settings['admin_background_image']) ? 'display: none;' : ''; ?>">填入</span>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">保存外观设置</button>
            </form>
        </div>
        
        <!-- 系统设置 -->
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">系统设置</h2>
                <p class="section-description">配置系统运行参数和调试选项</p>
            </div>
            
            <form method="POST" action="">
                <input type="hidden" name="action" value="basic_settings">
                <!-- 保持其他设置不变 -->
                <input type="hidden" name="site_name" value="<?php echo htmlspecialchars($current_settings['site_name']); ?>">
                <input type="hidden" name="redirect_delay" value="<?php echo $current_settings['redirect_delay']; ?>">
                <?php if ($current_settings['show_target_url'] === '1'): ?>
                <input type="hidden" name="show_target_url" value="1">
                <?php endif; ?>
                <input type="hidden" name="theme" value="<?php echo htmlspecialchars($current_settings['theme']); ?>">
                <input type="hidden" name="background_image" value="<?php echo htmlspecialchars($current_settings['background_image']); ?>">
                <input type="hidden" name="admin_background_image" value="<?php echo htmlspecialchars($current_settings['admin_background_image']); ?>">
                
                <div class="form-group">
                    <label>调试选项</label>
                    <div class="checkbox-group">
                        <input type="checkbox" id="debug_mode" name="debug_mode" 
                               <?php echo $current_settings['debug_mode'] === '1' ? 'checked' : ''; ?>>
                        <label for="debug_mode" class="checkbox-label">
                            开启调试模式（显示详细错误信息和调试日志）
                        </label>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="max_visit_logs">
                            最大访问日志数量
                            <div class="label-description">超过此数量的访问日志将被自动删除，设为0表示不限制</div>
                        </label>
                        <input type="number" id="max_visit_logs" name="max_visit_logs" 
                               min="0" step="1000" 
                               value="<?php echo htmlspecialchars($db->getSetting('max_visit_logs', '10000')); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="visit_logs_keep_days">
                            访问日志保留天数
                            <div class="label-description">超过此天数的访问日志将被清理，设为0表示不按时间清理</div>
                        </label>
                        <input type="number" id="visit_logs_keep_days" name="visit_logs_keep_days" 
                               min="0" step="1" 
                               value="<?php echo htmlspecialchars($db->getSetting('visit_logs_keep_days', '90')); ?>">
                    </div>
                </div>
                
                <button type="submit" class="btn btn-primary">保存系统设置</button>
            </form>
        </div>
        
        <!-- 账户管理 -->
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">账户管理</h2>
                <p class="section-description">修改管理员用户名和密码</p>
            </div>
            
            <form method="POST" action="">
                <input type="hidden" name="action" value="change_account">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="new_username">
                            用户名
                            <div class="label-description">当前用户名：<?php echo htmlspecialchars($current_user); ?></div>
                        </label>
                        <input type="text" id="new_username" name="new_username" required
                               value="<?php echo htmlspecialchars($current_user); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="current_password">
                            当前密码 *
                            <div class="label-description">验证身份需要输入当前密码</div>
                        </label>
                        <input type="password" id="current_password" name="current_password" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="new_password">
                            新密码
                            <div class="label-description">留空表示不修改密码，至少6位字符</div>
                        </label>
                        <input type="password" id="new_password" name="new_password" minlength="6">
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">
                            确认新密码
                            <div class="label-description">再次输入新密码进行确认</div>
                        </label>
                        <input type="password" id="confirm_password" name="confirm_password" minlength="6">
                    </div>
                </div>
                
                <div class="warning-box">
                    <strong>安全提醒：</strong><br>
                    • 修改用户名后需要使用新用户名登录<br>
                    • 建议使用强密码，包含字母、数字和特殊字符<br>
                    • 修改后请妥善保管新的登录信息
                </div>
                
                <div style="margin-top: 20px;">
                    <button type="submit" class="btn btn-warning">更新账户信息</button>
                </div>
            </form>
        </div>
        
        <!-- 数据管理 -->
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">数据管理</h2>
                <p class="section-description">导出和导入系统数据，进行备份和恢复</p>
            </div>
            
            <div class="data-actions">
                <!-- 数据导出 -->
                <div class="action-card">
                    <div class="action-header">
                        <div class="action-icon">📤</div>
                        <div class="action-title">数据导出</div>
                    </div>
                    <div class="action-description">
                        将系统数据导出为备份文件，支持多种格式
                    </div>
                    
                    <div class="export-options">
                        <div class="export-option sqlite">
                            <div class="export-option-content">
                                <div class="export-option-title">SQLite 数据库</div>
                                <div class="export-option-desc">完整的数据库文件，包含所有数据和结构</div>
                            </div>
                            <form method="POST" action="" style="display: inline;">
                                <input type="hidden" name="action" value="export_sqlite">
                                <button type="submit" class="btn btn-success">导出 SQLite</button>
                            </form>
                        </div>
                        
                        <div class="export-option json">
                            <div class="export-option-content">
                                <div class="export-option-title">短链接数据 (JSON)</div>
                                <div class="export-option-desc">仅包含短链接数据，用于备份和迁移</div>
                            </div>
                            <form method="POST" action="" style="display: inline;">
                                <input type="hidden" name="action" value="export_json">
                                <button type="submit" class="btn btn-info">导出短链接</button>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- 数据导入 -->
                <div class="action-card">
                    <div class="action-header">
                        <div class="action-icon">📥</div>
                        <div class="action-title">数据导入</div>
                    </div>
                    <div class="action-description">
                        从备份文件恢复系统数据
                    </div>
                    
                    <div class="import-option">
                        <div class="import-option-title">短链接数据导入</div>
                        <div class="import-option-desc">支持JSON格式的短链接备份文件<br>支持全覆盖和增量两种导入模式</div>
                        
                        <form method="POST" action="" enctype="multipart/form-data" id="importForm">
                            <input type="hidden" name="action" value="import_data">
                            
                            <div class="drag-drop-area" id="dragDropArea">
                                <input type="file" name="import_file" accept=".json" class="file-input-hidden" id="fileInput">
                                <div class="drag-drop-content">
                                    <div class="drag-drop-icon">📁</div>
                                    <div class="drag-drop-text">点击选择文件</div>
                                    <div class="drag-drop-hint">或拖拽到此处</div>
                                </div>
                            </div>
                            
                            <div id="selectedFile" class="selected-file" style="display: none;">
                                <div class="file-info">
                                    <span class="file-icon">📄</span>
                                    <span class="file-name" id="fileName"></span>
                                    <span class="file-size" id="fileSize"></span>
                                    <button type="button" class="remove-file" id="removeFile">×</button>
                                </div>
                            </div>
                            
                            <div id="importOptions" style="display: none; margin-top: 15px;">
                                <div class="form-group" style="margin-bottom: 15px;">
                                    <label for="importMode" style="margin-bottom: 8px; font-weight: 600;">导入模式：</label>
                                    <select name="import_mode" id="importMode" style="width: 100%; max-width: 300px;">
                                        <option value="incremental">增量模式 - 跳过重复短码，仅添加新数据</option>
                                        <option value="overwrite">全覆盖模式 - 清空现有数据，完全替换</option>
                                    </select>
                                </div>
                                
                                <button type="button" class="btn btn-warning" id="importBtn"
                                        onclick="confirmImportData()">导入短链接</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
        </div>
        
        <!-- 系统信息 -->
        <div class="section">
            <div class="section-header">
                <h2 class="section-title">系统信息</h2>
                <p class="section-description">查看系统运行状态和环境信息</p>
            </div>
            
            <div class="stats-grid">
                <div class="stat-item">
                    <div class="stat-number"><?php echo PHP_VERSION; ?></div>
                    <div class="stat-label">PHP 版本</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?php echo file_exists(DB_PATH) ? round(filesize(DB_PATH) / 1024, 1) . 'KB' : '--'; ?></div>
                    <div class="stat-label">数据库大小</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?php echo $_SESSION['login_time'] ? date('H:i', $_SESSION['login_time']) : '--'; ?></div>
                    <div class="stat-label">登录时间</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?php echo getClientIP(); ?></div>
                    <div class="stat-label">当前IP</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?php echo date('Y-m-d H:i:s'); ?></div>
                    <div class="stat-label">系统时间</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?php echo $user_info ? formatTime($user_info['created_at']) : '--'; ?></div>
                    <div class="stat-label">账户创建</div>
                </div>
                <div class="stat-item">
                    <div class="stat-number"><?php echo SITE_URL; ?></div>
                    <div class="stat-label">站点地址</div>
                </div>
            </div>
        </div>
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
        
        // 深色主题切换功能
        function applyTheme(theme) {
            if (theme === 'dark') {
                document.body.classList.add('dark-theme');
            } else {
                document.body.classList.remove('dark-theme');
            }
        }
        
        // 主题选择器变化时立即应用
        document.getElementById('theme').addEventListener('change', function() {
            applyTheme(this.value);
        });
        
        // 密码确认验证
        document.getElementById('confirm_password').addEventListener('input', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            
            if (newPassword && confirmPassword && newPassword !== confirmPassword) {
                this.setCustomValidity('密码不匹配');
            } else {
                this.setCustomValidity('');
            }
        });
        
        // 新密码输入时也要检查
        document.getElementById('new_password').addEventListener('input', function() {
            const confirmPassword = document.getElementById('confirm_password');
            if (confirmPassword.value) {
                confirmPassword.dispatchEvent(new Event('input'));
            }
        });
        
        // 拖拽上传功能
        const dragDropArea = document.getElementById('dragDropArea');
        const fileInput = document.getElementById('fileInput');
        const selectedFile = document.getElementById('selectedFile');
        const fileName = document.getElementById('fileName');
        const fileSize = document.getElementById('fileSize');
        const removeFile = document.getElementById('removeFile');
        const importBtn = document.getElementById('importBtn');
        
        // 点击区域选择文件
        dragDropArea.addEventListener('click', () => {
            fileInput.click();
        });
        
        // 文件选择处理
        fileInput.addEventListener('change', handleFileSelect);
        
        // 拖拽事件
        dragDropArea.addEventListener('dragover', (e) => {
            e.preventDefault();
            dragDropArea.classList.add('drag-over');
        });
        
        dragDropArea.addEventListener('dragleave', (e) => {
            e.preventDefault();
            dragDropArea.classList.remove('drag-over');
        });
        
        dragDropArea.addEventListener('drop', (e) => {
            e.preventDefault();
            dragDropArea.classList.remove('drag-over');
            
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                fileInput.files = files;
                handleFileSelect();
            }
        });
        
        // 处理文件选择
        function handleFileSelect() {
            const file = fileInput.files[0];
            const importOptions = document.getElementById('importOptions');
            
            if (file) {
                // 检查文件类型
                if (!file.name.toLowerCase().endsWith('.json')) {
                    showToast('请选择JSON格式的文件', 'error');
                    fileInput.value = '';
                    return;
                }
                
                // 显示文件信息
                fileName.textContent = file.name;
                fileSize.textContent = formatFileSize(file.size);
                selectedFile.style.display = 'block';
                importOptions.style.display = 'block';
            }
        }
        
        // 移除文件
        removeFile.addEventListener('click', () => {
            const importOptions = document.getElementById('importOptions');
            fileInput.value = '';
            selectedFile.style.display = 'none';
            importOptions.style.display = 'none';
        });
        
        // 格式化文件大小
        function formatFileSize(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }
        
        // 表单提交验证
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
        
        // 确认导入数据
        function confirmImportData() {
            const importMode = document.getElementById('importMode').value;
            const modeText = importMode === 'overwrite' ? '全覆盖模式' : '增量模式';
            const warningText = importMode === 'overwrite' 
                ? '将清空所有现有短链接和访问统计数据，然后导入新数据！<br><br>此操作不可恢复！' 
                : '将导入不重复的短链接数据，重复的短码将被跳过。';
            
            showConfirmDialog(
                `确认导入 - ${modeText}`,
                `${warningText}<br><br>确定继续吗？`,
                function() {
                    // 提交导入表单
                    document.getElementById('importForm').submit();
                }
            );
        }
        
        // 点击对话框外部关闭
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('modal-overlay')) {
                hideConfirmDialog();
            }
        });
        
        // 填入URL功能
        function fillUrl(inputId, url) {
            const input = document.getElementById(inputId);
            const fillBtn = document.getElementById('fill_' + inputId);
            
            if (input && fillBtn) {
                input.value = url;
                fillBtn.style.display = 'none';
                input.focus();
            }
        }
        
        // 监听输入框变化，控制填入按钮显示/隐藏
        function setupFillButton(inputId) {
            const input = document.getElementById(inputId);
            const fillBtn = document.getElementById('fill_' + inputId);
            
            if (input && fillBtn) {
                input.addEventListener('input', function() {
                    if (this.value.trim() === '') {
                        fillBtn.style.display = 'inline-block';
                    } else {
                        fillBtn.style.display = 'none';
                    }
                });
            }
        }
        
        // 初始化填入按钮
        document.addEventListener('DOMContentLoaded', function() {
            setupFillButton('background_image');
            setupFillButton('admin_background_image');
        });
        
        // 表单提交验证
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', function(e) {
                const action = this.querySelector('input[name="action"]')?.value;
                
                if (action === 'change_account') {
                    const newPassword = document.getElementById('new_password').value;
                    const confirmPassword = document.getElementById('confirm_password').value;
                    
                    if (newPassword && newPassword !== confirmPassword) {
                        showToast('新密码两次输入不一致', 'error');
                        e.preventDefault();
                        return;
                    }
                }
            });
        });
    </script>
</body>
</html>
