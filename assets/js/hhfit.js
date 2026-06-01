/**
 * HH-FIT Global JS v4.0
 * Toast notifications, loading overlay, confirm dialogs
 */

// ── Toast Notification ──────────────────────────────────────
window.HHFit = {
  toast(message, type = 'success', duration = 5000) {
    const icons = {
      success: 'check-circle-fill',
      error:   'x-circle-fill',
      warning: 'exclamation-triangle-fill',
      info:    'info-circle-fill'
    };
    const id  = 'toast_' + Date.now();
    const el  = document.createElement('div');
    el.id     = id;
    el.className = `toast-hhfit toast-${type}`;
    el.innerHTML = `
      <i class="bi bi-${icons[type] || icons.info}" style="flex-shrink:0;margin-top:2px;"></i>
      <span style="flex:1;">${message}</span>
      <button class="toast-close" onclick="document.getElementById('${id}')?.remove()">✕</button>
    `;
    // Stack below existing toasts
    const existing = document.querySelectorAll('.toast-hhfit');
    el.style.top = (80 + existing.length * 72) + 'px';
    document.body.appendChild(el);
    setTimeout(() => el?.remove(), duration);
    return el;
  },

  // ── Loading Overlay ───────────────────────────────────────
  showLoading(text = 'Memproses...') {
    const el = document.createElement('div');
    el.id = 'hhfitLoading';
    el.className = 'loading-overlay';
    el.innerHTML = `
      <div style="text-align:center;">
        <div class="loading-spinner"></div>
        <div style="color:#C9A84C;font-size:.88rem;font-weight:600;margin-top:1rem;">${text}</div>
      </div>`;
    document.body.appendChild(el);
  },

  hideLoading() {
    document.getElementById('hhfitLoading')?.remove();
  },

  // ── Confirm Dialog ────────────────────────────────────────
  confirm(message, onYes, onNo = null) {
    const id = 'hhfitConfirm_' + Date.now();
    const el = document.createElement('div');
    el.id = id;
    el.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.65);z-index:9997;display:flex;align-items:center;justify-content:center;padding:1rem;backdrop-filter:blur(4px);';
    el.innerHTML = `
      <div style="background:#0f2415;border:1px solid rgba(201,168,76,.3);border-radius:18px;padding:2rem;max-width:380px;width:100%;text-align:center;box-shadow:0 24px 64px rgba(0,0,0,.6);">
        <div style="font-size:2.5rem;margin-bottom:.75rem;">⚠️</div>
        <p style="color:#f0ede6;font-size:.92rem;margin-bottom:1.5rem;line-height:1.6;">${message}</p>
        <div style="display:flex;gap:.75rem;justify-content:center;">
          <button id="${id}_no"  style="padding:.6rem 1.5rem;border-radius:9px;border:1px solid rgba(255,255,255,.15);background:rgba(255,255,255,.06);color:#b0c4b3;font-size:.88rem;cursor:pointer;">Batal</button>
          <button id="${id}_yes" style="padding:.6rem 1.5rem;border-radius:9px;border:none;background:linear-gradient(135deg,#C9A84C,#a07830);color:#0d1a0f;font-weight:700;font-size:.88rem;cursor:pointer;">Ya, Lanjutkan</button>
        </div>
      </div>`;
    document.body.appendChild(el);
    document.getElementById(id+'_yes').onclick = () => { el.remove(); onYes && onYes(); };
    document.getElementById(id+'_no').onclick  = () => { el.remove(); onNo  && onNo();  };
  }
};

// ── Auto-dismiss PHP flash toasts ─────────────────────────
document.addEventListener('DOMContentLoaded', () => {
  // Auto close toasts that are already in DOM
  document.querySelectorAll('.toast-hhfit[id="toastMsg"]').forEach(t => {
    setTimeout(() => t?.remove(), 6000);
  });

  // Add loading to ALL form submits
  document.querySelectorAll('form[data-loading]').forEach(form => {
    form.addEventListener('submit', () => {
      HHFit.showLoading(form.dataset.loading || 'Memproses...');
    });
  });

  // Confirm delete links
  document.querySelectorAll('a[data-confirm]').forEach(a => {
    a.addEventListener('click', e => {
      e.preventDefault();
      const href = a.href;
      HHFit.confirm(a.dataset.confirm, () => { window.location = href; });
    });
  });

  // Cart badge update
  updateCartBadge();
});

function updateCartBadge() {
  // Handled server-side via PHP session
}
