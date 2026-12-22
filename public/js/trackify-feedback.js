(function () {
  'use strict'

  if (window.TrackifyFeedback && window.TrackifyFeedback.loaded) return

  var script = document.currentScript || document.querySelector('script[src*="trackify-feedback"]')
  var data = (script && script.dataset) || {}
  var apiBase = (data.api || (script ? new URL(script.src, location.href).origin : '')).replace(/\/+$/, '')
  var defaultKey = data.key || ''

  var DEFAULTS = {
    title: 'Send us feedback',
    greeting: 'Hi! Tell us what you think. We read every message.',
    button_label: 'Feedback',
    color: '#7367F0',
    position: 'right',
    require_email: false,
    success_message: 'Thank you! Your feedback has been sent.',
  }

  var VISITOR_KEY = 'trackify_feedback_visitor'

  function visitorId() {
    try {
      var id = localStorage.getItem(VISITOR_KEY)
      if (!id) {
        id = (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(16).slice(2))
        localStorage.setItem(VISITOR_KEY, id)
      }
      return id
    } catch (e) {
      return null
    }
  }

  function clientContext() {
    var nav = navigator
    var conn = nav.connection || {}
    return {
      app: 'web',
      page_url: location.href,
      page_title: document.title,
      referrer: document.referrer || null,
      language: nav.language || null,
      languages: (nav.languages || []).slice(0, 5),
      timezone: (Intl.DateTimeFormat().resolvedOptions() || {}).timeZone || null,
      screen: screen.width + 'x' + screen.height,
      viewport: innerWidth + 'x' + innerHeight,
      pixel_ratio: window.devicePixelRatio || 1,
      color_scheme: matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light',
      platform: (nav.userAgentData && nav.userAgentData.platform) || nav.platform || null,
      touch: 'ontouchstart' in window || nav.maxTouchPoints > 0,
      cookies_enabled: nav.cookieEnabled,
      do_not_track: nav.doNotTrack === '1' || window.doNotTrack === '1',
      connection: conn.effectiveType || null,
      visitor_id: visitorId(),
    }
  }

  function settingsFromDataset(ds) {
    var s = {}
    if (ds.title) s.title = ds.title
    if (ds.greeting) s.greeting = ds.greeting
    if (ds.buttonLabel) s.button_label = ds.buttonLabel
    if (ds.color) s.color = ds.color
    if (ds.position) s.position = ds.position
    if (ds.requireEmail) s.require_email = ds.requireEmail === 'true'
    if (ds.success) s.success_message = ds.success
    return s
  }

  function assign(target) {
    for (var i = 1; i < arguments.length; i++) {
      var src = arguments[i] || {}
      for (var k in src) if (src[k] !== undefined && src[k] !== null && src[k] !== '') target[k] = src[k]
    }
    return target
  }

  var configCache = {}
  function loadConfig(key) {
    if (!configCache[key]) {
      configCache[key] = fetch(apiBase + '/api/feedbacks/v1/public/' + encodeURIComponent(key) + '/config', { headers: { Accept: 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : {} })
        .then(function (j) { return j.data || {} })
        .catch(function () { return {} })
    }
    return configCache[key]
  }

  function submit(key, payload) {
    return fetch(apiBase + '/api/feedbacks/v1/public/' + encodeURIComponent(key), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body: JSON.stringify(payload),
    }).then(function (r) {
      return r.json().catch(function () { return {} }).then(function (body) {
        if (r.ok) return body
        var err = new Error(body.message || 'Something went wrong. Please try again.')
        err.fields = body.errors || {}
        throw err
      })
    })
  }

  var STYLES = [
    ':host{all:initial}',
    '*{box-sizing:border-box;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}',
    '.launcher{position:fixed;bottom:20px;z-index:2147483000;display:flex;align-items:center;gap:8px;border:0;border-radius:999px;padding:12px 18px;color:#fff;font-size:14px;font-weight:600;cursor:pointer;box-shadow:0 6px 20px rgba(0,0,0,.2);transition:transform .15s}',
    '.launcher:hover{transform:translateY(-2px)}',
    '.launcher svg{width:20px;height:20px;fill:currentColor}',
    '.panel{position:fixed;bottom:84px;z-index:2147483001;width:360px;max-width:calc(100vw - 32px);max-height:calc(100vh - 110px);display:flex;flex-direction:column;background:#fff;color:#2f2b3d;border-radius:16px;box-shadow:0 12px 40px rgba(0,0,0,.22);overflow:hidden;opacity:0;transform:translateY(12px) scale(.98);pointer-events:none;transition:opacity .18s,transform .18s}',
    '.panel.open{opacity:1;transform:none;pointer-events:auto}',
    '.left{left:20px}.right{right:20px}',
    '.inline{position:static;width:100%;max-width:none;max-height:none;opacity:1;transform:none;pointer-events:auto;box-shadow:0 2px 10px rgba(0,0,0,.08);border:1px solid #e6e6ea}',
    '.head{padding:16px 18px;color:#fff;display:flex;align-items:center;justify-content:space-between}',
    '.head h2{margin:0;font-size:16px;font-weight:600}',
    '.close{background:transparent;border:0;color:#fff;font-size:22px;line-height:1;cursor:pointer;opacity:.85}',
    '.body{padding:16px 18px;overflow:auto;display:flex;flex-direction:column;gap:10px}',
    '.bubble{align-self:flex-start;background:#f2f1f6;border-radius:4px 14px 14px 14px;padding:10px 12px;font-size:14px;line-height:1.45;max-width:90%}',
    '.bubble.me{align-self:flex-end;color:#fff;border-radius:14px 4px 14px 14px;white-space:pre-wrap}',
    'form{display:flex;flex-direction:column;gap:8px}',
    '.row{display:flex;gap:8px}.row input{flex:1;min-width:0}',
    'input,textarea{width:100%;border:1px solid #d9d8de;border-radius:10px;padding:10px 12px;font-size:14px;color:#2f2b3d;background:#fff;outline:none}',
    'input:focus,textarea:focus{border-color:var(--tf-color)}',
    'textarea{min-height:96px;resize:vertical}',
    '.hp{position:absolute;left:-9999px;width:1px;height:1px;opacity:0}',
    '.send{border:0;border-radius:10px;padding:11px 14px;color:#fff;font-size:14px;font-weight:600;cursor:pointer}',
    '.send:disabled{opacity:.6;cursor:default}',
    '.error{color:#d93025;font-size:12px}',
    // Popup window (data-mode="modal"): a native <dialog>, so focus stays inside and Esc closes it.
    'dialog{border:0;padding:0;margin:auto;background:transparent;width:440px;max-width:calc(100vw - 32px);max-height:calc(100vh - 48px);overflow:visible}',
    'dialog::backdrop{background:rgba(15,23,42,.85);-webkit-backdrop-filter:blur(8px);backdrop-filter:blur(8px)}',
    'dialog .panel{max-height:calc(100vh - 48px);border:0;box-shadow:0 20px 60px rgba(0,0,0,.35)}',
    'button:focus-visible{outline:2px solid var(--tf-color);outline-offset:2px}.head button:focus-visible{outline-color:#fff}',
    // Dark theme: a quiet slate card. The site's colour is only an accent (icon, focus, Send, own message).
    '.dark{background:#1e293b;color:#e2e8f0;border:1px solid rgba(255,255,255,.1)!important;box-shadow:0 25px 50px -12px rgba(0,0,0,.5)!important}',
    '.dark .head{background:transparent!important;padding:16px 22px;border-bottom:1px solid rgba(255,255,255,.08)}',
    '.dark .head h2{display:flex;align-items:center;gap:8px}',
    '.dark .head h2 svg{width:18px;height:18px;fill:none;stroke:var(--tf-color);stroke:color-mix(in srgb,var(--tf-color) 75%,#fff);stroke-width:2;stroke-linejoin:round}',
    '.dark .close{color:#94a3b8;opacity:1}.dark .close:hover{color:#fff}',
    '.dark .body{padding:20px 22px;gap:14px}',
    '.dark .bubble{max-width:100%;padding:0;background:transparent;border-radius:0;color:#94a3b8;font-size:13px;line-height:1.5}',
    '.dark .bubble.me{max-width:90%;padding:10px 14px;border-radius:10px;color:#e2e8f0;background:rgba(15,23,42,.6)!important;border:1px solid var(--tf-color)}',
    '.dark form{gap:10px}.dark .row{gap:10px}',
    '.dark input,.dark textarea{background:#0f172a;border-color:rgba(255,255,255,.2);border-radius:8px;color:#fff;font-size:13.5px}',
    '.dark input::placeholder,.dark textarea::placeholder{color:#94a3b8}',
    '.dark input:focus,.dark textarea:focus{border-color:var(--tf-color);border-color:color-mix(in srgb,var(--tf-color) 75%,#fff)}',
    '.dark .send{align-self:flex-end;padding:8px 18px;border-radius:8px;font-size:13.5px;transition:filter .2s}.dark .send:hover:not(:disabled){filter:brightness(.88)}',
    '.dark .error{color:#fca5a5}',
    '@media (max-width:767px){.dark input,.dark textarea{font-size:16px}.dark .send{align-self:stretch;padding:11px}}',
    '.foot{font-size:11px;color:#8a8796;text-align:center;padding:0 0 10px}',
  ].join('')

  var ICON = '<svg viewBox="0 0 24 24"><path d="M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H8l-4 4V6a2 2 0 0 1 2-2z"/></svg>'

  function el(tag, attrs, html) {
    var e = document.createElement(tag)
    for (var k in attrs || {}) e.setAttribute(k, attrs[k])
    if (html !== undefined) e.innerHTML = html
    return e
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c] })
  }

  function buildForm(key, settings, panel, onSent) {
    var color = settings.color
    var body = el('div', { class: 'body' })
    body.appendChild(el('div', { class: 'bubble' }, escapeHtml(settings.greeting)))

    var form = el('form', { novalidate: '' })
    form.innerHTML =
      '<div class="row"><input name="name" aria-label="Name (optional)" placeholder="Name (optional)" maxlength="120" autocomplete="name">' +
      '<input name="email" type="email" aria-label="Email" placeholder="Email' + (settings.require_email ? '' : ' (optional)') + '" maxlength="190" autocomplete="email"></div>' +
      '<textarea name="message" aria-label="Your feedback" placeholder="Type your feedback…" maxlength="5000" required></textarea>' +
      '<input class="hp" name="_hp" tabindex="-1" autocomplete="off" aria-hidden="true">' +
      '<div class="error" role="alert" hidden></div>' +
      '<button class="send" type="submit" style="background:' + color + '">Send</button>'
    body.appendChild(form)
    panel.appendChild(body)

    var errorBox = form.querySelector('.error')
    var button = form.querySelector('.send')

    form.addEventListener('submit', function (ev) {
      ev.preventDefault()
      var fd = new FormData(form)
      var message = String(fd.get('message') || '').trim()
      var email = String(fd.get('email') || '').trim()
      errorBox.hidden = true
      if (!message) { errorBox.textContent = 'Please write a message.'; errorBox.hidden = false; return }
      if (settings.require_email && !email) { errorBox.textContent = 'Please add your email.'; errorBox.hidden = false; return }

      button.disabled = true
      button.textContent = 'Sending…'
      submit(key, {
        name: String(fd.get('name') || '').trim() || null,
        email: email || null,
        message: message,
        _hp: fd.get('_hp') || '',
        context: clientContext(),
      }).then(function () {
        form.remove()
        var mine = el('div', { class: 'bubble me', style: 'background:' + color })
        mine.textContent = message
        body.appendChild(mine)
        body.appendChild(el('div', { class: 'bubble', role: 'status' }, escapeHtml(settings.success_message)))
        if (onSent) onSent()
      }).catch(function (err) {
        var first = err.fields && Object.keys(err.fields)[0]
        // fetch() rejects with a TypeError when the server can't be reached at all.
        errorBox.textContent = first ? err.fields[first][0]
          : err instanceof TypeError ? 'Could not reach the server. Your message is still here, please try again.' : err.message
        errorBox.hidden = false
        button.disabled = false
        button.textContent = 'Send'
      })
    })

    return form
  }

  function mountShadow(host) {
    var root = host.attachShadow ? host.attachShadow({ mode: 'open' }) : host
    root.appendChild(el('style', {}, STYLES))
    // Typing in the form must not trigger the page's own shortcuts or paste handlers.
    ;['keydown', 'keypress', 'keyup', 'paste'].forEach(function (type) {
      host.addEventListener(type, function (ev) { ev.stopPropagation() })
    })
    return root
  }

  var bubbles = []
  var openWhenReady = false

  function createHead(settings) {
    var head = el('div', { class: 'head', style: 'background:' + settings.color })
    head.innerHTML = '<h2>' + escapeHtml(settings.title) + '</h2><button class="close" type="button" aria-label="Close">×</button>'
    return head
  }

  // Builds the form on first open, and again on the first open after a message was sent.
  function formKeeper(key, settings, panel) {
    var state = ''
    return function () {
      if (state === 'ready') return
      var old = panel.querySelector('.body')
      if (old) old.remove()
      state = 'ready'
      buildForm(key, settings, panel, function () { state = 'sent' })
    }
  }

  function createModal(key, settings) {
    var host = el('div', { 'data-trackify-feedback-widget': '' })
    document.body.appendChild(host)
    var root = mountShadow(host)
    var dialog = el('dialog', { 'aria-label': settings.title })
    var panel = el('div', { class: 'panel inline' + (data.theme === 'dark' ? ' dark' : '') })
    panel.style.setProperty('--tf-color', settings.color)
    var head = createHead(settings)
    if (data.theme === 'dark') head.querySelector('h2').insertAdjacentHTML('afterbegin', ICON)
    panel.appendChild(head)
    dialog.appendChild(panel)
    root.appendChild(dialog)
    var ensureForm = formKeeper(key, settings, panel)

    function open() {
      if (dialog.open) return
      ensureForm()
      dialog.showModal()
      var ta = panel.querySelector('textarea')
      if (ta) ta.focus()
    }
    function close() { dialog.close() }

    head.querySelector('.close').addEventListener('click', close)
    // Only a press that starts on the backdrop closes, so selecting text and letting go outside doesn't.
    dialog.addEventListener('mousedown', function (ev) { if (ev.target === dialog) { ev.preventDefault(); close() } })

    var api = { key: key, open: open, close: close }
    bubbles.push(api)
    return api
  }

  function createBubble(key, settings, withLauncher) {
    var host = el('div', { 'data-trackify-feedback-widget': '' })
    document.body.appendChild(host)
    var root = mountShadow(host)
    var side = settings.position === 'left' ? 'left' : 'right'

    var panel = el('div', { class: 'panel ' + side, role: 'dialog', 'aria-label': settings.title })
    panel.style.setProperty('--tf-color', settings.color)
    var head = createHead(settings)
    panel.appendChild(head)

    var ensureForm = formKeeper(key, settings, panel)
    function open() {
      ensureForm()
      panel.classList.add('open')
      var ta = panel.querySelector('textarea')
      if (ta) setTimeout(function () { ta.focus() }, 50)
    }
    function close() { panel.classList.remove('open') }
    function toggle() { panel.classList.contains('open') ? close() : open() }

    head.querySelector('.close').addEventListener('click', close)
    root.appendChild(panel)

    if (withLauncher) {
      var launcher = el('button', { class: 'launcher ' + side, type: 'button', style: 'background:' + settings.color, 'aria-label': settings.button_label })
      launcher.innerHTML = ICON + '<span>' + escapeHtml(settings.button_label) + '</span>'
      launcher.addEventListener('click', toggle)
      root.appendChild(launcher)
    }

    var api = { key: key, open: open, close: close, toggle: toggle }
    bubbles.push(api)
    return api
  }

  function createInline(target, key, settings) {
    var root = mountShadow(target)
    var panel = el('div', { class: 'panel inline' })
    panel.style.setProperty('--tf-color', settings.color)
    var head = el('div', { class: 'head', style: 'background:' + settings.color }, '<h2>' + escapeHtml(settings.title) + '</h2>')
    panel.appendChild(head)
    buildForm(key, settings, panel)
    root.appendChild(panel)
  }

  function resolve(key, ds) {
    return loadConfig(key).then(function (remote) {
      return assign({}, DEFAULTS, remote, settingsFromDataset(data), settingsFromDataset(ds || {}))
    })
  }

  function init() {
    var inlineTargets = document.querySelectorAll('[data-trackify-feedback]')
    Array.prototype.forEach.call(inlineTargets, function (target) {
      if (target.shadowRoot) return
      var key = target.getAttribute('data-trackify-feedback') || defaultKey
      if (key) resolve(key, target.dataset).then(function (s) { createInline(target, key, s) })
    })

    var mode = data.mode || 'bubble'
    if (!defaultKey || mode === 'inline') return

    resolve(defaultKey).then(function (settings) {
      var bubble = mode === 'modal' ? createModal(defaultKey, settings) : createBubble(defaultKey, settings, mode !== 'trigger')
      if (openWhenReady) bubble.open()
      document.addEventListener('click', function (ev) {
        var trigger = ev.target.closest && ev.target.closest('[data-trackify-feedback-open]')
        if (trigger) { ev.preventDefault(); bubble.open() }
      })
    })
  }

  window.TrackifyFeedback = {
    loaded: true,
    // Safe to call right after the script loads: it opens as soon as the settings have arrived.
    open: function () { bubbles[0] ? bubbles[0].open() : (openWhenReady = true) },
    close: function () { openWhenReady = false; bubbles[0] && bubbles[0].close() },
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init)
  else init()
})()
