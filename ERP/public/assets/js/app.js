document.addEventListener('DOMContentLoaded', () => {
    // Auto-dismiss alerts after 5 seconds
    const alerts = document.querySelectorAll('.alert');
    if (alerts.length > 0) {
        setTimeout(() => {
            alerts.forEach(alert => {
                alert.style.transition = 'opacity 0.5s ease';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    }

    // Global Student Portal Search Bar (/student/search?q=...)
    const searchInput = document.getElementById('globalPortalSearch');
    const searchBox = document.getElementById('globalSearchBox');
    const resultsPane = document.getElementById('globalSearchResults');
    const clearBtn = document.getElementById('globalSearchClear');

    if (searchInput && searchBox && resultsPane) {
        let debounceTimer = null;
        let activeIdx = -1;
        let currentItems = [];
        let abortCtrl = null;

        const escapeHtml = (str) => String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');

        const closeDropdown = () => {
            resultsPane.style.display = 'none';
            searchInput.setAttribute('aria-expanded', 'false');
            activeIdx = -1;
        };

        const openDropdown = () => {
            resultsPane.style.display = 'block';
            searchInput.setAttribute('aria-expanded', 'true');
        };

        const highlightActive = () => {
            const rows = resultsPane.querySelectorAll('.global-search-item');
            rows.forEach((el, idx) => {
                if (idx === activeIdx) {
                    el.classList.add('is-active');
                    el.scrollIntoView({ block: 'nearest' });
                } else {
                    el.classList.remove('is-active');
                }
            });
        };

        const renderResults = (items, query, degraded) => {
            currentItems = Array.isArray(items) ? items : [];
            activeIdx = currentItems.length > 0 ? 0 : -1;

            if (currentItems.length === 0) {
                resultsPane.innerHTML = `<div style="padding: 18px 14px; text-align: center; color: #627467; font-size: 0.82rem;">No matching features or records found for <strong>${escapeHtml(query)}</strong>.</div>`;
                openDropdown();
                return;
            }

            let html = `<div style="padding: 4px 10px 6px 10px; display: flex; justify-content: space-between; align-items: center; font-size: 0.7rem; font-weight: 700; color: #718576; text-transform: uppercase; letter-spacing: 0.4px;">`
                + `<span>${query ? 'Matching Features &amp; Records' : 'Quick Jump to Portal Sections'}</span>`
                + (degraded ? '<span style="color:#b45309;">Partial Catalog</span>' : `<span>${currentItems.length} shown</span>`)
                + `</div>`;

            currentItems.forEach((item, idx) => {
                html += `<a href="${escapeHtml(item.url)}" class="global-search-item${idx === 0 ? ' is-active' : ''}" role="option">`
                    + `<div style="min-width: 0; flex: 1;">`
                    + `<div style="font-size: 0.84rem; font-weight: 700; color: #183324; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(item.title)}</div>`
                    + `<div style="font-size: 0.73rem; color: #627467; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">${escapeHtml(item.subtitle || '')}</div>`
                    + `</div>`
                    + `<span class="global-search-badge">${escapeHtml(item.badge || item.group || 'Go')}</span>`
                    + `</a>`;
            });

            resultsPane.innerHTML = html;
            openDropdown();
        };

        const runSearch = (query) => {
            if (abortCtrl) {
                abortCtrl.abort();
            }
            abortCtrl = new AbortController();

            fetch('/student/search?q=' + encodeURIComponent(query), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: abortCtrl.signal
            })
            .then(r => {
                if (!r.ok) throw new Error('Search HTTP ' + r.status);
                return r.json();
            })
            .then(data => {
                if (data && data.success) {
                    renderResults(data.results || [], query, !!data.degraded);
                }
            })
            .catch(err => {
                if (err.name === 'AbortError') return;
                resultsPane.innerHTML = '<div style="padding: 14px; font-size: 0.8rem; color: #991b1b;">Unable to query search index right now.</div>';
                openDropdown();
            });
        };

        searchInput.addEventListener('focus', () => {
            runSearch(searchInput.value.trim());
        });

        searchInput.addEventListener('input', () => {
            const q = searchInput.value.trim();
            if (clearBtn) clearBtn.style.display = q.length > 0 ? 'inline-block' : 'none';
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => runSearch(q), 160);
        });

        searchInput.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeDropdown();
                searchInput.blur();
                return;
            }
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (currentItems.length > 0) {
                    activeIdx = (activeIdx + 1) % currentItems.length;
                    highlightActive();
                }
                return;
            }
            if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (currentItems.length > 0) {
                    activeIdx = (activeIdx - 1 + currentItems.length) % currentItems.length;
                    highlightActive();
                }
                return;
            }
            if (e.key === 'Enter') {
                const target = currentItems[activeIdx >= 0 ? activeIdx : 0];
                if (target && target.url) {
                    e.preventDefault();
                    window.location.href = target.url;
                }
            }
        });

        if (clearBtn) {
            clearBtn.addEventListener('click', () => {
                searchInput.value = '';
                clearBtn.style.display = 'none';
                searchInput.focus();
                runSearch('');
            });
        }

        document.addEventListener('click', (e) => {
            if (!searchBox.contains(e.target)) {
                closeDropdown();
            }
        });

        // Quick shortcut: "/" or Ctrl/Cmd + K focuses global search
        document.addEventListener('keydown', (e) => {
            const tag = (document.activeElement?.tagName || '').toLowerCase();
            const isEditable = tag === 'input' || tag === 'textarea' || tag === 'select' || document.activeElement?.isContentEditable;
            if ((e.key === '/' && !isEditable) || ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k')) {
                e.preventDefault();
                searchInput.focus();
                searchInput.select();
            }
        });
    }
});
