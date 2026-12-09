(function () {
    function initHelpSearch() {
        var root = document.querySelector('[data-help-search]');
        if (!root) {
            return;
        }

        var input = document.getElementById('helpSearch');
        var status = document.getElementById('helpSearchStatus');
        var noResults = document.querySelector('[data-help-no-results]');
        var clearButtons = Array.prototype.slice.call(root.querySelectorAll('[data-help-clear]'));
        var items = Array.prototype.slice.call(document.querySelectorAll('[data-help-item]'));
        var sections = Array.prototype.slice.call(document.querySelectorAll('[data-help-section]'));
        var total = items.length;

        if (!input || !status || total === 0) {
            return;
        }

        function normalise(value) {
            return String(value || '').toLowerCase().replace(/\s+/g, ' ').trim();
        }

        var itemText = new Map();
        items.forEach(function (item) {
            itemText.set(
                item,
                normalise(
                    (item.getAttribute('data-help-title') || '') +
                        ' ' +
                        (item.getAttribute('data-help-keywords') || '') +
                        ' ' +
                        item.textContent
                )
            );
        });

        function syncAccordion(query, visibleItems) {
            document.querySelectorAll('.help-accordion .accordion-collapse').forEach(function (collapse) {
                var item = collapse.closest('[data-help-item]');
                var shouldOpen = Boolean(query) && item !== null && visibleItems.has(item);
                var button = document.querySelector('[data-bs-target="#' + collapse.id + '"]');

                if (window.bootstrap && window.bootstrap.Collapse) {
                    var instance = window.bootstrap.Collapse.getOrCreateInstance(collapse, { toggle: false });
                    if (shouldOpen) {
                        instance.show();
                    } else {
                        instance.hide();
                    }
                } else {
                    collapse.classList.toggle('show', shouldOpen);
                    if (button) {
                        button.classList.toggle('collapsed', !shouldOpen);
                        button.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
                    }
                }
            });
        }

        function focusFirstMatch() {
            for (var i = 0; i < items.length; i++) {
                var item = items[i];
                if (item.classList.contains('d-none')) {
                    continue;
                }
                var target = item.querySelector('a[href], button');
                if (target) {
                    target.focus();
                    return;
                }
            }
        }

        function applyFilter(rawValue) {
            var raw = String(rawValue || '').trim();
            var query = normalise(raw);
            var visibleItems = new Set();
            var visibleCount = 0;

            items.forEach(function (item) {
                var matches = !query || itemText.get(item).indexOf(query) !== -1;
                item.classList.toggle('d-none', !matches);
                if (matches) {
                    visibleCount += 1;
                    visibleItems.add(item);
                }
            });

            sections.forEach(function (section) {
                var sectionItems = section.querySelectorAll('[data-help-item]');
                var anyVisible = !query || Array.prototype.some.call(sectionItems, function (item) {
                    return visibleItems.has(item);
                });
                section.classList.toggle('d-none', !anyVisible);
            });

            syncAccordion(query, visibleItems);

            if (noResults) {
                var showEmpty = Boolean(query) && visibleCount === 0;
                noResults.hidden = !showEmpty;
                noResults.classList.toggle('d-none', !showEmpty);
            }

            clearButtons.forEach(function (button) {
                button.classList.toggle('d-none', !query);
            });

            if (!query) {
                status.textContent = total + ' help topics available.';
            } else if (visibleCount === 0) {
                status.textContent = 'No help topics match "' + raw + '".';
            } else {
                status.textContent = visibleCount + ' of ' + total + ' help topics match "' + raw + '".';
            }
        }

        function clearSearch(returnFocus) {
            input.value = '';
            applyFilter('');
            if (returnFocus) {
                input.focus();
            }
        }

        input.addEventListener('input', function () {
            applyFilter(input.value);
        });

        input.addEventListener('search', function () {
            applyFilter(input.value);
        });

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && input.value) {
                event.preventDefault();
                clearSearch(true);
            } else if (event.key === 'Enter') {
                event.preventDefault();
                applyFilter(input.value);
                focusFirstMatch();
            }
        });

        clearButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                clearSearch(true);
            });
        });

        document.addEventListener('keydown', function (event) {
            var target = event.target;
            var isTyping = target && (
                target.tagName === 'INPUT' ||
                target.tagName === 'TEXTAREA' ||
                target.tagName === 'SELECT' ||
                target.isContentEditable
            );
            if (event.key === '/' && !isTyping && !event.metaKey && !event.ctrlKey && !event.altKey) {
                event.preventDefault();
                input.focus();
                input.select();
            }
        });

        var form = document.getElementById('helpSearchForm');
        if (form) {
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                applyFilter(input.value);
                focusFirstMatch();
            });
        }

        applyFilter(input.value);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initHelpSearch);
    } else {
        initHelpSearch();
    }
})();
