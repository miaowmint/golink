// 短链接跳转工具 - 主要JavaScript功能

// DOM加载完成后执行
document.addEventListener('DOMContentLoaded', function() {
    // 初始化所有功能
    initCopyButtons();
    initFormValidation();
    initTooltips();
    initConfirmDialogs();
    initAutoSave();
});

// 复制到剪贴板功能
function initCopyButtons() {
    const copyButtons = document.querySelectorAll('.copy-btn, [data-copy]');
    
    copyButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            
            const textToCopy = this.dataset.copy || this.previousElementSibling?.textContent || '';
            
            if (navigator.clipboard) {
                navigator.clipboard.writeText(textToCopy).then(() => {
                    showCopySuccess(this);
                }).catch(err => {
                    console.error('复制失败:', err);
                    fallbackCopy(textToCopy);
                });
            } else {
                fallbackCopy(textToCopy);
            }
        });
    });
}

// 显示复制成功提示
function showCopySuccess(button) {
    const originalText = button.textContent;
    const originalBg = button.style.backgroundColor;
    
    button.textContent = '已复制';
    button.style.backgroundColor = '#28a745';
    button.disabled = true;
    
    setTimeout(() => {
        button.textContent = originalText;
        button.style.backgroundColor = originalBg;
        button.disabled = false;
    }, 2000);
}

// 备用复制方法
function fallbackCopy(text) {
    const textArea = document.createElement('textarea');
    textArea.value = text;
    textArea.style.position = 'fixed';
    textArea.style.left = '-999999px';
    textArea.style.top = '-999999px';
    document.body.appendChild(textArea);
    textArea.focus();
    textArea.select();
    
    try {
        document.execCommand('copy');
        showNotification('链接已复制到剪贴板', 'success');
    } catch (err) {
        console.error('复制失败:', err);
        showNotification('复制失败，请手动复制', 'error');
    }
    
    document.body.removeChild(textArea);
}

// 表单验证
function initFormValidation() {
    const forms = document.querySelectorAll('form[data-validate]');
    
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            if (!validateForm(this)) {
                e.preventDefault();
            }
        });
        
        // 实时验证
        const inputs = form.querySelectorAll('input, textarea, select');
        inputs.forEach(input => {
            input.addEventListener('blur', function() {
                validateField(this);
            });
        });
    });
}

// 验证表单
function validateForm(form) {
    let isValid = true;
    const inputs = form.querySelectorAll('input[required], textarea[required], select[required]');
    
    inputs.forEach(input => {
        if (!validateField(input)) {
            isValid = false;
        }
    });
    
    return isValid;
}

// 验证单个字段
function validateField(field) {
    const value = field.value.trim();
    const type = field.type;
    let isValid = true;
    let message = '';
    
    // 必填验证
    if (field.hasAttribute('required') && !value) {
        isValid = false;
        message = '此字段为必填项';
    }
    
    // URL验证
    if (isValid && type === 'url' && value) {
        const urlPattern = /^https?:\/\/.+/;
        if (!urlPattern.test(value)) {
            isValid = false;
            message = '请输入有效的URL地址';
        }
    }
    
    // 短码验证
    if (isValid && field.name === 'short_code' && value) {
        const codePattern = /^[a-zA-Z0-9]+$/;
        if (!codePattern.test(value)) {
            isValid = false;
            message = '短码只能包含字母和数字';
        }
    }
    
    // 显示验证结果
    showFieldValidation(field, isValid, message);
    
    return isValid;
}

// 显示字段验证结果
function showFieldValidation(field, isValid, message) {
    // 移除之前的验证提示
    const existingError = field.parentNode.querySelector('.field-error');
    if (existingError) {
        existingError.remove();
    }
    
    // 更新字段样式
    field.classList.remove('field-valid', 'field-invalid');
    
    if (!isValid && message) {
        field.classList.add('field-invalid');
        
        const errorDiv = document.createElement('div');
        errorDiv.className = 'field-error';
        errorDiv.textContent = message;
        errorDiv.style.color = '#dc3545';
        errorDiv.style.fontSize = '12px';
        errorDiv.style.marginTop = '4px';
        
        field.parentNode.appendChild(errorDiv);
    } else if (isValid && field.value.trim()) {
        field.classList.add('field-valid');
    }
}

// 工具提示
function initTooltips() {
    const tooltipElements = document.querySelectorAll('[data-tooltip]');
    
    tooltipElements.forEach(element => {
        element.addEventListener('mouseenter', showTooltip);
        element.addEventListener('mouseleave', hideTooltip);
    });
}

