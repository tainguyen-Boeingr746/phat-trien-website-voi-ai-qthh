/**
 * FASTFOOD SUPPORT CHATBOX CONTROLLER
 * Tách biệt 2 kênh rõ ràng trong cùng 1 khung chat tiện lợi:
 * 1. Trợ lý AI 24/7: Tư vấn món ăn, combo, voucher, tra cứu đơn hàng tức thì
 * 2. Chat trực tiếp với Admin: Tin nhắn gửi thẳng tới cửa hàng (100% Admin phản hồi trực tiếp)
 */

(function (window, document) {
  'use strict';

  const CB_FALLBACK_SVG = {
    headset: '<path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/>',
    user: '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
    utensils: '<path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2v0a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>',
    banknote: '<rect width="20" height="12" x="2" y="6" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
    flame: '<path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/>',
    gift: '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5A4.8 8 0 0 1 12 8a4.8 8 0 0 1 4.5-5 2.5 2.5 0 0 1 0 5"/>',
    package: '<path d="M16.5 9.4 7.55 4.24"/><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" y1="22" x2="12" y2="12"/>',
    clock: '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/>',
    bulb: '<path d="M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5"/><path d="M9 18h6"/><path d="M10 22h4"/>',
    bolt: '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
    camera: '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
    calendar: '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
    alert: '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>',
    cart: '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>',
  };
  function cbIcon(name, size = 14) {
    if (typeof window.ffIcon === 'function') return window.ffIcon(name, size);
    const body = CB_FALLBACK_SVG[name] || CB_FALLBACK_SVG.headset;
    const s = Math.max(10, Number(size) || 14);
    return `<svg width="${s}" height="${s}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:inline-block;vertical-align:middle;flex-shrink:0;">${body}</svg>`;
  }

  const STORAGE_SESSION_KEY = 'fastfood_ai_session_id';
  const DEFAULT_FOOD_IMG = 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=600&auto=format&fit=crop&q=80';

  function detectFrontendBaseUrl() {
    const scriptEl = document.currentScript
      || Array.from(document.scripts).find(s => /chatbot\.js/i.test(s.src || ''));
    if (scriptEl && scriptEl.src) {
      return scriptEl.src.replace(/js\/chatbot\.js(\?.*)?$/i, '');
    }
    return window.location.pathname.includes('/pages/') ? '../' : './';
  }

  const FRONTEND_BASE = detectFrontendBaseUrl();
  const IS_STATIC_DEV_SERVER = ['5500', '5173', '3000', '8080'].includes(window.location.port) || window.location.protocol === 'file:';
  const API_BASE = IS_STATIC_DEV_SERVER
    ? 'http://127.0.0.1:5000/api/v1/chat'
    : `${FRONTEND_BASE}api/v1/chat`;

  const FASTFOODChatbot = {
    isOpen: false,
    isExpanded: false,
    currentChannel: 'ai',
    aiSessionId: null,
    adminSessionId: null,
    isSubmitting: false,
    initialized: false,
    lastRenderedMsgId: 0,
    renderedMessageIds: new Set(),
    pollTimer: null,
    supportStatus: { adminOnline: true, effectiveBusy: false, aiPaused: false },
    elements: {},

    async init() {
      if (this.initialized) return;
      if (window.location.pathname.includes('/admin/')) return;

      this.ensureStylesheet();

      if (!document.getElementById('ff-chatbot-wrapper')) {
        await this.injectChatbotHtml();
      }

      this.cacheElements();
      this.initSession();
      this.bindEvents();
      this.initialized = true;

      if (!this.isAuthenticated()) {
        this.renderGuestAuthGate();
        return;
      }

      this.bindRealtimeBridge();
      await this.loadHistory();
      this.joinSupportRoom();
    },

    resolveFrontendPath(relPath) {
      const clean = String(relPath || '').replace(/^\/+/, '');
      if (/^https?:\/\//i.test(clean)) return clean;
      return `${FRONTEND_BASE}${clean}`;
    },

    normalizeImageUrl(rawImg) {
      const img = String(rawImg || '').trim();
      if (!img) return DEFAULT_FOOD_IMG;
      if (/^https?:\/\//i.test(img) || img.startsWith('data:')) return img;
      if (img.startsWith('../')) return this.resolveFrontendPath(img.slice(3));
      if (img.startsWith('./')) return this.resolveFrontendPath(img.slice(2));
      if (img.startsWith('/')) return this.resolveFrontendPath(img.slice(1));
      return this.resolveFrontendPath(img);
    },

    ensureStylesheet() {
      if (document.querySelector('link[href*="chatbot.css"]')) return;
      const link = document.createElement('link');
      link.rel = 'stylesheet';
      link.href = this.resolveFrontendPath('css/chatbot.css');
      document.head.appendChild(link);
    },

    async injectChatbotHtml() {
      try {
        const res = await fetch(this.resolveFrontendPath('components/chatbot.html'));
        if (res.ok) {
          const html = await res.text();
          const div = document.createElement('div');
          div.innerHTML = html;
          if (div.firstElementChild) {
            document.body.appendChild(div.firstElementChild);
            return;
          }
        }
      } catch (_) { }
      this.injectFallbackHtml();
    },

    injectFallbackHtml() {
      const wrapper = document.createElement('div');
      wrapper.id = 'ff-chatbot-wrapper';
      wrapper.className = 'ff-chatbot-wrapper';
      wrapper.innerHTML = `
        <button type="button" class="ff-chat-trigger" id="ff-chat-trigger" aria-label="Mở khung chat hỗ trợ" title="Trợ lý AI & Chat trực tiếp với Admin">
          <div class="ff-trigger-glow"></div>
          <div class="ff-trigger-icon-wrap">
            <svg class="ff-icon-bot" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path>
            </svg>
            <svg class="ff-icon-close" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
          </div>
          <span class="ff-trigger-badge">24/7</span>
          <span class="ff-trigger-tooltip">Trợ lý AI & Chat với Admin FASTFOOD</span>
        </button>
        <section class="ff-chat-window" id="ff-chat-window" role="dialog" aria-modal="true" aria-label="Khung trò chuyện hỗ trợ khách hàng" hidden>
          <header class="ff-chat-header">
            <div class="ff-header-identity">
              <div class="ff-avatar-wrap">
                <span class="ff-avatar-icon" id="ff-header-avatar">${cbIcon('headset', 20)}</span>
                <span class="ff-status-dot online" id="ff-header-status-dot"></span>
              </div>
              <div class="ff-header-info">
                <div class="ff-header-title-row">
                  <h3 class="ff-chat-name" id="ff-chat-title">Hỗ trợ FASTFOOD</h3>
                  <span class="ff-verified-badge" title="Kênh hỗ trợ chính thức">✓</span>
                </div>
                <p class="ff-chat-status" id="ff-chat-status-text"><span class="ff-status-live-pill">24/7</span><span class="ff-status-subtext">Hỗ trợ tức thì</span></p>
              </div>
            </div>
            <div class="ff-header-actions">
              <button type="button" class="ff-btn-icon" id="ff-btn-new-chat" title="Cuộc trò chuyện mới"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"></path><path d="M21 3v5h-5"></path><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"></path><path d="M8 16H3v5"></path></svg></button>
              <button type="button" class="ff-btn-icon" id="ff-btn-expand" title="Mở rộng khung chat"><svg class="ff-icon-maximize" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h6v6"></path><path d="M9 21H3v-6"></path><path d="M21 3l-7 7"></path><path d="M3 21l7-7"></path></svg><svg class="ff-icon-restore" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none;"><path d="M4 14h6v6"></path><path d="M20 10h-6V4"></path><path d="M14 10l7-7"></path><path d="M10 14L3 21"></path></svg></button>
              <button type="button" class="ff-btn-icon" id="ff-btn-minimize" title="Thu nhỏ"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="5" y1="12" x2="19" y2="12"></line></svg></button>
              <button type="button" class="ff-btn-icon ff-btn-close" id="ff-btn-close" title="Đóng chat"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
            </div>
          </header>

          <div class="ff-chat-tabs-bar" id="ff-chat-tabs-bar" role="tablist">
            <button type="button" class="ff-chat-tab active" id="ff-tab-ai" data-channel="ai" role="tab" aria-selected="true">
              <span class="ff-tab-emoji">${cbIcon('headset', 14)}</span>
              <span class="ff-tab-title">Tư vấn 24/7</span>
            </button>
            <button type="button" class="ff-chat-tab" id="ff-tab-admin" data-channel="admin" role="tab" aria-selected="false">
              <span class="ff-tab-emoji">${cbIcon('user', 14)}</span>
              <span class="ff-tab-title">Chat với Admin</span>
              <span class="ff-tab-unread-dot" id="ff-tab-admin-dot" style="display: none;"></span>
            </button>
          </div>

          <div class="ff-chat-body" id="ff-chat-body-ai" aria-live="polite"></div>

          <div class="ff-chat-body" id="ff-chat-body-admin" aria-live="polite" style="display: none;">
            <div class="ff-direct-notice">
              <div class="ff-direct-notice-top">
                <span class="ff-direct-notice-icon">${cbIcon('user', 20)}</span>
                <div class="ff-direct-notice-text">
                  <strong>Kết nối trực tiếp với Admin FASTFOOD</strong>
                  <p>Tin nhắn tại đây được gửi thẳng tới Admin cửa hàng để hỗ trợ trực tiếp (không có AI tự động trả lời).</p>
                </div>
              </div>
              <div class="ff-direct-notice-tags">
                <span>${cbIcon('bolt', 12)} Nhắn trực tiếp</span>
                <span>${cbIcon('camera', 12)} Gửi ảnh dễ dàng</span>
                <span>${cbIcon('utensils', 12)} Nhận thẻ món ăn</span>
              </div>
            </div>
          </div>

          <div class="ff-quick-chips-wrap" id="ff-quick-chips-wrap">
            <div class="ff-quick-chips-label"><span id="ff-quick-chips-label-text">${cbIcon('bulb', 14)} Câu hỏi gợi ý</span></div>
            <div class="ff-quick-chips" id="ff-quick-chips" role="list" aria-label="Câu hỏi ví dụ">
              <button type="button" class="ff-chip-item" role="listitem" data-prompt="Hôm nay ăn gì? Món nào bán chạy nhất?">${cbIcon('utensils', 13)} Món bán chạy</button>
              <button type="button" class="ff-chip-item" role="listitem" data-prompt="Món nào dưới 50.000đ?">${cbIcon('banknote', 13)} Món dưới 50K</button>
              <button type="button" class="ff-chip-item" role="listitem" data-prompt="Có combo nào tiết kiệm không?">${cbIcon('flame', 13)} Gợi ý combo</button>
              <button type="button" class="ff-chip-item" role="listitem" data-prompt="Shop đang có voucher hay mã giảm giá nào không?">${cbIcon('gift', 13)} Hỏi voucher</button>
              <button type="button" class="ff-chip-item" role="listitem" data-prompt="Kiểm tra đơn hàng của tôi">${cbIcon('package', 13)} Kiểm tra đơn hàng</button>
              <button type="button" class="ff-chip-item" role="listitem" data-prompt="Quán mở cửa từ mấy giờ và phí ship bao nhiêu?">${cbIcon('clock', 13)} Giờ mở &amp; ship</button>
            </div>
          </div>

          <footer class="ff-chat-footer">
            <div class="ff-chat-upload-preview" id="ff-chat-upload-preview" style="display: none;">
              <div class="ff-preview-thumb-wrap">
                <img id="ff-preview-thumb" src="" alt="Xem trước ảnh" />
                <button type="button" class="ff-btn-remove-preview" id="ff-btn-remove-preview" title="Hủy ảnh" aria-label="Hủy ảnh">&times;</button>
              </div>
              <div class="ff-preview-meta">
                <span class="ff-preview-filename" id="ff-preview-filename"></span>
                <span class="ff-preview-filesize" id="ff-preview-filesize"></span>
              </div>
            </div>

            <form class="ff-chat-form" id="ff-chat-form" autocomplete="off">
              <input type="file" id="ff-chat-file-input" accept="image/jpeg,image/png,image/webp" style="display: none;" />
              <button type="button" class="ff-chat-attach-btn" id="ff-chat-attach-btn" title="Gửi ảnh (JPG, PNG, WEBP tối đa 5MB)" aria-label="Đính kèm ảnh">
                <svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path>
                  <circle cx="12" cy="13" r="4"></circle>
                </svg>
              </button>
              <input type="text" class="ff-chat-input" id="ff-chat-input" name="message" placeholder="Hỏi món ngon, giá cả, voucher..." maxlength="1000" />
              <button type="submit" class="ff-chat-send-btn" id="ff-chat-send-btn" aria-label="Gửi tin nhắn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
              </button>
            </form>
            <div class="ff-chat-disclaimer" id="ff-chat-disclaimer"><span>${cbIcon('headset', 13)} Hỗ trợ nhanh 24/7 • Cần gặp cửa hàng hãy chuyển tab <strong>Chat với Admin</strong></span></div>
          </footer>
        </section>

        <div class="ff-chat-lightbox" id="ff-chat-lightbox" style="display: none;" role="dialog" aria-modal="true" aria-label="Xem ảnh phóng to">
          <div class="ff-lightbox-backdrop" id="ff-lightbox-backdrop"></div>
          <div class="ff-lightbox-content">
            <img id="ff-lightbox-img" src="" alt="Ảnh phóng to" />
            <button type="button" class="ff-lightbox-close" id="ff-lightbox-close" aria-label="Đóng (Esc)">&times;</button>
          </div>
        </div>
      `;
      document.body.appendChild(wrapper);
    },

    cacheElements() {
      this.elements = {
        wrapper: document.getElementById('ff-chatbot-wrapper'),
        trigger: document.getElementById('ff-chat-trigger'),
        window: document.getElementById('ff-chat-window'),
        tabAi: document.getElementById('ff-tab-ai'),
        tabAdmin: document.getElementById('ff-tab-admin'),
        adminDot: document.getElementById('ff-tab-admin-dot'),
        bodyAi: document.getElementById('ff-chat-body-ai') || document.getElementById('ff-chat-body'),
        bodyAdmin: document.getElementById('ff-chat-body-admin'),
        title: document.getElementById('ff-chat-title') || document.querySelector('.ff-chat-name'),
        avatar: document.getElementById('ff-header-avatar'),
        statusText: document.getElementById('ff-chat-status-text'),
        statusDot: document.getElementById('ff-header-status-dot'),
        disclaimer: document.getElementById('ff-chat-disclaimer'),
        quickChipsWrap: document.getElementById('ff-quick-chips-wrap'),
        quickChipsLabel: document.getElementById('ff-quick-chips-label-text'),
        quickChips: document.getElementById('ff-quick-chips'),
        form: document.getElementById('ff-chat-form'),
        input: document.getElementById('ff-chat-input'),
        btnSend: document.getElementById('ff-chat-send-btn'),
        btnClose: document.getElementById('ff-btn-close'),
        btnMinimize: document.getElementById('ff-btn-minimize'),
        btnExpand: document.getElementById('ff-btn-expand'),
        btnNewChat: document.getElementById('ff-btn-new-chat'),
        attachBtn: document.getElementById('ff-chat-attach-btn'),
        fileInput: document.getElementById('ff-chat-file-input'),
        uploadPreview: document.getElementById('ff-chat-upload-preview'),
        previewThumb: document.getElementById('ff-preview-thumb'),
        previewFilename: document.getElementById('ff-preview-filename'),
        previewFilesize: document.getElementById('ff-preview-filesize'),
        btnRemovePreview: document.getElementById('ff-btn-remove-preview'),
        lightbox: document.getElementById('ff-chat-lightbox'),
        lightboxImg: document.getElementById('ff-lightbox-img'),
        lightboxClose: document.getElementById('ff-lightbox-close'),
        lightboxBackdrop: document.getElementById('ff-lightbox-backdrop'),
      };
    },

    initSession() {
      // 1. Khởi tạo phiên riêng cho Trợ lý AI
      let aiSaved = localStorage.getItem('fastfood_ai_session_id');
      if (!aiSaved || !aiSaved.startsWith('ai_sess_')) {
        aiSaved = 'ai_sess_' + Math.random().toString(36).substring(2, 10) + Date.now().toString(36);
        localStorage.setItem('fastfood_ai_session_id', aiSaved);
      }
      this.aiSessionId = aiSaved;

      // 2. Khởi tạo phiên Chat trực tiếp với Admin
      let adminSaved = localStorage.getItem('fastfood_admin_session_id');
      const userId = this.getCurrentUserId();
      if (userId) {
        adminSaved = `admin_sess_u_${userId}`;
      } else if (!adminSaved || !adminSaved.startsWith('admin_sess_')) {
        adminSaved = 'admin_sess_' + Math.random().toString(36).substring(2, 10) + Date.now().toString(36);
      }
      localStorage.setItem('fastfood_admin_session_id', adminSaved);
      this.adminSessionId = adminSaved;

      const savedTab = localStorage.getItem('fastfood_chat_v2_channel');
      this.currentChannel = (savedTab === 'admin' || savedTab === 'ai') ? savedTab : 'ai';
    },

    switchChannel(channel) {
      if (channel !== 'ai' && channel !== 'admin') channel = 'ai';
      this.currentChannel = channel;
      localStorage.setItem('fastfood_chat_v2_channel', channel);

      const isAi = (channel === 'ai');

      if (this.elements.tabAi) {
        this.elements.tabAi.classList.toggle('active', isAi);
        this.elements.tabAi.setAttribute('aria-selected', isAi ? 'true' : 'false');
      }
      if (this.elements.tabAdmin) {
        this.elements.tabAdmin.classList.toggle('active', !isAi);
        this.elements.tabAdmin.setAttribute('aria-selected', !isAi ? 'true' : 'false');
      }
      if (this.elements.bodyAi) {
        this.elements.bodyAi.style.display = isAi ? 'flex' : 'none';
      }
      if (this.elements.bodyAdmin) {
        this.elements.bodyAdmin.style.display = isAi ? 'none' : 'flex';
      }
      if (!isAi && this.elements.adminDot) {
        this.elements.adminDot.style.display = 'none';
      }
      if (this.elements.avatar) {
        this.elements.avatar.innerHTML = window.ffIcon ? window.ffIcon(isAi ? 'headset' : 'user', 20) : (isAi ? 'CSKH' : 'AD');
      }
      if (this.elements.title) {
        this.elements.title.textContent = isAi ? 'Hỗ trợ FASTFOOD' : 'Chat với Admin FASTFOOD';
      }
      if (this.elements.statusText) {
        this.elements.statusText.innerHTML = isAi
          ? '<span class="ff-status-live-pill">24/7</span><span class="ff-status-subtext">Hỗ trợ tức thì</span>'
          : '<span class="ff-status-live-pill">Trực tiếp</span><span class="ff-status-subtext">Hỗ trợ từ cửa hàng</span>';
      }
      if (this.elements.input) {
        this.elements.input.placeholder = isAi
          ? 'Hỏi món ngon, giá cả, voucher, đơn hàng...'
          : 'Nhắn tin trực tiếp cho Admin FASTFOOD...';
      }
      if (!this.isAuthenticated()) {
        this.renderGuestAuthGate();
        return;
      }
      if (this.elements.quickChipsLabel) {
        const bulbIc = window.ffIcon ? window.ffIcon('bulb', 14) : '';
        this.elements.quickChipsLabel.innerHTML = isAi
          ? `${bulbIc} Câu hỏi gợi ý`
          : `${bulbIc} Câu hỏi gợi ý gửi cho Admin`;
      }
      if (this.elements.disclaimer) {
        const hsIc = window.ffIcon ? window.ffIcon('headset', 13) : '';
        const usrIc = window.ffIcon ? window.ffIcon('user', 13) : '';
        this.elements.disclaimer.innerHTML = isAi
          ? `<span>${hsIc} Hỗ trợ nhanh 24/7 • Cần gặp cửa hàng hãy chuyển tab <strong>Chat với Admin</strong></span>`
          : `<span>${usrIc} Chat trực tiếp với Admin • Tư vấn viên cửa hàng sẽ phản hồi</span>`;
      }

      this.scrollToBottom();
      setTimeout(() => this.elements.input?.focus(), 80);
    },

    getAuthToken() {
      return sessionStorage.getItem('fastfood_auth_token')
        || localStorage.getItem('fastfood_auth_token')
        || null;
    },

    getCurrentCustomerName() {
      try {
        if (window.FASTFOOD_USER && window.FASTFOOD_USER.full_name) {
          return window.FASTFOOD_USER.full_name;
        }
        if (window.FASTFOOD_USER && window.FASTFOOD_USER.name) {
          return window.FASTFOOD_USER.name;
        }
        const u = window.StorageManager?.getUser?.();
        if (u?.full_name || u?.name) return u.full_name || u.name;
      } catch (_) { }
      return 'Khách hàng';
    },

    getCurrentUserId() {
      try {
        if (typeof window.FASTFOOD_USER !== 'undefined') {
          return (window.FASTFOOD_USER && window.FASTFOOD_USER.id)
            ? parseInt(window.FASTFOOD_USER.id, 10)
            : null;
        }
        const u = window.StorageManager?.getUser?.();
        if (u?.isLoggedIn && u?.id) return parseInt(u.id, 10);
      } catch (_) { }
      return null;
    },

    isAuthenticated() {
      return Boolean(this.getCurrentUserId());
    },

    getAuthUrls() {
      const next = encodeURIComponent(`${window.location.pathname}${window.location.search}`);
      return {
        loginUrl: this.resolveFrontendPath(`login.php?redirect=${next}`),
        registerUrl: this.resolveFrontendPath(`register.php?redirect=${next}`),
      };
    },

    renderGuestAuthGate() {
      const { window: chatWindow, bodyAi, bodyAdmin, disclaimer } = this.elements;
      if (chatWindow) {
        chatWindow.classList.add('is-guest-locked');
      }
      const { loginUrl, registerUrl } = this.getAuthUrls();
      const lockIc = window.ffIcon
        ? window.ffIcon('lock', 24)
        : '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';

      const buildCardHtml = (isAdminTab) => `
        <div class="ff-chat-auth-gate" role="region" aria-label="Yêu cầu đăng nhập để chat">
          <div class="ff-auth-gate-icon" aria-hidden="true">${lockIc}</div>
          <h4 class="ff-auth-gate-title">${isAdminTab ? 'Đăng nhập để chat với Admin' : 'Đăng nhập để sử dụng Trợ lý Chat'}</h4>
          <p class="ff-auth-gate-desc">
            ${isAdminTab
              ? 'Vui lòng đăng nhập hoặc đăng ký tài khoản thành viên để nhắn tin trực tiếp với cửa hàng FASTFOOD.'
              : 'Vui lòng đăng nhập hoặc đăng ký tài khoản để hỏi món ngon, nhận tư vấn voucher và kiểm tra đơn hàng.'}
          </p>
          <div class="ff-auth-gate-actions">
            <a href="${loginUrl}" class="ff-auth-gate-btn ff-auth-gate-btn-primary">Đăng Nhập</a>
            <a href="${registerUrl}" class="ff-auth-gate-btn ff-auth-gate-btn-secondary">Đăng Ký</a>
          </div>
        </div>
      `;

      if (bodyAi) bodyAi.innerHTML = buildCardHtml(false);
      if (bodyAdmin) bodyAdmin.innerHTML = buildCardHtml(true);

      if (disclaimer) {
        const lockSmall = window.ffIcon ? window.ffIcon('lock', 13) : '';
        disclaimer.innerHTML = `<span>${lockSmall} Vui lòng <strong>Đăng nhập / Đăng ký</strong> để trò chuyện với cửa hàng</span>`;
      }
    },

    handleImageSelect(file) {
      if (!this.isAuthenticated()) {
        this.renderGuestAuthGate();
        return;
      }
      if (!file) return;

      const allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
      const ext = (file.name.split('.').pop() || '').toLowerCase();
      const isAllowedExt = allowedExts.includes(ext);
      const isAllowedMime = /^image\/(jpeg|png|webp)$/i.test(file.type);

      if (!isAllowedExt || !isAllowedMime) {
        window.UIComponents?.showToast?.('Chỉ chấp nhận tệp hình ảnh JPG, PNG hoặc WEBP.', 'warning');
        if (this.elements.fileInput) this.elements.fileInput.value = '';
        return;
      }

      const maxSize = 5 * 1024 * 1024; // 5MB
      if (file.size > maxSize) {
        window.UIComponents?.showToast?.('Dung lượng ảnh vượt quá 5MB. Vui lòng chọn ảnh nhỏ hơn.', 'warning');
        if (this.elements.fileInput) this.elements.fileInput.value = '';
        return;
      }

      if (this.selectedImagePreviewUrl) {
        URL.revokeObjectURL(this.selectedImagePreviewUrl);
      }

      this.selectedImageFile = file;
      this.selectedImagePreviewUrl = URL.createObjectURL(file);

      if (this.elements.previewThumb) {
        this.elements.previewThumb.src = this.selectedImagePreviewUrl;
      }
      if (this.elements.previewFilename) {
        this.elements.previewFilename.textContent = file.name;
      }
      if (this.elements.previewFilesize) {
        const kb = Math.round(file.size / 1024);
        this.elements.previewFilesize.textContent = kb >= 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${kb} KB`;
      }
      if (this.elements.uploadPreview) {
        this.elements.uploadPreview.style.display = 'flex';
      }

      setTimeout(() => this.elements.input?.focus(), 50);
    },

    cancelImagePreview() {
      if (this.selectedImagePreviewUrl) {
        URL.revokeObjectURL(this.selectedImagePreviewUrl);
        this.selectedImagePreviewUrl = null;
      }
      this.selectedImageFile = null;
      if (this.elements.fileInput) {
        this.elements.fileInput.value = '';
      }
      if (this.elements.uploadPreview) {
        this.elements.uploadPreview.style.display = 'none';
      }
      if (this.elements.previewThumb) {
        this.elements.previewThumb.src = '';
      }
    },

    openLightbox(imgSrc, altText = 'Xem ảnh phóng to') {
      if (!this.elements.lightbox || !imgSrc) return;
      if (this.elements.lightboxImg) {
        this.elements.lightboxImg.src = imgSrc;
        this.elements.lightboxImg.alt = altText;
      }
      this.elements.lightbox.style.display = 'flex';
    },

    closeLightbox() {
      if (!this.elements.lightbox) return;
      this.elements.lightbox.style.display = 'none';
      if (this.elements.lightboxImg) {
        this.elements.lightboxImg.src = '';
      }
    },

    bindEvents() {
      const { trigger, btnClose, btnMinimize, btnExpand, btnNewChat, form, quickChips, tabAi, tabAdmin } = this.elements;

      trigger?.addEventListener('click', () => this.toggleChat());
      btnClose?.addEventListener('click', () => this.toggleChat(false));
      btnMinimize?.addEventListener('click', () => this.toggleChat(false));
      btnExpand?.addEventListener('click', () => this.toggleExpand());
      btnNewChat?.addEventListener('click', () => this.startNewSession());

      // Chuyển đổi giữa Trợ lý AI và Chat trực tiếp với Admin
      tabAi?.addEventListener('click', () => this.switchChannel('ai'));
      tabAdmin?.addEventListener('click', () => this.switchChannel('admin'));

      // Bấm câu hỏi ví dụ gửi nhanh theo kênh đang mở
      quickChips?.addEventListener('click', (e) => {
        const chip = e.target.closest('.ff-chip-item');
        if (!chip || this.isSubmitting || chip.disabled) return;
        const prompt = chip.dataset.prompt || chip.dataset.query || chip.textContent.trim();
        if (prompt) {
          chip.disabled = true;
          setTimeout(() => { chip.disabled = false; }, 1200);
          this.sendMessage(prompt);
        }
      });

      // Nút đính kèm ảnh và chọn file
      this.elements.attachBtn?.addEventListener('click', () => {
        this.elements.fileInput?.click();
      });

      this.elements.fileInput?.addEventListener('change', (e) => {
        const file = e.target.files?.[0];
        if (file) {
          this.handleImageSelect(file);
        }
      });

      this.elements.btnRemovePreview?.addEventListener('click', () => {
        this.cancelImagePreview();
      });

      // Lightbox close events
      this.elements.lightboxClose?.addEventListener('click', () => this.closeLightbox());
      this.elements.lightboxBackdrop?.addEventListener('click', () => this.closeLightbox());

      // Phát tín hiệu "Khách hàng đang soạn tin..." sang Admin khi gõ ở tab Admin
      this.elements.input?.addEventListener('input', () => {
        if (this.currentChannel !== 'admin' || !this.isAuthenticated()) return;
        const hasText = Boolean(this.elements.input.value.trim());
        const now = Date.now();
        if (hasText) {
          if (!this._lastCustomerTypingAt || now - this._lastCustomerTypingAt > 1100) {
            this._lastCustomerTypingAt = now;
            this.emitCustomerTyping(true);
          }
          clearTimeout(this._customerTypingIdleTimer);
          this._customerTypingIdleTimer = setTimeout(() => {
            this.emitCustomerTyping(false);
          }, 2200);
        } else {
          clearTimeout(this._customerTypingIdleTimer);
          this.emitCustomerTyping(false);
        }
      });

      // Kéo thả ảnh (Drag & Drop)
      const chatWin = this.elements.window;
      if (chatWin) {
        ['dragenter', 'dragover'].forEach(name => {
          chatWin.addEventListener(name, (e) => {
            e.preventDefault();
            e.stopPropagation();
          }, false);
        });
        chatWin.addEventListener('drop', (e) => {
          e.preventDefault();
          e.stopPropagation();
          const file = e.dataTransfer?.files?.[0];
          if (file && file.type.startsWith('image/')) {
            this.handleImageSelect(file);
          }
        }, false);
      }

      // Dán ảnh từ clipboard (Paste)
      this.elements.input?.addEventListener('paste', (e) => {
        const items = e.clipboardData?.items;
        if (!items) return;
        for (let i = 0; i < items.length; i++) {
          if (items[i].type && items[i].type.indexOf('image') !== -1) {
            const file = items[i].getAsFile();
            if (file) {
              e.preventDefault();
              this.handleImageSelect(file);
              break;
            }
          }
        }
      });

      form?.addEventListener('submit', (e) => {
        e.preventDefault();
        const val = this.elements.input.value.trim();
        if (val || this.selectedImageFile) {
          this.sendMessage(val);
        }
      });

      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          if (this.elements.lightbox && this.elements.lightbox.style.display === 'flex') {
            this.closeLightbox();
            return;
          }
          if (this.isOpen) {
            this.toggleChat(false);
          }
        }
      });
    },

    bindRealtimeBridge() {
      // Khởi tạo socket nếu chưa chạy trên trang hiện tại
      if (typeof window.initFastfoodRealtime === 'function' && !window.FASTFOOD_SOCKET) {
        window.initFastfoodRealtime();
      }

      window.addEventListener('fastfood:socket-connected', () => {
        this.joinSupportRoom();
      });

      window.addEventListener('fastfood:support-status', (event) => {
        if (event.detail) {
          this.updateSupportStatusUI(event.detail);
        }
      });

      window.addEventListener('fastfood:support-message', (event) => {
        const payload = event.detail;
        if (!payload || !payload.message) return;
        const msg = payload.message;
        // Bỏ qua tin nhắn của chính khách hàng để tránh tạo bong bóng trùng lặp
        if (msg.sender === 'user' || msg.senderRole === 'customer') return;
        if (msg.sender === 'admin' || payload.sessionId === this.adminSessionId) {
          this.renderMessage(msg, 'admin');
          if (this.currentChannel !== 'admin' && this.elements.adminDot) {
            this.elements.adminDot.style.display = 'inline-block';
          }
          if (!this.isOpen && msg.sender === 'admin') {
            window.UIComponents?.showToast?.('Admin FASTFOOD vừa phản hồi tin nhắn của bạn!', 'info');
          }
        }
      });

      // Đồng bộ liên tab siêu tốc (< 15ms) qua BroadcastChannel và localStorage
      const handleChatSyncPayload = (data) => {
        if (!data) return;
        if (data.type === 'ADMIN_REPLIED') {
          if (!data.sessionId || data.sessionId === this.adminSessionId) {
            this.hideTyping('admin');
            if (data.message && typeof data.message === 'object') {
              this.renderMessage(data.message, 'admin');
            }
            if (this.currentChannel !== 'admin' && this.elements.adminDot) {
              this.elements.adminDot.style.display = 'inline-block';
            }
            this.syncLatestMessages();
          }
        } else if (data.type === 'ADMIN_TYPING') {
          if (!data.sessionId || data.sessionId === this.adminSessionId) {
            if (data.typing) {
              this.showTyping('admin', 'Admin đang soạn tin...');
              clearTimeout(this._adminTypingHideTimer);
              this._adminTypingHideTimer = setTimeout(() => {
                this.hideTyping('admin');
              }, 3500);
            } else {
              clearTimeout(this._adminTypingHideTimer);
              this.hideTyping('admin');
            }
          }
        }
      };

      try {
        if (typeof BroadcastChannel !== 'undefined') {
          this.broadcastChannel = new BroadcastChannel('fastfood_chat_realtime');
          this.broadcastChannel.onmessage = (event) => {
            handleChatSyncPayload(event.data);
          };
        }
      } catch (_) { }

      window.addEventListener('storage', (e) => {
        if (e.key === 'fastfood_chat_sync' && e.newValue) {
          try {
            handleChatSyncPayload(JSON.parse(e.newValue));
          } catch (_) { }
        }
      });
    },

    joinSupportRoom() {
      const socket = window.FASTFOOD_SOCKET;
      if (socket && socket.connected) {
        if (this.adminSessionId) socket.emit('support:join', { sessionId: this.adminSessionId });
        if (this.aiSessionId) socket.emit('support:join', { sessionId: this.aiSessionId });
      }
    },

    updateSupportStatusUI(status) {
      if (!status) return;
      this.supportStatus = { ...this.supportStatus, ...status };
      if (this.elements.statusText) {
        const isAi = (this.currentChannel !== 'admin');
        this.elements.statusText.innerHTML = isAi
          ? '<span class="ff-status-live-pill">AI 24/7</span><span class="ff-status-subtext">Hỗ trợ tức thì</span>'
          : '<span class="ff-status-live-pill">Trực tiếp</span><span class="ff-status-subtext">Hỗ trợ từ cửa hàng</span>';
      }
    },

    startPolling() {
      this.stopPolling();
      this.pollTimer = setInterval(() => {
        if (this.isOpen && !this.isSubmitting) {
          this.syncLatestMessages();
        }
      }, 4500);
    },

    stopPolling() {
      if (this.pollTimer) {
        clearInterval(this.pollTimer);
        this.pollTimer = null;
      }
    },

    async syncLatestMessages() {
      if (!this.isAuthenticated()) return;
      try {
        const token = this.getAuthToken();
        const headers = {};
        if (token) headers['Authorization'] = `Bearer ${token}`;

        // 1. Đồng bộ tin nhắn từ Kênh Admin trực tiếp
        if (this.adminSessionId) {
          const resAdmin = await fetch(`${API_BASE}/history?sessionId=${encodeURIComponent(this.adminSessionId)}`, { headers });
          if (resAdmin.ok) {
            const resultAdmin = await resAdmin.json();
            if (resultAdmin.success && Array.isArray(resultAdmin.data?.messages)) {
              let hasNewAdminReply = false;
              resultAdmin.data.messages.forEach(m => {
                if (m.id && !this.renderedMessageIds.has(String(m.id))) {
                  this.renderMessage(m, 'admin');
                  if (m.sender === 'admin') hasNewAdminReply = true;
                }
              });
              if (hasNewAdminReply && this.currentChannel !== 'admin' && this.elements.adminDot) {
                this.elements.adminDot.style.display = 'inline-block';
              }
            }
          }
        }

        // 2. Đồng bộ Kênh AI khi đang xem tab AI
        if (this.aiSessionId && this.currentChannel === 'ai') {
          const resAi = await fetch(`${API_BASE}/history?sessionId=${encodeURIComponent(this.aiSessionId)}`, { headers });
          if (resAi.ok) {
            const resultAi = await resAi.json();
            if (resultAi.success && Array.isArray(resultAi.data?.messages)) {
              resultAi.data.messages.forEach(m => {
                if (m.id && !this.renderedMessageIds.has(String(m.id))) {
                  this.renderMessage(m, 'ai');
                }
              });
            }
          }
        }
      } catch (_) { }
    },

    toggleChat(forceState) {
      this.isOpen = typeof forceState === 'boolean' ? forceState : !this.isOpen;
      const { trigger, window: chatWindow } = this.elements;

      if (this.isOpen) {
        chatWindow.removeAttribute('hidden');
        trigger.classList.add('is-active');
        if (window.innerWidth <= 640) {
          document.body.style.overflow = 'hidden';
        }
        this.switchChannel(this.currentChannel || 'ai');
        if (!this.isAuthenticated()) {
          this.stopPolling();
          return;
        }
        chatWindow.classList.remove('is-guest-locked');
        this.joinSupportRoom();
        this.syncLatestMessages();
        this.startPolling();
        this.scrollToBottom();
        setTimeout(() => this.elements.input?.focus(), 150);
      } else {
        chatWindow.setAttribute('hidden', '');
        trigger.classList.remove('is-active');
        document.body.style.overflow = '';
        this.stopPolling();
      }
    },

    toggleExpand() {
      this.isExpanded = !this.isExpanded;
      const { window: chatWindow, btnExpand } = this.elements;
      const maxIcon = btnExpand.querySelector('.ff-icon-maximize');
      const restoreIcon = btnExpand.querySelector('.ff-icon-restore');

      if (this.isExpanded) {
        chatWindow.classList.add('is-expanded');
        if (maxIcon) maxIcon.style.display = 'none';
        if (restoreIcon) restoreIcon.style.display = 'block';
        btnExpand.title = 'Thu gọn khung chat';
      } else {
        chatWindow.classList.remove('is-expanded');
        if (maxIcon) maxIcon.style.display = 'block';
        if (restoreIcon) restoreIcon.style.display = 'none';
        btnExpand.title = 'Mở rộng khung chat';
      }
      this.scrollToBottom();
    },

    async startNewSession() {
      if (!this.isAuthenticated()) {
        this.renderGuestAuthGate();
        return;
      }
      if (this.isSubmitting) return;

      const isAi = (this.currentChannel === 'ai');
      const channelName = isAi ? 'Trợ lý AI' : 'Admin';
      const confirmed = window.confirm(`Bắt đầu cuộc trò chuyện mới với ${channelName}?`);
      if (!confirmed) return;

      if (isAi) {
        if (this.elements.bodyAi) this.elements.bodyAi.innerHTML = '';
        this.aiSessionId = 'ai_sess_' + Math.random().toString(36).substring(2, 10) + Date.now().toString(36);
        localStorage.setItem('fastfood_ai_session_id', this.aiSessionId);
        this.renderDefaultWelcome();
      } else {
        if (this.elements.bodyAdmin) {
          const usrIc = window.ffIcon ? window.ffIcon('user', 20) : '';
          const boltIc = window.ffIcon ? window.ffIcon('bolt', 12) : '';
          const camIc = window.ffIcon ? window.ffIcon('camera', 12) : '';
          const dishIc = window.ffIcon ? window.ffIcon('utensils', 12) : '';
          this.elements.bodyAdmin.innerHTML = `
            <div class="ff-direct-notice">
              <div class="ff-direct-notice-top">
                <span class="ff-direct-notice-icon">${usrIc}</span>
                <div class="ff-direct-notice-text">
                  <strong>Kết nối trực tiếp với Admin FASTFOOD</strong>
                  <p>Tin nhắn tại đây được gửi thẳng tới Admin cửa hàng để hỗ trợ trực tiếp (không có AI tự động trả lời).</p>
                </div>
              </div>
              <div class="ff-direct-notice-tags">
                <span>${boltIc} Nhắn trực tiếp</span>
                <span>${camIc} Gửi ảnh dễ dàng</span>
                <span>${dishIc} Nhận thẻ món ăn</span>
              </div>
            </div>
          `;
        }
        const userId = this.getCurrentUserId();
        this.adminSessionId = userId ? `admin_sess_u_${userId}` : ('admin_sess_' + Math.random().toString(36).substring(2, 10) + Date.now().toString(36));
        localStorage.setItem('fastfood_admin_session_id', this.adminSessionId);
      }
      this.renderedMessageIds.clear();
    },

    async loadHistory() {
      await this.loadChannelHistory(this.aiSessionId, 'ai');
      await this.loadChannelHistory(this.adminSessionId, 'admin');
      this.switchChannel(this.currentChannel || 'ai');
    },

    async loadChannelHistory(sessionId, channel) {
      if (!sessionId) {
        if (channel === 'ai') this.renderDefaultWelcome();
        return;
      }
      try {
        const token = this.getAuthToken();
        const headers = {};
        if (token) headers['Authorization'] = `Bearer ${token}`;

        const res = await fetch(`${API_BASE}/history?sessionId=${encodeURIComponent(sessionId)}`, { headers });
        const result = await res.json();

        if (result.success && Array.isArray(result.data?.messages) && result.data.messages.length > 0) {
          result.data.messages.forEach(m => this.renderMessage(m, channel));
        } else if (channel === 'ai') {
          this.renderDefaultWelcome();
        }
      } catch (_) {
        if (channel === 'ai') this.renderDefaultWelcome();
      }
    },

    renderDefaultWelcome() {
      if (this.elements.bodyAi) {
        this.elements.bodyAi.innerHTML = '';
      }
      const welcomeText = `Xin chào bạn! Tôi là **Tư vấn viên FASTFOOD 24/7**\n\n`
        + `Mình có thể hỗ trợ bạn ngay lập tức:\n`
        + `• Gợi ý món ngon, bán chạy hôm nay\n`
        + `• Tìm món giá sinh viên, combo tiết kiệm (dưới 50K)\n`
        + `• Tư vấn voucher & mã giảm giá hiện có\n`
        + `• Tra cứu thực đơn & tình trạng đơn hàng\n\n`
        + `*Cần trao đổi trực tiếp với cửa hàng, hãy chuyển sang tab **"Chat với Admin"** ở trên nhé!*`;

      this.renderMessage({
        sender: 'assistant',
        message: welcomeText,
      }, 'ai');
    },

    buildLocalOfflineReply(userText) {
      const data = window.FASTFOOD_DATA;
      let products = Array.isArray(data?.products) && data.products.length > 0 ? data.products : [
        { id: '126', name: 'Burger Gà Teriyaki Kiểu Nhật Rong Biển', price: 49000, oldPrice: 59000, isBestSeller: true, image: 'https://images.unsplash.com/photo-1606755962773-d324e0a13086?w=600&auto=format&fit=crop&q=80', restaurantName: 'FASTFOOD Buôn Ma Thuột' },
        { id: '138', name: 'Bánh Mì Cuộn Gà Giòn Sốt Caesar Phô Mai', price: 49000, oldPrice: 49000, isBestSeller: true, image: 'https://images.unsplash.com/photo-1626700051175-6818013e1d4f?w=600&auto=format&fit=crop&q=80', restaurantName: 'FASTFOOD Buôn Ma Thuột' },
        { id: '43', name: 'Trà Sữa Oolong Nướng Trân Châu Hoàng Kim (Size L)', price: 50000, oldPrice: 50000, isBestSeller: true, image: '/assets/images/foods/tra-sua-oolong.jpg', restaurantName: 'FASTFOOD Buôn Ma Thuột' },
        { id: '254', name: 'Bắp Xào Bơ Tép Khô Mỡ Hành Thơm Lừng', price: 25000, oldPrice: 25000, isBestSeller: true, image: '/assets/images/foods/bap-xao.jpg', restaurantName: 'FASTFOOD Buôn Ma Thuột' }
      ];
      const norm = String(userText || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[đĐ]/g, 'd')
        .toLowerCase();

      let matched = [];
      let reply = '';
      const cleanNoDots = norm.replace(/\./g, '');
      const budgetMatch = cleanNoDots.match(/duoi\s*(\d+)\s*(k|000)?/);

      if (/^(?:xin chao|hello|hi|hey|alo|chao(?: ban| shop| ad| admin)?)\b/.test(norm.trim())) {
        return {
          reply: 'Dạ FASTFOOD xin chào bạn! Rất vui được hỗ trợ bạn hôm nay.\nBạn đang cần tìm món ăn ngon, xem khuyến mãi hay tra cứu đơn hàng nào ạ?',
          products: [],
        };
      }

      if (/\b(combo|set|khuyen mai|uu dai|voucher|ma giam gia)\b/.test(norm)) {
        matched = products.filter(p => /combo|set/i.test(p.name)).slice(0, 4);
        if (matched.length === 0) matched = products.slice(0, 4);
        reply = 'Dưới đây là các **Combo & Món ưu đãi** nổi bật tại FASTFOOD:\n\n';
      } else if (budgetMatch || /\b(duoi 50|gia re|tiet kiem|sinh vien)\b/.test(norm)) {
        let maxPrice = 50000;
        if (budgetMatch) {
          const val = Number(budgetMatch[1]);
          maxPrice = budgetMatch[2] === 'k' ? val * 1000 : (val < 1000 ? val * 1000 : val);
        }
        matched = products.filter(p => Number(p.price) <= maxPrice).slice(0, 5);
        reply = `Gợi ý món ngon giá **dưới ${new Intl.NumberFormat('vi-VN').format(maxPrice)}đ**:\n\n`;
      } else if (/\b(hom nay an gi|ban chay|best seller|mon hot|goi y|thuc don|menu)\b/.test(norm)) {
        matched = products.filter(p => p.isBestSeller).slice(0, 5);
        reply = 'Top món **bán chạy nhất** tại FASTFOOD hôm nay:\n\n';
      } else if (/\b(burger|ga ran|canh ga|dui ga|tra sua|tra dao|tra chanh|pizza|com tam|com suon|com ga|com|pho|bun|mi y|spaghetti|lasagna|khoai tay|pho mai|xuc xich|salad|sushi|ca phe|sinh to|sua chua|nuoc ep|nuoc ngot|banh mi|tiramisu|matcha|tau hu)\b/.test(norm)) {
        const kwMatch = norm.match(/\b(burger|ga ran|canh ga|dui ga|tra sua|tra dao|tra chanh|pizza|com tam|com suon|com ga|com|pho|bun|mi y|spaghetti|lasagna|khoai tay|pho mai|xuc xich|salad|sushi|ca phe|sinh to|sua chua|nuoc ep|nuoc ngot|banh mi|tiramisu|matcha|tau hu)\b/);
        matched = products.filter(p => p.name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[đĐ]/g, 'd').toLowerCase().includes(kwMatch[1])).slice(0, 4);
        if (matched.length === 0) matched = products.filter(p => p.isBestSeller).slice(0, 4);
        reply = 'Một số món ngon phù hợp tại FASTFOOD dành cho bạn:\n\n';
      } else {
        return {
          reply: 'Xin lỗi, tôi chưa tìm thấy thông tin này vì nằm ngoài phạm vi món ăn và đơn hàng của **FASTFOOD**.\n\nBạn có thể hỏi mình về thực đơn món ăn, món dưới 50K, combo/voucher hoặc chuyển sang tab **"Chat với Admin"** nhé!',
          products: [],
        };
      }

      matched.forEach((p, i) => {
        reply += `${i + 1}. **${p.name}** – ${new Intl.NumberFormat('vi-VN').format(p.price)}đ\n`;
      });

      return {
        reply,
        products: matched.map(p => ({
          id: p.id,
          name: p.name,
          price: Number(p.price),
          originalPrice: Number(p.oldPrice || p.price),
          discountPercent: p.oldPrice && p.oldPrice > p.price ? Math.round(((p.oldPrice - p.price) / p.oldPrice) * 100) : 0,
          restaurantName: p.restaurantName || 'FASTFOOD',
          image: p.image,
          imageCredit: p.imageCredit,
        })),
      };
    },

    async sendMessage(text) {
      if (!this.isAuthenticated()) {
        this.renderGuestAuthGate();
        window.UIComponents?.showToast?.('Vui lòng đăng nhập hoặc đăng ký để chat với cửa hàng.', 'warning');
        return;
      }
      if ((!text && !this.selectedImageFile) || this.isSubmitting) return;

      const userText = (text || '').trim();

      // Chống bấm đúp quá nhanh (< 600ms) gây gửi trùng
      const now = Date.now();
      if (!this.selectedImageFile && this._lastSentText === userText && (now - (this._lastSentTime || 0)) < 600) {
        return;
      }
      this._lastSentText = userText;
      this._lastSentTime = now;

      this.elements.input.value = '';
      this.isSubmitting = true;

      const channel = (this.currentChannel === 'admin') ? 'admin' : 'ai';
      const activeSessionId = (channel === 'ai') ? this.aiSessionId : this.adminSessionId;
      const customerName = this.getCurrentCustomerName();
      const userId = this.getCurrentUserId();
      const userEmail = window.FASTFOOD_USER?.email || window.StorageManager?.getUser?.()?.email || '';
      const userPhone = window.FASTFOOD_USER?.phone || window.StorageManager?.getUser?.()?.phone || '';

      const imageFileToUpload = this.selectedImageFile;
      const localPreviewUrl = this.selectedImagePreviewUrl;

      // Xóa preview trên input
      this.cancelImagePreview();
      if (channel === 'admin') {
        clearTimeout(this._customerTypingIdleTimer);
        this.emitCustomerTyping(false);
      }

      this._tmpSeq = (this._tmpSeq || 0) + 1;
      const tempId = 'tmp_' + Date.now() + '_' + this._tmpSeq;
      let pendingRow = null;

      if (imageFileToUpload) {
        pendingRow = this.renderMessage({
          id: tempId,
          sender: 'user',
          customerName: customerName,
          message: userText || '[Hình ảnh]',
          messageType: 'image',
          metadata: {
            type: 'image',
            imageUrl: localPreviewUrl,
            fileName: imageFileToUpload.name,
            fileSize: imageFileToUpload.size,
            caption: userText
          },
          time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }),
        }, channel);
        if (pendingRow) pendingRow.dataset.imageUrl = localPreviewUrl;
      } else {
        pendingRow = this.renderMessage({
          id: tempId,
          sender: 'user',
          customerName: customerName,
          message: userText,
          messageType: 'text',
          time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }),
        }, channel);
      }

      try {
        const token = this.getAuthToken();
        let uploadedImageUrl = null;
        let uploadedMeta = null;

        // Nếu có tệp ảnh cần tải lên
        if (imageFileToUpload) {
          const formData = new FormData();
          formData.append('image', imageFileToUpload);
          formData.append('sessionId', activeSessionId);

          const upHeaders = {};
          if (token) upHeaders['Authorization'] = `Bearer ${token}`;

          const upRes = await fetch(`${API_BASE}/upload-image`, {
            method: 'POST',
            headers: upHeaders,
            body: formData
          });

          const upResult = await upRes.json();
          if (!upRes.ok || !upResult.success || !upResult.data?.url) {
            throw new Error(upResult.message || 'Không thể tải ảnh lên máy chủ');
          }

          uploadedImageUrl = upResult.data.url;
          uploadedMeta = {
            type: 'image',
            imageUrl: uploadedImageUrl,
            fileName: upResult.data.fileName,
            fileSize: upResult.data.fileSize,
            mimeType: upResult.data.mimeType,
            caption: userText
          };

          if (pendingRow) {
            pendingRow.dataset.imageUrl = uploadedImageUrl;
            const imgEl = pendingRow.querySelector('.ff-msg-image');
            if (imgEl) imgEl.src = uploadedImageUrl;
            const wrapEl = pendingRow.querySelector('.ff-msg-image-wrap');
            if (wrapEl) wrapEl.dataset.imgUrl = uploadedImageUrl;
          }
        }

        // Bắn tín hiệu tức thời liên tab cho Admin Inbox (< 15ms)
        if (channel === 'admin') {
          try {
            const syncPayload = {
              type: 'CUSTOMER_SENT',
              channel: 'admin',
              sessionId: activeSessionId,
              customerName: customerName,
              userId: userId,
              text: userText || '[Hình ảnh]',
              messageType: imageFileToUpload ? 'image' : 'text',
              metadata: uploadedMeta || null,
              imageUrl: uploadedImageUrl || null,
              time: Date.now()
            };
            if (this.broadcastChannel) {
              this.broadcastChannel.postMessage(syncPayload);
            }
            localStorage.setItem('fastfood_chat_sync', JSON.stringify(syncPayload));
          } catch (_) { }
        }

        const headers = { 'Content-Type': 'application/json' };
        if (token) headers['Authorization'] = `Bearer ${token}`;

        const postBody = {
          message: userText || (imageFileToUpload ? '[Hình ảnh]' : ''),
          messageType: imageFileToUpload ? 'image' : 'text',
          metadata: uploadedMeta || null,
          sessionId: activeSessionId,
          channel: channel,
          customerName: customerName,
          userId: userId,
          email: userEmail,
          phone: userPhone,
        };

        if (channel === 'ai') {
          this.showTyping('ai', 'Trợ lý AI đang soạn nội dung...');
        }

        const res = await fetch(`${API_BASE}/message`, {
          method: 'POST',
          headers,
          body: JSON.stringify(postBody),
        });

        const result = await res.json();

        if (res.status === 401) {
          if (pendingRow) pendingRow.remove();
          this.renderGuestAuthGate();
          window.UIComponents?.showToast?.(result?.message || 'Vui lòng đăng nhập hoặc đăng ký để tiếp tục chat.', 'warning');
          return;
        }

        // 1. Cập nhật ID thật của TIN NHẮN NGƯỜI DÙNG để chống trùng lặp khi sync history
        const userRealId = result.data?.userMessageId || (result.data?.autoReplied === false ? result.data?.messageId : null);
        if (result.success && userRealId) {
          const userRealIdStr = String(userRealId);
          this.renderedMessageIds.add(userRealIdStr);
          if (pendingRow) {
            pendingRow.dataset.msgId = userRealIdStr;
          }
        }

        // 2. Render câu trả lời của Trợ lý AI (chỉ ở kênh 'ai')
        if (channel === 'ai') {
          this.hideTyping('ai');
        }
        if (res.ok && result.success && result.data) {
          const { reply, products, order, autoReplied } = result.data;
          const botMessageId = result.data.assistantMessageId || (autoReplied ? result.data.messageId : null);
          if (reply && channel === 'ai') {
            this.renderMessage({
              id: botMessageId,
              sender: 'assistant',
              message: reply,
              metadata: { products, order },
              time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }),
            }, 'ai');
          }
        } else if (channel === 'ai') {
          const fallback = this.buildLocalOfflineReply(userText);
          this.renderMessage({
            sender: 'assistant',
            message: fallback.reply,
            metadata: { products: fallback.products },
            time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }),
          }, 'ai');
        } else {
          window.UIComponents?.showToast?.(result?.message || 'Không thể gửi tin nhắn.', 'error');
        }
      } catch (err) {
        console.warn('[FASTFOOD Chat] Lỗi gửi tin nhắn:', err);
        if (channel === 'ai' && !imageFileToUpload) {
          const fallback = this.buildLocalOfflineReply(userText);
          this.renderMessage({
            sender: 'assistant',
            message: fallback.reply,
            metadata: { products: fallback.products },
            time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }),
          }, 'ai');
        } else {
          window.UIComponents?.showToast?.(err.message || 'Lỗi gửi tin nhắn. Vui lòng thử lại!', 'error');
        }
      } finally {
        if (channel === 'ai') {
          this.hideTyping('ai');
        }
        this.isSubmitting = false;
        setTimeout(() => this.elements.input?.focus(), 100);
      }
    },

    emitCustomerTyping(isTyping) {
      try {
        if (!this.adminSessionId) return;
        const payload = {
          type: 'CUSTOMER_TYPING',
          sessionId: this.adminSessionId,
          customerName: this.getCurrentCustomerName(),
          typing: Boolean(isTyping),
          time: Date.now()
        };
        if (this.broadcastChannel) {
          this.broadcastChannel.postMessage(payload);
        }
        localStorage.setItem('fastfood_chat_sync', JSON.stringify(payload));
      } catch (_) { }
    },

    getOrCreateTypingEl(channel = 'ai') {
      const targetBody = (channel === 'admin') ? this.elements.bodyAdmin : this.elements.bodyAi;
      if (!targetBody) return null;
      const elId = channel === 'admin' ? 'ff-typing-admin' : 'ff-typing-ai';
      let typingEl = document.getElementById(elId);
      if (!typingEl) {
        typingEl = document.createElement('div');
        typingEl.id = elId;
        typingEl.className = 'ff-chat-typing';
        typingEl.hidden = true;
        const iconSvg = window.ffIcon
          ? window.ffIcon(channel === 'admin' ? 'user' : 'headset', 14)
          : (channel === 'admin' ? 'AD' : 'AI');
        typingEl.innerHTML = `
          <div class="ff-typing-avatar" aria-hidden="true">${iconSvg}</div>
          <div class="ff-typing-bubble">
            <span class="ff-typing-label">${channel === 'admin' ? 'Admin đang soạn tin...' : 'Trợ lý AI đang soạn nội dung...'}</span>
            <span class="ff-typing-dots" aria-hidden="true"><span></span><span></span><span></span></span>
          </div>
        `;
      }
      targetBody.appendChild(typingEl);
      return typingEl;
    },

    showTyping(channel = 'ai', label = null) {
      const typingEl = this.getOrCreateTypingEl(channel);
      if (!typingEl) return;
      if (label) {
        const labelEl = typingEl.querySelector('.ff-typing-label');
        if (labelEl) labelEl.textContent = label;
      }
      typingEl.hidden = false;
      typingEl.style.display = 'flex';
      this.scrollToBottom();
    },

    hideTyping(channel = null) {
      const channels = channel ? [channel] : ['ai', 'admin'];
      channels.forEach((ch) => {
        const el = document.getElementById(ch === 'admin' ? 'ff-typing-admin' : 'ff-typing-ai');
        if (el) {
          el.hidden = true;
          el.style.display = 'none';
        }
      });
    },

    scrollToBottom() {
      requestAnimationFrame(() => {
        const targetBody = (this.currentChannel === 'admin') ? this.elements.bodyAdmin : this.elements.bodyAi;
        if (targetBody) {
          targetBody.scrollTop = targetBody.scrollHeight;
        }
      });
    },

    renderMessage(msgData, targetChannel) {
      if (!msgData) return;
      const msgIdStr = msgData.id ? String(msgData.id) : '';
      if (msgIdStr && this.renderedMessageIds.has(msgIdStr)) {
        return;
      }
      if (msgIdStr) {
        this.renderedMessageIds.add(msgIdStr);
        const numericId = Number(msgData.id);
        if (Number.isFinite(numericId) && numericId > this.lastRenderedMsgId) {
          this.lastRenderedMsgId = numericId;
        }
      }

      let channel = targetChannel;
      if (!channel) {
        channel = (msgData.sender === 'admin' || (msgData.sessionId && String(msgData.sessionId).startsWith('admin_sess_'))) ? 'admin' : 'ai';
      }
      const isUser = msgData.sender === 'user';
      const isAdmin = msgData.sender === 'admin';
      const targetBody = (channel === 'admin') ? this.elements.bodyAdmin : this.elements.bodyAi;

      const isImageMsg = msgData.messageType === 'image' ||
        msgData.metadata?.type === 'image' ||
        Boolean(msgData.metadata?.imageUrl) ||
        Boolean(msgData.imageUrl);
      const imageUrl = msgData.metadata?.imageUrl || msgData.imageUrl || '';

      const isProductCard = msgData.messageType === 'product_card' ||
        msgData.metadata?.type === 'product_card' ||
        Boolean(msgData.metadata?.product);

      // Chỉ ghép ID thật vào bong bóng đang chờ (tmp_*) để tránh trùng với syncLatestMessages;
      // không bao giờ nuốt tin nhắn mới chỉ vì trùng chữ hoặc là chuỗi con của tin cũ
      const isPendingTemp = msgIdStr.startsWith('tmp_');
      if (isUser && targetBody && msgIdStr && !isPendingTemp) {
        const cleanText = (msgData.message || '').trim().replace(/\s+/g, ' ');
        const existingUserRows = targetBody.querySelectorAll('.ff-msg-row.user');
        for (let i = existingUserRows.length - 1; i >= 0; i--) {
          const r = existingUserRows[i];
          const existingId = r.dataset.msgId || '';
          if (!existingId.startsWith('tmp_')) continue;

          const existingText = (r.dataset.msgText || '').trim().replace(/\s+/g, ' ');
          const textMatch = Boolean(cleanText && existingText === cleanText);
          const imgMatch = Boolean(imageUrl && (r.dataset.imageUrl === imageUrl || (r.dataset.imageUrl && imageUrl.includes(r.dataset.imageUrl))));
          if (textMatch || imgMatch) {
            r.dataset.msgId = msgIdStr;
            this.renderedMessageIds.add(msgIdStr);
            if (imageUrl) r.dataset.imageUrl = imageUrl;
            return r;
          }
        }
      }
      // Chèn vạch phân cách ngày (Date Separator) nếu sang ngày mới
      if (targetBody) {
        const rawDate = msgData.createdAt ? new Date(msgData.createdAt.replace(' ', 'T')) : new Date();
        if (!isNaN(rawDate.getTime())) {
          const dateKey = rawDate.toLocaleDateString('vi-VN');
          const lastDateProp = (channel === 'admin') ? '_lastAdminDate' : '_lastAiDate';
          if (this[lastDateProp] !== dateKey) {
            this[lastDateProp] = dateKey;
            const todayKey = new Date().toLocaleDateString('vi-VN');
            const yesterdayKey = new Date(Date.now() - 86400000).toLocaleDateString('vi-VN');
            let dateLabel = dateKey;
            if (dateKey === todayKey) dateLabel = `Hôm nay, ${dateKey}`;
            else if (dateKey === yesterdayKey) dateLabel = `Hôm qua, ${dateKey}`;
            else {
              const dayName = rawDate.toLocaleDateString('vi-VN', { weekday: 'long' });
              dateLabel = `${dayName.charAt(0).toUpperCase() + dayName.slice(1)}, ${dateKey}`;
            }

            const dateDivider = document.createElement('div');
            dateDivider.className = 'ff-chat-date-divider';
            dateDivider.innerHTML = `<span style="display:inline-flex;align-items:center;gap:5px;">${cbIcon('calendar', 12)} ${dateLabel}</span>`;
            targetBody.appendChild(dateDivider);
          }
        }
      }

      // Chuẩn hóa giờ hiển thị chính xác theo giờ Việt Nam
      let timeStr = '';
      if (msgData.createdAt) {
        const d = new Date(msgData.createdAt.replace(' ', 'T'));
        if (!isNaN(d.getTime())) {
          timeStr = d.toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
        }
      }
      if (!timeStr && msgData.time && /^\d{1,2}:\d{2}$/.test(msgData.time)) {
        timeStr = msgData.time;
      }
      if (!timeStr) {
        timeStr = new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
      }

      const row = document.createElement('article');
      row.className = `ff-msg-row ${isUser ? 'user' : 'assistant'}${isAdmin ? ' admin' : ''}`;
      if (msgIdStr) row.dataset.msgId = msgIdStr;
      if (imageUrl) row.dataset.imageUrl = imageUrl;
      if (isUser && msgData.message) row.dataset.msgText = (msgData.message || '').trim().replace(/\s+/g, ' ');

      let avatarHtml = '';
      let senderLabelHtml = '';
      if (!isUser) {
        avatarHtml = isAdmin
          ? `<div class="ff-msg-avatar" title="Admin FASTFOOD">${cbIcon('user', 16)}</div>`
          : `<div class="ff-msg-avatar" title="Hỗ trợ FASTFOOD">${cbIcon('headset', 16)}</div>`;
        senderLabelHtml = isAdmin
          ? `<div class="ff-sender-tag is-admin" style="display:inline-flex;align-items:center;gap:4px;">${cbIcon('user', 12)} ${this.escapeHtml(msgData.metadata?.adminName || 'Admin FASTFOOD')}</div>`
          : `<div class="ff-sender-tag" style="display:inline-flex;align-items:center;gap:4px;">${cbIcon('headset', 12)} Tư vấn viên FASTFOOD</div>`;
      }

      // Hiển thị khối ảnh nếu có
      let imageBubbleHtml = '';
      if (isImageMsg && imageUrl) {
        imageBubbleHtml = `
          <div class="ff-msg-image-wrap" data-img-url="${this.escapeHtml(imageUrl)}" title="Nhấp để xem ảnh phóng to">
            <img src="${this.escapeHtml(imageUrl)}"
                 alt="${this.escapeHtml(msgData.message || 'Hình ảnh chat')}"
                 class="ff-msg-image"
                 loading="lazy"
                 onerror="this.style.display='none'; if (this.nextElementSibling) this.nextElementSibling.style.display='flex';" />
            <div class="ff-msg-image-error" style="display: none;">
              <span style="display:inline-flex;align-items:center;gap:5px;">${cbIcon('alert', 14)} Không thể tải hình ảnh</span>
            </div>
          </div>
        `;
      }

      const showText = (isImageMsg && (!msgData.message || msgData.message === '[Hình ảnh]'))
        ? ''
        : (msgData.message || '');
      const formattedText = showText ? `<div class="ff-msg-content">${this.formatMarkdown(showText)}</div>` : '';

      let cardsHtml = '';
      if (isProductCard && (msgData.metadata?.product || msgData.metadata?.products?.[0])) {
        cardsHtml = this.buildSingleProductCardHtml(msgData.metadata.product || msgData.metadata.products[0]);
      } else if (msgData.metadata?.products && msgData.metadata.products.length > 0) {
        cardsHtml = this.buildProductCardsHtml(msgData.metadata.products);
      }
      if (msgData.metadata?.order && msgData.metadata.order.isAuthorized !== false && msgData.metadata.order.found !== false) {
        cardsHtml += this.buildOrderCardHtml(msgData.metadata.order);
      }

      const bubbleClasses = `ff-msg-bubble ${isUser ? 'ff-msg-user chat-msg-user message-user' : (isAdmin ? 'ff-msg-admin chat-msg-admin message-admin' : 'ff-msg-ai ff-msg-assistant chat-msg-ai')}`;

      row.innerHTML = `
        ${avatarHtml}
        <div class="${bubbleClasses}">
          ${senderLabelHtml}
          ${imageBubbleHtml}
          ${formattedText}
          ${cardsHtml}
          ${timeStr ? `<span class="ff-msg-time">${timeStr}</span>` : ''}
        </div>
      `;

      // Gắn sự kiện phóng to ảnh (Lightbox Zoom)
      const imgWraps = row.querySelectorAll('.ff-msg-image-wrap');
      imgWraps.forEach(wrap => {
        wrap.addEventListener('click', (e) => {
          e.stopPropagation();
          const u = wrap.dataset.imgUrl;
          if (u) this.openLightbox(u);
        });
      });

      const addBtns = row.querySelectorAll('.ff-btn-card-add');
      addBtns.forEach(btn => {
        btn.addEventListener('click', (e) => {
          e.preventDefault();
          this.handleQuickAddToCart({
            id: btn.dataset.id,
            name: btn.dataset.name,
            price: Number(btn.dataset.price),
            image: btn.dataset.image,
          });
        });
      });

      // Đưa vào đúng body của kênh Admin
      if (targetBody) {
        targetBody.appendChild(row);
      }

      this.scrollToBottom();
      return row;
    },

    buildSingleProductCardHtml(product) {
      if (!product) return '';
      const p = product;
      const priceFmt = new Intl.NumberFormat('vi-VN').format(p.price || 0) + 'đ';
      const oldPrice = Number(p.originalPrice || p.basePrice || 0);
      const curPrice = Number(p.price || 0);
      const oldPriceFmt = (oldPrice > curPrice) ? new Intl.NumberFormat('vi-VN').format(oldPrice) + 'đ' : '';
      const discountPercent = p.discountPercent || (oldPrice > curPrice ? Math.round(((oldPrice - curPrice) / oldPrice) * 100) : 0);
      const discountBadge = discountPercent > 0 ? `<span class="ff-card-discount-tag">-${discountPercent}%</span>` : '';

      const detailUrl = this.resolveFrontendPath(`food-detail.php?id=${encodeURIComponent(p.id)}`);
      const imgSrc = this.normalizeImageUrl(p.image);

      const status = p.status || (p.isAvailable === 0 || p.is_available === 0 ? 'out_of_stock' : 'in_stock');
      let statusBadge = '';
      let canOrder = true;

      if (status === 'out_of_stock') {
        statusBadge = '<span class="ff-card-status out-of-stock"><span style="display:inline-block;width:7px;height:7px;border-radius:50%;background:#f59e0b;margin-right:4px;"></span>Tạm hết</span>';
        canOrder = false;
      } else if (status === 'unavailable_today') {
        statusBadge = '<span class="ff-card-status unavailable"><span style="display:inline-block;width:7px;height:7px;border-radius:50%;background:#ef4444;margin-right:4px;"></span>Hôm nay không bán</span>';
        canOrder = false;
      } else {
        statusBadge = '<span class="ff-card-status in-stock"><span style="display:inline-block;width:7px;height:7px;border-radius:50%;background:#10b981;margin-right:4px;"></span>Còn hàng</span>';
        canOrder = true;
      }

      const desc = p.description ? `<p class="ff-single-card-desc">${this.escapeHtml(p.description)}</p>` : '';

      const orderBtn = canOrder
        ? `<button type="button" class="ff-btn-card-add ff-btn-single-order"
             data-id="${this.escapeHtml(p.id)}"
             data-name="${this.escapeHtml(p.name)}"
             data-price="${curPrice}"
             data-image="${this.escapeHtml(imgSrc)}"
             style="display:inline-flex;align-items:center;justify-content:center;gap:5px;">
             ${cbIcon('cart', 13)} Đặt món
           </button>`
        : `<button type="button" class="ff-btn-single-order disabled" disabled>
             ${status === 'unavailable_today' ? 'Hôm nay không bán' : 'Tạm hết món'}
           </button>`;

      return `
        <div class="ff-single-product-card" data-product-id="${this.escapeHtml(p.id)}">
          <div class="ff-single-card-top">
            <div class="ff-single-card-thumb-wrap">
              <img src="${this.escapeHtml(imgSrc)}" alt="${this.escapeHtml(p.name)}" class="ff-single-card-thumb" loading="lazy" onerror="this.onerror=null;this.src='${DEFAULT_FOOD_IMG}'" />
              ${discountBadge}
            </div>
            <div class="ff-single-card-meta">
              <span class="ff-single-card-badge-row">${statusBadge}</span>
              <h4 class="ff-single-card-title" title="${this.escapeHtml(p.name)}">${this.escapeHtml(p.name)}</h4>
              <span class="ff-single-card-cat">${this.escapeHtml(p.categoryName || p.restaurantName || 'FASTFOOD')}</span>
              <div class="ff-single-card-price-row">
                <span class="ff-single-card-price">${priceFmt}</span>
                ${oldPriceFmt ? `<span class="ff-single-card-old-price">${oldPriceFmt}</span>` : ''}
              </div>
            </div>
          </div>
          ${desc}
          <div class="ff-single-card-actions">
            <a href="${detailUrl}" class="ff-btn-single-view">Xem chi tiết</a>
            ${orderBtn}
          </div>
        </div>
      `;
    },

    buildProductCardsHtml(products) {
      if (!Array.isArray(products) || products.length === 0) return '';

      const cards = products.slice(0, 4).map(p => {
        const priceFmt = new Intl.NumberFormat('vi-VN').format(p.price) + 'đ';
        const oldPriceFmt = p.originalPrice && p.originalPrice > p.price
          ? new Intl.NumberFormat('vi-VN').format(p.originalPrice) + 'đ' : '';
        const discountBadge = p.discountPercent ? `<span class="ff-card-discount-tag">-${p.discountPercent}%</span>` : '';
        const detailUrl = this.resolveFrontendPath(`pages/food-detail.html?id=${encodeURIComponent(p.id)}`);
        const imgSrc = this.normalizeImageUrl(p.image);

        return `
          <div class="ff-product-card">
            <div class="ff-card-thumb-wrap">
              <img src="${this.escapeHtml(imgSrc)}" alt="${this.escapeHtml(p.name)}" class="ff-card-thumb" loading="lazy" onerror="this.onerror=null;this.src='${DEFAULT_FOOD_IMG}'" />
              ${window.UIComponents?.renderImageCredit(p) || ''}
              ${discountBadge}
            </div>
            <div class="ff-card-info">
              <h4 class="ff-card-title" title="${this.escapeHtml(p.name)}">${this.escapeHtml(p.name)}</h4>
              <p class="ff-card-restaurant">${this.escapeHtml(p.restaurantName || 'FASTFOOD')}</p>
              <div class="ff-card-pricing">
                <span class="ff-card-price">${priceFmt}</span>
                ${oldPriceFmt ? `<span class="ff-card-old-price">${oldPriceFmt}</span>` : ''}
              </div>
              <div class="ff-card-actions">
                <a href="${detailUrl}" class="ff-btn-card-view">Xem</a>
                <button type="button" class="ff-btn-card-add"
                  data-id="${this.escapeHtml(p.id)}"
                  data-name="${this.escapeHtml(p.name)}"
                  data-price="${Number(p.price || 0)}"
                  data-image="${this.escapeHtml(imgSrc)}">
                  + Giỏ
                </button>
              </div>
            </div>
          </div>
        `;
      }).join('');

      return `<div class="ff-product-grid">${cards}</div>`;
    },

    buildOrderCardHtml(order) {
      if (!order || !order.orderCode) return '';
      const totalFmt = order.totalAmount ? new Intl.NumberFormat('vi-VN').format(order.totalAmount) + 'đ' : '—';
      const statusClass = order.status === 'delivered' || order.status === 'completed'
        ? 'delivered'
        : (order.status === 'cancelled' ? 'cancelled' : '');
      const trackUrl = this.resolveFrontendPath(`pages/order-tracking.html?orderCode=${encodeURIComponent(order.orderCode)}`);

      return `
        <div class="ff-order-card">
          <div class="ff-order-card-header">
            <span class="ff-order-code">Đơn #${this.escapeHtml(order.orderCode)}</span>
            <span class="ff-order-badge ${statusClass}">${this.escapeHtml(order.displayStatus || 'Đang xử lý')}</span>
          </div>
          <div class="ff-order-detail-row">
            <span>Tổng tiền:</span>
            <span>${totalFmt}</span>
          </div>
          <a href="${trackUrl}" class="ff-order-track-link">
            Xem lộ trình đơn hàng ➔
          </a>
        </div>
      `;
    },

    handleQuickAddToCart(item) {
      if (window.UIComponents && !window.UIComponents.requireCustomerAuth('Vui lòng đăng nhập hoặc đăng ký tài khoản để mua hàng.')) {
        return;
      }
      if (!this.isAuthenticated()) {
        const { loginUrl } = this.getAuthUrls();
        window.location.assign(loginUrl);
        return;
      }
      try {
        const catalogProduct = window.FASTFOOD_DATA?.products?.find(p => String(p.id) === String(item.id));
        const productToAdd = catalogProduct || {
          id: item.id,
          name: item.name,
          price: Number(item.price || 0),
          image: item.image,
          restaurantId: 'res-1',
          restaurantName: 'FASTFOOD',
          toppings: [],
        };

        if (window.CartController && typeof window.CartController.addItem === 'function') {
          window.CartController.addItem(productToAdd, 1, []);
          return;
        }

        const cartKey = 'fastfood_cart';
        const current = JSON.parse(localStorage.getItem(cartKey) || '[]');
        const existing = current.find(x => String(x.id) === String(productToAdd.id));
        if (existing) {
          existing.qty = (existing.qty || existing.quantity || 1) + 1;
        } else {
          current.push({
            key: `${productToAdd.id}::`,
            productId: productToAdd.id,
            id: productToAdd.id,
            name: productToAdd.name,
            basePrice: productToAdd.price,
            price: productToAdd.price,
            image: productToAdd.image,
            restaurantId: productToAdd.restaurantId || 'res-1',
            restaurantName: productToAdd.restaurantName || 'FASTFOOD',
            selectedToppings: [],
            qty: 1,
          });
        }
        localStorage.setItem(cartKey, JSON.stringify(current));
        window.UIComponents?.updateCartBadge?.();
        if (window.UIComponents?.showToast) {
          window.UIComponents.showToast(`Đã thêm "${productToAdd.name}" vào giỏ hàng!`, 'success');
        } else {
          alert(`Đã thêm "${productToAdd.name}" vào giỏ hàng!`);
        }
      } catch (err) {
        console.error('[Nhân viên hỗ trợ] Quick add to cart error:', err);
      }
    },

    formatMarkdown(text) {
      if (!text) return '';
      let safe = this.escapeHtml(text);
      safe = safe.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
      safe = safe.replace(/_(.*?)_/g, '<em>$1</em>');

      const lines = safe.split('\n');
      const output = [];
      let inList = false;

      lines.forEach(line => {
        const trimmed = line.trim();
        if (trimmed.startsWith('• ') || trimmed.startsWith('- ')) {
          if (!inList) {
            output.push('<ul>');
            inList = true;
          }
          output.push(`<li>${trimmed.substring(2)}</li>`);
        } else {
          if (inList) {
            output.push('</ul>');
            inList = false;
          }
          if (trimmed) {
            output.push(`<p>${trimmed}</p>`);
          }
        }
      });

      if (inList) output.push('</ul>');
      return output.join('');
    },

    escapeHtml(str) {
      return String(str ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
      })[char]);
    },
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => FASTFOODChatbot.init());
  } else {
    FASTFOODChatbot.init();
  }

  window.FASTFOODChatbot = FASTFOODChatbot;
})(window, document);
