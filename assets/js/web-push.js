(function () {
  'use strict';

  var apiBase = (window.DUTRUN_API_BASE_URL || 'https://api.dutrun.com.ng/api').replace(/\/$/, '');
  var dismissedKey = 'dutrun_push_prompt_dismissed';

  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
    return;
  }

  function urlBase64ToUint8Array(base64String) {
    var padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    var base64 = (base64String + padding).replace(/\-/g, '+').replace(/_/g, '/');
    var rawData = window.atob(base64);
    var outputArray = new Uint8Array(rawData.length);
    for (var i = 0; i < rawData.length; ++i) {
      outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
  }

  function getDeviceType() {
    var width = window.innerWidth || 0;
    if (width > 0 && width < 768) return 'mobile';
    if (width >= 768 && width < 1024) return 'tablet';
    return 'desktop';
  }

  function getSessionId() {
    try {
      var stored = JSON.parse(window.localStorage.getItem('dutrun_analytics_session') || 'null');
      return (stored && stored.id) ? stored.id : null;
    } catch (e) {
      return null;
    }
  }

  async function registerAndSubscribe() {
    try {
      var permission = await Notification.requestPermission();
      if (permission !== 'granted') {
        removePrompt();
        return false;
      }

      var reg = await navigator.serviceWorker.register('/sw.js');
      await navigator.serviceWorker.ready;

      var keyResponse = await fetch(apiBase + '/public/web-push/vapid-key');
      var keyData = await keyResponse.json();
      var vapidPublicKey = keyData?.data?.public_key;

      if (!vapidPublicKey) {
        return false;
      }

      var convertedKey = urlBase64ToUint8Array(vapidPublicKey);
      var subscription = await reg.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: convertedKey
      });

      var subJson = subscription.toJSON();
      await fetch(apiBase + '/public/web-push/subscribe', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({
          endpoint: subscription.endpoint,
          keys: subJson.keys,
          p256dh: subJson.keys?.p256dh,
          auth: subJson.keys?.auth,
          session_id: getSessionId(),
          device_type: getDeviceType()
        })
      });

      removePrompt();
      return true;
    } catch (err) {
      console.warn('Web push subscription failed:', err);
      return false;
    }
  }

  function renderPrompt() {
    if (Notification.permission !== 'default') return;
    if (sessionStorage.getItem(dismissedKey)) return;
    if (document.getElementById('dutrunPushPrompt')) return;

    var container = document.createElement('div');
    container.id = 'dutrunPushPrompt';
    container.style.position = 'fixed';
    container.style.bottom = '20px';
    container.style.right = '20px';
    container.style.zIndex = '999999';
    container.style.backgroundColor = '#18181b';
    container.style.color = '#ffffff';
    container.style.padding = '14px 18px';
    container.style.borderRadius = '12px';
    container.style.boxShadow = '0 10px 25px rgba(0,0,0,0.3)';
    container.style.maxWidth = '340px';
    container.style.fontSize = '13px';
    container.style.fontFamily = 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';
    container.style.display = 'flex';
    container.style.flexDirection = 'column';
    container.style.gap = '10px';
    container.style.animation = 'dutrunFadeIn 0.3s ease-out';

    container.innerHTML = 
      '<div style="display:flex;align-items:flex-start;justify-content:space-between;gap:8px;">' +
        '<div style="font-weight:600;font-size:14px;color:#f97316;">🔔 Stay Updated</div>' +
        '<button id="dutrunPushClose" style="background:none;border:none;color:#a1a1aa;cursor:pointer;font-size:16px;line-height:1;padding:0 4px;">&times;</button>' +
      '</div>' +
      '<p style="margin:0;color:#e4e4e7;line-height:1.4;">Enable instant notifications for your order status updates, delivery alerts, and special printing deals.</p>' +
      '<div style="display:flex;gap:8px;margin-top:2px;">' +
        '<button id="dutrunPushAllow" style="flex:1;background:#f97316;color:#ffffff;border:none;padding:8px 12px;border-radius:6px;font-weight:600;cursor:pointer;font-size:12px;">Enable Updates</button>' +
        '<button id="dutrunPushLater" style="background:#27272a;color:#d4d4d8;border:none;padding:8px 12px;border-radius:6px;cursor:pointer;font-size:12px;">Not Now</button>' +
      '</div>';

    document.body.appendChild(container);

    document.getElementById('dutrunPushAllow')?.addEventListener('click', function () {
      registerAndSubscribe();
    });

    document.getElementById('dutrunPushClose')?.addEventListener('click', function () {
      removePrompt();
    });

    document.getElementById('dutrunPushLater')?.addEventListener('click', function () {
      removePrompt();
    });
  }

  function removePrompt() {
    sessionStorage.setItem(dismissedKey, '1');
    var el = document.getElementById('dutrunPushPrompt');
    if (el) el.remove();
  }

  // Register service worker and conditionally prompt after page interaction
  window.addEventListener('load', function () {
    if (Notification.permission === 'granted') {
      navigator.serviceWorker.register('/sw.js').catch(function () {});
    } else if (Notification.permission === 'default') {
      window.setTimeout(renderPrompt, 4000);
    }
  });

  window.DutrunPush = {
    subscribe: registerAndSubscribe
  };
})();
