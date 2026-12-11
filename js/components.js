/**
 * FASTFOOD REUSABLE UI COMPONENTS CONTROLLER
 * Render Header, Footer, Toast, Modal và Tiện ích dùng chung cho toàn bộ các trang
 */

const UIComponents = {
  // Format tiền tệ VNĐ (ví dụ: 69.000 đ - dùng non-breaking space để không bị rớt dòng chữ đ)
  formatVND(amount) {
    if (isNaN(amount) || amount === null) return '0\u00A0đ';
    return new Intl.NumberFormat('vi-VN').format(amount) + '\u00A0đ';
  },

  formatDateTime(value) {
    const date = new Date(value);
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
  },

  createOrderCode() {
    const randomBytes = new Uint32Array(1);
    window.crypto.getRandomValues(randomBytes);
    return `FF${String(randomBytes[0] % 10000).padStart(4, '0')}`;
  },

  escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (char) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    })[char]);
  },

  renderImageCredit(product) {
    const credit = product?.imageCredit;
    if (!credit?.author || !credit?.license || !credit?.source || !credit?.licenseUrl) return '';
    return `<span class="product-image-credit">Ảnh: <a href="${this.escapeHtml(credit.source)}" target="_blank" rel="noopener noreferrer">${this.escapeHtml(credit.author)}</a> · <a href="${this.escapeHtml(credit.licenseUrl)}" target="_blank" rel="noopener noreferrer">${this.escapeHtml(credit.license)}</a></span>`;
  },

  validateCustomerDetails({ fullName, phone, address } = {}) {
    const name = String(fullName || '').trim().replace(/\s+/g, ' ');
    const normalizedPhone = String(phone || '').trim().replace(/[\s().-]/g, '').replace(/^\+?84/, '0');
    const normalizedAddress = String(address || '').trim().replace(/\s+/g, ' ');
    const nameIsValid = name.length >= 5
      && /^[\p{L}]+(?:[ '-][\p{L}]+)+$/u.test(name)
      && name.length <= 150;
    const phoneIsValid = /^0[35789]\d{8}$/.test(normalizedPhone);
    const addressWords = normalizedAddress.match(/[\p{L}]{2,}/gu) || [];
    const addressIsValid = normalizedAddress.length >= 12
      && normalizedAddress.length <= 255
      && /^[\p{L}\p{N}\s,.'/#-]+$/u.test(normalizedAddress)
      && addressWords.length >= (/\d/.test(normalizedAddress) ? 2 : 3);

    return {
      valid: nameIsValid && phoneIsValid && addressIsValid,
      fullName: name,
      phone: normalizedPhone,
      address: normalizedAddress,
      errors: {
        fullName: nameIsValid ? '' : 'Vui lòng nhập họ tên thật (ít nhất 5 ký tự), gồm họ và tên bằng chữ.',
        phone: phoneIsValid ? '' : 'Số điện thoại phải là số di động Việt Nam hợp lệ gồm 10 chữ số.',
        address: addressIsValid ? '' : 'Vui lòng nhập địa chỉ chi tiết (số nhà/đường và khu vực).',
      },
    };
  },

  // Hiển thị Toast thông báo ngay dưới Navbar ở góc trên bên phải
  showToast(message, type = 'info', duration = 4500) {
    if (!message) return;
    const siteHeader = document.getElementById('site-header') || document.querySelector('.site-header');
    const toastTop = siteHeader ? 'calc(var(--header-height, 80px) + 12px)' : '24px';

    let container = document.getElementById('toast-container');
    if (!container) {
      container = document.createElement('div');
      container.id = 'toast-container';
      container.setAttribute('aria-live', 'polite');
      container.setAttribute('aria-atomic', 'false');
      // Đặt cố định ngay phía dưới Navbar để không che khuất thanh điều hướng
      container.style.position = 'fixed';
      container.style.top = toastTop;
      container.style.right = '24px';
      container.style.zIndex = '999999';
      container.style.display = 'flex';
      container.style.flexDirection = 'column';
      container.style.gap = '0.75rem';
      container.style.pointerEvents = 'none';
      container.style.maxWidth = '440px';
      container.style.width = 'calc(100vw - 48px)';
      document.body.appendChild(container);
    } else {
      container.style.top = toastTop;
    }

    // Tránh spam dồn dập các thông báo có nội dung giống hệt nhau
    const existing = [...container.querySelectorAll('.toast-message')]
      .find(el => el.textContent.trim() === String(message).trim());
    if (existing) {
      const parentToast = existing.closest('.toast');
      if (parentToast) {
        parentToast.style.animation = 'none';
        void parentToast.offsetHeight;
        parentToast.style.animation = 'toastIn 0.3s cubic-bezier(0.16, 1, 0.3, 1)';
        return;
      }
    }

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');

    const svgIcon = (name, size = 16) => (typeof window.ffIcon === 'function' ? window.ffIcon(name, size) : '');
    const iconEl = document.createElement('span');
    iconEl.className = 'toast-icon';
    iconEl.setAttribute('aria-hidden', 'true');
    const iconNameMap = {
      success: 'check',
      error: 'x-circle',
      warning: 'alert',
      info: 'sparkles',
    };
    const svgStr = svgIcon(iconNameMap[type] || 'bell', 18);
    if (svgStr) {
      iconEl.innerHTML = svgStr;
    } else {
      iconEl.textContent = ({ success: '✓', error: '✕', warning: '!', info: '•' }[type] || '•');
    }

    const text = document.createElement('span');
    text.className = 'toast-message';
    text.textContent = message;

    const closeButton = document.createElement('button');
    closeButton.className = 'toast-close';
    closeButton.type = 'button';
    closeButton.setAttribute('aria-label', 'Đóng thông báo');
    closeButton.textContent = '✕';
    closeButton.addEventListener('click', () => toast.remove());

    const content = document.createElement('div');
    content.className = 'toast-content';
    content.append(iconEl, text);
    toast.append(content, closeButton);

    container.appendChild(toast);

    setTimeout(() => {
      if (!toast.isConnected) return;
      toast.style.opacity = '0';
      toast.style.transform = 'translateY(-10px)';
      toast.style.transition = 'all 0.3s ease';
      setTimeout(() => toast.remove(), 300);
    }, duration);
  },

  // Render Header chung cho các trang
  renderHeader(activePage = 'home') {
    const headerContainer = document.getElementById('site-header');
    if (!headerContainer) return;

    const cart = window.StorageManager ? window.StorageManager.getCart() : [];
    const totalItems = cart.reduce((sum, item) => sum + item.qty, 0);
    const user = window.StorageManager ? window.StorageManager.getUser() : null;
    const isManager = Boolean((user && user.isLoggedIn && ['admin', 'staff'].includes(user.role)) || activePage === 'admin' || window.location.pathname.includes('/admin/'));

    headerContainer.className = 'site-header';
    headerContainer.innerHTML = `
      <div class="container navbar">
        <!-- Brand Logo -->
        <a href="./home.html" class="brand-logo">
          <img src="../assets/images/logo.svg" alt="FASTFOOD Buôn Ma Thuột" class="brand-logo-img">
        </a>

        <!-- Header Search Bar -->
        <div class="header-search-wrap">
          <svg class="header-search-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#888888" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="8"></circle>
            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
          </svg>
          <input type="text" id="header-search-input" class="header-search-input" placeholder="Tìm món ăn, trà sữa, pizza...">
        </div>

        <!-- Navigation Menu Links -->
        <nav class="nav-menu">
          <a href="./home.html" class="nav-link ${activePage === 'home' ? 'active' : ''}">Trang Chủ</a>
          <a href="./foods.html" class="nav-link ${activePage === 'foods' ? 'active' : ''}">Món Ăn</a>
          <a href="./order-history.html" class="nav-link ${activePage === 'orders' ? 'active' : ''}">Đơn Hàng</a>
        </nav>

        <!-- Right Actions Controls -->
        <div class="header-actions">
          <!-- Cart Link (Ẩn đối với Quản trị viên & Thành viên ban quản trị) -->
          ${!isManager ? `
          <a href="./cart.html" class="cart-btn-link" title="Xem giỏ hàng" aria-label="Xem giỏ hàng">
            <svg class="header-action-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="9" cy="21" r="1"/>
              <circle cx="20" cy="21" r="1"/>
              <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
            </svg>
            <span id="nav-cart-badge" class="cart-counter" style="${totalItems > 0 ? '' : 'display:none;'}">${totalItems}</span>
          </a>
          ` : ''}

          <!-- Favorite / Yêu thích Link -->
          ${!isManager ? `
          <a href="./favorites.html" class="favorite-nav-btn" title="Yêu thích của bạn" aria-label="Yêu thích của bạn">
            <svg class="header-action-svg nav-heart-svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
            </svg>
            <span id="nav-favorite-badge" class="cart-counter" style="display:none;">0</span>
          </a>
          ` : ''}

          <!-- User Session / Login -->
          ${user && user.isLoggedIn ? `
            <a href="./profile.html" class="user-menu-pill" title="Hồ sơ tài khoản">
              <img src="https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?w=100&auto=format&fit=crop&q=80" alt="Avatar" class="user-avatar-mini" style="object-fit:cover;">
              <span>${user.fullName ? user.fullName.split(' ').slice(-1)[0] : 'Tài Khoản'}</span>
            </a>
            ${['admin', 'staff'].includes(user.role) ? `<a href="./admin/dashboard.html" class="btn btn-primary btn-sm">${user.role === 'admin' ? 'Quản trị' : 'Quản lý'}</a>` : ''}
          ` : `
            <a href="./login.html" class="btn btn-outline btn-sm">Đăng Nhập</a>
            <a href="./register.html" class="btn btn-primary btn-sm">Đăng Ký</a>
          `}

          <!-- Mobile Hamburger -->
          <button class="mobile-nav-toggle" id="mobile-menu-btn" aria-expanded="false" onclick="UIComponents.toggleMobileMenu()"><span class="hamburger-box" aria-hidden="true"><span class="hamburger-line"></span><span class="hamburger-line"></span><span class="hamburger-line"></span></span></button>
        </div>
      </div>
    `;
    this.initRealtime(user);

    // Search input enter event
    const searchInput = document.getElementById('header-search-input');
    if (searchInput) {
      searchInput.addEventListener('keypress', (e) => {
        if (e.key === 'Enter') {
          const val = searchInput.value.trim();
          if (val) {
            window.location.href = `./foods.html?search=${encodeURIComponent(val)}`;
          }
        }
      });
    }

    // Subscribe to cart updates
    window.addEventListener('cartUpdated', (e) => {
      const badge = document.getElementById('nav-cart-badge');
      if (badge) {
        const count = e.detail.reduce((sum, item) => sum + item.qty, 0);
        badge.innerText = count;
        badge.style.display = count > 0 ? 'flex' : 'none';
      }
    });

    // Update favorite nav badge
    this.updateFavoriteBadge = function () {
      if (typeof window.saveFavoritesToStorage === 'function') {
        window.saveFavoritesToStorage();
      }

      const likedProducts = (window.FASTFOOD_DATA && window.FASTFOOD_DATA.products) || [];
      const likedRestaurants = (window.FASTFOOD_DATA && window.FASTFOOD_DATA.restaurants) || [];
      const totalLiked = likedProducts.filter(p => p.isLiked).length + likedRestaurants.filter(r => r.isLiked).length;

      const badge = document.getElementById('nav-favorite-badge');
      if (badge) {
        badge.textContent = totalLiked;
        badge.style.display = totalLiked > 0 ? 'flex' : 'none';
      }

      const favBtn = document.querySelector('.favorite-nav-btn');
      if (favBtn) {
        favBtn.classList.toggle('is-liked', totalLiked > 0);
      }
    };

    // Khởi tạo badge số lượng yêu thích ngay khi nạp header
    this.updateFavoriteBadge();

    // Lắng nghe thay đổi storage từ các tab khác để đồng bộ real-time
    window.addEventListener('storage', (e) => {
      if (e.key === 'fastfood-favorites-v1') {
        if (typeof window.loadFavoritesFromStorage === 'function') {
          window.loadFavoritesFromStorage();
        }
        this.updateFavoriteBadge();
      }
    });
  },

  initRealtime(user) {
    if (window.initFastfoodRealtime) {
      window.initFastfoodRealtime(user);
      return;
    }

    if (window.fastfoodRealtimeScriptLoading) return;
    window.fastfoodRealtimeScriptLoading = true;
    const script = document.createElement('script');
    script.src = '/js/realtime.js';
    script.onload = () => window.initFastfoodRealtime?.(user);
    script.onerror = () => {
      window.fastfoodRealtimeScriptLoading = false;
      console.error('Không thể tải mô-đun realtime.');
    };
    document.body.appendChild(script);
  },

  isAuthenticatedCustomer() {
    if (typeof window.FASTFOOD_USER !== 'undefined') {
      return Boolean(window.FASTFOOD_USER && window.FASTFOOD_USER.id);
    }
    const user = window.StorageManager?.getUser?.();
    return Boolean(user?.isLoggedIn && user?.id);
  },

  requireCustomerAuth(reason = 'Vui lòng đăng nhập hoặc đăng ký tài khoản để mua hàng.', customRedirect = null) {
    if (this.isAuthenticatedCustomer()) return true;

    const targetRedirect = customRedirect || `${window.location.pathname}${window.location.search}`;
    const loginUrl = (typeof window.getApiUrl === 'function')
      ? window.getApiUrl(`login.php?redirect=${encodeURIComponent(targetRedirect)}`)
      : ((window.BASE_URL || '').replace(/\/+$/, '') + `/login.php?redirect=${encodeURIComponent(targetRedirect)}`);

    if (typeof this.showToast === 'function') {
      this.showToast(reason, 'warning');
    }

    if (!this._authRedirectPending) {
      this._authRedirectPending = true;
      setTimeout(() => {
        this._authRedirectPending = false;
        window.location.assign(loginUrl);
      }, 280);
    }
    return false;
  },

  requireLogin() {
    return this.requireCustomerAuth();
  },

  // Toggle mobile navigation
  toggleMobileMenu(forceState) {
    const nav = document.querySelector('.nav-menu');
    const btn = document.getElementById('mobile-menu-btn');
    if (!nav) return;

    const shouldOpen = typeof forceState === 'boolean'
      ? forceState
      : !nav.classList.contains('is-mobile-open');

    nav.classList.toggle('is-mobile-open', shouldOpen);
    if (btn) {
      btn.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
      btn.classList.toggle('is-open', shouldOpen);
      if (!btn.querySelector('.hamburger-box')) {
        btn.textContent = shouldOpen ? '✕' : '☰';
      }
    }

    if (!this._mobileMenuListenersBound) {
      this._mobileMenuListenersBound = true;
      document.addEventListener('click', (e) => {
        const curNav = document.querySelector('.nav-menu.is-mobile-open');
        if (!curNav) return;
        const header = document.getElementById('site-header');
        if (header && !header.contains(e.target)) {
          UIComponents.toggleMobileMenu(false);
        }
      });
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          const curNav = document.querySelector('.nav-menu.is-mobile-open');
          if (curNav) UIComponents.toggleMobileMenu(false);
        }
      });
      nav.querySelectorAll('a.nav-link').forEach((link) => {
        link.addEventListener('click', () => UIComponents.toggleMobileMenu(false));
      });
    }
  },

  // Render Footer chung cho các trang
  renderFooter() {
    const footerContainer = document.getElementById('site-footer');
    if (!footerContainer) return;

    footerContainer.className = 'site-footer';
    footerContainer.innerHTML = `
      <div class="container">
        <div class="footer-grid">
          <!-- Cột 1: Brand -->
          <div>
            <a href="./home.html" class="footer-brand-logo" aria-label="FASTFOOD Buôn Ma Thuột - Trang chủ">
              <img src="../assets/images/logo-footer.svg" alt="FASTFOOD Buôn Ma Thuột" width="360" height="64">
            </a>
            <p class="footer-brand-desc">
              FASTFOOD Buôn Ma Thuột - Đặt món ngon địa phương, giao tận nơi trong thành phố.
            </p>
            <div class="footer-quick-links" aria-label="Liên hệ nhanh">
              <a href="tel:19008888" aria-label="Gọi hotline 1900 8888" title="Gọi hotline">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.6 3.5 9 3l2 4.7-2 1.7a15 15 0 0 0 5.6 5.6l1.7-2 4.7 2-.5 2.4a3 3 0 0 1-3.3 2.4A17.5 17.5 0 0 1 4.2 6.8a3 3 0 0 1 2.4-3.3Z"/></svg>
              </a>
              <a href="mailto:hotro@fastfood.vn" aria-label="Gửi email hỗ trợ" title="Gửi email">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg>
              </a>
              <a href="https://www.google.com/maps/search/?api=1&query=Buon+Ma+Thuot%2C+Dak+Lak" target="_blank" rel="noopener noreferrer" aria-label="Xem Buôn Ma Thuột trên bản đồ" title="Xem bản đồ">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
              </a>
              <a href="#support-contact" aria-label="Thông tin hỗ trợ" title="Thông tin hỗ trợ">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 13v-2a8 8 0 0 1 16 0v2"/><path d="M4 12h3v7H6a2 2 0 0 1-2-2zm16 0h-3v7h1a2 2 0 0 0 2-2zM9 21h4"/></svg>
              </a>
            </div>
          </div>

          <!-- Cột 2: Khám phá -->
          <div>
            <h4 class="footer-col-title">Khám Phá</h4>
            <div class="footer-links">
              <a href="./home.html" class="footer-link">Trang chủ FASTFOOD</a>
              <a href="./foods.html" class="footer-link">Thực đơn hôm nay</a>
              <a href="./home.html#best-sellers" class="footer-link">Món ăn bán chạy</a>
              <a href="./home.html#flash-deals" class="footer-link">Flash Deals giảm giá</a>
              <a href="./cart.html" class="footer-link">Giỏ hàng của bạn</a>
            </div>
          </div>

          <!-- Cột 3: Về chúng tôi -->
          <div>
            <h4 class="footer-col-title">Chính Sách & Hỗ Trợ</h4>
            <div class="footer-links">
              <a href="./policies.html#terms" class="footer-link">Điều khoản dịch vụ</a>
              <a href="./policies.html#privacy" class="footer-link">Chính sách bảo mật</a>
              <a href="./policies.html#food-safety" class="footer-link">Quy chuẩn vệ sinh an toàn</a>
              <a href="./order-tracking.html" class="footer-link">Theo dõi đơn hàng</a>
              <a href="./restaurant/dashboard.html" class="footer-link">Đăng ký làm đối tác quán</a>
            </div>
          </div>

          <!-- Cột 4: Liên hệ -->
          <div>
            <h4 class="footer-col-title">Tổng Đài Hỗ Trợ</h4>
            <div class="footer-contact-item">
              <span>${typeof window.ffIcon === 'function' ? window.ffIcon('phone', 15) : '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>'}</span>
              <strong>Hotline: 1900 8888 (24/7)</strong>
            </div>
            <div class="footer-contact-item">
              <span>${typeof window.ffIcon === 'function' ? window.ffIcon('mail', 15) : '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><polyline points="3 7 12 13 21 7"/></svg>'}</span>
              <span>hotro@fastfood.vn</span>
            </div>
            <div class="footer-contact-item">
              <span>${typeof window.ffIcon === 'function' ? window.ffIcon('pin', 15) : '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>'}</span>
              <span>Buôn Ma Thuột, Đắk Lắk</span>
            </div>
            <div style="background:#24262A; padding:0.75rem 1rem; border-radius:var(--radius-md); margin-top:1rem;">
              <small style="color:#FFA24A; font-weight:700; display:block;">GIAO ĐỒ ĂN NHANH</small>
              <span style="font-size:0.8rem; color:#A0A5AA;">Cam kết giao trễ quá 30 phút tặng voucher 50K</span>
            </div>
          </div>
        </div>

        <div class="footer-bottom" id="support-contact">
          <div>&copy; 2026 FASTFOOD Việt Nam. Tất cả quyền được bảo lưu. Thiết kế chuẩn Modern Food Delivery.</div>
          <div class="footer-bottom-links">
            <a href="./policies.html#privacy">Chính Sách Riêng Tư</a>
            <a href="./policies.html#terms">Quy Chế Hoạt Động</a>
            <a href="./policies.html#complaints">Giải Quyết Khiếu Nại</a>
          </div>
        </div>
      </div>
    `;
  },

  // Modal xem nhanh & tùy biến món ăn (Quick View & Toppings)
  async openFoodModal(productId) {
    if (!this.requireCustomerAuth('Vui lòng đăng nhập hoặc đăng ký tài khoản để mua hàng.')) {
      return;
    }
    let overlay = document.getElementById('food-modal-overlay');
    if (!overlay) {
      overlay = document.createElement('div');
      overlay.id = 'food-modal-overlay';
      overlay.className = 'modal-overlay';
      overlay.addEventListener('click', (e) => {
        if (e.target === overlay) UIComponents.closeFoodModal();
      });
      document.body.appendChild(overlay);
    }

    // Hiển thị khung chờ tải
    overlay.innerHTML = `
      <div class="modal-card" style="padding: 3rem; text-align: center;">
        <div style="width:52px; height:52px; border-radius:50%; background:var(--primary-light); color:var(--primary-color); display:inline-flex; align-items:center; justify-content:center; margin-bottom:0.75rem;">${typeof window.ffIcon === 'function' ? window.ffIcon('clock', 24) : '...'}</div>
        <p style="font-weight: 700; color: var(--text-main);">Đang tải món ăn &amp; tùy chọn...</p>
      </div>
    `;
    overlay.classList.add('active');

    try {
      const apiUrl = (typeof window.getApiUrl === 'function')
        ? window.getApiUrl('api/food-detail.php')
        : ((window.BASE_URL || '').replace(/\/+$/, '') + '/api/food-detail.php');
      const res = await fetch(`${apiUrl}?id=${encodeURIComponent(productId)}`);
      const result = await res.json();
      if (!result.success || !result.data) {
        throw new Error(result.message || 'Không thể tải thông tin món.');
      }

      const product = result.data;
      this._currentModalProduct = product;
      const toppings = Array.isArray(product.toppings) ? product.toppings : [];
      const hasDiscount = Number(product.oldPrice) > 0 && Number(product.oldPrice) > Number(product.price);
      const discountPct = hasDiscount
        ? Math.round(((Number(product.oldPrice) - Number(product.price)) / Number(product.oldPrice)) * 100)
        : 0;

      overlay.innerHTML = `
        <div class="modal-card modal-card-split">
          <button class="modal-close-btn" type="button" title="Đóng cửa sổ" aria-label="Đóng" onclick="UIComponents.closeFoodModal()">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          </button>

          <!-- Cột ảnh nổi bật bên trái -->
          <div class="modal-hero-wrap">
            <img src="${product.image}" alt="${this.escapeHtml(product.name)}" class="modal-hero-img" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=600&auto=format&fit=crop&q=80';">
            <div class="modal-hero-overlay"></div>
            <div class="modal-hero-tags">
              ${discountPct > 0 ? `<span class="modal-hero-discount">-${discountPct}%</span>` : ''}
              ${product.prepTime ? `<span class="modal-hero-time">${typeof window.ffIcon === 'function' ? window.ffIcon('clock', 12) : ''} <span>${this.escapeHtml(product.prepTime)}</span></span>` : ''}
            </div>
          </div>

          <!-- Cột thông tin & tùy chọn bên phải -->
          <div class="modal-right-col">
            <div class="modal-body-scroll">
              <div class="modal-restaurant-badge">
                ${typeof window.ffIcon === 'function' ? window.ffIcon('store', 14) : ''}
                <span>${this.escapeHtml(product.restaurantName || 'FASTFOOD')}</span>
              </div>

              <h3 class="modal-food-title">${this.escapeHtml(product.name)}</h3>
              <p class="modal-food-desc">${this.escapeHtml(product.description || 'Món ăn chuẩn vị thơm ngon, chế biến nóng hổi ngay khi nhận đơn.')}</p>

              <div class="modal-price-row">
                <span class="modal-current-price" id="modal-base-price-display">${UIComponents.formatVND(product.price)}</span>
                ${hasDiscount ? `<span class="modal-old-price">${UIComponents.formatVND(product.oldPrice)}</span>` : ''}
                ${hasDiscount ? `<span class="modal-price-off-pill">Tiết kiệm ${UIComponents.formatVND(product.oldPrice - product.price)}</span>` : ''}
              </div>

              ${toppings.length ? `
                <div class="modal-toppings-card">
                  <div class="modal-toppings-title">
                    <span style="display:inline-flex; align-items:center; gap:6px;">${typeof window.ffIcon === 'function' ? window.ffIcon('sparkles', 15) : ''} Tùy chọn thêm (Toppings)</span>
                    <small>${toppings.length} tùy chọn</small>
                  </div>
                  <div class="modal-toppings-list">
                    ${toppings.map((t, idx) => `
                      <label class="modal-topping-item" id="topping-item-${idx}">
                        <span class="modal-topping-left">
                          <input type="checkbox" class="modal-topping-cb" data-name="${this.escapeHtml(t.name)}" data-price="${t.price}" onchange="UIComponents.onToppingToggle(this, 'topping-item-${idx}', '${product.id}')">
                          <span class="modal-topping-name">${this.escapeHtml(t.name)}</span>
                        </span>
                        <span class="modal-topping-price">+${UIComponents.formatVND(t.price)}</span>
                      </label>
                    `).join('')}
                  </div>
                </div>
              ` : ''}
            </div>

            <div class="modal-footer-toolbar">
              <div class="modal-quantity-control quantity-control">
                <button class="modal-qty-btn qty-btn" type="button" title="Giảm số lượng" onclick="UIComponents.adjustModalQty(-1, '${product.id}')">−</button>
                <input type="text" id="modal-qty-input" class="modal-qty-input qty-input" value="1" inputmode="numeric" pattern="[0-9]*" maxlength="3" autocomplete="off" oninput="this.value = this.value.replace(/[^0-9]/g, ''); if(window.UIComponents){window.UIComponents.updateModalCalculatedTotal('${product.id}')}" onblur="var _q = parseInt(this.value, 10); if(!_q || _q < 1){_q = 1;} this.value = _q; if(window.UIComponents){window.UIComponents.updateModalCalculatedTotal('${product.id}')}" onkeydown="if(event.key==='Enter'){event.preventDefault();this.blur();}">
                <button class="modal-qty-btn qty-btn" type="button" title="Tăng số lượng" onclick="UIComponents.adjustModalQty(1, '${product.id}')">+</button>
              </div>

              <button class="modal-add-btn" type="button" id="modal-submit-add-btn" onclick="UIComponents.confirmAddToCart('${product.id}')">
                <span>Thêm Vào Giỏ Hàng</span>
                <span id="modal-btn-total-price" class="modal-btn-price-badge">${UIComponents.formatVND(product.price)}</span>
              </button>
            </div>
          </div>
        </div>
      `;
    } catch (err) {
      overlay.innerHTML = `
        <div class="modal-card" style="padding: 2.5rem; text-align: center;">
          <div style="width:52px; height:52px; border-radius:50%; background:#fef2f2; color:#dc2626; display:inline-flex; align-items:center; justify-content:center; margin-bottom:0.75rem;">${typeof window.ffIcon === 'function' ? window.ffIcon('alert', 24) : '!'}</div>
          <h3 style="margin-bottom: 0.5rem; color: #ef4444;">Không thể mở tùy chọn món</h3>
          <p style="color: var(--text-muted); margin-bottom: 1.5rem;">${this.escapeHtml(err.message)}</p>
          <button class="btn btn-primary" onclick="UIComponents.closeFoodModal()">Đóng</button>
        </div>
      `;
    }
  },

  onToppingToggle(checkbox, itemId, productId) {
    const itemEl = document.getElementById(itemId);
    if (itemEl) {
      itemEl.classList.toggle('checked', checkbox.checked);
    }
    this.updateModalCalculatedTotal(productId);
  },

  adjustModalQty(delta, productId) {
    const input = document.getElementById('modal-qty-input');
    if (!input) return;
    let qty = parseInt(input.value) || 1;
    qty = Math.max(1, qty + delta);
    input.value = qty;
    this.updateModalCalculatedTotal(productId);
  },

  updateModalCalculatedTotal(productId) {
    const product = this._currentModalProduct;
    if (!product) return;

    const input = document.getElementById('modal-qty-input');
    const qty = input ? parseInt(input.value) || 1 : 1;

    let toppingsTotal = 0;
    document.querySelectorAll('.modal-topping-cb:checked').forEach(cb => {
      toppingsTotal += (parseInt(cb.dataset.price) || 0);
    });

    const total = (product.price + toppingsTotal) * qty;
    const btnPriceEl = document.getElementById('modal-btn-total-price');
    if (btnPriceEl) {
      btnPriceEl.innerText = UIComponents.formatVND(total);
    }
  },

  async confirmAddToCart(productId) {
    if (!this.requireCustomerAuth('Vui lòng đăng nhập hoặc đăng ký tài khoản để mua hàng.')) {
      this.closeFoodModal();
      return;
    }
    const product = this._currentModalProduct;
    if (!product) return;

    const qtyInput = document.getElementById('modal-qty-input');
    const qty = qtyInput ? parseInt(qtyInput.value) || 1 : 1;

    // Lấy toppings đã chọn
    const selectedToppings = [];
    document.querySelectorAll('.modal-topping-cb:checked').forEach(cb => {
      selectedToppings.push({
        name: cb.dataset.name,
        price: parseInt(cb.dataset.price) || 0,
      });
    });

    const submitBtn = document.getElementById('modal-submit-add-btn');
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.innerHTML = '<span>Đang thêm vào giỏ...</span>';
    }

    try {
      const cartApiUrl = (typeof window.getApiUrl === 'function')
        ? window.getApiUrl('api/cart.php')
        : ((window.BASE_URL || '').replace(/\/+$/, '') + '/api/cart.php');
      const res = await fetch(cartApiUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'add',
          productId: product.id,
          qty,
          toppings: selectedToppings
        })
      });
      const result = await res.json();
      if (res.status === 401) {
        this.closeFoodModal();
        this.requireCustomerAuth(result.message || 'Vui lòng đăng nhập hoặc đăng ký tài khoản để mua hàng.');
        return;
      }
      if (result.success) {
        const toppingText = selectedToppings.length ? ` (kèm ${selectedToppings.length} topping)` : '';
        this.showToast(`Đã thêm ${qty} phần "${product.name}"${toppingText} vào giỏ hàng!`, 'success');
        
        const badge = document.getElementById('nav-cart-badge');
        if (badge && result.data?.totalCount !== undefined) {
          badge.textContent = result.data.totalCount;
          badge.style.display = result.data.totalCount > 0 ? 'flex' : 'none';
        }
      } else {
        this.showToast(result.message || 'Không thể thêm món vào giỏ.', 'error');
      }
    } catch (err) {
      console.error(err);
      this.showToast('Lỗi kết nối khi thêm món vào giỏ hàng.', 'error');
    }

    this.closeFoodModal();
  },

  closeFoodModal() {
    const overlay = document.getElementById('food-modal-overlay');
    if (overlay) overlay.classList.remove('active');
  },

  initMobileBottomCartSync() {
    const navBadge = document.getElementById('nav-cart-badge');
    const mobBadge = document.getElementById('mobile-bottom-cart-badge');
    const pillBadge = document.getElementById('user-pill-cart-badge');
    if (!navBadge || (!mobBadge && !pillBadge) || this._mobCartObserved) return;
    this._mobCartObserved = true;
    const sync = () => {
      const txt = (navBadge.textContent || '0').trim();
      const num = parseInt(txt, 10) || 0;
      [mobBadge, pillBadge].forEach((badge) => {
        if (!badge) return;
        badge.textContent = String(num);
        badge.style.display = num > 0 ? 'flex' : 'none';
      });
    };
    sync();
    if (typeof MutationObserver !== 'undefined') {
      new MutationObserver(sync).observe(navBadge, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['style'] });
    }
  },

  initDishSearchAutocomplete() {
    const inputs = Array.from(document.querySelectorAll('#header-search-input, #food-search-input, .mobile-nav-search input[name="search"]'));
    if (inputs.length === 0) return;

    const apiBase = (typeof window.getApiUrl === 'function')
      ? window.getApiUrl('api/products.php')
      : ((window.BASE_URL || '').replace(/\/+$/, '') + '/api/products.php');

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (ch) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[ch]));

    const highlightName = (name, q) => {
      const safeName = esc(name);
      if (!q) return safeName;
      const safeQ = q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      try {
        return safeName.replace(new RegExp(`(${safeQ})`, 'ig'), '<mark>$1</mark>');
      } catch (_) {
        return safeName;
      }
    };

    inputs.forEach((input) => {
      if (input.dataset.ffSuggestBound) return;
      input.dataset.ffSuggestBound = '1';

      const form = input.closest('form');
      const host = input.closest('.ff-search-suggest-host') || form || input.parentElement;
      if (!host) return;
      host.classList.add('ff-search-suggest-host');

      const menu = document.createElement('div');
      menu.className = 'ff-search-suggest-menu';
      menu.setAttribute('role', 'listbox');
      host.appendChild(menu);

      let activeIdx = -1;
      let timer = null;
      let ctrl = null;
      let lastQueryKey = null;

      const closeMenu = () => {
        menu.classList.remove('is-open');
        activeIdx = -1;
      };

      const renderMenu = (items, query) => {
        activeIdx = -1;
        const headText = query
          ? `Gợi ý tên món khớp "${esc(query)}"`
          : 'Món ăn nổi bật trong cửa hàng';

        let bodyHtml = '';
        if (!items || items.length === 0) {
          bodyHtml = `<div class="ff-suggest-empty">Không tìm thấy món nào khớp "${esc(query)}"</div>`;
        } else {
          bodyHtml = `<div class="ff-suggest-list">` + items.map((it) => `
            <a href="${esc(it.url)}" class="ff-suggest-item" role="option" data-name="${esc(it.name)}">
              <img src="${esc(it.image)}" alt="${esc(it.name)}" class="ff-suggest-thumb" loading="lazy" onerror="this.onerror=null;this.src='https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=120&auto=format&fit=crop&q=70';">
              <div class="ff-suggest-body">
                <div class="ff-suggest-name">${highlightName(it.name, query)}</div>
                <div class="ff-suggest-meta"><span>${esc(it.category_name || 'FASTFOOD')}</span></div>
              </div>
              <span class="ff-suggest-price">${esc(it.price_formatted || '')}</span>
            </a>
          `).join('') + `</div>`;
        }

        const footerHtml = (query && form)
          ? `<button type="button" class="ff-suggest-all-btn">Tìm tất cả món với "${esc(query)}" →</button>`
          : '';

        menu.innerHTML = `<div class="ff-suggest-head"><span>${headText}</span></div>${bodyHtml}${footerHtml}`;

        menu.querySelector('.ff-suggest-all-btn')?.addEventListener('click', () => {
          closeMenu();
          form?.submit();
        });

        menu.classList.add('is-open');
      };

      const fetchSuggest = async (rawQ) => {
        const q = String(rawQ || '').trim();
        lastQueryKey = q;
        if (ctrl) ctrl.abort();
        ctrl = new AbortController();
        try {
          const res = await fetch(`${apiBase}?suggest=1&limit=8&search=${encodeURIComponent(q)}`, { signal: ctrl.signal });
          const json = await res.json();
          if (lastQueryKey !== q) return;
          if (json?.success && Array.isArray(json.data?.suggestions)) {
            renderMenu(json.data.suggestions, q);
          }
        } catch (err) {
          if (err?.name !== 'AbortError') closeMenu();
        }
      };

      input.addEventListener('focus', () => {
        fetchSuggest(input.value);
      });

      input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => fetchSuggest(input.value), 140);
      });

      input.addEventListener('keydown', (e) => {
        if (!menu.classList.contains('is-open')) return;
        const rows = Array.from(menu.querySelectorAll('.ff-suggest-item'));
        if (e.key === 'Escape') {
          closeMenu();
          return;
        }
        if (rows.length === 0) return;
        if (e.key === 'ArrowDown') {
          e.preventDefault();
          activeIdx = (activeIdx + 1) % rows.length;
        } else if (e.key === 'ArrowUp') {
          e.preventDefault();
          activeIdx = activeIdx <= 0 ? rows.length - 1 : activeIdx - 1;
        } else if (e.key === 'Enter' && activeIdx >= 0 && rows[activeIdx]) {
          e.preventDefault();
          rows[activeIdx].click();
          return;
        } else {
          return;
        }
        rows.forEach((r, idx) => r.classList.toggle('is-active', idx === activeIdx));
        rows[activeIdx]?.scrollIntoView({ block: 'nearest' });
      });

      document.addEventListener('click', (e) => {
        if (!host.contains(e.target)) closeMenu();
      });
    });
  },

  // Tự động khởi tạo Trợ lý FASTFOOD AI Chatbot nổi trên toàn hệ thống
  initChatbot() {
    this.initMobileBottomCartSync();
    this.initDishSearchAutocomplete();
    if (document.querySelector('script[src*="chatbot.js"]') || window.FASTFOODChatbot) return;
    const script = document.createElement('script');
    script.src = '/js/chatbot.js';
    script.defer = true;
    document.body.appendChild(script);
  },
};

