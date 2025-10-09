(()=>{
  const state = { subscribed: false };
  const urlBase64ToUint8Array = (base64String) => {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64); const outputArray = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; ++i) outputArray[i] = rawData.charCodeAt(i);
    return outputArray;
  };

  async function getSWUrl() {
    try {
      const existingRoot = await navigator.serviceWorker.getRegistration('/');
      if (existingRoot && existingRoot.active) {
        // Root scope already taken (likely by a PWA). Use alt SW under plugin scope.
        return (WPWP.rest && WPWP.rest.swAlt) ? WPWP.rest.swAlt : WPWP.rest.sw;
      }
    } catch (e) { /* noop */ }
    return WPWP.rest.sw;
  }

  async function registerSW() {
    if (!('serviceWorker' in navigator)) return null;
    try {
      const swUrl = await getSWUrl();
      const scope = swUrl.includes('/wp-webpush/v1/sw.js') ? undefined : '/';
      return await navigator.serviceWorker.register(swUrl, scope ? { scope } : undefined);
    } catch (e) { console.warn('SW register failed', e); return null; }
  }

  async function subscribe() {
    const reg = await registerSW();
    if (!reg) return false;
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') return false;
    const vapid = WPWP.vapidPublicKey ? urlBase64ToUint8Array(WPWP.vapidPublicKey) : undefined;
    const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: vapid });
    const data = { endpoint: sub.endpoint, keys: sub.toJSON().keys, contentEncoding: (PushManager.supportedContentEncodings||['aesgcm'])[0] };
    try {
      await fetch(WPWP.rest.subscribe, { method: 'POST', credentials:'same-origin', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': WPWP.nonce }, body: JSON.stringify(data) });
      state.subscribed = true; bannerHide();
      return true;
    } catch (e) { console.error('Subscribe save failed', e); return false; }
  }

  function bannerShow(){ const el = document.getElementById('wpwp-banner'); if (el) el.style.display='flex'; }
  function bannerHide(){ const el = document.getElementById('wpwp-banner'); if (el) el.style.display='none'; }

  function initBanner(){
    const btn = document.getElementById('wpwp-enable');
    const dismiss = document.getElementById('wpwp-dismiss');
    if (btn) btn.addEventListener('click', subscribe);
    if (dismiss) dismiss.addEventListener('click', bannerHide);
  }

  document.addEventListener('DOMContentLoaded', async () => {
    initBanner();
    if (!('Notification' in window) || !('serviceWorker' in navigator)) return;
    const perm = Notification.permission;
    if (perm === 'granted') { await registerSW(); return; }
    if (WPWP.autoPrompt && perm === 'default') bannerShow();
  });
})();
