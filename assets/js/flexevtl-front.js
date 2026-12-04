(function () {
  'use strict';

  var cfg = window.flexevtlConfig || { ajaxUrl: '/wp-admin/admin-ajax.php', nonce: '', i18n: {} };
  var i18n = cfg.i18n || {};

  function t(key, fallback) {
    return (i18n && typeof i18n[key] === 'string' && i18n[key].length) ? i18n[key] : fallback;
  }

  function playTone(ok) {
    try {
      var Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return;
      var ctx = new Ctx();
      var osc = ctx.createOscillator();
      var gain = ctx.createGain();
      osc.type = ok ? 'sine' : 'sawtooth';
      osc.frequency.value = ok ? 880 : 220;
      gain.gain.value = 0.12;
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start();
      osc.stop(ctx.currentTime + (ok ? 0.14 : 0.32));
    } catch (e) {}
  }

  function appendSafeQrSvg(container, svgMarkup) {
    if (!container || typeof svgMarkup !== 'string') return;
    try {
      var parser = new DOMParser();
      var doc = parser.parseFromString(svgMarkup, 'image/svg+xml');
      var srcSvg = doc.documentElement;
      if (!srcSvg || srcSvg.nodeName.toLowerCase() !== 'svg') return;

      var svgNS = 'http://www.w3.org/2000/svg';
      var cleanSvg = document.createElementNS(svgNS, 'svg');
      ['viewBox', 'width', 'height', 'shape-rendering', 'role', 'aria-label'].forEach(function (attr) {
        if (srcSvg.hasAttribute(attr)) {
          cleanSvg.setAttribute(attr, srcSvg.getAttribute(attr));
        }
      });

      Array.prototype.forEach.call(srcSvg.children, function (child) {
        var tag = child.nodeName.toLowerCase();
        if (tag === 'rect') {
          var rect = document.createElementNS(svgNS, 'rect');
          ['width', 'height', 'fill', 'x', 'y'].forEach(function (a) {
            if (child.hasAttribute(a)) rect.setAttribute(a, child.getAttribute(a));
          });
          cleanSvg.appendChild(rect);
        } else if (tag === 'path') {
          var path = document.createElementNS(svgNS, 'path');
          ['d', 'fill'].forEach(function (a) {
            if (child.hasAttribute(a)) path.setAttribute(a, child.getAttribute(a));
          });
          cleanSvg.appendChild(path);
        }
      });

      container.appendChild(cleanSvg);
    } catch (e) {}
  }

  // 1. RSVP Ticket Registration Form (General Admission)
  document.querySelectorAll('.flexevtl-reg-form').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var btn = form.querySelector('button[type="submit"]');
      var out = form.parentElement.querySelector('.flexevtl-reg-output');
      if (!out) return;

      var fd = new FormData(form);
      fd.append('action', 'flexevtl_register');
      fd.append('nonce', cfg.nonce);

      if (btn) btn.disabled = true;
      out.textContent = t('generating', 'Generating cryptographic QR ticket pass...');

      fetch(cfg.ajaxUrl, { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (btn) btn.disabled = false;
          if (!res || !res.success) {
            out.textContent = '';
            var errDiv = document.createElement('div');
            errDiv.className = 'flexevtl-scan-result flexevtl-scan-invalid';
            errDiv.textContent = (res && res.data && res.data.message) ? res.data.message : t('unableToIssue', 'Unable to issue ticket.');
            out.appendChild(errDiv);
            return;
          }

          var d = res.data;
          out.textContent = '';
          var card = document.createElement('div');
          card.className = 'flexevtl-pass-card';

          var left = document.createElement('div');
          var badge = document.createElement('span');
          badge.className = 'flexevtl-badge flexevtl-badge-ok';
          badge.textContent = t('confirmedBadge', 'CONFIRMED E-TICKET');
          left.appendChild(badge);

          var h4 = document.createElement('h4');
          h4.className = 'flexevtl-pass-heading';
          h4.textContent = d.eventTitle + ' \u2014 ' + d.attendeeName;
          left.appendChild(h4);

          var codeP = document.createElement('p');
          codeP.className = 'flexevtl-muted flexevtl-pass-meta';
          codeP.textContent = t('ticketCodeLabel', 'Ticket Code:') + ' ' + d.ticketCode + ' \u2022 ' + t('tierLabel', 'Tier:') + ' ' + d.tierName;
          left.appendChild(codeP);

          var actions = document.createElement('div');
          actions.className = 'flexevtl-pass-actions';

          var pdfBtn = document.createElement('a');
          pdfBtn.className = 'flexevtl-btn';
          pdfBtn.href = d.pdfUrl;
          pdfBtn.target = '_blank';
          pdfBtn.rel = 'noopener';
          pdfBtn.textContent = t('downloadPdf', 'Download Ticket PDF (1/3 A4)');
          actions.appendChild(pdfBtn);

          var icsBtn = document.createElement('a');
          icsBtn.className = 'flexevtl-btn flexevtl-btn-secondary';
          icsBtn.href = d.icsUrl;
          icsBtn.textContent = t('addCalendar', 'Add to Calendar (.ics)');
          actions.appendChild(icsBtn);

          left.appendChild(actions);

          var right = document.createElement('div');
          right.className = 'flexevtl-qr-frame';
          appendSafeQrSvg(right, d.qrSvg);

          card.appendChild(left);
          card.appendChild(right);
          out.appendChild(card);
          form.reset();
        })
        .catch(function () {
          if (btn) btn.disabled = false;
          out.textContent = t('networkError', 'Network error while issuing ticket.');
        });
    });
  });

  // 2. Browser Camera QR Check-in Scanner
  document.querySelectorAll('.flexevtl-scanner-root').forEach(function (root) {
    var pinInput = root.querySelector('.flexevtl-pin-input');
    var eventSelect = root.querySelector('.flexevtl-event-select');
    var startCamBtn = root.querySelector('.flexevtl-start-cam');
    var stopCamBtn = root.querySelector('.flexevtl-stop-cam');
    var photoInput = root.querySelector('.flexevtl-photo-input');
    var manualInput = root.querySelector('.flexevtl-manual-code');
    var manualBtn = root.querySelector('.flexevtl-manual-btn');
    var videoWrap = root.querySelector('.flexevtl-video-wrap');
    var videoEl = root.querySelector('video');
    var canvasEl = document.createElement('canvas');
    var resultBox = root.querySelector('.flexevtl-scanner-status');
    var kpiInEl = root.querySelector('[data-scan-kpi="checked_in"]');

    var stream = null;
    var scanning = false;
    var lastScanned = '';
    var lastScanTime = 0;

    function renderScanResult(ok, title, detail) {
      if (!resultBox) return;
      resultBox.textContent = '';
      var box = document.createElement('div');
      box.className = 'flexevtl-scan-result flexevtl-m-verdict ' + (ok ? 'flexevtl-scan-valid' : 'flexevtl-scan-invalid');

      var strong = document.createElement('div');
      strong.className = 'flexevtl-verdict-title';
      strong.textContent = (ok ? '\u2713 ' : '\u2717 ') + title;

      var sub = document.createElement('div');
      sub.className = 'flexevtl-verdict-detail';
      sub.textContent = detail;

      box.appendChild(strong);
      box.appendChild(sub);
      resultBox.appendChild(box);
    }

    function verifyPayloadOnServer(rawCode) {
      var code = (rawCode || '').trim();
      if (!code) return;
      var pin = pinInput ? pinInput.value.trim() : '';
      if (!pin) {
        renderScanResult(false, t('pinRequiredHdr', 'PIN REQUIRED'), t('pinRequiredMsg', 'Enter the Gate Scanner PIN before scanning tickets.'));
        playTone(false);
        return;
      }

      var fd = new FormData();
      fd.append('action', 'flexevtl_scan');
      fd.append('nonce', cfg.nonce);
      fd.append('pin', pin);
      fd.append('payload', code);
      if (eventSelect) {
        fd.append('event_id', eventSelect.value);
      }

      fetch(cfg.ajaxUrl, { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res && res.success && res.data) {
            playTone(true);
            if (kpiInEl) {
              kpiInEl.textContent = String((parseInt(kpiInEl.textContent || '0', 10) || 0) + 1);
            }
            renderScanResult(
              true,
              t('validPassHdr', 'VALID PASS \u2014 ADMIT ATTENDEE'),
              res.data.attendeeName + ' \u2022 ' + res.data.tierName + ' (' + res.data.ticketCode + ')'
            );
          } else {
            playTone(false);
            var msg = (res && res.data && res.data.message) ? res.data.message : t('invalidFallback', 'Invalid or already scanned ticket.');
            var hdr = (res && res.data && res.data.status === 'already_used') ? t('alreadyUsedHdr', 'STOP \u2014 ALREADY SCANNED') : t('invalidHdr', 'INVALID TICKET');
            renderScanResult(false, hdr, msg);
          }
        })
        .catch(function () {
          renderScanResult(false, t('scanNetHdr', 'NETWORK ERROR'), t('scanNetMsg', 'Unable to reach check-in endpoint.'));
        });
    }

    function stopCamera() {
      scanning = false;
      if (stream) {
        stream.getTracks().forEach(function (track) { track.stop(); });
        stream = null;
      }
      if (videoWrap) videoWrap.classList.add('flexevtl-hidden');
      if (stopCamBtn) stopCamBtn.classList.add('flexevtl-hidden');
      if (startCamBtn) startCamBtn.classList.remove('flexevtl-hidden');
    }

    function tickFrame() {
      if (!scanning || !videoEl) return;
      if (videoEl.readyState === videoEl.HAVE_ENOUGH_DATA) {
        var w = videoEl.videoWidth;
        var h = videoEl.videoHeight;
        if (w > 0 && h > 0) {
          canvasEl.width = w;
          canvasEl.height = h;
          var ctx = canvasEl.getContext('2d', { willReadFrequently: true });
          ctx.drawImage(videoEl, 0, 0, w, h);
          if (typeof window.jsQR === 'function') {
            var imgData = ctx.getImageData(0, 0, w, h);
            var qr = window.jsQR(imgData.data, imgData.width, imgData.height, { inversionAttempts: 'dontInvert' });
            if (qr && qr.data) {
              var now = Date.now();
              if (qr.data !== lastScanned || (now - lastScanTime) > 3500) {
                lastScanned = qr.data;
                lastScanTime = now;
                verifyPayloadOnServer(qr.data);
              }
            }
          }
        }
      }
      requestAnimationFrame(tickFrame);
    }

    if (startCamBtn) {
      startCamBtn.addEventListener('click', function () {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
          renderScanResult(false, t('camUnavailHdr', 'CAMERA API UNAVAILABLE'), t('camUnavailMsg', 'Use the Photo Scan button or enter the ticket code manually below.'));
          return;
        }
        navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false })
          .then(function (s) {
            stream = s;
            videoEl.srcObject = s;
            videoEl.setAttribute('playsinline', 'true');
            videoEl.play();
            scanning = true;
            if (videoWrap) videoWrap.classList.remove('flexevtl-hidden');
            if (startCamBtn) startCamBtn.classList.add('flexevtl-hidden');
            if (stopCamBtn) stopCamBtn.classList.remove('flexevtl-hidden');
            requestAnimationFrame(tickFrame);
          })
          .catch(function () {
            renderScanResult(false, t('camDeniedHdr', 'CAMERA PERMISSION DENIED'), t('camDeniedMsg', 'Allow camera access in your browser or use Photo / Manual Check-in below.'));
          });
      });
    }

    if (stopCamBtn) {
      stopCamBtn.addEventListener('click', stopCamera);
    }

    if (photoInput) {
      photoInput.addEventListener('change', function () {
        var file = photoInput.files && photoInput.files[0];
        if (!file) return;
        var objUrl = URL.createObjectURL(file);
        var img = new Image();
        img.onload = function () {
          URL.revokeObjectURL(objUrl);
          canvasEl.width = img.width;
          canvasEl.height = img.height;
          var ctx = canvasEl.getContext('2d');
          ctx.drawImage(img, 0, 0);
          if (typeof window.jsQR === 'function') {
            var data = ctx.getImageData(0, 0, img.width, img.height);
            var qr = window.jsQR(data.data, data.width, data.height);
            if (qr && qr.data) {
              verifyPayloadOnServer(qr.data);
            } else {
              renderScanResult(false, t('noQrHdr', 'NO QR DETECTED'), t('noQrMsg', 'Could not read a QR code from that photo. Move closer or type the ticket code.'));
            }
          }
        };
        img.onerror = function () {
          URL.revokeObjectURL(objUrl);
        };
        img.src = objUrl;
      });
    }

    if (manualBtn && manualInput) {
      manualBtn.addEventListener('click', function () {
        verifyPayloadOnServer(manualInput.value);
      });
      manualInput.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') {
          ev.preventDefault();
          verifyPayloadOnServer(manualInput.value);
        }
      });
    }
  });
})();