// Tự động nạp Trợ lý AI khi trang sẵn sàng
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', () => UIComponents.initChatbot());
} else {
  UIComponents.initChatbot();
}

window.UIComponents = UIComponents;
window.openFoodModal = function(id) {
  return UIComponents.openFoodModal(id);
};

async function _ffQuickCartAdd(productId, redirectToCart = false) {
  const pid = Number(productId);
  if (!pid) return;
  if (!UIComponents.requireCustomerAuth('Vui lòng đăng nhập hoặc đăng ký tài khoản để mua hàng.')) {
    return;
  }
  try {
    const apiUrl = (typeof window.getApiUrl === 'function')
      ? window.getApiUrl('api/cart.php')
      : '/api/cart.php';
    const res = await fetch(apiUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'add', productId: pid, qty: 1 })
    });
    const result = await res.json();
    if (res.status === 401) {
      UIComponents.requireCustomerAuth(result.message || 'Vui lòng đăng nhập hoặc đăng ký tài khoản để mua hàng.');
      return;
    }
    if (result.success) {
      const totalCount = Number(result.data?.totalCount || 0);
      const badge = document.getElementById('nav-cart-badge');
      if (badge) {
        badge.textContent = totalCount;
        badge.style.display = totalCount > 0 ? 'flex' : 'none';
      }
      if (redirectToCart) {
        const cartUrl = (typeof window.getApiUrl === 'function')
          ? window.getApiUrl('cart.php')
          : '/cart.php';
        window.location.href = cartUrl;
        return;
      }
      if (typeof UIComponents.showToast === 'function') {
        UIComponents.showToast('Đã thêm món vào giỏ hàng!', 'success');
      }
    } else if (typeof UIComponents.showToast === 'function') {
      UIComponents.showToast(result.message || 'Không thể thêm món.', 'error');
    }
  } catch (err) {
    console.error(err);
  }
}

window.buyNowProduct = function(productId) {
  return _ffQuickCartAdd(productId, true);
};

if (typeof window.addToCart !== 'function') {
  window.addToCart = function(productId) {
    return _ffQuickCartAdd(productId, false);
  };
}
