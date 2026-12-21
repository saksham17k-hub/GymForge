(() => {
  'use strict';

  const sidebar = document.getElementById('gfSidebar');
  const backdrop = document.getElementById('gfBackdrop');
  const toggleBtn = document.getElementById('gfSidebarToggle');

  if (toggleBtn && sidebar && backdrop) {
    const close = () => {
      sidebar.classList.remove('open');
      backdrop.classList.remove('open');
    };
    toggleBtn.addEventListener('click', () => {
      sidebar.classList.toggle('open');
      backdrop.classList.toggle('open');
    });
    backdrop.addEventListener('click', close);
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-confirm]');
    if (btn && !window.confirm(btn.getAttribute('data-confirm'))) {
      e.preventDefault();
    }
  });

  document.addEventListener('error', (e) => {
    const img = e.target;
    if (img && img.tagName === 'IMG' && img.dataset.fallback && img.src !== img.dataset.fallback) {
      img.src = img.dataset.fallback;
    }
  }, true);

  window.gfToast = (message, type = 'success') => {
    let wrap = document.getElementById('gfToastWrap');
    if (!wrap) {
      wrap = document.createElement('div');
      wrap.id = 'gfToastWrap';
      wrap.style.cssText = 'position:fixed;right:20px;bottom:20px;display:grid;gap:8px;z-index:2000;';
      document.body.appendChild(wrap);
    }
    const el = document.createElement('div');
    const color = type === 'error' ? '#ef4444' : type === 'info' ? '#ff8c42' : '#22c55e';
    el.style.cssText = `background:#1a1a1a;color:#fff;border:1px solid ${color};padding:10px 15px;border-radius:10px;font-size:0.86rem;box-shadow:0 12px 28px rgba(0,0,0,0.45);`;
    el.textContent = message;
    wrap.appendChild(el);
    setTimeout(() => el.remove(), 3200);
  };
})();
