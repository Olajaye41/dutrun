/**
 * Dutrun Analytics & Form Interaction Tracker
 * Tracks Pageviews, Scroll Depth, Active Duration, and Form/Order-Builder Interactions.
 */
(function () {
  'use strict';

  var apiBase = (window.DUTRUN_API_BASE_URL || 'https://api.dutrun.com.ng/api').replace(/\/$/, '');
  var sessionKey = 'dutrun_analytics_sid';
  var legacySessionKey = 'dutrun_analytics_session';
  var campaignKey = 'dutrun_analytics_campaign';
  var sessionTtl = 30 * 60 * 1000;
  var lastPageview = null;

  // Time & Scroll Tracking State
  var pageStartTime = Date.now();
  var activeDurationMs = 0;
  var lastActiveCheck = Date.now();
  var maxScrollDepth = 0;

  // Form Tracking State
  var activeFormState = {};
  var trackedContainers = typeof WeakSet !== 'undefined' ? new WeakSet() : new Set();
  var trackedFields = typeof WeakSet !== 'undefined' ? new WeakSet() : new Set();

  function createId() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return window.crypto.randomUUID();
    }
    return 'session-' + Math.random().toString(36).substring(2, 15) + '-' + Math.random().toString(36).substring(2, 15);
  }

  function getSessionId() {
    var now = Date.now();
    var sid = null;

    try {
      sid = window.localStorage.getItem(sessionKey);
      if (!sid) {
        var legacy = JSON.parse(window.localStorage.getItem(legacySessionKey) || 'null');
        if (legacy && legacy.id && (now - Number(legacy.lastSeen || 0) <= sessionTtl)) {
          sid = legacy.id;
        }
      }
    } catch (e) {
      sid = null;
    }

    if (!sid) {
      sid = createId();
      try {
        window.localStorage.setItem(sessionKey, sid);
        window.localStorage.setItem(legacySessionKey, JSON.stringify({ id: sid, lastSeen: now }));
      } catch (e) {}
    } else {
      try {
        window.localStorage.setItem(legacySessionKey, JSON.stringify({ id: sid, lastSeen: now }));
      } catch (e) {}
    }

    return sid;
  }

  function campaignValues() {
    var query = new URLSearchParams(window.location.search);
    var current = {
      source: query.get('utm_source') || '',
      medium: query.get('utm_medium') || '',
      campaign: query.get('utm_campaign') || ''
    };
    var saved = null;

    try {
      saved = JSON.parse(window.sessionStorage.getItem(campaignKey) || 'null');
    } catch (error) {
      saved = null;
    }

    if (current.source || current.medium || current.campaign) {
      saved = current;
      try {
        window.sessionStorage.setItem(campaignKey, JSON.stringify(saved));
      } catch (error) {}
    }

    return saved || current;
  }

  function deviceType() {
    var width = window.innerWidth || document.documentElement.clientWidth || 0;
    if (width <= 768) return 'mobile';
    if (width <= 1024) return 'tablet';
    return 'desktop';
  }

  function updateActiveDuration() {
    var now = Date.now();
    if (document.visibilityState === 'visible') {
      var diff = now - lastActiveCheck;
      if (diff > 0 && diff < 10000) {
        activeDurationMs += diff;
      }
    }
    lastActiveCheck = now;
  }

  function getDurationSeconds() {
    updateActiveDuration();
    return Math.min(86400, Math.max(1, Math.round(activeDurationMs / 1000)));
  }

  function updateScrollDepth() {
    var doc = document.documentElement;
    var body = document.body;
    if (!doc && !body) return;

    var scrollTop = window.pageYOffset || (doc && doc.scrollTop) || (body && body.scrollTop) || 0;
    var scrollHeight = Math.max(
      (body && body.scrollHeight) || 0,
      (doc && doc.scrollHeight) || 0,
      (body && body.offsetHeight) || 0,
      (doc && doc.offsetHeight) || 0,
      (body && body.clientHeight) || 0,
      (doc && doc.clientHeight) || 0
    );
    var clientHeight = window.innerHeight || (doc && doc.clientHeight) || 0;

    if (scrollHeight <= clientHeight || clientHeight === 0) {
      maxScrollDepth = 100;
      return;
    }

    var currentPercent = Math.round(((scrollTop + clientHeight) / scrollHeight) * 100);
    if (currentPercent > maxScrollDepth) {
      maxScrollDepth = Math.min(100, currentPercent);
    }
  }

  function sendPageview() {
    updateScrollDepth();
    var campaign = campaignValues();
    var payload = {
      path: window.location.pathname || '/',
      page_title: document.title || '',
      referrer: document.referrer || '',
      source: campaign.source,
      medium: campaign.medium,
      campaign: campaign.campaign,
      session_id: getSessionId(),
      device_type: deviceType(),
      duration_seconds: getDurationSeconds(),
      scroll_depth: maxScrollDepth
    };

    var pageKey = payload.path + '|' + payload.page_title;
    if (pageKey === lastPageview) return;
    lastPageview = pageKey;

    try {
      window.fetch(apiBase + '/public/analytics/visits', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(payload),
        credentials: 'omit'
      }).catch(function () {});
    } catch (e) {}
  }

  function sendTelemetry() {
    updateScrollDepth();
    var formEvents = [];

    Object.keys(activeFormState).forEach(function (formId) {
      var state = activeFormState[formId];
      if (state.interacted && !state.flushed) {
        var totalTime = 0;
        Object.keys(state.fieldTimes || {}).forEach(function (f) {
          totalTime += state.fieldTimes[f];
        });

        formEvents.push({
          form_id: formId,
          form_name: state.name || formId,
          fields_filled: Object.keys(state.fieldsFilled || {}),
          field_times: state.fieldTimes || {},
          last_field: state.lastField || null,
          total_time_seconds: Math.round(totalTime),
          is_submitted: Boolean(state.submitted),
          is_abandoned: Boolean(!state.submitted && state.interacted)
        });
        state.flushed = true;
      }
    });

    var payload = {
      session_id: getSessionId(),
      path: window.location.pathname || '/',
      duration_seconds: getDurationSeconds(),
      scroll_depth: maxScrollDepth,
      form_events: formEvents
    };

    var endpoint = apiBase + '/public/analytics/events';
    try {
      if (navigator.sendBeacon) {
        var blob = new Blob([JSON.stringify(payload)], { type: 'application/json' });
        if (navigator.sendBeacon(endpoint, blob)) return;
      }

      window.fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(payload),
        keepalive: true,
        credentials: 'omit'
      }).catch(function () {});
    } catch (e) {}
  }

  function getFormReadableName(formId, container) {
    var customName = container.getAttribute('data-form-name') || container.getAttribute('aria-label');
    if (customName) return customName;

    var pathname = (window.location.pathname || '').toLowerCase();
    var idLower = (formId || '').toLowerCase();

    if (idLower.indexOf('handfan') !== -1 || idLower.indexOf('hand-fan') !== -1 || pathname.indexOf('handfan') !== -1 || pathname.indexOf('hand-fan') !== -1) {
      return 'Custom Hand Fan Order Form';
    }
    if (idLower.indexOf('quote') !== -1) {
      return 'Request a Quote Form';
    }
    if (idLower.indexOf('contact') !== -1) {
      return 'Contact Form';
    }
    if (idLower.indexOf('tracking') !== -1) {
      return 'Order Tracking Form';
    }
    if (idLower.indexOf('calc') !== -1 || idLower.indexOf('order') !== -1) {
      return 'Order Calculator & Builder';
    }

    return formId;
  }

  function initFormTracking() {
    // 1. Target standard <form> tags
    // 2. Also target modal dialogs and wizard order containers (.order-modal, #orderModal, .product-form, #calculator, .calculator-container, etc.)
    var formContainers = Array.from(document.querySelectorAll(
      'form, [data-form], #orderModal, .order-modal, .order-builder, .checkout-modal, #calculator, .calculator-container, .calc-inputs, .product-form'
    ));

    // Fallback: If no explicit forms/containers found, check if the page has standalone inputs
    if (formContainers.length === 0 && document.querySelectorAll('input, select, textarea').length > 0) {
      formContainers = [document.body];
    }

    formContainers.forEach(function (container, index) {
      if (trackedContainers.has(container)) return;
      trackedContainers.add(container);

      var formId = container.id || container.getAttribute('data-form-id') || container.getAttribute('name') || ('form-' + (index + 1));
      if (container === document.body) {
        formId = 'page-order-form';
      }

      var formName = getFormReadableName(formId, container);

      if (!activeFormState[formId]) {
        activeFormState[formId] = {
          name: formName,
          interacted: false,
          submitted: false,
          flushed: false,
          fieldsFilled: {},
          fieldTimes: {},
          currentField: null,
          fieldFocusStart: null,
          lastField: null
        };
      }

      var fields = container.querySelectorAll('input, select, textarea');
      fields.forEach(function (field) {
        if (trackedFields.has(field)) return;
        trackedFields.add(field);

        var fieldName = field.name || field.id || field.getAttribute('placeholder') || field.getAttribute('aria-label') || 'field';
        if (field.type === 'hidden' || field.type === 'submit' || field.type === 'button' || field.type === 'reset') return;

        field.addEventListener('focus', function () {
          var state = activeFormState[formId];
          state.interacted = true;
          state.currentField = fieldName;
          state.fieldFocusStart = Date.now();
          state.lastField = fieldName;
        });

        field.addEventListener('blur', function () {
          var state = activeFormState[formId];
          if (state.fieldFocusStart && state.currentField === fieldName) {
            var spent = (Date.now() - state.fieldFocusStart) / 1000;
            state.fieldTimes[fieldName] = (state.fieldTimes[fieldName] || 0) + spent;
            state.fieldFocusStart = null;
          }

          if (field.value && String(field.value).trim().length > 0) {
            state.fieldsFilled[fieldName] = true;
          }
        });

        field.addEventListener('input', function () {
          var state = activeFormState[formId];
          state.interacted = true;
          state.lastField = fieldName;
          if (field.value && String(field.value).trim().length > 0) {
            state.fieldsFilled[fieldName] = true;
          }
        });

        field.addEventListener('change', function () {
          var state = activeFormState[formId];
          state.interacted = true;
          state.lastField = fieldName;
          if (field.value && String(field.value).trim().length > 0) {
            state.fieldsFilled[fieldName] = true;
          }
        });
      });

      // Submit buttons or Pay/Proceed buttons
      var submitButtons = container.querySelectorAll(
        'button[type="submit"], input[type="submit"], #payBtn, #btn-proceed, .pay-button, .checkout-button, .btn-orange'
      );
      submitButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
          var state = activeFormState[formId];
          state.interacted = true;
          state.submitted = true;
          sendTelemetry();
        });
      });

      // Native form submission listener if standard <form>
      if (container.tagName === 'FORM') {
        container.addEventListener('submit', function () {
          var state = activeFormState[formId];
          state.interacted = true;
          state.submitted = true;
          sendTelemetry();
        });
      }
    });
  }

  function routeChanged() {
    sendTelemetry();
    pageStartTime = Date.now();
    activeDurationMs = 0;
    lastActiveCheck = Date.now();
    maxScrollDepth = 0;
    activeFormState = {};
    trackedContainers = typeof WeakSet !== 'undefined' ? new WeakSet() : new Set();
    trackedFields = typeof WeakSet !== 'undefined' ? new WeakSet() : new Set();
    window.setTimeout(function () {
      sendPageview();
      initFormTracking();
    }, 100);
  }

  // Scroll depth tracking with throttling
  var scrollThrottleTimer = null;
  window.addEventListener('scroll', function () {
    if (!scrollThrottleTimer) {
      scrollThrottleTimer = window.setTimeout(function () {
        scrollThrottleTimer = null;
        updateScrollDepth();
      }, 200);
    }
  }, { passive: true });

  // Visibility and Unload listeners
  var telemetryFlushed = false;
  function flushTelemetryOnce() {
    if (telemetryFlushed) return;
    telemetryFlushed = true;
    sendTelemetry();
  }

  document.addEventListener('visibilitychange', function () {
    updateActiveDuration();
    if (document.visibilityState === 'hidden') {
      flushTelemetryOnce();
    } else {
      telemetryFlushed = false;
    }
  });

  window.addEventListener('pagehide', flushTelemetryOnce);
  window.addEventListener('beforeunload', flushTelemetryOnce);

  // Single-Page Application (SPA) history navigation listeners
  ['pushState', 'replaceState'].forEach(function (method) {
    var original = window.history[method];
    if (typeof original !== 'function') return;
    window.history[method] = function () {
      var result = original.apply(this, arguments);
      routeChanged();
      return result;
    };
  });

  window.addEventListener('popstate', routeChanged);

  // Initial load
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      sendPageview();
      initFormTracking();
    }, { once: true });
  } else {
    sendPageview();
    initFormTracking();
  }

  // Monitor dynamic DOM additions (e.g. modals opening, wizards rendering dynamically)
  if (typeof MutationObserver !== 'undefined') {
    var observer = new MutationObserver(function () {
      initFormTracking();
    });
    observer.observe(document.body, { childList: true, subtree: true });
  }
})();
