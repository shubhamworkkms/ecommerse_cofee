/**
 * Roast & Reserve — Storefront Client Controller
 */
window.RR = (() => {
  const getBaseUrl = () => document.querySelector('meta[name="base-url"]')?.content || '';
  const getCsrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

  function url(path) {
    const base = getBaseUrl().replace(/\/+$/, '');
    const clean = String(path || '').replace(/^\/+/, '');
    return base + (clean ? '/' + clean : '');
  }

  function toast(message, type = 'success') {
    const container = document.getElementById('rrToastContainer');
    if (!container) return;
    const bgMap = {
      success: 'text-bg-success',
      error: 'text-bg-danger',
      danger: 'text-bg-danger',
      warning: 'text-bg-warning',
      info: 'text-bg-dark',
    };
    const iconMap = {
      success: 'bi-check-circle-fill',
      error: 'bi-exclamation-triangle-fill',
      danger: 'bi-exclamation-triangle-fill',
      warning: 'bi-exclamation-circle-fill',
      info: 'bi-info-circle-fill',
    };
    const el = document.createElement('div');
    el.className = `toast align-items-center ${bgMap[type] || 'text-bg-dark'} border-0 shadow`;
    el.setAttribute('role', 'alert');
    el.innerHTML = `
      <div class="d-flex">
        <div class="toast-body d-flex align-items-center gap-2">
          <i class="bi ${iconMap[type] || 'bi-info-circle-fill'}"></i>
          <span></span>
        </div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>`;
    el.querySelector('span').textContent = message;
    container.appendChild(el);
    const t = new bootstrap.Toast(el, { delay: 3800 });
    el.addEventListener('hidden.bs.toast', () => el.remove());
    t.show();
  }

  async function api(endpoint, options = {}) {
    const headers = {
      'Accept': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-TOKEN': getCsrf(),
      ...(options.headers || {}),
    };
    let body = options.body;
    if (body && typeof body === 'object' && !(body instanceof FormData)) {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(body);
    }
    const res = await fetch(url(endpoint), {
      method: options.method || 'POST',
      headers,
      body,
      credentials: 'same-origin',
    });
    const data = await res.json().catch(() => ({ success: false, message: 'Unexpected server response.' }));
    if (!res.ok && data.success === undefined) {
      data.success = false;
    }
    return data;
  }

  function updateCartBadge(count) {
    document.querySelectorAll('.js-cart-count').forEach((el) => {
      el.textContent = count;
      el.classList.toggle('d-none', Number(count) <= 0);
    });
  }

  function setButtonLoading(btn, loading, loadingText = 'Working...') {
    if (!btn) return;
    if (loading) {
      btn.dataset.origHtml = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = `<span class="rr-loading-spinner me-1"></span> ${loadingText}`;
    } else {
      btn.disabled = false;
      if (btn.dataset.origHtml) {
        btn.innerHTML = btn.dataset.origHtml;
      }
    }
  }

  function confirmDialog(title, message) {
    return new Promise((resolve) => {
      const modalEl = document.getElementById('rrConfirmModal');
      if (!modalEl) {
        resolve(window.confirm(message));
        return;
      }
      modalEl.querySelector('.modal-title').textContent = title;
      modalEl.querySelector('.modal-body').textContent = message;
      const okBtn = modalEl.querySelector('.js-confirm-ok');
      const modal = bootstrap.Modal.getOrCreateInstance(modalEl);

      let settled = false;
      const onOk = () => {
        settled = true;
        cleanup();
        modal.hide();
        resolve(true);
      };
      const onHide = () => {
        if (!settled) {
          cleanup();
          resolve(false);
        }
      };
      const cleanup = () => {
        okBtn.removeEventListener('click', onOk);
        modalEl.removeEventListener('hidden.bs.modal', onHide);
      };
      okBtn.addEventListener('click', onOk);
      modalEl.addEventListener('hidden.bs.modal', onHide);
      modal.show();
    });
  }

  async function addToCart(productId, qty = 1, btn = null, redirectToCheckout = false) {
    setButtonLoading(btn, true, 'Adding...');
    try {
      const data = await api('api/cart.php', {
        body: { action: 'add', product_id: Number(productId), quantity: Number(qty) },
      });
      if (data.success) {
        updateCartBadge(data.cart?.item_count ?? 0);
        if (redirectToCheckout) {
          window.location.href = url('checkout.php');
          return;
        }
        toast(data.message || 'Added to cart!', 'success');
      } else {
        toast(data.message || 'Could not add item to cart.', 'error');
      }
    } catch (err) {
      toast('Network error while adding to cart.', 'error');
    } finally {
      setButtonLoading(btn, false);
    }
  }

  async function toggleWishlist(productId, btn = null) {
    try {
      const data = await api('api/wishlist.php', {
        body: { action: 'toggle', product_id: Number(productId) },
      });
      if (data.success) {
        if (btn) {
          btn.classList.toggle('active', !!data.in_wishlist);
          const icon = btn.querySelector('i');
          if (icon) {
            icon.className = data.in_wishlist ? 'bi bi-heart-fill' : 'bi bi-heart';
          }
        }
        document.querySelectorAll('.js-wishlist-count').forEach((el) => {
          if (typeof data.count === 'number') {
            el.textContent = data.count;
            el.classList.toggle('d-none', data.count <= 0);
          }
        });
        toast(data.message, 'success');
      } else {
        if (data.redirect) {
          toast(data.message || 'Please sign in to save wishlist items.', 'warning');
          setTimeout(() => { window.location.href = url(data.redirect); }, 900);
          return;
        }
        toast(data.message || 'Wishlist update failed.', 'error');
      }
    } catch (err) {
      toast('Network error updating wishlist.', 'error');
    }
  }

  function syncMobileHeaderOffset() {
    const siteHeader = document.getElementById('siteHeader');
    if (!siteHeader) return;
    if (window.innerWidth < 992) {
      document.documentElement.style.setProperty('--rr-mobile-header-h', `${siteHeader.offsetHeight}px`);
    } else {
      document.documentElement.style.removeProperty('--rr-mobile-header-h');
    }
  }

  function initPasswordToggles() {
    document.querySelectorAll('input[type="password"]').forEach((input) => {
      if (input.dataset.pwReady === '1') return;
      input.dataset.pwReady = '1';

      const wrap = document.createElement('div');
      wrap.className = 'rr-pw-wrap';
      if (input.classList.contains('form-control-sm')) {
        wrap.classList.add('rr-pw-sm');
      }

      const parent = input.parentNode;
      if (!parent) return;
      parent.insertBefore(wrap, input);
      wrap.appendChild(input);
      input.classList.add('rr-pw-input');

      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'rr-pw-toggle';
      btn.setAttribute('aria-label', 'Show password');
      btn.setAttribute('title', 'Show password');
      btn.setAttribute('aria-pressed', 'false');
      btn.innerHTML = '<i class="bi bi-eye" aria-hidden="true"></i>';
      wrap.appendChild(btn);

      const syncHasValue = () => {
        wrap.classList.toggle('is-typing', input.value.length > 0);
      };
      syncHasValue();
      input.addEventListener('input', syncHasValue);

      btn.addEventListener('mousedown', (e) => {
        e.preventDefault();
      });

      btn.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        btn.setAttribute('title', show ? 'Hide password' : 'Show password');
        btn.classList.toggle('is-visible', show);
        btn.innerHTML = show
          ? '<i class="bi bi-eye-slash" aria-hidden="true"></i>'
          : '<i class="bi bi-eye" aria-hidden="true"></i>';
        input.focus({ preventScroll: true });
      });
    });
  }

  function initGlobalHandlers() {
    initPasswordToggles();
    syncMobileHeaderOffset();
    window.addEventListener('resize', syncMobileHeaderOffset, { passive: true });
    document.addEventListener('click', (e) => {
      const addBtn = e.target.closest('.js-add-to-cart');
      if (addBtn) {
        e.preventDefault();
        const pid = addBtn.dataset.productId;
        const qtyInput = addBtn.dataset.qtySelector ? document.querySelector(addBtn.dataset.qtySelector) : null;
        const qty = qtyInput ? Math.max(1, parseInt(qtyInput.value || '1', 10)) : 1;
        const buyNow = addBtn.dataset.buyNow === '1';
        addToCart(pid, qty, addBtn, buyNow);
      }

      const wishBtn = e.target.closest('.js-toggle-wishlist');
      if (wishBtn) {
        e.preventDefault();
        toggleWishlist(wishBtn.dataset.productId, wishBtn);
      }

      const notifItem = e.target.closest('.js-notif-item');
      if (notifItem) {
        const nid = notifItem.dataset.notifId;
        if (nid) {
          api('api/notifications.php', { body: { action: 'mark_read', id: Number(nid) } });
        }
      }

      // Close floating mobile/tablet menu when tapping outside
      const mainNav = document.getElementById('mainNavbar');
      if (mainNav && mainNav.classList.contains('show')) {
        const clickedInsideNav = e.target.closest('#mainNavbar');
        const clickedToggler = e.target.closest('.navbar-toggler');
        if (!clickedInsideNav && !clickedToggler) {
          bootstrap.Collapse.getOrCreateInstance(mainNav).hide();
        }
      }
    });

    const markAllBtn = document.getElementById('markAllNotifsReadBtn');
    if (markAllBtn) {
      markAllBtn.addEventListener('click', async (e) => {
        e.preventDefault();
        const res = await api('api/notifications.php', { body: { action: 'mark_all_read' } });
        if (res.success) {
          document.querySelectorAll('.js-notif-badge').forEach((b) => b.classList.add('d-none'));
          document.querySelectorAll('.js-notif-item').forEach((i) => i.classList.remove('fw-semibold', 'bg-light'));
          toast('Notifications marked as read.', 'info');
        }
      });
    }

    const newsletterForm = document.getElementById('footerNewsletterForm');
    if (newsletterForm) {
      newsletterForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = newsletterForm.querySelector('button[type="submit"]');
        const email = newsletterForm.querySelector('input[name="email"]').value.trim();
        setButtonLoading(btn, true, 'Subscribing...');
        const data = await api('api/newsletter.php', { body: { email } });
        setButtonLoading(btn, false);
        if (data.success) {
          toast(data.message, 'success');
          newsletterForm.reset();
        } else {
          toast(data.message || 'Subscription failed.', 'error');
        }
      });
    }
  }

  document.addEventListener('DOMContentLoaded', initGlobalHandlers);

  return {
    url,
    toast,
    api,
    updateCartBadge,
    setButtonLoading,
    confirmDialog,
    addToCart,
    toggleWishlist,
  };
})();
