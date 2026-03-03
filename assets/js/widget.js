(function () {
  function highlightChange(el, isUp) {
    var cls = isUp ? 'qtf-val-up' : 'qtf-val-down';
    el.classList.add(cls);
    setTimeout(function () { el.classList.remove(cls); }, 1000);
  }
  function fmt(symbol, value) {
    if (value === null || value === undefined) return '—';
    var n = Number(value);
    if (!isFinite(n)) return '—';
    if (symbol === 'USDJPY') return n.toFixed(3);
    if (symbol === 'US30') return n.toFixed(1);
    if (symbol === 'XAUUSD') return n.toFixed(2);
    return n.toFixed(5);
  }
  function fmtSpread(value) {
    if (value === null || value === undefined) return '—';
    var n = Number(value);
    return isFinite(n) ? n.toFixed(2) : '—';
  }
  function updateFooter(widget, updatedAt, source) {
    var footer = widget.querySelector('.qtf-spreads-footer');
    if (!footer || !updatedAt) return;
    var diffSec = Math.max(0, Math.floor(Date.now() / 1000) - Number(updatedAt));
    var mins = Math.floor(diffSec / 60);
    if (mins <= 0) {
      footer.textContent = source === 'stale' ? 'Last updated less than a minute ago (stale cache).' : 'Updated just now.';
      return;
    }
    footer.textContent = source === 'stale' ? ('Last updated ' + mins + ' min ago (stale cache).') : ('Updated ' + mins + ' min ago.');
  }
  function applyData(widget, payload) {
    if (!payload || !payload.available || !payload.symbols) return;
    Object.keys(payload.symbols).forEach(function (code) {
      var row = payload.symbols[code] || {};
      var tr = Array.prototype.find.call(widget.querySelectorAll('tbody tr'), function (el) {
        var cell = el.querySelector('.qtf-symbol-code');
        return cell && cell.textContent.trim() === code;
      });
      if (!tr) return;
      var tds = tr.querySelectorAll('td');
      var failed = row.status === 'failed';
      tr.classList.toggle('is-failed', failed);

      var bidCell = tds[1];
      var askCell = tds[2];
      var spreadCell = tds[3];

      var newBid = failed ? '—' : fmt(code, row.bid);
      var newAsk = failed ? '—' : fmt(code, row.ask);
      var newSpread = failed ? '—' : fmtSpread(row.spread_pips);

      if (!failed && bidCell.textContent !== '—' && bidCell.textContent !== newBid) {
        highlightChange(bidCell, Number(bidCell.textContent) < Number(newBid));
      }
      if (!failed && askCell.textContent !== '—' && askCell.textContent !== newAsk) {
        highlightChange(askCell, Number(askCell.textContent) < Number(newAsk));
      }

      bidCell.textContent = newBid;
      askCell.textContent = newAsk;
      spreadCell.textContent = newSpread;
    });
    var liveBadge = widget.querySelector('.qtf-badge-ok, .qtf-badge-warn');
    if (liveBadge) {
      if (payload.source === 'stale') {
        liveBadge.className = 'qtf-badge qtf-badge-warn';
        liveBadge.textContent = 'Stale';
      } else {
        liveBadge.className = 'qtf-badge qtf-badge-ok';
        liveBadge.textContent = 'Live';
      }
    }
    updateFooter(widget, payload.updated_at, payload.source || 'fresh');
  }
  function poll() {
    if (!window.QTFSpreads || !QTFSpreads.restUrl) return;
    var widgets = document.querySelectorAll('[data-qtf-spreads-widget="1"]');
    if (!widgets.length) return;
    fetch(QTFSpreads.restUrl, { credentials: 'same-origin', headers: { 'X-WP-Nonce': QTFSpreads.nonce || '' } })
      .then(function (r) { return r.json(); })
      .then(function (data) { widgets.forEach(function (w) { applyData(w, data); }); })
      .catch(function () { });
  }
  document.addEventListener('DOMContentLoaded', function () {
    poll();
    if (window.QTFSpreads && QTFSpreads.pollMs) {
      setInterval(poll, Number(QTFSpreads.pollMs));
    }
  });
})();
