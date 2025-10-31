<?php
// 获取数据库设置
$redirect_delay = $db->getSetting('redirect_delay', '3');
$show_target_url = $db->getSetting('show_target_url', '1') === '1';
$site_name = $db->getSetting('site_name', '短链接跳转工具');
$background_image = $db->getSetting('background_image', '');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>正在跳转 - <?php echo htmlspecialchars($link['title'] ?: $site_name); ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            <?php if (!empty($background_image)): ?>
            background: url('<?php echo htmlspecialchars($background_image); ?>') center center / cover no-repeat;
            <?php else: ?>
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            <?php endif; ?>
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #333;
            position: relative;
        }
        
        <?php if (!empty($background_image)): ?>
        body::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.3);
            z-index: 1;
        }
        
        .container {
            position: relative;
            z-index: 2;
        }
        <?php endif; ?>
        
        .container {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            text-align: center;
            max-width: 500px;
            width: 90%;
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
        
        .icon {
            width: 80px;
            height: 80px;
            margin: 0 auto 20px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }
        
        .icon svg {
            width: 40px;
            height: 40px;
            fill: white;
        }
        
        h1 {
            font-size: 28px;
            margin-bottom: 10px;
            color: #333;
        }
        
        .subtitle {
            color: #666;
            margin-bottom: 20px;
            font-size: 16px;
        }
        
        .description {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            margin: 20px 0;
            color: #495057;
            font-size: 14px;
            line-height: 1.5;
            border-left: 4px solid #28a745;
        }
        
        .countdown {
            font-size: 48px;
            font-weight: bold;
            color: #667eea;
            margin: 20px 0;
            animation: countdownPulse 1s infinite;
        }
        
        @keyframes countdownPulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }
        
        .target-url {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            margin: 20px 0;
            word-break: break-all;
            color: #495057;
            border-left: 4px solid #667eea;
        }
        
        .buttons {
            margin-top: 30px;
        }
        
        .btn {
            display: inline-block;
            padding: 12px 24px;
            margin: 0 10px;
            border: none;
            border-radius: 25px;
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
            transform: translateY(-2px);
        }
        
        .progress-bar {
            width: 100%;
            height: 4px;
            background: #e9ecef;
            border-radius: 2px;
            margin: 20px 0;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 2px;
            animation: progress <?php echo $redirect_delay; ?>s linear forwards;
        }
        
        @keyframes progress {
            from { width: 0%; }
            to { width: 100%; }
        }
        
        .info {
            margin-top: 20px;
            padding: 15px;
            background: #e3f2fd;
            border-radius: 10px;
            font-size: 14px;
            color: #1565c0;
        }
        
        @media (max-width: 600px) {
            .container {
                padding: 30px 20px;
            }
            
            h1 {
                font-size: 24px;
            }
            
            .countdown {
                font-size: 36px;
            }
            
            .btn {
                display: block;
                margin: 10px 0;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="icon">
            <svg viewBox="0 0 24 24">
                <path d="M13,3V9H21V3M13,21H21V11H13M3,21H11V15H3M3,13H11V3H3V13Z" />
            </svg>
        </div>
        
        <h1>正在为您跳转</h1>
        <p class="subtitle">
            <?php if (!empty($link['title'])): ?>
                <?php echo htmlspecialchars($link['title']); ?>
            <?php else: ?>
                即将跳转到目标页面
            <?php endif; ?>
        </p>
        
        <?php if (!empty($link['description'])): ?>
        <div class="description">
            <?php echo nl2br(htmlspecialchars($link['description'])); ?>
        </div>
        <?php endif; ?>
        
        <div class="countdown" id="countdown"><?php echo $redirect_delay; ?></div>
        
        <div class="progress-bar">
            <div class="progress-fill"></div>
        </div>
        
        <?php if ($show_target_url): ?>
        <div class="target-url">
            <strong>目标链接：</strong><br>
            <?php echo htmlspecialchars($link['original_url']); ?>
        </div>
        <?php endif; ?>
        
        <div class="buttons">
            <a href="<?php echo htmlspecialchars($link['original_url']); ?>" class="btn btn-primary">
                立即跳转
            </a>
            <a href="javascript:history.back()" class="btn btn-secondary">
                返回上页
            </a>
        </div>
        
    </div>
    
    <script>
        let countdown = <?php echo $redirect_delay; ?>;
        const countdownElement = document.getElementById('countdown');
        
        const timer = setInterval(() => {
            countdown--;
            countdownElement.textContent = countdown;
            
            if (countdown <= 0) {
                clearInterval(timer);
                window.location.href = '<?php echo addslashes($link['original_url']); ?>';
            }
        }, 1000);
        
        // 预加载目标页面
        const link = document.createElement('link');
        link.rel = 'prefetch';
        link.href = '<?php echo addslashes($link['original_url']); ?>';
        document.head.appendChild(link);
    </script>
</body>
</html>