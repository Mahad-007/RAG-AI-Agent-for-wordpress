/**
 * WP RAG Chatbot — Frontend Chat Widget
 */
(function () {
    'use strict';

    const CONFIG = window.wpRagChatbot || {};
    const API_URL = CONFIG.restUrl || '/wp-json/rag-chatbot/v1/';
    const WIDGET_COLOR = CONFIG.widgetColor || '#6C63FF';
    const WIDGET_POSITION = CONFIG.widgetPosition || 'bottom-right';
    const WELCOME_MSG = CONFIG.welcomeMessage || 'Hi there! 👋 How can I help you today?';
    const BOT_NAME = CONFIG.botName || 'AI Assistant';
    const LEAD_TRIGGER = parseInt(CONFIG.leadTrigger) || 3;
    const COMPANY_PHONE = CONFIG.companyPhone || '';

    const SESSION_KEY = 'wp_rag_session_id';
    const HISTORY_KEY = 'wp_rag_chat_history';
    const LEAD_KEY = 'wp_rag_lead_submitted';
    const OPEN_KEY = 'wp_rag_chat_open';

    let sessionId = getOrCreateSession();
    let messageCount = 0;
    let isOpen = false;
    let isSending = false;
    let leadSubmitted = localStorage.getItem(LEAD_KEY) === 'true';
    let leadFormShown = false;

    // ====================================
    // SESSION MANAGEMENT
    // ====================================
    function getOrCreateSession() {
        let id = localStorage.getItem(SESSION_KEY);
        if (!id) {
            id = generateUUID();
            localStorage.setItem(SESSION_KEY, id);
        }
        return id;
    }

    function generateUUID() {
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
            const r = (Math.random() * 16) | 0;
            const v = c === 'x' ? r : (r & 0x3) | 0x8;
            return v.toString(16);
        });
    }

    // ====================================
    // HISTORY PERSISTENCE
    // ====================================
    function saveHistory(messages) {
        try {
            localStorage.setItem(HISTORY_KEY, JSON.stringify(messages));
        } catch (e) {
            // Storage full, clear old history
            localStorage.removeItem(HISTORY_KEY);
        }
    }

    function loadHistory() {
        try {
            const data = localStorage.getItem(HISTORY_KEY);
            return data ? JSON.parse(data) : [];
        } catch (e) {
            return [];
        }
    }

    // ====================================
    // BUILD THE WIDGET
    // ====================================
    function createWidget() {
        // Apply custom color
        document.documentElement.style.setProperty('--chat-primary', WIDGET_COLOR);
        document.documentElement.style.setProperty('--chat-primary-dark', darkenColor(WIDGET_COLOR, 20));
        document.documentElement.style.setProperty('--chat-primary-light', lightenColor(WIDGET_COLOR, 0.1));
        
        // Also apply to body to ensure inheritance is definitely caught
        document.body.style.setProperty('--chat-primary', WIDGET_COLOR);
        document.body.style.setProperty('--chat-primary-dark', darkenColor(WIDGET_COLOR, 20));
        document.body.style.setProperty('--chat-primary-light', lightenColor(WIDGET_COLOR, 0.1));

        const posClass = WIDGET_POSITION === 'bottom-left' ? 'bottom-left' : '';

        // FAB Button
        const fab = document.createElement('button');
        fab.className = `wp-rag-fab ${posClass}`;
        fab.innerHTML = `
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
            </svg>
            <div class="wp-rag-fab-dot"></div>
        `;
        fab.addEventListener('click', toggleChat);

        // Chat Window
        const chatWindow = document.createElement('div');
        chatWindow.className = `wp-rag-chat-window ${posClass}`;
        chatWindow.id = 'wp-rag-chat-window';
        chatWindow.innerHTML = `
            <div class="wp-rag-chat-header" style="background: linear-gradient(135deg, ${WIDGET_COLOR}, ${darkenColor(WIDGET_COLOR, 20)});">
                <div class="wp-rag-chat-header-info">
                    <div class="wp-rag-chat-avatar">🤖</div>
                    <div class="wp-rag-chat-header-text">
                        <h3>${escapeHtml(BOT_NAME)}</h3>
                        <p>Online • Ready to help</p>
                    </div>
                </div>
                <button class="wp-rag-chat-close" id="wp-rag-close">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>
            <div class="wp-rag-chat-messages" id="wp-rag-messages"></div>
            <div class="wp-rag-chat-input">
                <input type="text" id="wp-rag-input" placeholder="Type your message..." autocomplete="off">
                <button class="wp-rag-chat-send" id="wp-rag-send">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="22" y1="2" x2="11" y2="13"></line>
                        <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
                    </svg>
                </button>
            </div>
        `;

        document.body.appendChild(chatWindow);
        document.body.appendChild(fab);

        // Event listeners
        document.getElementById('wp-rag-close').addEventListener('click', toggleChat);
        document.getElementById('wp-rag-send').addEventListener('click', sendMessage);
        document.getElementById('wp-rag-input').addEventListener('keypress', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });

        // Restore chat state
        const history = loadHistory();
        if (history.length > 0) {
            history.forEach(msg => {
                appendMessage(msg.role, msg.content, msg.sources, false);
            });
            messageCount = history.filter(m => m.role === 'user').length;
            // Remove notification dot
            const dot = fab.querySelector('.wp-rag-fab-dot');
            if (dot) dot.remove();
        } else {
            // Show welcome message
            appendMessage('bot', WELCOME_MSG, null, false);
        }

        // Restore open state
        if (localStorage.getItem(OPEN_KEY) === 'true') {
            toggleChat();
        }
    }

    // ====================================
    // TOGGLE CHAT
    // ====================================
    function toggleChat() {
        const chatWindow = document.getElementById('wp-rag-chat-window');
        const fab = document.querySelector('.wp-rag-fab');

        isOpen = !isOpen;
        chatWindow.classList.toggle('open', isOpen);
        fab.classList.toggle('open', isOpen);

        // Remove notification dot
        const dot = fab.querySelector('.wp-rag-fab-dot');
        if (dot && isOpen) dot.remove();

        // Update FAB icon
        if (isOpen) {
            fab.innerHTML = `
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            `;
            localStorage.setItem(OPEN_KEY, 'true');
            scrollToBottom();
            document.getElementById('wp-rag-input').focus();
        } else {
            fab.innerHTML = `
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                </svg>
            `;
            localStorage.setItem(OPEN_KEY, 'false');
        }
    }

    // ====================================
    // SEND MESSAGE
    // ====================================
    function sendMessage() {
        if (isSending) return;

        const input = document.getElementById('wp-rag-input');
        const message = input.value.trim();
        if (!message) return;

        input.value = '';
        isSending = true;
        messageCount++;

        // Disable send button
        document.getElementById('wp-rag-send').disabled = true;

        // Show user message
        appendMessage('user', message, null, true);

        // Show typing indicator
        showTyping();

        // Send to API
        fetch(API_URL + 'chat', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                session_id: sessionId,
                message: message,
            }),
        })
            .then(res => res.json())
            .then(data => {
                hideTyping();
                isSending = false;
                document.getElementById('wp-rag-send').disabled = false;

                if (data.error) {
                    appendMessage('bot', 'Sorry, something went wrong. Please try again.', null, true);
                    return;
                }

                appendMessage('bot', data.response, data.sources, true);

                // Check if we should show lead form
                if (data.lead_prompt && !leadSubmitted && !leadFormShown) {
                    showLeadForm();
                }
            })
            .catch(err => {
                hideTyping();
                isSending = false;
                document.getElementById('wp-rag-send').disabled = false;
                appendMessage('bot', 'Sorry, I\'m having trouble connecting. Please try again later.', null, true);
            });
    }

    // ====================================
    // MESSAGE DISPLAY
    // ====================================
    function appendMessage(role, content, sources, save) {
        const messagesContainer = document.getElementById('wp-rag-messages');
        const isBot = role === 'bot' || role === 'assistant';

        const wrapper = document.createElement('div');
        wrapper.className = `wp-rag-msg ${isBot ? 'wp-rag-msg-bot' : 'wp-rag-msg-user'}`;

        const avatar = document.createElement('div');
        avatar.className = 'wp-rag-msg-avatar';
        avatar.textContent = isBot ? '🤖' : '👤';

        const bubble = document.createElement('div');
        bubble.className = 'wp-rag-msg-bubble';
        bubble.innerHTML = formatContent(content);

        // Sources are intentionally hidden from view as per user request
        // The data is still available if needed for debugging but not shown to user

        wrapper.appendChild(avatar);
        wrapper.appendChild(bubble);
        messagesContainer.appendChild(wrapper);

        scrollToBottom();

        // Save to history
        if (save) {
            const history = loadHistory();
            history.push({ role: isBot ? 'bot' : 'user', content, sources });
            saveHistory(history);
        }
    }

    function formatContent(text) {
        if (!text) return '';
        // Convert markdown-like formatting
        let html = escapeHtml(text);
        // Bold
        html = html.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
        // Italic
        html = html.replace(/\*(.*?)\*/g, '<em>$1</em>');
        // Line breaks
        html = html.replace(/\n/g, '<br>');
        // Lists
        html = html.replace(/^- (.*?)$/gm, '• $1');
        return html;
    }

    // ====================================
    // TYPING INDICATOR
    // ====================================
    function showTyping() {
        const messagesContainer = document.getElementById('wp-rag-messages');
        const typing = document.createElement('div');
        typing.className = 'wp-rag-typing';
        typing.id = 'wp-rag-typing';
        typing.innerHTML = `
            <div class="wp-rag-typing-avatar">🤖</div>
            <div class="wp-rag-typing-dots">
                <span></span>
                <span></span>
                <span></span>
            </div>
        `;
        messagesContainer.appendChild(typing);
        scrollToBottom();
    }

    function hideTyping() {
        const typing = document.getElementById('wp-rag-typing');
        if (typing) typing.remove();
    }

    // ====================================
    // LEAD CAPTURE FORM
    // ====================================
    function showLeadForm() {
        leadFormShown = true;
        const messagesContainer = document.getElementById('wp-rag-messages');

        const form = document.createElement('div');
        form.className = 'wp-rag-lead-form';
        form.id = 'wp-rag-lead-form';
        form.innerHTML = `
            <h4>📞 Stay Connected!</h4>
            <p>Share your contact info and we'll be able to follow up with you.</p>
            <div class="wp-rag-lead-field">
                <input type="tel" id="wp-rag-lead-phone" placeholder="Phone: (555) 123-4567" maxlength="14">
                <div class="wp-rag-lead-error" id="wp-rag-phone-error">Please enter a valid US phone number</div>
            </div>
            <div class="wp-rag-lead-field">
                <input type="text" id="wp-rag-lead-name" placeholder="Name (optional)">
            </div>
            <div class="wp-rag-lead-field">
                <input type="email" id="wp-rag-lead-email" placeholder="Email (optional)">
            </div>
            <div class="wp-rag-lead-actions">
                <button class="wp-rag-lead-submit" id="wp-rag-lead-submit">Submit</button>
                <button class="wp-rag-lead-skip" id="wp-rag-lead-skip">Skip</button>
            </div>
        `;

        messagesContainer.appendChild(form);
        scrollToBottom();

        // Phone formatting
        document.getElementById('wp-rag-lead-phone').addEventListener('input', function (e) {
            let val = e.target.value.replace(/\D/g, '');
            
            if (val.length > 10) val = val.substring(0, 10);

            if (val.length >= 6) {
                e.target.value = '(' + val.substring(0, 3) + ') ' + val.substring(3, 6) + '-' + val.substring(6);
            } else if (val.length >= 3) {
                e.target.value = '(' + val.substring(0, 3) + ') ' + val.substring(3);
            } else if (val.length > 0) {
                e.target.value = '(' + val;
            } else {
                e.target.value = '';
            }
        });

        document.getElementById('wp-rag-lead-submit').addEventListener('click', submitLead);
        document.getElementById('wp-rag-lead-skip').addEventListener('click', skipLead);
    }

    function submitLead() {
        const phone = document.getElementById('wp-rag-lead-phone').value.trim();
        const name = document.getElementById('wp-rag-lead-name').value.trim();
        const email = document.getElementById('wp-rag-lead-email').value.trim();
        const phoneError = document.getElementById('wp-rag-phone-error');
        const phoneInput = document.getElementById('wp-rag-lead-phone');

        // Validate phone
        if (phone) {
            const cleanPhone = phone.replace(/\D/g, '');
            // Valid US Format: 10 digits, Area Code (1st digit) 2-9
            if (cleanPhone.length !== 10 || cleanPhone[0] === '0' || cleanPhone[0] === '1') {
                phoneInput.classList.add('error');
                phoneError.textContent = 'Please enter a valid US phone number (e.g., (555) 123-4567)';
                phoneError.style.display = 'block';
                return;
            }
            phoneInput.classList.remove('error');
            phoneError.style.display = 'none';
        }

        if (!phone && !name && !email) {
            phoneInput.classList.add('error');
            phoneError.textContent = 'Please provide at least one contact detail';
            phoneError.style.display = 'block';
            return;
        }

        const submitBtn = document.getElementById('wp-rag-lead-submit');
        submitBtn.textContent = 'Submitting...';
        submitBtn.disabled = true;

        fetch(API_URL + 'lead', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                session_id: sessionId,
                phone, name, email,
            }),
        })
            .then(res => res.json())
            .then(data => {
                if (data.error) {
                    phoneInput.classList.add('error');
                    phoneError.textContent = data.error;
                    phoneError.style.display = 'block';
                    submitBtn.textContent = 'Submit';
                    submitBtn.disabled = false;
                    return;
                }

                leadSubmitted = true;
                localStorage.setItem(LEAD_KEY, 'true');

                const form = document.getElementById('wp-rag-lead-form');
                form.innerHTML = '<p style="text-align:center;color:#10B981;font-weight:600;padding:12px 0;">✅ Thank you! We\'ll be in touch.</p>';
                setTimeout(() => form.remove(), 3000);
            })
            .catch(() => {
                submitBtn.textContent = 'Submit';
                submitBtn.disabled = false;
            });
    }

    function skipLead() {
        const form = document.getElementById('wp-rag-lead-form');
        if (form) form.remove();
        leadFormShown = false; // Allow re-showing later maybe
    }

    // ====================================
    // UTILITIES
    // ====================================
    function scrollToBottom() {
        const container = document.getElementById('wp-rag-messages');
        if (container) {
            requestAnimationFrame(() => {
                container.scrollTop = container.scrollHeight;
            });
        }
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function darkenColor(hex, amount) {
        if (!hex) return '#000000';
        hex = hex.replace('#', '');
        if (hex.length === 3) {
            hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2];
        } else if (hex.length !== 6) {
            return '#000000';
        }
        let r = Math.max(0, parseInt(hex.substring(0, 2), 16) - amount);
        let g = Math.max(0, parseInt(hex.substring(2, 4), 16) - amount);
        let b = Math.max(0, parseInt(hex.substring(4, 6), 16) - amount);
        return '#' + r.toString(16).padStart(2, '0') + g.toString(16).padStart(2, '0') + b.toString(16).padStart(2, '0');
    }

    function lightenColor(hex, alpha) {
        if (!hex) return `rgba(0, 0, 0, ${alpha})`;
        hex = hex.replace('#', '');
        if (hex.length === 3) {
            hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2];
        } else if (hex.length !== 6) {
            return `rgba(0, 0, 0, ${alpha})`;
        }
        let r = parseInt(hex.substring(0, 2), 16);
        let g = parseInt(hex.substring(2, 4), 16);
        let b = parseInt(hex.substring(4, 6), 16);
        return `rgba(${r}, ${g}, ${b}, ${alpha})`;
    }

    // ====================================
    // INIT
    // ====================================
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', createWidget);
    } else {
        createWidget();
    }
})();
