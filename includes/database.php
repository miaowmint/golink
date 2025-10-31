<?php
// 数据库操作类

class Database {
    public $pdo;
    
    public function __construct() {
        try {
            debug_log('Database: Attempting to connect to ' . DB_PATH);
            
            // 检查数据目录是否存在和可写
            $data_dir = dirname(DB_PATH);
            if (!is_dir($data_dir)) {
                debug_log('Database: Data directory does not exist, creating: ' . $data_dir);
                if (!mkdir($data_dir, 0755, true)) {
                    throw new Exception('无法创建数据目录: ' . $data_dir);
                }
            }
            
            if (!is_writable($data_dir)) {
                throw new Exception('数据目录不可写: ' . $data_dir);
            }
            
            $this->pdo = new PDO('sqlite:' . DB_PATH);
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            debug_log('Database: Connected successfully');
            $this->initDatabase();
            
        } catch (PDOException $e) {
            debug_log('Database: PDO Exception', ['message' => $e->getMessage(), 'code' => $e->getCode()]);
            if (DEBUG_MODE) {
                die('<div style="background:#f8d7da;color:#721c24;padding:20px;margin:20px;border-radius:8px;"><h3>数据库连接失败</h3><p><strong>错误信息:</strong> ' . htmlspecialchars($e->getMessage()) . '</p><p><strong>数据库路径:</strong> ' . htmlspecialchars(DB_PATH) . '</p><p><strong>数据目录权限:</strong> ' . (is_writable(dirname(DB_PATH)) ? '可写' : '不可写') . '</p></div>');
            } else {
                die('数据库连接失败，请联系管理员');
            }
        } catch (Exception $e) {
            debug_log('Database: General Exception', ['message' => $e->getMessage()]);
            if (DEBUG_MODE) {
                die('<div style="background:#f8d7da;color:#721c24;padding:20px;margin:20px;border-radius:8px;"><h3>数据库初始化失败</h3><p>' . htmlspecialchars($e->getMessage()) . '</p></div>');
            } else {
                die('系统初始化失败，请联系管理员');
            }
        }
    }
    
    // 初始化数据库表
    private function initDatabase() {
        try {
            debug_log('Database: Initializing database tables');
            
            // 创建链接表
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS links (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    short_code VARCHAR(50) UNIQUE NOT NULL,
                    original_url TEXT NOT NULL,
                    title VARCHAR(255) DEFAULT '',
                    description TEXT DEFAULT '',
                    remark TEXT DEFAULT '',
                    clicks INTEGER DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    expires_at DATETIME NULL,
                    is_active INTEGER DEFAULT 1
                )
            ");
            
            // 为已存在的表添加remark字段（如果不存在）
            try {
                $this->pdo->exec("ALTER TABLE links ADD COLUMN remark TEXT DEFAULT ''");
            } catch (PDOException $e) {
                // 字段已存在，忽略错误
            }
            debug_log('Database: Links table created/verified');
            
            // 创建访问统计表
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS stats (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    link_id INTEGER NOT NULL,
                    ip_address VARCHAR(45) NOT NULL,
                    user_agent TEXT DEFAULT '',
                    referer TEXT DEFAULT '',
                    visited_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (link_id) REFERENCES links(id) ON DELETE CASCADE
                )
            ");
            debug_log('Database: Stats table created/verified');
            
            // 创建系统设置表
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS settings (
                    key VARCHAR(50) PRIMARY KEY,
                    value TEXT NOT NULL,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )
            ");
            debug_log('Database: Settings table created/verified');
            
            // 创建用户表
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS users (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    username VARCHAR(50) UNIQUE NOT NULL,
                    password_hash TEXT NOT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )
            ");
            debug_log('Database: Users table created/verified');
            
            // 创建操作日志表
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS operation_logs (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    user_id INTEGER,
                    action VARCHAR(100) NOT NULL,
                    target_type VARCHAR(50),
                    target_id INTEGER,
                    details TEXT,
                    ip_address VARCHAR(45),
                    user_agent TEXT,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    FOREIGN KEY (user_id) REFERENCES users(id)
                )
            ");
            debug_log('Database: Operation logs table created/verified');
            
            // 插入默认设置和用户
            $this->insertDefaultSettings();
            $this->insertDefaultUser();
            debug_log('Database: Database initialization completed');
            
        } catch (PDOException $e) {
            debug_log('Database: Failed to initialize tables', ['error' => $e->getMessage()]);
            throw new Exception('数据库表初始化失败: ' . $e->getMessage());
        }
    }
    
