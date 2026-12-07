/**
 * FASTFOOD - Unified Realtime Engine (PHP Native & Cross-Tab Broadcast)
 * Đồng bộ Realtime Đơn Hàng & Tin Nhắn giữa các Tab bằng BroadcastChannel và Polling
 */
(function(window) {
  'use strict';

  // 1. Âm thanh chuông báo đơn mới (Ding-Dong Chime bằng Web Audio API)
  window.playOrderNotificationSound = function() {
    try {
      const AudioCtx = window.AudioContext || window.webkitAudioContext;
      if (!AudioCtx) return;
      const ctx = new AudioCtx();
      const now = ctx.currentTime;

      // Note 1: E5 (659.25Hz)
      const osc1 = ctx.createOscillator();
      const gain1 = ctx.createGain();
      osc1.type = 'sine';
      osc1.frequency.setValueAtTime(659.25, now);
      gain1.gain.setValueAtTime(0.3, now);
      gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.45);
      osc1.connect(gain1);
      gain1.connect(ctx.destination);
      osc1.start(now);
      osc1.stop(now + 0.45);

      // Note 2: B5 (987.77Hz)
      const osc2 = ctx.createOscillator();
      const gain2 = ctx.createGain();
      osc2.type = 'sine';
      osc2.frequency.setValueAtTime(987.77, now + 0.12);
      gain2.gain.setValueAtTime(0.35, now + 0.12);
      gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.75);
      osc2.connect(gain2);
      gain2.connect(ctx.destination);
      osc2.start(now + 0.12);
      osc2.stop(now + 0.75);
    } catch (e) {
      console.log('[Realtime] Âm thanh chờ tương tác người dùng:', e);
    }
  };

  // 2. Kênh truyền tin trực tiếp giữa các tab (0ms Latency)
  const channel = (typeof BroadcastChannel !== 'undefined') ? new BroadcastChannel('fastfood_realtime') : null;
  const listeners = {};
  const processedEventIds = new Set();

  function triggerLocalListeners(eventName, payload) {
    if (listeners[eventName] && Array.isArray(listeners[eventName])) {
      listeners[eventName].forEach(cb => {
        try { cb(payload); } catch (err) { console.error('[Realtime Listener Error]', err); }
      });
    }
    const eventSlug = eventName.replace(/:/g, '-');
    window.dispatchEvent(new CustomEvent('fastfood:' + eventSlug, { detail: payload }));
  }

  // 3. Socket Object Interface (Tương thích 100% với Socket.IO của Admin & Chatbot)
  const socket = {
    connected: true,
    id: 'ff-native-' + Math.random().toString(36).substring(2, 9),

    on: function(event, callback) {
      if (!listeners[event]) listeners[event] = [];
      listeners[event].push(callback);
      return socket;
    },

    off: function(event, callback) {
      if (!listeners[event]) return socket;
      if (!callback) {
        delete listeners[event];
      } else {
        listeners[event] = listeners[event].filter(cb => cb !== callback);
      }
      return socket;
    },

    emit: function(event, data, callback) {
      const eventId = 'evt-' + Date.now() + '-' + Math.random().toString(36).substring(2, 6);
      processedEventIds.add(eventId);

      // A. Bắn qua BroadcastChannel cho các tab khác
      if (channel) {
        channel.postMessage({
          id: eventId,
          type: event,
          data: data,
          timestamp: Date.now()
        });
      }

      // B. Kích hoạt tại tab hiện tại
      triggerLocalListeners(event, data);

      // C. Xử lý backend HTTP nếu là tác vụ cập nhật đơn hoặc gửi chat
      if (event === 'admin:order:status' && data) {
        const orderNo = String(data.orderNo || data.id || '').replace(/^#/, '').trim();
        const status = data.status;
        if (orderNo && status) {
          const baseUrl = (typeof window.BASE_URL === 'string' && window.BASE_URL.trim()) ? window.BASE_URL.replace(/\/+$/, '') : '';
          fetch(`${baseUrl}/api/v1/realtime/orders/${encodeURIComponent(orderNo)}/status`, {
            method: 'PATCH',
            headers: {
              'Content-Type': 'application/json',
              'Authorization': 'Bearer ' + (sessionStorage.getItem('fastfood_auth_token') || '')
            },
            body: JSON.stringify({ status: status })
          }).catch(err => console.warn('[Realtime Status Sync Error]', err));

          // Phát sự kiện order:updated cho khách hàng ở tab khác
          const updatePayload = {
            id: orderNo,
            orderCode: orderNo,
            orderNo: '#' + orderNo,
            status: status,
            statusText: status
          };
          if (channel) {
            channel.postMessage({ type: 'order:updated', data: updatePayload });
          }
          triggerLocalListeners('order:updated', updatePayload);
        }
      }

      if (typeof callback === 'function') {
        setTimeout(() => callback(null, { success: true }), 15);
      }
      return socket;
    },

    timeout: function(ms) {
      return {
        emit: function(event, data, callback) {
          return socket.emit(event, data, callback);
        }
      };
    }
  };

  // 4. Lắng nghe tin nhắn từ BroadcastChannel (Cross-tab Realtime)
  if (channel) {
    channel.onmessage = function(event) {
      const payload = event.data;
      if (!payload || !payload.type) return;

      if (payload.id && processedEventIds.has(payload.id)) {
        return; // Bỏ qua nếu là sự kiện chính tab này vừa phát
      }
      if (payload.id) processedEventIds.add(payload.id);

      const eventName = payload.type;
      const eventData = payload.data !== undefined ? payload.data : payload;

      // Nếu có đơn mới và đang ở trang Admin -> phát chuông báo
      if (eventName === 'order:new') {
        const isAdmin = window.location.pathname.includes('/admin') || window.location.pathname.includes('dashboard');
        if (isAdmin) {
          window.playOrderNotificationSound();
        }
      }

      // Nếu nội dung website/bestseller/thực đơn/voucher được cập nhật từ Admin -> tự động đồng bộ các tab khách hàng
      if (eventName === 'content:updated') {
        const isAdmin = window.location.pathname.includes('/admin') || window.location.pathname.includes('dashboard');
        if (!isAdmin) {
          const col = String(payload.collection || eventData?.collection || '').toLowerCase();
          const path = window.location.pathname;
          const isHome = path.endsWith('index.php') || path === '/' || path === '';
          const isFoods = path.includes('foods.php') || path.includes('food-detail.php');
          const isVouchers = path.includes('vouchers.php');
          const isProfile = path.includes('profile.php');
          if (isVouchers && col === 'vouchers' && typeof window.syncVouchersLiveState === 'function') {
            window.syncVouchersLiveState();
          } else if (
            col === 'footer_settings' ||
            (isHome && (!col || ['bestseller', 'flash_sale', 'banners', 'products', 'categories', 'footer_settings'].includes(col))) ||
            (isFoods && ['products', 'categories'].includes(col)) ||
            (isVouchers && col === 'vouchers') ||
            (isProfile && ['loyalty', 'vouchers'].includes(col))
          ) {
            setTimeout(() => window.location.reload(), 350);
          }
        }
      }

      triggerLocalListeners(eventName, eventData);
    };
  }

  // 5. Intelligent Background Polling (Dự phòng đồng bộ với Database MySQL)
  let lastOrderId = 0;
  let lastChatId = 0;
  let lastUserId = 0;
  let lastNotifId = 0;
  let notifBaselineInitialized = false;
  let lastOrderUpdate = '';
  let lastBannersUpdatedAt = '';
  let isPolling = false;

  async function pollServer() {
    if (isPolling) return;
    if (typeof document !== 'undefined' && document.hidden) return;
    isPolling = true;

    try {
      const isAdmin = window.location.pathname.includes('/admin');
      const trackedOrder = window.TRACKED_ORDER_CODE || '';
      const params = new URLSearchParams({
        action: 'poll',
        lastOrderId: String(lastOrderId),
        lastChatId: String(lastChatId),
        lastUserId: String(lastUserId),
        lastNotifId: String(lastNotifId),
        notifInit: notifBaselineInitialized ? '1' : '0',
        lastOrderUpdate: lastOrderUpdate,
        orderCode: trackedOrder
      });

      const pollUrl = (typeof window.getApiUrl === 'function')
        ? window.getApiUrl('api/realtime.php')
        : ((window.BASE_URL || '').replace(/\/+$/, '') + '/api/realtime.php');
      const res = await fetch(`${pollUrl}?${params.toString()}`, {
        headers: { Accept: 'application/json' }
      });
      if (!res.ok) throw new Error('Poll failed');
      const result = await res.json();

      if (result.success && result.data) {
        const d = result.data;

        // Cập nhật mốc ban đầu nếu là lần đầu tiên poll
        if (lastOrderId === 0 && d.maxOrderId) {
          lastOrderId = d.maxOrderId;
        } else if (d.maxOrderId) {
          lastOrderId = Math.max(lastOrderId, d.maxOrderId);
        }

        if (lastChatId === 0 && d.maxChatId) {
          lastChatId = d.maxChatId;
        } else if (d.maxChatId) {
          lastChatId = Math.max(lastChatId, d.maxChatId);
        }

        if (lastUserId === 0 && d.maxUserId) {
          lastUserId = d.maxUserId;
        } else if (d.maxUserId) {
          lastUserId = Math.max(lastUserId, d.maxUserId);
        }

        if (!notifBaselineInitialized) {
          if (typeof d.maxNotifId === 'number') {
            lastNotifId = d.maxNotifId;
            notifBaselineInitialized = true;
          }
        } else if (d.maxNotifId) {
          lastNotifId = Math.max(lastNotifId, d.maxNotifId);
        }

        if (d.serverTime) {
          lastOrderUpdate = d.serverTime;
        }

        if (d.bannersUpdatedAt) {
          if (lastBannersUpdatedAt === '') {
            lastBannersUpdatedAt = d.bannersUpdatedAt;
          } else if (lastBannersUpdatedAt !== d.bannersUpdatedAt) {
            lastBannersUpdatedAt = d.bannersUpdatedAt;
            if (!isAdmin && (window.location.pathname.endsWith('index.php') || window.location.pathname === '/' || window.location.pathname === '')) {
              setTimeout(() => window.location.reload(), 300);
            }
          }
        }

        // A. Có đơn hàng mới cho Admin
        if (Array.isArray(d.newOrders) && d.newOrders.length > 0) {
          d.newOrders.forEach(order => {
            const orderPayload = { order: order };
            triggerLocalListeners('order:new', orderPayload);
            if (isAdmin) window.playOrderNotificationSound();
          });
        }

        // A1b. Có khách hàng mới đăng ký cho Admin
        if (Array.isArray(d.newUsers) && d.newUsers.length > 0) {
          d.newUsers.forEach(user => {
            triggerLocalListeners('user:new', { user: user });
          });
        }

        // A2. Đơn hàng vừa thay đổi trạng thái / thanh toán (Cross-browser polling)
        if (Array.isArray(d.updatedOrders) && d.updatedOrders.length > 0) {
          d.updatedOrders.forEach(upd => {
            triggerLocalListeners('order:updated', upd);
            if (upd.paymentStatus === 'completed') {
              triggerLocalListeners('payment:updated', {
                orderCode: upd.orderCode,
                paymentStatus: 'completed'
              });
            }
          });
        }

        // B. Có tin nhắn mới
        if (Array.isArray(d.newMessages) && d.newMessages.length > 0) {
          d.newMessages.forEach(msg => {
            const chatPayload = {
              sessionId: 'cust-' + msg.customer_id,
              customerId: msg.customer_id,
              message: {
                id: msg.id,
                sender: msg.sender_role,
                senderRole: msg.sender_role,
                message: msg.message,
                time: (msg.created_at || '').substring(11, 16)
              }
            };
            triggerLocalListeners('support:new_message', chatPayload);
          });
        }

        // C. Trạng thái đơn hàng đang theo dõi (trang order-tracking.php)
        if (d.trackedOrder) {
          triggerLocalListeners('order:updated', d.trackedOrder);
        }

        // D. Tổng số tin nhắn chưa đọc cho Admin
        if (d.unreadChatCount !== undefined) {
          triggerLocalListeners('support:unread_count', { count: d.unreadChatCount });
          if (typeof window !== 'undefined') {
            window.dispatchEvent(new CustomEvent('support:unread_count', { detail: { count: d.unreadChatCount } }));
            if (typeof window.updateMessagesNavBadge === 'function') {
              window.updateMessagesNavBadge(d.unreadChatCount);
            }
          }
        }

        // E. Thông báo khách hàng (Cập nhật Admin, Voucher mới, Chat Admin, Sinh nhật)
        if (d.unreadNotifCount !== undefined || (Array.isArray(d.newNotifications) && d.newNotifications.length > 0)) {
          window.dispatchEvent(new CustomEvent('fastfood:notif-poll', {
            detail: {
              unreadCount: d.unreadNotifCount,
              newNotifications: Array.isArray(d.newNotifications) ? d.newNotifications : [],
              maxNotifId: d.maxNotifId || 0
            }
          }));
        }
      }
    } catch (err) {
      // Im lặng để không làm phiền console khi mất mạng tạm thời
    } finally {
      isPolling = false;
    }
  }

  // Khởi chạy vòng lặp Polling: nếu đang theo dõi đơn thì poll mỗi 2s, bình thường mỗi 5s
  const pollInterval = (typeof window !== 'undefined' && window.TRACKED_ORDER_CODE) ? 2000 : 5000;
  setInterval(pollServer, pollInterval);
  if (typeof document !== 'undefined') {
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden) pollServer();
    });
  }

  // 6. Global Exports
  window.FASTFOOD_SOCKET = socket;
  window.initFastfoodRealtime = function(user = null) {
    if (window.fastfoodRealtimeReady) return window.fastfoodRealtimeReady;

    window.fastfoodRealtimeReady = new Promise(resolve => {
      setTimeout(() => {
        triggerLocalListeners('connect', {});
        window.dispatchEvent(new CustomEvent('fastfood:socket-connected', { detail: { socket } }));
        resolve(socket);
      }, 30);
    });
    return window.fastfoodRealtimeReady;
  };

  // Khởi động sẵn
  window.initFastfoodRealtime();

})(window);
