(function () {
  if (!window.lpCheckout || !window.lpCheckout.fetchAPI) {
    return;
  }

  if (window.lpCheckout.__vdDuitkuPatched) {
    return;
  }
  window.lpCheckout.__vdDuitkuPatched = true;

  var loadPromise = null;
  var redirectFlowStarted = false;

  function getConfig() {
    return window.vdDuitkuPopup || {};
  }

  function loadDuitkuScript(cb) {
    if (typeof checkout !== 'undefined') {
      cb();
      return;
    }

    var cfg = getConfig();
    if (!cfg.scriptSrc) {
      console.error('Duitku script URL not set');
      return;
    }

    if (!loadPromise) {
      loadPromise = new Promise(function (resolve, reject) {
        var script = document.createElement('script');
        script.src = cfg.scriptSrc;
        script.async = true;
        script.onload = resolve;
        script.onerror = reject;
        document.head.appendChild(script);
      });
    }

    loadPromise
      .then(function () {
        cb();
      })
      .catch(function () {
        console.error('Failed to load Duitku Pop script');
      });
  }

  function isDuitkuSelected() {
    var input = document.querySelector('input[name="payment_method"]:checked');
    return input && input.value === 'duitku';
  }

  function openPopup(reference) {
    if (!reference) {
      return;
    }

    loadDuitkuScript(function () {
      if (typeof checkout === 'undefined') {
        console.error('Duitku Pop not loaded');
        return;
      }

      var cfg = getConfig();
      var lang = cfg.language || 'id';

      function showMessage(type, text) {
        if (!text) {
          return;
        }

        if (typeof Toastify !== 'undefined') {
          var className = 'lp-toast ' + (type || 'info');
          Toastify({
            text: text,
            gravity: (window.lpData && window.lpData.toast && window.lpData.toast.gravity) || 'top',
            position: (window.lpData && window.lpData.toast && window.lpData.toast.position) || 'right',
            className: className,
            close: true,
            duration: (window.lpData && window.lpData.toast && window.lpData.toast.duration) || 4000
          }).showToast();
          return;
        }

        var container =
          document.getElementById('learn-press-checkout-form') ||
          document.querySelector('.lp-profile-content') ||
          document.body;

        var existing = container.querySelector && container.querySelector('.learn-press-message');
        if (existing) {
          existing.remove();
        }

        var div = document.createElement('div');
        div.className = 'learn-press-message ' + (type || 'info');
        div.textContent = text;
        if (container.firstChild) {
          container.insertBefore(div, container.firstChild);
        } else {
          container.appendChild(div);
        }
      }

      function redirectTo(url) {
        if (!url) {
          return;
        }

        window.location.href = url;
      }

      function getFallbackUrl() {
        var conf = getConfig();
        return conf.fallbackUrl || '/courses/';
      }

      function requestRedirectTarget(duitkuReference) {
        var conf = getConfig();
        if (!conf.restUrl || !duitkuReference) {
          return Promise.reject(new Error('Redirect endpoint config missing'));
        }

        return fetch(conf.restUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': conf.nonce || ''
          },
          body: JSON.stringify({
            duitku_reference: duitkuReference
          })
        }).then(function (resp) {
          if (!resp.ok) {
            throw new Error('Failed to fetch redirect target');
          }

          return resp.json();
        });
      }

      function startRedirectFlow(duitkuReference) {
        if (redirectFlowStarted) {
          return;
        }
        redirectFlowStarted = true;

        requestRedirectTarget(duitkuReference)
          .then(function (json) {
            var data = json && typeof json === 'object' ? (json.data || json) : {};
            var targetUrl = data && data.redirect_url ? data.redirect_url : getFallbackUrl();
            redirectTo(targetUrl);
          })
          .catch(function () {
            redirectTo(getFallbackUrl());
          });
      }

      checkout.process(reference, {
        defaultLanguage: lang,
        successEvent: function (result) {
          var paidReference = (result && result.reference) || reference;

          if (cfg && typeof cfg.onSuccess === 'function') {
            cfg.onSuccess(result);
          }

          startRedirectFlow(paidReference);
        },
        pendingEvent: function (result) {
          if (cfg && typeof cfg.onPending === 'function') {
            cfg.onPending(result);
          } else {
            showMessage('info', 'Menunggu pembayaran.');
          }
        },
        errorEvent: function (result) {
          if (cfg && typeof cfg.onError === 'function') {
            cfg.onError(result);
          } else {
            showMessage('error', 'Pembayaran gagal. Silakan coba lagi.');
          }
        },
        closeEvent: function (result) {
          if (cfg && typeof cfg.onClose === 'function') {
            cfg.onClose(result);
          } else {
            showMessage('info', 'Menunggu pembayaran.');
          }
        }
      });
    });
  }

  function maybePreload() {
    if (isDuitkuSelected()) {
      loadDuitkuScript(function () {});
    }
  }

  window.vdDuitkuPopup = window.vdDuitkuPopup || {};
  window.vdDuitkuPopup.open = openPopup;

  document.addEventListener('change', function (e) {
    var target = e.target;
    if (!target) {
      return;
    }

    if (target.matches('input[name="payment_method"]')) {
      maybePreload();
    }
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', maybePreload);
  } else {
    maybePreload();
  }

  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest && e.target.closest('.vd-duitku-pay');
    if (!btn) {
      return;
    }
    e.preventDefault();
    var reference = btn.getAttribute('data-duitku-reference');
    if (reference) {
      openPopup(reference);
    }
  });

  var originalFetch = window.lpCheckout.fetchAPI;
  var originalSubmit = window.lpCheckout.submit;

  window.lpCheckout.submit = function (e) {
    var restoreFetch = function () {
      window.lpCheckout.fetchAPI = originalFetch;
    };

    window.lpCheckout.fetchAPI = function (url, params, callBack) {
      var wrapped = Object.assign({}, callBack, {
        success: function (response) {
          if (response && response.duitku_reference) {
            response.redirect = '';
            openPopup(response.duitku_reference);
          }
          if (callBack && typeof callBack.success === 'function') {
            callBack.success(response);
          }
        }
      });

      return originalFetch.call(this, url, params, wrapped);
    };

    try {
      return originalSubmit.call(this, e);
    } finally {
      restoreFetch();
    }
  };
})();
