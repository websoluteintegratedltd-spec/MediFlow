/*
 * MediFlow records — offline save-in-draft.
 *
 * - While a record form is open, what is typed is autosaved on this device (IndexedDB), encrypted with an
 *   AES-GCM key that is generated in the browser, cannot be exported, and belongs to the signed-in user.
 * - "Save draft" / "Save" go to /records/sync. If the device is offline (or the request fails), the record is
 *   queued on the device and uploaded automatically when the connection returns (online event, every minute,
 *   on page load, or "Upload now").
 * - Each draft carries a client UUID, so an upload that is retried after a dropped connection never creates a
 *   second record. Edits carry the version they started from; the server refuses to overwrite newer changes.
 * - A service worker keeps the app's styles/scripts and the "New record" page so the form opens offline.
 *
 * Progressive enhancement: without this script (or without HTTPS) the forms post normally.
 */
(function () {
  'use strict';
  var me = document.currentScript;
  var USER = me && me.getAttribute('data-user');
  var BASE = (me && me.getAttribute('data-base')) || '';
  if (!USER || !window.indexedDB || !window.crypto || !crypto.subtle || !window.isSecureContext || !window.fetch || !window.FormData) {
    return; // Offline drafts need a secure context (HTTPS or localhost); the normal form still works.
  }

  var DB_NAME = 'mediflow-offline', FIELDS = ['record_type_id', 'patient_no', 'title', 'record_date', 'reference_no', 'details', 'confidentiality'];
  var form = document.querySelector('form[data-offline-form]');
  var panels = Array.prototype.slice.call(document.querySelectorAll('[data-offline-drafts]'));
  var banner = document.querySelector('[data-offline-banner]');
  var statusEl = document.querySelector('[data-autosave-status]');
  var syncing = false, needsSignIn = false;

  // ---------- service worker ----------
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register(BASE + '/sw.js', { scope: BASE + '/' }).catch(function () { /* offline page cache unavailable; drafts still work */ });
  }

  // ---------- storage ----------
  var dbp = null;
  function db() {
    if (dbp) return dbp;
    dbp = new Promise(function (resolve, reject) {
      var req = indexedDB.open(DB_NAME, 1);
      req.onupgradeneeded = function () {
        var d = req.result;
        if (!d.objectStoreNames.contains('keys')) d.createObjectStore('keys', { keyPath: 'user' });
        if (!d.objectStoreNames.contains('drafts')) d.createObjectStore('drafts', { keyPath: 'id' }).createIndex('user', 'user');
      };
      req.onsuccess = function () { resolve(req.result); };
      req.onerror = function () { reject(req.error); };
    });
    return dbp;
  }
  function tx(store, mode, fn) {
    return db().then(function (d) {
      return new Promise(function (resolve, reject) {
        var t = d.transaction(store, mode), s = t.objectStore(store), out;
        var r = fn(s);
        if (r) r.onsuccess = function () { out = r.result; };
        t.oncomplete = function () { resolve(out); };
        t.onerror = function () { reject(t.error); };
        t.onabort = function () { reject(t.error); };
      });
    });
  }
  var keyp = null;
  function key() {
    if (keyp) return keyp;
    keyp = tx('keys', 'readonly', function (s) { return s.get(USER); }).then(function (row) {
      if (row && row.key) return row.key;
      return crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']).then(function (k) {
        return tx('keys', 'readwrite', function (s) { return s.put({ user: USER, key: k }); }).then(function () { return k; });
      });
    });
    return keyp;
  }
  function enc(bytes) {
    return key().then(function (k) {
      var iv = crypto.getRandomValues(new Uint8Array(12));
      return crypto.subtle.encrypt({ name: 'AES-GCM', iv: iv }, k, bytes).then(function (ct) { return { iv: iv, ct: ct }; });
    });
  }
  function dec(box) {
    return key().then(function (k) { return crypto.subtle.decrypt({ name: 'AES-GCM', iv: box.iv }, k, box.ct); });
  }
  var te = new TextEncoder(), td = new TextDecoder();

  function uuid() {
    if (crypto.randomUUID) return crypto.randomUUID();
    var b = crypto.getRandomValues(new Uint8Array(16)); b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
    var h = Array.prototype.map.call(b, function (x) { return (x + 256).toString(16).slice(1); }).join('');
    return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
  }

  /**
   * Save a draft. Stored in the clear: only ids, state and timestamps (no patient data).
   * Encrypted: the form fields (box), file names (filesMeta) and each file's bytes (fileBoxes).
   * files === null keeps the files already stored with the draft (autosave while typing).
   */
  function putDraft(d, fields, files) {
    return enc(te.encode(JSON.stringify({ fields: fields }))).then(function (box) {
      d.box = box;
      if (!files) return null;
      var names = files.map(function (f) { return { name: f.name, type: f.type }; });
      return Promise.all([enc(te.encode(JSON.stringify(names)))].concat(files.map(function (f) { return f.arrayBuffer().then(enc); }))).then(function (boxes) {
        d.filesMeta = boxes.shift(); d.fileBoxes = boxes; d.fileCount = files.length;
      });
    }).then(function () {
      d.user = USER; d.updated = Date.now();
      if (!d.fileBoxes) { d.fileBoxes = []; d.fileCount = 0; }
      return tx('drafts', 'readwrite', function (s) { return s.put(d); });
    });
  }
  function getDraft(id) { return tx('drafts', 'readonly', function (s) { return s.get(id); }); }
  function delDraft(id) { return tx('drafts', 'readwrite', function (s) { return s.delete(id); }); }
  function listDrafts() {
    return tx('drafts', 'readonly', function (s) { return s.index('user').getAll(USER); }).then(function (rows) {
      return (rows || []).sort(function (a, b) { return b.updated - a.updated; });
    });
  }
  /** Decrypt a draft into {fields, files: File[]}. */
  function openDraft(d) {
    return Promise.all([dec(d.box), d.filesMeta ? dec(d.filesMeta) : null].concat((d.fileBoxes || []).map(dec))).then(function (bufs) {
      var meta = JSON.parse(td.decode(bufs[0]));
      var names = bufs[1] ? JSON.parse(td.decode(bufs[1])) : [];
      var files = bufs.slice(2).map(function (b, i) { var m = names[i] || {}; return new File([b], m.name || 'file', { type: m.type || '' }); });
      return { fields: meta.fields || {}, files: files };
    });
  }

  // ---------- upload ----------
  function json(res) {
    var ct = res.headers.get('Content-Type') || '';
    if (ct.indexOf('application/json') === -1) { var e = new Error('signin'); e.signin = true; throw e; }
    return res.json().then(function (body) { return { status: res.status, body: body }; });
  }
  function token() {
    return fetch(BASE + '/records/sync/token', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
      .then(json).then(function (r) {
        if (String(r.body.user) !== String(USER)) { var e = new Error('signin'); e.signin = true; throw e; } // a different person is signed in now
        return r.body.token;
      });
  }
  /** POST one record. Resolves {status, body}; rejects on network failure or when the session has ended. */
  function upload(d, fields, files) {
    return token().then(function (t) {
      var fd = new FormData();
      fd.append('_token', t);
      fd.append('client_uuid', d.id);
      fd.append('intent', d.intent || 'draft');
      if (d.recordId) { fd.append('record_id', d.recordId); fd.append('base_version', d.baseVersion || ''); }
      FIELDS.forEach(function (k) { fd.append(k, fields[k] == null ? '' : fields[k]); });
      files.forEach(function (f) { fd.append('files[]', f, f.name); });
      return fetch(BASE + '/records/sync', { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': t } });
    }).then(json);
  }
  function errorText(body) {
    if (body.errors) return Object.keys(body.errors).map(function (k) { return body.errors[k]; }).join(' ');
    return body.error || 'The server could not save this record.';
  }

  /** Upload every queued draft of this user. Stops quietly when offline. */
  function syncAll(manual) {
    if (syncing) return Promise.resolve();
    if (!navigator.onLine && !manual) { render(); return Promise.resolve(); }
    syncing = true;
    return listDrafts().then(function (rows) {
      // never upload the draft that is open in the form right now — the user is still changing it
      var open = form && form.dataset.localId;
      var queue = rows.filter(function (d) { return d.id !== open && (d.state === 'pending' || (manual && d.state === 'error')); });
      var done = 0;
      return queue.reduce(function (p, d) {
        return p.then(function () {
          return openDraft(d).then(function (o) { return upload(d, o.fields, o.files); }).then(function (r) {
            if (r.status === 200 && r.body.ok) { done++; return delDraft(d.id); }
            d.state = r.status === 409 ? 'conflict' : 'error';
            d.message = errorText(r.body);
            if (r.status === 409) d.serverVersion = r.body.version;
            return tx('drafts', 'readwrite', function (s) { return s.put(d); });
          });
        });
      }, Promise.resolve()).then(function () {
        needsSignIn = false;
        if (done) say(done === 1 ? '1 record saved offline was uploaded.' : done + ' records saved offline were uploaded.');
      });
    }).catch(function (e) {
      if (e && e.signin) needsSignIn = true; // drafts stay queued until the user signs in again
    }).then(function () { syncing = false; render(); });
  }

  // ---------- drafts panel ----------
  var STATE = { editing: ['Not saved yet', 'badge-muted'], pending: ['Waiting to upload', 'badge-warn'], error: ['Needs attention', 'badge-err'], conflict: ['Changed on the server', 'badge-err'] };
  function el(tag, attrs, text) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { n.setAttribute(k, attrs[k]); });
    if (text != null) n.textContent = text;
    return n;
  }
  function openUrl(d) { return BASE + (d.recordId ? '/records/' + d.recordId + '/edit' : '/records/new') + '?local=' + encodeURIComponent(d.id); }
  function render() {
    if (!panels.length) return;
    var online = navigator.onLine;
    listDrafts().then(function (rows) {
      // the draft being edited right now is not listed on its own form
      var current = form && form.dataset.localId;
      rows = rows.filter(function (d) { return d.id !== current; });
      return Promise.all(rows.map(function (d) {
        return openDraft(d).then(function (o) { return { d: d, title: o.fields.title || '(untitled)' }; }, function () { return { d: d, title: '(cannot be read on this device)' }; });
      }));
    }).then(function (items) {
      panels.forEach(function (panel) {
        panel.hidden = items.length === 0;
        var st = panel.querySelector('[data-net-status]');
        if (st) {
          st.textContent = needsSignIn ? 'Sign in again to upload' : (online ? 'Online' : 'Offline');
          st.classList.toggle('is-offline', !online || needsSignIn);
        }
        var ul = panel.querySelector('[data-offline-list]');
        ul.textContent = '';
        items.forEach(function (it) {
          var d = it.d, s = STATE[d.state] || STATE.editing;
          var li = el('li'), info = el('span');
          info.appendChild(el('strong', null, it.title));
          info.appendChild(document.createTextNode(' '));
          info.appendChild(el('span', { class: 'badge ' + s[1] }, s[0]));
          info.appendChild(el('br'));
          info.appendChild(el('span', { class: 'small muted' }, (d.ref ? d.ref + ' · ' : 'New record · ') + 'saved ' + new Date(d.updated).toLocaleString() + (d.fileCount ? ' · ' + d.fileCount + ' file' + (d.fileCount === 1 ? '' : 's') : '')));
          if (d.message) { info.appendChild(el('br')); info.appendChild(el('span', { class: 'small' }, d.message)); }
          var act = el('span', { class: 'draft-actions' });
          act.appendChild(el('a', { class: 'btn btn-ghost btn-sm', href: openUrl(d) }, 'Open'));
          var del = el('button', { class: 'btn btn-ghost btn-sm', type: 'button' }, 'Discard');
          del.addEventListener('click', function () {
            if (window.confirm('Discard "' + it.title + '" from this device? It has not been uploaded and cannot be recovered.')) delDraft(d.id).then(render);
          });
          act.appendChild(del);
          li.appendChild(info); li.appendChild(act);
          ul.appendChild(li);
        });
        var btn = panel.querySelector('[data-offline-sync]');
        if (btn) btn.disabled = !online || !items.some(function (it) { return it.d.state === 'pending' || it.d.state === 'error'; });
      });
    }).catch(function () {});
  }
  panels.forEach(function (p) {
    var b = p.querySelector('[data-offline-sync]');
    if (b) b.addEventListener('click', function () { syncAll(true); });
  });

  function say(msg) { if (statusEl) statusEl.textContent = msg; }
  function net() {
    if (banner) banner.hidden = navigator.onLine;
    if (navigator.onLine) syncAll(false); else render();
  }
  window.addEventListener('online', net);
  window.addEventListener('offline', net);
  setInterval(function () { if (navigator.onLine) syncAll(false); }, 60000);

  // ---------- the record form ----------
  if (form) {
    var fileInput = form.querySelector('input[type="file"]');
    var filesNote = form.querySelector('[data-offline-files]');
    var restoredFiles = [];
    var draft = { id: '', recordId: form.getAttribute('data-record-id') || '', baseVersion: form.getAttribute('data-base-version') || '', ref: form.getAttribute('data-ref') || '', state: 'editing' };
    var params = new URLSearchParams(location.search);
    var dirty = false, timer = null;

    var readFields = function () {
      var out = {};
      FIELDS.forEach(function (k) { var f = form.elements[k]; if (f) out[k] = f.value; });
      return out;
    };
    var chosenFiles = function () {
      var picked = fileInput && fileInput.files ? Array.prototype.slice.call(fileInput.files) : [];
      return picked.length ? picked : restoredFiles;
    };
    var showFiles = function () {
      if (!filesNote) return;
      var picked = fileInput && fileInput.files && fileInput.files.length;
      filesNote.hidden = picked || !restoredFiles.length;
      filesNote.textContent = restoredFiles.length ? 'Kept with this draft: ' + restoredFiles.map(function (f) { return f.name; }).join(', ') + '. Choosing new files replaces them.' : '';
    };
    var autosave = function (withFiles) {
      if (!draft.id) { draft.id = uuid(); form.dataset.localId = draft.id; }
      return putDraft(draft, readFields(), withFiles || !draft.fileBoxes ? chosenFiles() : null).then(function () {
        dirty = false;
        say('Kept on this device ' + new Date().toLocaleTimeString() + '.');
      }).catch(function () { say('Could not keep a copy on this device (browser storage is full or blocked).'); });
    };
    var schedule = function () { dirty = true; clearTimeout(timer); timer = setTimeout(function () { autosave(false); }, 800); };

    form.addEventListener('input', function (e) { if (e.target !== fileInput) schedule(); });
    form.addEventListener('change', function (e) {
      if (e.target === fileInput) { showFiles(); clearTimeout(timer); autosave(true); } else schedule();
    });
    window.addEventListener('pagehide', function () { if (dirty) autosave(false); });

    var clearErrors = function () {
      form.querySelectorAll('[data-js-error]').forEach(function (n) { n.remove(); });
      form.querySelectorAll('[aria-invalid="true"]').forEach(function (n) { n.removeAttribute('aria-invalid'); });
      var box = document.querySelector('[data-offline-errors]'); if (box) box.remove();
    };
    var showErrors = function (errors, generic) {
      clearErrors();
      var first = null, list = [];
      Object.keys(errors || {}).forEach(function (k) {
        var input = form.elements[k] || (k === 'files' ? fileInput : null);
        if (input && input.id) {
          var p = el('p', { class: 'field-error', id: input.id + '-jserror', role: 'alert', 'data-js-error': '' }, errors[k]);
          input.setAttribute('aria-invalid', 'true');
          input.setAttribute('aria-describedby', p.id);
          (input.closest('.field') || input.parentNode).appendChild(p);
          first = first || input;
        } else list.push(errors[k]);
      });
      if (generic || list.length) {
        var box = el('div', { class: 'alert alert-error offline-errors', role: 'alert', 'data-offline-errors': '' });
        box.appendChild(el('div', null, generic || list.join(' ')));
        form.parentNode.insertBefore(box, form);
        first = first || box;
      }
      if (first && first.focus) { if (!first.hasAttribute('tabindex') && first === box) first.setAttribute('tabindex', '-1'); first.focus(); }
    };
    var buttons = Array.prototype.slice.call(form.querySelectorAll('button[type="submit"]'));
    var busy = function (on) { buttons.forEach(function (b) { b.disabled = on; }); form.setAttribute('aria-busy', on ? 'true' : 'false'); };

    var queue = function (why) {
      clearTimeout(timer);
      draft.state = 'pending';
      draft.message = '';
      return putDraft(draft, readFields(), chosenFiles()).then(function () {
        dirty = false;
        clearErrors();
        var msg = why === 'signin'
          ? 'Your session has ended. The record is kept safely on this device and will upload after you sign in again.'
          : 'You are offline. The record is kept safely on this device and will upload automatically when the connection returns.';
        say(msg);
        var box = el('div', { class: 'alert alert-warning offline-errors', role: 'status', 'data-offline-errors': '' });
        box.appendChild(el('div', null, msg));
        form.parentNode.insertBefore(box, form);
        if (why === 'signin') needsSignIn = true;
        // The record is now in the device queue ("Saved on this device"), not in the form: clear the form so the
        // queue can upload it in the background and further typing does not change what was saved.
        form.reset();
        restoredFiles = [];
        draft = { id: '', recordId: form.getAttribute('data-record-id') || '', baseVersion: form.getAttribute('data-base-version') || '', ref: form.getAttribute('data-ref') || '', state: 'editing' };
        delete form.dataset.localId;
        showFiles();
      });
    };

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      clearTimeout(timer);
      var submitter = e.submitter || form.querySelector('button[name="intent"]');
      draft.intent = submitter && submitter.value === 'draft' ? 'draft' : 'final';
      if (!draft.id) { draft.id = uuid(); form.dataset.localId = draft.id; }
      busy(true);
      var fields = readFields(), files = chosenFiles();
      var done;
      if (!navigator.onLine) {
        done = queue('offline');
      } else {
        done = upload(draft, fields, files).then(function (r) {
          if (r.status === 200 && r.body.ok) {
            return delDraft(draft.id).then(function () { dirty = false; clearTimeout(timer); location.assign(r.body.url); });
          }
          // Validation or conflict: keep the work on the device and show what to fix.
          return putDraft(draft, fields, files).then(function () {
            if (r.status === 409) showErrors(null, r.body.error);
            else showErrors(r.body.errors, r.body.errors ? '' : errorText(r.body));
          });
        }, function (err) { return queue(err && err.signin ? 'signin' : 'offline'); });
      }
      done.catch(function () { showErrors(null, 'Could not save on this device or upload. Please keep this page open and try again.'); })
        .then(function () { busy(false); render(); });
    });

    // Open a saved draft (?local=<id>) or offer the newest unsent draft of this record.
    var restore = function (d) {
      return openDraft(d).then(function (o) {
        draft = d;
        if (d.state === 'pending') draft.state = 'editing'; // it is open again: upload only when the user saves
        draft.recordId = form.getAttribute('data-record-id') || d.recordId || '';
        if (form.getAttribute('data-base-version')) draft.baseVersion = form.getAttribute('data-base-version');
        draft.ref = form.getAttribute('data-ref') || d.ref || '';
        form.dataset.localId = d.id;
        FIELDS.forEach(function (k) { var f = form.elements[k]; if (f && o.fields[k] != null) f.value = o.fields[k]; });
        restoredFiles = o.files;
        if (fileInput && o.files.length && window.DataTransfer) {
          try { var dt = new DataTransfer(); o.files.forEach(function (f) { dt.items.add(f); }); fileInput.files = dt.files; restoredFiles = []; } catch (x) { /* older browsers: kept in memory instead */ }
        }
        showFiles();
        if (d.state === 'conflict') showErrors(null, 'This record was changed by someone else after your draft was saved. Your draft is loaded below — compare it with the current record before saving, because saving now replaces their changes.');
        else if (d.state === 'error' && d.message) showErrors(null, d.message);
        say('Draft from ' + new Date(d.updated).toLocaleString() + ' loaded from this device.');
        render();
      }).catch(function () { say('That draft could not be read on this device.'); });
    };
    var wanted = params.get('local');
    listDrafts().then(function (rows) {
      var d = null;
      if (wanted) d = rows.filter(function (x) { return x.id === wanted; })[0];
      else if (draft.recordId) d = rows.filter(function (x) { return String(x.recordId) === String(draft.recordId); })[0];
      if (d) {
        if (wanted || window.confirm('You have unsent changes to this record saved on this device (' + new Date(d.updated).toLocaleString() + '). Load them?')) return restore(d);
      } else if (wanted) {
        say('That draft is no longer on this device — it may already have been uploaded.');
      }
    }).catch(function () {});
  }

  // ---------- signing out ----------
  var logout = document.querySelector('form[data-offline-logout]');
  if (logout) {
    logout.addEventListener('submit', function (e) {
      if (logout.dataset.ok === '1') return;
      e.preventDefault();
      listDrafts().then(function (rows) {
        var n = rows.length;
        if (n && !window.confirm(n + ' record' + (n === 1 ? ' is' : 's are') + ' saved on this device and not yet uploaded. ' +
            (n === 1 ? 'It stays' : 'They stay') + ' encrypted here and will upload the next time you sign in on this device. Sign out now?')) return;
        if (navigator.serviceWorker && navigator.serviceWorker.controller) navigator.serviceWorker.controller.postMessage({ type: 'clear-pages' });
        logout.dataset.ok = '1';
        logout.submit();
      }, function () { logout.dataset.ok = '1'; logout.submit(); });
    });
  }

  if (banner) banner.hidden = navigator.onLine;
  if (navigator.onLine) syncAll(false); else render();
})();