// 显示工具提示
function showTooltip(e) {
    const text = this.dataset.tooltip;
    if (!text) return;
    
    const tooltip = document.createElement('div');
    tooltip.className = 'tooltip';
    tooltip.textContent = text;
    tooltip.style.cssText = `
        position: absolute;
        background: #333;
        color: white;
        padding: 8px 12px;
        border-radius: 4px;
        font-size: 12px;
        z-index: 1000;
        pointer-events: none;
        white-space: nowrap;
    `;
    
    document.body.appendChild(tooltip);
    
    const rect = this.getBoundingClientRect();
    tooltip.style.left = rect.left + (rect.width / 2) - (tooltip.offsetWidth / 2) + 'px';
    tooltip.style.top = rect.top - tooltip.offsetHeight - 8 + 'px';
    
    this._tooltip = tooltip;
}

// 隐藏工具提示
function hideTooltip() {
    if (this._tooltip) {
        document.body.removeChild(this._tooltip);
        this._tooltip = null;
    }
}

// 确认对话框
function initConfirmDialogs() {
    const confirmButtons = document.querySelectorAll('[data-confirm]');
    
    confirmButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const message = this.dataset.confirm || '确定要执行此操作吗？';
            showConfirmDialog('确认操作', message, () => {
                // 如果是链接，则跳转
                if (this.tagName === 'A') {
                    window.location.href = this.href;
                }
                // 如果是表单按钮，则提交表单
                else if (this.form) {
                    this.form.submit();
                }
                // 如果有onclick事件，则执行
                else if (this.onclick) {
                    this.onclick();
                }
            });
        });
    });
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
        <div class="modal-overlay" style="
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
        ">
            <div class="modal" style="
                background: white;
                border-radius: 12px;
                padding: 25px;
                max-width: 400px;
                width: 90%;
                box-shadow: 0 10px 30px rgba(0,0,0,0.3);
                transform: scale(0.8);
                transition: transform 0.3s ease;
            ">
                <div class="modal-title" style="
                    font-size: 18px;
                    font-weight: 600;
                    margin-bottom: 15px;
                    color: #333;
                ">${title}</div>
                <div class="modal-content" style="
                    color: #666;
                    margin-bottom: 20px;
                    line-height: 1.5;
                ">${message}</div>
                <div class="modal-actions" style="
                    display: flex;
                    gap: 10px;
                    justify-content: flex-end;
                ">
                    <button class="btn btn-secondary" onclick="hideConfirmDialog()" style="
                        padding: 8px 16px;
                        border: none;
                        border-radius: 6px;
                        background: #6c757d;
                        color: white;
                        cursor: pointer;
                    ">取消</button>
                    <button class="btn btn-danger" onclick="confirmAction()" style="
                        padding: 8px 16px;
                        border: none;
                        border-radius: 6px;
                        background: #dc3545;
                        color: white;
                        cursor: pointer;
                    ">确定</button>
                </div>
            </div>
        </div>
    `;
    
    document.body.insertAdjacentHTML('beforeend', modalHTML);
    
    // 显示对话框
    const modal = document.querySelector('.modal-overlay');
    setTimeout(() => {
        modal.style.opacity = '1';
        modal.style.visibility = 'visible';
        modal.querySelector('.modal').style.transform = 'scale(1)';
    }, 10);
    
    // 保存确认回调
    window.currentConfirmCallback = onConfirm;
}

// 隐藏确认对话框
function hideConfirmDialog() {
    const modal = document.querySelector('.modal-overlay');
    if (modal) {
        modal.style.opacity = '0';
        modal.style.visibility = 'hidden';
        modal.querySelector('.modal').style.transform = 'scale(0.8)';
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

// 自动保存功能
function initAutoSave() {
    const autoSaveForms = document.querySelectorAll('[data-autosave]');
    
    autoSaveForms.forEach(form => {
        const inputs = form.querySelectorAll('input, textarea, select');
        
        inputs.forEach(input => {
            // 加载保存的数据
            const savedValue = localStorage.getItem(`autosave_${input.name}`);
            if (savedValue && !input.value) {
                input.value = savedValue;
            }
            
            // 监听输入变化
            input.addEventListener('input', debounce(function() {
                localStorage.setItem(`autosave_${this.name}`, this.value);
            }, 1000));
        });
        
        // 表单提交后清除自动保存
        form.addEventListener('submit', function() {
            inputs.forEach(input => {
                localStorage.removeItem(`autosave_${input.name}`);
            });
        });
    });
}

// 防抖函数
function debounce(func, wait) {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
}

// 显示通知
function showNotification(message, type = 'info', duration = 3000) {
    const notification = document.createElement('div');
    notification.className = `notification notification-${type}`;
    notification.textContent = message;
    
    notification.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        padding: 12px 20px;
        border-radius: 8px;
        color: white;
        font-weight: 500;
        z-index: 10000;
        transform: translateX(100%);
        transition: transform 0.3s ease;
        max-width: 300px;
        word-wrap: break-word;
    `;
    
    // 设置背景色
    switch (type) {
        case 'success':
            notification.style.background = '#28a745';
            break;
        case 'error':
            notification.style.background = '#dc3545';
            break;
        case 'warning':
            notification.style.background = '#ffc107';
            notification.style.color = '#212529';
            break;
        default:
            notification.style.background = '#17a2b8';
    }
    
    document.body.appendChild(notification);
    
    // 显示动画
    setTimeout(() => {
        notification.style.transform = 'translateX(0)';
    }, 100);
    
    // 自动隐藏
    setTimeout(() => {
        notification.style.transform = 'translateX(100%)';
        setTimeout(() => {
            if (notification.parentNode) {
                document.body.removeChild(notification);
            }
        }, 300);
    }, duration);
    
    // 点击关闭
    notification.addEventListener('click', function() {
        this.style.transform = 'translateX(100%)';
        setTimeout(() => {
            if (this.parentNode) {
                document.body.removeChild(this);
            }
        }, 300);
    });
}

