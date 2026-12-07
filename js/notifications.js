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

  function handleItemClick(notifId) {
    const item = state.items.find((it) => Number(it.id) === Number(notifId));
    if (!item) return;

    // Gửi đánh dấu đã đọc không chặn luồng chuyển trang (keepalive)
    markRead(notifId);
    setOpen(false);

    if (item.category === 'admin_chat' || item.action === 'open_admin_chat') {
      if (openAdminChatPanel()) return;
    }

    if (item.url) {
      navigateToTargetUrl(item.url, item);
    }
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
        setOpen(false);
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
