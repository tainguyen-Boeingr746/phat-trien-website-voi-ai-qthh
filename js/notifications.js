/**
 * FASTFOOD - User Notification Bell Controller (/js/notifications.js)
 * Hiển thị & đồng bộ realtime thông báo cập nhật Admin, Voucher mới, Chat Admin và Quà Sinh Nhật.
 */
(function (window, document) {
  'use strict';

  const state = {
    items: [],
    unreadCount: 0,
    filter: 'all',
    isOpen: false,
    initialized: false,
    seenToastIds: new Set(),
  };

  function getApi(path) {
    if (typeof window.getApiUrl === 'function') {
      return window.getApiUrl(path);
    }
    const base = (window.BASE_URL || '').replace(/\/+$/, '');
    const clean = String(path || '').replace(/^\/+/, '');
    return base ? `${base}/${clean}` : `/${clean}`;
  }

  function esc(str) {
    return String(str ?? '').replace(/[&<>"']/g, (ch) => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;',
    }[ch]));
  }

  function iconHtml(name, size) {
    if (typeof window.ffIcon === 'function') {
      return window.ffIcon(name, size);
    }
    return '';
  }

  function getCategoryMeta(cat) {
    switch (cat) {
      case 'birthday':
        return { cls: 'is-birthday', icon: 'cake', label: 'Sinh nhật' };
      case 'new_voucher':
        return { cls: 'is-voucher', icon: 'ticket', label: 'Voucher mới' };
      case 'admin_chat':
        return { cls: 'is-chat', icon: 'message', label: 'Chat Admin' };
      default:
        return { cls: 'is-admin', icon: 'sparkles', label: 'Cập nhật Admin' };
    }
  }

  function matchesFilter(item, filter) {
    if (filter === 'all') return true;
    if (filter === 'voucher') return item.category === 'new_voucher' || item.category === 'birthday';
    if (filter === 'chat') return item.category === 'admin_chat';
    if (filter === 'admin') return item.category === 'admin_update' || item.category === 'order_status';
    return true;
  }

  function updateBadges() {
    const badge = document.getElementById('nav-notif-badge');
    const pill = document.getElementById('notif-unread-pill');
    const btn = document.getElementById('user-notif-trigger');
    const count = Math.max(0, Number(state.unreadCount) || 0);

    if (badge) {
      badge.textContent = count > 99 ? '99+' : String(count);
      badge.style.display = count > 0 ? 'flex' : 'none';
    }
    if (pill) {
      pill.textContent = `${count} mới`;
      pill.style.display = count > 0 ? 'inline-flex' : 'none';
    }
    if (btn) {
      btn.classList.toggle('has-unread', count > 0);
    }
  }

  function renderList() {
    const listEl = document.getElementById('user-notif-list');
    if (!listEl) return;

    const filtered = state.items.filter((it) => matchesFilter(it, state.filter));
    if (filtered.length === 0) {
      listEl.innerHTML = `
        <div class="notif-empty-state">
          <div class="notif-empty-icon">${iconHtml('bell', 24)}</div>
          <p>Chưa có thông báo nào trong mục này</p>
          <small>Khi có voucher mới, quà sinh nhật, tin nhắn Admin hoặc cập nhật đơn hàng sẽ hiện tại đây.</small>
        </div>
      `;
      return;
    }

    listEl.innerHTML = filtered.map((item) => {
      const meta = getCategoryMeta(item.category);
      return `
        <button type="button" class="notif-item ${item.is_read ? '' : 'is-unread'}" data-notif-id="${item.id}">
          <span class="notif-icon-box ${meta.cls}">${iconHtml(meta.icon, 16)}</span>
          <span class="notif-item-body">
            <span class="notif-item-top">
              <span class="notif-cat-tag ${meta.cls}">${esc(meta.label)}</span>
              <span class="notif-time">${esc(item.time_ago || '')}</span>
            </span>
            <strong class="notif-item-title">${esc(item.title)}</strong>
            <span class="notif-item-desc">${esc(item.content)}</span>
          </span>
          ${item.is_read ? '' : '<span class="notif-unread-dot" aria-hidden="true"></span>'}
        </button>
      `;
    }).join('');
  }

  async function fetchNotifications() {
    if (!document.getElementById('user-notif-wrap')) return;
    try {
      const res = await fetch(getApi('api/notifications.php?action=list&limit=25'), {
        headers: { Accept: 'application/json' },
      });
      if (!res.ok) return;
      const result = await res.json();
      if (result && result.success && result.data) {
        state.items = Array.isArray(result.data.notifications) ? result.data.notifications : [];
        state.unreadCount = Number(result.data.unread_count || 0);
        updateBadges();
        renderList();
      }
    } catch (_) {
      // Bỏ qua lỗi mạng tạm thời
    }
  }

  async function markRead(notifId) {
    const target = state.items.find((it) => Number(it.id) === Number(notifId));
    if (target && !target.is_read) {
      target.is_read = true;
      state.unreadCount = Math.max(0, state.unreadCount - 1);
      updateBadges();
      renderList();
    }
    try {
      const res = await fetch(getApi('api/notifications.php'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'mark_read', id: Number(notifId) }),
        keepalive: true,
      });
      const result = await res.json();
      if (result && result.success && result.data && typeof result.data.unread_count === 'number') {
        state.unreadCount = result.data.unread_count;
        updateBadges();
      }
    } catch (_) {}
  }

  async function markAllRead() {
    state.items.forEach((it) => { it.is_read = true; });
    state.unreadCount = 0;
    updateBadges();
    renderList();
    try {
      await fetch(getApi('api/notifications.php'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'mark_all_read' }),
      });
    } catch (_) {}
  }

  function openAdminChatPanel() {
    if (window.FASTFOODChatbot) {
      if (typeof window.FASTFOODChatbot.toggleChat === 'function') {
        window.FASTFOODChatbot.toggleChat(true);
      }
      if (typeof window.FASTFOODChatbot.switchChannel === 'function') {
        window.FASTFOODChatbot.switchChannel('admin');
      }
      setTimeout(() => {
        document.getElementById('ff-chat-input-admin')?.focus?.();
      }, 120);
      return true;
    }
    return false;
  }

  function navigateToTargetUrl(rawPath, item = null) {
    const resolved = getApi(rawPath);
    let targetUrl;
    try {
      targetUrl = new URL(resolved, window.location.origin);
    } catch (_) {
      window.location.href = resolved;
      return;
    }

    if (item && (item.category === 'new_voucher' || item.category === 'birthday') && targetUrl.pathname.endsWith('/vouchers.php')) {
      if (item.code && !targetUrl.searchParams.has('highlight')) {
        targetUrl.searchParams.set('highlight', String(item.code));
      } else if (!item.code && item.title && !targetUrl.searchParams.has('highlight_kw')) {
        targetUrl.searchParams.set('highlight_kw', String(item.title));
      }
    }

    const sameDocument = targetUrl.pathname === window.location.pathname;
    if (sameDocument && typeof window.focusAndBlinkVoucherCard === 'function'
      && (item?.category === 'new_voucher' || item?.category === 'birthday' || targetUrl.searchParams.has('highlight'))) {
      const targetTab = targetUrl.hash ? targetUrl.hash.slice(1) : 'tab-wallet';
      window.focusAndBlinkVoucherCard({
        code: item?.code || targetUrl.searchParams.get('highlight') || '',
        title: `${item?.title || ''} ${item?.content || ''} ${targetUrl.searchParams.get('highlight_kw') || ''}`.trim(),
        targetTab,
      });
      return;
    }

    const sameQueryAndPath = sameDocument && targetUrl.search === window.location.search;
    if (sameQueryAndPath) {
      const hashId = targetUrl.hash ? targetUrl.hash.slice(1) : '';
      if (hashId) {
        if (typeof window.activateVoucherTab === 'function' && /^tab-/.test(hashId)) {
          window.activateVoucherTab(hashId);
          return;
        }
        if (window.location.hash !== targetUrl.hash) {
          window.location.hash = targetUrl.hash;
        } else {
          window.dispatchEvent(new HashChangeEvent('hashchange'));
        }
        const anchorEl = document.getElementById(hashId);
        if (anchorEl) {
          anchorEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        return;
      }
      if (window.location.hash) {
        window.location.href = targetUrl.href;
        return;
      }
      window.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }

    window.location.href = targetUrl.href;
  }

  function extractVoucherCode(item) {
    if (item && item.code && String(item.code).trim() !== '') {
      return String(item.code).trim().toUpperCase();
    }
    const text = `${item?.content || ''} ${item?.title || ''}`;
    const m = text.match(/(?:mã(?:\s+voucher)?|voucher(?:\s+mới)?|code)\s*[:#]?\s*([A-Z0-9][A-Z0-9_-]{4,31})/i);
    return m ? m[1].toUpperCase() : '';
  }

  function formatFullDateTime(rawDate) {
    if (!rawDate) return '';
    const d = new Date(String(rawDate).replace(' ', 'T'));
    if (Number.isNaN(d.getTime())) return '';
    const pad = (n) => String(n).padStart(2, '0');
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
  }

  function getPrimaryActionLabel(item) {
    if (!item) return '';
    if (item.category === 'admin_chat' || item.action === 'open_admin_chat') {
      return 'Mở khung Chat Admin →';
    }
    const u = String(item.url || '').toLowerCase();
    if (!u) return '';
    if (u.includes('vouchers.php')) return 'Mở Ví Voucher →';
    if (u.includes('order-tracking.php') || u.includes('order-history.php')) return 'Xem đơn hàng →';
    if (u.includes('rewards.php') || u.includes('profile.php')) return 'Xem hạng thành viên →';
    if (u.includes('foods.php')) return 'Xem món ưu đãi →';
    return 'Xem trang liên quan →';
  }

  let detailModalEl = null;
  let activeModalItem = null;

  function ensureDetailModal() {
    if (detailModalEl) return detailModalEl;
    const modal = document.createElement('div');
    modal.id = 'ff-notif-detail-modal';
    modal.className = 'ff-notif-modal-backdrop';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-labelledby', 'ff-notif-modal-title');
    modal.innerHTML = `
      <div class="ff-notif-modal-card">
        <div class="ff-notif-modal-head">
          <div class="ff-notif-modal-meta">
            <span class="notif-icon-box is-admin" id="ff-notif-modal-icon"></span>
            <div class="ff-notif-modal-meta-text">
              <div><span class="notif-cat-tag is-admin" id="ff-notif-modal-tag"></span></div>
              <span class="ff-notif-modal-time" id="ff-notif-modal-time"></span>
            </div>
          </div>
          <button type="button" class="ff-notif-modal-close" id="ff-notif-modal-close" aria-label="Đóng chi tiết thông báo">✕</button>
        </div>
        <div class="ff-notif-modal-body">
          <h3 class="ff-notif-modal-title" id="ff-notif-modal-title"></h3>
          <div class="ff-notif-modal-content" id="ff-notif-modal-content"></div>
          <div class="ff-notif-modal-code-box" id="ff-notif-modal-code-box" style="display:none;">
            <div class="ff-notif-modal-code-info">
              <span class="ff-notif-modal-code-label">Mã Voucher đính kèm</span>
              <span class="ff-notif-modal-code-val" id="ff-notif-modal-code-val"></span>
            </div>
            <button type="button" class="ff-notif-modal-copy-btn" id="ff-notif-modal-copy-btn">Sao chép mã</button>
          </div>
        </div>
        <div class="ff-notif-modal-foot">
          <button type="button" class="ff-notif-modal-back" id="ff-notif-modal-back">← Danh sách thông báo</button>
          <button type="button" class="ff-notif-modal-cta" id="ff-notif-modal-cta">Đóng</button>
        </div>
      </div>
    `;
    document.body.appendChild(modal);

    modal.addEventListener('click', (e) => {
      e.stopPropagation();
      if (e.target === modal) {
        closeNotifDetailModal();
      }
    });

    modal.querySelector('#ff-notif-modal-close')?.addEventListener('click', (e) => {
      e.stopPropagation();
      closeNotifDetailModal();
    });

    modal.querySelector('#ff-notif-modal-back')?.addEventListener('click', (e) => {
      e.stopPropagation();
      closeNotifDetailModal();
      setOpen(true);
    });

    modal.querySelector('#ff-notif-modal-copy-btn')?.addEventListener('click', async (e) => {
      e.stopPropagation();
      const btn = e.currentTarget;
      const code = modal.querySelector('#ff-notif-modal-code-val')?.textContent?.trim() || '';
      if (!code) return;
      try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          await navigator.clipboard.writeText(code);
        }
        btn.textContent = '✓ Đã sao chép';
        window.UIComponents?.showToast?.(`Đã sao chép mã ${code}`, 'success');
        setTimeout(() => { btn.textContent = 'Sao chép mã'; }, 2000);
      } catch (_) {}
    });

    modal.querySelector('#ff-notif-modal-cta')?.addEventListener('click', (e) => {
      e.stopPropagation();
      const item = activeModalItem;
      closeNotifDetailModal();
      if (!item) return;
      if (item.category === 'admin_chat' || item.action === 'open_admin_chat') {
        openAdminChatPanel();
        return;
      }
      if (item.url) {
        navigateToTargetUrl(item.url, item);
      }
    });

    detailModalEl = modal;
    return modal;
  }

  function closeNotifDetailModal() {
    if (!detailModalEl) return;
    detailModalEl.classList.remove('is-open');
    activeModalItem = null;
  }

  function openNotifDetailModal(item) {
    const modal = ensureDetailModal();
    activeModalItem = item;
    const meta = getCategoryMeta(item.category);

    const iconBox = modal.querySelector('#ff-notif-modal-icon');
    if (iconBox) {
      iconBox.className = `notif-icon-box ${meta.cls}`;
      iconBox.innerHTML = iconHtml(meta.icon, 17);
    }

    const tagEl = modal.querySelector('#ff-notif-modal-tag');
    if (tagEl) {
      tagEl.className = `notif-cat-tag ${meta.cls}`;
      tagEl.textContent = meta.label;
    }

    const timeEl = modal.querySelector('#ff-notif-modal-time');
    if (timeEl) {
      const fullDt = formatFullDateTime(item.created_at);
      const ago = item.time_ago || '';
      timeEl.textContent = (ago && fullDt && ago !== fullDt) ? `${ago} · ${fullDt}` : (ago || fullDt);
    }

    const titleEl = modal.querySelector('#ff-notif-modal-title');
    if (titleEl) titleEl.textContent = item.title || 'Chi tiết thông báo';

    const contentEl = modal.querySelector('#ff-notif-modal-content');
    if (contentEl) contentEl.textContent = item.content || '';

    const vCode = extractVoucherCode(item);
    const codeBox = modal.querySelector('#ff-notif-modal-code-box');
    const codeVal = modal.querySelector('#ff-notif-modal-code-val');
    const copyBtn = modal.querySelector('#ff-notif-modal-copy-btn');
    if (codeBox && codeVal) {
      if (vCode) {
        codeVal.textContent = vCode;
        if (copyBtn) copyBtn.textContent = 'Sao chép mã';
        codeBox.style.display = 'flex';
      } else {
        codeBox.style.display = 'none';
      }
    }

    const ctaBtn = modal.querySelector('#ff-notif-modal-cta');
    if (ctaBtn) {
      const actionLabel = getPrimaryActionLabel(item);
      ctaBtn.textContent = actionLabel || 'Đóng';
    }

    modal.classList.add('is-open');
  }

  function handleItemClick(notifId) {
    const item = state.items.find((it) => Number(it.id) === Number(notifId));
    if (!item) return;

    markRead(notifId);
    setOpen(false);
    openNotifDetailModal(item);
  }

  function setOpen(open) {
    const wrap = document.getElementById('user-notif-wrap');
    const trigger = document.getElementById('user-notif-trigger');
    if (!wrap) return;

    const next = typeof open === 'boolean' ? open : !wrap.classList.contains('open');
    state.isOpen = next;
    wrap.classList.toggle('open', next);
    if (trigger) {
      trigger.setAttribute('aria-expanded', next ? 'true' : 'false');
    }

    if (next) {
      // Đóng user dropdown nếu đang mở
      const userWrap = document.getElementById('user-dropdown-wrap');
      const userTrigger = document.getElementById('user-menu-trigger');
      if (userWrap) userWrap.classList.remove('open');
      if (userTrigger) userTrigger.setAttribute('aria-expanded', 'false');
      fetchNotifications();
    }
  }

  function init() {
    if (state.initialized) return;
    const wrap = document.getElementById('user-notif-wrap');
    if (!wrap) return;
    state.initialized = true;

    const trigger = document.getElementById('user-notif-trigger');
    const markAllBtn = document.getElementById('notif-mark-all-btn');
    const closeBtn = document.getElementById('notif-mobile-close-btn');
    const listEl = document.getElementById('user-notif-list');
    const filterRow = document.getElementById('notif-filter-row');
    const chatLink = document.getElementById('notif-open-chat-link');

    trigger?.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      setOpen();
    });

    closeBtn?.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      setOpen(false);
    });

    markAllBtn?.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      markAllRead();
    });

    filterRow?.addEventListener('click', (e) => {
      const btn = e.target.closest('.notif-filter-btn');
      if (!btn) return;
      state.filter = btn.dataset.filter || 'all';
      filterRow.querySelectorAll('.notif-filter-btn').forEach((b) => {
        b.classList.toggle('active', b === btn);
      });
      renderList();
    });

    listEl?.addEventListener('click', (e) => {
      const row = e.target.closest('.notif-item');
      if (!row) return;
      handleItemClick(row.dataset.notifId);
    });

    chatLink?.addEventListener('click', (e) => {
      e.preventDefault();
      setOpen(false);
      openAdminChatPanel();
    });

    document.addEventListener('click', (e) => {
      if (!wrap.contains(e.target)) {
        setOpen(false);
      }
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        if (detailModalEl && detailModalEl.classList.contains('is-open')) {
          closeNotifDetailModal();
        } else {
          setOpen(false);
        }
      }
    });

    // Đồng bộ realtime từ api/realtime.php
    window.addEventListener('fastfood:notif-poll', (e) => {
      const detail = e.detail || {};
      if (typeof detail.unreadCount === 'number') {
        state.unreadCount = detail.unreadCount;
        updateBadges();
      }
      if (Array.isArray(detail.newNotifications) && detail.newNotifications.length > 0) {
        let addedAny = false;
        detail.newNotifications.forEach((n) => {
          if (!state.items.some((existing) => Number(existing.id) === Number(n.id))) {
            state.items.unshift(n);
            addedAny = true;
            if (!state.seenToastIds.has(n.id)) {
              state.seenToastIds.add(n.id);
              window.UIComponents?.showToast?.(n.title || 'Bạn có thông báo mới từ FASTFOOD!', 'info');
            }
          }
        });
        if (addedAny) {
          state.items = state.items.slice(0, 30);
          renderList();
        }
      }
    });

    window.addEventListener('fastfood:support-new_message', (e) => {
      const sender = e.detail?.message?.senderRole || e.detail?.message?.sender;
      if (sender === 'admin') {
        setTimeout(fetchNotifications, 250);
      }
    });

    fetchNotifications();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  window.FASTFOOD_NOTIF = {
    refresh: fetchNotifications,
    open: () => setOpen(true),
    close: () => setOpen(false),
    toggle: () => setOpen(),
  };
})(window, document);