// 加载状态管理
function showLoading(element, text = '加载中...') {
    if (typeof element === 'string') {
        element = document.querySelector(element);
    }
    
    if (!element) return;
    
    const originalContent = element.innerHTML;
    element.dataset.originalContent = originalContent;
    element.disabled = true;
    
    element.innerHTML = `
        <span class="loading-spinner"></span>
        ${text}
    `;
    
    // 添加加载样式
    if (!document.querySelector('#loading-styles')) {
        const style = document.createElement('style');
        style.id = 'loading-styles';
        style.textContent = `
            .loading-spinner {
                display: inline-block;
                width: 16px;
                height: 16px;
                border: 2px solid #f3f3f3;
                border-top: 2px solid currentColor;
                border-radius: 50%;
                animation: spin 1s linear infinite;
                margin-right: 8px;
            }
            @keyframes spin {
                0% { transform: rotate(0deg); }
                100% { transform: rotate(360deg); }
            }
        `;
        document.head.appendChild(style);
    }
}

function hideLoading(element) {
    if (typeof element === 'string') {
        element = document.querySelector(element);
    }
    
    if (!element) return;
    
    const originalContent = element.dataset.originalContent;
    if (originalContent) {
        element.innerHTML = originalContent;
        element.disabled = false;
        delete element.dataset.originalContent;
    }
}

// AJAX请求封装
function request(url, options = {}) {
    const defaultOptions = {
        method: 'GET',
        headers: {
            'Content-Type': 'application/json',
        },
    };
    
    const config = { ...defaultOptions, ...options };
    
    return fetch(url, config)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .catch(error => {
            console.error('Request failed:', error);
            showNotification('请求失败，请稍后重试', 'error');
            throw error;
        });
}

// 格式化数字
function formatNumber(num) {
    if (num >= 1000000) {
        return (num / 1000000).toFixed(1) + 'M';
    } else if (num >= 1000) {
        return (num / 1000).toFixed(1) + 'K';
    }
    return num.toString();
}

// 格式化时间
function formatTime(timestamp) {
    const date = new Date(timestamp);
    const now = new Date();
    const diff = now - date;
    
    if (diff < 60000) { // 1分钟内
        return '刚刚';
    } else if (diff < 3600000) { // 1小时内
        return Math.floor(diff / 60000) + '分钟前';
    } else if (diff < 86400000) { // 1天内
        return Math.floor(diff / 3600000) + '小时前';
    } else if (diff < 2592000000) { // 30天内
        return Math.floor(diff / 86400000) + '天前';
    } else {
        return date.toLocaleDateString();
    }
}

// 导出全局函数
window.showNotification = showNotification;
window.showLoading = showLoading;
window.hideLoading = hideLoading;
window.request = request;
window.formatNumber = formatNumber;
window.formatTime = formatTime;