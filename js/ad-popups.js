(function () {
  const cfg = window.FASTFOOD_AD_POPUPS;
  if (!cfg || !Array.isArray(cfg.popups) || cfg.popups.length === 0) {
    return;
  }

  const userId = cfg.userId || 'guest';
  const frequency = cfg.frequency || 'session';
  const delayMs = Math.max(300, Number(cfg.delayMs) || 1200);
  const popups = cfg.popups;

  const todayStr = new Date().toISOString().slice(0, 10);
  const muteTodayKey = `ff_ad_popups_mute_${userId}`;
  const sessionKey = `ff_ad_popups_session_${userId}`;
  const dailyKey = `ff_ad_popups_daily_${userId}`;

  try {
    if (localStorage.getItem(muteTodayKey) === todayStr) return;
    if (frequency === 'session' && sessionStorage.getItem(sessionKey) === '1') return;
    if (frequency === 'daily' && localStorage.getItem(dailyKey) === todayStr) return;
  } catch (e) {}

  const overlay = document.getElementById('ff-ad-popup-overlay');
  if (!overlay) return;

  const imgEl = document.getElementById('ff-ad-popup-img');
  const badgeEl = document.getElementById('ff-ad-popup-badge');
  const stepEl = document.getElementById('ff-ad-popup-step');
  const discountEl = document.getElementById('ff-ad-popup-discount');
  const titleEl = document.getElementById('ff-ad-popup-title');
  const subtitleEl = document.getElementById('ff-ad-popup-subtitle');
  const productBoxEl = document.getElementById('ff-ad-popup-product-box');
  const productCatEl = document.getElementById('ff-ad-popup-product-cat');
  const productNameEl = document.getElementById('ff-ad-popup-product-name');
  const priceEl = document.getElementById('ff-ad-popup-price');
  const originalPriceEl = document.getElementById('ff-ad-popup-original-price');
  const ctaEl = document.getElementById('ff-ad-popup-cta');
  const nextBtn = document.getElementById('ff-ad-popup-next-btn');
  const muteBtn = document.getElementById('ff-ad-popup-mute-btn');
  const closeBtn = document.getElementById('ff-ad-popup-close');

  let currentIndex = 0;
  let isClosing = false;

  function markAsSeen() {
    try {
      if (frequency === 'session') {
        sessionStorage.setItem(sessionKey, '1');
      } else if (frequency === 'daily') {
        localStorage.setItem(dailyKey, todayStr);
      }
    } catch (e) {}
  }

  function renderPopup(index) {
    const item = popups[index];
    if (!item) return;

    if (imgEl) {
      imgEl.src = item.image || 'https://images.unsplash.com/photo-1504674900247-0877df9cc836?w=800&auto=format&fit=crop&q=80';
      imgEl.alt = item.product_name || item.title || 'Quảng cáo sản phẩm';
    }

    if (badgeEl) {
      badgeEl.textContent = item.badge || 'HOT DEAL';
      badgeEl.style.display = item.badge ? 'inline-flex' : 'none';
    }

    if (stepEl) {
      if (popups.length > 1) {
        stepEl.textContent = `Ưu đãi ${index + 1} / ${popups.length}`;
        stepEl.style.display = 'inline-flex';
      } else {
        stepEl.style.display = 'none';
      }
    }

    if (discountEl) {
      if (Number(item.discount_percent) > 0) {
        discountEl.textContent = `-${item.discount_percent}%`;
        discountEl.style.display = 'inline-block';
      } else {
        discountEl.style.display = 'none';
      }
    }

    if (titleEl) titleEl.textContent = item.title || '';
    if (subtitleEl) {
      subtitleEl.textContent = item.subtitle || '';
      subtitleEl.style.display = item.subtitle ? 'block' : 'none';
    }

    if (productBoxEl) {
      if (item.product_name) {
        productBoxEl.style.display = 'flex';
        if (productCatEl) {
          productCatEl.textContent = item.category_name || 'Món ngon đề xuất';
        }
        if (productNameEl) {
          productNameEl.textContent = item.product_name;
        }
        if (priceEl) {
          priceEl.textContent = item.price_formatted || '';
        }
        if (originalPriceEl) {
          originalPriceEl.textContent = item.original_formatted || '';
          originalPriceEl.style.display = item.original_formatted ? 'block' : 'none';
        }
      } else {
        productBoxEl.style.display = 'none';
      }
    }

    if (ctaEl) {
      ctaEl.href = item.cta_link || 'foods.php';
      ctaEl.querySelector('span').textContent = item.cta_text || 'Đặt Món Ngay';
    }

    if (nextBtn) {
      if (index < popups.length - 1) {
        nextBtn.textContent = `Xem ưu đãi tiếp (${index + 2}/${popups.length}) →`;
        nextBtn.style.display = 'inline-block';
      } else {
        nextBtn.style.display = 'none';
      }
    }
  }

  function openPopup(index) {
    currentIndex = index;
    renderPopup(index);
    overlay.hidden = false;
    requestAnimationFrame(() => {
      overlay.classList.add('is-open');
    });
  }

  function closeAndAdvance(forceCloseAll) {
    if (isClosing) return;
    isClosing = true;
    overlay.classList.remove('is-open');

    const hasNext = !forceCloseAll && currentIndex < popups.length - 1;

    window.setTimeout(() => {
      overlay.hidden = true;
      isClosing = false;
      if (hasNext) {
        openPopup(currentIndex + 1);
      } else {
        markAsSeen();
      }
    }, 300);
  }

  closeBtn?.addEventListener('click', () => closeAndAdvance(false));
  nextBtn?.addEventListener('click', () => closeAndAdvance(false));

  muteBtn?.addEventListener('click', () => {
    try {
      localStorage.setItem(muteTodayKey, todayStr);
    } catch (e) {}
    closeAndAdvance(true);
  });

  ctaEl?.addEventListener('click', () => {
    markAsSeen();
  });

  overlay.addEventListener('click', (e) => {
    if (e.target === overlay) {
      closeAndAdvance(false);
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && overlay.classList.contains('is-open')) {
      closeAndAdvance(false);
    }
  });

  window.setTimeout(() => {
    // Tránh đè lên welcome modal nếu đang mở
    const welcomeModal = document.getElementById('welcome-voucher-modal');
    if (welcomeModal && window.getComputedStyle(welcomeModal).display !== 'none') {
      return;
    }
    openPopup(0);
  }, delayMs);
})();