    // 插入默认设置
    private function insertDefaultSettings() {
        try {
            $defaults = [
                'site_name' => '短链接跳转工具',
                'redirect_delay' => '3',
                'show_target_url' => '1',
                'theme' => 'light',
                'debug_mode' => '0',  // 默认关闭调试模式
                'redirect_bg_image' => ''  // 中间页背景图
            ];
            
            foreach ($defaults as $key => $value) {
                $stmt = $this->pdo->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)");
                $stmt->execute([$key, $value]);
            }
            
            debug_log('Database: Default settings inserted');
            
        } catch (PDOException $e) {
            debug_log('Database: Failed to insert default settings', ['error' => $e->getMessage()]);
            throw new Exception('默认设置插入失败: ' . $e->getMessage());
        }
    }
    
    // 插入默认用户（已移除，现在通过初始设置页面创建）
    private function insertDefaultUser() {
        // 不再自动创建默认用户，需要通过初始设置页面手动创建
        debug_log('Database: Default user creation skipped - using initial setup');
    }
    
    // 根据短码获取链接
    public function getLinkByShort($short_code) {
        $stmt = $this->pdo->prepare("SELECT * FROM links WHERE short_code = ? AND is_active = 1");
        $stmt->execute([$short_code]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    // 创建新链接
    public function createLink($short_code, $original_url, $title = '', $description = '', $expires_at = null, $remark = '') {
        $stmt = $this->pdo->prepare("
            INSERT INTO links (short_code, original_url, title, description, expires_at, remark) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        return $stmt->execute([$short_code, $original_url, $title, $description, $expires_at, $remark]);
    }
    
    // 检查短码是否存在
    public function shortCodeExists($short_code) {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM links WHERE short_code = ?");
        $stmt->execute([$short_code]);
        return $stmt->fetchColumn() > 0;
    }
    
    // 记录访问统计
    public function recordVisit($link_id, $ip, $user_agent, $referer) {
        // 更新点击次数
        $stmt = $this->pdo->prepare("UPDATE links SET clicks = clicks + 1 WHERE id = ?");
        $stmt->execute([$link_id]);
        
        // 记录详细统计
        $stmt = $this->pdo->prepare("
            INSERT INTO stats (link_id, ip_address, user_agent, referer) 
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$link_id, $ip, $user_agent, $referer]);
    }
    
    // 获取所有链接
    public function getAllLinks($limit = 50, $offset = 0) {
        $stmt = $this->pdo->prepare("
            SELECT * FROM links 
            ORDER BY created_at DESC 
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$limit, $offset]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // 获取链接总数
    public function getTotalLinks() {
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM links");
        return $stmt->fetchColumn();
    }
    
    // 删除链接
    public function deleteLink($id) {
        $stmt = $this->pdo->prepare("DELETE FROM links WHERE id = ?");
        return $stmt->execute([$id]);
    }
    
    // 更新链接
    public function updateLink($id, $short_code, $original_url, $title = '', $description = '', $expires_at = null, $remark = '') {
        $stmt = $this->pdo->prepare("
            UPDATE links 
            SET short_code = ?, original_url = ?, title = ?, description = ?, expires_at = ?, remark = ?
            WHERE id = ?
        ");
        return $stmt->execute([$short_code, $original_url, $title, $description, $expires_at, $remark, $id]);
    }
    
    // 获取统计数据
    public function getStats() {
        $stats = [];
        
        // 总链接数
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM links");
        $stats['total_links'] = $stmt->fetchColumn();
        
        // 总点击数
        $stmt = $this->pdo->query("SELECT SUM(clicks) FROM links");
        $stats['total_clicks'] = $stmt->fetchColumn() ?: 0;
        
        // 今日点击数
        $stmt = $this->pdo->query("
            SELECT COUNT(*) FROM stats 
            WHERE DATE(visited_at) = DATE('now')
        ");
        $stats['today_clicks'] = $stmt->fetchColumn();
        
        // 热门链接
        $stmt = $this->pdo->query("
            SELECT short_code, original_url, title, clicks 
            FROM links 
            ORDER BY clicks DESC 
            LIMIT 5
        ");
        $stats['popular_links'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $stats;
    }
    
    // 获取设置
    public function getSetting($key, $default = '') {
        $stmt = $this->pdo->prepare("SELECT value FROM settings WHERE key = ?");
        $stmt->execute([$key]);
        $result = $stmt->fetchColumn();
        return $result !== false ? $result : $default;
    }
    
    // 更新设置
    public function updateSetting($key, $value) {
        $stmt = $this->pdo->prepare("
            INSERT OR REPLACE INTO settings (key, value, updated_at) 
            VALUES (?, ?, CURRENT_TIMESTAMP)
        ");
        return $stmt->execute([$key, $value]);
    }
    
    // 用户管理方法
    public function getUserByUsername($username) {
        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    public function updateUserPassword($username, $new_password) {
        $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $this->pdo->prepare("UPDATE users SET password_hash = ?, updated_at = CURRENT_TIMESTAMP WHERE username = ?");
        return $stmt->execute([$password_hash, $username]);
    }
    
    public function verifyUserPassword($username, $password) {
        $user = $this->getUserByUsername($username);
        if ($user && password_verify($password, $user['password_hash'])) {
            return $user;
        }
        return false;
    }
    
    public function updateUser($username, $password_hash) {
        $stmt = $this->pdo->prepare("
            INSERT OR REPLACE INTO users (username, password_hash, created_at, updated_at) 
            VALUES (?, ?, COALESCE((SELECT created_at FROM users WHERE username = ?), CURRENT_TIMESTAMP), CURRENT_TIMESTAMP)
        ");
        return $stmt->execute([$username, $password_hash, $username]);
    }
    
    public function updateUserUsername($new_username, $old_username) {
        $stmt = $this->pdo->prepare("UPDATE users SET username = ?, updated_at = CURRENT_TIMESTAMP WHERE username = ?");
        return $stmt->execute([$new_username, $old_username]);
    }
    
    public function getAllUsers() {
        $stmt = $this->pdo->query("SELECT * FROM users ORDER BY created_at");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // 根据用户名获取用户ID
    public function getUserIdByUsername($username) {
        $stmt = $this->pdo->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->execute([$username]);
        return $stmt->fetchColumn();
    }
    
    // 操作日志方法 - 支持两种调用方式
    public function logOperation($action, $details = null, $target_type = null, $target_id = null, $user_id = null) {
        // 如果第一个参数是数字，说明是旧的调用方式 ($user_id, $action, ...)
        if (is_numeric($action)) {
            $user_id = $action;
            $action = $details;
            $details = $target_type;
            $target_type = $target_id;
            $target_id = func_num_args() > 4 ? func_get_arg(4) : null;
        }
        
        // 如果没有提供用户ID，尝试从会话中获取当前用户
        if ($user_id === null && isset($_SESSION['username'])) {
            $user_id = $this->getUserIdByUsername($_SESSION['username']);
        }
        
        $stmt = $this->pdo->prepare("
            INSERT INTO operation_logs (user_id, action, target_type, target_id, details, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        return $stmt->execute([
            $user_id,
            $action,
            $target_type,
            $target_id,
            $details,
            getClientIP(),
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
    }
    
    public function getOperationLogs($limit = 50, $offset = 0) {
        $stmt = $this->pdo->prepare("
            SELECT ol.*, u.username 
            FROM operation_logs ol 
            LEFT JOIN users u ON ol.user_id = u.id 
            ORDER BY ol.created_at DESC 
            LIMIT ? OFFSET ?
        ");
        $stmt->execute([$limit, $offset]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    public function getTotalOperationLogs() {
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM operation_logs");
        return $stmt->fetchColumn();
    }
    
    // 链接编辑方法
    public function getLinkById($id) {
        $stmt = $this->pdo->prepare("SELECT * FROM links WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    public function updateLinkById($id, $short_code, $original_url, $title = '', $description = '', $expires_at = null, $is_active = 1) {
        $stmt = $this->pdo->prepare("
            UPDATE links 
            SET short_code = ?, original_url = ?, title = ?, description = ?, expires_at = ?, is_active = ?
            WHERE id = ?
        ");
        return $stmt->execute([$short_code, $original_url, $title, $description, $expires_at, $is_active, $id]);
    }
    
    public function checkShortCodeExists($short_code, $exclude_id = null) {
        if ($exclude_id) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM links WHERE short_code = ? AND id != ?");
            $stmt->execute([$short_code, $exclude_id]);
        } else {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM links WHERE short_code = ?");
            $stmt->execute([$short_code]);
        }
        return $stmt->fetchColumn() > 0;
    }
    
    // 更新链接状态
    public function updateLinkStatus($id, $is_active) {
        $stmt = $this->pdo->prepare("UPDATE links SET is_active = ? WHERE id = ?");
        return $stmt->execute([$is_active, $id]);
    }
    
    // 数据导出方法 - 仅导出短链接数据
    public function exportToJson() {
        $data = [];
        
        // 仅导出链接数据
        $stmt = $this->pdo->query("SELECT * FROM links ORDER BY created_at");
        $data['links'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $data['export_time'] = date('Y-m-d H:i:s');
        $data['version'] = '2.0';
        $data['type'] = 'links_only';
        
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
    
    // 数据导入方法 - 支持全覆盖和增量模式
    public function importLinksFromJson($json_data, $mode = 'incremental') {
        try {
            $data = json_decode($json_data, true);
            if (!$data) {
                throw new Exception('JSON数据格式错误');
            }
            
            if (!isset($data['links']) || !is_array($data['links'])) {
                throw new Exception('JSON数据中未找到有效的链接数据');
            }
            
            $this->pdo->beginTransaction();
            
            $imported_count = 0;
            $skipped_count = 0;
            
            // 全覆盖模式：清空现有数据
            if ($mode === 'overwrite') {
                // 清空链接表
                $this->pdo->exec("DELETE FROM links");
                // 清空访问统计表
                $this->pdo->exec("DELETE FROM stats");
                // 重置自增ID
                $this->pdo->exec("DELETE FROM sqlite_sequence WHERE name='links'");
                $this->pdo->exec("DELETE FROM sqlite_sequence WHERE name='stats'");
            }
            
            // 导入链接数据
            foreach ($data['links'] as $link) {
                $short_code = $link['short_code'] ?? '';
                $original_url = $link['original_url'] ?? '';
                $title = $link['title'] ?? '';
                $description = $link['description'] ?? '';
                $remark = $link['remark'] ?? ''; // 添加备注字段支持
                $clicks = $link['clicks'] ?? 0;
                $created_at = $link['created_at'] ?? date('Y-m-d H:i:s');
                $expires_at = $link['expires_at'] ?? null;
                $is_active = isset($link['is_active']) ? $link['is_active'] : 1;
                
                if (empty($short_code) || empty($original_url)) {
                    $skipped_count++;
                    continue; // 跳过无效数据
                }
                
                if ($mode === 'incremental') {
                    // 增量模式：检查短码是否已存在
                    if ($this->shortCodeExists($short_code)) {
                        $skipped_count++;
                        continue; // 跳过重复的短码
                    }
                    
                    // 插入新链接（不指定ID，让数据库自动分配）
                    $stmt = $this->pdo->prepare("
                        INSERT INTO links 
                        (short_code, original_url, title, description, remark, clicks, created_at, expires_at, is_active) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $short_code, $original_url, $title, $description, $remark,
                        $clicks, $created_at, $expires_at, $is_active
                    ]);
                } else {
                    // 全覆盖模式：直接插入（保持原有ID如果存在）
                    $id = $link['id'] ?? null;
                    if ($id) {
                        $stmt = $this->pdo->prepare("
                            INSERT INTO links 
                            (id, short_code, original_url, title, description, remark, clicks, created_at, expires_at, is_active) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $id, $short_code, $original_url, $title, $description, $remark,
                            $clicks, $created_at, $expires_at, $is_active
                        ]);
                    } else {
                        $stmt = $this->pdo->prepare("
                            INSERT INTO links 
                            (short_code, original_url, title, description, remark, clicks, created_at, expires_at, is_active) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $short_code, $original_url, $title, $description, $remark,
                            $clicks, $created_at, $expires_at, $is_active
                        ]);
                    }
                }
                
                $imported_count++;
            }
            
            $this->pdo->commit();
            
            return [
                'success' => true,
                'imported' => $imported_count,
                'skipped' => $skipped_count,
                'mode' => $mode
            ];
            
        } catch (Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
?>