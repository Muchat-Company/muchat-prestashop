/**
 * Muchat for PrestaShop
 *
 * @author    Muchat
 * @copyright Since 2025 Muchat
 * @license   Proprietary. All rights reserved.
 */
(async function () {
  const settings = document.querySelector('meta[name="muchat-widget-config"]');
  const config = settings && JSON.parse(settings.content);
  if (!config || window.__muchatPrestaShop) return;
  window.__muchatPrestaShop = true;
  const cacheKey = 'muchat-prestashop:' + config.websiteToken;
  let widget;
  const clear = () => {
    const expired = 'mu_conversation_' + encodeURIComponent(config.websiteToken) + '=; path=/; max-age=0';
    document.cookie = expired;
    const domain = window.muchatSettings?.baseDomain;
    if (typeof domain === 'string' && /^[a-z0-9.-]+$/i.test(domain)) {
      document.cookie = expired + '; domain=' + domain;
    }

  };
  try {
    const load = () => new Promise((resolve, reject) => {
      if (window.muchatSDK) return resolve();
      const script = document.createElement('script');
      script.src = config.baseUrl + '/sdk.js';
      script.async = true;
      script.onload = resolve;
      script.onerror = reject;
      document.head.appendChild(script);
    });
    const readIdentity = () => {
      const controller = new AbortController();
      const timeout = setTimeout(() => controller.abort(), 8000);
      return fetch(config.identity, {
        method: 'POST', mode: 'same-origin', credentials: 'same-origin', cache: 'no-store',
        headers: {'X-Muchat-Widget': '1'}, signal: controller.signal
      }).then(r => r.ok ? r.json() : {}).catch(() => ({})).finally(() => clearTimeout(timeout));
    };
    const identity = readIdentity();
    // A shared cache may replay a member page after logout. Verify the current session before loading the SDK.
    window.addEventListener('pageshow', e => { if (e.persisted) window.location.reload(); });
    const endSession = () => {
      clear();
      return widget?.destroy?.();
    };
    const announceLogout = () => {
      endSession();
      try { localStorage.setItem(cacheKey, ''); } catch {}
    };
    if (config.logoutUrl) {
      const target = new URL(config.logoutUrl, window.location.href);
      document.addEventListener('click', event => {
        const link = event.target.closest?.('a[href]');
        if (!link) return;
        const url = new URL(link.href, window.location.href);
        if (url.origin === target.origin && url.pathname === target.pathname &&
            (url.searchParams.has('mylogout') || url.searchParams.has('logout'))) announceLogout();
      }, true);
    }
    let member;
    if (config.membersOnly) {
      member = await identity;
      if (!member.user_jwt && member.member !== true) { announceLogout(); return; }
      await load();
    } else {
      [, member] = await Promise.all([load(), identity]);
    }
    const subject = member.subject || '';
    try {
      if (localStorage.getItem(cacheKey) !== subject) clear();
      localStorage.setItem(cacheKey, subject);
    } catch { clear(); }
    widget = window.muchatSDK.run({websiteToken: config.websiteToken, baseUrl: config.baseUrl});
    if (member.user_jwt) widget.setUser(member.user_jwt);
    // Logout can also happen on a page excluded from widget display.
    if (subject) {
      let checking = false;
      window.addEventListener('focus', async () => {
        if (checking) return;
        checking = true;
        try {
          const current = await readIdentity();
          if (current.subject !== subject) { await endSession(); window.location.reload(); }
        } finally { checking = false; }
      });
    }
    window.addEventListener('storage', async event => {
      if ((event.key !== cacheKey && event.key !== null) || event.newValue === subject) return;
      await endSession();
      // The logout link is clicked before the shop has finished clearing its session.
      if (subject && event.newValue === '') {
        for (const delay of [0, 150, 350, 750, 1500, 3000]) {
          if (delay) await new Promise(resolve => setTimeout(resolve, delay));
          if ((await readIdentity()).subject !== subject) break;
        }
      }
      window.location.reload();
    });
  } catch { window.__muchatPrestaShop = false; }
})();
