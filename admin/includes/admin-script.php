<script>
    (async () => {
      if (window.location.protocol === 'file:') {
        window.location.replace('http://localhost:5000/pages/admin/dashboard.html');
        return;
      }

      window.BASE_URL = <?= json_encode(BASE_URL) ?>;
      const serverToken = <?= json_encode($adminToken) ?>;
      const serverUser = <?= json_encode([
          'id' => (int)$currentUser['id'],
          'fullName' => $currentUser['full_name'],
          'email' => $currentUser['email'],
          'role' => $isAdmin ? 'admin' : 'staff',
          'roleId' => (int)$currentUser['role_id']
      ]) ?>;
      const isAdminUser = <?= $isAdmin ? 'true' : 'false' ?>;
      const isSuperAdmin = isAdminUser;
      const isStaffUser = <?= $isStaff ? 'true' : 'false' ?>;

      const STORAGE_KEY = 'fastfood-admin-dashboard-v1';
      const pageSize = 5;
      const tokenKey = 'fastfood_auth_token';
      let token = serverToken || sessionStorage.getItem(tokenKey);
      if (serverToken) {
        sessionStorage.setItem(tokenKey, serverToken);
      }

      function showAccessMessage(title, message) {
        const content = document.querySelector('.content');
        if (!content) return;
        content.innerHTML = '';
        const panel = document.createElement('section');
        panel.className = 'table-panel';
        panel.style.padding = '30px';
        const heading = document.createElement('h1');
        heading.textContent = title;
        const description = document.createElement('p');
        description.textContent = message;
        const loginLink = document.createElement('a');
        loginLink.className = 'primary-button';
        loginLink.href = '/login.php';
        loginLink.textContent = 'Đến trang đăng nhập';
        panel.append(heading, description, loginLink);
        content.appendChild(panel);
      }

      let authenticatedUser = serverUser;

      const liveSocket = (typeof window.initFastfoodRealtime === 'function') ? await window.initFastfoodRealtime(authenticatedUser) : null;
      let reviewsUiReady = false;
      const pendingReviewEvents = new Map();
      let renderedReviews = [];
      let reviewsLoaded = false;
      let reviewsRequestId = 0;

      let unreadReviewsBadgeCount = 0;
      const reviewsNavBadge = document.getElementById('reviews-nav-badge');

      function updateReviewsBadge(count) {
        if (!reviewsNavBadge) return;
        if (typeof count === 'number') {
          unreadReviewsBadgeCount = Math.max(0, count);
        }
        if (unreadReviewsBadgeCount > 0 && activeSection !== 'reviews') {
          reviewsNavBadge.textContent = unreadReviewsBadgeCount > 9 ? '9+' : String(unreadReviewsBadgeCount);
          reviewsNavBadge.hidden = false;
        } else {
          reviewsNavBadge.hidden = true;
          reviewsNavBadge.textContent = '0';
        }
      }

      function clearReviewsBadge() {
        unreadReviewsBadgeCount = 0;
        try {
          localStorage.setItem('fastfood_admin_last_seen_review_time', String(Date.now()));
        } catch {}
        if (reviewsNavBadge) {
          reviewsNavBadge.hidden = true;
          reviewsNavBadge.textContent = '0';
        }
      }

      liveSocket?.on('review:new', (review) => {
        const target = review.target === 'driver' ? 'tài xế' : 'quán ăn';
        showToast(`Đánh giá mới từ ${review.customerName || 'khách hàng'} cho ${target}: ${review.rating}/5 sao.`);
        const cleanCode = String(review.orderCode || '').replace(/^#/, '');
        const normalizedReview = {
          ...review,
          orderCode: cleanCode,
          isNew: true,
        };
        const key = `${cleanCode}:${review.target}`;
        pendingReviewEvents.set(key, normalizedReview);
        renderedReviews = mergeReviews(renderedReviews, [normalizedReview]);
        reviewsLoaded = true;

        if (reviewsUiReady && activeSection === 'reviews') {
          renderOrderReviews(renderedReviews);
        } else {
          unreadReviewsBadgeCount += 1;
          updateReviewsBadge();
        }
        loadOrderReviews({ silent: true });
      });

      if (typeof window.initAdminChatInbox === 'function') {
        window.adminChatInbox = window.initAdminChatInbox({
          socket: liveSocket,
          token: serverToken || token,
          apiUrl: '<?= BASE_URL ?>/api/v1',
        });
      }

      let dashboardReady = false;
      const pendingOrderEvents = [];
      const pendingPaymentEvents = [];
      const realtimeStatus = document.getElementById('realtime-status');
      function setRealtimeStatus(connected) {
        if (!realtimeStatus) return;
        realtimeStatus.textContent = connected ? 'Đang trực tuyến' : 'Mất kết nối';
        realtimeStatus.classList.toggle('connected', connected);
        realtimeStatus.classList.toggle('disconnected', !connected);
      }
      setRealtimeStatus(true);

      if (liveSocket) {
        liveSocket.on('connect', () => {
          setRealtimeStatus(true);
          if (dashboardReady) refreshOrders();
          if (activeSection === 'reviews') loadOrderReviews({ silent: true });
        });
        liveSocket.on('disconnect', () => setRealtimeStatus(false));
        liveSocket.on('order:new', ({ order } = {}) => {
          if (!dashboardReady) {
            pendingOrderEvents.push({ type: 'new', order });
            return;
          }
          handleNewOrder(order);
        });
        liveSocket.on('order:updated', (update) => {
          if (!dashboardReady) {
            pendingOrderEvents.push({ type: 'updated', update });
            return;
          }
          handleOrderUpdate(update);
        });
        liveSocket.on('user:new', ({ user } = {}) => {
          handleNewUser(user);
        });
        liveSocket.on('payment:updated', (update) => {
          if (!dashboardReady) {
            pendingPaymentEvents.push(update);
            return;
          }
          handlePaymentUpdate(update);
        });
        liveSocket.on('notification:new', (notification) => {
          handleIncomingNotification(notification);
        });
        liveSocket.on('support:unread_count', ({ count } = {}) => {
          if (typeof window.updateMessagesNavBadge === 'function') {
            window.updateMessagesNavBadge(count);
          }
        });
        window.addEventListener('fastfood:notification-new', (event) => {
          if (event.detail) handleIncomingNotification(event.detail);
        });
      }

      let publishedContent = window.FASTFOOD_DATA || {};

      document.querySelector('.profile-copy strong').textContent = authenticatedUser.fullName;
      document.querySelector('.profile-copy span').textContent = authenticatedUser.email;
      document.getElementById('admin-profile-clickable')?.addEventListener('click', () => {
        if (confirm('Bạn có muốn đăng xuất khỏi trang quản trị không?')) {
          document.getElementById('logout-button')?.click();
        }
      });
      document.getElementById('logout-button').addEventListener('click', () => {
        sessionStorage.removeItem(tokenKey);
        for (const key of ['fastfood_user', 'fastfood_cart', 'fastfood_orders', 'fastfood_active_order', 'fastfood_applied_coupon', 'fastfood_available_coupons']) {
          sessionStorage.removeItem(key);
        }
        window.location.href = '<?= BASE_URL ?>/admin/logout.php';
      });

      const sections = {
        dashboard: {
          title: 'Tổng quan hệ thống', description: 'Theo dõi hoạt động kinh doanh và quản lý dữ liệu của bạn.',
          tableTitle: 'Sản phẩm gần đây', subtitle: 'Danh sách sản phẩm được cập nhật mới nhất', collection: 'products',
          goal: 'Theo dõi doanh thu, đơn hàng và sản phẩm nổi bật để nắm bắt tình hình kinh doanh trong tuần.',
          metricLabel: 'đơn mới trong 7 ngày',
        },
        categories: {
          title: 'Quản lý danh mục', description: 'Sắp xếp và cập nhật các danh mục món ăn trên hệ thống.',
          tableTitle: 'Danh sách danh mục', subtitle: 'Quản lý các nhóm sản phẩm đang hiển thị', collection: 'categories',
          goal: 'Phân nhóm món ăn rõ ràng để khách dễ tìm kiếm; rà soát danh mục đang hoạt động và số sản phẩm thuộc từng nhóm.',
          metricLabel: 'danh mục đang hoạt động',
        },
        products: {
          title: 'Quản lý sản phẩm', description: 'Theo dõi thực đơn và tình trạng kinh doanh của sản phẩm.',
          tableTitle: 'Danh sách sản phẩm', subtitle: 'Tất cả sản phẩm trên hệ thống', collection: 'products',
          goal: 'Cập nhật tên món, danh mục, quán, giá bán và tình trạng còn hàng để thực đơn hiển thị chính xác.',
          metricLabel: 'sản phẩm đang bán',
        },
        restaurants: {
          title: 'Quản lý quán ăn', description: 'Cập nhật địa chỉ và đường dẫn của các quán trên website.',
          tableTitle: 'Danh sách quán ăn', subtitle: 'Thông tin quán được hiển thị trên FASTFOOD', collection: 'restaurants',
          goal: 'Quản lý thông tin, địa chỉ và trạng thái hiển thị của từng quán để khách đặt món đúng địa điểm.',
          metricLabel: 'quán đang hoạt động',
        },
        orders: {
          title: 'Quản lý đơn hàng', description: 'Theo dõi tiến độ và thông tin các đơn hàng gần đây.',
          tableTitle: 'Danh sách đơn hàng', subtitle: 'Đơn hàng mới nhất trên FASTFOOD', collection: 'orders',
          goal: 'Theo dõi trạng thái đơn từ lúc xác nhận đến khi giao xong; xử lý đơn đang chờ và cập nhật trạng thái kịp thời.',
          metricLabel: 'đơn đang chờ xác nhận',
        },
        users: {
          title: 'Quản lý người dùng', description: 'Xem và quản lý thông tin tài khoản trên hệ thống.',
          tableTitle: 'Danh sách người dùng', subtitle: 'Tài khoản khách hàng và đối tác', collection: 'users',
          goal: 'Quản lý thông tin liên hệ, vai trò và trạng thái tài khoản để duy trì dữ liệu người dùng chính xác.',
          metricLabel: 'tài khoản đang hoạt động',
        },
      };
      const schemas = {
        categories: {
          singular: 'danh mục', statusOptions: ['Đang hoạt động', 'Đã ẩn'],
          columns: [{ key: 'name', label: 'Tên danh mục' }, { key: 'description', label: 'Mô tả' }, { key: 'itemCount', label: 'Số sản phẩm' }, { key: 'status', label: 'Trạng thái' }],
          fields: [{ key: 'name', label: 'Tên danh mục', required: true }, { key: 'description', label: 'Mô tả' }, { key: 'itemCount', label: 'Số sản phẩm', type: 'number', min: 0 }, { key: 'status', label: 'Trạng thái', type: 'status' }],
        },
        products: {
          singular: 'sản phẩm', statusOptions: ['Đang bán', 'Tạm hết'],
          columns: [{ key: 'name', label: 'Sản phẩm' }, { key: 'category', label: 'Danh mục' }, { key: 'price', label: 'Giá bán' }, { key: 'status', label: 'Trạng thái' }],
          fields: [{ key: 'name', label: 'Tên sản phẩm', placeholder: 'Nhập tên món ăn...', required: true }, { key: 'description', label: 'Mô tả sản phẩm', type: 'textarea', rows: 4, placeholder: 'Nhập mô tả chi tiết cho sản phẩm...' }, { key: 'category', label: 'Danh mục', type: 'category-select', placeholder: 'Chọn danh mục món ăn', required: true }, { key: 'restaurant', label: 'Nhà hàng', type: 'restaurant-select', placeholder: 'Chọn nhà hàng / chi nhánh', required: true }, { key: 'address', label: 'Địa chỉ món ăn', placeholder: 'Tự động điền theo nhà hàng hoặc nhập địa chỉ...', required: true }, { key: 'image', label: 'URL ảnh món ăn', type: 'image' }, { key: 'price', label: 'Giá gốc (đ)', type: 'number', min: 0, required: true }, { key: 'discountPrice', label: 'Giá ưu đãi (đ, 0 = không giảm)', type: 'number', min: 0 }, { key: 'status', label: 'Trạng thái', type: 'status' }],
        },
        restaurants: {
          singular: 'quán ăn', statusOptions: ['Đang hoạt động', 'Đã ẩn'],
          columns: [{ key: 'name', label: 'Tên quán ăn' }, { key: 'address', label: 'Địa chỉ' }, { key: 'url', label: 'URL quán ăn' }, { key: 'status', label: 'Trạng thái' }],
          fields: [{ key: 'name', label: 'Tên quán ăn', required: true }, { key: 'address', label: 'Địa chỉ', required: true }, { key: 'url', label: 'URL quán ăn', type: 'url' }, { key: 'status', label: 'Trạng thái', type: 'status' }],
        },
        orders: {
          singular: 'đơn hàng', statusOptions: ['Chờ xác nhận', 'Đang chuẩn bị', 'Đang giao', 'Đã giao', 'Đã hủy'],
          columns: [{ key: 'orderNo', label: 'Mã đơn hàng' }, { key: 'customer', label: 'Khách hàng' }, { key: 'restaurant', label: 'Nhà hàng' }, { key: 'total', label: 'Tổng tiền' }, { key: 'paymentLabel', label: 'Thanh toán' }, { key: 'date', label: 'Ngày đặt' }, { key: 'status', label: 'Trạng thái' }],
          fields: [{ key: 'status', label: 'Trạng thái', type: 'status' }],
        },
        users: {
          singular: 'người dùng', statusOptions: ['Đang hoạt động', 'Không hoạt động', 'Đã khóa'],
          columns: [{ key: 'name', label: 'Họ và tên' }, { key: 'email', label: 'Email' }, { key: 'phone', label: 'Số điện thoại' }, { key: 'role', label: 'Vai trò' }, { key: 'status', label: 'Trạng thái' }],
          fields: [{ key: 'name', label: 'Họ và tên', required: true }, { key: 'email', label: 'Email', type: 'email', required: true }, { key: 'phone', label: 'Số điện thoại', type: 'tel' }, { key: 'role', label: 'Vai trò', type: 'role-select', placeholder: 'Chọn vai trò', required: true }, { key: 'status', label: 'Trạng thái', type: 'status' }],
        },
      };
      const seedData = {
        restaurants: (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.restaurants))
          ? window.FASTFOOD_DATA.restaurants
          : [],
        categories: (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.categories))
          ? window.FASTFOOD_DATA.categories
          : [],
        products: (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.products))
          ? window.FASTFOOD_DATA.products
          : [],
        orders: (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.orders))
          ? window.FASTFOOD_DATA.orders
          : [],
        users: (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.users))
          ? window.FASTFOOD_DATA.users
          : [],
      };

      let data = {
        restaurants: [...seedData.restaurants],
        categories: [...seedData.categories],
        products: [...seedData.products],
        orders: [...seedData.orders],
        users: [...seedData.users],
      };

      let activeSection = 'dashboard';
      let categoriesViewMode = 'table';
      let currentPage = 1;
      let searchTerm = '';
      let statusFilter = '';
      let tableExtraFilter = '';
      let tableDateFrom = '';
      let tableDateTo = '';
      let editingId = null;
      let imagePreviewObjectUrl = null;
      const tableHead = document.getElementById('table-head');
      const tableBody = document.getElementById('table-body');
      const filterSelect = document.getElementById('status-filter');
      const chatInbox = document.getElementById('chat-inbox');
      const aiBotSection = document.getElementById('ai-bot-section');
      const tablePanel = document.getElementById('table-title').closest('.table-panel');
      const reviewsSection = document.getElementById('reviews-section');
      const bestsellerSection = document.getElementById('bestseller-section');
      const flashSaleSection = document.getElementById('flash-sale-section');
      const bannersSection = document.getElementById('banners-section');
      const adPopupsSection = document.getElementById('ad-popups-section');
      const statsSection = document.getElementById('stats-section');
      const footerSettingsSection = document.getElementById('footer-settings-section');
      const reviewsList = document.getElementById('reviews-list');
      const reviewsCount = document.getElementById('reviews-count');
      document.querySelectorAll('.reviews-view-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          const mode = btn.dataset.reviewsView === 'grid' ? 'grid' : 'list';
          document.querySelectorAll('.reviews-view-btn').forEach((b) => {
            b.classList.toggle('active', b === btn);
          });
          if (reviewsList) {
            reviewsList.classList.toggle('view-list', mode === 'list');
          }
        });
      });
      reviewsUiReady = true;
      const dialog = document.getElementById('record-dialog');
      const form = document.getElementById('record-form');

      function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
          '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
        })[char]);
      }

      function showToast(message, isError = false) {
        let container = document.getElementById('toast-container');
        if (!container) {
          container = document.createElement('div');
          container.id = 'toast-container';
          document.body.appendChild(container);
        }
        const toast = document.createElement('div');
        toast.className = `toast${isError ? ' error' : ''}`;
        toast.style.display = 'flex';
        toast.style.alignItems = 'center';
        toast.style.gap = '8px';
        const iconSpan = document.createElement('span');
        iconSpan.style.display = 'inline-flex';
        iconSpan.style.flexShrink = '0';
        iconSpan.innerHTML = ffIcon(isError ? 'alert' : 'check', 16);
        const msgSpan = document.createElement('span');
        msgSpan.textContent = String(message || '').replace(/^[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}\u2705\u26A0\uFE0F\s]+/u, '');
        toast.append(iconSpan, msgSpan);
        container.appendChild(toast);
        window.setTimeout(() => toast.remove(), 3400);
      }

      let reviewFilterValue = 'all';
      let reviewSearchTerm = '';
      let reviewDateFrom = '';
      let reviewDateTo = '';

      async function loadOrderReviews(options = {}) {
        const requestId = ++reviewsRequestId;
        let rawOrderReviews = (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.reviews)) ? window.FASTFOOD_DATA.reviews : [];
        let rawProdReviews = (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.productReviews)) ? window.FASTFOOD_DATA.productReviews : [];

        if (!options.skipFetch) {
          try {
            const [orderResponse, productResponse] = await Promise.all([
              fetch('api.php?action=get_order_reviews'),
              fetch('api.php?action=get_product_reviews')
            ]);
            const [orderResult, productResult] = await Promise.all([orderResponse.json(), productResponse.json()]);
            if (orderResponse.ok && orderResult.success && Array.isArray(orderResult.data?.order_reviews)) {
              rawOrderReviews = orderResult.data.order_reviews;
              if (window.FASTFOOD_DATA) window.FASTFOOD_DATA.reviews = rawOrderReviews;
            } else {
              throw new Error(orderResult.message || 'Không thể tải đánh giá quán.');
            }
            if (productResponse.ok && productResult.success && Array.isArray(productResult.data?.product_reviews)) {
              rawProdReviews = productResult.data.product_reviews;
              if (window.FASTFOOD_DATA) window.FASTFOOD_DATA.productReviews = rawProdReviews;
            } else {
              throw new Error(productResult.message || 'Không thể tải đánh giá món ăn.');
            }
          } catch (error) {
            console.warn('[loadOrderReviews]', error);
          }
        }
        if (requestId !== reviewsRequestId) return;

        const mappedOrders = rawOrderReviews.map(r => ({
          id: 'ord_' + r.id,
          rawId: r.id,
          orderCode: r.order_code || r.order_id || '',
          customerName: r.customer_name || 'Khách hàng',
          restaurantName: r.restaurant_name || '',
          target: r.target || 'restaurant',
          rating: Number(r.rating || 5),
          comment: r.comment || '',
          replyContent: r.reply_from_restaurant || '',
          isApproved: Number(r.is_approved ?? 1) === 1,
          submittedAt: r.created_at || new Date().toISOString()
        }));

        const mappedProducts = rawProdReviews.map(pr => ({
          id: 'prod_' + pr.id,
          rawId: Number(pr.id),
          productId: Number(pr.product_id),
          productName: pr.product_name || ('Món #' + pr.product_id),
          customerName: pr.customer_name || 'Thực khách FASTFOOD',
          target: 'product',
          rating: Number(pr.rating || 5),
          comment: pr.comment || '',
          variantInfo: pr.variant_info || '',
          replyContent: pr.reply_content || '',
          isVerifiedPurchase: Number(pr.is_verified_purchase) === 1,
          isApproved: Number(pr.is_approved ?? 1) === 1,
          helpfulCount: Number(pr.helpful_count || 0),
          submittedAt: pr.created_at || new Date().toISOString()
        }));

        renderedReviews = [...mappedProducts, ...mappedOrders].sort((a, b) => (
          new Date(b.submittedAt || 0).getTime() - new Date(a.submittedAt || 0).getTime()
        ));

        reviewsLoaded = true;
        let lastSeenReviewMs = Number(localStorage.getItem('fastfood_admin_last_seen_review_time') || 0);
        if (!lastSeenReviewMs) {
          lastSeenReviewMs = Date.now();
          try { localStorage.setItem('fastfood_admin_last_seen_review_time', String(lastSeenReviewMs)); } catch {}
        }
        const unseenReviewsCount = renderedReviews.filter((r) => {
          const ts = new Date(r.submittedAt || 0).getTime();
          return !Number.isNaN(ts) && ts > lastSeenReviewMs;
        }).length;
        updateReviewsBadge(unseenReviewsCount);
        if (activeSection === 'reviews' || options.forceRender) {
          renderOrderReviews(renderedReviews);
        }
      }

      function mergeReviews(...groups) {
        const byKey = new Map();
        groups.flat().forEach((review) => {
          if (review?.target === 'product' && review?.rawId) {
            byKey.set(`product:${review.rawId}`, review);
          } else if (review?.orderCode && ['driver', 'restaurant'].includes(review.target)) {
            const cleanCode = String(review.orderCode).replace(/^#/, '');
            const existing = byKey.get(`${cleanCode}:${review.target}`);
            byKey.set(`${cleanCode}:${review.target}`, {
              ...existing,
              ...review,
              orderCode: cleanCode,
              isNew: review.isNew || existing?.isNew || false,
            });
          }
        });
        return [...byKey.values()].sort((first, second) => (
          new Date(second.submittedAt || 0).getTime() - new Date(first.submittedAt || 0).getTime()
        ));
      }

      function openReviewReplyDialog(review) {
        return new Promise((resolve) => {
          const dialog = document.getElementById('review-reply-dialog');
          const form = document.getElementById('review-reply-form');
          const textarea = document.getElementById('review-reply-text');
          const description = document.getElementById('review-reply-description');
          const finish = (value) => {
            dialog.removeEventListener('close', onClose);
            form.removeEventListener('submit', onSubmit);
            resolve(value);
          };
          const onClose = () => finish(null);
          const onSubmit = (event) => {
            event.preventDefault();
            const reply = textarea.value.trim();
            if (!reply) {
              textarea.focus();
              showToast('Vui lòng nhập nội dung phản hồi.', true);
              return;
            }
            finish(reply);
            dialog.close();
          };

          description.textContent = `Phản hồi đánh giá của ${review.customerName || 'khách hàng'}.`;
          textarea.value = review.replyContent || '';
          document.getElementById('review-reply-close').onclick = () => dialog.close();
          document.getElementById('review-reply-cancel').onclick = () => dialog.close();
          dialog.addEventListener('close', onClose);
          form.addEventListener('submit', onSubmit);
          dialog.showModal();
          requestAnimationFrame(() => textarea.focus());
        });
      }

      function renderOrderReviews(reviews) {
        renderedReviews = reviews;
        let filtered = reviews;
        if (reviewFilterValue === 'product' || reviewFilterValue === 'driver' || reviewFilterValue === 'restaurant') {
          filtered = filtered.filter((r) => r.target === reviewFilterValue);
        } else if (['1', '2', '3', '4', '5'].includes(reviewFilterValue)) {
          filtered = filtered.filter((r) => Number(r.rating) === Number(reviewFilterValue));
        }
        if (reviewSearchTerm) {
          filtered = filtered.filter((r) =>
            String(r.orderCode || '').toLocaleLowerCase('vi').includes(reviewSearchTerm)
            || String(r.productName || '').toLocaleLowerCase('vi').includes(reviewSearchTerm)
            || String(r.customerName || '').toLocaleLowerCase('vi').includes(reviewSearchTerm)
            || String(r.restaurantName || '').toLocaleLowerCase('vi').includes(reviewSearchTerm)
            || String(r.comment || '').toLocaleLowerCase('vi').includes(reviewSearchTerm)
          );
        }
        if (reviewDateFrom || reviewDateTo) {
          filtered = filtered.filter((r) => {
            const d = new Date(r.submittedAt || '');
            if (Number.isNaN(d.getTime())) return false;
            const key = vietnamDateKey(d);
            if (reviewDateFrom && key < reviewDateFrom) return false;
            if (reviewDateTo && key > reviewDateTo) return false;
            return true;
          });
        }

        reviewsCount.textContent = `${filtered.length} / ${reviews.length} đánh giá`;
        reviewsList.replaceChildren();
        if (!filtered.length) {
          const empty = document.createElement('p');
          empty.className = 'reviews-empty';
          empty.textContent = reviews.length === 0
            ? 'Chưa có đánh giá nào từ khách hàng.'
            : 'Không tìm thấy đánh giá phù hợp với tìm kiếm hoặc bộ lọc.';
          reviewsList.appendChild(empty);
          return;
        }

        filtered.forEach((review) => {
          const card = document.createElement('article');
          card.className = `review-card${review.isNew ? ' just-added' : ''}`;
          if (review.isApproved === false) {
            card.style.opacity = '0.62';
            card.style.borderStyle = 'dashed';
          }

          const top = document.createElement('div');
          top.className = 'review-card-top';
          const customer = document.createElement('div');
          customer.className = 'review-customer';
          const name = document.createElement('strong');
          name.textContent = review.customerName || 'Khách hàng';
          if (review.isNew) {
            const newTag = document.createElement('span');
            newTag.className = 'new-tag';
            newTag.textContent = 'MỚI';
            name.appendChild(newTag);
          }
          const subMeta = document.createElement('span');
          if (review.target === 'product') {
            subMeta.textContent = review.isVerifiedPurchase ? '✓ Đã mua hàng' : 'Đánh giá trực tiếp';
            if (review.isApproved === false) subMeta.textContent += ' · Đang ẩn';
          } else {
            subMeta.textContent = `Đơn #${review.orderCode || ''}`;
            if (review.isApproved === false) subMeta.textContent += ' · Đang ẩn';
          }
          customer.append(name, subMeta);

          const target = document.createElement('span');
          target.className = 'review-target';
          if (review.target === 'product') {
            const link = document.createElement('a');
            link.href = `../food-detail.php?id=${review.productId}`;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.style.color = '#ea580c';
            link.style.fontWeight = '700';
            link.style.textDecoration = 'none';
            link.style.display = 'inline-flex';
            link.style.alignItems = 'center';
            link.style.gap = '5px';
            link.innerHTML = `${ffIcon('utensils', 14)}<span>${escapeHtml(review.productName)}</span>`;
            target.appendChild(link);
          } else {
            target.style.display = 'inline-flex';
            target.style.alignItems = 'center';
            target.style.gap = '5px';
            target.innerHTML = review.target === 'driver'
              ? `${ffIcon('truck', 14)}<span>Tài xế</span>`
              : `${ffIcon('store', 14)}<span>Quán · ${escapeHtml(review.restaurantName || '')}</span>`;
          }
          top.append(customer, target);

          const stars = document.createElement('div');
          stars.className = 'review-stars';
          stars.setAttribute('aria-label', `${review.rating} trên 5 sao`);
          stars.textContent = `${'★'.repeat(Math.max(0, Math.min(5, Number(review.rating) || 0)))}${'☆'.repeat(5 - Math.max(0, Math.min(5, Number(review.rating) || 0)))}`;

          const comment = document.createElement('p');
          comment.className = 'review-comment';
          comment.textContent = (review.variantInfo ? `[${review.variantInfo}] ` : '') + (review.comment || 'Khách hàng không để lại nhận xét.');

          card.append(top, stars, comment);

          if (review.replyContent) {
            const replyBox = document.createElement('div');
            replyBox.style.cssText = 'background:#fff7ed;border-left:3px solid #ea580c;padding:8px 12px;border-radius:0 8px 8px 0;margin:8px 0;font-size:13px;color:#431407;';
            const replyStrong = document.createElement('strong');
            replyStrong.style.cssText = 'color:#c2410c;display:inline-flex;align-items:center;gap:5px;vertical-align:middle;margin-right:4px;';
            replyStrong.innerHTML = `${ffIcon('store', 14)}<span>Phản hồi của quán:</span>`;
            replyBox.append(replyStrong, document.createTextNode(review.replyContent));
            card.appendChild(replyBox);
          }

          const meta = document.createElement('div');
          meta.className = 'review-card-meta';
          meta.style.cssText = 'display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;';
          const submittedAt = new Date(review.submittedAt || '');
          const timeText = document.createElement('span');
          timeText.textContent = Number.isNaN(submittedAt.getTime())
            ? ''
            : submittedAt.toLocaleString('vi-VN', { dateStyle: 'medium', timeStyle: 'short' });
          meta.appendChild(timeText);

          if (review.target === 'product' || review.target === 'restaurant') {
            const actions = document.createElement('div');
            actions.style.cssText = 'display:flex;gap:6px;flex-wrap:wrap;';
            const isProductReview = review.target === 'product';
            const reviewAction = (action) => `${action}_${isProductReview ? 'product' : 'order'}_review`;

            const replyBtn = document.createElement('button');
            replyBtn.type = 'button';
            replyBtn.className = 'action-button';
            replyBtn.innerHTML = `${ffIcon('message', 13)}<span>Phản hồi</span>`;
            replyBtn.onclick = async () => {
              const txt = await openReviewReplyDialog(review);
              if (!txt) return;
              const r = await fetch('api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: reviewAction('reply'), review_id: review.rawId, reply_content: txt.trim() })
              });
              const j = await r.json();
              if (j.success) {
                showToast(j.message);
                loadOrderReviews({ forceRender: true });
              } else showToast(j.message || 'Lỗi gửi phản hồi.', true);
            };

            const toggleBtn = document.createElement('button');
            toggleBtn.type = 'button';
            toggleBtn.className = 'action-button';
            toggleBtn.innerHTML = review.isApproved
              ? `${ffIcon('eye-off', 13)}<span>Ẩn</span>`
              : `${ffIcon('eye', 13)}<span>Hiện</span>`;
            toggleBtn.onclick = async () => {
              const r = await fetch('api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: reviewAction('toggle'), review_id: review.rawId })
              });
              const j = await r.json();
              if (j.success) {
                showToast(j.message);
                loadOrderReviews({ forceRender: true });
              } else showToast(j.message || 'Lỗi cập nhật.', true);
            };

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'action-button delete';
            delBtn.innerHTML = `${ffIcon('trash', 13)}<span>Xóa</span>`;
            delBtn.onclick = async () => {
              if (!confirm(isProductReview ? 'Xóa đánh giá món ăn này?' : 'Xóa đánh giá quán này?')) return;
              const r = await fetch('api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: reviewAction('delete'), review_id: review.rawId })
              });
              const j = await r.json();
              if (j.success) {
                showToast(j.message);
                loadOrderReviews({ forceRender: true });
              } else showToast(j.message || 'Lỗi khi xóa.', true);
            };

            actions.append(replyBtn, toggleBtn, delBtn);
            meta.appendChild(actions);
          }

          card.appendChild(meta);
          reviewsList.appendChild(card);
        });
      }

      document.getElementById('reviews-filter')?.addEventListener('change', (event) => {
        reviewFilterValue = event.target.value;
        renderOrderReviews(renderedReviews);
      });

      document.getElementById('reviews-search-input')?.addEventListener('input', (event) => {
        reviewSearchTerm = event.target.value.trim().toLocaleLowerCase('vi');
        renderOrderReviews(renderedReviews);
      });

      function formatYmdToDmy(ymd) {
        if (!ymd || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return '';
        const [y, m, d] = ymd.split('-');
        return `${d}/${m}/${y}`;
      }

      function parseDmyToYmd(dmy) {
        const match = String(dmy || '').trim().match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
        if (!match) return '';
        const day = Number(match[1]);
        const month = Number(match[2]);
        const year = Number(match[3]);
        const dt = new Date(year, month - 1, day);
        if (dt.getFullYear() !== year || dt.getMonth() !== month - 1 || dt.getDate() !== day) return '';
        return `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
      }

      function setReviewDateInputs(fromYmd, toYmd) {
        const fromEl = document.getElementById('reviews-date-from');
        const toEl = document.getElementById('reviews-date-to');
        const fromNative = document.getElementById('reviews-date-from-native');
        const toNative = document.getElementById('reviews-date-to-native');
        if (fromEl) fromEl.value = formatYmdToDmy(fromYmd);
        if (toEl) toEl.value = formatYmdToDmy(toYmd);
        if (fromNative) fromNative.value = fromYmd || '';
        if (toNative) toNative.value = toYmd || '';
      }

      function autoFormatDmyInput(inputEl) {
        const digits = inputEl.value.replace(/\D/g, '').slice(0, 8);
        let formatted = digits;
        if (digits.length > 4) {
          formatted = `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
        } else if (digits.length > 2) {
          formatted = `${digits.slice(0, 2)}/${digits.slice(2)}`;
        }
        inputEl.value = formatted;
      }

      document.getElementById('reviews-time-preset')?.addEventListener('change', (event) => {
        const preset = event.target.value;
        const now = new Date();
        const todayKey = vietnamDateKey(now);

        if (preset === 'all') {
          reviewDateFrom = '';
          reviewDateTo = '';
        } else if (preset === 'today') {
          reviewDateFrom = todayKey;
          reviewDateTo = todayKey;
        } else if (preset === '7d') {
          const d = new Date(now);
          d.setDate(d.getDate() - 6);
          reviewDateFrom = vietnamDateKey(d);
          reviewDateTo = todayKey;
        } else if (preset === '30d') {
          const d = new Date(now);
          d.setDate(d.getDate() - 29);
          reviewDateFrom = vietnamDateKey(d);
          reviewDateTo = todayKey;
        } else if (preset === 'this_month') {
          reviewDateFrom = todayKey.slice(0, 7) + '-01';
          reviewDateTo = todayKey;
        }
        if (preset !== 'custom') {
          setReviewDateInputs(reviewDateFrom, reviewDateTo);
        }
        renderOrderReviews(renderedReviews);
      });

      function handleReviewCustomDateChange() {
        const fromEl = document.getElementById('reviews-date-from');
        const toEl = document.getElementById('reviews-date-to');
        const fromNative = document.getElementById('reviews-date-from-native');
        const toNative = document.getElementById('reviews-date-to-native');
        const presetEl = document.getElementById('reviews-time-preset');

        reviewDateFrom = fromEl ? parseDmyToYmd(fromEl.value) : '';
        reviewDateTo = toEl ? parseDmyToYmd(toEl.value) : '';
        if (fromNative) fromNative.value = reviewDateFrom;
        if (toNative) toNative.value = reviewDateTo;
        if (presetEl) {
          presetEl.value = (reviewDateFrom || reviewDateTo) ? 'custom' : 'all';
        }
        renderOrderReviews(renderedReviews);
      }

      ['reviews-date-from', 'reviews-date-to'].forEach((id) => {
        const el = document.getElementById(id);
        el?.addEventListener('input', () => {
          autoFormatDmyInput(el);
          if (el.value.length === 10 || el.value.length === 0) {
            handleReviewCustomDateChange();
          }
        });
        el?.addEventListener('change', handleReviewCustomDateChange);
      });

      [
        ['reviews-date-from-btn', 'reviews-date-from-native', 'reviews-date-from'],
        ['reviews-date-to-btn', 'reviews-date-to-native', 'reviews-date-to'],
      ].forEach(([btnId, nativeId, textId]) => {
        const btn = document.getElementById(btnId);
        const nativeEl = document.getElementById(nativeId);
        const textEl = document.getElementById(textId);
        btn?.addEventListener('click', () => {
          if (!nativeEl) return;
          if (typeof nativeEl.showPicker === 'function') {
            nativeEl.showPicker();
          } else {
            nativeEl.click();
          }
        });
        nativeEl?.addEventListener('change', () => {
          if (textEl) {
            textEl.value = formatYmdToDmy(nativeEl.value);
          }
          handleReviewCustomDateChange();
        });
      });

      document.getElementById('btn-reset-reviews-filter')?.addEventListener('click', () => {
        reviewFilterValue = 'all';
        reviewSearchTerm = '';
        reviewDateFrom = '';
        reviewDateTo = '';
        const filterEl = document.getElementById('reviews-filter');
        const searchEl = document.getElementById('reviews-search-input');
        const presetEl = document.getElementById('reviews-time-preset');
        if (filterEl) filterEl.value = 'all';
        if (searchEl) searchEl.value = '';
        if (presetEl) presetEl.value = 'all';
        setReviewDateInputs('', '');
        renderOrderReviews(renderedReviews);
      });

      // === BỘ LỌC & TÌM KIẾM CHO BẢNG DANH MỤC, SẢN PHẨM, ĐƠN HÀNG, NGƯỜI DÙNG ===
      function setTableDateInputs(fromYmd, toYmd) {
        const fromEl = document.getElementById('table-date-from');
        const toEl = document.getElementById('table-date-to');
        const fromNative = document.getElementById('table-date-from-native');
        const toNative = document.getElementById('table-date-to-native');
        if (fromEl) fromEl.value = formatYmdToDmy(fromYmd);
        if (toEl) toEl.value = formatYmdToDmy(toYmd);
        if (fromNative) fromNative.value = fromYmd || '';
        if (toNative) toNative.value = toYmd || '';
      }

      document.getElementById('table-search-input')?.addEventListener('input', (event) => {
        searchTerm = event.target.value.trim().toLocaleLowerCase('vi');
        const topSearch = document.getElementById('search-input');
        if (topSearch) topSearch.value = event.target.value;
        currentPage = 1;
        renderTable();
      });

      document.getElementById('table-extra-filter')?.addEventListener('change', (event) => {
        tableExtraFilter = event.target.value;
        currentPage = 1;
        renderTable();
      });

      document.getElementById('table-time-preset')?.addEventListener('change', (event) => {
        const preset = event.target.value;
        const now = new Date();
        const todayKey = vietnamDateKey(now);

        if (preset === 'all') {
          tableDateFrom = '';
          tableDateTo = '';
        } else if (preset === 'today') {
          tableDateFrom = todayKey;
          tableDateTo = todayKey;
        } else if (preset === '7d') {
          const d = new Date(now);
          d.setDate(d.getDate() - 6);
          tableDateFrom = vietnamDateKey(d);
          tableDateTo = todayKey;
        } else if (preset === '30d') {
          const d = new Date(now);
          d.setDate(d.getDate() - 29);
          tableDateFrom = vietnamDateKey(d);
          tableDateTo = todayKey;
        } else if (preset === 'this_month') {
          tableDateFrom = todayKey.slice(0, 7) + '-01';
          tableDateTo = todayKey;
        }
        if (preset !== 'custom') {
          setTableDateInputs(tableDateFrom, tableDateTo);
        }
        currentPage = 1;
        renderTable();
      });

      function handleTableCustomDateChange() {
        const fromEl = document.getElementById('table-date-from');
        const toEl = document.getElementById('table-date-to');
        const fromNative = document.getElementById('table-date-from-native');
        const toNative = document.getElementById('table-date-to-native');
        const presetEl = document.getElementById('table-time-preset');

        tableDateFrom = fromEl ? parseDmyToYmd(fromEl.value) : '';
        tableDateTo = toEl ? parseDmyToYmd(toEl.value) : '';
        if (fromNative) fromNative.value = tableDateFrom;
        if (toNative) toNative.value = tableDateTo;
        if (presetEl) {
          presetEl.value = (tableDateFrom || tableDateTo) ? 'custom' : 'all';
        }
        currentPage = 1;
        renderTable();
      }

      ['table-date-from', 'table-date-to'].forEach((id) => {
        const el = document.getElementById(id);
        el?.addEventListener('input', () => {
          autoFormatDmyInput(el);
          if (el.value.length === 10 || el.value.length === 0) {
            handleTableCustomDateChange();
          }
        });
        el?.addEventListener('change', handleTableCustomDateChange);
      });

      [
        ['table-date-from-btn', 'table-date-from-native', 'table-date-from'],
        ['table-date-to-btn', 'table-date-to-native', 'table-date-to'],
      ].forEach(([btnId, nativeId, textId]) => {
        const btn = document.getElementById(btnId);
        const nativeEl = document.getElementById(nativeId);
        const textEl = document.getElementById(textId);
        btn?.addEventListener('click', () => {
          if (!nativeEl) return;
          if (typeof nativeEl.showPicker === 'function') {
            nativeEl.showPicker();
          } else {
            nativeEl.click();
          }
        });
        nativeEl?.addEventListener('change', () => {
          if (textEl) {
            textEl.value = formatYmdToDmy(nativeEl.value);
          }
          handleTableCustomDateChange();
        });
      });

      document.getElementById('btn-reset-table-filter')?.addEventListener('click', () => {
        searchTerm = '';
        statusFilter = '';
        tableExtraFilter = '';
        tableDateFrom = '';
        tableDateTo = '';
        const topSearch = document.getElementById('search-input');
        const tableSearch = document.getElementById('table-search-input');
        const extraEl = document.getElementById('table-extra-filter');
        const presetEl = document.getElementById('table-time-preset');
        if (topSearch) topSearch.value = '';
        if (tableSearch) tableSearch.value = '';
        if (filterSelect) filterSelect.value = '';
        if (extraEl) extraEl.value = '';
        if (presetEl) presetEl.value = 'all';
        setTableDateInputs('', '');
        currentPage = 1;
        renderTable();
      });

      function toOrderRecord(order) {
        const orderDate = new Date(order.createdAt || '');
        const vietnamDate = Number.isNaN(orderDate.getTime()) ? '' : vietnamDateKey(orderDate);
        const statusText = order.statusText || ({
          pending: 'Chờ xác nhận',
          preparing: 'Đang chuẩn bị',
          delivering: 'Đang giao',
          delivered: 'Đã giao',
          cancelled: 'Đã hủy',
        })[order.status] || order.status;
        return {
          ...order,
          id: String(order.id),
          orderNo: `#${order.id}`,
          customer: order.recipient?.name || 'Khách hàng',
          restaurant: order.restaurantName || 'FASTFOOD Partner',
          total: Number(order.total) || 0,
          paymentMethod: String(order.paymentMethod || '').toLowerCase(),
          paymentStatus: String(order.paymentStatus || 'pending').toLowerCase(),
          paymentLabel: order.paymentStatus === 'completed' ? 'Đã thanh toán'
            : String(order.paymentMethod || '').toLowerCase() === 'momo' ? 'Chờ MoMo'
              : String(order.paymentMethod || '').toLowerCase() === 'banking' ? 'Chờ QR' : 'COD',
          date: vietnamDate || String(order.createdAt || '').slice(0, 10),
          status: statusText || 'Chờ xác nhận',
        };
      }

      function formatVietnamDateTime(value) {
        let raw = String(value || '').trim();
        if (!raw) return '—';
        if (/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/.test(raw)) {
          raw = raw.replace(' ', 'T') + (raw.length === 16 ? ':00+07:00' : '+07:00');
        }
        const date = new Date(raw);
        if (Number.isNaN(date.getTime())) return String(value || '');
        return new Intl.DateTimeFormat('vi-VN', {
          timeZone: 'Asia/Ho_Chi_Minh',
          day: '2-digit',
          month: '2-digit',
          year: 'numeric',
          hour: '2-digit',
          minute: '2-digit',
          second: '2-digit',
          hourCycle: 'h23',
        }).format(date);
      }

      async function refreshOrders() {
        try {
          const res = await fetch('api.php?action=get_all_data');
          const result = await res.json();
          if (result.success && result.data && Array.isArray(result.data.orders)) {
            data.orders = result.data.orders;
            renderAll();
          }
        } catch (error) {
          console.warn('[refreshOrders]', error);
        }
      }

      function saveRealtimeSnapshot() {
        try {
          localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
        } catch (error) {
          showToast('Không thể lưu bản sao dữ liệu realtime trên trình duyệt.', true);
        }
      }

      // ===== ADMIN NOTIFICATIONS & REAL-TIME ALERTS =====
      let adminNotifications = [];
      let unreadNotifCount = 0;
      let unreadOrdersBadgeCount = 0;
      const notifBellBtn = document.getElementById('notif-bell-btn');
      const notifDropdown = document.getElementById('notif-dropdown');
      const notifBellBadge = document.getElementById('notif-bell-badge');
      const notifUnreadTag = document.getElementById('notif-unread-tag');
      const notifList = document.getElementById('notif-list');
      const notifMarkAllBtn = document.getElementById('notif-mark-all-btn');
      const ordersNavBadge = document.getElementById('orders-nav-badge');

      function updateOrdersNavBadge() {
        if (!ordersNavBadge) return;
        if (unreadOrdersBadgeCount > 0) {
          ordersNavBadge.textContent = unreadOrdersBadgeCount > 9 ? '9+' : String(unreadOrdersBadgeCount);
          ordersNavBadge.hidden = false;
        } else {
          ordersNavBadge.hidden = true;
          ordersNavBadge.textContent = '0';
        }
      }

      function updateNotifBellBadge() {
        unreadNotifCount = adminNotifications.filter((n) => !n.isRead).length;
        if (notifBellBadge) {
          if (unreadNotifCount > 0) {
            notifBellBadge.textContent = unreadNotifCount > 99 ? '99+' : String(unreadNotifCount);
            notifBellBadge.hidden = false;
          } else {
            notifBellBadge.hidden = true;
            notifBellBadge.textContent = '0';
          }
        }
        if (notifUnreadTag) {
          notifUnreadTag.textContent = `${unreadNotifCount} chưa đọc`;
        }
      }

      function playNewOrderSound() {
        try {
          const AudioContextClass = window.AudioContext || window.webkitAudioContext;
          if (!AudioContextClass) return;
          const ctx = new AudioContextClass();
          const now = ctx.currentTime;

          // Sound chord: Ding-dong chime (A5 880Hz -> C#6 1108Hz)
          const osc1 = ctx.createOscillator();
          const gain1 = ctx.createGain();
          osc1.type = 'sine';
          osc1.frequency.setValueAtTime(880, now);
          osc1.frequency.exponentialRampToValueAtTime(1108, now + 0.12);
          gain1.gain.setValueAtTime(0.35, now);
          gain1.gain.exponentialRampToValueAtTime(0.001, now + 0.6);
          osc1.connect(gain1);
          gain1.connect(ctx.destination);
          osc1.start(now);
          osc1.stop(now + 0.6);

          const osc2 = ctx.createOscillator();
          const gain2 = ctx.createGain();
          osc2.type = 'triangle';
          osc2.frequency.setValueAtTime(1320, now + 0.14);
          gain2.gain.setValueAtTime(0.25, now + 0.14);
          gain2.gain.exponentialRampToValueAtTime(0.001, now + 0.75);
          osc2.connect(gain2);
          gain2.connect(ctx.destination);
          osc2.start(now + 0.14);
          osc2.stop(now + 0.75);
        } catch (err) {
          console.warn('[Audio] Could not synthesize chime:', err.message);
        }
      }

      const ADMIN_SECTION_STORAGE_KEY = 'fastfood_admin_active_section';
      function persistAdminSection(sectionName) {
        if (!sectionName) return;
        try { sessionStorage.setItem(ADMIN_SECTION_STORAGE_KEY, sectionName); } catch {}
        const nextHash = '#' + sectionName;
        if (window.location.hash !== nextHash) {
          try { history.replaceState(null, '', window.location.pathname + window.location.search + nextHash); } catch {}
        }
      }

      function navigateToOrders(orderCode = '') {
        const button = document.querySelector('.nav-item[data-section="orders"]');
        if (!button) return;
        activeSection = 'orders';
        persistAdminSection(activeSection);
        currentPage = 1;
        searchTerm = orderCode ? String(orderCode).replace(/^#/, '').trim().toLocaleLowerCase('vi') : '';
        statusFilter = '';
        const searchInput = document.getElementById('search-input');
        if (searchInput) searchInput.value = orderCode ? String(orderCode).replace(/^#/, '').trim() : '';
        document.querySelectorAll('.nav-item').forEach((item) => {
          item.classList.toggle('active', item === button);
          if (item === button) item.setAttribute('aria-current', 'page');
          else item.removeAttribute('aria-current');
        });
        unreadOrdersBadgeCount = 0;
        updateOrdersNavBadge();
        renderSection();
        closeMobileMenu();
        const main = document.querySelector('.main');
        if (main) main.scrollTo({ top: 0, behavior: 'smooth' });
      }

      function showOrderToast(order) {
        const container = document.getElementById('toast-container');
        if (!container) return;
        const card = document.createElement('div');
        card.className = 'order-toast-card';
        const cleanId = String(order.id || order.orderCode || '').replace(/^#/, '');
        const customerName = order.recipient?.name || order.customer || order.customerName || 'Khách hàng';
        const totalAmount = Number(order.total) || 0;
        const totalStr = money(totalAmount);
        const itemsList = Array.isArray(order.items)
          ? order.items.map((it) => `${it.qty || 1}x ${it.name}`).slice(0, 2).join(', ') + (order.items.length > 2 ? '...' : '')
          : (order.itemsSummary || '');

        card.innerHTML = `
          <div class="order-toast-icon" aria-hidden="true">${ffIcon('bag', 18)}</div>
          <div class="order-toast-body">
            <div class="order-toast-header">
              <span class="order-toast-title">Đơn hàng mới #${escapeHtml(cleanId)}</span>
              <span class="order-toast-badge">Mới</span>
            </div>
            <div class="order-toast-detail">
              <strong>${escapeHtml(customerName)}</strong> vừa đặt món.<br>
              Tổng tiền: <span class="order-toast-total">${escapeHtml(totalStr)}</span>
              ${itemsList ? `<div style="font-size: 11px; color: #64748b; margin-top: 3px;">${escapeHtml(itemsList)}</div>` : ''}
            </div>
            <button class="order-toast-action" type="button" data-order-code="${escapeHtml(cleanId)}">
              Xem đơn hàng
              <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
            </button>
          </div>
          <button class="order-toast-close" type="button" aria-label="Đóng">&times;</button>
        `;

        card.querySelector('.order-toast-action').addEventListener('click', () => {
          navigateToOrders(cleanId);
          card.remove();
        });

        card.querySelector('.order-toast-close').addEventListener('click', () => {
          card.remove();
        });

        container.prepend(card);
        window.setTimeout(() => {
          if (card.parentElement) card.remove();
        }, 12000);
      }

      function formatNotifTime(dateString) {
        if (!dateString) return 'Vừa xong';
        const date = new Date(dateString);
        if (Number.isNaN(date.getTime())) return String(dateString);
        const now = new Date();
        const diffMs = now - date;
        const diffMinutes = Math.floor(diffMs / 60000);
        if (diffMinutes < 1) return 'Vừa xong';
        if (diffMinutes < 60) return `${diffMinutes} phút trước`;
        const diffHours = Math.floor(diffMinutes / 60);
        if (diffHours < 24) return `${diffHours} giờ trước`;
        return new Intl.DateTimeFormat('vi-VN', {
          day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
        }).format(date);
      }

      function renderAdminNotifications() {
        if (!notifList) return;
        if (adminNotifications.length === 0) {
          notifList.innerHTML = '<div class="notif-empty">Chưa có thông báo nào</div>';
          return;
        }

        notifList.innerHTML = adminNotifications.map((notif) => {
          const isUnread = !notif.isRead;
          const isOrder = notif.type === 'order';
          const icon = isOrder ? ffIcon('bag', 16) : notif.type === 'review' ? ffIcon('star', 16) : ffIcon('bell', 16);
          const iconClass = isOrder ? 'order' : notif.type === 'review' ? 'review' : '';
          const timeFormatted = formatNotifTime(notif.createdAt);
          const orderCode = notif.orderCode || notif.metadata?.orderCode || '';

          return `
            <div class="notif-item${isUnread ? ' unread' : ''}" data-notif-id="${notif.id}" data-order-code="${escapeHtml(orderCode)}" role="article" tabindex="0">
              <div class="notif-icon ${iconClass}" aria-hidden="true">${icon}</div>
              <div class="notif-item-body">
                <div class="notif-item-top">
                  <span class="notif-item-title">${escapeHtml(notif.title || 'Thông báo mới')}</span>
                  <span class="notif-item-time">${escapeHtml(timeFormatted)}</span>
                </div>
                <p class="notif-item-text">${escapeHtml(notif.content || '')}</p>
              </div>
            </div>
          `;
        }).join('');

        notifList.querySelectorAll('.notif-item').forEach((itemEl) => {
          itemEl.addEventListener('click', async () => {
            const notifId = itemEl.dataset.notifId;
            const orderCode = itemEl.dataset.orderCode;
            if (notifId) await markNotificationRead(notifId);
            if (orderCode) {
              closeNotifDropdown();
              navigateToOrders(orderCode);
            }
          });
        });
      }

      async function loadAdminNotifications() {
        let clearedAt = Number(localStorage.getItem('fastfood_admin_notif_cleared_at') || 0);
        if (!clearedAt) {
          clearedAt = Date.now();
          try { localStorage.setItem('fastfood_admin_notif_cleared_at', String(clearedAt)); } catch {}
        }
        let readIds = [];
        try { readIds = JSON.parse(localStorage.getItem('fastfood_admin_read_notifs') || '[]'); } catch {}
        const readSet = new Set(Array.isArray(readIds) ? readIds.map(String) : []);

        const pendingOrders = (data.orders || []).filter(o => o.status === 'Chờ xác nhận' || o.status === 'pending');
        adminNotifications = pendingOrders.slice(0, 10).map((o) => {
          const id = `order_${String(o.id).replace(/^#/, '')}`;
          const createdMs = new Date(o.createdAt || o.date || 0).getTime();
          const isOld = Number.isNaN(createdMs) || createdMs <= clearedAt;
          return {
            id,
            title: 'Đơn hàng mới',
            content: `Đơn ${o.orderNo || ('#' + o.id)} từ ${o.customer || 'Khách hàng'} đang chờ xác nhận`,
            orderCode: String(o.id).replace(/^#/, ''),
            type: 'order',
            isRead: isOld || readSet.has(id),
            createdAt: o.createdAt || o.date || new Date().toISOString()
          };
        });
        updateNotifBellBadge();
        renderAdminNotifications();
      }

      async function markNotificationRead(notifId) {
        const item = adminNotifications.find((n) => String(n.id) === String(notifId));
        if (item && !item.isRead) {
          item.isRead = true;
          try {
            const readIds = JSON.parse(localStorage.getItem('fastfood_admin_read_notifs') || '[]');
            const next = Array.isArray(readIds) ? readIds : [];
            if (!next.includes(String(notifId))) next.push(String(notifId));
            localStorage.setItem('fastfood_admin_read_notifs', JSON.stringify(next.slice(-100)));
          } catch {}
          updateNotifBellBadge();
          renderAdminNotifications();
        }
      }

      async function markAllAdminNotificationsRead() {
        adminNotifications.forEach((n) => { n.isRead = true; });
        try { localStorage.setItem('fastfood_admin_notif_cleared_at', String(Date.now())); } catch {}
        updateNotifBellBadge();
        renderAdminNotifications();
        showToast('Đã đánh dấu tất cả thông báo là đã đọc.');
      }

      function toggleNotifDropdown() {
        if (!notifDropdown) return;
        const isHidden = notifDropdown.hidden;
        if (isHidden) {
          notifDropdown.hidden = false;
          notifBellBtn?.setAttribute('aria-expanded', 'true');
        } else {
          closeNotifDropdown();
        }
      }

      function closeNotifDropdown() {
        if (!notifDropdown) return;
        notifDropdown.hidden = true;
        notifBellBtn?.setAttribute('aria-expanded', 'false');
      }

      function handleIncomingNotification(notif) {
        if (!notif) return;
        const existingIdx = adminNotifications.findIndex((n) => n.id && notif.id && n.id === notif.id);
        if (existingIdx >= 0) {
          adminNotifications[existingIdx] = { ...adminNotifications[existingIdx], ...notif };
        } else {
          adminNotifications.unshift({
            id: notif.id || Date.now(),
            title: notif.title || 'Thông báo mới',
            content: notif.content || '',
            type: notif.type || 'order',
            orderCode: notif.orderCode || '',
            isRead: false,
            createdAt: notif.createdAt || new Date().toISOString(),
          });
        }
        updateNotifBellBadge();
        renderAdminNotifications();
      }

      function handleNewOrder(order) {
        if (!order?.id) return;
        const orderId = String(order.id).replace(/^#/, '');
        const exists = data.orders.some((item) => String(item.id).replace(/^#/, '') === orderId);
        if (!exists) {
          data.orders.unshift(toOrderRecord(order));
          saveRealtimeSnapshot();
          renderAll();
        }

        // 1. Play chime sound
        playNewOrderSound();

        // 2. Increment sidebar unread badge
        unreadOrdersBadgeCount++;
        updateOrdersNavBadge();

        // 3. Show rich notification toast card
        showOrderToast(order);

        // 4. Register notification if not present
        handleIncomingNotification({
          id: `order_${orderId}_${Date.now()}`,
          title: 'Đơn hàng mới',
          content: `Khách hàng ${order.recipient?.name || order.customer || 'Khách'} vừa đặt đơn #${orderId} (${money(order.total || 0)}).`,
          type: 'order',
          orderCode: orderId,
          createdAt: order.createdAt || new Date().toISOString(),
        });
      }

      function handleNewUser(user) {
        if (!user || !user.id) return;
        const uid = String(user.id);
        const exists = data.users.some((u) => String(u.id) === uid);
        if (!exists) {
          data.users.push({
            id: uid,
            name: user.name || user.full_name || 'Khách hàng',
            email: user.email || '',
            phone: user.phone || 'Chưa cập nhật',
            role: user.role || 'Khách hàng',
            roleId: Number(user.roleId || 2),
            status: user.status || 'Đang hoạt động'
          });
          saveRealtimeSnapshot();
          renderAll();
          if (typeof membershipLoaded !== 'undefined' && membershipLoaded && typeof loadMembershipMembers === 'function') {
            loadMembershipMembers();
          }
          showToast(`Khách hàng mới đăng ký: ${user.name || user.email}`);
          handleIncomingNotification({
            id: `user_${uid}_${Date.now()}`,
            title: 'Khách hàng mới đăng ký',
            content: `${user.name || 'Khách hàng'} (${user.email || ''}) vừa tạo tài khoản mới.`,
            type: 'user',
            createdAt: new Date().toISOString()
          });
        }
      }

      function handleOrderUpdate(update) {
        const code = String(update?.orderCode || update?.id || '').replace(/^#/, '');
        if (!code) return;
        const rawMap = {
          pending: 'Chờ xác nhận',
          awaiting_payment: 'Chờ thanh toán',
          preparing: 'Đang chuẩn bị',
          delivering: 'Đang giao',
          delivered: 'Đã giao',
          completed: 'Đã giao',
          cancelled: 'Đã hủy'
        };
        const raw = String(update.status || update.order_status || '').toLowerCase();
        const displayStatus = update.displayStatus || rawMap[raw] || update.status || '';
        const hasShipperUpdate = Object.prototype.hasOwnProperty.call(update, 'shipperId')
          || Object.prototype.hasOwnProperty.call(update, 'shipperName')
          || Object.prototype.hasOwnProperty.call(update, 'shipperPhone');
        const hasEarningsUpdate = Object.prototype.hasOwnProperty.call(update, 'deliveryDistanceKm')
          || Object.prototype.hasOwnProperty.call(update, 'shipperRatePerKm')
          || Object.prototype.hasOwnProperty.call(update, 'shipperEarning');
        const recipientUpdates = update.recipient && typeof update.recipient === 'object' ? update.recipient : {};
        const hasRecipientUpdate = ['customerName', 'customer', 'phone', 'address', 'deliveryAddress', 'notes']
          .some((key) => Object.prototype.hasOwnProperty.call(update, key))
          || Object.keys(recipientUpdates).length > 0;
        if (!displayStatus && !hasShipperUpdate && !hasEarningsUpdate && !hasRecipientUpdate) return;

        const record = data.orders.find((item) => String(item.id).replace(/^#/, '') === code);
        if (!record) {
          refreshOrders();
          refreshLifetimeOrderStats();
          return;
        }
        const nextShipperId = update.shipperId ? Number(update.shipperId) : null;
        const shipperChanged = hasShipperUpdate
          && (Number(record.shipperId || 0) !== Number(nextShipperId || 0)
            || (update.shipperName !== undefined && record.shipperName !== update.shipperName)
            || (update.shipperPhone !== undefined && record.shipperPhone !== update.shipperPhone));
        const earningsChanged = hasEarningsUpdate
          && ((update.deliveryDistanceKm !== undefined && Number(record.deliveryDistanceKm || 0) !== Number(update.deliveryDistanceKm || 0))
            || (update.shipperRatePerKm !== undefined && Number(record.shipperRatePerKm || 0) !== Number(update.shipperRatePerKm || 0))
            || (update.shipperEarning !== undefined && Number(record.shipperEarning || 0) !== Number(update.shipperEarning || 0)));
        const nextCustomer = update.customerName ?? update.customer ?? recipientUpdates.name;
        const nextPhone = update.phone ?? recipientUpdates.phone;
        const nextAddress = update.address ?? update.deliveryAddress ?? recipientUpdates.address;
        const recipientChanged = hasRecipientUpdate
          && ((nextCustomer !== undefined && record.customer !== nextCustomer)
            || (nextPhone !== undefined && record.phone !== nextPhone)
            || (nextAddress !== undefined && record.address !== nextAddress)
            || (update.notes !== undefined && record.notes !== update.notes));
        if ((!displayStatus || record.status === displayStatus)
          && (!update.paymentStatus || record.paymentStatus === update.paymentStatus)
          && !shipperChanged && !earningsChanged && !recipientChanged) return;
        if (displayStatus) {
          record.status = displayStatus;
          record.statusText = displayStatus;
        }
        if (hasShipperUpdate) {
          record.shipperId = nextShipperId;
          record.shipperName = update.shipperName || '';
          record.shipperPhone = update.shipperPhone || '';
        }
        if (hasEarningsUpdate) {
          if (update.deliveryDistanceKm !== undefined) record.deliveryDistanceKm = update.deliveryDistanceKm === null ? null : Number(update.deliveryDistanceKm);
          if (update.shipperRatePerKm !== undefined) record.shipperRatePerKm = update.shipperRatePerKm === null ? null : Number(update.shipperRatePerKm);
          if (update.shipperEarning !== undefined) record.shipperEarning = update.shipperEarning === null ? null : Number(update.shipperEarning);
        }
        if (hasRecipientUpdate) {
          if (nextCustomer !== undefined) record.customer = String(nextCustomer);
          if (nextPhone !== undefined) record.phone = String(nextPhone);
          if (nextAddress !== undefined) record.address = String(nextAddress);
          if (update.notes !== undefined) record.notes = String(update.notes);
          record.recipient = {
            ...(record.recipient && typeof record.recipient === 'object' ? record.recipient : {}),
            name: record.customer,
            phone: record.phone,
            address: record.address
          };
        }
        if (update.paymentStatus === 'completed') {
          record.paymentStatus = 'completed';
          record.paymentLabel = 'Đã thanh toán';
        }
        saveRealtimeSnapshot();
        renderAll();
        if (displayStatus === 'Đã giao' || displayStatus === 'Đã hủy') {
          refreshLifetimeOrderStats();
        }
        showToast(earningsChanged
          ? `Thu nhập đơn #${code} đã được cập nhật.`
          : shipperChanged
          ? `Đơn #${code} đã cập nhật phân công tài xế.`
          : `Đơn #${code} đã cập nhật: ${displayStatus}.`);
      }

      function handlePaymentUpdate(update) {
        if (!update?.orderCode) return;
        const record = data.orders.find((item) => String(item.id).replace(/^#/, '') === String(update.orderCode));
        if (!record) {
          refreshOrders();
          return;
        }
        record.paymentStatus = update.paymentStatus;
        record.paymentLabel = update.paymentStatus === 'completed'
          ? 'Đã thanh toán'
          : record.paymentMethod === 'momo' ? 'Chờ MoMo' : 'Chờ QR';
        saveRealtimeSnapshot();
        renderAll();
        showToast(update.paymentStatus === 'completed'
          ? `Đơn ${update.orderCode} đã thanh toán thành công.`
          : `Thanh toán đơn ${update.orderCode} chưa thành công.`,
          update.paymentStatus !== 'completed');
      }

      async function persist(collection, actionType = 'save', targetRecord = null) {
        try {
          localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
          const currentRecord = targetRecord || (editingId ? data[collection].find(item => item.id === editingId) : data[collection][0]);

          if (collection === 'products') {
            if (actionType === 'delete') {
              const numId = parseInt(targetRecord?.id) || 0;
              if (numId > 0) {
                await fetch('api.php', {
                  method: 'POST',
                  headers: { 'Content-Type': 'application/json' },
                  body: JSON.stringify({ action: 'delete_product', id: numId })
                });
              }
            } else if (currentRecord) {
              const numId = parseInt(currentRecord.id) || 0;
              const saveResp = await fetch('api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                  action: 'save_product',
                  id: numId,
                  name: currentRecord.name,
                  description: currentRecord.description || '',
                  price: currentRecord.price,
                  discountPrice: Number(currentRecord.discountPrice) || 0,
                  categoryId: currentRecord.categoryId || 1,
                  restaurantId: currentRecord.restaurantId || 1,
                  image: currentRecord.image,
                  gallery: Array.isArray(currentRecord.gallery) ? currentRecord.gallery : (currentRecord.image ? [currentRecord.image] : []),
                  isAvailable: currentRecord.status === 'Đang bán' ? 1 : 0,
                  options: currentRecord.options || { sizes: currentRecord.sizes || [], toppings: currentRecord.toppings || [], attributes: currentRecord.attributes || [] }
                })
              });
              const saveJson = await saveResp.json();
              if (!saveResp.ok || !saveJson.success) {
                throw new Error(saveJson?.message || 'Không thể lưu món ăn vào cơ sở dữ liệu.');
              }
              if (saveJson?.data?.id) {
                currentRecord.id = String(saveJson.data.id);
              }
            }
          } else if (collection === 'categories') {
            if (actionType === 'delete') {
              const numId = parseInt(targetRecord?.id) || 0;
              if (numId > 0) {
                await fetch('api.php', {
                  method: 'POST',
                  headers: { 'Content-Type': 'application/json' },
                  body: JSON.stringify({ action: 'delete_category', id: numId })
                });
              }
            } else if (currentRecord) {
              const numId = parseInt(currentRecord.id) || 0;
              await fetch('api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                  action: 'save_category',
                  id: numId,
                  name: currentRecord.name,
                  icon: currentRecord.icon || '🍔'
                })
              });
            }
          } else if (collection === 'orders') {
            if (currentRecord) {
              const cleanCode = String(currentRecord.orderNo || currentRecord.id).replace(/^#/, '').trim();
              const statusMapReverse = {
                'Chờ xác nhận': 'pending',
                'Chờ thanh toán': 'awaiting_payment',
                'Đã xác nhận': 'confirmed',
                'Đang chuẩn bị': 'preparing',
                'Đang giao': 'delivering',
                'Đã giao': 'delivered',
                'Đã hủy': 'cancelled'
              };
              const rawStatus = statusMapReverse[currentRecord.status] || currentRecord.status;
              const statusResponse = await fetch('api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                  action: 'update_order_status',
                  orderCode: cleanCode,
                  status: rawStatus
                })
              });
              const statusResult = await statusResponse.json();
              if (!statusResponse.ok || !statusResult.success) {
                throw new Error(statusResult.message || 'Không thể cập nhật trạng thái đơn hàng.');
              }
              if (statusResult.data?.delivery_distance_km !== undefined) {
                currentRecord.deliveryDistanceKm = statusResult.data.delivery_distance_km;
                currentRecord.shipperRatePerKm = statusResult.data.shipper_rate_per_km;
                currentRecord.shipperEarning = statusResult.data.shipper_earning;
              }
              refreshLifetimeOrderStats();

              // Bắn broadcast trực tiếp tới các tab khách hàng ngay lập tức
              try {
                const channel = new BroadcastChannel('fastfood_realtime');
                channel.postMessage({
                  type: 'order:updated',
                  data: {
                    id: cleanCode,
                    orderCode: cleanCode,
                    orderNo: '#' + cleanCode,
                    status: rawStatus,
                    order_status: rawStatus
                  }
                });
                channel.postMessage({ type: 'content:updated', collection: 'orders' });
              } catch(e) {}
            }
          } else if (collection === 'users') {
            if (currentRecord) {
              const numId = parseInt(currentRecord.id) || 0;
              const roleMapReverse = {
                'Quản trị viên': 1,
                'Khách hàng': 2,
                'Chủ nhà hàng': 3,
                'Tài xế': 4,
                'Nhân viên hỗ trợ': 5
              };
              const roleId = roleMapReverse[currentRecord.role] || currentRecord.roleId || 2;
              const statusVal = {
                'Đang hoạt động': 'active',
                'Không hoạt động': 'inactive',
                'Đã khóa': 'banned'
              }[currentRecord.status] || 'inactive';
              const response = await fetch('api.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                  action: 'save_user',
                  id: numId,
                  name: currentRecord.name,
                  email: currentRecord.email,
                  phone: currentRecord.phone === 'Chưa cập nhật' ? '' : (currentRecord.phone || ''),
                  roleId: roleId,
                  status: statusVal
                })
              });
              const result = await response.json();
              if (!response.ok || !result.success) {
                throw new Error(result.message || 'Không thể cập nhật thông tin người dùng.');
              }
            }
          }

          try {
            const channel = new BroadcastChannel('fastfood_realtime');
            channel.postMessage({ type: 'content:updated', collection });
          } catch(e) {}

          return true;
        } catch (error) {
          console.warn('[Persist] Error:', error);
          if (collection === 'orders' || collection === 'users' || collection === 'products') {
            const fallbackMessage = collection === 'users'
              ? 'Không thể cập nhật thông tin người dùng.'
              : collection === 'products'
                ? 'Không thể lưu món ăn vào cơ sở dữ liệu.'
                : 'Không thể cập nhật trạng thái đơn hàng.';
            showToast(error.message || fallbackMessage, true);
            return false;
          }
          return true;
        }
      }

      function money(amount) {
        return `${new Intl.NumberFormat('vi-VN').format(Number(amount) || 0)} đ`;
      }

      function statusClass(status) {
        const value = String(status || '').toLocaleLowerCase('vi');
        if (value.includes('đang giao')) return 'status-shipping';
        if (value.includes('chuẩn bị') || value.includes('chờ xác nhận')) return 'status-processing';
        if (value.includes('đã giao')) return 'status-delivered';
        if (value.includes('hủy') || value.includes('không hoạt động') || value.includes('đã khóa') || value.includes('tạm hết') || value.includes('đã ẩn')) return 'status-inactive';
        return 'status-active';
      }

      function orderStatusTone(status) {
        const value = String(status || '').toLocaleLowerCase('vi');
        if (value.includes('hủy') || value === 'cancelled') return 'is-cancelled';
        if (value.includes('đang giao') || value === 'delivering') return 'is-delivering';
        if (value.includes('đã giao') || value.includes('hoàn thành') || value === 'completed' || value === 'delivered') return 'is-completed';
        if (value.includes('chuẩn bị') || value === 'preparing') return 'is-preparing';
        return 'is-pending';
      }

      function orderStatusLabel(status) {
        return status === 'Đã giao' ? 'Hoàn thành' : status;
      }

      function isCompletedOrderStatus(status) {
        const value = String(status || '').toLocaleLowerCase('vi');
        return ['completed', 'delivered', 'đã giao', 'hoàn thành'].includes(value);
      }

      function isCancelledOrderStatus(status) {
        const value = String(status || '').toLocaleLowerCase('vi');
        return value === 'cancelled' || value.includes('hủy');
      }

      function isTerminalOrderStatus(status) {
        return isCompletedOrderStatus(status) || isCancelledOrderStatus(status);
      }

      function orderStatusRank(status) {
        const value = String(status || '').toLocaleLowerCase('vi');
        if (value.includes('hủy') || value === 'cancelled') return 99;
        if (value.includes('đã giao') || value.includes('hoàn thành') || value === 'completed' || value === 'delivered') return 4;
        if (value.includes('đang giao') || value === 'delivering') return 3;
        if (value.includes('chuẩn bị') || value === 'preparing') return 2;
        return 1;
      }

      function updateOrderStatusPicker(picker, status) {
        if (!picker) return;
        const trigger = picker.querySelector('[data-status-menu-toggle]');
        const label = trigger?.querySelector('.order-status-trigger-label');
        if (label) label.textContent = orderStatusLabel(status);
        if (trigger) trigger.className = `order-status-trigger ${orderStatusTone(status)}`;
        const curRank = orderStatusRank(status);
        const menuScope = picker._portalMenu || picker;
        menuScope.querySelectorAll('[data-status-choice]').forEach((option) => {
          const optVal = option.dataset.statusValue;
          const selected = optVal === status;
          const isBackward = orderStatusRank(optVal) < curRank;
          option.disabled = isBackward;
          option.classList.toggle('is-disabled', isBackward);
          option.setAttribute('aria-disabled', String(isBackward));
          option.setAttribute('aria-selected', String(selected));
          const check = option.querySelector('.order-status-option-check');
          if (check) {
            check.innerHTML = selected
              ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>'
              : '';
          }
        });
      }

      function isCancelledOrder(order) {
        const status = String(order.status || order.statusText || '').toLocaleLowerCase('vi');
        return status === 'cancelled' || status.includes('hủy');
      }

      function orderDateKey(order) {
        const value = String(order.createdAt || order.date || '');
        if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return value;
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return '';
        return vietnamDateKey(date);
      }

      function vietnamDateKey(date) {
        const parts = new Intl.DateTimeFormat('en-CA', {
          timeZone: 'Asia/Ho_Chi_Minh',
          year: 'numeric',
          month: '2-digit',
          day: '2-digit',
        }).formatToParts(date).reduce((result, part) => {
          if (part.type !== 'literal') result[part.type] = part.value;
          return result;
        }, {});
        return `${parts.year}-${parts.month}-${parts.day}`;
      }

      let revenueTimeRange = 7;

      function getVietnamHour(order) {
        const val = String(order.createdAt || order.date || '');
        const date = new Date(val);
        if (Number.isNaN(date.getTime())) return 12;
        const parts = new Intl.DateTimeFormat('en-US', {
          timeZone: 'Asia/Ho_Chi_Minh',
          hour: 'numeric',
          hour12: false,
        }).formatToParts(date);
        const hourPart = parts.find((p) => p.type === 'hour');
        return hourPart ? parseInt(hourPart.value, 10) : date.getHours();
      }

      function getLastSevenDays() {
        const [year, month, day] = vietnamDateKey(new Date()).split('-').map(Number);
        const today = new Date(Date.UTC(year, month - 1, day));
        return Array.from({ length: 7 }, (_, index) => {
          const date = new Date(today.getTime() - (6 - index) * 24 * 60 * 60 * 1000);
          return {
            date,
            key: date.toISOString().slice(0, 10),
            label: new Intl.DateTimeFormat('vi-VN', {
              timeZone: 'UTC',
              day: '2-digit',
              month: '2-digit',
            }).format(date),
          };
        });
      }

      function getRevenueSlots(range) {
        if (range === 1) {
          const slotLabels = ['00:00', '03:00', '06:00', '09:00', '12:00', '15:00', '18:00', '21:00'];
          return slotLabels.map((label, index) => {
            const nextHour = (index + 1) * 3;
            const tooltipLabel = `${label} - ${String(nextHour).padStart(2, '0')}:00`;
            return {
              key: `slot-${index}`,
              slotIndex: index,
              label,
              tooltipLabel,
              showLabel: true,
              revenue: 0,
              orders: 0,
            };
          });
        }

        const [year, month, day] = vietnamDateKey(new Date()).split('-').map(Number);
        const today = new Date(Date.UTC(year, month - 1, day));
        const count = range === 30 ? 30 : 7;
        return Array.from({ length: count }, (_, index) => {
          const date = new Date(today.getTime() - (count - 1 - index) * 24 * 60 * 60 * 1000);
          const key = date.toISOString().slice(0, 10);
          const label = new Intl.DateTimeFormat('vi-VN', {
            timeZone: 'UTC',
            day: '2-digit',
            month: '2-digit',
          }).format(date);
          return {
            key,
            label,
            tooltipLabel: label,
            showLabel: count === 7 ? true : ((index % 5 === 0) || (index === count - 1)),
            revenue: 0,
            orders: 0,
          };
        });
      }

      function compactMoney(amount) {
        return `${new Intl.NumberFormat('vi-VN', { notation: 'compact', maximumFractionDigits: 1 }).format(Number(amount) || 0)} đ`;
      }

      function renderSalesCharts() {
        const slots = getRevenueSlots(revenueTimeRange);
        const salesOrders = data.orders.filter((order) => !isCancelledOrder(order));
        let matchingOrders = [];

        if (revenueTimeRange === 1) {
          const todayKey = vietnamDateKey(new Date());
          matchingOrders = salesOrders.filter((order) => orderDateKey(order) === todayKey);
          matchingOrders.forEach((order) => {
            const hour = getVietnamHour(order);
            const slotIndex = Math.min(7, Math.max(0, Math.floor(hour / 3)));
            if (slots[slotIndex]) {
              slots[slotIndex].orders += 1;
              slots[slotIndex].revenue += Math.max(0, Number(order.total) || 0);
            }
          });
        } else {
          const slotByKey = new Map(slots.map((s) => [s.key, s]));
          matchingOrders = salesOrders.filter((order) => slotByKey.has(orderDateKey(order)));
          matchingOrders.forEach((order) => {
            const slot = slotByKey.get(orderDateKey(order));
            if (slot) {
              slot.orders += 1;
              slot.revenue += Math.max(0, Number(order.total) || 0);
            }
          });
        }

        const rangeConfigs = {
          1: {
            title: 'Doanh thu hôm nay (1 ngày)',
            caption: 'Tổng giá trị đơn hàng chưa bị hủy theo từng khung giờ hôm nay',
            emptyRevenue: 'Chưa có đơn hàng nào trong ngày hôm nay.',
            donutCaption: 'Phân bổ theo sản phẩm trong ngày hôm nay',
            donutEmpty: 'Chưa có dữ liệu sản phẩm trong hôm nay.',
            donutAria: 'Tỉ trọng doanh thu sản phẩm hôm nay',
          },
          7: {
            title: 'Doanh thu 7 ngày gần nhất',
            caption: 'Tổng giá trị đơn hàng chưa bị hủy theo từng ngày',
            emptyRevenue: 'Chưa có đơn hàng trong 7 ngày gần nhất.',
            donutCaption: 'Phân bổ theo sản phẩm trên các đơn hàng 7 ngày',
            donutEmpty: 'Chưa có dữ liệu sản phẩm trong 7 ngày gần nhất.',
            donutAria: 'Tỉ trọng doanh thu sản phẩm trong 7 ngày',
          },
          30: {
            title: 'Doanh thu 1 tháng (30 ngày gần nhất)',
            caption: 'Tổng giá trị đơn hàng chưa bị hủy trong 30 ngày qua',
            emptyRevenue: 'Chưa có đơn hàng trong 30 ngày gần nhất.',
            donutCaption: 'Phân bổ theo sản phẩm trên các đơn hàng 30 ngày qua',
            donutEmpty: 'Chưa có dữ liệu sản phẩm trong 30 ngày gần nhất.',
            donutAria: 'Tỉ trọng doanh thu sản phẩm trong 30 ngày qua',
          },
        };

        const config = rangeConfigs[revenueTimeRange] || rangeConfigs[7];
        const headingEl = document.getElementById('revenue-chart-heading');
        const captionEl = document.getElementById('revenue-chart-caption');
        const emptyEl = document.getElementById('revenue-empty');
        const donutCaptionEl = document.getElementById('donut-chart-caption');
        const emptyDonut = document.getElementById('donut-empty');

        if (headingEl) headingEl.textContent = config.title;
        if (captionEl) captionEl.textContent = config.caption;
        if (emptyEl) emptyEl.textContent = config.emptyRevenue;
        if (donutCaptionEl) donutCaptionEl.textContent = config.donutCaption;
        if (emptyDonut) emptyDonut.textContent = config.donutEmpty;

        const hasRecentOrders = slots.some((s) => s.orders > 0);
        const chart = document.getElementById('revenue-chart');
        emptyEl.hidden = hasRecentOrders;
        chart.hidden = !hasRecentOrders;

        if (hasRecentOrders) {
          const chartTop = 24;
          const chartBottom = 214;
          const chartLeft = 72;
          const chartRight = 742;
          const maxRevenue = Math.max(100000, Math.ceil(Math.max(...slots.map((s) => s.revenue)) / 50000) * 50000);
          const points = slots.map((day, index) => ({
            ...day,
            x: chartLeft + index * (chartRight - chartLeft) / (slots.length - 1),
            y: chartBottom - day.revenue / maxRevenue * (chartBottom - chartTop),
          }));
          const linePath = points.slice(1).reduce((path, point, index) => {
            const previous = points[index];
            const middleX = (previous.x + point.x) / 2;
            return `${path} C${middleX.toFixed(1)},${previous.y.toFixed(1)} ${middleX.toFixed(1)},${point.y.toFixed(1)} ${point.x.toFixed(1)},${point.y.toFixed(1)}`;
          }, `M${points[0].x.toFixed(1)},${points[0].y.toFixed(1)}`);
          const areaPath = `${linePath} L${chartRight},${chartBottom} L${chartLeft},${chartBottom} Z`;
          const grid = Array.from({ length: 5 }, (_, index) => {
            const y = chartTop + index * (chartBottom - chartTop) / 4;
            const value = maxRevenue * (4 - index) / 4;
            return `<line class="chart-grid" x1="${chartLeft}" y1="${y.toFixed(1)}" x2="${chartRight}" y2="${y.toFixed(1)}"></line><text x="${chartLeft - 12}" y="${(y + 3).toFixed(1)}" text-anchor="end">${escapeHtml(compactMoney(value))}</text>`;
          }).join('');
          const labels = points.map((point) => point.showLabel !== false ? `<text x="${point.x.toFixed(1)}" y="246" text-anchor="middle">${escapeHtml(point.label)}</text>` : '').join('');
          const markers = points.map((point, index) => (
            `<g class="chart-point-group"><line class="chart-guide" x1="${point.x.toFixed(1)}" y1="${chartTop}" x2="${point.x.toFixed(1)}" y2="${chartBottom}"></line><circle class="chart-point-halo" cx="${point.x.toFixed(1)}" cy="${point.y.toFixed(1)}" r="${points.length > 15 ? 5 : (index === points.length - 1 ? 9 : 7)}"></circle><circle class="chart-point" cx="${point.x.toFixed(1)}" cy="${point.y.toFixed(1)}" r="${points.length > 15 ? 2.8 : (index === points.length - 1 ? 4.5 : 3.5)}"><title>${escapeHtml(point.tooltipLabel || point.label)}: ${escapeHtml(money(point.revenue))} · ${point.orders} đơn</title></circle></g>`
          )).join('');
          chart.innerHTML = `<title id="revenue-chart-title">${escapeHtml(config.title)}</title><desc id="revenue-chart-description">Biểu đồ đường doanh thu, tổng ${escapeHtml(money(slots.reduce((sum, day) => sum + day.revenue, 0)))} từ ${slots.reduce((sum, day) => sum + day.orders, 0)} đơn không bị hủy.</desc><defs><linearGradient id="sales-area-gradient" x1="0" x2="0" y1="0" y2="1"><stop offset="0%" stop-color="#f97316" stop-opacity=".19"></stop><stop offset="100%" stop-color="#f97316" stop-opacity=".01"></stop></linearGradient><linearGradient id="sales-line-gradient" x1="0" x2="1" y1="0" y2="0"><stop offset="0%" stop-color="#fb923c"></stop><stop offset="100%" stop-color="#ea580c"></stop></linearGradient></defs>${grid}<line class="chart-axis" x1="${chartLeft}" y1="${chartBottom}" x2="${chartRight}" y2="${chartBottom}"></line><path class="chart-area" d="${areaPath}"></path><path class="chart-line" d="${linePath}"></path>${markers}${labels}`;
        }
        document.getElementById('chart-total-revenue').textContent = compactMoney(slots.reduce((sum, day) => sum + day.revenue, 0));
        document.getElementById('chart-total-orders').textContent = new Intl.NumberFormat('vi-VN').format(slots.reduce((sum, day) => sum + day.orders, 0));

        const productTotals = new Map();
        matchingOrders.forEach((order) => {
          if (!Array.isArray(order.items)) return;
          order.items.forEach((item) => {
            const name = String(item?.name || '').trim();
            const amount = (Number(item?.price) || 0) * (Number(item?.qty) || 0);
            if (!name || !Number.isFinite(amount) || amount <= 0) return;
            productTotals.set(name, (productTotals.get(name) || 0) + amount);
          });
        });
        const sortedProducts = [...productTotals.entries()].sort((first, second) => second[1] - first[1]);
        const topProducts = sortedProducts.slice(0, 4).map(([name, revenue]) => ({ name, revenue }));
        const otherRevenue = sortedProducts.slice(4).reduce((sum, [, revenue]) => sum + revenue, 0);
        if (otherRevenue > 0) topProducts.push({ name: 'Sản phẩm khác', revenue: otherRevenue });

        const totalProductRevenue = topProducts.reduce((sum, product) => sum + product.revenue, 0);
        const donut = document.getElementById('sales-donut');
        const legend = document.getElementById('donut-legend');
        const palette = ['#f97316', '#fb923c', '#fdba74', '#fed7aa', '#ffedd5'];
        document.getElementById('donut-total').textContent = compactMoney(totalProductRevenue);
        emptyDonut.hidden = topProducts.length > 0;
        donut.hidden = topProducts.length === 0;
        legend.hidden = topProducts.length === 0;
        if (!topProducts.length) {
          donut.style.background = '#f2f2f2';
          legend.innerHTML = '';
          donut.setAttribute('aria-label', config.donutEmpty);
          return;
        }

        let progress = 0;
        const slices = topProducts.map((product, index) => {
          const start = progress;
          progress += product.revenue / totalProductRevenue * 100;
          return `${palette[index]} ${start.toFixed(2)}% ${progress.toFixed(2)}%`;
        });
        donut.style.background = `conic-gradient(${slices.join(', ')})`;
        donut.setAttribute('aria-label', `${config.donutAria}: ${topProducts.length} nhóm sản phẩm, tổng ${money(totalProductRevenue)}`);
        legend.innerHTML = topProducts.map((product, index) => {
          const share = Math.round(product.revenue / totalProductRevenue * 100);
          return `<li><span class="legend-swatch" style="background-color:${palette[index]}" aria-hidden="true"></span><span class="legend-name" title="${escapeHtml(product.name)}">${escapeHtml(product.name)}</span><span class="legend-value">${share}% · ${escapeHtml(compactMoney(product.revenue))}</span></li>`;
        }).join('');
      }

      document.getElementById('revenue-time-select')?.addEventListener('change', (event) => {
        revenueTimeRange = Number(event.target.value) || 7;
        renderSalesCharts();
      });

      function renderStats() {
        document.getElementById('stat-orders').textContent = data.orders.length;
        document.getElementById('stat-revenue').textContent = money(data.orders.filter((order) => !isCancelledOrder(order)).reduce((sum, order) => sum + Number(order.total || 0), 0));
        document.getElementById('stat-products').textContent = data.products.length;
        document.getElementById('stat-users').textContent = data.users.length;
      }

      function filteredRecords() {
        const collection = sections[activeSection].collection;
        return data[collection].filter((record) => {
          const matchesSearch = !searchTerm || Object.values(record).some((value) => String(value).toLocaleLowerCase('vi').includes(searchTerm));
          const matchesStatus = !statusFilter || record.status === statusFilter;
          let matchesExtra = true;
          if (tableExtraFilter) {
            if (collection === 'products') {
              matchesExtra = record.category === tableExtraFilter;
            } else if (collection === 'users') {
              matchesExtra = record.role === tableExtraFilter;
            }
          }
          let matchesDate = true;
          if (tableDateFrom || tableDateTo) {
            const d = new Date(record.createdAt || '');
            if (Number.isNaN(d.getTime())) {
              matchesDate = false;
            } else {
              const key = vietnamDateKey(d);
              if (tableDateFrom && key < tableDateFrom) matchesDate = false;
              if (tableDateTo && key > tableDateTo) matchesDate = false;
            }
          }
          return matchesSearch && matchesStatus && matchesExtra && matchesDate;
        });
      }

      function renderFilter() {
        const collection = sections[activeSection].collection;
        const options = [...new Set(data[collection].map((record) => record.status).filter(Boolean))];
        filterSelect.innerHTML = '<option value="">Tất cả trạng thái</option>';
        options.forEach((status) => {
          const option = document.createElement('option');
          option.value = status;
          option.textContent = status;
          filterSelect.appendChild(option);
        });
        filterSelect.value = statusFilter;

        const extraWrap = document.getElementById('table-extra-filter-wrap');
        const extraLabel = document.getElementById('table-extra-filter-label');
        const extraSelect = document.getElementById('table-extra-filter');
        const searchInp = document.getElementById('table-search-input');

        if (searchInp) {
          const placeholders = {
            categories: 'Tìm tên danh mục, mô tả...',
            products: 'Tìm tên món, mã SP, danh mục...',
            orders: 'Tìm mã đơn, tên khách, SĐT, địa chỉ...',
            users: 'Tìm họ tên, email, SĐT, vai trò...',
          };
          searchInp.placeholder = placeholders[collection] || 'Tìm kiếm dữ liệu...';
        }

        if (extraWrap && extraSelect && extraLabel) {
          if (collection === 'products') {
            extraWrap.hidden = false;
            extraLabel.textContent = 'Danh mục';
            const cats = [...new Set(data.products.map((p) => p.category).filter(Boolean))];
            extraSelect.innerHTML = '<option value="">Tất cả danh mục</option>' + cats.map((c) => `<option value="${escapeHtml(c)}">${escapeHtml(c)}</option>`).join('');
            extraSelect.value = cats.includes(tableExtraFilter) ? tableExtraFilter : '';
            if (!extraSelect.value) tableExtraFilter = '';
          } else if (collection === 'users') {
            extraWrap.hidden = false;
            extraLabel.textContent = 'Vai trò';
            const roles = [...new Set(data.users.map((u) => u.role).filter(Boolean))];
            extraSelect.innerHTML = '<option value="">Tất cả vai trò</option>' + roles.map((r) => `<option value="${escapeHtml(r)}">${escapeHtml(r)}</option>`).join('');
            extraSelect.value = roles.includes(tableExtraFilter) ? tableExtraFilter : '';
            if (!extraSelect.value) tableExtraFilter = '';
          } else {
            extraWrap.hidden = true;
            tableExtraFilter = '';
          }
        }
      }

      const ADMIN_BASE_URL = <?= json_encode(defined('BASE_URL') ? BASE_URL : '') ?>;

      function resolveAdminMediaUrl(url) {
        const raw = String(url || '').trim();
        if (!raw) return '';
        if (/^(https?:\/\/|data:image\/|blob:)/i.test(raw)) return raw;
        if (raw.startsWith('/')) {
          if (ADMIN_BASE_URL && (raw.startsWith('/assets/') || raw.startsWith('/uploads/')) && !raw.startsWith(ADMIN_BASE_URL + '/')) {
            return ADMIN_BASE_URL + raw;
          }
          return raw;
        }
        return (ADMIN_BASE_URL ? ADMIN_BASE_URL + '/' : '../') + raw.replace(/^\.?\//, '');
      }

      function isSafeAdminMediaUrl(url) {
        const resolved = resolveAdminMediaUrl(url);
        return /^https?:\/\/\S+$/i.test(resolved) ||
          /^\/([^/\s]+\/)?(assets|uploads)\/\S+$/i.test(resolved) ||
          /^\.\.?\/assets\/\S+$/i.test(resolved) ||
          /^data:image\/(png|jpeg|webp|gif);base64,/i.test(resolved);
      }

      const categoriesViewToggle = document.getElementById('categories-view-toggle');
      const categoriesCardsGrid = document.getElementById('categories-cards-grid');
      const tableWrapEl = document.querySelector('.table-panel .table-wrap');
      categoriesViewToggle?.querySelectorAll('[data-categories-view]').forEach((btn) => {
        btn.addEventListener('click', () => {
          categoriesViewMode = btn.dataset.categoriesView === 'cards' ? 'cards' : 'table';
          categoriesViewToggle.querySelectorAll('[data-categories-view]').forEach((b) => {
            const isActive = b === btn;
            b.classList.toggle('primary-button', isActive);
            b.classList.toggle('secondary-button', !isActive);
          });
          renderTable();
        });
      });

      function renderTable() {
        closeOrderStatusMenus();
        const section = sections[activeSection];
        const collection = section.collection;
        const schema = schemas[collection];
        const records = filteredRecords();
        const pages = Math.max(1, Math.ceil(records.length / pageSize));
        currentPage = Math.min(currentPage, pages);
        const first = (currentPage - 1) * pageSize;
        const visibleRecords = records.slice(first, first + pageSize);
        const columns = schema.columns;

        const isCategories = activeSection === 'categories';
        if (categoriesViewToggle) {
          categoriesViewToggle.hidden = !isCategories;
          categoriesViewToggle.style.display = isCategories ? 'inline-flex' : 'none';
        }
        const showCards = isCategories && categoriesViewMode === 'cards';
        if (tableWrapEl) tableWrapEl.hidden = showCards;
        if (categoriesCardsGrid) categoriesCardsGrid.hidden = !showCards;

        if (showCards && categoriesCardsGrid) {
          if (!visibleRecords.length) {
            categoriesCardsGrid.innerHTML = '<p class="empty-state" style="grid-column:1/-1; text-align:center; padding:28px;">Không tìm thấy danh mục phù hợp.</p>';
          } else {
            categoriesCardsGrid.innerHTML = visibleRecords.map((record) => {
              const iconUrl = resolveAdminMediaUrl(record.icon);
              const hasImg = iconUrl && isSafeAdminMediaUrl(record.icon);
              const thumbHtml = hasImg
                ? `<img src="${escapeHtml(iconUrl)}" alt="${escapeHtml(record.name || '')}" style="width:60px; height:60px; border-radius:12px; object-fit:cover; border:1px solid #e2e8f0; flex-shrink:0;">`
                : `<span class="product-thumb-placeholder" style="width:60px; height:60px; font-size:24px; flex-shrink:0;" aria-hidden="true">${ffIcon('folder', 22)}</span>`;
              return `
                <article style="background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:16px; display:flex; flex-direction:column; gap:12px; box-shadow:0 4px 14px rgba(15,23,42,0.03);">
                  <div style="display:flex; align-items:center; gap:12px;">
                    ${thumbHtml}
                    <div style="min-width:0; flex:1;">
                      <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                        <strong style="font-size:15px; color:#0f172a;">${escapeHtml(record.name || '')}</strong>
                        <span class="count-chip">${escapeHtml(record.itemCount || 0)} món</span>
                      </div>
                      <span class="status-badge ${statusClass(record.status)}">${escapeHtml(record.status || '')}</span>
                    </div>
                  </div>
                  <p style="margin:0; font-size:13px; color:#64748b; line-height:1.45;">${escapeHtml(record.description || 'Chưa có mô tả.')}</p>
                  <div class="row-actions" style="margin-top:auto; padding-top:10px; border-top:1px solid #f1f5f9; justify-content:flex-end;">
                    <button class="action-button" type="button" data-action="detail" data-id="${escapeHtml(record.id)}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>Chi tiết</button>
                    <button class="action-button" type="button" data-action="edit" data-id="${escapeHtml(record.id)}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11z"/></svg>Sửa</button>
                    <button class="action-button delete" type="button" data-action="delete" data-id="${escapeHtml(record.id)}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 14h12l1-14M9 7V4h6v3"/></svg>Xóa</button>
                  </div>
                </article>
              `;
            }).join('');
          }
          const from = records.length ? first + 1 : 0;
          const to = Math.min(first + pageSize, records.length);
          document.getElementById('result-count').textContent = `Hiển thị ${from}–${to} trong tổng số ${records.length} ${schema.singular}`;
          renderPagination(pages);
          return;
        }

        tableHead.innerHTML = columns.map((column) => `<th scope="col">${escapeHtml(column.label)}</th>`).join('') + '<th scope="col" style="text-align:center">Thao tác</th>';
        if (!visibleRecords.length) {
          tableBody.innerHTML = `<tr><td class="empty-state" colspan="${columns.length + 1}">Không tìm thấy dữ liệu phù hợp.</td></tr>`;
        } else {
          tableBody.innerHTML = visibleRecords.map((record) => {
            const cells = columns.map((column) => {
              const value = record[column.key];
              if (column.key === 'status') {
                const canChangeStatus = collection === 'orders';
                if (canChangeStatus && Array.isArray(schema.statusOptions) && schema.statusOptions.length) {
                  if (isTerminalOrderStatus(value)) {
                    const lockHint = isCancelledOrderStatus(value)
                      ? 'Đơn hàng đã hủy; không thể đổi trạng thái'
                      : 'Đơn hàng đã hoàn thành; không thể đổi trạng thái';
                    return `<td><span class="order-status-trigger ${orderStatusTone(value)} order-status-locked" aria-disabled="true" aria-label="${lockHint}" title="${lockHint}"><span>${escapeHtml(orderStatusLabel(value))}</span>${ffIcon('lock', 14)}</span></td>`;
                  }
                  const curRank = orderStatusRank(value);
                  const statusOpts = schema.statusOptions.includes(value) ? schema.statusOptions : [value, ...schema.statusOptions].filter(Boolean);
                  const statusOptionsHtml = statusOpts.map((opt) => {
                    const selected = opt === value;
                    const label = orderStatusLabel(opt);
                    const isBackward = orderStatusRank(opt) < curRank;
                    return `
                      <button type="button" class="order-status-option ${orderStatusTone(opt)}${isBackward ? ' is-disabled' : ''}" data-status-choice data-status-value="${escapeHtml(opt)}" role="option" aria-selected="${selected}" aria-disabled="${isBackward}" ${isBackward ? 'disabled' : ''}>
                        <span class="order-status-option-dot" aria-hidden="true"></span>
                        <span>${escapeHtml(label)}</span>
                        <span class="order-status-option-check">${selected ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>' : ''}</span>
                      </button>
                    `;
                  }).join('');
                  const nativeOptions = statusOpts.map((opt) => {
                    const isBackward = orderStatusRank(opt) < curRank;
                    return `<option value="${escapeHtml(opt)}" ${opt === value ? 'selected' : ''} ${isBackward ? 'disabled' : ''}>${escapeHtml(orderStatusLabel(opt))}</option>`;
                  }).join('');
                  return `<td>
                    <div class="order-status-picker">
                      <button type="button" class="order-status-trigger ${orderStatusTone(value)}" data-status-menu-toggle aria-haspopup="listbox" aria-expanded="false" aria-label="Thay đổi trạng thái đơn ${escapeHtml(record.orderNo || record.id)}">
                        <span class="order-status-trigger-label">${escapeHtml(orderStatusLabel(value))}</span>
                        <svg class="order-status-trigger-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
                      </button>
                      <div class="order-status-menu" role="listbox" aria-label="Chọn trạng thái đơn hàng" hidden>${statusOptionsHtml}</div>
                      <select class="status-select status-select-proxy" data-action="change-status" data-id="${escapeHtml(record.id)}" aria-label="Trạng thái đơn hàng" aria-hidden="true" tabindex="-1">${nativeOptions}</select>
                    </div>
                  </td>`;
                }
                return `<td><span class="status-badge ${statusClass(value)}">${escapeHtml(value)}</span></td>`;
              }
              if ((column.key === 'date' || column.key === 'createdAtFormatted')) {
                const dtText = record.createdAt ? formatVietnamDateTime(record.createdAt) : (value || '—');
                return `<td><span class="cell-date" style="white-space:nowrap;">${escapeHtml(dtText)}</span></td>`;
              }
              if (column.key === 'toppings') {
                const sList = Array.isArray(record.sizes) ? record.sizes : (record.options?.sizes || []);
                const tList = Array.isArray(record.toppings) ? record.toppings : (record.options?.toppings || []);
                const aList = Array.isArray(record.attributes) ? record.attributes : (record.options?.attributes || []);
                const parts = [];
                if (sList.length) parts.push(`${sList.length} size`);
                if (tList.length) parts.push(`${tList.length} topping`);
                if (aList.length) parts.push(`${aList.length} vị`);
                const label = parts.length ? parts.join(' • ') : 'Mặc định';
                return `<td><span class="topping-pill${parts.length ? '' : ' is-empty'}">${parts.length ? `${ffIcon('sliders', 12)} ` : ''}${escapeHtml(label)}</span></td>`;
              }
              if (column.key === 'price' || column.key === 'total') {
                if (collection === 'products' && Number(record.discountPrice) > 0 && Number(record.discountPrice) < Number(value)) {
                  const pct = Math.round(((Number(value) - Number(record.discountPrice)) / Number(value)) * 100);
                  return `<td><div style="display:flex;flex-direction:column;gap:2px;"><div style="display:inline-flex;align-items:center;gap:5px;"><span class="cell-money">${escapeHtml(money(record.discountPrice))}</span><span class="cell-discount-badge">-${pct}%</span></div><span style="font-size:11px;color:#94a3b8;text-decoration:line-through;">${escapeHtml(money(value))}</span></div></td>`;
                }
                return `<td><span class="cell-money">${escapeHtml(money(value))}</span></td>`;
              }
              if (column.key === 'image' && value) {
                const resolved = resolveAdminMediaUrl(value);
                const gCount = Array.isArray(record.gallery) ? record.gallery.length : 1;
                const badge = gCount > 1 ? `<span style="margin-left:5px;font-size:10.5px;font-weight:700;padding:2px 6px;border-radius:999px;background:#fff7ed;color:#ea580c;border:1px solid #fed7aa;white-space:nowrap;">${gCount} ảnh</span>` : '';
                return `<td><div style="display:inline-flex;align-items:center;">${isSafeAdminMediaUrl(value) ? `<a class="product-image-cell" href="${escapeHtml(resolved)}" target="_blank" rel="noopener noreferrer"><img src="${escapeHtml(resolved)}" alt="" loading="lazy"></a>` : escapeHtml(value)}${badge}</div></td>`;
              }
              if (column.key === 'name') {
                if (collection === 'products') {
                  const resolvedImg = resolveAdminMediaUrl(record.image);
                  const hasValidImg = resolvedImg && isSafeAdminMediaUrl(record.image);
                  const thumb = hasValidImg
                    ? `<a class="product-thumb-link" href="${escapeHtml(resolvedImg)}" target="_blank" rel="noopener noreferrer" title="Xem ảnh gốc"><img src="${escapeHtml(resolvedImg)}" alt="${escapeHtml(value)}" loading="lazy"></a>`
                    : `<span class="product-thumb-placeholder" aria-hidden="true">${ffIcon('utensils', 16)}</span>`;
                  return `<td><div class="product-name-cell">${thumb}<div class="cell-stack"><span class="cell-title cell-title-clamp" title="${escapeHtml(value)}">${escapeHtml(value)}</span></div></div></td>`;
                }
                if (collection === 'categories') {
                  const iconUrl = resolveAdminMediaUrl(record.icon);
                  const iconHtml = iconUrl && isSafeAdminMediaUrl(record.icon)
                    ? `<img class="cat-thumb-img" src="${escapeHtml(iconUrl)}" alt="${escapeHtml(value)}" loading="lazy">`
                    : `<span class="product-thumb-placeholder" aria-hidden="true">${ffIcon('folder', 16)}</span>`;
                  return `<td><div class="product-name-cell">${iconHtml}<span class="cell-title" title="${escapeHtml(value)}">${escapeHtml(value)}</span></div></td>`;
                }
                if (collection === 'users') {
                  const initial = String(value || 'U').trim().charAt(0).toUpperCase() || 'U';
                  return `<td><div class="product-name-cell"><span class="user-avatar-chip" aria-hidden="true">${escapeHtml(initial)}</span><span class="cell-title" title="${escapeHtml(value)}">${escapeHtml(value)}</span></div></td>`;
                }
                return `<td><span class="cell-title cell-clamp" title="${escapeHtml(value)}">${escapeHtml(value)}</span></td>`;
              }
              if (column.key === 'category') return `<td><span class="category-chip">${escapeHtml(value)}</span></td>`;
              if (column.key === 'itemCount') return `<td><span class="count-chip">${escapeHtml(value)} món</span></td>`;
              if (column.key === 'role') return `<td><span class="role-chip">${escapeHtml(value)}</span></td>`;
              if (column.key === 'restaurant') {
                if (collection === 'products' && record.address) {
                  return `<td><div class="cell-stack"><span class="cell-clamp cell-strong" title="${escapeHtml(value)}">${escapeHtml(value)}</span><span class="cell-sub cell-clamp" title="${escapeHtml(record.address)}">${escapeHtml(record.address)}</span></div></td>`;
                }
                return `<td><span class="cell-clamp cell-strong" title="${escapeHtml(value)}">${escapeHtml(value)}</span></td>`;
              }
              if (column.key === 'url' && value) {
                const url = String(value).trim();
                const safeUrl = /^https?:\/\/\S+$/i.test(url) || /^(\/(?!\/)|\.{1,2}\/)\S*$/.test(url);
                return `<td>${safeUrl ? `<a class="cell-link cell-clamp" href="${escapeHtml(url)}" title="${escapeHtml(url)}" ${/^https?:\/\//i.test(url) ? 'target="_blank" rel="noopener noreferrer"' : ''}>${escapeHtml(url)}</a>` : escapeHtml(url)}</td>`;
              }
              if (column.key === 'orderNo') return `<td><span class="order-code-chip">${escapeHtml(value)}</span></td>`;
              if (column.key === 'customer') return `<td><span class="cell-title cell-clamp" title="${escapeHtml(value)}">${escapeHtml(value)}</span></td>`;
              if (column.key === 'description' || column.key === 'address' || column.key === 'email' || column.key === 'paymentLabel') {
                return `<td><span class="cell-clamp" title="${escapeHtml(value)}">${escapeHtml(value)}</span></td>`;
              }
              return `<td>${escapeHtml(value)}</td>`;
            }).join('');
            const detailBtn = `<button class="action-button" type="button" data-action="detail" data-id="${escapeHtml(record.id)}" aria-label="Xem chi tiết ${escapeHtml(record.name || record.orderNo || record.email || '')}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>Chi tiết</button>`;
            const activeShippers = (data.users || []).filter((user) => Number(user.roleId) === 4 && user.status === 'Đang hoạt động');
            if (collection === 'orders' && record.shipperId && !activeShippers.some((user) => Number(user.id) === Number(record.shipperId))) {
              activeShippers.unshift({ id: record.shipperId, name: record.shipperName || 'Tài xế đã khóa' });
            }
            const shipperOptions = activeShippers.map((user) => {
              const label = user.status === 'Đang hoạt động' ? user.name : `${user.name} (không hoạt động)`;
              return `<option value="${escapeHtml(user.id)}" ${Number(user.id) === Number(record.shipperId) ? 'selected' : ''}>${escapeHtml(label)}</option>`;
            }).join('');
            const shipperSelect = collection === 'orders'
              ? `<select class="order-shipper-select" data-action="assign-shipper" data-id="${escapeHtml(record.id)}" aria-label="Phân công tài xế cho đơn ${escapeHtml(record.orderNo || record.id)}" ${['Đã giao', 'Đã hủy'].includes(record.status) ? 'disabled' : ''}>
                   <option value="" ${!record.shipperId ? 'selected' : ''}>${activeShippers.length ? 'Chọn tài xế' : 'Chưa có tài xế'}</option>${shipperOptions}
                 </select>`
              : '';
            const editBtn = `<button class="action-button" type="button" data-action="edit" data-id="${escapeHtml(record.id)}" aria-label="Sửa ${escapeHtml(record.name || record.email || '')}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11z"/></svg>Sửa</button>`;
            const deleteBtn = `<button class="action-button delete" type="button" data-action="delete" data-id="${escapeHtml(record.id)}" aria-label="Xóa ${escapeHtml(record.name || record.email || '')}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 14h12l1-14M9 7V4h6v3"/></svg>Xóa</button>`;
            const orderActions = collection === 'orders'
              ? `${shipperSelect}${detailBtn}`
              : (collection === 'users' && (!isSuperAdmin || Number(record.id) === Number(serverUser.id))
                ? `${detailBtn}<span class="status-pill status-active" style="font-size:11px; padding:4px 8px; color:var(--muted); background:#f1f5f9;">Chỉ xem</span>`
                : `${detailBtn}${editBtn}${deleteBtn}`);
            return `<tr>${cells}<td><div class="row-actions">${orderActions}</div></td></tr>`;
          }).join('');
        }

        const from = records.length ? first + 1 : 0;
        const to = Math.min(first + pageSize, records.length);
        document.getElementById('result-count').textContent = `Hiển thị ${from}–${to} trong tổng số ${records.length} ${schema.singular}`;
        renderPagination(pages);
      }

      function renderPagination(pages) {
        const pagination = document.getElementById('pagination');
        const buttons = [`<button class="page-button" type="button" data-page="${currentPage - 1}" aria-label="Trang trước" ${currentPage === 1 ? 'disabled' : ''}>‹</button>`];
        for (let page = 1; page <= pages; page += 1) {
          if (pages > 5 && page > 2 && page < pages - 1 && Math.abs(page - currentPage) > 1) {
            if (page === 3 || page === pages - 2) buttons.push('<span class="pagination-ellipsis" aria-hidden="true">…</span>');
            continue;
          }
          buttons.push(`<button class="page-button${page === currentPage ? ' current' : ''}" type="button" data-page="${page}" aria-label="Trang ${page}" ${page === currentPage ? 'aria-current="page"' : ''}>${page}</button>`);
        }
        buttons.push(`<button class="page-button" type="button" data-page="${currentPage + 1}" aria-label="Trang sau" ${currentPage === pages ? 'disabled' : ''}>›</button>`);
        pagination.innerHTML = buttons.join('');
      }

      function renderSectionPurpose(section) {
        const recentDayKeys = new Set(getLastSevenDays().map((day) => day.key));
        const values = {
          dashboard: data.orders.filter((order) => recentDayKeys.has(orderDateKey(order))).length,
          categories: data.categories.filter((record) => record.status === 'Đang hoạt động').length,
          products: data.products.filter((record) => record.status === 'Đang bán').length,
          restaurants: data.restaurants.filter((record) => record.status === 'Đang hoạt động').length,
          orders: data.orders.filter((order) => order.status === 'Chờ xác nhận' || order.status === 'pending').length,
          users: data.users.filter((record) => record.status === 'Đang hoạt động').length,
        };
        document.getElementById('section-purpose-text').textContent = section.goal;
        document.getElementById('section-purpose-value').textContent = new Intl.NumberFormat('vi-VN').format(values[activeSection] || 0);
        document.getElementById('section-purpose-caption').textContent = section.metricLabel;
      }

      let shipperRateSaveTimer = null;
      let shipperRateSaveRevision = 0;
      async function loadShipperEarningsSettings() {
        const status = document.getElementById('shipper-rate-save-status');
        try {
          const response = await fetch('api.php?action=get_shipper_earnings_settings', {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
          });
          const result = await response.json();
          if (!response.ok || !result.success) throw new Error(result.message || 'Không thể tải cấu hình thu nhập.');
          document.getElementById('shipper-rate-per-km').value = String(result.data.ratePerKm);
          document.getElementById('shipper-earnings-completed-orders').textContent =
            new Intl.NumberFormat('vi-VN').format(Number(result.data.completedOrders) || 0);
          document.getElementById('shipper-earnings-total').textContent =
            new Intl.NumberFormat('vi-VN').format(Number(result.data.totalEarnings) || 0) + ' đ';
          status.textContent = document.getElementById('shipper-rate-per-km').disabled
            ? 'Chỉ Admin được chỉnh'
            : 'Tự lưu khi thay đổi';
          status.style.color = '#15803d';
        } catch (error) {
          status.textContent = 'Không tải được cấu hình';
          status.style.color = '#b91c1c';
          showToast(error.message || 'Không thể tải cấu hình thu nhập tài xế.', true);
        }
      }

      document.getElementById('shipper-rate-per-km').addEventListener('input', () => {
        window.clearTimeout(shipperRateSaveTimer);
        const revision = ++shipperRateSaveRevision;
        const input = document.getElementById('shipper-rate-per-km');
        const status = document.getElementById('shipper-rate-save-status');
        const ratePerKm = Number(input.value);
        if (!Number.isInteger(ratePerKm) || ratePerKm < 1 || ratePerKm > 100000) {
          status.textContent = 'Nhập số từ 1 đến 100.000';
          status.style.color = '#b91c1c';
          return;
        }
        status.textContent = 'Đang chờ lưu...';
        status.style.color = '#64748b';
        shipperRateSaveTimer = window.setTimeout(async () => {
          status.textContent = 'Đang lưu...';
          try {
            const response = await fetch('api.php', {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
              body: JSON.stringify({ action: 'save_shipper_earnings_settings', ratePerKm })
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Không thể lưu đơn giá.');
            if (revision !== shipperRateSaveRevision) return;
            status.textContent = 'Đã tự lưu';
            status.style.color = '#15803d';
          } catch (error) {
            if (revision !== shipperRateSaveRevision) return;
            status.textContent = 'Lưu thất bại';
            status.style.color = '#b91c1c';
            showToast(error.message || 'Không thể lưu đơn giá tài xế.', true);
          }
        }, 500);
      });

      function renderSection() {
        const detailPageSection = document.getElementById('detail-page-section');
        if (detailPageSection) detailPageSection.hidden = true;
        const shipperEarningsSettings = document.getElementById('shipper-earnings-settings');
        if (shipperEarningsSettings) shipperEarningsSettings.hidden = activeSection !== 'orders';
        document.querySelectorAll('.nav-item').forEach((btn) => {
          btn.classList.toggle('active', btn.dataset.section === activeSection);
        });
        const section = sections[activeSection];
        const lifetimeStatsPanel = document.getElementById('web-stats-lifetime-panel');
        if (lifetimeStatsPanel) lifetimeStatsPanel.hidden = activeSection !== 'stats';
        const addButton = document.getElementById('add-button');
        if (activeSection === 'messages' || activeSection === 'reviews' || activeSection === 'ai-bot' || activeSection === 'bestseller' || activeSection === 'flash-sale' || activeSection === 'banners' || activeSection === 'ad-popups' || activeSection === 'stats' || activeSection === 'footer-settings' || activeSection === 'membership' || activeSection === 'vouchers') {
          const isMessages = activeSection === 'messages';
          const isReviews = activeSection === 'reviews';
          const isAiBot = activeSection === 'ai-bot';
          const isBestseller = activeSection === 'bestseller';
          const isFlashSale = activeSection === 'flash-sale';
          const isBanners = activeSection === 'banners';
          const isAdPopups = activeSection === 'ad-popups';
          const isStats = activeSection === 'stats';
          const isFooterSettings = activeSection === 'footer-settings';
          const isMembership = activeSection === 'membership';
          const isVouchers = activeSection === 'vouchers';
          let sectionTitle = 'Tin nhắn khách hàng';
          let sectionDesc = 'Theo dõi và trả lời tin nhắn hỗ trợ từ khách hàng.';
          if (isReviews) {
            sectionTitle = 'Đánh giá khách hàng';
            sectionDesc = 'Nhận thông báo tức thì và theo dõi nhận xét của khách sau khi hoàn thành đơn.';
          } else if (isAiBot) {
            sectionTitle = 'Trợ lý AI Chatbot Quản Trị';
            sectionDesc = 'Trợ lý ảo thông minh giải đáp nghiệp vụ, tư vấn doanh thu & hỗ trợ vận hành FASTFOOD.';
          } else if (isBestseller) {
            sectionTitle = 'Cài Đặt Best Seller Theo Doanh Số Tháng';
            sectionDesc = 'Tự động xếp hạng những món bán chạy nhất trong 30 ngày gần nhất và cấu hình nội dung hiển thị.';
          } else if (isFlashSale) {
            sectionTitle = 'Quản Lý Flash Sale';
            sectionDesc = 'Chọn món giảm giá và quản lý các sản phẩm hiển thị trong mục Flash Sale trên Trang Chủ.';
          } else if (isBanners) {
            sectionTitle = 'Quản Lý Banner & Trình Chiếu';
            sectionDesc = 'Tự động lưu & đồng bộ realtime hình ảnh, lịch hiển thị và tốc độ chuyển slide.';
          } else if (isAdPopups) {
            sectionTitle = 'Quản Lý Pop-up Quảng Cáo Sản Phẩm';
            sectionDesc = 'Cấu hình các pop-up quảng cáo sản phẩm hiển thị cho tài khoản khách hàng.';
          } else if (isStats) {
            sectionTitle = 'Thống Kê Món Ăn & Doanh Thu';
            sectionDesc = 'Phân tích doanh thu, đơn hàng, món ăn bán chạy và danh mục trên toàn hệ thống.';
          } else if (isFooterSettings) {
            sectionTitle = 'Cài Đặt Chân Trang (Footer)';
            sectionDesc = 'Chỉnh sửa thông tin liên hệ, hotline, email, địa chỉ và các liên kết hiển thị ở chân trang.';
          } else if (isMembership) {
            sectionTitle = 'Hạng Thành Viên & Điểm Thưởng';
            sectionDesc = 'Quản lý danh sách thành viên, xem lịch sử giao dịch và cấu hình tỷ lệ quy đổi điểm.';
          } else if (isVouchers) {
            sectionTitle = 'Quản Lý Voucher & Mã Khuyến Mãi';
            sectionDesc = 'Tạo mới, phân loại 4 hình thức ưu đãi, thiết lập điều kiện hạng TV và theo dõi hiệu quả sử dụng voucher.';
          }
          document.getElementById('breadcrumb').textContent = isAiBot ? 'Trợ lý AI Chatbot' : sectionTitle;
          document.getElementById('page-title').textContent = sectionTitle;
          document.getElementById('page-description').textContent = sectionDesc;
          addButton.hidden = true;
          addButton.style.display = 'none';
          document.getElementById('dashboard-stats').hidden = true;
          document.getElementById('section-purpose').hidden = true;
          document.getElementById('sales-analytics').hidden = true;
          tablePanel.hidden = true;
          chatInbox.hidden = !isMessages;
          reviewsSection.hidden = !isReviews;
          if (aiBotSection) aiBotSection.hidden = !isAiBot;
          if (bestsellerSection) bestsellerSection.hidden = !isBestseller;
          if (flashSaleSection) flashSaleSection.hidden = !isFlashSale;
          if (bannersSection) bannersSection.hidden = !isBanners;
          if (adPopupsSection) adPopupsSection.hidden = !isAdPopups;
          if (statsSection) statsSection.hidden = !isStats;
          if (footerSettingsSection) footerSettingsSection.hidden = !isFooterSettings;
          if (membershipSection) membershipSection.hidden = !isMembership;
          const vouchersSection = document.getElementById('vouchers-section');
          if (vouchersSection) vouchersSection.hidden = !isVouchers;
          window.adminChatInbox?.setActive(isMessages);
          if (isReviews) {
            clearReviewsBadge();
            renderOrderReviews(renderedReviews);
            loadOrderReviews({ silent: renderedReviews.length > 0 });
          }
          if (isBanners) {
            loadAdminBanners();
          }
          if (isAdPopups) {
            loadAdminAdPopups();
          }
          if (isStats) {
            renderWebStats();
          }
          if (isMembership && !membershipLoaded) {
            loadMembershipData();
          }
          if (isVouchers && !vouchersLoaded) {
            loadAdminVouchers();
          }
          return;
        }
        chatInbox.hidden = true;
        reviewsSection.hidden = true;
        if (aiBotSection) aiBotSection.hidden = true;
        if (bestsellerSection) bestsellerSection.hidden = true;
        if (bannersSection) bannersSection.hidden = true;
        if (adPopupsSection) adPopupsSection.hidden = true;
        if (statsSection) statsSection.hidden = true;
        if (footerSettingsSection) footerSettingsSection.hidden = true;
        if (membershipSection) membershipSection.hidden = true;
        const vouchersSection = document.getElementById('vouchers-section');
        if (vouchersSection) vouchersSection.hidden = true;
        tablePanel.hidden = false;
        window.adminChatInbox?.setActive(false);
        const collection = section.collection;
        document.getElementById('breadcrumb').textContent = section.title;
        document.getElementById('page-title').textContent = section.title;
        document.getElementById('page-description').textContent = section.description;
        document.getElementById('table-title').textContent = section.tableTitle;
        document.getElementById('table-subtitle').textContent = section.subtitle;
        document.querySelector('#add-button span').textContent = `Thêm ${schemas[collection].singular}`;
        addButton.hidden = collection === 'orders';
        addButton.style.display = collection === 'orders' ? 'none' : '';
        const toggleBulkBtn = document.getElementById('toggle-bulk-discount-btn');
        const bulkBar = document.getElementById('products-bulk-discount-bar');
        if (toggleBulkBtn) {
          const showBulkBtn = activeSection === 'products';
          toggleBulkBtn.hidden = !showBulkBtn;
          toggleBulkBtn.style.display = showBulkBtn ? 'inline-flex' : 'none';
          if (!showBulkBtn && bulkBar) bulkBar.hidden = true;
        }
        document.getElementById('dashboard-stats').hidden = activeSection !== 'dashboard';
        document.getElementById('section-purpose').hidden = activeSection !== 'dashboard';
        document.getElementById('sales-analytics').hidden = activeSection !== 'dashboard';
        renderSectionPurpose(section);
        renderFilter();
        renderTable();
      }

      function renderAll() {
        renderStats();
        renderSection();
        renderSalesCharts();
        if (activeSection === 'stats' && typeof renderWebStats === 'function') {
          renderWebStats();
        }
      }

      let activeRdSelectWrap = null;
      const rdFloatingDropdown = document.getElementById('rd-floating-dropdown');

      function normalizeViSearch(str) {
        return String(str || '')
          .toLowerCase()
          .normalize('NFD')
          .replace(/[\u0300-\u036f]/g, '')
          .replace(/đ/g, 'd')
          .trim();
      }

      function closeRdDropdown() {
        if (activeRdSelectWrap) {
          activeRdSelectWrap.classList.remove('is-open');
          const btn = activeRdSelectWrap.querySelector('.rd-select-trigger');
          if (btn) btn.setAttribute('aria-expanded', 'false');
          activeRdSelectWrap = null;
        }
        if (rdFloatingDropdown) {
          rdFloatingDropdown.hidden = true;
          rdFloatingDropdown.innerHTML = '';
        }
      }

      function positionRdDropdown() {
        if (!activeRdSelectWrap || !rdFloatingDropdown || rdFloatingDropdown.hidden) return;
        const triggerBtn = activeRdSelectWrap.querySelector('.rd-select-trigger');
        const formFieldsContainer = document.getElementById('form-fields');
        if (!triggerBtn || !dialog) return;

        const dialogRect = dialog.getBoundingClientRect();
        const triggerRect = triggerBtn.getBoundingClientRect();
        if (formFieldsContainer) {
          const containerRect = formFieldsContainer.getBoundingClientRect();
          if (triggerRect.bottom < containerRect.top + 8 || triggerRect.top > containerRect.bottom - 8) {
            closeRdDropdown();
            return;
          }
        }

        const left = Math.max(10, triggerRect.left - dialogRect.left - dialog.clientLeft);
        const width = Math.min(triggerRect.width, dialog.clientWidth - 20);
        const triggerTopRel = triggerRect.top - dialogRect.top - dialog.clientTop;
        const triggerBottomRel = triggerRect.bottom - dialogRect.top - dialog.clientTop;
        const dialogInnerH = dialog.clientHeight;
        const spaceBelow = dialogInnerH - triggerBottomRel - 12;
        const spaceAbove = triggerTopRel - 12;
        const hasSearch = Boolean(rdFloatingDropdown.querySelector('.rd-select-search-wrap'));
        const searchHeight = hasSearch ? 54 : 12;
        const openUp = spaceBelow < 190 && spaceAbove > spaceBelow;

        rdFloatingDropdown.style.left = `${left}px`;
        rdFloatingDropdown.style.width = `${width}px`;

        const listEl = rdFloatingDropdown.querySelector('.rd-select-list');
        if (openUp) {
          rdFloatingDropdown.style.top = 'auto';
          rdFloatingDropdown.style.bottom = `${Math.max(8, dialogInnerH - triggerTopRel + 6)}px`;
          if (listEl) listEl.style.maxHeight = `${Math.max(120, Math.min(235, spaceAbove - searchHeight))}px`;
        } else {
          rdFloatingDropdown.style.bottom = 'auto';
          rdFloatingDropdown.style.top = `${Math.max(8, triggerBottomRel + 6)}px`;
          if (listEl) listEl.style.maxHeight = `${Math.max(130, Math.min(245, spaceBelow - searchHeight))}px`;
        }
      }

      function selectRdDropdownOption(wrapEl, opt) {
        if (!wrapEl || !opt) return;
        const nativeInput = wrapEl.querySelector('.rd-select-native-input');
        const triggerBtn = wrapEl.querySelector('.rd-select-trigger');
        const valueSpan = wrapEl.querySelector('.rd-select-value');
        if (nativeInput) {
          nativeInput.value = opt.value;
          nativeInput.dataset.selectedId = opt.id || '';
          nativeInput.setCustomValidity('');
        }
        if (valueSpan) {
          valueSpan.textContent = opt.label;
        }
        if (triggerBtn) {
          triggerBtn.classList.remove('is-placeholder');
        }
        if (wrapEl.dataset.fieldKey === 'restaurant' && opt.address) {
          const addrInput = document.getElementById('field-address');
          if (addrInput && (!addrInput.value.trim() || addrInput.dataset.autoFilled === '1')) {
            addrInput.value = opt.address;
            addrInput.dataset.autoFilled = '1';
            addrInput.classList.add('rd-autofill-flash');
            setTimeout(() => addrInput.classList.remove('rd-autofill-flash'), 650);
          }
        }
        closeRdDropdown();
        triggerBtn?.focus();
      }

      function openRdDropdown(wrapEl) {
        if (!wrapEl || !rdFloatingDropdown) return;
        if (activeRdSelectWrap === wrapEl && !rdFloatingDropdown.hidden) {
          closeRdDropdown();
          return;
        }
        closeRdDropdown();
        activeRdSelectWrap = wrapEl;
        wrapEl.classList.add('is-open');
        const triggerBtn = wrapEl.querySelector('.rd-select-trigger');
        if (triggerBtn) triggerBtn.setAttribute('aria-expanded', 'true');

        const options = Array.isArray(wrapEl._rdOptions) ? wrapEl._rdOptions : [];
        const nativeInput = wrapEl.querySelector('.rd-select-native-input');
        const currentValue = String(nativeInput?.value || '');
        const searchable = wrapEl.dataset.searchable === '1' || options.length >= 6;
        const searchPlaceholder = wrapEl.dataset.searchPlaceholder || 'Tìm nhanh...';

        rdFloatingDropdown.innerHTML = `
          ${searchable ? `
            <div class="rd-select-search-wrap">
              <span class="rd-select-search-icon" aria-hidden="true">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
              </span>
              <input type="text" class="rd-select-search-input" placeholder="${escapeHtml(searchPlaceholder)}" autocomplete="off" spellcheck="false">
            </div>
          ` : ''}
          <div class="rd-select-list" role="listbox"></div>
        `;

        const listEl = rdFloatingDropdown.querySelector('.rd-select-list');
        const searchInput = rdFloatingDropdown.querySelector('.rd-select-search-input');
        let filteredOptions = [...options];
        let activeIdx = Math.max(0, filteredOptions.findIndex((o) => o.value === currentValue));

        const renderOptionsList = () => {
          if (!listEl) return;
          if (!filteredOptions.length) {
            listEl.innerHTML = '<div class="rd-select-empty">Không tìm thấy kết quả phù hợp</div>';
            return;
          }
          if (activeIdx >= filteredOptions.length) activeIdx = 0;
          if (activeIdx < 0) activeIdx = 0;
          listEl.innerHTML = filteredOptions.map((opt, idx) => {
            const isSelected = opt.value === currentValue;
            const isActive = idx === activeIdx;
            return `
              <button type="button" class="rd-select-option${isSelected ? ' is-selected' : ''}${isActive ? ' is-active' : ''}" role="option" aria-selected="${isSelected ? 'true' : 'false'}" data-opt-index="${idx}">
                <span class="rd-select-option-main">
                  <span class="rd-select-option-label">${escapeHtml(opt.label)}</span>
                  ${opt.sub ? `<span class="rd-select-option-sub">${escapeHtml(opt.sub)}</span>` : ''}
                </span>
                <span class="rd-select-check" aria-hidden="true">
                  <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                </span>
              </button>
            `;
          }).join('');
        };

        renderOptionsList();
        rdFloatingDropdown.hidden = false;
        positionRdDropdown();

        const selectedEl = listEl?.querySelector('.rd-select-option.is-selected');
        if (selectedEl) {
          selectedEl.scrollIntoView({ block: 'nearest' });
        }

        listEl?.addEventListener('click', (ev) => {
          const btn = ev.target.closest('.rd-select-option');
          if (!btn) return;
          const idx = Number(btn.dataset.optIndex);
          if (filteredOptions[idx]) {
            selectRdDropdownOption(wrapEl, filteredOptions[idx]);
          }
        });

        const handleKeyNav = (ev) => {
          if (ev.key === 'ArrowDown') {
            ev.preventDefault();
            if (filteredOptions.length) {
              activeIdx = (activeIdx + 1) % filteredOptions.length;
              renderOptionsList();
              listEl?.querySelector('.rd-select-option.is-active')?.scrollIntoView({ block: 'nearest' });
            }
          } else if (ev.key === 'ArrowUp') {
            ev.preventDefault();
            if (filteredOptions.length) {
              activeIdx = (activeIdx - 1 + filteredOptions.length) % filteredOptions.length;
              renderOptionsList();
              listEl?.querySelector('.rd-select-option.is-active')?.scrollIntoView({ block: 'nearest' });
            }
          } else if (ev.key === 'Enter') {
            ev.preventDefault();
            ev.stopPropagation();
            if (filteredOptions[activeIdx]) {
              selectRdDropdownOption(wrapEl, filteredOptions[activeIdx]);
            }
          } else if (ev.key === 'Escape') {
            ev.preventDefault();
            ev.stopPropagation();
            closeRdDropdown();
            triggerBtn?.focus();
          }
        };

        if (searchInput) {
          searchInput.addEventListener('input', () => {
            const q = normalizeViSearch(searchInput.value);
            filteredOptions = !q
              ? [...options]
              : options.filter((o) => normalizeViSearch(`${o.label} ${o.sub || ''}`).includes(q));
            activeIdx = 0;
            renderOptionsList();
          });
          searchInput.addEventListener('keydown', handleKeyNav);
          requestAnimationFrame(() => searchInput.focus());
        } else {
          rdFloatingDropdown.onkeydown = handleKeyNav;
        }
      }

      document.getElementById('form-fields')?.addEventListener('scroll', () => {
        if (activeRdSelectWrap && rdFloatingDropdown && !rdFloatingDropdown.hidden) {
          positionRdDropdown();
        }
      }, { passive: true });

      dialog.addEventListener('pointerdown', (ev) => {
        if (!activeRdSelectWrap || !rdFloatingDropdown || rdFloatingDropdown.hidden) return;
        if (ev.target.closest('.rd-custom-select') === activeRdSelectWrap) return;
        if (ev.target.closest('#rd-floating-dropdown')) return;
        closeRdDropdown();
      });

      function getRdLeadIconSvg(fieldType) {
        if (fieldType === 'category-select') {
          return '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>';
        }
        if (fieldType === 'restaurant-select') {
          return '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>';
        }
        if (fieldType === 'role-select') {
          return '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>';
        }
        return '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polyline points="9 12 11 14 15 10"/></svg>';
      }

      function buildRdSelectOptions(field, schema, record) {
        const currentVal = record ? String(record[field.key] ?? '').trim() : '';
        if (field.type === 'category-select') {
          const sortedCats = [...(data.categories || [])].sort((a, b) => {
            const modernDiff = (Number(b.id) >= 30 ? 1 : 0) - (Number(a.id) >= 30 ? 1 : 0);
            if (modernDiff !== 0) return modernDiff;
            return (Number(b.itemCount) || 0) - (Number(a.itemCount) || 0);
          });
          const seen = new Set();
          const opts = [];
          sortedCats.forEach((cat) => {
            const name = String(cat.name || '').trim();
            if (!name) return;
            const key = name.toLowerCase();
            if (seen.has(key)) return;
            seen.add(key);
            opts.push({
              value: name,
              label: name,
              id: String(cat.id || ''),
              sub: typeof cat.itemCount === 'number' ? `${cat.itemCount} sản phẩm` : ''
            });
          });
          if (currentVal && !seen.has(currentVal.toLowerCase())) {
            opts.unshift({
              value: currentVal,
              label: currentVal,
              id: String(record?.categoryId || ''),
              sub: 'Danh mục hiện tại'
            });
          }
          return opts;
        }
        if (field.type === 'restaurant-select') {
          const seen = new Set();
          const opts = [];
          (data.restaurants || []).forEach((res) => {
            const name = String(res.name || '').trim();
            if (!name) return;
            const key = name.toLowerCase();
            if (seen.has(key)) return;
            seen.add(key);
            opts.push({
              value: name,
              label: name,
              id: String(res.id || ''),
              address: String(res.address || '').trim(),
              sub: String(res.address || '').trim()
            });
          });
          if (currentVal && !seen.has(currentVal.toLowerCase())) {
            opts.unshift({
              value: currentVal,
              label: currentVal,
              id: String(record?.restaurantId || ''),
              address: String(record?.address || '').trim(),
              sub: String(record?.address || 'Nhà hàng hiện tại').trim()
            });
          }
          return opts;
        }
        if (field.type === 'role-select') {
          const roles = ['Quản trị viên', 'Khách hàng', 'Chủ nhà hàng', 'Tài xế', 'Nhân viên hỗ trợ'];
          return roles.map((r) => ({ value: r, label: r, id: '' }));
        }
        return (schema.statusOptions || []).map((st) => ({ value: st, label: st, id: '' }));
      }

      function openForm(record) {
        closeRdDropdown();
        const collection = sections[activeSection].collection;
        const schema = schemas[collection];
        editingId = record ? record.id : null;
        document.getElementById('save-button').disabled = false;
        const headIconEl = document.getElementById('dialog-head-icon');
        if (headIconEl) {
          headIconEl.innerHTML = record
            ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4Z"/></svg>'
            : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="M5 12h14"/></svg>';
        }
        document.getElementById('dialog-title').textContent = `${record ? 'Chỉnh sửa' : 'Thêm'} ${schema.singular}`;
        document.getElementById('dialog-description').textContent = record ? 'Cập nhật thông tin bên dưới.' : 'Điền thông tin để thêm dữ liệu mới.';
        document.getElementById('save-button').textContent = record ? 'Lưu thay đổi' : 'Thêm mới';
        const fullWidthKeys = new Set(['name', 'address', 'description', 'email', 'url', 'image']);
        const customSelectTypes = new Set(['status', 'category-select', 'restaurant-select', 'role-select']);
        const pendingRdSelectConfigs = [];

        document.getElementById('form-fields').innerHTML = schema.fields.map((field) => {
          const value = record
            ? (field.key === 'image'
              ? record.image || ''
              : (field.key === 'phone' && record.phone === 'Chưa cập nhật' ? '' : record[field.key] ?? ''))
            : (field.type === 'status' ? schema.statusOptions[0] : (field.type === 'role-select' ? 'Khách hàng' : ''));
          const required = field.required ? 'required' : '';
          const spanClass = (fullWidthKeys.has(field.key) || schema.fields.length === 1) ? ' field-span-full' : '';
          if (customSelectTypes.has(field.type)) {
            const options = buildRdSelectOptions(field, schema, record);
            const matchedOpt = options.find((o) => o.value.toLowerCase() === String(value || '').toLowerCase());
            const actualValue = matchedOpt ? matchedOpt.value : String(value || '');
            const displayLabel = matchedOpt ? matchedOpt.label : (actualValue || field.placeholder || `Chọn ${field.label.toLowerCase()}`);
            const isPlaceholder = !actualValue;
            const selectedId = matchedOpt?.id || (field.key === 'category' ? String(record?.categoryId || '') : field.key === 'restaurant' ? String(record?.restaurantId || '') : '');
            const searchable = field.type === 'category-select' || field.type === 'restaurant-select';
            const searchPlaceholder = field.type === 'category-select'
              ? 'Tìm nhanh danh mục...'
              : field.type === 'restaurant-select'
                ? 'Tìm tên nhà hàng, chi nhánh, địa chỉ...'
                : 'Tìm nhanh...';
            pendingRdSelectConfigs.push({ key: field.key, options });

            return `<div class="field${spanClass}">
              <label for="field-${field.key}-trigger">${escapeHtml(field.label)}</label>
              <div class="rd-custom-select" data-field-key="${escapeHtml(field.key)}" data-searchable="${searchable ? '1' : '0'}" data-search-placeholder="${escapeHtml(searchPlaceholder)}">
                <input class="rd-select-native-input" id="field-${field.key}" name="${field.key}" type="text" value="${escapeHtml(actualValue)}" data-selected-id="${escapeHtml(selectedId)}" autocomplete="off" tabindex="-1" ${required}>
                <button type="button" class="rd-select-trigger${isPlaceholder ? ' is-placeholder' : ''}" id="field-${field.key}-trigger" aria-haspopup="listbox" aria-expanded="false">
                  <span class="rd-select-trigger-content">
                    <span class="rd-select-lead-icon" aria-hidden="true">${getRdLeadIconSvg(field.type)}</span>
                    <span class="rd-select-value">${escapeHtml(displayLabel)}</span>
                  </span>
                  <span class="rd-select-chevron" aria-hidden="true">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                  </span>
                </button>
              </div>
            </div>`;
          }
          if (field.type === 'image') {
            return `<div class="field image-field field-span-full">
              <div class="rd-media-card">
                <div class="rd-media-inputs">
                  <label for="field-image">URL ảnh món ăn</label>
                  <input id="field-image" name="image" type="text" maxlength="500" value="${escapeHtml(value)}" placeholder="https://..." autocomplete="off" required>
                  <div class="image-upload">
                    <label for="field-image-file">Hoặc tải ảnh từ thiết bị</label>
                    <input id="field-image-file" type="file" accept="image/jpeg,image/png,image/webp">
                    <span class="image-upload-hint">Hỗ trợ JPG, PNG, WebP; tối đa 5 MB. Ảnh tải lên sẽ thay URL hiện tại.</span>
                  </div>
                </div>
                <div class="rd-media-preview-wrap">
                  <img class="image-preview" id="image-preview" alt="Xem trước ảnh món ăn" ${value ? `src="${escapeHtml(value)}"` : 'hidden'}>
                  <span style="font-size:12px;color:#94a3b8;font-weight:600;padding:12px;text-align:center;display:flex;flex-direction:column;align-items:center;gap:6px;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#cbd5e1" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3" ry="3"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                    Chưa có ảnh xem trước
                  </span>
                </div>
              </div>
            </div>`;
          }
          if (field.type === 'textarea') {
            return `<div class="field${spanClass}"><label for="field-${field.key}">${escapeHtml(field.label)}</label><textarea id="field-${field.key}" name="${field.key}" rows="${field.rows || 4}" placeholder="${escapeHtml(field.placeholder || '')}" ${required} style="min-height:110px; padding:10px 12px; line-height:1.5; resize:vertical;">${escapeHtml(value)}</textarea></div>`;
          }
          const type = field.type || 'text';
          const numericAttributes = type === 'number' ? `min="${field.min ?? 0}" step="1"` : '';
          const placeholderAttr = field.placeholder ? `placeholder="${escapeHtml(field.placeholder)}"` : '';
          return `<div class="field${spanClass}"><label for="field-${field.key}">${escapeHtml(field.label)}</label><input id="field-${field.key}" name="${field.key}" type="${type}" value="${escapeHtml(value)}" ${placeholderAttr} ${numericAttributes} autocomplete="off" ${required}></div>`;
        }).join('');

        pendingRdSelectConfigs.forEach(({ key, options }) => {
          const wrapEl = dialog.querySelector(`.rd-custom-select[data-field-key="${key}"]`);
          if (!wrapEl) return;
          wrapEl._rdOptions = options;
          const triggerBtn = wrapEl.querySelector('.rd-select-trigger');
          const nativeInput = wrapEl.querySelector('.rd-select-native-input');
          triggerBtn?.addEventListener('click', () => openRdDropdown(wrapEl));
          triggerBtn?.addEventListener('keydown', (ev) => {
            if (ev.key === 'ArrowDown' || ev.key === 'Enter' || ev.key === ' ') {
              ev.preventDefault();
              openRdDropdown(wrapEl);
            }
          });
          nativeInput?.addEventListener('invalid', () => {
            triggerBtn?.scrollIntoView({ block: 'nearest' });
          });
        });

        const addrFieldEl = document.getElementById('field-address');
        if (addrFieldEl) {
          addrFieldEl.dataset.autoFilled = (!record || !String(record.address || '').trim()) ? '1' : '0';
          addrFieldEl.addEventListener('input', () => {
            addrFieldEl.dataset.autoFilled = '0';
          });
        }

        if (collection === 'products') {
          const sizes = Array.isArray(record?.sizes) ? record.sizes : (record?.options?.sizes || []);
          const toppings = Array.isArray(record?.toppings) ? record.toppings : (record?.options?.toppings || []);
          const attributes = Array.isArray(record?.attributes) ? record.attributes : (record?.options?.attributes || []);
          const rawGallery = Array.isArray(record?.gallery) ? record.gallery : [];
          const primaryVal = String(record?.image || '').trim();
          const extraGallery = rawGallery.filter((u) => String(u || '').trim() && String(u).trim() !== primaryVal);

          const buildGalleryRowHtml = (urlVal = '') => {
            const safePreview = urlVal && isSafeAdminMediaUrl(urlVal) ? resolveAdminMediaUrl(urlVal) : '';
            return `
              <div class="gallery-form-row">
                <img class="gallery-thumb-mini" src="${escapeHtml(safePreview || '')}" alt="" ${safePreview ? '' : 'style="visibility:hidden;"'} onerror="this.style.visibility='hidden'">
                <input type="text" class="gallery-url-input" placeholder="https://... hoặc /uploads/..." value="${escapeHtml(urlVal)}">
                <button type="button" class="gallery-primary-btn" title="Đặt làm ảnh chính">Đặt chính</button>
                <button type="button" class="topping-del-btn" title="Xóa ảnh phụ" onclick="this.closest('.gallery-form-row').remove()">✕</button>
              </div>
            `;
          };

          const optionsHtml = `
            <div class="options-master-box" style="margin-top:14px; display:grid; gap:12px;">
              <!-- 0. Bộ sưu tập nhiều ảnh món ăn -->
              <div class="toppings-editor-box" style="border-color:#fed7aa; background:#fffaf5;">
                <div class="toppings-editor-header" style="flex-wrap:wrap; gap:6px;">
                  <strong style="color:#c2410c;display:inline-flex;align-items:center;gap:6px;">${ffIcon('image', 15)} Ảnh Phụ Món Ăn (Bộ sưu tập 2-3+ ảnh)</strong>
                  <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                    <label class="btn-add-topping" style="margin:0; cursor:pointer; display:inline-flex; align-items:center; gap:4px;">
                      <span>+ Tải từ máy</span>
                      <input type="file" id="field-gallery-files" accept="image/jpeg,image/png,image/webp" multiple style="display:none;">
                    </label>
                    <button type="button" class="btn-add-topping" id="btn-add-gallery-row">+ Thêm URL</button>
                  </div>
                </div>
                <p class="toppings-editor-sub">Thêm nhiều góc chụp hoặc ảnh chi tiết món ăn (hiển thị dạng gallery trượt ở trang Chi tiết món).</p>
                <div class="toppings-rows-list" id="gallery-rows-container">
                  ${extraGallery.map((gUrl) => buildGalleryRowHtml(gUrl)).join('')}
                </div>
              </div>

              <!-- 1. Quản lý Size -->
              <div class="toppings-editor-box" style="border-color:#bfdbfe; background:#eff6ff;">
                <div class="toppings-editor-header">
                  <strong style="color:#1d4ed8;display:inline-flex;align-items:center;gap:6px;">${ffIcon('ruler', 15)} 1. Kích Cỡ / Khẩu Phần (Biến thể Size)</strong>
                  <button type="button" class="btn-add-topping" id="btn-add-size-row" style="border-color:#2563eb; color:#2563eb;">+ Thêm Size</button>
                </div>
                <p class="toppings-editor-sub">Khách sẽ chọn 1 size khi đặt món (giá cộng thêm sẽ tính vào đơn giá).</p>
                <div class="toppings-rows-list" id="sizes-rows-container">
                  ${sizes.map((s, idx) => `
                    <div class="size-form-row" style="display:grid; grid-template-columns:1fr 110px 32px; gap:6px; align-items:center;">
                      <input type="text" class="size-name-input" placeholder="Tên kích cỡ (vd: Size L (700ml))" value="${escapeHtml(s.name || '')}" required>
                      <div class="topping-price-wrap">
                        <input type="number" class="size-price-input" placeholder="Giá thêm" value="${Number(s.price) || 0}" min="0" step="1000" required>
                        <span>đ</span>
                      </div>
                      <button type="button" class="topping-del-btn" title="Xóa kích cỡ" onclick="this.closest('.size-form-row').remove()">✕</button>
                    </div>
                  `).join('')}
                </div>
              </div>

              <!-- 2. Quản lý Topping -->
              <div class="toppings-editor-box">
                <div class="toppings-editor-header">
                  <strong style="display:inline-flex;align-items:center;gap:6px;">${ffIcon('sparkles', 15)} 2. Món Ăn Kèm / Topping (Tùy chọn)</strong>
                  <button type="button" class="btn-add-topping" id="btn-add-topping-row">+ Thêm Topping</button>
                </div>
                <p class="toppings-editor-sub">Khách hàng có thể chọn nhiều món ăn kèm hoặc topping này.</p>
                <div class="toppings-rows-list" id="toppings-rows-container">
                  ${toppings.map((t) => `
                    <div class="topping-form-row" style="display:grid; grid-template-columns:1fr 110px 32px; gap:6px; align-items:center;">
                      <input type="text" class="topping-name-input" placeholder="Tên topping (vd: Thêm phô mai)" value="${escapeHtml(t.name || '')}" required>
                      <div class="topping-price-wrap">
                        <input type="number" class="topping-price-input" placeholder="Giá" value="${Number(t.price) || 0}" min="0" step="1000" required>
                        <span>đ</span>
                      </div>
                      <button type="button" class="topping-del-btn" title="Xóa topping" onclick="this.closest('.topping-form-row').remove()">✕</button>
                    </div>
                  `).join('')}
                </div>
              </div>

              <!-- 3. Quản lý Khẩu vị / Thuộc tính -->
              <div class="toppings-editor-box" style="border-color:#bbf7d0; background:#f0fdf4;">
                <div class="toppings-editor-header">
                  <strong style="color:#15803d;display:inline-flex;align-items:center;gap:6px;">${ffIcon('sliders', 15)} 3. Khẩu Vị / Thuộc Tính Tùy Chọn</strong>
                  <button type="button" class="btn-add-topping" id="btn-add-attr-row" style="border-color:#16a34a; color:#16a34a;">+ Thêm Khẩu Vị</button>
                </div>
                <p class="toppings-editor-sub">Ví dụ: Mức độ cay, Lượng đường, Đá, Đế bánh... Các lựa chọn cách nhau bằng dấu phẩy.</p>
                <div class="toppings-rows-list" id="attrs-rows-container">
                  ${attributes.map((a) => {
                    const optStr = Array.isArray(a.options) ? a.options.join(', ') : (a.options || '');
                    return `
                      <div class="attr-form-row" style="display:grid; grid-template-columns:130px 1fr 32px; gap:6px; align-items:center;">
                        <input type="text" class="attr-name-input" placeholder="Tên nhóm (vd: Độ cay)" value="${escapeHtml(a.name || '')}" required>
                        <input type="text" class="attr-opts-input" placeholder="Các lựa chọn (vd: Không cay, Cay vừa)" value="${escapeHtml(optStr)}" required>
                        <button type="button" class="topping-del-btn" title="Xóa khẩu vị" onclick="this.closest('.attr-form-row').remove()">✕</button>
                      </div>
                    `;
                  }).join('')}
                </div>
              </div>
            </div>
          `;
          document.getElementById('form-fields').insertAdjacentHTML('beforeend', optionsHtml);

          // Sự kiện thêm Size
          document.getElementById('btn-add-size-row')?.addEventListener('click', () => {
            const container = document.getElementById('sizes-rows-container');
            if (!container) return;
            const newRow = document.createElement('div');
            newRow.className = 'size-form-row';
            newRow.style = 'display:grid; grid-template-columns:1fr 110px 32px; gap:6px; align-items:center;';
            newRow.innerHTML = `
              <input type="text" class="size-name-input" placeholder="Tên size (vd: Size Lớn)" value="" required>
              <div class="topping-price-wrap">
                <input type="number" class="size-price-input" placeholder="Giá thêm" value="10000" min="0" step="1000" required>
                <span>đ</span>
              </div>
              <button type="button" class="topping-del-btn" title="Xóa" onclick="this.closest('.size-form-row').remove()">✕</button>
            `;
            container.appendChild(newRow);
            newRow.querySelector('.size-name-input')?.focus();
          });

          // Sự kiện thêm Topping
          document.getElementById('btn-add-topping-row')?.addEventListener('click', () => {
            const container = document.getElementById('toppings-rows-container');
            if (!container) return;
            const newRow = document.createElement('div');
            newRow.className = 'topping-form-row';
            newRow.style = 'display:grid; grid-template-columns:1fr 110px 32px; gap:6px; align-items:center;';
            newRow.innerHTML = `
              <input type="text" class="topping-name-input" placeholder="Tên topping (vd: Trân châu...)" value="" required>
              <div class="topping-price-wrap">
                <input type="number" class="topping-price-input" placeholder="Giá" value="10000" min="0" step="1000" required>
                <span>đ</span>
              </div>
              <button type="button" class="topping-del-btn" title="Xóa" onclick="this.closest('.topping-form-row').remove()">✕</button>
            `;
            container.appendChild(newRow);
            newRow.querySelector('.topping-name-input')?.focus();
          });

          // Sự kiện thêm Khẩu vị
          document.getElementById('btn-add-attr-row')?.addEventListener('click', () => {
            const container = document.getElementById('attrs-rows-container');
            if (!container) return;
            const newRow = document.createElement('div');
            newRow.className = 'attr-form-row';
            newRow.style = 'display:grid; grid-template-columns:130px 1fr 32px; gap:6px; align-items:center;';
            newRow.innerHTML = `
              <input type="text" class="attr-name-input" placeholder="Tên nhóm (vd: Độ cay)" value="" required>
              <input type="text" class="attr-opts-input" placeholder="Các lựa chọn (vd: Không cay, Cay vừa)" value="" required>
              <button type="button" class="topping-del-btn" title="Xóa" onclick="this.closest('.attr-form-row').remove()">✕</button>
            `;
            container.appendChild(newRow);
            newRow.querySelector('.attr-name-input')?.focus();
          });

          // Sự kiện Bộ sưu tập ảnh phụ (Thêm URL, Tải nhiều ảnh từ máy, Preview & Đặt chính)
          const galleryContainer = document.getElementById('gallery-rows-container');
          const bindGalleryRow = (row) => {
            if (!row) return;
            const urlInp = row.querySelector('.gallery-url-input');
            const thumb = row.querySelector('.gallery-thumb-mini');
            const setPrimaryBtn = row.querySelector('.gallery-primary-btn');
            urlInp?.addEventListener('input', () => {
              const v = urlInp.value.trim();
              if (thumb) {
                if (v && isSafeAdminMediaUrl(v)) {
                  thumb.src = resolveAdminMediaUrl(v);
                  thumb.style.visibility = 'visible';
                } else {
                  thumb.style.visibility = 'hidden';
                }
              }
            });
            setPrimaryBtn?.addEventListener('click', () => {
              const mainUrlEl = document.getElementById('field-image');
              const mainPrevEl = document.getElementById('image-preview');
              const subUrl = urlInp?.value.trim() || '';
              if (!mainUrlEl || !subUrl) return;
              const oldMain = mainUrlEl.value.trim();
              mainUrlEl.value = subUrl;
              if (mainPrevEl) {
                mainPrevEl.src = resolveAdminMediaUrl(subUrl);
                mainPrevEl.hidden = false;
                mainPrevEl.classList.remove('image-preview-error');
              }
              if (oldMain && oldMain !== subUrl) {
                urlInp.value = oldMain;
                urlInp.dispatchEvent(new Event('input'));
              } else {
                row.remove();
              }
              showToast('Đã đặt làm ảnh chính cho món ăn.');
            });
          };
          galleryContainer?.querySelectorAll('.gallery-form-row').forEach(bindGalleryRow);

          document.getElementById('btn-add-gallery-row')?.addEventListener('click', () => {
            if (!galleryContainer) return;
            const wrapper = document.createElement('div');
            wrapper.innerHTML = buildGalleryRowHtml('');
            const row = wrapper.firstElementChild;
            galleryContainer.appendChild(row);
            bindGalleryRow(row);
            row.querySelector('.gallery-url-input')?.focus();
          });

          document.getElementById('field-gallery-files')?.addEventListener('change', async (ev) => {
            const files = Array.from(ev.target.files || []);
            if (!files.length || !galleryContainer) return;
            for (const f of files) {
              if (f.size > 5 * 1024 * 1024) {
                showToast(`Ảnh ${f.name} vượt quá 5 MB.`, true);
                continue;
              }
              if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) {
                showToast(`Ảnh ${f.name} phải là JPG, PNG hoặc WebP.`, true);
                continue;
              }
              const fd = new FormData();
              fd.append('action', 'upload_image');
              fd.append('image', f);
              try {
                const resp = await fetch('api.php', { method: 'POST', body: fd });
                const resJson = await resp.json();
                const uploadedUrl = resJson?.data?.relative_url || resJson?.data?.url;
                if (resp.ok && resJson?.success && uploadedUrl) {
                  const wrapper = document.createElement('div');
                  wrapper.innerHTML = buildGalleryRowHtml(uploadedUrl);
                  const row = wrapper.firstElementChild;
                  galleryContainer.appendChild(row);
                  bindGalleryRow(row);
                  showToast(`Đã tải lên ${f.name}`);
                } else {
                  showToast(resJson?.message || `Không thể tải lên ${f.name}`, true);
                }
              } catch (err) {
                showToast(`Lỗi tải ${f.name}: ${err.message}`, true);
              }
            }
            ev.target.value = '';
          });
        }

        dialog.showModal();
        const imageUrlInput = document.getElementById('field-image');
        const imageFileInput = document.getElementById('field-image-file');
        const imagePreview = document.getElementById('image-preview');
        if (imagePreviewObjectUrl) {
          URL.revokeObjectURL(imagePreviewObjectUrl);
          imagePreviewObjectUrl = null;
        }
        if (imageUrlInput && imagePreview) {
          imageUrlInput.addEventListener('input', () => {
            if (imageFileInput?.files?.length) imageFileInput.value = '';
            imageUrlInput.required = true;
            if (imagePreviewObjectUrl) {
              URL.revokeObjectURL(imagePreviewObjectUrl);
              imagePreviewObjectUrl = null;
            }
            imagePreview.src = imageUrlInput.value.trim();
            imagePreview.hidden = !imageUrlInput.value.trim();
            imagePreview.classList.remove('image-preview-error');
          });
          imagePreview.addEventListener('error', () => {
            imagePreview.hidden = true;
            imagePreview.classList.add('image-preview-error');
          });
        }
        if (imageFileInput && imagePreview) {
          imageFileInput.addEventListener('change', () => {
            const file = imageFileInput.files?.[0];
            if (!file) {
              imageUrlInput.required = true;
              return;
            }
            imageUrlInput.required = false;
            if (imagePreviewObjectUrl) URL.revokeObjectURL(imagePreviewObjectUrl);
            imagePreviewObjectUrl = URL.createObjectURL(file);
            imagePreview.src = imagePreviewObjectUrl;
            imagePreview.hidden = false;
            imagePreview.classList.remove('image-preview-error');
          });
        }
        const firstFocusable = dialog.querySelector('input:not([type="hidden"]):not(.rd-select-native-input), textarea, .rd-select-trigger, select');
        if (firstFocusable) firstFocusable.focus();
      }

      function closeDialog() {
        closeRdDropdown();
        dialog.close();
        form.reset();
        editingId = null;
        document.getElementById('save-button').disabled = false;
        document.getElementById('dialog-close').disabled = false;
        document.getElementById('dialog-cancel').disabled = false;
        if (imagePreviewObjectUrl) {
          URL.revokeObjectURL(imagePreviewObjectUrl);
          imagePreviewObjectUrl = null;
        }
      }

      document.getElementById('navigation').addEventListener('click', (event) => {
        const button = event.target.closest('[data-section]');
        if (!button) return;
        activeSection = button.dataset.section;
        persistAdminSection(activeSection);
        if (activeSection === 'orders') {
          unreadOrdersBadgeCount = 0;
          updateOrdersNavBadge();
        }
        currentPage = 1;
        searchTerm = '';
        statusFilter = '';
        document.getElementById('search-input').value = '';
        document.querySelectorAll('.nav-item').forEach((item) => {
          item.classList.toggle('active', item === button);
          if (item === button) item.setAttribute('aria-current', 'page');
          else item.removeAttribute('aria-current');
        });
        renderSection();
        closeMobileMenu();
      });

      notifBellBtn?.addEventListener('click', (event) => {
        event.stopPropagation();
        toggleNotifDropdown();
      });

      notifMarkAllBtn?.addEventListener('click', (event) => {
        event.stopPropagation();
        markAllAdminNotificationsRead();
      });

      document.addEventListener('click', (event) => {
        const wrapper = document.getElementById('notif-wrapper');
        if (wrapper && !wrapper.contains(event.target)) {
          closeNotifDropdown();
        }
      });

      document.getElementById('search-form').addEventListener('submit', (event) => {
        event.preventDefault();
        if (activeSection === 'messages' || activeSection === 'ai-bot' || activeSection === 'bestseller' || activeSection === 'banners' || activeSection === 'footer-settings' || activeSection === 'membership' || activeSection === 'vouchers') return;
        if (activeSection === 'reviews') {
          reviewSearchTerm = document.getElementById('search-input').value.trim().toLocaleLowerCase('vi');
          renderOrderReviews(renderedReviews);
          return;
        }
        searchTerm = document.getElementById('search-input').value.trim().toLocaleLowerCase('vi');
        currentPage = 1;
        renderTable();
      });
      document.getElementById('search-input').addEventListener('input', (event) => {
        if (activeSection === 'reviews') {
          reviewSearchTerm = event.target.value.trim().toLocaleLowerCase('vi');
          renderOrderReviews(renderedReviews);
          return;
        }
        if (!event.target.value && activeSection !== 'messages' && activeSection !== 'ai-bot' && activeSection !== 'bestseller' && activeSection !== 'banners' && activeSection !== 'footer-settings' && activeSection !== 'membership') {
          searchTerm = '';
          currentPage = 1;
          renderTable();
        }
      });
      filterSelect.addEventListener('change', () => {
        statusFilter = filterSelect.value;
        currentPage = 1;
        renderTable();
      });
      document.getElementById('add-button').addEventListener('click', () => {
        if (sections[activeSection].collection === 'orders') {
          showToast('Đơn hàng chỉ được tạo bởi khách hàng qua quy trình đặt hàng.', true);
          return;
        }
        openForm(null);
      });
      function closeOrderStatusMenus(restoreFocus = false) {
        document.querySelectorAll('body > .order-status-menu').forEach((menu) => {
          menu.setAttribute('hidden', '');
          const owner = menu._ownerPicker;
          if (owner && owner.isConnected) {
            owner.appendChild(menu);
          } else {
            menu.remove();
          }
        });
        document.querySelectorAll('.order-status-picker.is-open').forEach((picker) => {
          picker.classList.remove('is-open');
          const menu = picker._portalMenu || picker.querySelector('.order-status-menu');
          menu?.setAttribute('hidden', '');
          const trigger = picker.querySelector('[data-status-menu-toggle]');
          trigger?.setAttribute('aria-expanded', 'false');
          if (restoreFocus) trigger?.focus({ preventScroll: true });
        });
      }

      function openOrderStatusMenu(picker, trigger) {
        const menu = picker._portalMenu || picker.querySelector('.order-status-menu');
        if (!menu) return;
        menu._ownerPicker = picker;
        picker._portalMenu = menu;
        if (menu.parentElement !== document.body) {
          document.body.appendChild(menu);
        }
        menu.removeAttribute('hidden');
        picker.classList.add('is-open');
        trigger.setAttribute('aria-expanded', 'true');

        const triggerRect = trigger.getBoundingClientRect();
        const menuWidth = Math.min(Math.max(triggerRect.width, 184), window.innerWidth - 16);
        menu.style.minWidth = `${menuWidth}px`;
        menu.style.width = `${menuWidth}px`;
        const menuHeight = menu.offsetHeight;
        const left = Math.max(8, Math.min(triggerRect.left, window.innerWidth - menuWidth - 8));
        const opensAbove = window.innerHeight - triggerRect.bottom < menuHeight + 8
          && triggerRect.top > menuHeight + 8;
        menu.style.left = `${left}px`;
        menu.style.top = `${Math.max(8, opensAbove ? triggerRect.top - menuHeight - 7 : triggerRect.bottom + 7)}px`;
        menu.querySelector('[aria-selected="true"]')?.focus({ preventScroll: true });
      }

      document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        const trigger = target?.closest('[data-status-menu-toggle]');
        if (!trigger) return;
        event.preventDefault();
        event.stopPropagation();
        const picker = trigger.closest('.order-status-picker');
        const wasOpen = picker?.classList.contains('is-open');
        closeOrderStatusMenus();
        if (picker && !wasOpen) openOrderStatusMenu(picker, trigger);
      }, true);

      document.addEventListener('click', (event) => {
        const option = event.target.closest('.order-status-menu [data-status-choice]');
        if (option) {
          event.preventDefault();
          if (option.disabled || option.getAttribute('aria-disabled') === 'true') return;
          const menu = option.closest('.order-status-menu');
          const picker = menu?._ownerPicker || option.closest('.order-status-picker');
          const select = picker?.querySelector('select[data-action="change-status"]');
          const nextStatus = option.dataset.statusValue;
          closeOrderStatusMenus();
          if (!select || !nextStatus || select.value === nextStatus) return;
          select.value = nextStatus;
          select.dispatchEvent(new Event('change', { bubbles: true }));
          return;
        }
        if (!event.target.closest('.order-status-picker') && !event.target.closest('.order-status-menu')) {
          closeOrderStatusMenus();
        }
      });
      document.addEventListener('focusin', (event) => {
        const openPicker = document.querySelector('.order-status-picker.is-open');
        const openMenu = openPicker?._portalMenu;
        if (openPicker && !openPicker.contains(event.target) && !(openMenu && openMenu.contains(event.target))) {
          closeOrderStatusMenus();
        }
      });
      document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeOrderStatusMenus(true);
        const target = event.target instanceof Element ? event.target : null;
        if (event.key === 'ArrowDown' && target?.closest('[data-status-menu-toggle]')) {
          event.preventDefault();
          target.click();
          return;
        }
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
          const option = target?.closest('[data-status-choice]');
          if (!option) return;
          const options = [...option.closest('.order-status-menu').querySelectorAll('[data-status-choice]')];
          const nextIndex = Math.max(0, Math.min(options.length - 1, options.indexOf(option) + (event.key === 'ArrowDown' ? 1 : -1)));
          event.preventDefault();
          options[nextIndex]?.focus({ preventScroll: true });
        }
      });
      window.addEventListener('scroll', (event) => {
        if (event.target instanceof Element && event.target.closest('.order-status-menu')) return;
        closeOrderStatusMenus();
      }, true);

      tableBody.addEventListener('change', async (event) => {
        const shipperSelect = event.target.closest('select[data-action="assign-shipper"]');
        if (shipperSelect) {
          const record = data.orders.find((item) => String(item.id) === String(shipperSelect.dataset.id));
          if (!record) return;
          const previousShipperId = record.shipperId ? String(record.shipperId) : '';
          const nextShipperId = shipperSelect.value;
          if (nextShipperId === previousShipperId) return;
          shipperSelect.disabled = true;
          try {
            const response = await fetch('api.php', {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
              body: JSON.stringify({
                action: 'assign_shipper',
                orderCode: String(record.orderNo || record.id).replace(/^#/, ''),
                shipperId: nextShipperId ? Number(nextShipperId) : 0
              })
            });
            const contentType = response.headers.get('content-type') || '';
            if (!contentType.includes('application/json')) {
              throw new Error(response.status === 401
                ? 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'
                : 'Máy chủ không trả về phản hồi JSON. Vui lòng tải lại trang hoặc kiểm tra nhật ký máy chủ.');
            }
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Không thể phân công tài xế.');
            record.shipperId = result.data.shipperId;
            record.shipperName = result.data.shipperName;
            record.shipperPhone = result.data.shipperPhone;
            try {
              const channel = new BroadcastChannel('fastfood_realtime');
              channel.postMessage({
                type: 'order:updated',
                data: {
                  id: String(record.orderNo || record.id).replace(/^#/, ''),
                  orderCode: String(record.orderNo || record.id).replace(/^#/, ''),
                  shipperId: result.data.shipperId,
                  shipperName: result.data.shipperName,
                  shipperPhone: result.data.shipperPhone
                }
              });
              channel.close();
            } catch (error) {
              console.warn('[Shipper assignment broadcast]', error);
            }
            renderTable();
            showToast(result.message || 'Đã cập nhật tài xế giao hàng.');
          } catch (error) {
            shipperSelect.value = previousShipperId;
            showToast(error.message || 'Không thể phân công tài xế.', true);
          } finally {
            shipperSelect.disabled = false;
          }
          return;
        }

        const select = event.target.closest('select[data-action="change-status"]');
        if (!select) return;
        const collection = sections[activeSection].collection;
        const record = data[collection].find((item) => String(item.id) === String(select.dataset.id));
        if (!record) return;
        const picker = select.closest('.order-status-picker');
        const trigger = picker?.querySelector('[data-status-menu-toggle]');
        const prevStatus = record.status;
        const nextStatus = select.value;
        if (nextStatus === prevStatus) return;
        if (isTerminalOrderStatus(prevStatus) || orderStatusRank(nextStatus) < orderStatusRank(prevStatus)) {
          select.value = prevStatus;
          updateOrderStatusPicker(picker, prevStatus);
          showToast('Không thể chuyển ngược lại trạng thái trước đó.', true);
          return;
        }

        record.status = nextStatus;
        select.className = `status-badge status-select ${statusClass(nextStatus)}`;
        select.disabled = true;
        if (trigger) trigger.disabled = true;
        updateOrderStatusPicker(picker, nextStatus);
        try {
          const ok = await persist(collection, 'save', record);
          if (!ok) {
            record.status = prevStatus;
            select.value = prevStatus;
            select.className = `status-badge status-select ${statusClass(prevStatus)}`;
            updateOrderStatusPicker(picker, prevStatus);
            saveRealtimeSnapshot();
            return;
          }
          renderAll();
          showToast(`Đã cập nhật trạng thái thành "${nextStatus}".`);
        } finally {
          select.disabled = false;
          if (trigger) trigger.disabled = false;
        }
      });

      async function handleTableActionClick(event) {
        const button = event.target.closest('[data-action]');
        if (!button) return;
        const collection = sections[activeSection].collection;
        if (collection === 'orders' && button.dataset.action === 'delete') {
          showToast('Không thể xóa đơn hàng tại đây; hãy cập nhật trạng thái để giữ đồng bộ.', true);
          return;
        }
        const record = data[collection].find((item) => String(item.id) === String(button.dataset.id));
        if (!record) return;
        if (button.dataset.action === 'detail') {
          openDetailModal(collection, record);
          return;
        }
        if (button.dataset.action === 'edit') {
          openForm(record);
          return;
        }
        if (button.dataset.action !== 'delete') return;
        if (window.confirm(`Bạn có chắc muốn xóa ${schemas[collection].singular} này không?`)) {
          const previous = data[collection];
          data[collection] = previous.filter((item) => String(item.id) !== String(record.id));
          if (!await persist(collection, 'delete', record)) {
            data[collection] = previous;
            return;
          }
          renderAll();
          showToast(`Đã xóa ${schemas[collection].singular}.`);
        }
      }
      tableBody.addEventListener('click', handleTableActionClick);
      categoriesCardsGrid?.addEventListener('click', handleTableActionClick);
      document.getElementById('pagination').addEventListener('click', (event) => {
        const button = event.target.closest('[data-page]');
        if (!button || button.disabled) return;
        currentPage = Number(button.dataset.page);
        renderTable();
      });
      form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!form.reportValidity()) return;
        const collection = sections[activeSection].collection;
        const schema = schemas[collection];
        const wasEditing = Boolean(editingId);
        const saveButton = document.getElementById('save-button');
        const originalButtonText = saveButton.textContent;
        const selectedImage = collection === 'products' ? document.getElementById('field-image-file')?.files?.[0] : null;
        saveButton.disabled = true;
        document.getElementById('dialog-close').disabled = true;
        document.getElementById('dialog-cancel').disabled = true;
        try {
          if (selectedImage) {
            if (selectedImage.size > 5 * 1024 * 1024) throw new Error('Ảnh vượt quá dung lượng tối đa 5 MB.');
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(selectedImage.type)) {
              throw new Error('Vui lòng chọn ảnh JPG, PNG hoặc WebP.');
            }
            saveButton.textContent = 'Đang tải ảnh...';
            const uploadFd = new FormData();
            uploadFd.append('action', 'upload_image');
            uploadFd.append('image', selectedImage);
            const uploadResponse = await fetch('api.php', {
              method: 'POST',
              body: uploadFd
            });
            const uploadResult = await uploadResponse.json();
            if (!uploadResponse.ok || !uploadResult.success || !uploadResult.data?.url) {
              throw new Error(uploadResult.message || 'Không thể tải ảnh lên máy chủ.');
            }
            document.getElementById('field-image').value = uploadResult.data.url;
            saveButton.textContent = originalButtonText;
          }

          const values = Object.fromEntries(new FormData(form).entries());
          if (collection === 'products') {
            const catInputEl = document.getElementById('field-category');
            const resInputEl = document.getElementById('field-restaurant');
            const matchedCategories = (data.categories || []).filter((category) => String(category.name || '').toLowerCase() === String(values.category || '').toLowerCase());
            matchedCategories.sort((a, b) => (Number(b.id) >= 30 ? 1 : 0) - (Number(a.id) >= 30 ? 1 : 0));
            const selectedCategory = matchedCategories[0];
            const existingProduct = editingId
              ? (data.products || []).find((product) => String(product.id) === String(editingId))
              : null;
            const selectedCategoryId = String(catInputEl?.dataset?.selectedId || selectedCategory?.id || existingProduct?.categoryId || '30').replace(/^cat-/, '');
            values.categoryId = Number(selectedCategoryId) || 1;

            const selectedRestaurant = (data.restaurants || []).find((res) => String(res.name || '').toLowerCase() === String(values.restaurant || '').toLowerCase());
            const selectedRestaurantId = String(resInputEl?.dataset?.selectedId || selectedRestaurant?.id || existingProduct?.restaurantId || '1').replace(/^res-/, '');
            values.restaurantId = Number(selectedRestaurantId) || 1;

            // 1. Thu thập Sizes
            const sizeRows = dialog.querySelectorAll('.size-form-row');
            const sizes = [];
            sizeRows.forEach((row, sIdx) => {
              const name = row.querySelector('.size-name-input')?.value.trim();
              const price = Number(row.querySelector('.size-price-input')?.value) || 0;
              if (name) sizes.push({ name, price, is_default: sIdx === 0 });
            });

            // 2. Thu thập Toppings
            const toppingRows = dialog.querySelectorAll('.topping-form-row');
            const toppings = [];
            toppingRows.forEach((row) => {
              const nameInput = row.querySelector('.topping-name-input');
              const priceInput = row.querySelector('.topping-price-input');
              const name = nameInput ? nameInput.value.trim() : '';
              const price = priceInput ? Number(priceInput.value) || 0 : 0;
              if (name) toppings.push({ name, price });
            });

            // 3. Thu thập Attributes / Khẩu vị
            const attrRows = dialog.querySelectorAll('.attr-form-row');
            const attributes = [];
            attrRows.forEach((row) => {
              const name = row.querySelector('.attr-name-input')?.value.trim();
              const rawOpts = row.querySelector('.attr-opts-input')?.value.trim() || '';
              if (name && rawOpts) {
                const optList = rawOpts.split(',').map(s => s.trim()).filter(Boolean);
                if (optList.length) attributes.push({ name, options: optList });
              }
            });

            const options = { sizes, toppings, attributes };
            values.options = options;
            values.sizes = sizes;
            values.toppings = toppings;
            values.attributes = attributes;

            // 4. Thu thập Bộ sưu tập ảnh (ảnh chính + ảnh phụ)
            const primaryImg = String(values.image || '').trim();
            const galleryUrls = [];
            const seenGallery = new Set();
            if (primaryImg) {
              galleryUrls.push(primaryImg);
              seenGallery.add(primaryImg);
            }
            dialog.querySelectorAll('.gallery-url-input').forEach((inp) => {
              const u = inp.value.trim();
              if (!u) return;
              if (!isSafeAdminMediaUrl(u)) {
                throw new Error(`URL ảnh phụ không hợp lệ: ${u}`);
              }
              if (!seenGallery.has(u)) {
                galleryUrls.push(u);
                seenGallery.add(u);
              }
            });
            values.gallery = galleryUrls;
          }
          const imageUrl = String(values.image || '').trim();
          if (collection === 'products' && imageUrl && !isSafeAdminMediaUrl(imageUrl)) {
            throw new Error('URL ảnh cần bắt đầu bằng http://, https:// hoặc là ảnh đã tải lên (/uploads/..., /assets/...).');
          }
          schema.fields.forEach((field) => {
            if (field.type === 'number' && values[field.key] !== '') values[field.key] = Number(values[field.key]);
          });
          const previous = data[collection];
          if (editingId) {
            data[collection] = previous.map((record) => record.id === editingId ? { ...record, ...values } : record);
          } else {
            data[collection] = [{ id: `${collection.slice(0, 3)}-${Date.now()}`, ...values }, ...previous];
          }
          if (!await persist(collection)) {
            data[collection] = previous;
            try {
              localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
            } catch (storageError) {
              console.warn('[Form] Could not restore local data:', storageError);
            }
            saveButton.disabled = false;
            saveButton.textContent = originalButtonText;
            document.getElementById('dialog-close').disabled = false;
            document.getElementById('dialog-cancel').disabled = false;
            return;
          }
          closeDialog();
          currentPage = 1;
          renderAll();
          showToast(wasEditing ? `Đã cập nhật ${schema.singular}.` : `Đã thêm ${schema.singular} mới.`);
        } catch (error) {
          showToast(`Không thể lưu sản phẩm: ${error.message}`, true);
          saveButton.disabled = false;
          saveButton.textContent = originalButtonText;
          document.getElementById('dialog-close').disabled = false;
          document.getElementById('dialog-cancel').disabled = false;
        }
      });
      dialog.addEventListener('cancel', (event) => {
        if (activeRdSelectWrap && rdFloatingDropdown && !rdFloatingDropdown.hidden) {
          event.preventDefault();
          closeRdDropdown();
          return;
        }
        if (document.getElementById('save-button').disabled) event.preventDefault();
      });

      document.getElementById('dialog-close').addEventListener('click', closeDialog);
      document.getElementById('dialog-cancel').addEventListener('click', closeDialog);
      dialog.addEventListener('click', (event) => {
        if (event.target === dialog && !document.getElementById('save-button').disabled) closeDialog();
      });

      const detailDialog = document.getElementById('detail-dialog');
      const detailPageSection = document.getElementById('detail-page-section');
      const detailPageBody = document.getElementById('detail-page-body');
      const closeDetailDialog = () => {
        detailDialog?.close();
        if (detailPageSection) detailPageSection.hidden = true;
        renderSection();
      };
      document.getElementById('detail-dialog-close')?.addEventListener('click', closeDetailDialog);
      document.getElementById('detail-dialog-ok-btn')?.addEventListener('click', closeDetailDialog);
      detailDialog?.addEventListener('click', (event) => {
        if (event.target === detailDialog) closeDetailDialog();
      });

      function openDetailModal(collection, record, backToCategory = null) {
        if (!detailPageSection || !detailPageBody || !record) return;
        const canEdit = !(collection === 'users' && (!isSuperAdmin || Number(record.id) === Number(serverUser.id)));
        const goBack = () => {
          if (collection === 'products' && backToCategory) {
            openDetailModal('categories', backToCategory);
          } else {
            detailPageSection.hidden = true;
            renderSection();
          }
        };
        const goEdit = () => {
          if (collection === 'products' && backToCategory) {
            activeSection = 'products';
          }
          detailPageSection.hidden = true;
          renderSection();
          openForm(record);
        };

        document.getElementById('dashboard-stats').hidden = true;
        document.getElementById('section-purpose').hidden = true;
        document.getElementById('sales-analytics').hidden = true;
        const shipperEarningsSettings = document.getElementById('shipper-earnings-settings');
        if (shipperEarningsSettings) shipperEarningsSettings.hidden = true;
        const lifetimeStatsPanel = document.getElementById('web-stats-lifetime-panel');
        if (lifetimeStatsPanel) lifetimeStatsPanel.hidden = true;
        const addButton = document.getElementById('add-button');
        if (addButton) {
          addButton.hidden = true;
          addButton.style.display = 'none';
        }
        tablePanel.hidden = true;
        chatInbox.hidden = true;
        reviewsSection.hidden = true;
        if (aiBotSection) aiBotSection.hidden = true;
        if (bestsellerSection) bestsellerSection.hidden = true;
        if (flashSaleSection) flashSaleSection.hidden = true;
        if (bannersSection) bannersSection.hidden = true;
        if (adPopupsSection) adPopupsSection.hidden = true;
        if (statsSection) statsSection.hidden = true;
        if (footerSettingsSection) footerSettingsSection.hidden = true;
        if (membershipSection) membershipSection.hidden = true;
        const vouchersSection = document.getElementById('vouchers-section');
        if (vouchersSection) vouchersSection.hidden = true;
        detailPageSection.hidden = false;

        const titleEl = document.getElementById('page-title');
        const subEl = document.getElementById('page-description');
        const breadcrumbEl = document.getElementById('breadcrumb');
        const bodyEl = detailPageBody;
        if (breadcrumbEl) breadcrumbEl.textContent = (sections[activeSection]?.title || 'Quản lý') + ' / Chi tiết';

        if (collection === 'categories') {
          titleEl.textContent = 'Chi tiết danh mục';
          subEl.textContent = '';
          if (breadcrumbEl) breadcrumbEl.textContent = `Danh mục / ${record.name || ''}`;
          const catId = String(record.id || '').replace(/^cat-/, '');
          const productsInCat = (data.products || []).filter((p) => {
            const pCatId = String(p.categoryId || p.category_id || '').replace(/^cat-/, '');
            const pCatName = p.category || p.category_name || '';
            return (catId && pCatId && pCatId === catId) || (pCatName && record.name && pCatName === record.name);
          });
          const rawCatMedia = String(record.image || record.icon || '').trim();
          const isMediaPath = rawCatMedia && (rawCatMedia.includes('/') || rawCatMedia.includes('.'));
          const imgUrl = isMediaPath ? resolveAdminMediaUrl(rawCatMedia) : '';
          const statusClass = record.status === 'Đang hoạt động' ? 'status-active' : 'status-hidden';

          bodyEl.innerHTML = `
            <div style="display:flex; gap:16px; align-items:center; padding:14px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:14px; margin-bottom:16px;">
              ${imgUrl
                ? `<img src="${escapeHtml(imgUrl)}" alt="${escapeHtml(record.name || '')}" style="width:68px; height:68px; border-radius:12px; object-fit:cover; border:1px solid #e2e8f0; flex-shrink:0;">`
                : `<div style="width:68px; height:68px; border-radius:12px; background:#fff7ed; border:1px solid #fed7aa; display:flex; align-items:center; justify-content:center; font-size:28px; flex-shrink:0;">${escapeHtml(rawCatMedia || '🍽️')}</div>`}
              <div style="min-width:0; flex:1;">
                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                  <strong style="font-size:1.05rem; color:#0f172a;">${escapeHtml(record.name || '')}</strong>
                  <span class="status-pill ${statusClass}">${escapeHtml(record.status || 'Đang hoạt động')}</span>
                </div>
                <p style="margin:0 0 6px; font-size:0.86rem; color:#475569;">${escapeHtml(record.description || 'Chưa có mô tả cho danh mục này.')}</p>
                <div style="font-size:0.8rem; color:#64748b; display:flex; gap:14px; flex-wrap:wrap;">
                  <span><strong>Mã / ID:</strong> ${escapeHtml(record.id || '')}</span>
                  <span><strong>Số sản phẩm:</strong> ${productsInCat.length || record.itemCount || record.count || 0} món</span>
                  <span><strong>Ngày giờ tạo:</strong> ${escapeHtml(record.createdAt ? formatVietnamDateTime(record.createdAt) : (record.createdAtFormatted || '—'))}</span>
                </div>
              </div>
            </div>
            <div>
              <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
                <h4 style="margin:0; font-size:0.92rem; font-weight:800; color:#0f172a;">Danh sách món ăn trong danh mục (${productsInCat.length})</h4>
                ${productsInCat.length > 0 ? `<input type="text" id="detail-cat-product-search" class="bs-input" placeholder="Tìm nhanh món ăn..." style="height:34px; padding:0 10px; font-size:0.82rem; min-width:200px; border-radius:8px; border:1px solid #cbd5e1;">` : ''}
              </div>
              ${productsInCat.length === 0
                ? '<p style="margin:0; padding:14px; border-radius:10px; background:#f8fafc; color:#64748b; font-size:0.86rem;">Chưa có món ăn nào trong danh mục này.</p>'
                : `<div id="detail-cat-products-list" style="display:flex; flex-direction:column; gap:12px;">
                    ${productsInCat.map((prod) => {
                      const rawPImg = prod.image || prod.image_url || '';
                      const pImg = rawPImg ? resolveAdminMediaUrl(rawPImg) : 'https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=200&auto=format&fit=crop&q=80';
                      const baseP = Number(prod.price || prod.base_price || 0);
                      const discP = Number(prod.discountPrice || prod.discount_price || 0);
                      const hasDiscount = discP > 0 && discP < baseP;
                      const finalP = hasDiscount ? discP : baseP;
                      const discountPct = hasDiscount ? Math.round(((baseP - discP) / baseP) * 100) : 0;
                      const fmt = (n) => new Intl.NumberFormat('vi-VN').format(Number(n) || 0) + 'đ';
                      const pStatusClass = prod.status === 'Đang bán' ? 'status-active' : 'status-hidden';
                      const sizes = Array.isArray(prod.sizes) ? prod.sizes : (prod.options?.sizes || []);
                      const toppings = Array.isArray(prod.toppings) ? prod.toppings : (prod.options?.toppings || []);
                      const attributes = Array.isArray(prod.attributes) ? prod.attributes : (prod.options?.attributes || []);
                      const prodReviews = ((window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.productReviews)) ? window.FASTFOOD_DATA.productReviews : [])
                        .filter((rv) => String(rv.product_id || '') === String(prod.id || ''));
                      const avgRating = prodReviews.length
                        ? (prodReviews.reduce((sum, rv) => sum + (Number(rv.rating) || 0), 0) / prodReviews.length).toFixed(1)
                        : null;

                      return `
                        <div class="js-detail-view-product" data-prod-id="${escapeHtml(prod.id)}" data-prod-name="${escapeHtml((prod.name || '').toLowerCase())}" style="padding:14px; border:1px solid #e2e8f0; border-radius:14px; background:#ffffff; display:flex; flex-direction:column; gap:10px;">
                          <div style="display:flex; gap:14px; align-items:flex-start; flex-wrap:wrap;">
                            <img src="${escapeHtml(pImg)}" alt="${escapeHtml(prod.name || '')}" style="width:76px; height:76px; border-radius:12px; object-fit:cover; flex-shrink:0; border:1px solid #e2e8f0;" onerror="this.onerror=null;this.src='https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=200&auto=format&fit=crop&q=80';">
                            <div style="min-width:190px; flex:1;">
                              <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                                <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                  <strong style="font-size:0.96rem; color:#0f172a;">${escapeHtml(prod.name || '')}</strong>
                                  <span class="status-pill ${pStatusClass}">${escapeHtml(prod.status || 'Đang bán')}</span>
                                  ${prod.isFeatured ? '<span style="background:#fef3c7; color:#b45309; font-size:11px; font-weight:800; padding:2px 7px; border-radius:999px;">★ Nổi bật</span>' : ''}
                                </div>
                                <div style="display:flex; align-items:baseline; gap:6px;">
                                  <strong style="color:#ea580c; font-size:1.02rem;">${fmt(finalP)}</strong>
                                  ${hasDiscount ? `<span style="text-decoration:line-through; color:#94a3b8; font-size:0.8rem;">${fmt(baseP)}</span><span style="background:#fee2e2; color:#dc2626; font-size:11px; font-weight:800; padding:1px 6px; border-radius:999px;">-${discountPct}%</span>` : ''}
                                </div>
                              </div>
                              <div style="font-size:0.79rem; color:#64748b; display:flex; gap:12px; flex-wrap:wrap; margin-bottom:6px;">
                                <span><strong>Mã SP:</strong> ${escapeHtml(prod.productCode || ('SP-' + prod.id))}</span>
                                <span><strong>Quán:</strong> ${escapeHtml(prod.restaurant || 'FASTFOOD Kitchen')}</span>
                                <span><strong>Chuẩn bị:</strong> ~${Number(prod.prepTime || 15)} phút</span>
                                <span><strong>Ngày tạo:</strong> ${escapeHtml(prod.createdAt ? formatVietnamDateTime(prod.createdAt) : (prod.createdAtFormatted || '—'))}</span>
                                <span><strong>Đánh giá:</strong> ${avgRating ? `★ ${avgRating}/5 (${prodReviews.length})` : 'Chưa có'}</span>
                              </div>
                              <p style="margin:0; font-size:0.83rem; color:#334155; line-height:1.48;">${escapeHtml(prod.description || 'Chưa có mô tả chi tiết cho món ăn này.')}</p>
                            </div>
                          </div>
                          ${(sizes.length || toppings.length || attributes.length) ? `
                            <div style="display:flex; flex-wrap:wrap; gap:6px; padding-top:8px; border-top:1px dashed #e2e8f0;">
                              ${sizes.map((s) => `<span style="padding:3px 9px; border-radius:999px; background:#fff7ed; border:1px solid #fed7aa; font-size:0.75rem; color:#9a3412; font-weight:600;">Size: ${escapeHtml(s.name || s.label || '')}${Number(s.price || 0) > 0 ? ` (+${fmt(s.price)})` : ''}</span>`).join('')}
                              ${toppings.map((t) => `<span style="padding:3px 9px; border-radius:999px; background:#f1f5f9; border:1px solid #cbd5e1; font-size:0.75rem; color:#334155; font-weight:600;">Topping: ${escapeHtml(t.name || t.label || '')}${Number(t.price || 0) > 0 ? ` (+${fmt(t.price)})` : ''}</span>`).join('')}
                              ${attributes.map((a) => `<span style="padding:3px 9px; border-radius:8px; background:#f8fafc; border:1px solid #e2e8f0; font-size:0.75rem; color:#475569;"><strong>${escapeHtml(a.name || a.key || '')}:</strong> ${escapeHtml(a.value || '')}</span>`).join('')}
                            </div>
                          ` : ''}
                          <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding-top:6px; border-top:1px solid #f1f5f9;">
                            <a href="../food-detail.php?id=${encodeURIComponent(prod.id || '')}" target="_blank" rel="noopener noreferrer" style="font-size:0.79rem; font-weight:700; color:#ea580c; text-decoration:none;">
                              Xem trang món trên web ↗
                            </a>
                            <button type="button" class="action-button js-detail-edit-product" data-prod-id="${escapeHtml(prod.id)}" style="padding:4px 10px; font-size:0.78rem;">
                              Sửa món
                            </button>
                          </div>
                        </div>
                      `;
                    }).join('')}
                  </div>`
              }
            </div>
          `;

          document.getElementById('detail-cat-product-search')?.addEventListener('input', (ev) => {
            const q = ev.target.value.trim().toLowerCase();
            bodyEl.querySelectorAll('.js-detail-view-product').forEach((rowEl) => {
              const name = rowEl.dataset.prodName || '';
              rowEl.style.display = (!q || name.includes(q)) ? 'flex' : 'none';
            });
          });

          bodyEl.querySelectorAll('.js-detail-edit-product').forEach((btnEl) => {
            btnEl.addEventListener('click', (ev) => {
              ev.stopPropagation();
              const prod = (data.products || []).find((p) => String(p.id) === String(btnEl.dataset.prodId));
              if (prod) {
                closeDetailDialog();
                activeSection = 'products';
                renderSection();
                openForm(prod);
              }
            });
          });

          const categoryInfoSection = bodyEl.children[0];
          const categoryImage = imgUrl && isSafeAdminMediaUrl(rawCatMedia) ? imgUrl : '';
          const categoryCount = productsInCat.length || record.itemCount || record.count || 0;
          categoryInfoSection.innerHTML = `
            <div style="display:flex; align-items:center; justify-content:space-between; gap:20px; flex-wrap:wrap; padding:16px; background:#fff; border:1px solid #e2e8f0; border-radius:14px; margin-bottom:14px;">
              <div style="display:flex; align-items:center; gap:14px; flex:1; min-width:260px;">
                ${categoryImage
                  ? `<img src="${escapeHtml(categoryImage)}" alt="${escapeHtml(record.name || '')}" style="width:56px; height:56px; border-radius:10px; object-fit:cover; flex-shrink:0;">`
                  : `<div style="width:56px; height:56px; border-radius:10px; background:#fff7e6; color:#b7791f; display:flex; align-items:center; justify-content:center; font-size:11px; text-align:center; flex-shrink:0;">Ảnh danh mục</div>`}
                <div style="min-width:0;">
                  <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:3px;">
                    <strong style="font-size:0.98rem; color:#0f172a;">${escapeHtml(record.name || '')}</strong>
                    <span class="status-pill ${statusClass}">${escapeHtml(record.status || 'Đang hoạt động')}</span>
                  </div>
                  <p style="margin:0; color:#64748b; font-size:0.8rem;">${escapeHtml(record.description || 'Chưa có mô tả cho danh mục này.')}</p>
                </div>
              </div>
              <div style="display:flex; gap:24px; flex-wrap:wrap;">
                <div style="min-width:58px;"><span style="display:block; color:#64748b; font-size:0.72rem;">Mã danh mục</span><strong style="color:#334155; font-size:0.82rem;">${escapeHtml(catId || '—')}</strong></div>
                <div style="min-width:44px;"><span style="display:block; color:#64748b; font-size:0.72rem;">Số món</span><strong style="color:#334155; font-size:0.82rem;">${escapeHtml(categoryCount)}</strong></div>
                <div><span style="display:block; color:#64748b; font-size:0.72rem;">Ngày tạo</span><strong style="color:#334155; font-size:0.82rem;">${escapeHtml(record.createdAt ? formatVietnamDateTime(record.createdAt) : (record.createdAtFormatted || '—'))}</strong></div>
              </div>
            </div>
          `;

          const productsSection = bodyEl.children[1];
          let productSearch = '';
          let productStatusFilter = '';
          let productPage = 1;
          const productPageSize = 5;

          productsSection.innerHTML = `
            <section style="border:1px solid #e2e8f0; border-radius:14px; overflow:hidden; background:#fff;">
              <div style="padding:16px 18px; border-bottom:1px solid #e2e8f0;">
                <div style="display:flex; align-items:flex-end; justify-content:space-between; gap:12px; flex-wrap:wrap;">
                  <h2 style="margin:0 0 5px; color:#0f172a; font-size:0.96rem;">Món ăn trong danh mục (${productsInCat.length})</h2>
                  <div style="display:flex; align-items:flex-end; gap:8px; flex-wrap:wrap;">
                    <label style="display:grid; gap:4px; color:#64748b; font-size:0.72rem; font-weight:600;">Tìm kiếm
                      <input type="search" id="detail-category-search" class="bs-input" placeholder="Nhập tên món..." style="height:34px; min-width:150px; padding:0 10px; border:1px solid #cbd5e1; border-radius:7px;">
                    </label>
                    <label style="display:grid; gap:4px; color:#64748b; font-size:0.72rem; font-weight:600;">Trạng thái
                      <select id="detail-category-status" class="bs-input" style="height:34px; min-width:112px; padding:0 9px; border:1px solid #cbd5e1; border-radius:7px;">
                        <option value="">Tất cả</option>
                        <option value="Đang bán">Đang bán</option>
                        <option value="Tạm hết">Tạm hết</option>
                      </select>
                    </label>
                  <button type="button" class="primary-button" id="detail-category-add-product" style="height:38px; padding:0 14px;">+ Thêm món</button>
                  </div>
                </div>
              </div>
              <div style="overflow-x:auto;">
                <table style="width:100%; min-width:760px; border-collapse:collapse; text-align:left;">
                  <thead>
                    <tr style="background:#f8fafc; color:#64748b; font-size:0.78rem;">
                      <th style="padding:11px 12px; width:42px;">STT</th>
                      <th style="padding:11px 12px; width:68px;">Ảnh</th>
                      <th style="padding:11px 12px;">Tên món</th>
                      <th style="padding:11px 12px;">Giá</th>
                      <th style="padding:11px 12px;">Trạng thái</th>
                      <th style="padding:11px 12px; text-align:right;">Thao tác</th>
                    </tr>
                  </thead>
                  <tbody id="detail-category-products"></tbody>
                </table>
              </div>
              <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; padding:12px 18px; border-top:1px solid #e2e8f0;">
                <span id="detail-category-results" style="font-size:0.8rem; color:#64748b;"></span>
                <div id="detail-category-pagination" style="display:flex; gap:5px;"></div>
              </div>
            </section>
          `;

          const renderCategoryProducts = () => {
            const filtered = productsInCat.filter((product) => {
              const matchesSearch = !productSearch || String(product.name || '').toLocaleLowerCase('vi').includes(productSearch);
              const matchesStatus = !productStatusFilter || (product.status || 'Đang bán') === productStatusFilter;
              return matchesSearch && matchesStatus;
            });
            const pageCount = Math.max(1, Math.ceil(filtered.length / productPageSize));
            productPage = Math.min(productPage, pageCount);
            const startIndex = (productPage - 1) * productPageSize;
            const pageProducts = filtered.slice(startIndex, startIndex + productPageSize);
            const productRows = pageProducts.length
              ? pageProducts.map((product, index) => {
                const rawImage = product.image || product.image_url || '';
                const imageUrl = rawImage && isSafeAdminMediaUrl(rawImage) ? resolveAdminMediaUrl(rawImage) : '';
                const status = product.status || 'Đang bán';
                const basePrice = Number(product.price || product.base_price || 0);
                const discountPrice = Number(product.discountPrice || product.discount_price || 0);
                const price = discountPrice > 0 && discountPrice < basePrice ? discountPrice : basePrice;
                return `
                  <tr style="border-top:1px solid #f1f5f9;">
                    <td style="padding:10px 12px; color:#64748b;">${startIndex + index + 1}</td>
                    <td style="padding:10px 12px;">
                      ${imageUrl
                        ? `<img src="${escapeHtml(imageUrl)}" alt="${escapeHtml(product.name || '')}" style="width:36px; height:36px; object-fit:cover; border-radius:8px;">`
                        : '<span style="width:36px;height:36px;display:grid;place-items:center;border-radius:8px;background:#fff7e6;color:#b7791f;font-size:10px;">Ảnh</span>'}
                    </td>
                    <td style="padding:10px 12px;">
                      <strong style="display:block; color:#0f172a; font-size:0.82rem;">${escapeHtml(product.name || 'Chưa đặt tên')}</strong>
                      <span style="color:#94a3b8; font-size:0.72rem;">Mã: ${escapeHtml(product.productCode || `SP-${product.id || ''}`)}</span>
                    </td>
                    <td style="padding:10px 12px; color:#334155; font-weight:700; font-size:0.8rem; white-space:nowrap;">${money(price)}</td>
                    <td style="padding:10px 12px;"><span class="status-pill ${status === 'Đang bán' ? 'status-active' : 'status-hidden'}">${escapeHtml(status)}</span></td>
                    <td style="padding:10px 12px; text-align:right; white-space:nowrap;">
                      <button type="button" class="action-button" data-category-product-action="view" data-product-id="${escapeHtml(product.id)}" style="padding:4px 8px; font-size:0.74rem;">Xem</button>
                      <button type="button" class="action-button" data-category-product-action="edit" data-product-id="${escapeHtml(product.id)}" style="padding:4px 8px; font-size:0.74rem;">Sửa</button>
                      <button type="button" class="action-button" data-category-product-action="toggle" data-product-id="${escapeHtml(product.id)}" style="padding:4px 8px; font-size:0.74rem;">${status === 'Đang bán' ? 'Ẩn' : 'Hiện'}</button>
                    </td>
                  </tr>
                `;
              }).join('')
              : '<tr><td colspan="6" style="padding:24px; text-align:center; color:#64748b;">Không tìm thấy món ăn phù hợp.</td></tr>';
            bodyEl.querySelector('#detail-category-products').innerHTML = productRows;
            const rangeStart = filtered.length ? startIndex + 1 : 0;
            const rangeEnd = Math.min(startIndex + productPageSize, filtered.length);
            bodyEl.querySelector('#detail-category-results').textContent = `Hiển thị ${rangeStart}–${rangeEnd} trên tổng số ${filtered.length} món`;

            const pagination = bodyEl.querySelector('#detail-category-pagination');
            const firstVisiblePage = Math.max(1, Math.min(productPage - 2, pageCount - 4));
            const visiblePages = Array.from({ length: Math.min(pageCount, 5) }, (_, index) => firstVisiblePage + index);
            pagination.innerHTML = pageCount > 1
              ? `<button type="button" class="action-button" data-category-page="${productPage - 1}" ${productPage === 1 ? 'disabled' : ''}>‹</button>
                ${visiblePages.map((page) => `<button type="button" class="action-button" data-category-page="${page}" style="${page === productPage ? 'background:#ea580c;color:#fff;' : ''}">${page}</button>`).join('')}
                <button type="button" class="action-button" data-category-page="${productPage + 1}" ${productPage === pageCount ? 'disabled' : ''}>›</button>`
              : '';
          };

          const categorySearch = bodyEl.querySelector('#detail-category-search');
          categorySearch.addEventListener('input', () => {
            productSearch = categorySearch.value.trim().toLocaleLowerCase('vi');
            productPage = 1;
            renderCategoryProducts();
          });
          bodyEl.querySelector('#detail-category-status').addEventListener('change', (event) => {
            productStatusFilter = event.target.value;
            productPage = 1;
            renderCategoryProducts();
          });
          bodyEl.querySelector('#detail-category-pagination').addEventListener('click', (event) => {
            const button = event.target.closest('[data-category-page]');
            if (!button || button.disabled) return;
            productPage = Number(button.dataset.categoryPage);
            renderCategoryProducts();
          });
          bodyEl.querySelector('#detail-category-add-product').addEventListener('click', () => {
            closeDetailDialog();
            activeSection = 'products';
            renderSection();
            openForm({ category: record.name || '', categoryId: Number(catId) || 1 });
          });
          bodyEl.querySelector('#detail-category-products').addEventListener('click', async (event) => {
            const button = event.target.closest('[data-category-product-action]');
            if (!button) return;
            const product = (data.products || []).find((item) => String(item.id) === String(button.dataset.productId));
            if (!product) return;
            const action = button.dataset.categoryProductAction;
            if (action === 'view') {
              openDetailModal('products', product, record);
            } else if (action === 'edit') {
              closeDetailDialog();
              activeSection = 'products';
              renderSection();
              openForm(product);
            } else if (action === 'toggle') {
              const previousStatus = product.status;
              product.status = previousStatus === 'Đang bán' ? 'Tạm hết' : 'Đang bán';
              if (!await persist('products', 'save', product)) {
                product.status = previousStatus;
                try {
                  localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
                } catch (error) {
                  console.warn('[Category products] Could not restore local data:', error);
                }
                renderCategoryProducts();
                return;
              }
              renderCategoryProducts();
              showToast(`Đã ${product.status === 'Đang bán' ? 'hiện' : 'ẩn'} món ${product.name || ''}.`);
            }
          });
          renderCategoryProducts();
        } else if (collection === 'products') {
          titleEl.textContent = 'Chi Tiết Sản Phẩm';
          subEl.textContent = record.name || '';
          const rawImg = record.image || record.image_url || '';
          const pImg = rawImg ? resolveAdminMediaUrl(rawImg) : 'https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=300&auto=format&fit=crop&q=80';
          const baseP = Number(record.price || record.base_price || 0);
          const discP = Number(record.discountPrice || record.discount_price || 0);
          const hasDiscount = discP > 0 && discP < baseP;
          const finalP = hasDiscount ? discP : baseP;
          const discountPct = hasDiscount ? Math.round(((baseP - discP) / baseP) * 100) : 0;
          const fmt = (n) => new Intl.NumberFormat('vi-VN').format(Number(n) || 0) + 'đ';
          const statusClass = record.status === 'Đang bán' ? 'status-active' : 'status-hidden';
          const sizes = Array.isArray(record.sizes) ? record.sizes : (record.options?.sizes || []);
          const toppings = Array.isArray(record.toppings) ? record.toppings : (record.options?.toppings || []);
          const attributes = Array.isArray(record.attributes) ? record.attributes : (record.options?.attributes || []);
          const gallery = Array.isArray(record.gallery) ? record.gallery : [];
          const prodReviews = ((window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.productReviews)) ? window.FASTFOOD_DATA.productReviews : [])
            .filter((rv) => String(rv.product_id || '') === String(record.id || ''));
          const avgRating = prodReviews.length
            ? (prodReviews.reduce((sum, rv) => sum + (Number(rv.rating) || 0), 0) / prodReviews.length).toFixed(1)
            : null;

          bodyEl.innerHTML = `
            ${backToCategory ? `
              <div style="margin-bottom:12px;">
                <button type="button" class="secondary-button" id="detail-back-to-cat-btn" style="min-height:34px; padding:0 12px; font-size:12.5px;">
                  ← Quay lại danh mục "${escapeHtml(backToCategory.name || '')}"
                </button>
              </div>
            ` : ''}
            <div class="dd-hero-card">
              <img id="detail-product-main-img" class="dd-hero-thumb" src="${escapeHtml(pImg)}" alt="${escapeHtml(record.name || '')}" onerror="this.onerror=null;this.src='https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=300&auto=format&fit=crop&q=80';">
              <div style="min-width:0;">
                <h3 class="dd-hero-title">${escapeHtml(record.name || '')}</h3>
                <div class="dd-hero-badges">
                  <span class="status-pill ${statusClass}">${escapeHtml(record.status || 'Đang bán')}</span>
                  ${record.isFeatured ? '<span style="background:#fef3c7; color:#b45309; font-size:11px; font-weight:800; padding:3px 9px; border-radius:999px;">★ Nổi bật</span>' : ''}
                </div>
                <div class="dd-price-row">
                  <strong class="dd-price-final">${fmt(finalP)}</strong>
                  ${hasDiscount ? `<span class="dd-price-old">${fmt(baseP)}</span><span class="dd-discount-tag">-${discountPct}%</span>` : ''}
                </div>
                <div class="dd-meta-grid">
                  <div class="dd-meta-item">
                    <span>Mã sản phẩm</span>
                    <strong>${escapeHtml(record.productCode || ('SP-' + record.id))}</strong>
                  </div>
                  <div class="dd-meta-item">
                    <span>Danh mục</span>
                    <strong>${escapeHtml(record.category || 'Khác')}</strong>
                  </div>
                  <div class="dd-meta-item">
                    <span>Chuẩn bị &amp; Đánh giá</span>
                    <strong>~${Number(record.prepTime || 15)} phút · ${avgRating ? `★ ${avgRating}/5 (${prodReviews.length})` : 'Chưa có đánh giá'}</strong>
                  </div>
                  <div class="dd-meta-item">
                    <span>Ngày giờ tạo</span>
                    <strong>${escapeHtml(record.createdAt ? formatVietnamDateTime(record.createdAt) : (record.createdAtFormatted || '—'))}</strong>
                  </div>
                  <div class="dd-meta-item is-full">
                    <span>Quán / Chi nhánh</span>
                    <strong>${escapeHtml(record.restaurant || 'FASTFOOD Kitchen')}${record.address ? ` (${escapeHtml(record.address)})` : ''}</strong>
                  </div>
                </div>
                <a class="dd-web-link" href="../food-detail.php?id=${encodeURIComponent(record.id || '')}" target="_blank" rel="noopener noreferrer">
                  Xem trang sản phẩm trên web ↗
                </a>
              </div>
            </div>
            ${gallery.length > 1 ? `
              <div class="dd-section">
                <div class="dd-section-label">
                  <span>Thư viện ảnh (${gallery.length})</span>
                  <small style="color:#94a3b8; font-weight:600;">Bấm để xem ảnh lớn</small>
                </div>
                <div class="dd-gallery-row">
                  ${gallery.map((g, gi) => `<img class="dd-gallery-thumb js-detail-gallery-thumb ${gi === 0 ? 'is-active' : ''}" src="${escapeHtml(resolveAdminMediaUrl(g))}" alt="">`).join('')}
                </div>
              </div>
            ` : ''}
            ${sizes.length ? `
              <div class="dd-section">
                <div class="dd-section-label"><span>Tùy chọn kích cỡ (Size)</span></div>
                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                  ${sizes.map((s) => `<span style="padding:4px 10px; border-radius:999px; background:#fff7ed; border:1px solid #fed7aa; font-size:0.8rem; color:#9a3412; font-weight:600;">${escapeHtml(s.name || s.label || '')}${Number(s.price || 0) > 0 ? ` (+${fmt(s.price)})` : ''}</span>`).join('')}
                </div>
              </div>
            ` : ''}
            ${toppings.length ? `
              <div class="dd-section">
                <div class="dd-section-label"><span>Topping thêm</span></div>
                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                  ${toppings.map((t) => `<span style="padding:4px 10px; border-radius:999px; background:#f1f5f9; border:1px solid #cbd5e1; font-size:0.8rem; color:#334155; font-weight:600;">${escapeHtml(t.name || t.label || '')}${Number(t.price || 0) > 0 ? ` (+${fmt(t.price)})` : ''}</span>`).join('')}
                </div>
              </div>
            ` : ''}
            ${attributes.length ? `
              <div class="dd-section">
                <div class="dd-section-label"><span>Thuộc tính món</span></div>
                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                  ${attributes.map((a) => `<span style="padding:4px 10px; border-radius:8px; background:#f8fafc; border:1px solid #e2e8f0; font-size:0.8rem; color:#334155;"><strong>${escapeHtml(a.name || a.key || '')}:</strong> ${escapeHtml(a.value || '')}</span>`).join('')}
                </div>
              </div>
            ` : ''}
            <div class="dd-section">
              <div class="dd-section-label"><span>Mô tả sản phẩm</span></div>
              <div class="dd-desc-box">${escapeHtml(record.description || 'Chưa có mô tả chi tiết cho món ăn này.')}</div>
            </div>
          `;

          bodyEl.querySelectorAll('.js-detail-gallery-thumb').forEach((thumb) => {
            thumb.addEventListener('click', () => {
              const mainImg = document.getElementById('detail-product-main-img');
              if (mainImg) mainImg.src = thumb.src;
              bodyEl.querySelectorAll('.js-detail-gallery-thumb').forEach((el) => el.classList.remove('is-active'));
              thumb.classList.add('is-active');
            });
          });

          if (backToCategory) {
            document.getElementById('detail-back-to-cat-btn')?.addEventListener('click', () => {
              openDetailModal('categories', backToCategory);
            });
          }
        } else if (collection === 'orders') {
          const cleanOrderCode = String(record.orderNo || record.id || '').replace(/^#/, '');
          const orderCreatedAt = record.createdAt ? formatVietnamDateTime(record.createdAt) : (record.date || '—');
          titleEl.textContent = 'Chi tiết đơn hàng';
          subEl.textContent = `Đặt lúc ${orderCreatedAt}`;
          if (breadcrumbEl) breadcrumbEl.textContent = `Đơn hàng / #${cleanOrderCode}`;
          const fmt = (n) => new Intl.NumberFormat('vi-VN').format(Number(n) || 0) + 'đ';
          const items = Array.isArray(record.items) ? record.items : [];
          const itemSubtotal = items.reduce((sum, item) => {
            const quantity = Number(item.quantity || item.qty || 1);
            const unitPrice = Number(item.price || item.unitPrice || item.unit_price || 0);
            return sum + (unitPrice * quantity);
          }, 0);
          const subtotal = Number(record.subtotal) || itemSubtotal;
          const shippingFee = Number(record.shippingFee) || 0;
          const discount = Number(record.discount) || 0;
          const pointsDiscount = Number(record.pointsDiscount) || 0;
          const total = Number(record.total) || Math.max(0, subtotal + shippingFee - discount - pointsDiscount);
          const customerNote = String(record.notes || record.customerNote || '').trim();
          const paymentStatus = String(record.paymentStatus || '').toLowerCase();
          const paymentStatusLabel = ['completed', 'paid', 'success'].includes(paymentStatus)
            ? 'Đã thu tiền'
            : ['failed', 'cancelled'].includes(paymentStatus) ? 'Thanh toán thất bại' : 'Chưa thu tiền';
          const isPendingOrder = record.status === 'Chờ xác nhận';
          const canCancelOrder = !['Đã hủy', 'Đã giao'].includes(record.status);
          const activeShippers = (data.users || []).filter((user) => Number(user.roleId) === 4 && user.status === 'Đang hoạt động');
          if (record.shipperId && !activeShippers.some((user) => Number(user.id) === Number(record.shipperId))) {
            activeShippers.unshift({ id: record.shipperId, name: record.shipperName || 'Tài xế không hoạt động' });
          }
          const driverOptions = activeShippers.map((user) => `
            <option value="${escapeHtml(user.id)}" ${Number(user.id) === Number(record.shipperId) ? 'selected' : ''}>
              ${escapeHtml(user.name || 'Tài xế')}
            </option>
          `).join('');
          const distanceKm = Number(record.deliveryDistanceKm);
          const distanceText = Number.isFinite(distanceKm) && distanceKm > 0 ? `${distanceKm.toFixed(1)} km` : 'Chưa có dữ liệu';
          const rateText = Number(record.shipperRatePerKm) > 0 ? `${fmt(record.shipperRatePerKm)}/km` : 'Chưa chốt';
          const earningText = record.shipperEarning !== null && record.shipperEarning !== undefined
            ? fmt(record.shipperEarning)
            : 'Chưa ghi nhận (chốt khi giao thành công)';
          const orderCardStyle = 'padding:14px; background:#fff; border:1px solid #e2e8f0; border-radius:12px;';
          const orderInfoRow = (label, value) => `
            <div style="padding:5px 0;">
              <span style="display:block; color:#94a3b8; font-size:0.72rem;">${label}</span>
              <strong style="display:block; color:#334155; font-size:0.8rem; font-weight:600; overflow-wrap:anywhere;">${escapeHtml(value || '—')}</strong>
            </div>
          `;
          bodyEl.innerHTML = `
            <style>
              .order-detail-grid { display:grid; grid-template-columns:minmax(0, 1.7fr) minmax(260px, 0.8fr); gap:12px; align-items:start; }
              .order-items-table { width:100%; min-width:470px; border-collapse:collapse; text-align:left; }
              @media (max-width: 760px) { .order-detail-grid { grid-template-columns:minmax(0, 1fr); } }
            </style>
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
              <strong style="font-size:1.04rem; color:#0f172a;">Đơn hàng #${escapeHtml(cleanOrderCode)}</strong>
              <span class="status-badge ${statusClass(record.status)}">${escapeHtml(record.status || 'Chờ xác nhận')}</span>
            </div>
            <div class="order-detail-grid">
              <div style="display:grid; gap:12px; min-width:0;">
                <section style="${orderCardStyle} padding:0; overflow:hidden;">
                  <h3 style="margin:0; padding:12px 14px; font-size:0.9rem; color:#334155; border-bottom:1px solid #f1f5f9;">Món trong đơn (${items.length})</h3>
                  <div style="overflow-x:auto;">
                    <table class="order-items-table">
                      <thead><tr style="background:#f8fafc; color:#64748b; font-size:0.72rem;">
                        <th style="padding:9px 10px;">STT</th><th style="padding:9px 10px;">MÓN</th>
                        <th style="padding:9px 10px; text-align:right;">ĐƠN GIÁ</th><th style="padding:9px 10px; text-align:center;">SL</th>
                        <th style="padding:9px 10px; text-align:right;">THÀNH TIỀN</th>
                      </tr></thead>
                      <tbody>
                        ${items.length
                          ? items.map((item, index) => {
                            const quantity = Number(item.quantity || item.qty || 1);
                            const unitPrice = Number(item.price || item.unitPrice || item.unit_price || 0);
                            const lineTotal = Number(item.subtotal || item.total || item.lineTotal) || unitPrice * quantity;
                            return `<tr style="border-top:1px solid #f1f5f9;">
                              <td style="padding:9px 10px; color:#64748b; font-size:0.78rem;">${index + 1}</td>
                              <td style="padding:9px 10px; color:#334155; font-size:0.78rem;">
                                <strong>${escapeHtml(item.name || item.productName || 'Món ăn')}</strong>
                                ${item.note || item.optionsText ? `<small style="display:block; color:#94a3b8;">${escapeHtml(item.note || item.optionsText)}</small>` : ''}
                              </td>
                              <td style="padding:9px 10px; text-align:right; white-space:nowrap; font-size:0.78rem;">${fmt(unitPrice)}</td>
                              <td style="padding:9px 10px; text-align:center; font-size:0.78rem;">${quantity}</td>
                              <td style="padding:9px 10px; text-align:right; white-space:nowrap; font-size:0.78rem;">${fmt(lineTotal)}</td>
                            </tr>`;
                          }).join('')
                          : '<tr><td colspan="5" style="padding:18px; text-align:center; color:#64748b;">Không có dữ liệu món ăn cho đơn hàng này.</td></tr>'}
                      </tbody>
                    </table>
                  </div>
                  <div style="display:grid; gap:6px; padding:10px 14px; border-top:1px solid #e2e8f0; font-size:0.78rem;">
                    <div style="display:flex; justify-content:space-between; gap:12px;"><span style="color:#64748b;">Tạm tính</span><strong>${fmt(subtotal)}</strong></div>
                    <div style="display:flex; justify-content:space-between; gap:12px;"><span style="color:#64748b;">Phí giao hàng</span><strong>${fmt(shippingFee)}</strong></div>
                    <div style="display:flex; justify-content:space-between; gap:12px;"><span style="color:#64748b;">Giảm giá (voucher)</span><strong>${discount > 0 ? '-' : ''}${fmt(discount)}</strong></div>
                    ${pointsDiscount > 0 ? `<div style="display:flex; justify-content:space-between; gap:12px;"><span style="color:#64748b;">Giảm giá điểm</span><strong>-${fmt(pointsDiscount)}</strong></div>` : ''}
                    <div style="display:flex; justify-content:space-between; gap:12px; padding-top:7px; border-top:1px solid #f1f5f9; font-size:0.92rem;"><strong>Tổng cộng</strong><strong style="color:#c2410c;">${fmt(total)}</strong></div>
                  </div>
                </section>
                <section style="${orderCardStyle}">
                  <h3 style="margin:0 0 5px; font-size:0.86rem; color:#334155;">Ghi chú của khách</h3>
                  <p style="margin:0; color:#64748b; font-size:0.78rem;">${escapeHtml(customerNote || 'Không có ghi chú.')}</p>
                </section>
                <section style="${orderCardStyle}">
                  <h3 style="margin:0 0 8px; font-size:0.86rem; color:#334155;">Lịch sử trạng thái</h3>
                  <div style="display:flex; gap:10px; align-items:flex-start; font-size:0.76rem; color:#64748b;">
                    <span style="width:7px; height:7px; margin-top:4px; background:#ea580c; border-radius:50%; flex-shrink:0;"></span>
                    <span>${escapeHtml(record.date || orderCreatedAt)} &nbsp; Đặt hàng - khách tạo đơn</span>
                  </div>
                </section>
              </div>
              <aside style="display:grid; gap:12px; min-width:0;">
                <section style="${orderCardStyle}">
                  <h3 style="margin:0 0 5px; font-size:0.88rem; color:#334155;">Xử lý đơn</h3>
                  <p style="margin:0 0 10px; color:#64748b; font-size:0.74rem;">
                    ${isPendingOrder ? 'Đơn đang chờ xác nhận. Xác nhận xong mới phát lệnh gửi tới nhà bếp.' : `Trạng thái hiện tại: ${escapeHtml(record.status || 'Chưa xác định')}.`}
                  </p>
                  <div style="display:flex; gap:7px; flex-wrap:wrap; margin-bottom:12px;">
                    ${isPendingOrder ? '<button type="button" class="primary-button" id="order-detail-confirm" style="height:34px; padding:0 12px; font-size:0.76rem;">Xác nhận đơn</button>' : ''}
                    ${canCancelOrder ? '<button type="button" class="secondary-button" id="order-detail-cancel" style="height:34px; padding:0 12px; font-size:0.76rem; color:#b91c1c;">Hủy đơn</button>' : ''}
                  </div>
                  <label for="order-detail-shipper" style="display:block; margin-bottom:5px; color:#64748b; font-size:0.72rem;">Phân công tài xế</label>
                  <select id="order-detail-shipper" style="width:100%; height:34px; padding:0 9px; border:1px solid #e2e8f0; border-radius:7px; background:#fff; font-size:0.76rem;" ${['Đã giao', 'Đã hủy'].includes(record.status) ? 'disabled' : ''}>
                    <option value="">Chưa phân công</option>
                    ${driverOptions}
                  </select>
                </section>
                <section style="${orderCardStyle}">
                  <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:6px;">
                    <h3 style="margin:0; font-size:0.88rem; color:#334155;">Giao hàng</h3>
                    <button type="button" class="secondary-button" id="order-detail-edit-recipient" style="height:30px; padding:0 10px; font-size:0.72rem;">Chỉnh sửa</button>
                  </div>
                  <div id="order-detail-recipient-summary">
                    ${orderInfoRow('Người nhận', record.customer)}
                    ${orderInfoRow('Số điện thoại', record.phone)}
                    ${orderInfoRow('Địa chỉ giao', record.address)}
                    ${orderInfoRow('Nhà hàng', record.restaurant || 'FASTFOOD Buôn Ma Thuột')}
                    ${orderInfoRow('Tài xế', record.shipperName || 'Chưa phân công')}
                    ${record.shipperPhone ? orderInfoRow('SĐT tài xế', record.shipperPhone) : ''}
                    ${orderInfoRow('Quãng đường', distanceText)}
                    ${orderInfoRow('Đơn giá tài xế', rateText)}
                    ${orderInfoRow('Thu nhập tài xế', earningText)}
                  </div>
                  <form id="order-detail-recipient-form" hidden style="display:grid; gap:9px; margin-top:8px;">
                    <label style="display:grid; gap:4px; color:#64748b; font-size:0.72rem;">Tên người nhận
                      <input name="name" type="text" required maxlength="150" value="${escapeHtml(record.customer || '')}" style="width:100%; height:34px; padding:0 9px; border:1px solid #cbd5e1; border-radius:7px; font-size:0.78rem;">
                    </label>
                    <label style="display:grid; gap:4px; color:#64748b; font-size:0.72rem;">Số điện thoại
                      <input name="phone" type="tel" required maxlength="20" value="${escapeHtml(record.phone || '')}" style="width:100%; height:34px; padding:0 9px; border:1px solid #cbd5e1; border-radius:7px; font-size:0.78rem;">
                    </label>
                    <label style="display:grid; gap:4px; color:#64748b; font-size:0.72rem;">Địa chỉ giao
                      <textarea name="address" required maxlength="500" rows="2" style="width:100%; padding:8px 9px; border:1px solid #cbd5e1; border-radius:7px; font-size:0.78rem; resize:vertical;">${escapeHtml(record.address || '')}</textarea>
                    </label>
                    <label style="display:grid; gap:4px; color:#64748b; font-size:0.72rem;">Ghi chú của khách
                      <textarea name="notes" maxlength="1000" rows="2" style="width:100%; padding:8px 9px; border:1px solid #cbd5e1; border-radius:7px; font-size:0.78rem; resize:vertical;">${escapeHtml(customerNote)}</textarea>
                    </label>
                    <div style="display:flex; justify-content:flex-end; gap:7px;">
                      <button type="button" class="secondary-button" id="order-detail-recipient-cancel" style="height:32px; padding:0 10px; font-size:0.72rem;">Hủy</button>
                      <button type="submit" class="primary-button" id="order-detail-recipient-save" style="height:32px; padding:0 10px; font-size:0.72rem;">Lưu thay đổi</button>
                    </div>
                  </form>
                </section>
                <section style="${orderCardStyle}">
                  <h3 style="margin:0 0 6px; font-size:0.88rem; color:#334155;">Thanh toán</h3>
                  ${orderInfoRow('Phương thức', record.paymentLabel || 'Tiền mặt (COD)')}
                  <div style="padding-top:4px;">
                    <span style="display:block; color:#94a3b8; font-size:0.72rem;">Trạng thái</span>
                    <span class="status-pill ${paymentStatusLabel === 'Đã thu tiền' ? 'status-active' : 'status-hidden'}">${paymentStatusLabel}</span>
                  </div>
                </section>
              </aside>
            </div>
          `;

          const saveOrderStatus = async (nextStatus) => {
            const previousStatus = record.status;
            record.status = nextStatus;
            if (!await persist('orders', 'save', record)) {
              record.status = previousStatus;
              try {
                localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
              } catch (error) {
                console.warn('[Order detail] Could not restore local data:', error);
              }
              renderAll();
              openDetailModal('orders', record);
              return;
            }
            renderAll();
            openDetailModal('orders', record);
            showToast(`Đơn hàng #${cleanOrderCode} đã chuyển sang "${nextStatus}".`);
          };

          bodyEl.querySelector('#order-detail-confirm')?.addEventListener('click', () => saveOrderStatus('Đã xác nhận'));
          bodyEl.querySelector('#order-detail-cancel')?.addEventListener('click', () => {
            if (window.confirm(`Bạn có chắc muốn hủy đơn hàng #${cleanOrderCode} không?`)) {
              saveOrderStatus('Đã hủy');
            }
          });
          const recipientSummary = bodyEl.querySelector('#order-detail-recipient-summary');
          const recipientForm = bodyEl.querySelector('#order-detail-recipient-form');
          bodyEl.querySelector('#order-detail-edit-recipient')?.addEventListener('click', () => {
            recipientSummary.hidden = true;
            recipientForm.hidden = false;
          });
          bodyEl.querySelector('#order-detail-recipient-cancel')?.addEventListener('click', () => {
            recipientForm.reset();
            recipientSummary.hidden = false;
            recipientForm.hidden = true;
          });
          recipientForm?.addEventListener('submit', async (event) => {
            event.preventDefault();
            const saveButton = bodyEl.querySelector('#order-detail-recipient-save');
            const formValues = Object.fromEntries(new FormData(recipientForm).entries());
            saveButton.disabled = true;
            saveButton.textContent = 'Đang lưu...';
            try {
              const response = await fetch('api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                  action: 'update_order_recipient',
                  orderCode: cleanOrderCode,
                  name: formValues.name,
                  phone: formValues.phone,
                  address: formValues.address,
                  notes: formValues.notes
                })
              });
              const contentType = response.headers.get('content-type') || '';
              if (!contentType.includes('application/json')) {
                throw new Error(response.status === 401
                  ? 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'
                  : 'Máy chủ không trả về phản hồi JSON. Vui lòng tải lại trang hoặc kiểm tra nhật ký máy chủ.');
              }
              const result = await response.json();
              if (!response.ok || !result.success) throw new Error(result.message || 'Không thể cập nhật thông tin người nhận.');
              record.customer = result.data.name;
              record.phone = result.data.phone;
              record.address = result.data.address;
              record.notes = result.data.notes;
              record.recipient = {
                ...(record.recipient && typeof record.recipient === 'object' ? record.recipient : {}),
                name: record.customer,
                phone: record.phone,
                address: record.address
              };
              saveRealtimeSnapshot();
              try {
                const channel = new BroadcastChannel('fastfood_realtime');
                channel.postMessage({
                  type: 'order:updated',
                  data: {
                    id: cleanOrderCode,
                    orderCode: cleanOrderCode,
                    customerName: record.customer,
                    phone: record.phone,
                    address: record.address,
                    notes: record.notes,
                    recipient: record.recipient
                  }
                });
                channel.close();
              } catch (error) {
                console.warn('[Order recipient update broadcast]', error);
              }
              renderAll();
              openDetailModal('orders', record);
              showToast('Đã cập nhật thông tin người nhận.');
            } catch (error) {
              showToast(error.message || 'Không thể cập nhật thông tin người nhận.', true);
              saveButton.disabled = false;
              saveButton.textContent = 'Lưu thay đổi';
            }
          });
          bodyEl.querySelector('#order-detail-shipper')?.addEventListener('change', async (event) => {
            const select = event.currentTarget;
            const previousShipperId = record.shipperId ? String(record.shipperId) : '';
            const nextShipperId = select.value;
            if (nextShipperId === previousShipperId) return;
            select.disabled = true;
            try {
              const response = await fetch('api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                  action: 'assign_shipper',
                  orderCode: cleanOrderCode,
                  shipperId: nextShipperId ? Number(nextShipperId) : 0
                })
              });
              const contentType = response.headers.get('content-type') || '';
              if (!contentType.includes('application/json')) {
                throw new Error(response.status === 401
                  ? 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'
                  : 'Máy chủ không trả về phản hồi JSON. Vui lòng tải lại trang hoặc kiểm tra nhật ký máy chủ.');
              }
              const result = await response.json();
              if (!response.ok || !result.success) throw new Error(result.message || 'Không thể phân công tài xế.');
              record.shipperId = result.data.shipperId;
              record.shipperName = result.data.shipperName;
              record.shipperPhone = result.data.shipperPhone;
              renderAll();
              openDetailModal('orders', record);
              showToast(result.message || 'Đã cập nhật tài xế giao hàng.');
            } catch (error) {
              select.value = previousShipperId;
              showToast(error.message || 'Không thể phân công tài xế.', true);
            } finally {
              select.disabled = false;
            }
          });
        } else {
          const schema = schemas[collection];
          titleEl.textContent = `Chi tiết ${schema ? schema.singular : 'bản ghi'}`;
          subEl.textContent = record.name || record.orderNo || record.email || '';
          const rows = (schema ? schema.columns : []).map((col) => {
            let val = record[col.key] ?? '';
            if (col.key === 'price' || col.key === 'total') {
              val = new Intl.NumberFormat('vi-VN').format(Number(val) || 0) + 'đ';
            }
            return `
              <div style="display:grid; grid-template-columns:150px 1fr; gap:12px; padding:10px 0; border-bottom:1px solid #f1f5f9; font-size:0.88rem;">
                <strong style="color:#475569;">${escapeHtml(col.label)}</strong>
                <span style="color:#0f172a; word-break:break-word;">${escapeHtml(val || '—')}</span>
              </div>
            `;
          }).join('');
          const extraCreated = (record.createdAt || record.createdAtFormatted)
            ? `<div style="display:grid; grid-template-columns:150px 1fr; gap:12px; padding:10px 0; border-bottom:1px solid #f1f5f9; font-size:0.88rem;"><strong style="color:#475569;">Ngày giờ tạo</strong><span style="color:#0f172a;">${escapeHtml(record.createdAt ? formatVietnamDateTime(record.createdAt) : record.createdAtFormatted)}</span></div>`
            : '';
          const extraDesc = record.description
            ? `<div style="margin-top:12px; padding:12px; background:#f8fafc; border-radius:10px; font-size:0.86rem; color:#334155;"><strong>Mô tả:</strong><br>${escapeHtml(record.description)}</div>`
            : '';
          bodyEl.innerHTML = `${rows}${extraCreated}${extraDesc}`;
        }

        const actionBar = document.createElement('div');
        actionBar.style.cssText = 'display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:18px;padding-bottom:14px;border-bottom:1px solid #e2e8f0;';
        const detailActionButtonStyle = 'height:38px;width:120px;min-width:120px;display:inline-flex;align-items:center;justify-content:center;padding:0 12px;font-weight:700;box-sizing:border-box;';
        const backBtn = document.createElement('button');
        backBtn.type = 'button';
        backBtn.className = 'secondary-button';
        backBtn.style.cssText = detailActionButtonStyle;
        backBtn.textContent = '← Quay lại';
        backBtn.title = (collection === 'products' && backToCategory)
          ? `Quay lại danh mục "${backToCategory.name || ''}"`
          : 'Quay lại danh sách';
        backBtn.addEventListener('click', goBack);
        actionBar.appendChild(backBtn);
        if (canEdit && collection !== 'orders') {
          const editBtnTop = document.createElement('button');
          editBtnTop.type = 'button';
          editBtnTop.className = 'primary-button';
          editBtnTop.style.cssText = detailActionButtonStyle;
          editBtnTop.textContent = collection === 'orders'
            ? '✎ Cập nhật đơn'
            : collection === 'categories' ? '✎ Sửa danh mục' : '✎ Chỉnh sửa';
          editBtnTop.addEventListener('click', goEdit);
          actionBar.appendChild(editBtnTop);
        }
        bodyEl.prepend(actionBar);
        window.scrollTo({ top: 0, behavior: 'smooth' });
      }

      const sidebar = document.getElementById('sidebar');
      const backdrop = document.getElementById('mobile-backdrop');
      const mobileMenuButton = document.getElementById('mobile-menu');
      const sidebarCloseBtn = document.getElementById('sidebar-close-btn');

      function closeMobileMenu() {
        sidebar.classList.remove('open');
        backdrop.classList.remove('open');
        mobileMenuButton.setAttribute('aria-expanded', 'false');
      }
      mobileMenuButton.addEventListener('click', () => {
        const isOpen = sidebar.classList.toggle('open');
        backdrop.classList.toggle('open', isOpen);
        mobileMenuButton.setAttribute('aria-expanded', String(isOpen));
      });
      backdrop.addEventListener('click', closeMobileMenu);
      sidebarCloseBtn?.addEventListener('click', closeMobileMenu);

      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && sidebar.classList.contains('open')) {
          closeMobileMenu();
        }
      });

      window.addEventListener('resize', () => {
        if (window.innerWidth >= 768) {
          closeMobileMenu();
        }
      });

      // === Draggable Horizontal Sidebar Resizer ===
      const resizer = document.getElementById('sidebar-resizer');
      const mainContent = document.querySelector('.main');
      const DEFAULT_SIDEBAR_WIDTH = 260;
      const MIN_SIDEBAR_WIDTH = 200;
      const MAX_SIDEBAR_WIDTH = 460;

      function applySidebarWidth(width) {
        if (window.innerWidth < 768) {
          sidebar.style.width = '';
          if (mainContent) {
            mainContent.style.marginLeft = '';
            mainContent.style.width = '';
          }
          if (resizer) resizer.style.left = '';
          return;
        }
        sidebar.style.width = width + 'px';
        if (resizer) resizer.style.left = width + 'px';
        if (mainContent) {
          mainContent.style.marginLeft = width + 'px';
          mainContent.style.width = `calc(100% - ${width}px)`;
        }
      }

      // Restore saved width from localStorage on load
      const savedSidebarWidth = localStorage.getItem('fastfood_admin_sidebar_width');
      if (savedSidebarWidth && window.innerWidth >= 768) {
        const parsed = parseInt(savedSidebarWidth, 10);
        if (!isNaN(parsed) && parsed >= MIN_SIDEBAR_WIDTH && parsed <= MAX_SIDEBAR_WIDTH) {
          applySidebarWidth(parsed);
        }
      }

      if (resizer) {
        let isDragging = false;
        let startX = 0;
        let startWidth = 0;

        resizer.addEventListener('mousedown', (e) => {
          if (e.button !== 0) return;
          isDragging = true;
          startX = e.clientX;
          startWidth = sidebar.getBoundingClientRect().width;
          resizer.classList.add('is-dragging');
          document.body.classList.add('is-resizing-sidebar');
          e.preventDefault();
        });

        document.addEventListener('mousemove', (e) => {
          if (!isDragging) return;
          const deltaX = e.clientX - startX;
          let newWidth = Math.round(startWidth + deltaX);
          if (newWidth < MIN_SIDEBAR_WIDTH) newWidth = MIN_SIDEBAR_WIDTH;
          if (newWidth > MAX_SIDEBAR_WIDTH) newWidth = MAX_SIDEBAR_WIDTH;
          applySidebarWidth(newWidth);
        });

        document.addEventListener('mouseup', () => {
          if (!isDragging) return;
          isDragging = false;
          resizer.classList.remove('is-dragging');
          document.body.classList.remove('is-resizing-sidebar');
          const finalWidth = sidebar.getBoundingClientRect().width;
          localStorage.setItem('fastfood_admin_sidebar_width', Math.round(finalWidth));
        });

        resizer.addEventListener('dblclick', () => {
          applySidebarWidth(DEFAULT_SIDEBAR_WIDTH);
          localStorage.setItem('fastfood_admin_sidebar_width', DEFAULT_SIDEBAR_WIDTH);
        });
      }

      const urlParams = new URLSearchParams(window.location.search);
      const navEntry = performance.getEntriesByType?.('navigation')?.[0];
      const isReloadNav = navEntry ? navEntry.type === 'reload' : false;
      let savedTab = '';
      try { savedTab = isReloadNav ? (sessionStorage.getItem(ADMIN_SECTION_STORAGE_KEY) || '') : ''; } catch {}
      const hashSection = window.location.hash ? window.location.hash.replace(/^#/, '') : '';
      const initialSection = urlParams.get('section') || hashSection || savedTab;
      if (initialSection) {
        const safeSec = (window.CSS && typeof window.CSS.escape === 'function') ? window.CSS.escape(initialSection) : initialSection;
        const targetBtn = document.querySelector(`.nav-item[data-section="${safeSec}"]`);
        if (targetBtn) {
          activeSection = initialSection;
          persistAdminSection(activeSection);
          document.querySelectorAll('.nav-item').forEach((item) => {
            item.classList.toggle('active', item === targetBtn);
            if (item === targetBtn) item.setAttribute('aria-current', 'page');
            else item.removeAttribute('aria-current');
          });
        }
      }
      window.addEventListener('hashchange', () => {
        const nextSection = window.location.hash ? window.location.hash.replace(/^#/, '') : 'dashboard';
        const safeSec = (window.CSS && typeof window.CSS.escape === 'function') ? window.CSS.escape(nextSection) : nextSection;
        const targetBtn = document.querySelector(`.nav-item[data-section="${safeSec}"]`);
        if (targetBtn && nextSection !== activeSection) {
          activeSection = nextSection;
          try { sessionStorage.setItem(ADMIN_SECTION_STORAGE_KEY, activeSection); } catch {}
          document.querySelectorAll('.nav-item').forEach((item) => {
            item.classList.toggle('active', item === targetBtn);
            if (item === targetBtn) item.setAttribute('aria-current', 'page');
            else item.removeAttribute('aria-current');
          });
          renderSection();
        }
      });

      // === Trợ lý AI Co-pilot Chatbot Section Logic ===
      const aiBotMessages = document.getElementById('ai-bot-messages');
      const aiBotForm = document.getElementById('ai-bot-form');
      const aiBotInput = document.getElementById('ai-bot-input');
      const aiBotSendBtn = document.getElementById('ai-bot-send-btn');
      const btnClearAi = document.getElementById('btn-clear-ai-history');

      function formatAiMarkdown(text) {
        if (!text) return '';
        let escaped = escapeHtml(text);
        // Chuyển link Markdown [text](url) sang thẻ <a> an toàn
        escaped = escaped.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+|\/[^\s)]+|\.\.\/[^\s)]+|[a-zA-Z0-9_-]+\.php[^\s)]*)\)/g, function (_, label, url) {
          return `<a href="${url}" target="_blank" rel="noopener noreferrer" style="color:#ea580c; font-weight:700; text-decoration:underline;">${label}</a>`;
        });
        // Chuyển inline code `...` và **bold** và *italic*
        escaped = escaped.replace(/`([^`]+)`/g, '<code style="background:#f1f5f9;padding:1px 5px;border-radius:4px;font-size:11.5px;">$1</code>');
        escaped = escaped.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
        escaped = escaped.replace(/(^|[^*])\*([^*\n]+)\*/g, '$1<em>$2</em>');
        const lines = escaped.split('\n');
        const formatted = [];
        let inList = false;
        lines.forEach((line) => {
          const trimmed = line.trim();
          if (trimmed.startsWith('- ') || trimmed.startsWith('• ')) {
            if (!inList) {
              formatted.push('<ul>');
              inList = true;
            }
            formatted.push(`<li>${trimmed.replace(/^[-•]\s*/, '')}</li>`);
          } else if (trimmed.startsWith('&gt; ') || trimmed.startsWith('> ')) {
            if (inList) {
              formatted.push('</ul>');
              inList = false;
            }
            formatted.push(`<blockquote>${trimmed.replace(/^(&gt;|>)\s*/, '')}</blockquote>`);
          } else {
            if (inList) {
              formatted.push('</ul>');
              inList = false;
            }
            if (trimmed) {
              formatted.push(`<p>${trimmed}</p>`);
            }
          }
        });
        if (inList) formatted.push('</ul>');
        return formatted.join('');
      }

      const defaultAiWelcomeHtml = `
        <article class="ai-chat-bubble assistant">
          <div class="bubble-header">
            <span class="bubble-avatar" style="color:#ea580c;">${ffIcon('headset', 15)}</span>
            <strong>Trợ lý AI FASTFOOD</strong>
            <span class="bubble-time">Sẵn sàng</span>
          </div>
          <div class="bubble-body">
            <p>Xin chào <strong>Quản trị viên</strong>! Tôi là <strong>FASTFOOD AI Co-pilot</strong>, trợ lý ảo thông minh đồng hành cùng bạn trong việc quản lý và phát triển nền tảng đặt đồ ăn.</p>
            <p>Bạn có thể hỏi tôi bất kỳ nghiệp vụ nào:</p>
            <ul>
              <li><span style="display:inline-flex;align-items:center;color:#ea580c;vertical-align:middle;margin-right:4px;">${ffIcon('chart', 14)}</span> <strong>Doanh thu &amp; Vận hành:</strong> Phân tích giờ cao điểm, xu hướng đặt món của các quán Buôn Ma Thuột.</li>
              <li><span style="display:inline-flex;align-items:center;color:#2563eb;vertical-align:middle;margin-right:4px;">${ffIcon('clipboard', 14)}</span> <strong>Chính sách hệ thống:</strong> Quy tắc tăng 3% phí ship khi hủy đơn, điều kiện áp dụng mã giảm giá.</li>
              <li><span style="display:inline-flex;align-items:center;color:#7c3aed;vertical-align:middle;margin-right:4px;">${ffIcon('edit', 14)}</span> <strong>Soạn thảo nội dung:</strong> Viết tin nhắn CSKH, kịch bản giải quyết khiếu nại, thông báo ưu đãi.</li>
              <li><span style="display:inline-flex;align-items:center;color:#059669;vertical-align:middle;margin-right:4px;">${ffIcon('utensils', 14)}</span> <strong>Thực đơn &amp; Quán ăn:</strong> Quản lý danh sách 260 món ăn, giá tiền và tùy chọn topping.</li>
            </ul>
          </div>
          <div class="ai-prompt-suggestions">
            <button type="button" class="prompt-chip" data-prompt="Phân tích tình hình doanh thu và các giờ cao điểm đặt món">${ffIcon('trending', 13)}<span>Phân tích doanh thu &amp; Giờ cao điểm</span></button>
            <button type="button" class="prompt-chip" data-prompt="Chính sách phí giao hàng và quy tắc tăng 3% khi khách hủy đơn như thế nào?">${ffIcon('clipboard', 13)}<span>Chính sách phí ship &amp; Hủy đơn</span></button>
            <button type="button" class="prompt-chip" data-prompt="Soạn mẫu thông báo khuyến mãi giảm giá 50K cuối tuần cho khách">${ffIcon('edit', 13)}<span>Soạn tin nhắn khuyến mãi cuối tuần</span></button>
            <button type="button" class="prompt-chip" data-prompt="Hướng dẫn quy trình chuẩn xử lý khi khách hàng đánh giá 1 sao vì đồ ăn giao trễ">${ffIcon('shield', 13)}<span>Cách xử lý khiếu nại khách hàng 1 sao</span></button>
          </div>
        </article>
      `;

      btnClearAi?.addEventListener('click', () => {
        if (!aiBotMessages) return;
        aiBotMessages.innerHTML = defaultAiWelcomeHtml;
        showToast('Đã bắt đầu phiên làm việc mới với Trợ lý AI.');
      });

      aiBotMessages?.addEventListener('click', (event) => {
        const chip = event.target.closest('.prompt-chip');
        if (!chip) return;
        const promptText = chip.dataset.prompt;
        if (promptText && aiBotInput && aiBotForm) {
          aiBotInput.value = promptText;
          aiBotForm.dispatchEvent(new Event('submit', { cancelable: true }));
        }
      });

      aiBotForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const prompt = aiBotInput?.value.trim();
        if (!prompt || !aiBotMessages) return;

        const nowStr = new Intl.DateTimeFormat('vi-VN', { hour: '2-digit', minute: '2-digit' }).format(new Date());

        // Render user message
        const userBubble = document.createElement('article');
        userBubble.className = 'ai-chat-bubble user';
        userBubble.innerHTML = `
          <div class="bubble-header">
            <span class="bubble-avatar">${ffIcon('user', 14)}</span>
            <strong>Bạn (Admin)</strong>
            <span class="bubble-time">${nowStr}</span>
          </div>
          <div class="bubble-body">
            <p>${escapeHtml(prompt)}</p>
          </div>
        `;
        aiBotMessages.appendChild(userBubble);
        aiBotInput.value = '';
        aiBotMessages.scrollTop = aiBotMessages.scrollHeight;

        // Render thinking indicator
        const thinkingBubble = document.createElement('article');
        thinkingBubble.className = 'ai-chat-bubble assistant';
        thinkingBubble.innerHTML = `
          <div class="bubble-header">
            <span class="bubble-avatar" style="color:#ea580c;">${ffIcon('headset', 15)}</span>
            <strong>Trợ lý AI FASTFOOD</strong>
            <span class="bubble-time">Đang suy nghĩ...</span>
          </div>
          <div class="bubble-body">
            <p style="display:inline-flex;align-items:center;gap:6px;">${ffIcon('sparkles', 14)}<em>Đang phân tích dữ liệu và soạn câu trả lời chuyên sâu...</em></p>
          </div>
        `;
        aiBotMessages.appendChild(thinkingBubble);
        aiBotMessages.scrollTop = aiBotMessages.scrollHeight;
        if (aiBotSendBtn) aiBotSendBtn.disabled = true;

        try {
          const response = await fetch('api.php?action=admin_ai_copilot', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'admin_ai_copilot', prompt }),
          });
          const result = await response.json();
          thinkingBubble.remove();
          if (!response.ok || !result.success) {
            throw new Error(result.message || 'Không thể nhận phản hồi từ Trợ lý AI.');
          }

          const replyHtml = formatAiMarkdown(result.data?.reply || 'Tôi đã ghi nhận yêu cầu của bạn.');
          const suggestions = Array.isArray(result.data?.suggestions) ? result.data.suggestions : [];
          const sugHtml = suggestions.length
            ? `<div class="ai-prompt-suggestions">${suggestions.map((s) => `<button type="button" class="prompt-chip" data-prompt="${escapeHtml(s)}">${escapeHtml(s)}</button>`).join('')}</div>`
            : '';
          const replyBubble = document.createElement('article');
          replyBubble.className = 'ai-chat-bubble assistant';
          replyBubble.innerHTML = `
            <div class="bubble-header">
              <span class="bubble-avatar" style="color:#ea580c;">${ffIcon('headset', 15)}</span>
              <strong>Trợ lý AI FASTFOOD</strong>
              <span class="bubble-time">${new Intl.DateTimeFormat('vi-VN', { hour: '2-digit', minute: '2-digit' }).format(new Date())}</span>
            </div>
            <div class="bubble-body">
              ${replyHtml}
            </div>
            ${sugHtml}
          `;
          aiBotMessages.appendChild(replyBubble);
          aiBotMessages.scrollTop = aiBotMessages.scrollHeight;
        } catch (err) {
          thinkingBubble.remove();
          const errBubble = document.createElement('article');
          errBubble.className = 'ai-chat-bubble assistant';
          errBubble.innerHTML = `
            <div class="bubble-header">
              <span class="bubble-avatar" style="color:#e11d48;">${ffIcon('alert', 15)}</span>
              <strong style="color:#e11d48;">Lỗi Trợ lý AI</strong>
            </div>
            <div class="bubble-body">
              <p style="color:#e11d48;">Rất tiếc: ${escapeHtml(err.message)}</p>
            </div>
          `;
          aiBotMessages.appendChild(errBubble);
          aiBotMessages.scrollTop = aiBotMessages.scrollHeight;
        } finally {
          if (aiBotSendBtn) aiBotSendBtn.disabled = false;
          aiBotInput?.focus();
        }
      });

      // === Best Seller & Flash Deal Management Logic ===
      const bsTitleInput = document.getElementById('bs-cfg-title');
      const bsSubtitleInput = document.getElementById('bs-cfg-subtitle');
      const bsBadgeInput = document.getElementById('bs-cfg-badge');
      const bsTimerEnabled = document.getElementById('bs-cfg-timer-enabled');
      const bsEndTimeInput = document.getElementById('bs-cfg-endtime');
      const bsEndDatePart = document.getElementById('bs-cfg-enddate');
      const bsEndTimePart = document.getElementById('bs-cfg-endtime-part');
      const bsEndTimeGroup = document.getElementById('bs-endtime-group');
      const bsSearchInput = document.getElementById('bs-search-product');

      const prevTitle = document.getElementById('preview-bs-title');
      const prevSubtitle = document.getElementById('preview-bs-subtitle');
      const prevBadge = document.getElementById('preview-bs-badge');
      const prevTimer = document.getElementById('preview-bs-timer');
      const prevDays = document.getElementById('preview-bs-days');
      const prevHours = document.getElementById('preview-bs-hours');
      const prevMinutes = document.getElementById('preview-bs-minutes');
      const prevSeconds = document.getElementById('preview-bs-seconds');
      const prevProductsEl = document.getElementById('preview-bs-products');
      const prevCount = document.getElementById('preview-selected-count');
      const filterSelectedCount = document.getElementById('bs-filter-selected-count');
      let bsActiveFilter = 'all';

      function syncHiddenEndTimeFromParts() {
        if (!bsEndTimeInput) return;
        const d = bsEndDatePart?.value || '';
        const t = bsEndTimePart?.value || '23:59';
        bsEndTimeInput.value = d ? `${d}T${t}` : '';
        updatePreviewCountdown();
      }

      function updatePreviewCountdown() {
        if (!prevHours || !prevMinutes || !prevSeconds) return;
        const raw = bsEndTimeInput?.value || '';
        if (!raw) {
          if (prevDays) prevDays.textContent = '00';
          prevHours.textContent = '00';
          prevMinutes.textContent = '00';
          prevSeconds.textContent = '00';
          return;
        }
        const targetMs = new Date(raw.replace('T', ' ').replace(/-/g, '/') + ':00').getTime();
        let diff = Number.isFinite(targetMs) ? Math.max(0, Math.floor((targetMs - Date.now()) / 1000)) : 0;
        const days = Math.floor(diff / 86400);
        diff %= 86400;
        const hrs = Math.floor(diff / 3600);
        diff %= 3600;
        const mins = Math.floor(diff / 60);
        const secs = diff % 60;
        if (prevDays) prevDays.textContent = String(days).padStart(2, '0');
        prevHours.textContent = String(hrs).padStart(2, '0');
        prevMinutes.textContent = String(mins).padStart(2, '0');
        prevSeconds.textContent = String(secs).padStart(2, '0');
      }

      function syncTimerVisibility() {
        const isEnabled = Boolean(bsTimerEnabled?.checked);
        if (bsEndTimeGroup) bsEndTimeGroup.style.display = isEnabled ? 'block' : 'none';
        if (prevTimer) prevTimer.style.display = isEnabled ? 'inline-flex' : 'none';
      }

      function createConfigAutosave(saveConfig, statusId) {
        const status = document.getElementById(statusId);
        let timer = null;
        let saveQueue = Promise.resolve();
        let revision = 0;

        return () => {
          const currentRevision = ++revision;
          window.clearTimeout(timer);
          if (status) status.textContent = 'Đang chờ lưu...';
          timer = window.setTimeout(() => {
            if (status) status.textContent = 'Đang lưu...';
            saveQueue = saveQueue
              .catch(() => {})
              .then(saveConfig)
              .then(() => {
                if (status && currentRevision === revision) status.textContent = 'Đã tự lưu';
              })
              .catch((error) => {
                if (status && currentRevision === revision) status.textContent = 'Lưu thất bại';
                showToast('Không thể tự lưu: ' + (error.message || 'Lỗi không xác định.'), true);
              });
          }, 500);
        };
      }

      function renderPreviewProducts() {
        const checkedBoxes = Array.from(document.querySelectorAll('.bs-prod-checkbox:checked'));
        if (prevCount) prevCount.textContent = checkedBoxes.length;
        if (filterSelectedCount) filterSelectedCount.textContent = checkedBoxes.length;
        if (!prevProductsEl) return;

        if (checkedBoxes.length === 0) {
          prevProductsEl.innerHTML = '<div style="grid-column:1 / -1; background:rgba(255,255,255,0.16); border:1px dashed rgba(255,255,255,0.4); border-radius:10px; padding:14px; text-align:center; font-size:12px; color:#fff;">Chưa chọn món nào — hãy tick chọn món ăn ở mục 3 bên dưới.</div>';
          return;
        }

        const previewItems = checkedBoxes.slice(0, 4).map((cb) => {
          const card = cb.closest('.bs-prod-card');
          const title = card?.dataset.title || '';
          const price = card?.dataset.price || '';
          const oldPrice = card?.dataset.oldPrice || '';
          const discPct = Number(card?.dataset.discountPct || 0);
          const img = card?.dataset.img || '';
          const oldHtml = oldPrice ? ` <del style="color:#94a3b8;font-weight:500;font-size:10px;">${escapeHtml(oldPrice)}</del>` : '';
          const pctHtml = discPct > 0 ? ` <span class="cell-discount-badge">-${discPct}%</span>` : '';
          return `
            <div class="bs-preview-mini-card">
              <img src="${escapeHtml(img)}" alt="${escapeHtml(title)}">
              <div class="bs-preview-mini-info">
                <strong class="bs-preview-mini-name">${escapeHtml(title)}</strong>
                <span class="bs-preview-mini-price">${escapeHtml(price)}${oldHtml}${pctHtml}</span>
              </div>
            </div>
          `;
        }).join('');

        const extraNote = checkedBoxes.length > 4
          ? `<div style="grid-column:1 / -1; text-align:right; font-size:11px; color:rgba(255,255,255,0.92); font-weight:600;">+ ${checkedBoxes.length - 4} món khác sẽ hiển thị cùng trên Trang Chủ</div>`
          : '';
        prevProductsEl.innerHTML = previewItems + extraNote;
      }

      function applyProductFilter() {
        const term = (bsSearchInput?.value || '').trim().toLowerCase();
        document.querySelectorAll('.bs-prod-card').forEach(card => {
          const name = card.dataset.name || '';
          const cb = card.querySelector('.bs-prod-checkbox');
          const matchesTerm = !term || name.includes(term);
          const matchesTab = bsActiveFilter !== 'selected' || Boolean(cb?.checked);
          card.style.display = (matchesTerm && matchesTab) ? 'flex' : 'none';
        });
      }

      // Bind input to live preview
      bsTitleInput?.addEventListener('input', () => {
        if (prevTitle) prevTitle.textContent = bsTitleInput.value.trim() || 'Món Ăn Bán Chạy Nhất';
        scheduleBestsellerAutosave();
      });
      bsSubtitleInput?.addEventListener('input', () => {
        if (prevSubtitle) prevSubtitle.textContent = bsSubtitleInput.value.trim() || '';
        scheduleBestsellerAutosave();
      });
      bsBadgeInput?.addEventListener('input', () => {
        const val = bsBadgeInput.value.trim();
        if (prevBadge) {
          prevBadge.textContent = val;
          prevBadge.style.display = val ? 'inline-flex' : 'none';
        }
        scheduleBestsellerAutosave();
      });
      bsTimerEnabled?.addEventListener('change', () => {
        syncTimerVisibility();
        scheduleBestsellerAutosave();
      });
      bsEndDatePart?.addEventListener('change', () => {
        document.querySelectorAll('#bs-endtime-group .bs-preset-btn').forEach(b => b.classList.remove('is-active'));
        syncHiddenEndTimeFromParts();
        scheduleBestsellerAutosave();
      });
      bsEndTimePart?.addEventListener('change', () => {
        document.querySelectorAll('#bs-endtime-group .bs-preset-btn').forEach(b => b.classList.remove('is-active'));
        syncHiddenEndTimeFromParts();
        scheduleBestsellerAutosave();
      });

      // Preset buttons (+6h, +12h, etc.) scoped to Best Seller
      document.querySelectorAll('#bs-endtime-group .bs-preset-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          const hours = parseInt(btn.dataset.hours || '24');
          const target = new Date(Date.now() + hours * 3600 * 1000);
          const yyyy = target.getFullYear();
          const mm = String(target.getMonth() + 1).padStart(2, '0');
          const dd = String(target.getDate()).padStart(2, '0');
          const hh = String(target.getHours()).padStart(2, '0');
          const mi = String(target.getMinutes()).padStart(2, '0');
          if (bsEndDatePart) bsEndDatePart.value = `${yyyy}-${mm}-${dd}`;
          if (bsEndTimePart) bsEndTimePart.value = `${hh}:${mi}`;
          if (bsEndTimeInput) bsEndTimeInput.value = `${yyyy}-${mm}-${dd}T${hh}:${mi}`;
          document.querySelectorAll('#bs-endtime-group .bs-preset-btn').forEach(b => b.classList.remove('is-active'));
          btn.classList.add('is-active');
          updatePreviewCountdown();
          scheduleBestsellerAutosave();
          showToast(`Đã chỉnh thời gian kết thúc: +${hours} tiếng`, false);
        });
      });

      // Product selection checkboxes
      document.querySelectorAll('.bs-prod-checkbox').forEach(cb => {
        cb.addEventListener('change', () => {
          const card = cb.closest('.bs-prod-card');
          if (card) card.classList.toggle('is-selected', cb.checked);
          renderPreviewProducts();
          applyProductFilter();
        });
      });

      // Filter tabs (Tất cả / Đã chọn)
      document.querySelectorAll('.bs-filter-tab').forEach(tab => {
        tab.addEventListener('click', () => {
          bsActiveFilter = tab.dataset.bsFilter || 'all';
          document.querySelectorAll('.bs-filter-tab').forEach(t => t.classList.toggle('is-active', t === tab));
          applyProductFilter();
        });
      });

      const monthlyTopProductIds = <?= $monthlyTopIdsJson ?? '[]' ?>;

      // Search in product selection grid
      bsSearchInput?.addEventListener('input', applyProductFilter);

      // Initialize preview state & live ticker
      syncTimerVisibility();
      renderPreviewProducts();
      updatePreviewCountdown();
      setInterval(updatePreviewCountdown, 1000);

      // Toggle bulk original-price discount bar on Products section
      document.getElementById('toggle-bulk-discount-btn')?.addEventListener('click', () => {
        const bar = document.getElementById('products-bulk-discount-bar');
        if (bar) bar.hidden = !bar.hidden;
      });

      function syncUpdatedProductPrices(updatedList) {
        if (!Array.isArray(updatedList) || !updatedList.length) return;
        const mapById = new Map(updatedList.map(item => [Number(item.id), item]));
        data.products = data.products.map((prod) => {
          const u = mapById.get(Number(prod.id));
          if (!u) return prod;
          return { ...prod, price: Number(u.base_price), discountPrice: Number(u.discount_price) };
        });
        document.querySelectorAll('.bs-prod-card, .fs-prod-card').forEach((card) => {
          const pid = Number(card.dataset.id || card.querySelector('.bs-prod-checkbox, .fs-prod-checkbox')?.value || 0);
          const u = mapById.get(pid);
          if (!u) return;
          const baseP = Number(u.base_price);
          const discP = Number(u.discount_price);
          const hasDisc = discP > 0 && discP < baseP;
          const sellP = hasDisc ? discP : baseP;
          const pct = hasDisc ? Math.round(((baseP - discP) / baseP) * 100) : 0;
          const sellStr = money(sellP);
          const oldStr = hasDisc ? money(baseP) : '';
          card.dataset.price = sellStr;
          card.dataset.oldPrice = oldStr;
          card.dataset.discountPct = String(pct);
          const priceEl = card.querySelector('.bs-prod-price');
          if (priceEl) {
            priceEl.innerHTML = hasDisc
              ? `${escapeHtml(sellStr)} <del style="color:#94a3b8;font-weight:500;font-size:11px;">${escapeHtml(oldStr)}</del> <span class="cell-discount-badge">-${pct}%</span>`
              : escapeHtml(sellStr);
          }
        });
        renderPreviewProducts();
        if (typeof renderTable === 'function' && sections[activeSection]?.collection === 'products') {
          renderTable();
        }
      }

      async function applyBulkOriginalDiscount({ scope, mode, percent, button, sendEmail = false }) {
        let productIds = [];
        if (scope === 'bestseller') {
          productIds = Array.from(document.querySelectorAll('.bs-prod-checkbox:checked'))
            .map(cb => Number(cb.value))
            .filter(v => v > 0);
          if (!productIds.length) {
            showToast('Vui lòng chọn ít nhất 1 món Best Seller trước khi áp dụng.', true);
            return;
          }
        } else if (scope === 'flash_sale') {
          productIds = Array.from(document.querySelectorAll('.fs-prod-checkbox:checked'))
            .map(cb => Number(cb.value))
            .filter(v => v > 0);
          if (!productIds.length) {
            showToast('Vui lòng chọn ít nhất 1 món cho Flash Sale.', true);
            return;
          }
        }
        const origHtml = button ? button.innerHTML : '';
        if (button) {
          button.disabled = true;
          button.innerHTML = '<span>Đang áp dụng...</span>';
        }
        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              action: 'apply_bulk_discount',
              scope,
              mode,
              percent,
              productIds,
              sendEmail
            })
          });
          const json = await res.json();
          if (!res.ok || !json.success) {
            throw new Error(json?.message || 'Không thể cập nhật giảm giá gốc hàng loạt.');
          }
          syncUpdatedProductPrices(json.data?.products || []);
          showToast(json.message || 'Đã cập nhật giảm giá gốc thành công!');
        } catch (err) {
          showToast(err.message || 'Lỗi khi cập nhật giá ưu đãi.', true);
        } finally {
          if (button) {
            button.disabled = false;
            button.innerHTML = origHtml;
          }
        }
      }

      function setupBulkDiscountBar(barId, { pctInputId, modeSelectId, scopeSelectId, applyBtnId, clearBtnId }) {
        const bar = document.getElementById(barId);
        if (!bar) return;
        const pctInput = document.getElementById(pctInputId);
        const modeSelect = document.getElementById(modeSelectId);
        const scopeSelect = scopeSelectId ? document.getElementById(scopeSelectId) : null;
        const applyBtn = document.getElementById(applyBtnId);
        const clearBtn = document.getElementById(clearBtnId);

        bar.querySelectorAll('.bulk-preset-pill').forEach((pill) => {
          pill.addEventListener('click', () => {
            const pct = Number(pill.dataset.pct || 20);
            if (pctInput) pctInput.value = String(pct);
            bar.querySelectorAll('.bulk-preset-pill').forEach(p => p.classList.toggle('is-active', p === pill));
          });
        });

        pctInput?.addEventListener('input', () => {
          const cur = Number(pctInput.value || 0);
          bar.querySelectorAll('.bulk-preset-pill').forEach(p => p.classList.toggle('is-active', Number(p.dataset.pct) === cur));
        });

        applyBtn?.addEventListener('click', () => {
          const pct = Math.max(1, Math.min(70, Math.round(Number(pctInput?.value || 20))));
          if (pctInput) pctInput.value = String(pct);
          const scope = scopeSelect ? scopeSelect.value : (bar.dataset.defaultScope || 'all');
          const mode = modeSelect ? modeSelect.value : 'markup';
          const sendEmail = Boolean(bar.querySelector('.bulk-send-email-cb')?.checked);
          applyBulkOriginalDiscount({ scope, mode, percent: pct, button: applyBtn, sendEmail });
        });

        clearBtn?.addEventListener('click', () => {
          const scope = scopeSelect ? scopeSelect.value : (bar.dataset.defaultScope || 'all');
          applyBulkOriginalDiscount({ scope, mode: 'markup', percent: 0, button: clearBtn });
        });
      }

      setupBulkDiscountBar('products-bulk-discount-bar', {
        pctInputId: 'prod-bulk-pct',
        modeSelectId: 'prod-bulk-mode',
        scopeSelectId: null,
        applyBtnId: 'prod-bulk-apply-btn',
        clearBtnId: 'prod-bulk-clear-btn'
      });

      setupBulkDiscountBar('bs-bulk-discount-bar', {
        pctInputId: 'bs-bulk-pct',
        modeSelectId: 'bs-bulk-mode',
        scopeSelectId: 'bs-bulk-scope',
        applyBtnId: 'bs-bulk-apply-btn',
        clearBtnId: 'bs-bulk-clear-btn'
      });

      document.querySelectorAll('.fs-prod-checkbox').forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
          if (checkbox.checked && document.querySelectorAll('.fs-prod-checkbox:checked').length > 5) {
            checkbox.checked = false;
            showToast('Flash Sale chỉ hiển thị tối đa 5 món.', true);
            return;
          }
          checkbox.closest('.fs-prod-card')?.classList.toggle('is-selected', checkbox.checked);
          scheduleFlashSaleAutosave();
        });
      });
      document.getElementById('flash-search-product')?.addEventListener('input', (event) => {
        const term = String(event.target.value || '').trim().toLowerCase();
        document.querySelectorAll('.fs-prod-card').forEach((card) => {
          card.style.display = !term || (card.dataset.name || '').includes(term) ? 'flex' : 'none';
        });
      });
      setupBulkDiscountBar('flash-bulk-discount-bar', {
        pctInputId: 'flash-bulk-pct',
        modeSelectId: 'flash-bulk-mode',
        scopeSelectId: null,
        applyBtnId: 'flash-bulk-apply-btn',
        clearBtnId: 'flash-bulk-clear-btn'
      });

      async function parseJsonSafe(res) {
        const rawText = await res.text();
        try {
          return JSON.parse(rawText);
        } catch (err) {
          throw new Error(`Máy chủ trả về phản hồi không hợp lệ (HTTP ${res.status}).`);
        }
      }

      async function saveBestsellerConfig() {
        const rawEnd = bsEndTimeInput?.value || '';
        const res = await fetch('<?= BASE_URL ?>/api/v1/realtime/content/bestseller', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Authorization': 'Bearer ' + (sessionStorage.getItem('fastfood_auth_token') || serverToken)
          },
          body: JSON.stringify({
            records: {
              title: bsTitleInput?.value.trim() || 'Món Ăn Bán Chạy Nhất (Best Sellers)',
              subtitle: bsSubtitleInput?.value.trim() || '',
              badge: bsBadgeInput?.value.trim() || '',
              timer_enabled: bsTimerEnabled?.checked ? 1 : 0,
              end_time: rawEnd ? rawEnd.replace('T', ' ') + ':00' : '',
              product_ids: monthlyTopProductIds
            }
          })
        });
        const result = await parseJsonSafe(res);
        if (!res.ok || !result.success) {
          throw new Error(result.message || 'Không thể tự lưu cấu hình Best Seller.');
        }
        try {
          new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'bestseller' });
        } catch (error) {}
      }

      const flashTimerEnabled = document.getElementById('flash-cfg-timer-enabled');
      const flashEndTimeGroup = document.getElementById('flash-endtime-group');
      const flashEndTimeHidden = document.getElementById('flash-cfg-endtime');
      const flashEndDatePart = document.getElementById('flash-cfg-enddate');
      const flashEndTimePart = document.getElementById('flash-cfg-endtime-part');
      const flashAutoRotate = document.getElementById('flash-cfg-auto-rotate');
      const flashCycleSelect = document.getElementById('flash-cfg-cycle');
      const flashForceRotateBtn = document.getElementById('flash-force-rotate-btn');
      const flashLiveCountdown = document.getElementById('flash-admin-live-countdown');
      let isAdminFlashRotating = false;

      function formatSqlDateTime(d) {
        const yyyy = d.getFullYear();
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        const dd = String(d.getDate()).padStart(2, '0');
        const hh = String(d.getHours()).padStart(2, '0');
        const mi = String(d.getMinutes()).padStart(2, '0');
        const ss = String(d.getSeconds()).padStart(2, '0');
        return `${yyyy}-${mm}-${dd} ${hh}:${mi}:${ss}`;
      }

      function setFlashEndTimeInputs(sqlStr) {
        if (!sqlStr) return;
        const norm = String(sqlStr).trim().replace('T', ' ');
        const [dPart, tPartRaw] = norm.split(/\s+/);
        if (dPart && flashEndDatePart) flashEndDatePart.value = dPart;
        if (tPartRaw && flashEndTimePart) flashEndTimePart.value = tPartRaw.slice(0, 5);
        if (flashEndTimeHidden) {
          flashEndTimeHidden.value = tPartRaw && tPartRaw.length === 5 ? `${dPart} ${tPartRaw}:00` : norm;
        }
      }

      function syncFlashEndTimeFromParts() {
        const dVal = flashEndDatePart?.value || '';
        const tVal = flashEndTimePart?.value || '23:59';
        if (dVal && flashEndTimeHidden) {
          flashEndTimeHidden.value = `${dVal} ${tVal.length === 5 ? tVal + ':00' : tVal}`;
        }
      }

      function applyRotatedFlashSaleToAdminUI(cfg, updatedProducts) {
        if (Array.isArray(updatedProducts) && updatedProducts.length) {
          syncUpdatedProductPrices(updatedProducts);
        }
        if (cfg && Array.isArray(cfg.product_ids)) {
          const selectedSet = new Set(cfg.product_ids.map(Number));
          document.querySelectorAll('.fs-prod-checkbox').forEach((cb) => {
            const isSel = selectedSet.has(Number(cb.value));
            cb.checked = isSel;
            cb.closest('.fs-prod-card')?.classList.toggle('is-selected', isSel);
          });
        }
        if (cfg && cfg.end_time) {
          setFlashEndTimeInputs(cfg.end_time);
        }
        try {
          new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'flash_sale' });
        } catch (error) {}
      }

      async function saveFlashSaleConfig() {
        const productIds = Array.from(document.querySelectorAll('.fs-prod-checkbox:checked'))
          .map((checkbox) => Number(checkbox.value))
          .filter((id) => id > 0);
        const endVal = flashEndTimeHidden?.value?.trim() || '';
        const res = await fetch('<?= BASE_URL ?>/api/v1/realtime/content/flash_sale', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Authorization': 'Bearer ' + (sessionStorage.getItem('fastfood_auth_token') || serverToken)
          },
          body: JSON.stringify({
            records: {
              title: document.getElementById('flash-cfg-title')?.value.trim() || 'Flash Sale - Món ngon giá tốt',
              subtitle: document.getElementById('flash-cfg-subtitle')?.value.trim() || '',
              badge: document.getElementById('flash-cfg-badge')?.value.trim() || '',
              timer_enabled: flashTimerEnabled?.checked ? 1 : 0,
              end_time: endVal,
              auto_rotate: flashAutoRotate?.checked ? 1 : 0,
              cycle_minutes: Math.max(1, Number(flashCycleSelect?.value || 120)),
              discount_percent: Math.max(5, Math.min(70, Number(document.getElementById('flash-bulk-pct')?.value || 20))),
              discount_mode: document.getElementById('flash-bulk-mode')?.value || 'discount',
              product_ids: productIds
            }
          })
        });
        const result = await parseJsonSafe(res);
        if (!res.ok || !result.success) {
          throw new Error(result.message || 'Không thể tự lưu cấu hình Flash Sale.');
        }
        try {
          new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'flash_sale' });
        } catch (error) {}
      }

      const scheduleBestsellerAutosave = createConfigAutosave(saveBestsellerConfig, 'bs-autosave-status');
      const scheduleFlashSaleAutosave = createConfigAutosave(saveFlashSaleConfig, 'flash-autosave-status');

      ['flash-cfg-title', 'flash-cfg-subtitle', 'flash-cfg-badge', 'flash-bulk-pct'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', scheduleFlashSaleAutosave);
      });
      ['flash-cfg-auto-rotate', 'flash-cfg-cycle', 'flash-bulk-mode'].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', scheduleFlashSaleAutosave);
      });
      flashTimerEnabled?.addEventListener('change', () => {
        if (flashEndTimeGroup) flashEndTimeGroup.style.display = flashTimerEnabled.checked ? '' : 'none';
        scheduleFlashSaleAutosave();
      });
      flashEndDatePart?.addEventListener('change', () => {
        document.querySelectorAll('#flash-endtime-group .fs-preset-btn').forEach(b => b.classList.remove('is-active'));
        syncFlashEndTimeFromParts();
        updateFlashAdminCountdown();
        scheduleFlashSaleAutosave();
      });
      flashEndTimePart?.addEventListener('change', () => {
        document.querySelectorAll('#flash-endtime-group .fs-preset-btn').forEach(b => b.classList.remove('is-active'));
        syncFlashEndTimeFromParts();
        updateFlashAdminCountdown();
        scheduleFlashSaleAutosave();
      });
      document.querySelectorAll('#flash-endtime-group .fs-preset-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          const mins = Math.max(1, parseInt(btn.dataset.minutes || '120', 10));
          const target = new Date(Date.now() + mins * 60 * 1000);
          setFlashEndTimeInputs(formatSqlDateTime(target));
          document.querySelectorAll('#flash-endtime-group .fs-preset-btn').forEach(b => b.classList.remove('is-active'));
          btn.classList.add('is-active');
          updateFlashAdminCountdown();
          scheduleFlashSaleAutosave();
          const label = mins >= 60 ? `+${Math.round(mins / 60)} tiếng` : `+${mins} phút`;
          showToast(`Đã đặt thời gian kết thúc Flash Sale: ${label}`, false);
        });
      });

      flashForceRotateBtn?.addEventListener('click', async () => {
        if (isAdminFlashRotating) return;
        isAdminFlashRotating = true;
        const origText = flashForceRotateBtn.innerHTML;
        flashForceRotateBtn.disabled = true;
        flashForceRotateBtn.innerHTML = 'Đang đổi món...';
        try {
          const res = await fetch('<?= BASE_URL ?>/api/flash-sale.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({
              action: 'force_rotate',
              title: document.getElementById('flash-cfg-title')?.value.trim() || 'Flash Sale - Món ngon giá tốt',
              subtitle: document.getElementById('flash-cfg-subtitle')?.value.trim() || '',
              badge: document.getElementById('flash-cfg-badge')?.value.trim() || '',
              timer_enabled: flashTimerEnabled?.checked ? 1 : 0,
              auto_rotate: flashAutoRotate?.checked ? 1 : 0,
              cycle_minutes: Math.max(1, Number(flashCycleSelect?.value || 120)),
              discount_percent: Math.max(5, Math.min(70, Number(document.getElementById('flash-bulk-pct')?.value || 20))),
              discount_mode: document.getElementById('flash-bulk-mode')?.value || 'discount'
            })
          });
          const result = await parseJsonSafe(res);
          if (!res.ok || !result.success) {
            throw new Error(result.message || 'Không thể đổi đợt món Flash Sale.');
          }
          applyRotatedFlashSaleToAdminUI(result.data?.config, result.data?.updated_products);
          updateFlashAdminCountdown();
          showToast('Đã tự động đổi sang 5 món Flash Sale mới!', false);
        } catch (err) {
          showToast(err.message || 'Lỗi khi đổi món Flash Sale.', true);
        } finally {
          isAdminFlashRotating = false;
          flashForceRotateBtn.disabled = false;
          flashForceRotateBtn.innerHTML = origText;
        }
      });

      async function triggerAdminAutoRotateCheck() {
        if (isAdminFlashRotating) return;
        isAdminFlashRotating = true;
        try {
          const res = await fetch('<?= BASE_URL ?>/api/flash-sale.php?action=status', {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
          });
          const result = await parseJsonSafe(res);
          if (res.ok && result.success && result.data?.config) {
            applyRotatedFlashSaleToAdminUI(result.data.config, result.data.updated_products);
            if (result.data.rotated) {
              showToast('Hết giờ Flash Sale: Đã tự động đổi sang 5 món mới!', false);
            }
          }
        } catch (err) {
        } finally {
          isAdminFlashRotating = false;
        }
      }

      function updateFlashAdminCountdown() {
        if (!flashLiveCountdown) return;
        const raw = (flashEndTimeHidden?.value || '').trim().replace(' ', 'T');
        const targetMs = raw ? new Date(raw).getTime() : 0;
        const diff = Number.isFinite(targetMs) ? Math.max(0, Math.floor((targetMs - Date.now()) / 1000)) : 0;
        const d = Math.floor(diff / 86400);
        const h = String(Math.floor((diff % 86400) / 3600)).padStart(2, '0');
        const m = String(Math.floor((diff % 3600) / 60)).padStart(2, '0');
        const s = String(diff % 60).padStart(2, '0');
        flashLiveCountdown.textContent = d > 0 ? `Còn lại: ${d} ngày ${h}:${m}:${s}` : `Còn lại: ${h}:${m}:${s}`;
        if (diff === 0 && flashTimerEnabled?.checked && flashAutoRotate?.checked && !isAdminFlashRotating) {
          triggerAdminAutoRotateCheck();
        }
      }
      updateFlashAdminCountdown();
      setInterval(updateFlashAdminCountdown, 1000);

      // === CÀI ĐẶT THÔNG TIN CHÂN TRANG (FOOTER SETTINGS) LOGIC ===
      function updateFooterLivePreview() {
        const desc = document.getElementById('ft-cfg-brand-desc')?.value || '';
        const hotline = document.getElementById('ft-cfg-hotline')?.value || '';
        const hours = document.getElementById('ft-cfg-working-hours')?.value || '';
        const addr = document.getElementById('ft-cfg-address')?.value || '';

        const prevDesc = document.getElementById('prev-ft-desc');
        const prevHotline = document.getElementById('prev-ft-hotline');
        const prevHours = document.getElementById('prev-ft-hours');
        const prevAddr = document.getElementById('prev-ft-addr');

        if (prevDesc) prevDesc.textContent = (desc.length > 70 ? desc.substring(0, 70) + '...' : desc);
        if (prevHotline) prevHotline.textContent = hotline;
        if (prevHours) prevHours.textContent = hours;
        if (prevAddr) prevAddr.textContent = (addr.length > 30 ? addr.substring(0, 30) + '...' : addr);
      }

      ['ft-cfg-brand-desc', 'ft-cfg-hotline', 'ft-cfg-working-hours', 'ft-cfg-address'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', updateFooterLivePreview);
      });

      document.getElementById('btn-save-footer')?.addEventListener('click', async () => {
        const saveBtn = document.getElementById('btn-save-footer');
        const brandDesc = document.getElementById('ft-cfg-brand-desc')?.value.trim() || '';
        const hotline = document.getElementById('ft-cfg-hotline')?.value.trim() || '';
        const email = document.getElementById('ft-cfg-email')?.value.trim() || '';
        const workingHours = document.getElementById('ft-cfg-working-hours')?.value.trim() || '';
        const address = document.getElementById('ft-cfg-address')?.value.trim() || '';
        const mapUrl = document.getElementById('ft-cfg-map-url')?.value.trim() || '';
        const copyright = document.getElementById('ft-cfg-copyright')?.value.trim() || '';

        // Parse explore links
        const rawExplore = document.getElementById('ft-cfg-explore-links')?.value || '';
        const exploreLinks = rawExplore.split('\n').map((l) => l.trim()).filter(Boolean).map((line) => {
          const parts = line.split('|');
          return { label: parts[0]?.trim() || '', url: parts[1]?.trim() || '#' };
        });

        // Parse policy links
        const rawPolicy = document.getElementById('ft-cfg-policy-links')?.value || '';
        const policyLinks = rawPolicy.split('\n').map((l) => l.trim()).filter(Boolean).map((line) => {
          const parts = line.split('|');
          return { label: parts[0]?.trim() || '', url: parts[1]?.trim() || '#' };
        });

        const payload = {
          records: {
            brand_desc: brandDesc,
            hotline: hotline,
            email: email,
            working_hours: workingHours,
            address: address,
            map_url: mapUrl,
            copyright: copyright,
            explore_links: exploreLinks,
            policy_links: policyLinks
          }
        };

        saveBtn.disabled = true;
        saveBtn.innerHTML = `${ffIcon('clock', 15)}<span>Đang lưu...</span>`;

        try {
          const res = await fetch('<?= BASE_URL ?>/api/v1/realtime/content/footer_settings', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'Authorization': 'Bearer ' + (sessionStorage.getItem('fastfood_auth_token') || serverToken)
            },
            body: JSON.stringify(payload)
          });

          const result = await parseJsonSafe(res);
          if (!res.ok || result.success === false) {
            throw new Error(result.message || 'Không thể lưu cài đặt chân trang.');
          }

          showToast('Đã lưu cài đặt thông tin Chân Trang (Footer) thành công!');

          // Đồng bộ BroadcastChannel nếu có
          try {
            const channel = new BroadcastChannel('fastfood_realtime');
            channel.postMessage({ type: 'content:updated', collection: 'footer_settings' });
          } catch(e) {}
        } catch (err) {
          showToast('Lỗi: ' + err.message, true);
        } finally {
          saveBtn.disabled = false;
          saveBtn.innerHTML = `${ffIcon('save', 15)}<span>Lưu Cài Đặt Chân Trang</span>`;
        }
      });

      // === QUẢN LÝ BANNER & HERO SLIDER LOGIC ===
      let adminBanners = [];
      let adminBannerInterval = 1800;
      let activeBannerTab = 'list';

      function getBannerRuntimeStatus(b) {
        if (b.active === false) return 'hidden';
        const now = Date.now();
        const startMs = b.startAt ? new Date(b.startAt).getTime() : NaN;
        const endMs = b.endAt ? new Date(b.endAt).getTime() : NaN;
        if (!Number.isNaN(startMs) && startMs > now) return 'scheduled';
        if (!Number.isNaN(endMs) && endMs < now) return 'expired';
        return 'showing';
      }

      function getBannerStatusMeta(statusKey) {
        const map = {
          showing:   { label: 'Đang hiển thị', bg: '#10b981', text: '#fff', softBg: '#ecfdf5', softText: '#065f46' },
          scheduled: { label: 'Chờ hiển thị',  bg: '#3b82f6', text: '#fff', softBg: '#eff6ff', softText: '#1e40af' },
          expired:   { label: 'Đã hết hạn',    bg: '#f59e0b', text: '#fff', softBg: '#fffbeb', softText: '#92400e' },
          hidden:    { label: 'Đang tắt / Ẩn', bg: '#64748b', text: '#fff', softBg: '#f1f5f9', softText: '#475569' }
        };
        return map[statusKey] || map.hidden;
      }

      function formatBannerDateTime(val) {
        if (!val) return 'Không giới hạn';
        const d = new Date(val);
        if (Number.isNaN(d.getTime())) return escapeHtml(val);
        return d.toLocaleString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
      }

      function getFilteredBanners() {
        const kw = (document.getElementById('banner-search-input')?.value || '').trim().toLocaleLowerCase('vi');
        const stFilter = document.getElementById('banner-filter-status')?.value || 'all';
        const fromVal = document.getElementById('banner-filter-from')?.value || '';
        const toVal = document.getElementById('banner-filter-to')?.value || '';
        const fromMs = fromVal ? new Date(fromVal + 'T00:00:00').getTime() : NaN;
        const toMs = toVal ? new Date(toVal + 'T23:59:59').getTime() : NaN;

        return adminBanners.filter((b) => {
          const st = getBannerRuntimeStatus(b);
          if (stFilter !== 'all' && st !== stFilter) return false;
          if (kw) {
            const hay = `${b.title || ''} ${b.subtitle || ''} ${b.badge || ''} ${b.link || ''}`.toLocaleLowerCase('vi');
            if (!hay.includes(kw)) return false;
          }
          if (!Number.isNaN(fromMs) || !Number.isNaN(toMs)) {
            const bStart = b.startAt ? new Date(b.startAt).getTime() : -Infinity;
            const bEnd = b.endAt ? new Date(b.endAt).getTime() : Infinity;
            if (!Number.isNaN(fromMs) && bEnd < fromMs) return false;
            if (!Number.isNaN(toMs) && bStart > toMs) return false;
          }
          return true;
        });
      }

      function getBannerIntervalMs() {
        const rawSec = parseFloat(document.getElementById('banner-slide-interval')?.value || '1.8');
        if (Number.isNaN(rawSec)) return 1800;
        const ms = Math.round(rawSec * 1000);
        return Math.max(500, Math.min(60000, ms));
      }

      async function persistBannersRealtime(silentToast = false) {
        const interval = getBannerIntervalMs();
        adminBannerInterval = interval;
        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              action: 'save_banners',
              interval: interval,
              banners: adminBanners
            })
          });
          const result = await res.json();
          if (result.success) {
            try {
              new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'banners' });
            } catch (e) {}
            if (!silentToast) {
              showToast('Đã tự động lưu & đồng bộ Banner realtime!');
            }
            return true;
          }
          showToast(result.message || 'Lỗi khi lưu banners.', true);
          return false;
        } catch (err) {
          showToast('Lỗi kết nối: ' + err.message, true);
          return false;
        }
      }

      async function loadAdminBanners() {
        try {
          const res = await fetch('api.php?action=get_banners');
          const result = await res.json();
          if (result.success && result.data) {
            adminBanners = Array.isArray(result.data.banners) ? result.data.banners : [];
            adminBannerInterval = result.data.interval || 1800;
            const intervalInp = document.getElementById('banner-slide-interval');
            if (intervalInp) intervalInp.value = String((adminBannerInterval / 1000).toFixed(1)).replace(/\.0$/, '');
            renderAdminBanners();
          }
        } catch (err) {
          console.error('Lỗi khi tải banners:', err);
        }
      }

      function renderAdminBanners() {
        adminBanners.sort((a, b) => (Number(a.order) || 0) - (Number(b.order) || 0));
        const filtered = getFilteredBanners();

        const countEl = document.getElementById('banner-filter-count');
        if (countEl) {
          countEl.textContent = `Hiển thị ${filtered.length} / ${adminBanners.length} banner`;
        }

        // 1. Render Tab Danh Sách (Bảng)
        const tbody = document.getElementById('admin-banners-tbody');
        if (tbody) {
          if (filtered.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="bn-empty-cell">Không có banner nào khớp với bộ lọc hiện tại.</td></tr>';
          } else {
            tbody.innerHTML = filtered.map((b, idx) => {
              const st = getBannerRuntimeStatus(b);
              const meta = getBannerStatusMeta(st);
              const isActive = b.active !== false;
              const resolvedBannerImg = resolveAdminMediaUrl(b.image || '');
              return `
                <tr class="bn-row">
                  <td class="bn-cell-order">#${b.order || (idx + 1)}</td>
                  <td>
                    <img class="bn-thumb" src="${escapeHtml(resolvedBannerImg)}" alt="${escapeHtml(b.title || '')}" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=300&auto=format&fit=crop&q=80';">
                  </td>
                  <td>
                    <div class="bn-cell-title">${escapeHtml(b.title || 'Chưa đặt tiêu đề')}</div>
                    <div class="bn-cell-sub">${escapeHtml(b.subtitle || '')}</div>
                    ${b.badge ? `<span class="bn-cell-badge">${escapeHtml(b.badge)}</span>` : ''}
                  </td>
                  <td class="bn-cell-schedule">
                    <div><strong>Hiện:</strong> ${b.startAt ? formatBannerDateTime(b.startAt) : 'Ngay lập tức'}</div>
                    <div><strong>Ẩn:</strong> ${b.endAt ? formatBannerDateTime(b.endAt) : 'Không giới hạn'}</div>
                  </td>
                  <td>
                    <span class="bn-status-pill" style="background:${meta.softBg}; color:${meta.softText};">● ${meta.label}</span>
                  </td>
                  <td class="bn-cell-actions">
                    <div class="bn-action-group">
                      <button type="button" class="secondary-button bn-btn-toggle" onclick="window.toggleAdminBannerStatus('${b.id}')" title="${isActive ? 'Đang hiển thị — Nhấp để ẩn' : 'Đang ẩn — Nhấp để hiển thị'}" style="display:inline-flex; align-items:center; gap:5px;">
                        ${isActive
                          ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><span>Hiện</span>'
                          : '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg><span>Ẩn</span>'}
                      </button>
                      <button type="button" class="secondary-button bn-btn-edit" onclick="window.openEditAdminBanner('${b.id}')">
                        ${ffIcon('edit', 13)}<span>Sửa</span>
                      </button>
                      <button type="button" class="secondary-button bn-btn-del" onclick="window.deleteAdminBanner('${b.id}')">
                        ${ffIcon('trash', 13)}<span>Xóa</span>
                      </button>
                    </div>
                  </td>
                </tr>
              `;
            }).join('');
          }
        }

        // 2. Render Tab Giao Diện Thẻ (Grid)
        const container = document.getElementById('admin-banners-grid');
        if (container) {
          if (filtered.length === 0) {
            container.innerHTML = '<div class="bn-empty-grid">Không có banner nào khớp với bộ lọc hiện tại.</div>';
          } else {
            container.innerHTML = filtered.map((b, idx) => {
              const st = getBannerRuntimeStatus(b);
              const meta = getBannerStatusMeta(st);
              const isActive = b.active !== false;
              const resolvedBannerImg = resolveAdminMediaUrl(b.image || '');
              return `
                <div class="bs-panel-card bn-grid-card${isActive ? '' : ' is-inactive'}">
                  <div>
                    <div class="bn-card-media">
                      <img src="${escapeHtml(resolvedBannerImg)}" alt="${escapeHtml(b.title || '')}" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=600&auto=format&fit=crop&q=80';">
                      <div class="bn-card-order">#${b.order || (idx + 1)}</div>
                      <div class="bn-card-status">
                        <span style="background:${meta.bg}; color:${meta.text};">● ${meta.label}</span>
                      </div>
                      ${b.badge ? `<div class="bn-card-badge">${escapeHtml(b.badge)}</div>` : ''}
                    </div>
                    <div class="bn-card-body">
                      <h4 class="bn-card-title">${escapeHtml(b.title || 'Chưa đặt tiêu đề')}</h4>
                      <p class="bn-card-sub">${escapeHtml(b.subtitle || 'Không có mô tả phụ')}</p>
                      <div class="bn-card-schedule">
                        ${ffIcon('clock', 13)}<span>${b.startAt ? formatBannerDateTime(b.startAt) : 'Ngay lập tức'} → ${b.endAt ? formatBannerDateTime(b.endAt) : 'Không giới hạn'}</span>
                      </div>
                      <div class="bn-card-link" title="${escapeHtml(b.link || 'foods.php')}">
                        <span style="display:inline-flex;">${ffIcon('link', 13)}</span> <span>${escapeHtml(b.link || 'foods.php')}</span>
                      </div>
                    </div>
                  </div>
                  <div class="bn-card-foot">
                    <button type="button" class="secondary-button bn-btn-toggle" onclick="window.toggleAdminBannerStatus('${b.id}')" title="${isActive ? 'Đang hiển thị — Nhấp để ẩn' : 'Đang ẩn — Nhấp để hiển thị'}" style="display:inline-flex; align-items:center; gap:5px;">
                      ${isActive
                        ? '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg><span>Hiển thị</span>'
                        : '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg><span>Đang ẩn</span>'}
                    </button>
                    <div class="bn-action-group">
                      <button type="button" class="secondary-button bn-btn-edit" onclick="window.openEditAdminBanner('${b.id}')">
                        ${ffIcon('edit', 13)}<span>Sửa</span>
                      </button>
                      <button type="button" class="secondary-button bn-btn-del" onclick="window.deleteAdminBanner('${b.id}')">
                        ${ffIcon('trash', 13)}<span>Xóa</span>
                      </button>
                    </div>
                  </div>
                </div>
              `;
            }).join('');
          }
        }
      }

      // Chuyển tab trong Quản lý Banner (Danh Sách / Giao Diện Thẻ)
      document.querySelectorAll('.banner-tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          activeBannerTab = btn.dataset.bannerTab || 'list';
          document.querySelectorAll('.banner-tab-btn').forEach((b) => {
            const isSel = b === btn;
            b.className = `banner-tab-btn ${isSel ? 'primary-button' : 'secondary-button'}`;
          });
          document.getElementById('banner-tab-list').hidden = activeBannerTab !== 'list';
          document.getElementById('banner-tab-grid').hidden = activeBannerTab !== 'grid';
        });
      });

      // Tự động lưu khi chỉnh thời gian chuyển slide bất kỳ
      document.getElementById('banner-slide-interval')?.addEventListener('change', async () => {
        await persistBannersRealtime(false);
      });
      document.querySelectorAll('.banner-interval-preset').forEach((chip) => {
        chip.addEventListener('click', async () => {
          const inp = document.getElementById('banner-slide-interval');
          if (inp) inp.value = chip.dataset.sec || '1.8';
          await persistBannersRealtime(false);
        });
      });

      ['banner-search-input', 'banner-filter-status', 'banner-filter-from', 'banner-filter-to'].forEach((id) => {
        document.getElementById(id)?.addEventListener('input', renderAdminBanners);
        document.getElementById(id)?.addEventListener('change', renderAdminBanners);
      });
      document.getElementById('btn-reset-banner-filter')?.addEventListener('click', () => {
        document.getElementById('banner-search-input').value = '';
        document.getElementById('banner-filter-status').value = 'all';
        document.getElementById('banner-filter-from').value = '';
        document.getElementById('banner-filter-to').value = '';
        renderAdminBanners();
      });

      window.openEditAdminBanner = function(id) {
        const banner = adminBanners.find(b => b.id === id);
        if (!banner) return;
        document.getElementById('banner-dialog-title').textContent = 'Chỉnh Sửa Banner';
        document.getElementById('banner-edit-id').value = banner.id;
        document.getElementById('banner-title').value = banner.title || '';
        document.getElementById('banner-subtitle').value = banner.subtitle || '';
        document.getElementById('banner-badge').value = banner.badge || '';
        document.getElementById('banner-order').value = banner.order || 1;
        document.getElementById('banner-image').value = banner.image || '';
        document.getElementById('banner-link').value = banner.link || 'foods.php';
        document.getElementById('banner-start-at').value = banner.startAt || '';
        document.getElementById('banner-end-at').value = banner.endAt || '';
        document.getElementById('banner-active').value = (banner.active !== false) ? '1' : '0';
        const fileInp = document.getElementById('banner-image-file');
        if (fileInp) fileInp.value = '';
        const upStatus = document.getElementById('banner-upload-status');
        if (upStatus) upStatus.textContent = 'Hỗ trợ JPG, PNG, WebP (tối đa 5MB)';

        const previewImg = document.getElementById('banner-image-preview');
        if (banner.image) {
          previewImg.src = banner.image;
          previewImg.style.display = 'block';
        } else {
          previewImg.style.display = 'none';
        }

        document.getElementById('banner-dialog').showModal();
      };

      window.deleteAdminBanner = async function(id) {
        if (!confirm('Bạn có chắc muốn xóa banner này khỏi trình chiếu không?')) return;
        adminBanners = adminBanners.filter(b => b.id !== id);
        renderAdminBanners();
        await persistBannersRealtime(true);
        showToast('Đã xóa banner và đồng bộ realtime!');
      };

      window.toggleAdminBannerStatus = async function(id) {
        const banner = adminBanners.find(b => b.id === id);
        if (!banner) return;
        banner.active = banner.active === false ? true : false;
        renderAdminBanners();
        await persistBannersRealtime(true);
        showToast(banner.active ? 'Đã bật hiển thị banner (Realtime)!' : 'Đã tắt banner (Realtime)!');
      };

      document.getElementById('btn-add-banner')?.addEventListener('click', () => {
        document.getElementById('banner-dialog-title').textContent = 'Thêm Banner Mới';
        document.getElementById('banner-edit-id').value = '';
        document.getElementById('banner-form').reset();
        document.getElementById('banner-order').value = adminBanners.length + 1;
        document.getElementById('banner-active').value = '1';
        document.getElementById('banner-start-at').value = '';
        document.getElementById('banner-end-at').value = '';
        document.getElementById('banner-image-preview').style.display = 'none';
        const upStatus = document.getElementById('banner-upload-status');
        if (upStatus) upStatus.textContent = 'Hỗ trợ JPG, PNG, WebP (tối đa 5MB)';
        document.getElementById('banner-dialog').showModal();
      });

      document.getElementById('banner-dialog-close')?.addEventListener('click', () => {
        document.getElementById('banner-dialog').close();
      });
      document.getElementById('banner-dialog-cancel')?.addEventListener('click', () => {
        document.getElementById('banner-dialog').close();
      });

      document.getElementById('banner-image')?.addEventListener('input', (e) => {
        const val = e.target.value.trim();
        const preview = document.getElementById('banner-image-preview');
        if (val) {
          preview.src = val;
          preview.style.display = 'block';
        } else {
          preview.style.display = 'none';
        }
      });

      document.getElementById('banner-image-file')?.addEventListener('change', async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const upStatus = document.getElementById('banner-upload-status');
        if (file.size > 5 * 1024 * 1024) {
          alert('Ảnh vượt quá dung lượng tối đa 5 MB.');
          e.target.value = '';
          return;
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
          alert('Vui lòng chọn ảnh JPG, PNG hoặc WebP.');
          e.target.value = '';
          return;
        }
        if (upStatus) upStatus.innerHTML = `<span style="display:inline-flex;align-items:center;gap:5px;">${ffIcon('clock', 13)}<span>Đang tải ảnh lên...</span></span>`;
        try {
          const fd = new FormData();
          fd.append('action', 'upload_image');
          fd.append('image', file);
          const upRes = await fetch('api.php', { method: 'POST', body: fd });
          const upJson = await upRes.json();
          if (!upRes.ok || !upJson.success || !upJson.data?.url) {
            throw new Error(upJson.message || 'Tải ảnh thất bại.');
          }
          document.getElementById('banner-image').value = upJson.data.url;
          const preview = document.getElementById('banner-image-preview');
          preview.src = upJson.data.url;
          preview.style.display = 'block';
          if (upStatus) upStatus.innerHTML = `<span style="display:inline-flex;align-items:center;gap:5px;color:#16a34a;">${ffIcon('check', 13)}<span>Đã tải ảnh lên thành công!</span></span>`;
        } catch (err) {
          if (upStatus) upStatus.innerHTML = `<span style="display:inline-flex;align-items:center;gap:5px;color:#dc2626;">${ffIcon('x-circle', 13)}<span>Lỗi: ${escapeHtml(err.message)}</span></span>`;
          alert('Không thể tải ảnh lên: ' + err.message);
        }
      });

      document.getElementById('banner-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const editId = document.getElementById('banner-edit-id').value.trim();
        const title = document.getElementById('banner-title').value.trim();
        const subtitle = document.getElementById('banner-subtitle').value.trim();
        const badge = document.getElementById('banner-badge').value.trim();
        const order = parseInt(document.getElementById('banner-order').value, 10) || 1;
        const image = document.getElementById('banner-image').value.trim();
        const link = document.getElementById('banner-link').value.trim() || 'foods.php';
        const startAt = document.getElementById('banner-start-at').value.trim();
        const endAt = document.getElementById('banner-end-at').value.trim();
        const active = document.getElementById('banner-active').value === '1';

        if (!title || !image) {
          alert('Vui lòng nhập tiêu đề và tải lên hoặc dán đường dẫn hình ảnh cho banner.');
          return;
        }
        if (startAt && endAt && new Date(startAt).getTime() >= new Date(endAt).getTime()) {
          alert('Thời gian kết thúc (ẩn) phải sau thời gian bắt đầu hiển thị.');
          return;
        }

        if (editId) {
          const banner = adminBanners.find(b => b.id === editId);
          if (banner) {
            banner.title = title;
            banner.subtitle = subtitle;
            banner.badge = badge;
            banner.order = order;
            banner.image = image;
            banner.link = link;
            banner.startAt = startAt;
            banner.endAt = endAt;
            banner.active = active;
          }
        } else {
          adminBanners.push({
            id: 'banner-' + Date.now(),
            title,
            subtitle,
            badge,
            order,
            image,
            link,
            startAt,
            endAt,
            active
          });
        }

        renderAdminBanners();
        document.getElementById('banner-dialog').close();
        await persistBannersRealtime(false);
      });

      // === QUẢN LÝ POP-UP QUẢNG CÁO SẢN PHẨM ===
      let adminAdPopups = [];
      let adminAdPopupFrequency = 'session';
      let adminAdPopupDelayMs = 1200;

      function populateAdPopupProductsDropdown(selectedId = 0) {
        const selectEl = document.getElementById('ad-popup-product-id');
        if (!selectEl) return;
        const products = (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.products)) ? window.FASTFOOD_DATA.products : [];
        let html = '<option value="0">🎲 Chọn ngẫu nhiên sản phẩm bất kỳ đang bán</option>';
        products.forEach((p) => {
          const pid = Number(p.id || 0);
          if (!pid) return;
          const price = Number(p.discount_price > 0 && p.discount_price < p.base_price ? p.discount_price : p.base_price) || 0;
          const priceText = price > 0 ? ` — ${new Intl.NumberFormat('vi-VN').format(price)}đ` : '';
          html += `<option value="${pid}">${escapeHtml(p.name || 'Món ăn')}${priceText}</option>`;
        });
        selectEl.innerHTML = html;
        selectEl.value = String(selectedId || 0);
      }

      function getAdPopupProductInfo(productId) {
        const pid = Number(productId || 0);
        if (!pid) return null;
        const products = (window.FASTFOOD_DATA && Array.isArray(window.FASTFOOD_DATA.products)) ? window.FASTFOOD_DATA.products : [];
        return products.find(p => Number(p.id) === pid) || null;
      }

      async function persistAdPopups(silentToast = false) {
        const freqEl = document.getElementById('ad-popup-frequency');
        const delayEl = document.getElementById('ad-popup-delay');
        adminAdPopupFrequency = freqEl ? freqEl.value : 'session';
        const rawSec = parseFloat(delayEl ? delayEl.value : '1.2');
        adminAdPopupDelayMs = Number.isNaN(rawSec) ? 1200 : Math.max(300, Math.min(30000, Math.round(rawSec * 1000)));

        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              action: 'save_ad_popups',
              frequency: adminAdPopupFrequency,
              delay_ms: adminAdPopupDelayMs,
              popups: adminAdPopups
            })
          });
          const result = await res.json();
          if (result.success) {
            if (!silentToast) showToast('Đã lưu cấu hình Pop-up Quảng Cáo!');
            return true;
          }
          showToast(result.message || 'Lỗi khi lưu pop-up quảng cáo.', true);
          return false;
        } catch (err) {
          showToast('Lỗi kết nối: ' + err.message, true);
          return false;
        }
      }

      function renderAdminAdPopups() {
        adminAdPopups.sort((a, b) => (Number(a.order) || 0) - (Number(b.order) || 0));
        const tbody = document.getElementById('admin-ad-popups-tbody');
        if (!tbody) return;

        if (adminAdPopups.length === 0) {
          tbody.innerHTML = '<tr><td colspan="6" class="bn-empty-cell">Chưa có pop-up quảng cáo nào. Nhấn "Thêm Pop-up Mới" để tạo.</td></tr>';
          return;
        }

        tbody.innerHTML = adminAdPopups.map((p, idx) => {
          const st = getBannerRuntimeStatus(p);
          const meta = getBannerStatusMeta(st);
          const isActive = p.active !== false;
          const linkedProd = getAdPopupProductInfo(p.product_id);
          const rawImg = (p.image || '').trim() || (linkedProd ? (linkedProd.image_url || '') : '');
          const resolvedImg = rawImg
            ? resolveAdminMediaUrl(rawImg)
            : 'https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=300&auto=format&fit=crop&q=80';
          const prodLabel = linkedProd
            ? `🍔 ${escapeHtml(linkedProd.name)}`
            : '🎲 Ngẫu nhiên sản phẩm bất kỳ đang bán';

          return `
            <tr class="bn-row">
              <td class="bn-cell-order">#${p.order || (idx + 1)}</td>
              <td>
                <img class="bn-thumb" src="${escapeHtml(resolvedImg)}" alt="${escapeHtml(p.title || '')}" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=300&auto=format&fit=crop&q=80';">
              </td>
              <td>
                <div class="bn-cell-title">${escapeHtml(p.title || 'Chưa đặt tiêu đề')}</div>
                <div class="bn-cell-sub" style="color:#ea580c; font-weight:600;">${prodLabel}</div>
                ${p.badge ? `<span class="bn-cell-badge">${escapeHtml(p.badge)}</span>` : ''}
              </td>
              <td class="bn-cell-schedule">
                <div><strong>Hiện:</strong> ${p.startAt ? formatBannerDateTime(p.startAt) : 'Ngay lập tức'}</div>
                <div><strong>Ẩn:</strong> ${p.endAt ? formatBannerDateTime(p.endAt) : 'Không giới hạn'}</div>
              </td>
              <td>
                <span class="bn-status-pill" style="background:${meta.softBg}; color:${meta.softText};">● ${meta.label}</span>
              </td>
              <td class="bn-cell-actions">
                <div class="bn-action-group">
                  <button type="button" class="secondary-button bn-btn-toggle" onclick="window.toggleAdminAdPopupStatus('${escapeHtml(p.id)}')" title="${isActive ? 'Đang bật — Nhấp để tắt' : 'Đang tắt — Nhấp để bật'}">
                    <span>${isActive ? 'Đang bật' : 'Đã tắt'}</span>
                  </button>
                  <button type="button" class="secondary-button bn-btn-edit" onclick="window.openEditAdminAdPopup('${escapeHtml(p.id)}')">
                    ${ffIcon('edit', 13)}<span>Sửa</span>
                  </button>
                  <button type="button" class="secondary-button bn-btn-del" onclick="window.deleteAdminAdPopup('${escapeHtml(p.id)}')">
                    ${ffIcon('trash', 13)}<span>Xóa</span>
                  </button>
                </div>
              </td>
            </tr>
          `;
        }).join('');
      }

      async function loadAdminAdPopups() {
        try {
          const res = await fetch('api.php?action=get_ad_popups');
          const result = await res.json();
          if (result.success && result.data) {
            adminAdPopups = Array.isArray(result.data.popups) ? result.data.popups : [];
            adminAdPopupFrequency = result.data.frequency || 'session';
            adminAdPopupDelayMs = result.data.delay_ms || 1200;

            const freqEl = document.getElementById('ad-popup-frequency');
            if (freqEl) freqEl.value = adminAdPopupFrequency;
            const delayEl = document.getElementById('ad-popup-delay');
            if (delayEl) delayEl.value = String((adminAdPopupDelayMs / 1000).toFixed(1)).replace(/\.0$/, '');

            renderAdminAdPopups();
          }
        } catch (err) {
          console.error('Lỗi khi tải ad popups:', err);
        }
      }

      window.openEditAdminAdPopup = function(id) {
        const p = adminAdPopups.find(item => item.id === id);
        if (!p) return;
        document.getElementById('ad-popup-dialog-title').textContent = 'Chỉnh Sửa Pop-up Quảng Cáo';
        document.getElementById('ad-popup-edit-id').value = p.id;
        document.getElementById('ad-popup-title').value = p.title || '';
        document.getElementById('ad-popup-subtitle').value = p.subtitle || '';
        document.getElementById('ad-popup-badge').value = p.badge || '';
        document.getElementById('ad-popup-order').value = p.order || 1;
        populateAdPopupProductsDropdown(p.product_id || 0);
        document.getElementById('ad-popup-image').value = p.image || '';
        document.getElementById('ad-popup-cta-text').value = p.cta_text || 'Đặt Món Ngay';
        document.getElementById('ad-popup-cta-link').value = p.cta_link || '';
        document.getElementById('ad-popup-start-at').value = p.startAt || '';
        document.getElementById('ad-popup-end-at').value = p.endAt || '';
        document.getElementById('ad-popup-active').value = p.active !== false ? '1' : '0';
        document.getElementById('ad-popup-upload-status').textContent = 'Hỗ trợ JPG, PNG, WebP (tối đa 5MB)';
        document.getElementById('ad-popup-dialog').showModal();
      };

      window.toggleAdminAdPopupStatus = async function(id) {
        const p = adminAdPopups.find(item => item.id === id);
        if (!p) return;
        p.active = p.active === false ? true : false;
        renderAdminAdPopups();
        await persistAdPopups(false);
      };

      window.deleteAdminAdPopup = async function(id) {
        if (!confirm('Bạn có chắc chắn muốn xóa pop-up quảng cáo này không?')) return;
        adminAdPopups = adminAdPopups.filter(item => item.id !== id);
        renderAdminAdPopups();
        await persistAdPopups(false);
      };

      document.getElementById('btn-add-ad-popup')?.addEventListener('click', () => {
        document.getElementById('ad-popup-form').reset();
        document.getElementById('ad-popup-dialog-title').textContent = 'Thêm Pop-up Quảng Cáo Mới';
        document.getElementById('ad-popup-edit-id').value = '';
        document.getElementById('ad-popup-order').value = adminAdPopups.length + 1;
        populateAdPopupProductsDropdown(0);
        document.getElementById('ad-popup-cta-text').value = 'Đặt Món Ngay';
        document.getElementById('ad-popup-active').value = '1';
        document.getElementById('ad-popup-upload-status').textContent = 'Hỗ trợ JPG, PNG, WebP (tối đa 5MB)';
        document.getElementById('ad-popup-dialog').showModal();
      });

      document.getElementById('btn-save-ad-popup-settings')?.addEventListener('click', () => {
        persistAdPopups(false);
      });

      document.getElementById('ad-popup-dialog-close')?.addEventListener('click', () => document.getElementById('ad-popup-dialog').close());
      document.getElementById('ad-popup-dialog-cancel')?.addEventListener('click', () => document.getElementById('ad-popup-dialog').close());

      document.getElementById('ad-popup-image-file')?.addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (!file) return;
        const statusEl = document.getElementById('ad-popup-upload-status');
        statusEl.textContent = 'Đang tải ảnh lên...';
        const formData = new FormData();
        formData.append('action', 'upload_image');
        formData.append('image', file);
        try {
          const res = await fetch('api.php', { method: 'POST', body: formData });
          const result = await res.json();
          if (result.success && result.data) {
            document.getElementById('ad-popup-image').value = result.data.relative_url || result.data.url;
            statusEl.textContent = 'Đã tải ảnh lên thành công!';
          } else {
            statusEl.textContent = result.message || 'Lỗi tải ảnh.';
          }
        } catch (err) {
          statusEl.textContent = 'Lỗi tải ảnh: ' + err.message;
        }
      });

      document.getElementById('ad-popup-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const editId = document.getElementById('ad-popup-edit-id').value.trim();
        const title = document.getElementById('ad-popup-title').value.trim();
        const subtitle = document.getElementById('ad-popup-subtitle').value.trim();
        const badge = document.getElementById('ad-popup-badge').value.trim();
        const order = parseInt(document.getElementById('ad-popup-order').value, 10) || 1;
        const product_id = parseInt(document.getElementById('ad-popup-product-id').value, 10) || 0;
        const image = document.getElementById('ad-popup-image').value.trim();
        const cta_text = document.getElementById('ad-popup-cta-text').value.trim() || 'Đặt Món Ngay';
        const cta_link = document.getElementById('ad-popup-cta-link').value.trim();
        const startAt = document.getElementById('ad-popup-start-at').value.trim();
        const endAt = document.getElementById('ad-popup-end-at').value.trim();
        const active = document.getElementById('ad-popup-active').value === '1';

        if (!title) {
          alert('Vui lòng nhập tiêu đề cho pop-up quảng cáo.');
          return;
        }
        if (startAt && endAt && new Date(startAt).getTime() >= new Date(endAt).getTime()) {
          alert('Thời gian kết thúc (ẩn) phải sau thời gian bắt đầu hiển thị.');
          return;
        }

        if (editId) {
          const item = adminAdPopups.find(p => p.id === editId);
          if (item) {
            item.title = title;
            item.subtitle = subtitle;
            item.badge = badge;
            item.order = order;
            item.product_id = product_id;
            item.image = image;
            item.cta_text = cta_text;
            item.cta_link = cta_link;
            item.startAt = startAt;
            item.endAt = endAt;
            item.active = active;
          }
        } else {
          adminAdPopups.push({
            id: 'ad-popup-' + Date.now(),
            title,
            subtitle,
            badge,
            order,
            product_id,
            image,
            cta_text,
            cta_link,
            startAt,
            endAt,
            active
          });
        }

        renderAdminAdPopups();
        document.getElementById('ad-popup-dialog').close();
        await persistAdPopups(false);
      });

      // === THỐNG KÊ WEBSITE (MÓN ĂN & DOANH THU / TIỀN) ===
      let lastStatsExportRows = [];
      let lifetimeOrderStats = window.FASTFOOD_DATA?.lifetimeOrderStats || null;

      function renderLifetimeOrderStats() {
        const lifetimeKpiWrap = document.getElementById('web-stats-lifetime-kpis');
        if (!lifetimeKpiWrap || !lifetimeOrderStats) return;

        const stats = lifetimeOrderStats;
        lifetimeKpiWrap.innerHTML = `
          <div class="st-kpi-card">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Tổng Doanh Thu (Hợp Lệ)</div>
              <div class="st-kpi-icon is-emerald">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
              </div>
            </div>
            <div class="st-kpi-value" style="color:#059669;">${money(stats.totalRevenue)}</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill">${stats.validOrders} đơn</span>
              <span>trên tổng ${stats.totalOrders} đơn</span>
            </div>
          </div>

          <div class="st-kpi-card is-blue">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Tiền Đã Hoàn Thành Giao</div>
              <div class="st-kpi-icon is-blue">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
              </div>
            </div>
            <div class="st-kpi-value" style="color:#1d4ed8;">${money(stats.completedRevenue)}</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill is-blue">${stats.completeRate}%</span>
              <span>hoàn thành (${stats.completedOrders} đơn)</span>
            </div>
          </div>

          <div class="st-kpi-card is-orange">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Tổng Món Ăn Đã Bán</div>
              <div class="st-kpi-icon is-orange">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
              </div>
            </div>
            <div class="st-kpi-value" style="color:#ea580c;">${new Intl.NumberFormat('vi-VN').format(stats.totalItemsSold)} phần</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill is-orange">${stats.validOrders} đơn</span>
              <span>không bao gồm đơn hủy</span>
            </div>
          </div>

          <div class="st-kpi-card is-slate">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Giá Trị Đơn Trung Bình</div>
              <div class="st-kpi-icon is-indigo">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
              </div>
            </div>
            <div class="st-kpi-value">${money(stats.avgOrderValue)}</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill is-red">Hủy ${stats.cancelRate}%</span>
              <span>(${stats.cancelledOrders} đơn hủy)</span>
            </div>
          </div>
        `;
      }

      async function refreshLifetimeOrderStats() {
        try {
          const response = await fetch('api.php?action=get_lifetime_order_stats');
          const result = await response.json();
          if (!response.ok || !result.success || !result.data) {
            throw new Error(result.message || 'Không thể tải thống kê đơn hàng toàn thời gian.');
          }
          lifetimeOrderStats = result.data;
          renderLifetimeOrderStats();
        } catch (error) {
          console.warn('[refreshLifetimeOrderStats]', error);
          showToast('Không thể cập nhật thống kê toàn thời gian. Vui lòng tải lại trang.', true);
        }
      }

      function renderWebStats() {
        const kpiWrap = document.getElementById('web-stats-kpis');
        const topFoodsTbody = document.getElementById('stats-top-foods-tbody');
        const catListWrap = document.getElementById('stats-categories-list');
        const payWrap = document.getElementById('stats-payment-methods');
        const dailyChartWrap = document.getElementById('stats-daily-chart');
        const statusBreakWrap = document.getElementById('stats-order-status-breakdown');
        const topCustWrap = document.getElementById('stats-top-customers');
        if (!kpiWrap) return;
        renderLifetimeOrderStats();

        const range = document.getElementById('stats-range-filter')?.value || 'all';
        const fromDate = document.getElementById('stats-date-from')?.value || '';
        const toDate = document.getElementById('stats-date-to')?.value || '';
        const todayKey = vietnamDateKey(new Date());
        let minKey = '';
        let maxKey = '';

        if (range === 'custom' || fromDate || toDate) {
          minKey = fromDate;
          maxKey = toDate;
        } else if (range === 'today') {
          minKey = todayKey;
          maxKey = todayKey;
        } else if (range === '7d') {
          const [y, m, d] = todayKey.split('-').map(Number);
          minKey = new Date(Date.UTC(y, m - 1, d) - 6 * 86400000).toISOString().slice(0, 10);
          maxKey = todayKey;
        } else if (range === '30d') {
          const [y, m, d] = todayKey.split('-').map(Number);
          minKey = new Date(Date.UTC(y, m - 1, d) - 29 * 86400000).toISOString().slice(0, 10);
          maxKey = todayKey;
        } else if (range === 'month') {
          minKey = todayKey.slice(0, 8) + '01';
          maxKey = todayKey;
        }

        const filteredOrders = (data.orders || []).filter((o) => {
          if (!minKey && !maxKey) return true;
          const dk = orderDateKey(o);
          if (!dk) return false;
          if (minKey && dk < minKey) return false;
          if (maxKey && dk > maxKey) return false;
          return true;
        });

        const validOrders = filteredOrders.filter((o) => !isCancelledOrder(o));
        const cancelledOrders = filteredOrders.filter((o) => isCancelledOrder(o));
        const completedOrders = validOrders.filter((o) => {
          const s = String(o.status || '').toLowerCase();
          return s.includes('đã giao') || s === 'delivered' || s === 'completed';
        });
        const totalRevenue = validOrders.reduce((s, o) => s + (Number(o.total) || 0), 0);
        const completedRevenue = completedOrders.reduce((s, o) => s + (Number(o.total) || 0), 0);
        const avgOrderVal = validOrders.length > 0 ? Math.round(totalRevenue / validOrders.length) : 0;
        const cancelRate = filteredOrders.length > 0 ? Math.round((cancelledOrders.length / filteredOrders.length) * 100) : 0;
        const completeRate = filteredOrders.length > 0 ? Math.round((completedOrders.length / filteredOrders.length) * 100) : 0;

        const foodStatsMap = new Map();
        const catStatsMap = new Map();
        const dailyRevMap = new Map();
        const custStatsMap = new Map();
        const productLookup = new Map();
        (data.products || []).forEach((p) => {
          productLookup.set(String(p.id), p);
          productLookup.set(String(p.name || '').toLowerCase(), p);
        });

        let totalItemsSold = 0;
        validOrders.forEach((o) => {
          const dk = orderDateKey(o) || new Date(o.createdAt || Date.now()).toISOString().slice(0, 10);
          const dPrev = dailyRevMap.get(dk) || { date: dk, revenue: 0, count: 0 };
          dPrev.revenue += Number(o.total) || 0;
          dPrev.count += 1;
          dailyRevMap.set(dk, dPrev);

          const custName = o.customer || o.recipient?.name || 'Khách vãng lai';
          const cUser = custStatsMap.get(custName) || { name: custName, orders: 0, spent: 0 };
          cUser.orders += 1;
          cUser.spent += Number(o.total) || 0;
          custStatsMap.set(custName, cUser);

          const items = Array.isArray(o.items) ? o.items : [];
          items.forEach((it) => {
            const qty = Number(it.qty || it.quantity || 1);
            const name = it.name || it.product_name || 'Món ăn';
            const price = Number(it.price || it.unit_price || 0);
            const lineTotal = Number(it.subtotal || (price * qty)) || 0;
            totalItemsSold += qty;

            const prev = foodStatsMap.get(name) || { name, qty: 0, revenue: 0, category: 'Khác' };
            const cleanName = String(name).replace(/\s*\([^)]*\)\s*/g, ' ').trim().toLowerCase();
            let prod = productLookup.get(String(it.id || it.product_id || '')) || productLookup.get(name.toLowerCase()) || productLookup.get(cleanName);
            if (!prod && cleanName) {
              prod = (data.products || []).find((p) => {
                const pn = String(p.name || '').toLowerCase();
                return pn && (cleanName.includes(pn) || pn.includes(cleanName));
              });
            }
            if (it.category || it.category_name) {
              prev.category = it.category || it.category_name;
            } else if (prod && prod.category) {
              prev.category = prod.category;
            } else if (prev.category === 'Khác') {
              const nm = cleanName || name.toLowerCase();
              if (/burger|gà|wing|nugget|khoai tây/.test(nm)) prev.category = 'Burger & Gà Rán';
              else if (/cơm|phở|bún|hủ tiếu|cháo|xôi|canh/.test(nm)) prev.category = 'Cơm & Món Việt';
              else if (/pizza|mì ý|spaghetti|nui|lasagna/.test(nm)) prev.category = 'Pizza & Mỳ Ý';
              else if (/trà|cà phê|nước|sinh tố|sữa|pepsi|coca/.test(nm)) prev.category = 'Trà Sữa & Đồ Uống';
              else if (/sushi|sashimi|udon|ramen|nigiri|gyudon|unadon/.test(nm)) prev.category = 'Sushi & Món Nhật';
              else if (/salad|poke|detox|ức gà/.test(nm)) prev.category = 'Salad & Healthy';
              else if (/bánh|tiramisu|macaron|tàu hũ|nem|bắp|phô mai que/.test(nm)) prev.category = 'Ăn Vặt & Bánh';
            }
            prev.qty += qty;
            prev.revenue += lineTotal;
            foodStatsMap.set(name, prev);

            const catName = prev.category || 'Khác';
            const cPrev = catStatsMap.get(catName) || { name: catName, qty: 0, revenue: 0 };
            cPrev.qty += qty;
            cPrev.revenue += lineTotal;
            catStatsMap.set(catName, cPrev);
          });
        });

        const activeFoodsCount = (data.products || []).filter((p) => p.status === 'Đang bán').length;
        const totalFoodsCount = (data.products || []).length;

        kpiWrap.innerHTML = `
          <div class="st-kpi-card">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Tổng Doanh Thu (Hợp Lệ)</div>
              <div class="st-kpi-icon is-emerald">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
              </div>
            </div>
            <div class="st-kpi-value" style="color:#059669;">${money(totalRevenue)}</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill">${validOrders.length} đơn</span>
              <span>trên tổng ${filteredOrders.length} đơn</span>
            </div>
          </div>

          <div class="st-kpi-card is-blue">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Tiền Đã Hoàn Thành Giao</div>
              <div class="st-kpi-icon is-blue">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="20 6 9 17 4 12"/></svg>
              </div>
            </div>
            <div class="st-kpi-value" style="color:#1d4ed8;">${money(completedRevenue)}</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill is-blue">${completeRate}%</span>
              <span>hoàn thành (${completedOrders.length} đơn)</span>
            </div>
          </div>

          <div class="st-kpi-card is-orange">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Tổng Món Ăn Đã Bán</div>
              <div class="st-kpi-icon is-orange">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
              </div>
            </div>
            <div class="st-kpi-value" style="color:#ea580c;">${new Intl.NumberFormat('vi-VN').format(totalItemsSold)} phần</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill is-orange">${activeFoodsCount}/${totalFoodsCount} món</span>
              <span>đang mở bán</span>
            </div>
          </div>

          <div class="st-kpi-card is-slate">
            <div class="st-kpi-top">
              <div class="st-kpi-label">Giá Trị Đơn Trung Bình</div>
              <div class="st-kpi-icon is-indigo">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
              </div>
            </div>
            <div class="st-kpi-value">${money(avgOrderVal)}</div>
            <div class="st-kpi-sub">
              <span class="st-kpi-pill is-red">Hủy ${cancelRate}%</span>
              <span>(${cancelledOrders.length} đơn hủy)</span>
            </div>
          </div>
        `;

        // Biểu đồ xu hướng doanh thu theo ngày
        if (dailyChartWrap) {
          const daysArr = [...dailyRevMap.values()].sort((a, b) => a.date.localeCompare(b.date)).slice(-31);
          const subEl = document.getElementById('stats-chart-subtitle');
          if (subEl) subEl.textContent = daysArr.length ? `${daysArr.length} ngày có phát sinh đơn` : 'Chưa có đơn';
          if (!daysArr.length) {
            dailyChartWrap.innerHTML = '<p style="color:#64748b; font-size:13px; margin:auto;">Chưa có dữ liệu doanh thu theo ngày trong khoảng lọc.</p>';
          } else {
            const maxDayRev = Math.max(...daysArr.map((d) => d.revenue), 1);
            dailyChartWrap.innerHTML = daysArr.map((d) => {
              const h = Math.max(12, Math.round((d.revenue / maxDayRev) * 150));
              const shortDate = d.date.slice(5).split('-').reverse().join('/');
              return `
                <div class="st-bar-col" title="${d.date}: ${money(d.revenue)} (${d.count} đơn)">
                  <span class="st-bar-val">${d.revenue >= 1000000 ? (d.revenue / 1000000).toFixed(1) + 'M' : Math.round(d.revenue / 1000) + 'k'}</span>
                  <div class="st-bar-fill" style="height:${h}px;"></div>
                  <span class="st-bar-date">${shortDate}</span>
                </div>
              `;
            }).join('');
          }
        }

        // Phân bổ trạng thái đơn hàng
        if (statusBreakWrap) {
          const stBuckets = [
            { label: 'Chờ xác nhận / Thanh toán', color: '#f59e0b', count: 0, revenue: 0 },
            { label: 'Đang chuẩn bị', color: '#3b82f6', count: 0, revenue: 0 },
            { label: 'Đang giao hàng', color: '#8b5cf6', count: 0, revenue: 0 },
            { label: 'Giao thành công', color: '#10b981', count: 0, revenue: 0 },
            { label: 'Đã hủy', color: '#ef4444', count: 0, revenue: 0 }
          ];
          filteredOrders.forEach((o) => {
            const s = String(o.status || '').toLowerCase();
            const amt = Number(o.total) || 0;
            let idx = 0;
            if (s.includes('hủy') || s === 'cancelled') idx = 4;
            else if (s.includes('đã giao') || s === 'delivered' || s === 'completed') idx = 3;
            else if (s.includes('đang giao') || s === 'delivering') idx = 2;
            else if (s.includes('chuẩn bị') || s === 'preparing') idx = 1;
            stBuckets[idx].count++;
            stBuckets[idx].revenue += amt;
          });
          const tot = Math.max(filteredOrders.length, 1);
          const summaryHtml = `
            <div style="display:flex; justify-content:space-between; align-items:center; font-size:12.5px; color:#475569; margin-bottom:8px; background:#f8fafc; padding:7px 10px; border-radius:8px; border:1px solid #e2e8f0;">
              <span>Tổng số đơn trong kỳ:</span>
              <strong style="color:#0f172a; font-size:13px;">${filteredOrders.length} đơn hàng</strong>
            </div>
          `;
          statusBreakWrap.innerHTML = summaryHtml + (filteredOrders.length ? '' : '<p style="color:#64748b; font-size:13px; margin:8px 0 12px;">Chưa có đơn hàng nào trong khoảng thời gian này.</p>') + stBuckets.map((b) => {
            const pct = Math.round((b.count / tot) * 100);
            return `
              <div class="st-status-row" style="margin-bottom:10px;">
                <div class="st-status-meta" style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                  <span class="st-status-name" style="font-weight:600; color:#1e293b;">
                    <span class="st-status-dot" style="background:${b.color};"></span>
                    ${b.label}
                  </span>
                  <span style="text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap;">
                    <strong style="color:#0f172a;">${b.count} đơn</strong>
                    <span style="color:#64748b; font-weight:600; font-size:12px;">(${pct}%)</span>
                    <span style="color:#059669; font-weight:700; font-size:12px; margin-left:6px;">${money(b.revenue)}</span>
                  </span>
                </div>
                <div class="st-progress-track">
                  <div style="width:${pct}%; height:100%; background:${b.color}; border-radius:999px; transition:width 0.3s ease;"></div>
                </div>
              </div>
            `;
          }).join('');
        }

        const topFoods = [...foodStatsMap.values()].sort((a, b) => b.revenue - a.revenue || b.qty - a.qty).slice(0, 12);
        lastStatsExportRows = topFoods;
        const totalFoodRev = topFoods.reduce((s, f) => s + f.revenue, 0) || 1;
        if (topFoodsTbody) {
          topFoodsTbody.innerHTML = topFoods.length
            ? topFoods.map((f, i) => {
              const share = Math.round((f.revenue / totalFoodRev) * 100);
              const rankCls = i === 0 ? 'rank-1' : (i === 1 ? 'rank-2' : (i === 2 ? 'rank-3' : ''));
              return `
                <tr>
                  <td><span class="st-rank-badge ${rankCls}">${i + 1}</span></td>
                  <td>
                    <div style="font-weight:700; color:#0f172a;">${escapeHtml(f.name)}</div>
                    <div style="font-size:11.5px; color:#64748b; margin-top:2px;">${escapeHtml(f.category)}</div>
                  </td>
                  <td style="text-align:right; font-weight:700; color:#334155;">${f.qty}</td>
                  <td style="text-align:right; font-weight:800; color:#059669;">${money(f.revenue)}</td>
                  <td style="text-align:right; min-width:86px;">
                    <div style="font-weight:700; color:#475569; font-size:12px;">${share}%</div>
                    <div class="st-progress-track" style="height:4px; margin-top:4px;">
                      <div style="width:${share}%; height:100%; background:#10b981; border-radius:999px;"></div>
                    </div>
                  </td>
                </tr>
              `;
            }).join('')
            : '<tr><td colspan="5" style="text-align:center; padding:1.75rem; color:#64748b;">Chưa có dữ liệu món ăn trong khoảng thời gian này.</td></tr>';
        }

        const catArr = [...catStatsMap.values()].sort((a, b) => b.revenue - a.revenue);
        const catTotalRev = Math.max(catArr.reduce((s, c) => s + c.revenue, 0), 1);
        const catTotalQty = catArr.reduce((s, c) => s + c.qty, 0);
        const catColors = ['#f97316', '#3b82f6', '#10b981', '#8b5cf6', '#ec4899', '#f59e0b', '#06b6d4', '#64748b'];
        if (catListWrap) {
          if (!catArr.length) {
            catListWrap.innerHTML = '<p style="color:#64748b; font-size:13px; margin:0;">Chưa có dữ liệu danh mục trong khoảng thời gian này.</p>';
          } else {
            const catSummary = `
              <div style="display:flex; justify-content:space-between; align-items:center; font-size:12.5px; color:#475569; margin-bottom:8px; background:#f8fafc; padding:7px 10px; border-radius:8px; border:1px solid #e2e8f0;">
                <span>Tổng doanh thu theo món (${catTotalQty} phần):</span>
                <strong style="color:#0f172a; font-size:13px;">${money(catArr.reduce((s, c) => s + c.revenue, 0))}</strong>
              </div>
            `;
            catListWrap.innerHTML = catSummary + catArr.map((c, idx) => {
              const pct = Math.round((c.revenue / catTotalRev) * 100);
              const col = catColors[idx % catColors.length];
              return `
                <div class="st-status-row" style="margin-bottom:10px;">
                  <div class="st-status-meta" style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                    <span class="st-status-name" style="font-weight:700; color:#1e293b;">
                      <span class="st-status-dot" style="background:${col};"></span>
                      ${escapeHtml(c.name)} <span style="color:#64748b; font-weight:500; font-size:12px;">(${c.qty} phần)</span>
                    </span>
                    <span style="text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap;">
                      <strong style="color:#0f172a;">${money(c.revenue)}</strong>
                      <span style="color:#64748b; font-weight:600; font-size:12px;">(${pct}%)</span>
                    </span>
                  </div>
                  <div class="st-progress-track" style="height:8px;">
                    <div style="width:${Math.max(pct, 2)}%; height:100%; background:${col}; border-radius:999px; transition:width 0.3s ease;"></div>
                  </div>
                </div>
              `;
            }).join('');
          }
        }

        if (payWrap) {
          let codTotal = 0, codCount = 0, bankTotal = 0, bankCount = 0;
          validOrders.forEach((o) => {
            const m = String(o.paymentMethod || 'cod').toLowerCase();
            if (m === 'banking' || m === 'momo' || m === 'qr') {
              bankTotal += Number(o.total) || 0;
              bankCount++;
            } else {
              codTotal += Number(o.total) || 0;
              codCount++;
            }
          });
          const payTotal = Math.max(codTotal + bankTotal, 1);
          const codPct = Math.round((codTotal / payTotal) * 100);
          const bankPct = Math.round((bankTotal / payTotal) * 100);
          payWrap.innerHTML = `
            <div class="st-pay-grid">
              <div class="st-pay-card">
                <div style="display:flex; justify-content:space-between; align-items:center; font-size:11.5px; font-weight:700; color:#475569;">
                  <span>TIỀN MẶT (COD)</span>
                  <span style="color:#64748b;">${codPct}%</span>
                </div>
                <div style="font-size:1.18rem; font-weight:800; color:#0f172a; margin:5px 0 3px; font-variant-numeric:tabular-nums;">${money(codTotal)}</div>
                <div style="font-size:12px; color:#64748b;">${codCount} đơn hàng</div>
              </div>
              <div class="st-pay-card is-bank">
                <div style="display:flex; justify-content:space-between; align-items:center; font-size:11.5px; font-weight:700; color:#15803d;">
                  <span>CHUYỂN KHOẢN / QR</span>
                  <span>${bankPct}%</span>
                </div>
                <div style="font-size:1.18rem; font-weight:800; color:#166534; margin:5px 0 3px; font-variant-numeric:tabular-nums;">${money(bankTotal)}</div>
                <div style="font-size:12px; color:#15803d;">${bankCount} đơn hàng</div>
              </div>
            </div>
          `;
        }

        if (topCustWrap) {
          const topCusts = [...custStatsMap.values()].sort((a, b) => b.spent - a.spent).slice(0, 5);
          topCustWrap.innerHTML = topCusts.length
            ? topCusts.map((c, idx) => {
              const ini = (c.name || 'K').trim().charAt(0).toUpperCase();
              return `
                <div class="st-cust-row">
                  <div class="st-cust-left">
                    <div class="st-cust-avatar">${escapeHtml(ini)}</div>
                    <div style="min-width:0;">
                      <div style="font-weight:700; color:#0f172a; font-size:13px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">${idx + 1}. ${escapeHtml(c.name)}</div>
                      <div style="font-size:11.5px; color:#64748b;">${c.orders} đơn hàng</div>
                    </div>
                  </div>
                  <strong style="color:#059669; font-size:13px; font-variant-numeric:tabular-nums; white-space:nowrap;">${money(c.spent)}</strong>
                </div>
              `;
            }).join('')
            : '<p style="color:#64748b; font-size:13px; margin:0;">Chưa có dữ liệu khách hàng.</p>';
        }
      }

      document.getElementById('btn-stats-export-csv')?.addEventListener('click', () => {
        const rows = [['STT', 'Mon An', 'Danh Muc', 'So Luong Ban', 'Doanh Thu (VND)']];
        lastStatsExportRows.forEach((r, idx) => {
          rows.push([idx + 1, `"${String(r.name).replace(/"/g, '""')}"`, `"${String(r.category).replace(/"/g, '""')}"`, r.qty, r.revenue]);
        });
        const csvContent = '\uFEFF' + rows.map((r) => r.join(',')).join('\n');
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `thong-ke-fastfood-${new Date().toISOString().slice(0, 10)}.csv`;
        a.click();
        URL.revokeObjectURL(url);
        showToast('Đã xuất báo cáo thống kê CSV!');
      });

      document.getElementById('stats-range-filter')?.addEventListener('change', (e) => {
        const val = e.target.value;
        const fromEl = document.getElementById('stats-date-from');
        const toEl = document.getElementById('stats-date-to');
        const todayKey = vietnamDateKey(new Date());
        const [y, m, d] = todayKey.split('-').map(Number);
        if (val === 'all') {
          if (fromEl) fromEl.value = '';
          if (toEl) toEl.value = '';
        } else if (val === 'today') {
          if (fromEl) fromEl.value = todayKey;
          if (toEl) toEl.value = todayKey;
        } else if (val === '7d') {
          if (fromEl) fromEl.value = new Date(Date.UTC(y, m - 1, d) - 6 * 86400000).toISOString().slice(0, 10);
          if (toEl) toEl.value = todayKey;
        } else if (val === '30d') {
          if (fromEl) fromEl.value = new Date(Date.UTC(y, m - 1, d) - 29 * 86400000).toISOString().slice(0, 10);
          if (toEl) toEl.value = todayKey;
        } else if (val === 'month') {
          if (fromEl) fromEl.value = todayKey.slice(0, 8) + '01';
          if (toEl) toEl.value = todayKey;
        }
        renderWebStats();
      });

      ['stats-date-from', 'stats-date-to'].forEach((id) => {
        document.getElementById(id)?.addEventListener('change', () => {
          const rangeEl = document.getElementById('stats-range-filter');
          if (rangeEl) rangeEl.value = 'custom';
          renderWebStats();
        });
      });

      document.getElementById('btn-stats-reset')?.addEventListener('click', () => {
        document.getElementById('stats-range-filter').value = 'all';
        document.getElementById('stats-date-from').value = '';
        document.getElementById('stats-date-to').value = '';
        renderWebStats();
      });

      // === Milestone 4: Membership Management & Dynamic Configuration Logic ===
      const membershipSection = document.getElementById('membership-section');
      let membershipLoaded = false;
      let membershipPage = 1;
      let membershipSearchTerm = '';
      let membershipTierFilter = '';
      let membershipMembers = [];
      let loyaltyConfigLoaded = false;

      function getTierBadgeHtml(tierCode) {
        const code = String(tierCode || 'BRONZE').toUpperCase();
        const map = {
          BRONZE:  { label: 'Đồng', cls: 'tier-badge-bronze' },
          SILVER:  { label: 'Bạc', cls: 'tier-badge-silver' },
          GOLD:    { label: 'Vàng', cls: 'tier-badge-gold' },
          DIAMOND: { label: 'Kim Cương', cls: 'tier-badge-diamond' }
        };
        const resolvedCode = map[code] ? code : 'BRONZE';
        const t = map[resolvedCode];
        return `<span class="tier-badge ${t.cls}">${ffTierSvg(resolvedCode, 14)}<span>${t.label}</span></span>`;
      }

      window.loadMembershipData = async function(page = 1) {
        membershipPage = page;
        const tbody = document.getElementById('membership-table-body');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="7" class="empty-state">Đang tải dữ liệu thành viên...</td></tr>';

        try {
          const params = new URLSearchParams({
            action: 'get_loyalty_members',
            page: String(membershipPage),
            tier: membershipTierFilter,
            search: membershipSearchTerm
          });
          const res = await fetch(`api.php?${params.toString()}`);
          const result = await res.json();

          if (result.success && result.data) {
            membershipMembers = result.data.members || [];
            const pagination = result.data.pagination || { page: 1, limit: 10, total: 0, totalPages: 1 };
            const summary = result.data.summary || { totalMembers: 0, totalPoints: 0, vipCount: 0 };

            // Update header summary pills
            const totalEl = document.getElementById('mem-stat-total');
            const ptsEl = document.getElementById('mem-stat-points');
            const vipEl = document.getElementById('mem-stat-vip');
            if (totalEl) totalEl.textContent = new Intl.NumberFormat('vi-VN').format(summary.totalMembers || 0);
            if (ptsEl) ptsEl.innerHTML = `<span>${new Intl.NumberFormat('vi-VN').format(summary.totalPoints || 0)}</span> ${ffIcon('coin', 16)}`;
            if (vipEl) vipEl.textContent = new Intl.NumberFormat('vi-VN').format(summary.vipCount || 0);

            renderMembershipTable(membershipMembers);
            renderMembershipPagination(pagination);
            membershipLoaded = true;
          } else {
            tbody.innerHTML = `<tr><td colspan="7" class="empty-state">${escapeHtml(result.message || 'Không thể tải danh sách thành viên.')}</td></tr>`;
          }
        } catch (err) {
          tbody.innerHTML = `<tr><td colspan="7" class="empty-state">Lỗi kết nối: ${escapeHtml(err.message)}</td></tr>`;
        }
      };

      function renderMembershipTable(members) {
        const tbody = document.getElementById('membership-table-body');
        if (!tbody) return;

        if (!members.length) {
          tbody.innerHTML = '<tr><td colspan="7" class="empty-state">Không tìm thấy thành viên nào phù hợp với bộ lọc.</td></tr>';
          return;
        }

        tbody.innerHTML = members.map((m) => {
          const initial = (m.full_name || 'U').trim().charAt(0).toUpperCase();
          return `
            <tr>
              <td style="font-weight:700; color:#64748b;">#${escapeHtml(m.id)}</td>
              <td>
                <div class="mem-cell-user">
                  <div class="mem-avatar">${escapeHtml(initial)}</div>
                  <div class="mem-details">
                    <strong>${escapeHtml(m.full_name || 'Chưa đặt tên')}</strong>
                    <small>${escapeHtml(m.phone || 'Chưa có SĐT')} • ${escapeHtml(m.email || '')}</small>
                  </div>
                </div>
              </td>
              <td style="text-align: center;">${getTierBadgeHtml(m.member_tier)}</td>
              <td style="text-align: right;"><strong style="color:#ea580c; font-size:13px; display:inline-flex; align-items:center; gap:4px;"><span>${new Intl.NumberFormat('vi-VN').format(m.points_balance || 0)}</span> ${ffIcon('coin', 14)}</strong></td>
              <td style="text-align: right;"><strong style="color:#0f172a; font-size:13px;">${money(m.total_spent || 0)}</strong></td>
              <td style="text-align: center; color:#64748b; font-size:12px; white-space:nowrap;">${m.created_at ? formatVietnamDateTime(m.created_at) : '—'}</td>
              <td style="text-align: right;">
                <div class="row-actions" style="justify-content: flex-end;">
                  ${isAdminUser ? `
                    <button type="button" class="action-button edit-tier" onclick="window.openEditMemberLoyaltyModal(${m.id})" title="Sửa thông tin &amp; Thăng hạng thành viên">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11z"/></svg>Sửa
                    </button>
                  ` : ''}
                  <button type="button" class="action-button" onclick="window.openPointsHistoryModal(${m.id})">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 8v4l3 3m6-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0z"/></svg>Lịch sử điểm
                  </button>
                </div>
              </td>
            </tr>
          `;
        }).join('');
      }

      function renderMembershipPagination(pagination) {
        const resCount = document.getElementById('member-result-count');
        const container = document.getElementById('member-pagination');
        if (!resCount || !container) return;

        const total = Number(pagination.total) || 0;
        const page = Number(pagination.page) || 1;
        const limit = Number(pagination.limit) || 10;
        const totalPages = Number(pagination.totalPages || pagination.total_pages) || 1;

        const from = total > 0 ? (page - 1) * limit + 1 : 0;
        const to = Math.min(page * limit, total);
        resCount.textContent = `Hiển thị ${from}–${to} trong tổng số ${total} thành viên`;

        const buttons = [
          `<button class="page-button" type="button" ${page <= 1 ? 'disabled' : ''} onclick="window.loadMembershipData(${page - 1})">‹</button>`
        ];

        for (let p = 1; p <= totalPages; p++) {
          if (totalPages > 5 && p > 2 && p < totalPages - 1 && Math.abs(p - page) > 1) {
            if (p === 3 || p === totalPages - 2) buttons.push('<span class="pagination-ellipsis">…</span>');
            continue;
          }
          buttons.push(`<button class="page-button${p === page ? ' current' : ''}" type="button" onclick="window.loadMembershipData(${p})">${p}</button>`);
        }

        buttons.push(`<button class="page-button" type="button" ${page >= totalPages ? 'disabled' : ''} onclick="window.loadMembershipData(${page + 1})">›</button>`);
        container.innerHTML = buttons.join('');
      }

      window.openPointsHistoryModal = async function(userId) {
        const dialog = document.getElementById('points-history-dialog');
        const tbody = document.getElementById('points-history-table-body');
        if (!dialog || !tbody) return;

        dialog.showModal();
        tbody.innerHTML = '<tr><td colspan="5" class="empty-state">Đang tải lịch sử giao dịch...</td></tr>';

        try {
          const res = await fetch(`api.php?action=get_member_loyalty_history&user_id=${userId}`);
          const result = await res.json();

          if (result.success && result.data) {
            const u = result.data.user || {};
            const txs = result.data.history || result.data.transactions || [];

            document.getElementById('points-dialog-title').innerHTML = `<span style="color:#ea580c;display:inline-flex;">${ffIcon('history', 18)}</span><span>Lịch Sử Điểm Thưởng - ${escapeHtml(u.name || u.full_name || 'Thành viên')}</span>`;
            document.getElementById('pts-avatar').textContent = (u.name || u.full_name || 'U').trim().charAt(0).toUpperCase();
            document.getElementById('pts-name').textContent = u.name || u.full_name || 'Chưa đặt tên';
            document.getElementById('pts-email').textContent = `${u.phone || ''} • ${u.email || ''}`;
            const tierBadgeEl = document.getElementById('pts-tier-badge');
            if (tierBadgeEl) tierBadgeEl.outerHTML = `<span id="pts-tier-badge">${getTierBadgeHtml(u.tier || u.member_tier)}</span>`;
            document.getElementById('pts-balance').innerHTML = `<span>${new Intl.NumberFormat('vi-VN').format(u.points || u.points_balance || 0)}</span> ${ffIcon('coin', 14)}`;
            document.getElementById('pts-spent').textContent = money(u.total_spent || 0);

            if (!txs.length) {
              tbody.innerHTML = '<tr><td colspan="5" class="empty-state">Thành viên chưa có giao dịch điểm nào.</td></tr>';
              return;
            }

            const txTypeMap = {
              EARN: { label: 'Tích điểm đơn', cls: 'tx-type-earn' },
              REDEEM_CHECKOUT: { label: 'Giảm giá đơn', cls: 'tx-type-redeem' },
              REDEEM_VOUCHER: { label: 'Đổi voucher', cls: 'tx-type-voucher' },
              REFUND_RESTORE: { label: 'Hoàn điểm hủy', cls: 'tx-type-restore' },
              REFUND_REVOKE: { label: 'Thu hồi điểm', cls: 'tx-type-revoke' },
              ADMIN_ADJUST: { label: 'Điều chỉnh', cls: 'tx-type-adjust' }
            };

            tbody.innerHTML = txs.map((tx) => {
              const typeInfo = txTypeMap[tx.transaction_type] || { label: tx.transaction_type, cls: 'tx-type-adjust' };
              const pts = Number(tx.points) || 0;
              const ptsDisplay = pts > 0
                ? `<span class="pts-positive">+${pts}</span>`
                : (pts < 0 ? `<span class="pts-negative">${pts}</span>` : `<span style="color:#64748b; font-weight:700;">0</span>`);

              return `
                <tr>
                  <td style="color:#64748b;">${tx.created_at ? formatVietnamDateTime(tx.created_at) : '—'}</td>
                  <td><span class="tx-type-tag ${typeInfo.cls}">${typeInfo.label}</span></td>
                  <td>${ptsDisplay}</td>
                  <td>${escapeHtml(tx.description || (tx.order_code ? `Đơn hàng #${tx.order_code}` : 'Giao dịch điểm'))}</td>
                  <td style="text-align: right; font-weight:700;"><span style="display:inline-flex;align-items:center;gap:4px;"><span>${new Intl.NumberFormat('vi-VN').format(tx.balance_after)}</span> ${ffIcon('coin', 13)}</span></td>
                </tr>
              `;
            }).join('');
          } else {
            tbody.innerHTML = `<tr><td colspan="5" class="empty-state">${escapeHtml(result.message || 'Lỗi khi tải lịch sử điểm.')}</td></tr>`;
          }
        } catch (err) {
          tbody.innerHTML = `<tr><td colspan="5" class="empty-state">Lỗi kết nối: ${escapeHtml(err.message)}</td></tr>`;
        }
      };

      async function loadLoyaltyConfig() {
        try {
          const res = await fetch('api.php?action=get_loyalty_config');
          const result = await res.json();
          if (result.success && result.data) {
            const tiers = result.data.tiers || {};
            const settings = result.data.settings || {};

            // Populate thresholds
            if (tiers.SILVER && document.getElementById('cfg-silver-min-spent')) {
              document.getElementById('cfg-silver-min-spent').value = tiers.SILVER.min_spent || 1000000;
            }
            if (tiers.GOLD && document.getElementById('cfg-gold-min-spent')) {
              document.getElementById('cfg-gold-min-spent').value = tiers.GOLD.min_spent || 3000000;
            }
            if (tiers.DIAMOND && document.getElementById('cfg-diamond-min-spent')) {
              document.getElementById('cfg-diamond-min-spent').value = tiers.DIAMOND.min_spent || 5000000;
            }

            // Populate ratios
            if (tiers.BRONZE && document.getElementById('cfg-bronze-ratio')) {
              document.getElementById('cfg-bronze-ratio').value = tiers.BRONZE.point_ratio ?? tiers.BRONZE.points_ratio ?? 1.0;
            }
            if (tiers.SILVER && document.getElementById('cfg-silver-ratio')) {
              document.getElementById('cfg-silver-ratio').value = tiers.SILVER.point_ratio ?? tiers.SILVER.points_ratio ?? 1.5;
            }
            if (tiers.GOLD && document.getElementById('cfg-gold-ratio')) {
              document.getElementById('cfg-gold-ratio').value = tiers.GOLD.point_ratio ?? tiers.GOLD.points_ratio ?? 2.0;
            }
            if (tiers.DIAMOND && document.getElementById('cfg-diamond-ratio')) {
              document.getElementById('cfg-diamond-ratio').value = tiers.DIAMOND.point_ratio ?? tiers.DIAMOND.points_ratio ?? 3.0;
            }

            // Populate settings
            if (document.getElementById('cfg-point-to-vnd')) {
              document.getElementById('cfg-point-to-vnd').value = settings.point_to_vnd_rate || 100;
            }
            if (document.getElementById('cfg-spending-step')) {
              document.getElementById('cfg-spending-step').value = settings.spending_step_vnd || 10000;
            }
            if (document.getElementById('cfg-min-redeem-points')) {
              document.getElementById('cfg-min-redeem-points').value = settings.min_redeem_points || 100;
            }

            // RBAC UI Enforcement
            const noticeContainer = document.getElementById('loyalty-role-notice-container');
            const saveBtn = document.getElementById('btn-save-loyalty-config');
            if (!isAdminUser) {
              // Staff view-only mode
              document.querySelectorAll('.loyalty-cfg-input').forEach((input) => input.disabled = true);
              if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.style.opacity = '0.5';
                saveBtn.style.cursor = 'not-allowed';
                saveBtn.title = 'Chỉ Quản trị viên mới có quyền cập nhật cấu hình';
              }
              if (noticeContainer) {
                noticeContainer.innerHTML = `
                  <div class="loyalty-role-notice">
                    <span style="display:inline-flex;color:#ea580c;">${ffIcon('shield', 20)}</span>
                    <div>
                      <strong>Chế độ Xem (Nhân viên hỗ trợ - Staff)</strong>
                      <p>Bạn có quyền xem thông tin cấp bậc và tỷ lệ tích điểm. Chỉ Quản Trị Viên (Admin) mới có quyền thay đổi cấu hình hệ thống.</p>
                    </div>
                  </div>
                `;
              }
            }
            loyaltyConfigLoaded = true;
          }
        } catch (err) {
          console.error('Lỗi khi tải cấu hình loyalty:', err);
        }
      }

      async function saveLoyaltyConfig() {
        if (!isAdminUser) {
          showToast('Từ chối quyền: Chỉ Quản trị viên mới có thể cập nhật cấu hình.', true);
          return;
        }

        const saveBtn = document.getElementById('btn-save-loyalty-config');
        const alertBanner = document.getElementById('loyalty-config-alert');
        saveBtn.disabled = true;
        saveBtn.innerHTML = `${ffIcon('clock', 15)}<span>Đang lưu...</span>`;

        const payload = {
          action: 'save_loyalty_config',
          thresholds: {
            SILVER: parseFloat(document.getElementById('cfg-silver-min-spent').value) || 1000000,
            GOLD: parseFloat(document.getElementById('cfg-gold-min-spent').value) || 3000000,
            DIAMOND: parseFloat(document.getElementById('cfg-diamond-min-spent').value) || 5000000
          },
          ratios: {
            BRONZE: parseFloat(document.getElementById('cfg-bronze-ratio').value) || 1.0,
            SILVER: parseFloat(document.getElementById('cfg-silver-ratio').value) || 1.5,
            GOLD: parseFloat(document.getElementById('cfg-gold-ratio').value) || 2.0,
            DIAMOND: parseFloat(document.getElementById('cfg-diamond-ratio').value) || 3.0
          },
          settings: {
            point_to_vnd_rate: parseFloat(document.getElementById('cfg-point-to-vnd').value) || 100,
            spending_step_vnd: parseFloat(document.getElementById('cfg-spending-step').value) || 10000,
            min_redeem_points: parseInt(document.getElementById('cfg-min-redeem-points').value, 10) || 100
          }
        };

        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
          });
          const result = await res.json();

          if (result.success) {
            showToast('Đã lưu cấu hình Hạng & Điểm thưởng thành công!');
            try {
              new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'loyalty' });
            } catch (e) {}
            if (alertBanner) {
              alertBanner.className = 'loyalty-alert-banner success';
              alertBanner.innerHTML = `<span style="display:inline-flex;">${ffIcon('check', 15)}</span> <strong>Thành công!</strong> Cấu hình đã được lưu vào hệ thống và áp dụng ngay lập tức.`;
              alertBanner.hidden = false;
            }
          } else {
            showToast(result.message || 'Lỗi khi lưu cấu hình.', true);
            if (alertBanner) {
              alertBanner.className = 'loyalty-alert-banner error';
              alertBanner.innerHTML = `<span style="display:inline-flex;">${ffIcon('alert', 15)}</span> <strong>Lỗi:</strong> ${escapeHtml(result.message || 'Không thể lưu.')}`;
              alertBanner.hidden = false;
            }
          }
        } catch (err) {
          showToast('Lỗi kết nối: ' + err.message, true);
        } finally {
          saveBtn.disabled = false;
          saveBtn.innerHTML = `${ffIcon('save', 15)}<span>Lưu Cấu Hình</span>`;
        }
      }

      // Membership Tab switching
      document.getElementById('tab-btn-members')?.addEventListener('click', () => {
        document.getElementById('tab-btn-members').classList.add('active');
        document.getElementById('tab-btn-config').classList.remove('active');
        document.getElementById('membership-tab-ledger').hidden = false;
        document.getElementById('membership-tab-config').hidden = true;
      });
      document.getElementById('tab-btn-config')?.addEventListener('click', () => {
        document.getElementById('tab-btn-config').classList.add('active');
        document.getElementById('tab-btn-members').classList.remove('active');
        document.getElementById('membership-tab-config').hidden = false;
        document.getElementById('membership-tab-ledger').hidden = true;
        if (!loyaltyConfigLoaded) loadLoyaltyConfig();
      });

      // Member Search & Tier Filter
      let memberSearchTimeout = null;
      document.getElementById('member-search-input')?.addEventListener('input', (e) => {
        clearTimeout(memberSearchTimeout);
        memberSearchTimeout = setTimeout(() => {
          membershipSearchTerm = e.target.value.trim().toLocaleLowerCase('vi');
          loadMembershipData(1);
        }, 300);
      });
      document.getElementById('member-tier-filter')?.addEventListener('change', (e) => {
        membershipTierFilter = e.target.value;
        loadMembershipData(1);
      });
      document.getElementById('btn-refresh-members')?.addEventListener('click', () => {
        loadMembershipData(1);
      });

      // Modal Dialog close events
      const ptsDialog = document.getElementById('points-history-dialog');
      document.getElementById('btn-close-points-dialog')?.addEventListener('click', () => ptsDialog?.close());
      document.getElementById('btn-cancel-points-dialog')?.addEventListener('click', () => ptsDialog?.close());
      ptsDialog?.addEventListener('click', (e) => { if (e.target === ptsDialog) ptsDialog.close(); });

      // Member Edit / Tier Promotion Modal Logic
      const editMemDialog = document.getElementById('member-loyalty-edit-dialog');
      const editMemForm = document.getElementById('form-edit-member-loyalty');
      let currentEditingMember = null;

      function selectEditMemberTier(tierCode) {
        const code = String(tierCode || 'BRONZE').toUpperCase();
        const hiddenInput = document.getElementById('edit-mem-tier-value');
        if (hiddenInput) hiddenInput.value = code;

        const cards = document.querySelectorAll('#edit-mem-tier-grid .tier-select-card');
        let matchedMinSpent = 0;
        cards.forEach((btn) => {
          const isMatch = (btn.dataset.tier || '').toUpperCase() === code;
          btn.classList.toggle('is-selected', isMatch);
          if (isMatch) {
            matchedMinSpent = Number(btn.dataset.minSpent || 0);
          }
        });

        const syncChk = document.getElementById('edit-mem-sync-spent');
        const spentInput = document.getElementById('edit-mem-spent');
        const hintEl = document.getElementById('edit-mem-spent-hint');
        if (hintEl) {
          hintEl.textContent = `Mốc chuẩn của hạng ${code}: ${money(matchedMinSpent)}`;
        }
        if (syncChk?.checked && spentInput) {
          const baseSpent = Number(currentEditingMember?.total_spent || 0);
          spentInput.value = String(Math.max(baseSpent, matchedMinSpent));
        }
      }

      document.querySelectorAll('#edit-mem-tier-grid .tier-select-card').forEach((btn) => {
        btn.addEventListener('click', () => {
          selectEditMemberTier(btn.dataset.tier);
        });
      });

      document.getElementById('edit-mem-sync-spent')?.addEventListener('change', (e) => {
        const tierCode = document.getElementById('edit-mem-tier-value')?.value || 'BRONZE';
        const activeCard = document.querySelector(`#edit-mem-tier-grid .tier-select-card[data-tier="${tierCode}"]`);
        const minSpent = Number(activeCard?.dataset.minSpent || 0);
        const spentInput = document.getElementById('edit-mem-spent');
        if (spentInput) {
          const baseSpent = Number(currentEditingMember?.total_spent || 0);
          if (e.target.checked) {
            spentInput.value = String(Math.max(baseSpent, minSpent));
          } else {
            spentInput.value = String(Math.round(baseSpent));
          }
        }
      });

      document.querySelectorAll('#member-loyalty-edit-dialog .quick-pts-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          const add = Number(btn.dataset.addPts || 0);
          const ptsInput = document.getElementById('edit-mem-points');
          if (ptsInput) {
            ptsInput.value = String(Math.max(0, (Number(ptsInput.value) || 0) + add));
          }
        });
      });

      window.openEditMemberLoyaltyModal = async function(userId) {
        if (!editMemDialog) return;
        const member = membershipMembers.find((m) => Number(m.id) === Number(userId));
        if (!member) {
          showToast('Không tìm thấy dữ liệu thành viên.', true);
          return;
        }
        currentEditingMember = member;

        // Cập nhật mốc min_spent từ cấu hình hiện tại (nếu có)
        try {
          const cfgRes = await fetch('api.php?action=get_loyalty_config');
          const cfgJson = await cfgRes.json();
          if (cfgJson.success && cfgJson.data?.tiers) {
            const tiers = cfgJson.data.tiers;
            document.querySelectorAll('#edit-mem-tier-grid .tier-select-card').forEach((btn) => {
              const tc = (btn.dataset.tier || '').toUpperCase();
              if (tiers[tc]) {
                const ms = Number(tiers[tc].min_spent || 0);
                const ratio = Number(tiers[tc].point_ratio || 1);
                btn.dataset.minSpent = String(ms);
                const metaEl = btn.querySelector('.tier-select-meta');
                if (metaEl) {
                  metaEl.textContent = `x${ratio} điểm • ${ms >= 1000000 ? (ms / 1000000) + 'Tr' : money(ms)}`;
                }
              }
            });
          }
        } catch (e) {}

        document.getElementById('edit-mem-user-id').value = String(member.id);
        document.getElementById('edit-mem-avatar').textContent = (member.full_name || 'U').trim().charAt(0).toUpperCase();
        document.getElementById('edit-mem-name').textContent = member.full_name || 'Chưa đặt tên';
        document.getElementById('edit-mem-email').textContent = `${member.phone || 'Chưa có SĐT'} • ${member.email || ''}`;
        const curBadge = document.getElementById('edit-mem-current-tier-badge');
        if (curBadge) curBadge.outerHTML = `<span id="edit-mem-current-tier-badge">${getTierBadgeHtml(member.member_tier)}</span>`;

        document.getElementById('edit-mem-sync-spent').checked = false;
        document.getElementById('edit-mem-points').value = String(member.points_balance || 0);
        document.getElementById('edit-mem-spent').value = String(Math.round(Number(member.total_spent || 0)));
        document.getElementById('edit-mem-reason').value = '';

        selectEditMemberTier(member.member_tier || 'BRONZE');
        editMemDialog.showModal();
      };

      document.getElementById('btn-close-edit-member-dialog')?.addEventListener('click', () => editMemDialog?.close());
      document.getElementById('btn-cancel-edit-member-dialog')?.addEventListener('click', () => editMemDialog?.close());
      editMemDialog?.addEventListener('click', (e) => { if (e.target === editMemDialog) editMemDialog.close(); });

      editMemForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const saveBtn = document.getElementById('btn-save-edit-member');
        const userId = Number(document.getElementById('edit-mem-user-id')?.value || 0);
        const memberTier = document.getElementById('edit-mem-tier-value')?.value || 'BRONZE';
        const pointsBalance = Number(document.getElementById('edit-mem-points')?.value || 0);
        const totalSpent = Number(document.getElementById('edit-mem-spent')?.value || 0);
        const syncMinSpent = !!document.getElementById('edit-mem-sync-spent')?.checked;
        const reason = document.getElementById('edit-mem-reason')?.value.trim() || '';

        if (!userId) return;
        if (saveBtn) {
          saveBtn.disabled = true;
          saveBtn.innerHTML = `${ffIcon('clock', 15)}<span>Đang lưu...</span>`;
        }

        try {
          const res = await fetch('api.php?action=update_member_loyalty', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              action: 'update_member_loyalty',
              user_id: userId,
              member_tier: memberTier,
              points_balance: pointsBalance,
              total_spent: totalSpent,
              sync_min_spent: syncMinSpent,
              reason
            })
          });
          const result = await res.json();

          if (result.success) {
            showToast(result.message || 'Cập nhật hạng thành viên thành công!');
            editMemDialog?.close();
            await window.loadMembershipData(membershipPage);
            try {
              const ch = new BroadcastChannel('fastfood_realtime');
              ch.postMessage({ type: 'content:updated', collection: 'loyalty', userId });
              ch.postMessage({ type: 'content:updated', collection: 'vouchers', userId });
            } catch (err) {}
          } else {
            showToast(result.message || 'Không thể cập nhật thông tin thành viên.', true);
          }
        } catch (err) {
          showToast('Lỗi kết nối: ' + err.message, true);
        } finally {
          if (saveBtn) {
            saveBtn.disabled = false;
            saveBtn.innerHTML = `${ffIcon('save', 15)}<span>Lưu Thay Đổi</span>`;
          }
        }
      });

      // Save loyalty config button
      document.getElementById('btn-save-loyalty-config')?.addEventListener('click', saveLoyaltyConfig);

      // === Voucher Management (Voucher Shop & Sinh Nhật) Logic ===
      let vouchersLoaded = false;
      let adminVouchersList = [];
      const vcDialog = document.getElementById('voucher-admin-dialog');

      window.loadAdminVouchers = async function() {
        const tbody = document.getElementById('vouchers-table-body');
        if (!tbody) return;
        tbody.innerHTML = '<tr><td colspan="7" class="empty-state">Đang tải danh sách voucher...</td></tr>';

        const searchVal = document.getElementById('vc-search-input')?.value.trim() || '';
        const typeVal = document.getElementById('vc-filter-type')?.value || '';
        const scopeVal = document.getElementById('vc-filter-scope')?.value || '';
        const tierVal = document.getElementById('vc-filter-tier')?.value || '';
        const statusVal = document.getElementById('vc-filter-status')?.value || '';

        const scSelect = document.getElementById('vc-filter-scope');
        const tierSelect = document.getElementById('vc-filter-tier');
        const stSelect = document.getElementById('vc-filter-status');
        const resetBtn = document.getElementById('vc-btn-reset-filters');
        const clearBtn = document.getElementById('vc-search-clear');

        if (clearBtn) clearBtn.style.display = searchVal ? 'flex' : 'none';
        if (scSelect) scSelect.classList.toggle('is-active-filter', Boolean(scopeVal));
        if (tierSelect) tierSelect.classList.toggle('is-active-filter', Boolean(tierVal));
        if (stSelect) stSelect.classList.toggle('is-active-filter', Boolean(statusVal));

        document.querySelectorAll('#vc-quick-tabs .vc-quick-tab').forEach(btn => {
          const bt = btn.getAttribute('data-quick-type') || '';
          const bs = btn.getAttribute('data-quick-scope') || '';
          btn.classList.toggle('active', bt === typeVal && bs === scopeVal);
        });

        const hasActiveFilter = Boolean(searchVal || typeVal || scopeVal || tierVal || statusVal);
        if (resetBtn) resetBtn.style.display = hasActiveFilter ? 'inline-flex' : 'none';

        try {
          const params = new URLSearchParams({
            action: 'get_admin_vouchers',
            search: searchVal,
            voucher_type: typeVal,
            min_member_tier: tierVal,
            is_active: statusVal
          });
          const res = await fetch(`api.php?${params.toString()}`);
          const result = await res.json();

          if (result.success && result.data) {
            adminVouchersList = result.data.vouchers || [];
            const stats = result.data.stats || {};

            const filteredRows = adminVouchersList.filter(v => {
              if (!scopeVal) return true;
              const vScope = v.applicable_scope === 'specific' ? 'specific' : 'all';
              return vScope === scopeVal;
            });

            const tEl = document.getElementById('vc-stat-total');
            const aEl = document.getElementById('vc-stat-active');
            const aSubEl = document.getElementById('vc-stat-active-sub');
            const uEl = document.getElementById('vc-stat-usages');
            const dEl = document.getElementById('vc-stat-discount');
            const bEl = document.getElementById('vc-stat-birthday');
            const navBadge = document.getElementById('vouchers-nav-badge');
            const resLbl = document.getElementById('vc-table-result-label');

            if (tEl) tEl.textContent = stats.total_vouchers || 0;
            if (aEl) aEl.textContent = stats.active_vouchers || 0;
            if (aSubEl) aSubEl.textContent = stats.active_vouchers || 0;
            if (uEl) uEl.textContent = stats.total_usages || 0;
            if (dEl) dEl.textContent = money(stats.total_discount || 0);
            if (bEl) bEl.textContent = stats.birthday_gifted || 0;
            if (navBadge) navBadge.textContent = stats.active_vouchers || stats.total_vouchers || 0;
            if (resLbl) resLbl.textContent = `Hiển thị ${filteredRows.length} / ${stats.total_vouchers || adminVouchersList.length} voucher`;

            renderAdminVouchersTable(filteredRows);
            vouchersLoaded = true;
          } else {
            tbody.innerHTML = `<tr><td colspan="7" class="empty-state">${escapeHtml(result.message || 'Không thể tải voucher.')}</td></tr>`;
          }
        } catch (err) {
          tbody.innerHTML = `<tr><td colspan="7" class="empty-state">Lỗi kết nối: ${escapeHtml(err.message)}</td></tr>`;
        }
      };

      window.copyVoucherCodeAdmin = function(code) {
        if (!code) return;
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(code).then(() => {
            showToast('Đã sao chép mã: ' + code);
          }).catch(() => {
            showToast('Mã voucher: ' + code);
          });
        } else {
          showToast('Mã voucher: ' + code);
        }
      };

      function renderAdminVouchersTable(vouchers) {
        const tbody = document.getElementById('vouchers-table-body');
        if (!tbody) return;

        if (!vouchers.length) {
          tbody.innerHTML = '<tr><td colspan="7" class="empty-state">Không tìm thấy voucher nào phù hợp với bộ lọc.</td></tr>';
          return;
        }

        tbody.innerHTML = vouchers.map(v => {
          const typeBadge = {
            percentage: `<span class="badge" style="background:#fff7ed; color:#ea580c; border:1px solid #fed7aa; font-weight:800; font-size:11px; display:inline-flex; align-items:center; gap:4px;">${ffIcon('percent', 12)} Giảm %</span>`,
            fixed: `<span class="badge" style="background:#fef3c7; color:#b45309; border:1px solid #fde68a; font-weight:800; font-size:11px; display:inline-flex; align-items:center; gap:4px;">${ffIcon('banknote', 12)} Giảm VND</span>`,
            free_shipping: `<span class="badge" style="background:#dcfce7; color:#15803d; border:1px solid #bbf7d0; font-weight:800; font-size:11px; display:inline-flex; align-items:center; gap:4px;">${ffIcon('truck', 12)} Freeship</span>`,
            bogo: `<span class="badge" style="background:#fce7f3; color:#be185d; border:1px solid #fbcfe8; font-weight:800; font-size:11px; display:inline-flex; align-items:center; gap:4px;">${ffIcon('gift', 12)} Mua 1 Tặng 1</span>`
          }[v.voucher_type] || '<span class="badge">Ưu đãi</span>';

          const discText = v.voucher_type === 'percentage'
            ? `<strong style="color:#ea580c; font-size:13.5px;">Giảm ${parseFloat(v.discount_value)}%</strong>`
            : (v.voucher_type === 'free_shipping'
              ? `<strong style="color:#15803d; font-size:13px;">Tối đa ${money(v.discount_value)}</strong>`
              : `<strong style="color:#ea580c; font-size:13.5px;">Giảm ${money(v.discount_value)}</strong>`);

          const minOrderNum = parseFloat(v.min_order_value || 0);
          const maxDiscNum = parseFloat(v.max_discount_amount || 0);
          const condParts = [];
          condParts.push(minOrderNum > 0 ? `Đơn từ ${money(minOrderNum)}` : 'Mọi đơn hàng');
          if (v.voucher_type === 'percentage' && maxDiscNum > 0) {
            condParts.push(`Tối đa ${money(maxDiscNum)}`);
          }

          const tierConfig = {
            DIAMOND: { color: '#0284c7', bg: '#e0f2fe', border: '#bae6fd', label: 'Diamond', code: 'DIAMOND' },
            GOLD:    { color: '#b45309', bg: '#fef3c7', border: '#fde68a', label: 'Gold',    code: 'GOLD' },
            SILVER:  { color: '#475569', bg: '#f1f5f9', border: '#cbd5e1', label: 'Silver',  code: 'SILVER' },
            BRONZE:  { color: '#9a3412', bg: '#fff7ed', border: '#ffedd5', label: 'Bronze',  code: 'BRONZE' },
          };
          const tInfo = tierConfig[v.min_member_tier];
          const reqTier = tInfo
            ? `<span style="display:inline-flex; align-items:center; gap:4px; background:${tInfo.bg}; color:${tInfo.color}; border:1px solid ${tInfo.border}; font-weight:800; font-size:11px; padding:2px 7px; border-radius:6px; white-space:nowrap;">${ffTierSvg(tInfo.code, 12)} ${tInfo.label}+</span>`
            : '<span style="display:inline-block; color:#64748b; font-size:11px; font-weight:700; background:#f8fafc; padding:2px 7px; border-radius:6px; border:1px solid #e2e8f0; white-space:nowrap;">Mọi hạng</span>';

          const isActive = parseInt(v.is_active, 10) === 1;
          const statusBadge = isActive
            ? '<span class="vc-status-pill is-active"><span class="status-pulse-dot dot-active"></span>Hoạt động</span>'
            : '<span class="vc-status-pill is-locked"><span class="status-pulse-dot dot-locked"></span>Đã khóa</span>';

          const used = Math.max(parseInt(v.actual_usages || 0, 10), parseInt(v.usage_count || 0, 10));
          const limit = parseInt(v.usage_limit, 10);
          const pctRaw = limit > 0 ? Math.min(100, (used / limit) * 100) : null;
          let pctText = '0';
          if (pctRaw !== null && used > 0) {
            if (pctRaw >= 1) {
              pctText = String(Math.round(pctRaw * 10) / 10);
            } else {
              const oneDec = Math.round(pctRaw * 10) / 10;
              pctText = oneDec >= 0.1 ? String(oneDec) : String(Math.max(0.01, Math.round(pctRaw * 100) / 100));
            }
          }
          const barWidth = pctRaw !== null && used > 0 ? Math.min(100, Math.max(4, pctRaw)) : 0;
          const perUserLim = v.min_member_tier && v.min_member_tier !== 'ALL' ? 1 : (parseInt(v.user_limit || 1, 10) || 1);
          const usageDisplay = limit > 0 ? `
            <div style="min-width:115px;">
              <div style="display:flex; justify-content:space-between; font-size:11.5px; font-weight:750; margin-bottom:4px;">
                <span>${used}/${limit}</span>
                <span style="color:${pctRaw >= 100 ? '#dc2626' : '#64748b'}; font-weight:800;">${pctText}%</span>
              </div>
              <div style="background:#e2e8f0; height:6px; border-radius:99px; overflow:hidden;">
                <div style="background:${pctRaw >= 100 ? '#ef4444' : (pctRaw >= 80 ? '#f59e0b' : '#16a34a')}; width:${barWidth}%; height:100%; border-radius:99px;"></div>
              </div>
              <div style="font-size:10.5px; color:#94a3b8; margin-top:3px;">Giới hạn: ${perUserLim} lần/khách</div>
            </div>
          ` : `<div><strong style="color:#0f172a;">${used}</strong> / ∞<div style="font-size:10.5px; color:#94a3b8; margin-top:2px;">${perUserLim} lần/khách</div></div>`;

          const endDateText = v.end_date ? formatVietnamDateTime(v.end_date) : 'Vô hạn';
          const sourceTag = parseInt(v.is_birthday_voucher, 10) === 1
            ? `<span style="display:inline-flex; align-items:center; gap:4px; margin-top:4px; font-size:10.5px; color:#b45309; font-weight:700;">${ffIcon('cake', 12)} Sinh Nhật</span>`
            : (String(v.code || '').startsWith('UP-')
              ? `<span style="display:inline-flex; align-items:center; gap:4px; margin-top:4px; font-size:10.5px; color:#7c3aed; font-weight:700;">${ffIcon('crown', 12)} Thăng hạng</span>`
              : (parseInt(v.is_public, 10) === 1
                ? '<span style="display:inline-block; margin-top:4px; font-size:10.5px; color:#16a34a; font-weight:650;">● Công khai</span>'
                : '<span style="display:inline-block; margin-top:4px; font-size:10.5px; color:#64748b; font-weight:650;">○ Riêng tư</span>'));

          const scopeBadge = v.applicable_scope === 'specific' && v.applicable_label
            ? `<span class="vc-scope-chip is-specific">${ffIcon('utensils', 12)} ${escapeHtml(v.applicable_label)}</span>`
            : `<span class="vc-scope-chip is-all">${ffIcon('globe', 12)} Toàn thực đơn</span>`;

          return `
            <tr>
              <td style="white-space:nowrap;">
                <span class="vc-copy-pill" onclick="window.copyVoucherCodeAdmin('${escapeHtml(v.code)}')" title="Click để sao chép mã">
                  ${escapeHtml(v.code)}
                </span>
                <div>${sourceTag}</div>
              </td>
              <td>
                <div class="vc-cell-title-wrap">
                  <span class="vc-cell-title">${escapeHtml(v.title)}</span>
                  <span class="vc-cell-desc">${escapeHtml(v.description || '')}</span>
                  ${scopeBadge}
                </div>
              </td>
              <td style="white-space:nowrap;">
                <div style="margin-bottom:4px;">${typeBadge}</div>
                <div>${discText}</div>
                <div style="font-size:11px; color:#64748b; margin-top:2px;">${condParts.join(' • ')}</div>
              </td>
              <td>${usageDisplay}</td>
              <td style="white-space:nowrap;">
                <div>${reqTier}</div>
                <div style="font-size:11px; color:#64748b; margin-top:5px;">HSD: ${endDateText}</div>
              </td>
              <td style="white-space:nowrap;">${statusBadge}</td>
              <td style="text-align:right; white-space:nowrap;">
                <div class="row-actions" style="justify-content:flex-end;">
                  <button type="button" class="action-button" onclick="window.openGiftVoucherModal(${v.id})" title="Tặng Voucher &amp; Gửi thông báo qua Email" style="color:#c2410c;border-color:#fed7aa;background:#fff7ed;">
                    ${ffIcon('gift', 13)} Tặng / Email
                  </button>
                  <button type="button" class="action-button" onclick="window.openEditVoucherModal(${v.id})" title="Chỉnh sửa voucher">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m14 5 5 5M4 20l4.5-1 11-11a2.1 2.1 0 0 0-3-3l-11 11z"/></svg>Sửa
                  </button>
                  <button type="button" class="action-button" onclick="window.toggleVoucherStatus(${v.id})" title="${isActive ? 'Khóa voucher' : 'Kích hoạt voucher'}">
                    ${isActive ? `${ffIcon('lock', 13)} Khóa` : `${ffIcon('unlock', 13)} Mở`}
                  </button>
                  <button type="button" class="action-button delete" onclick="window.deleteVoucher(${v.id})" title="Xóa voucher">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 14h12l1-14M9 7V4h6v3"/></svg>
                  </button>
                </div>
              </td>
            </tr>
          `;
        }).join('');
      }

      window.selectVoucherTypeModal = function(type) {
        const select = document.getElementById('v-field-type');
        if (select) {
          select.value = type;
        }
        document.querySelectorAll('#vc-modal-type-selector .vc-type-card').forEach(card => {
          card.classList.toggle('active', card.getAttribute('data-type') === type);
        });
        updateVoucherFormTypeLabels();
        updateLiveVoucherPreview();
      };

      window.updateLiveVoucherPreview = function() {
        const type = document.getElementById('v-field-type')?.value || 'percentage';
        const discVal = parseFloat(document.getElementById('v-field-disc-val')?.value) || 0;
        const code = (document.getElementById('v-field-code')?.value || 'FASTCODE').trim().toUpperCase();
        const title = (document.getElementById('v-field-title')?.value || 'Tiêu đề voucher').trim();
        const minOrder = parseFloat(document.getElementById('v-field-min-order')?.value) || 0;
        const maxDisc = parseFloat(document.getElementById('v-field-max-disc')?.value) || 0;
        const tier = document.getElementById('v-field-tier')?.value || 'ALL';
        const scope = document.getElementById('v-field-scope')?.value || 'all';
        const scopeLabel = (document.getElementById('v-field-scope-label')?.value || '').trim();
        const kwText = (document.getElementById('v-field-keywords')?.value || '').trim();
        const isActive = document.getElementById('v-field-active')?.checked ?? true;

        const iconEl = document.getElementById('vc-prev-icon');
        const discEl = document.getElementById('vc-prev-discount');
        const subEl = document.getElementById('vc-prev-stub-label');
        const titleEl = document.getElementById('vc-prev-title');
        const codeEl = document.getElementById('vc-prev-code');
        const condEl = document.getElementById('vc-prev-cond');
        const tierEl = document.getElementById('vc-prev-tier');
        const scopeEl = document.getElementById('vc-prev-scope');
        const statusEl = document.getElementById('vc-prev-status');
        const stubEl = document.getElementById('vc-prev-stub');

        if (codeEl) codeEl.textContent = code;
        if (titleEl) titleEl.textContent = title;
        if (tierEl) {
          tierEl.innerHTML = `${ffIcon('crown', 12)} <span>${tier === 'ALL' ? 'Tất cả thành viên' : `Từ Hạng ${escapeHtml(tier)}+`}</span>`;
        }
        if (scopeEl) {
          if (type !== 'free_shipping' && scope === 'specific') {
            const catNames = Array.from(document.querySelectorAll('.v-scope-cat-cb:checked')).map(cb => cb.parentElement.textContent.trim());
            const previewLbl = scopeLabel || (catNames.length ? catNames.join(', ') : (kwText || 'Nhóm món chỉ định'));
            scopeEl.innerHTML = `${ffIcon('utensils', 12)} <span>${escapeHtml(previewLbl)}</span>`;
            scopeEl.style.display = 'inline-flex';
          } else {
            scopeEl.style.display = 'none';
          }
        }
        if (statusEl) {
          statusEl.style.color = isActive ? '#16a34a' : '#dc2626';
          statusEl.textContent = isActive ? '● Hoạt động' : '● Đã khóa';
        }

        let condText = minOrder > 0 ? `Đơn tối thiểu ${money(minOrder)}` : 'Áp dụng mọi đơn hàng';
        if (type === 'percentage' && maxDisc > 0) {
          condText += ` (Tối đa ${money(maxDisc)})`;
        }
        if (condEl) condEl.textContent = condText;

        if (type === 'percentage') {
          if (iconEl) iconEl.innerHTML = ffIcon('percent', 22);
          if (discEl) discEl.textContent = `${discVal}%`;
          if (subEl) subEl.textContent = 'GIẢM GIÁ';
          if (stubEl) stubEl.style.background = 'linear-gradient(135deg, #f97316, #ea580c)';
        } else if (type === 'fixed') {
          if (iconEl) iconEl.innerHTML = ffIcon('banknote', 22);
          if (discEl) discEl.textContent = discVal >= 1000 ? `${Math.round(discVal / 1000)}k` : `${discVal}đ`;
          if (subEl) subEl.textContent = 'TIỀN MẶT';
          if (stubEl) stubEl.style.background = 'linear-gradient(135deg, #f59e0b, #d97706)';
        } else if (type === 'free_shipping') {
          if (iconEl) iconEl.innerHTML = ffIcon('truck', 22);
          if (discEl) discEl.textContent = '0đ';
          if (subEl) subEl.textContent = 'FREESHIP';
          if (stubEl) stubEl.style.background = 'linear-gradient(135deg, #10b981, #059669)';
        } else if (type === 'bogo') {
          if (iconEl) iconEl.innerHTML = ffIcon('gift', 22);
          if (discEl) discEl.textContent = '1+1';
          if (subEl) subEl.textContent = 'TẶNG MÓN';
          if (stubEl) stubEl.style.background = 'linear-gradient(135deg, #ec4899, #db2777)';
        }
      };

      window.syncTierUserLimitRule = function() {
        const tierSelect = document.getElementById('v-field-tier');
        const userLimitInput = document.getElementById('v-field-user-limit');
        const hint = document.getElementById('v-field-user-limit-hint');
        if (!tierSelect || !userLimitInput) return;
        const isTierRestricted = tierSelect.value && tierSelect.value !== 'ALL';
        if (isTierRestricted) {
          userLimitInput.value = 1;
          userLimitInput.readOnly = true;
          userLimitInput.style.background = '#f8fafc';
          if (hint) hint.style.display = 'block';
        } else {
          userLimitInput.readOnly = false;
          userLimitInput.style.background = '';
          if (hint) hint.style.display = 'none';
        }
      };

      window.toggleVoucherScopeFields = function() {
        const typeEl = document.getElementById('v-field-type');
        const scopeEl = document.getElementById('v-field-scope');
        const wrap = document.getElementById('v-scope-specific-wrap');
        if (!scopeEl || !wrap) return;
        if (typeEl && typeEl.value === 'free_shipping') {
          scopeEl.value = 'all';
          scopeEl.disabled = true;
        } else {
          scopeEl.disabled = false;
        }
        wrap.style.display = scopeEl.value === 'specific' ? 'flex' : 'none';
      };

      window.openCreateVoucherModal = function() {
        document.getElementById('voucher-dialog-title').textContent = 'Tạo Voucher Mới';
        document.getElementById('voucher-admin-form').reset();
        document.getElementById('v-field-id').value = '';
        document.getElementById('v-field-scope').value = 'all';
        document.querySelectorAll('.v-scope-cat-cb').forEach(cb => cb.checked = false);
        document.getElementById('v-field-keywords').value = '';
        document.getElementById('v-field-scope-label').value = '';
        generateRandomVoucherCode();
        selectVoucherTypeModal('percentage');
        
        const nowStr = new Date().toISOString().slice(0, 16);
        document.getElementById('v-field-start').value = nowStr;

        syncTierUserLimitRule();
        toggleVoucherScopeFields();
        updateLiveVoucherPreview();
        vcDialog?.showModal();
      };

      window.openEditVoucherModal = function(id) {
        const v = adminVouchersList.find(item => parseInt(item.id, 10) === parseInt(id, 10));
        if (!v) return;

        document.getElementById('voucher-dialog-title').textContent = `Chỉnh Sửa Voucher #${v.id} (${v.code})`;
        document.getElementById('v-field-id').value = v.id;
        document.getElementById('v-field-code').value = v.code;
        document.getElementById('v-field-title').value = v.title || '';
        document.getElementById('v-field-desc').value = v.description || '';
        document.getElementById('v-field-disc-val').value = v.discount_value || 0;
        document.getElementById('v-field-min-order').value = v.min_order_value || 0;
        document.getElementById('v-field-max-disc').value = v.max_discount_amount || '';
        document.getElementById('v-field-usage-limit').value = v.usage_limit || 0;
        document.getElementById('v-field-user-limit').value = v.user_limit || 1;
        document.getElementById('v-field-tier').value = v.min_member_tier || 'ALL';
        document.getElementById('v-field-public').checked = parseInt(v.is_public, 10) === 1;
        document.getElementById('v-field-active').checked = parseInt(v.is_active, 10) === 1;
        const sendMailCb = document.getElementById('v-field-send-email');
        if (sendMailCb) sendMailCb.checked = false;

        const scopeVal = v.applicable_scope === 'specific' ? 'specific' : 'all';
        document.getElementById('v-field-scope').value = scopeVal;
        const selectedCats = String(v.applicable_category_ids || '').split(',').map(s => s.trim()).filter(Boolean);
        document.querySelectorAll('.v-scope-cat-cb').forEach(cb => {
          cb.checked = selectedCats.includes(String(cb.value));
        });
        document.getElementById('v-field-keywords').value = v.applicable_keywords || '';
        document.getElementById('v-field-scope-label').value = v.applicable_label || '';

        if (v.start_date) {
          document.getElementById('v-field-start').value = v.start_date.replace(' ', 'T').slice(0, 16);
        }
        if (v.end_date) {
          document.getElementById('v-field-end').value = v.end_date.replace(' ', 'T').slice(0, 16);
        } else {
          document.getElementById('v-field-end').value = '';
        }

        syncTierUserLimitRule();
        selectVoucherTypeModal(v.voucher_type || 'percentage');
        toggleVoucherScopeFields();
        updateLiveVoucherPreview();
        vcDialog?.showModal();
      };

      window.closeVoucherAdminModal = function() {
        vcDialog?.close();
      };

      window.generateRandomVoucherCode = function() {
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        let code = 'FAST';
        for (let i = 0; i < 4; i++) {
          code += chars.charAt(Math.floor(Math.random() * chars.length));
        }
        document.getElementById('v-field-code').value = code;
        updateLiveVoucherPreview();
      };

      window.updateVoucherFormTypeLabels = function() {
        const type = document.getElementById('v-field-type')?.value;
        const lbl = document.getElementById('lbl-discount-val');
        const input = document.getElementById('v-field-disc-val');
        if (!lbl || !input) return;

        if (type === 'percentage') {
          lbl.textContent = 'Mức giảm (%) *';
          input.placeholder = 'VD: 15 (nghĩa là giảm 15%)';
        } else if (type === 'free_shipping') {
          lbl.textContent = 'Mức giảm phí ship tối đa (VNĐ) *';
          input.placeholder = 'VD: 18000';
          if (!input.value || input.value === '0') input.value = '18000';
        } else if (type === 'bogo') {
          lbl.textContent = 'Giá trị món tặng quy đổi (VNĐ) *';
          input.placeholder = 'VD: 35000';
        } else {
          lbl.textContent = 'Số tiền giảm cố định (VNĐ) *';
          input.placeholder = 'VD: 20000';
        }
        if (typeof window.toggleVoucherScopeFields === 'function') {
          window.toggleVoucherScopeFields();
        }
      };

      window.saveVoucherAdminForm = async function(e) {
        e.preventDefault();
        const submitBtn = document.getElementById('btn-save-voucher-submit');
        submitBtn.disabled = true;
        submitBtn.innerHTML = `${ffIcon('clock', 15)}<span>Đang lưu...</span>`;

        const scopeVal = document.getElementById('v-field-scope')?.value || 'all';
        const checkedCats = Array.from(document.querySelectorAll('.v-scope-cat-cb:checked')).map(cb => cb.value);

        const voucherData = {
          id: document.getElementById('v-field-id').value || null,
          code: document.getElementById('v-field-code').value.trim().toUpperCase(),
          title: document.getElementById('v-field-title').value.trim(),
          description: document.getElementById('v-field-desc').value.trim(),
          voucher_type: document.getElementById('v-field-type').value,
          discount_value: parseFloat(document.getElementById('v-field-disc-val').value) || 0,
          min_order_value: parseFloat(document.getElementById('v-field-min-order').value) || 0,
          max_discount_amount: document.getElementById('v-field-max-disc').value ? parseFloat(document.getElementById('v-field-max-disc').value) : null,
          usage_limit: parseInt(document.getElementById('v-field-usage-limit').value, 10) || 0,
          user_limit: parseInt(document.getElementById('v-field-user-limit').value, 10) || 1,
          min_member_tier: document.getElementById('v-field-tier').value,
          applicable_scope: scopeVal,
          applicable_category_ids: checkedCats,
          applicable_keywords: document.getElementById('v-field-keywords')?.value.trim() || '',
          applicable_label: document.getElementById('v-field-scope-label')?.value.trim() || '',
          is_public: document.getElementById('v-field-public').checked ? 1 : 0,
          is_active: document.getElementById('v-field-active').checked ? 1 : 0,
          send_email: document.getElementById('v-field-send-email')?.checked ? 1 : 0,
          start_date: document.getElementById('v-field-start').value || null,
          end_date: document.getElementById('v-field-end').value || null,
        };

        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'save_admin_voucher', voucher: voucherData })
          });
          const result = await res.json();

          if (result.success) {
            closeVoucherAdminModal();
            showToast(result.message || 'Lưu voucher thành công!');
            loadAdminVouchers();
            try { new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'vouchers' }); } catch (e) {}
          } else {
            alert(result.message || 'Lưu voucher thất bại.');
          }
        } catch (err) {
          alert('Lỗi kết nối máy chủ: ' + err.message);
        } finally {
          submitBtn.disabled = false;
          submitBtn.innerHTML = `${ffIcon('save', 15)}<span>Lưu Voucher</span>`;
        }
      };

      window.toggleVoucherStatus = async function(id) {
        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'toggle_voucher_status', id: id })
          });
          const result = await res.json();
          if (result.success) {
            showToast(result.message);
            loadAdminVouchers();
            try { new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'vouchers' }); } catch (e) {}
          } else {
            alert(result.message || 'Không thể đổi trạng thái.');
          }
        } catch (err) {
          alert('Lỗi kết nối: ' + err.message);
        }
      };

      window.deleteVoucher = async function(id) {
        if (!confirm('Bạn có chắc chắn muốn xóa voucher này? Nếu voucher đã phát sinh đơn hàng, hệ thống sẽ tự động chuyển sang trạng thái KHÓA để bảo toàn lịch sử hóa đơn.')) return;

        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'delete_admin_voucher', id: id })
          });
          const result = await res.json();
          if (result.success) {
            showToast(result.message);
            loadAdminVouchers();
            try { new BroadcastChannel('fastfood_realtime').postMessage({ type: 'content:updated', collection: 'vouchers' }); } catch (e) {}
          } else {
            alert(result.message || 'Không thể xóa voucher.');
          }
        } catch (err) {
          alert('Lỗi kết nối: ' + err.message);
        }
      };

      window.triggerBirthdayCronAdmin = async function() {
        const btn = document.getElementById('btn-trigger-bday-cron');
        if (btn) btn.disabled = true;

        try {
          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'trigger_birthday_cron' })
          });
          const result = await res.json();
          if (result.success) {
            alert(result.message);
            loadAdminVouchers();
          } else {
            alert(result.message || 'Lỗi khi quét sinh nhật.');
          }
        } catch (err) {
          alert('Lỗi kết nối: ' + err.message);
        } finally {
          if (btn) btn.disabled = false;
        }
      };

      // === GIFT VOUCHER & SEND PROMO EMAIL DIALOG CONTROLLER ===
      const pveDialog = document.getElementById('promo-voucher-email-dialog');
      const pveSelectedUserIds = new Set();

      function getCustomerUsersList() {
        return (data.users || []).filter((u) => Number(u.roleId) === 2 || u.role === 'Khách hàng');
      }

      window.renderPveCustomerChecklist = function() {
        const listEl = document.getElementById('pve-customer-list');
        if (!listEl) return;
        const q = (document.getElementById('pve-user-search')?.value || '').trim().toLowerCase();
        const customers = getCustomerUsersList().filter((u) => {
          if (!q) return true;
          return `${u.name || ''} ${u.email || ''} ${u.phone || ''}`.toLowerCase().includes(q);
        });
        if (!customers.length) {
          listEl.innerHTML = '<div style="padding:10px;text-align:center;font-size:0.8rem;color:#64748b;">Không tìm thấy khách hàng phù hợp.</div>';
          return;
        }
        listEl.innerHTML = customers.map((u) => {
          const uid = Number(u.id);
          const checked = pveSelectedUserIds.has(uid) ? 'checked' : '';
          const tier = u.memberTier || 'BRONZE';
          return `
            <label style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:6px 9px;background:#ffffff;border:1px solid #e2e8f0;border-radius:8px;cursor:pointer;font-size:0.81rem;">
              <span style="display:flex;align-items:center;gap:8px;min-width:0;">
                <input type="checkbox" class="pve-user-cb" value="${uid}" ${checked} style="accent-color:#ea580c;" onchange="window.onPveUserToggle(${uid}, this.checked)">
                <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                  <strong style="color:#1e293b;">${escapeHtml(u.name || 'Khách hàng')}</strong>
                  <span style="color:#64748b;"> · ${escapeHtml(u.email || '')}</span>
                </span>
              </span>
              <span style="font-size:0.68rem;font-weight:800;padding:2px 7px;border-radius:999px;background:#fff7ed;color:#c2410c;border:1px solid #fed7aa;">${escapeHtml(tier)}</span>
            </label>
          `;
        }).join('');
      };

      window.onPveUserToggle = function(uid, isChecked) {
        if (isChecked) pveSelectedUserIds.add(Number(uid));
        else pveSelectedUserIds.delete(Number(uid));
      };

      window.toggleAllPveCustomers = function(selectAll) {
        const q = (document.getElementById('pve-user-search')?.value || '').trim().toLowerCase();
        getCustomerUsersList().forEach((u) => {
          if (!q || `${u.name || ''} ${u.email || ''} ${u.phone || ''}`.toLowerCase().includes(q)) {
            if (selectAll) pveSelectedUserIds.add(Number(u.id));
            else pveSelectedUserIds.delete(Number(u.id));
          }
        });
        window.renderPveCustomerChecklist();
      };

      window.syncPveTargetMode = function() {
        const mode = document.getElementById('pve-target-mode')?.value || 'users';
        const usersWrap = document.getElementById('pve-users-picker-wrap');
        const tierWrap = document.getElementById('pve-tier-wrap');
        if (usersWrap) usersWrap.style.display = mode === 'users' ? 'block' : 'none';
        if (tierWrap) tierWrap.style.display = mode === 'tier' ? 'block' : 'none';
      };

      function populatePveVoucherOptions(selectedId, allowEmpty) {
        const sel = document.getElementById('pve-voucher-id');
        if (!sel) return;
        const opts = [];
        if (allowEmpty) {
          opts.push('<option value="0">-- Không đính kèm mã Voucher (Chỉ gửi thông báo ưu đãi) --</option>');
        }
        (adminVouchersList || []).forEach((v) => {
          const isSel = Number(v.id) === Number(selectedId) ? 'selected' : '';
          opts.push(`<option value="${v.id}" ${isSel}>[${escapeHtml(v.code)}] ${escapeHtml(v.title)}</option>`);
        });
        sel.innerHTML = opts.join('');
      }

      window.onPveVoucherChange = function() {
        const mode = document.getElementById('pve-mode')?.value || 'gift';
        if (mode !== 'gift') return;
        const vid = Number(document.getElementById('pve-voucher-id')?.value || 0);
        const v = (adminVouchersList || []).find((it) => Number(it.id) === vid);
        const msgEl = document.getElementById('pve-message');
        if (v && msgEl) {
          msgEl.value = `FASTFOOD thân gửi tặng bạn mã Voucher ưu đãi "${v.title}" (Mã: ${v.code}). Hãy ghé website đặt món ngon và áp dụng ngay trong Ví Voucher nhé!`;
        }
      };

      window.openGiftVoucherModal = async function(voucherId) {
        if (!adminVouchersList || !adminVouchersList.length) {
          await loadAdminVouchers();
        }
        document.getElementById('pve-mode').value = 'gift';
        document.getElementById('pve-dialog-title').textContent = 'Tặng Voucher & Gửi Thông Báo Email';
        document.getElementById('pve-dialog-sub').textContent = 'Trao thẳng Voucher vào Ví của khách hàng đồng thời gửi thông báo qua Email.';
        document.getElementById('pve-title-wrap').style.display = 'none';
        document.getElementById('pve-title').required = false;
        document.getElementById('pve-voucher-label').textContent = 'Mã Voucher gửi tặng *';
        document.getElementById('pve-wallet-cb-wrap').style.display = 'flex';
        document.getElementById('pve-email-cb-wrap').style.display = 'flex';
        document.getElementById('pve-assign-wallet').checked = true;
        document.getElementById('pve-send-bell').checked = true;
        document.getElementById('pve-send-email').checked = true;
        document.getElementById('pve-extra-emails').value = '';
        document.getElementById('pve-target-mode').value = 'users';

        populatePveVoucherOptions(voucherId, false);
        window.onPveVoucherChange();
        window.syncPveTargetMode();
        window.renderPveCustomerChecklist();
        pveDialog?.showModal();
      };

      window.openPromoEmailModal = async function() {
        if (!adminVouchersList || !adminVouchersList.length) {
          await loadAdminVouchers();
        }
        document.getElementById('pve-mode').value = 'promo';
        document.getElementById('pve-dialog-title').textContent = 'Gửi Email Thông Báo Chương Trình Ưu Đãi';
        document.getElementById('pve-dialog-sub').textContent = 'Gửi thư thông báo khuyến mãi, món mới hoặc Flash Sale tới hộp thư Email khách hàng.';
        document.getElementById('pve-title-wrap').style.display = 'block';
        document.getElementById('pve-title').required = true;
        document.getElementById('pve-title').value = 'Ưu đãi đặc biệt hôm nay tại FASTFOOD!';
        document.getElementById('pve-voucher-label').textContent = 'Đính kèm mã Voucher vào Email (tùy chọn)';
        document.getElementById('pve-wallet-cb-wrap').style.display = 'none';
        document.getElementById('pve-email-cb-wrap').style.display = 'none';
        document.getElementById('pve-send-bell').checked = true;
        document.getElementById('pve-extra-emails').value = '';
        document.getElementById('pve-target-mode').value = 'users';
        document.getElementById('pve-message').value = 'FASTFOOD đang triển khai chương trình ưu đãi hấp dẫn với nhiều món ngon giảm giá sâu. Mời bạn ghé website thưởng thức ngay hôm nay!';

        populatePveVoucherOptions(0, true);
        window.syncPveTargetMode();
        window.renderPveCustomerChecklist();
        pveDialog?.showModal();
      };

      window.closePromoVoucherEmailModal = function() {
        pveDialog?.close();
      };

      window.submitPromoVoucherEmailForm = async function(e) {
        e.preventDefault();
        const mode = document.getElementById('pve-mode')?.value || 'gift';
        const targetMode = document.getElementById('pve-target-mode')?.value || 'users';
        const tier = document.getElementById('pve-tier')?.value || 'ALL';
        const extraEmails = document.getElementById('pve-extra-emails')?.value.trim() || '';
        const message = document.getElementById('pve-message')?.value.trim() || '';
        const voucherId = Number(document.getElementById('pve-voucher-id')?.value || 0);
        const userIds = Array.from(pveSelectedUserIds);

        if (targetMode === 'users' && userIds.length === 0 && !extraEmails) {
          showToast('Vui lòng tích chọn ít nhất 1 khách hàng hoặc nhập Email nhận trực tiếp.', true);
          return;
        }
        if (targetMode === 'custom_only' && !extraEmails) {
          showToast('Vui lòng nhập ít nhất 1 địa chỉ Email nhận trực tiếp.', true);
          return;
        }

        const btn = document.getElementById('pve-submit-btn');
        const origHtml = btn ? btn.innerHTML : '';
        if (btn) {
          btn.disabled = true;
          btn.innerHTML = '<span>Đang gửi Email...</span>';
        }

        try {
          const payload = mode === 'gift'
            ? {
                action: 'gift_voucher_and_email',
                voucher_id: voucherId,
                target_mode: targetMode,
                user_ids: userIds,
                tier,
                extra_emails: extraEmails,
                custom_message: message,
                assign_wallet: document.getElementById('pve-assign-wallet')?.checked ? 1 : 0,
                send_bell: document.getElementById('pve-send-bell')?.checked ? 1 : 0,
                send_email: document.getElementById('pve-send-email')?.checked ? 1 : 0
              }
            : {
                action: 'send_promo_email',
                title: document.getElementById('pve-title')?.value.trim() || 'Ưu đãi mới từ FASTFOOD',
                message,
                voucher_id: voucherId,
                target_mode: targetMode,
                user_ids: userIds,
                tier,
                extra_emails: extraEmails,
                send_bell: document.getElementById('pve-send-bell')?.checked ? 1 : 0
              };

          const res = await fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
          });
          const result = await res.json();
          if (!res.ok || !result.success) {
            throw new Error(result.message || 'Không thể gửi thông báo Email.');
          }
          window.closePromoVoucherEmailModal();
          showToast(result.message || 'Đã gửi thông báo ưu đãi thành công!');
          loadAdminVouchers();
        } catch (err) {
          showToast(err.message || 'Lỗi khi gửi Email ưu đãi.', true);
        } finally {
          if (btn) {
            btn.disabled = false;
            btn.innerHTML = origHtml;
          }
        }
      };

      // Voucher Toolbar & Live Preview Event Bindings
      document.getElementById('btn-open-create-voucher')?.addEventListener('click', openCreateVoucherModal);
      document.getElementById('btn-open-promo-email')?.addEventListener('click', window.openPromoEmailModal);
      document.getElementById('btn-trigger-bday-cron')?.addEventListener('click', triggerBirthdayCronAdmin);

      let vcSearchTimeout = null;
      document.getElementById('vc-search-input')?.addEventListener('input', (e) => {
        clearTimeout(vcSearchTimeout);
        const clearBtn = document.getElementById('vc-search-clear');
        if (clearBtn) clearBtn.style.display = e.target.value.trim() ? 'flex' : 'none';
        vcSearchTimeout = setTimeout(loadAdminVouchers, 300);
      });
      document.getElementById('vc-search-clear')?.addEventListener('click', () => {
        const sInput = document.getElementById('vc-search-input');
        if (sInput) sInput.value = '';
        document.getElementById('vc-search-clear')?.style.setProperty('display', 'none');
        loadAdminVouchers();
      });
      document.querySelectorAll('#vc-quick-tabs .vc-quick-tab').forEach(tabBtn => {
        tabBtn.addEventListener('click', () => {
          const tSelect = document.getElementById('vc-filter-type');
          const scSelect = document.getElementById('vc-filter-scope');
          if (tSelect) tSelect.value = tabBtn.getAttribute('data-quick-type') || '';
          if (scSelect) scSelect.value = tabBtn.getAttribute('data-quick-scope') || '';
          loadAdminVouchers();
        });
      });

      document.getElementById('vc-filter-type')?.addEventListener('change', loadAdminVouchers);
      document.getElementById('vc-filter-scope')?.addEventListener('change', loadAdminVouchers);
      document.getElementById('vc-filter-tier')?.addEventListener('change', loadAdminVouchers);
      document.getElementById('vc-filter-status')?.addEventListener('change', loadAdminVouchers);

      document.getElementById('vc-btn-reset-filters')?.addEventListener('click', () => {
        const sInput = document.getElementById('vc-search-input');
        const tSelect = document.getElementById('vc-filter-type');
        const scSelect = document.getElementById('vc-filter-scope');
        const tierSelect = document.getElementById('vc-filter-tier');
        const stSelect = document.getElementById('vc-filter-status');
        if (sInput) sInput.value = '';
        if (tSelect) tSelect.value = '';
        if (scSelect) scSelect.value = '';
        if (tierSelect) tierSelect.value = '';
        if (stSelect) stSelect.value = '';
        document.getElementById('vc-search-clear')?.style.setProperty('display', 'none');
        document.getElementById('vc-btn-reset-filters')?.style.setProperty('display', 'none');
        [scSelect, tierSelect, stSelect].forEach(el => el?.classList.remove('is-active-filter'));
        loadAdminVouchers();
      });

      ['v-field-code', 'v-field-title', 'v-field-disc-val', 'v-field-min-order', 'v-field-max-disc', 'v-field-tier', 'v-field-scope', 'v-field-keywords', 'v-field-scope-label'].forEach(fId => {
        const el = document.getElementById(fId);
        el?.addEventListener('input', updateLiveVoucherPreview);
        el?.addEventListener('change', updateLiveVoucherPreview);
      });
      document.querySelectorAll('.v-scope-cat-cb').forEach(cb => {
        cb.addEventListener('change', updateLiveVoucherPreview);
      });

      document.getElementById('today-label').textContent = new Intl.DateTimeFormat('vi-VN', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' }).format(new Date());
      renderAll();
      loadShipperEarningsSettings();
      loadOrderReviews({ silent: true });
      loadAdminNotifications();
      dashboardReady = true;
      pendingOrderEvents.forEach((event) => {
        if (event.type === 'new') handleNewOrder(event.order);
        else handleOrderUpdate(event.update);
      });
      pendingPaymentEvents.forEach(handlePaymentUpdate);
    })();
  </script>