(function () {
    'use strict';
    var root = document.getElementById('dcu-cv');
    if (!root) { return; }
    var dialog = root.querySelector('dialog');
    var input = root.querySelector('#dcu-cv-search');
    var list = root.querySelector('#dcu-cv-list');
    var status = root.querySelector('.dcu-cv-status');
    var form = root.querySelector('form');
    var bar = root.querySelector('.dcu-cv-bar');
    var timer, request = 0, current = -1;

    // Keep the bar from covering the bottom of the page.
    if (bar) {
        var pad = function () {
            document.body.style.paddingBottom = bar.offsetHeight + 'px';
            document.body.style.setProperty('--dcu-cv-bar', bar.offsetHeight + 'px');
        };
        document.body.classList.add('dcu-cv-viewing');
        pad();
        window.addEventListener('resize', pad);
        // The server ends the visit at the time limit. Reload so the page agrees.
        setTimeout(function () { location.reload(); }, (Number(root.dataset.seconds) + 2) * 1000);
    }
    // The back button can restore a page from the other identity.
    window.addEventListener('pageshow', function (e) { if (e.persisted) { location.reload(); } });

    function mark(i) {
        var items = list.children;
        if (!items.length) { current = -1; input.removeAttribute('aria-activedescendant'); return; }
        current = (i + items.length) % items.length;
        Array.prototype.forEach.call(items, function (li, n) { li.setAttribute('aria-selected', n === current ? 'true' : 'false'); });
        input.setAttribute('aria-activedescendant', items[current].id);
        items[current].scrollIntoView({ block: 'nearest' });
    }

    function choose(id) {
        status.textContent = 'Opening...';
        form.elements.member.value = id;
        form.submit();
    }

    function show(rows, term) {
        list.textContent = '';
        rows.forEach(function (r, n) {
            var li = document.createElement('li');
            var sub = document.createElement('span');
            li.id = 'dcu-cv-o' + n;
            li.setAttribute('role', 'option');
            li.textContent = r.name;
            sub.textContent = [r.company, r.email].filter(Boolean).join(' | ');
            li.appendChild(sub);
            li.addEventListener('click', function () { choose(r.id); });
            li.dataset.id = r.id;
            list.appendChild(li);
        });
        if (term.length < 2) {
            status.textContent = rows.length ? 'Recent clients' : 'Type at least 2 letters to search.';
        } else {
            status.textContent = !rows.length ? 'No clients match.' : rows.length >= 25 ? 'Showing the first 25. Keep typing to narrow it down.' : rows.length + (rows.length === 1 ? ' match' : ' matches');
        }
        mark(0);
    }

    function search() {
        var mine = ++request;
        var term = input.value.trim();
        var body = new URLSearchParams({ dcu_cv: 'search', dcu_cv_key: root.dataset.key, term: term });
        fetch(root.dataset.url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: body })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (mine !== request) { return; }
                if (!j.success) { throw new Error(j.data); }
                show(j.data, term);
            })
            .catch(function (e) {
                if (mine !== request) { return; }
                list.textContent = '';
                status.textContent = typeof e.message === 'string' && /session/.test(e.message) ? e.message : 'Search did not work. Reload the page and try again.';
            });
    }

    root.addEventListener('click', function (e) {
        if (e.target.closest('[data-dcu-cv-open]')) { input.value = ''; dialog.showModal(); input.focus(); search(); }
        if (e.target.closest('[data-dcu-cv-close]') || e.target === dialog) { dialog.close(); }
    });
    input.addEventListener('input', function () { clearTimeout(timer); request++; list.textContent = ''; current = -1; status.textContent = 'Searching...'; timer = setTimeout(search, 200); });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); mark(current + 1); }
        if (e.key === 'ArrowUp') { e.preventDefault(); mark(current - 1); }
        if (e.key === 'Enter') { e.preventDefault(); if (current > -1 && list.children[current]) { choose(list.children[current].dataset.id); } }
    });
})();
