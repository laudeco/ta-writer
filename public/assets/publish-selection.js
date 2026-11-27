// While a dry run or a publication is running, its button says so and cannot be pressed twice (the page reloads when the
// answer comes back). It runs on every publish page, with or without a tree.
(function () {
    'use strict';

    document.querySelectorAll('form[action$="/publish"]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var button = event.submitter;
            if (!button) {
                return;
            }
            // after the browser has read the form: the button still sends its own name and value
            setTimeout(function () {
                button.disabled = true;
                button.textContent = button.getAttribute('data-busy') || 'Publishing…';
            }, 0);
        });
    });
})();

// Choice of the pages to write in a publication. The value sent is the chosen paths (a sub-task is /epics/0/technicalStories/1/
// subtasks/2); an empty value is everything. A chosen node locks its parents: they are written with it, and are shown as such.
(function () {
    'use strict';

    var box = document.querySelector('[data-selection]');
    if (!box) {
        return;
    }
    var hidden = box.querySelector('[data-selection-value]');
    var everything = box.querySelector('[data-selection-all]');
    var nodes = Array.prototype.slice.call(box.querySelectorAll('[data-selection-node]'));
    var byPath = {};
    nodes.forEach(function (node) { byPath[node.getAttribute('data-path')] = node; });
    var chosen = new Set((hidden.value || '').split(',').map(function (p) { return p.trim(); }).filter(function (p) { return p !== ''; }));

    // the parents of a node, from the nearest to the epic
    function ancestors(path) {
        var out = [];
        var node = byPath[path];
        while (node && node.getAttribute('data-parent')) {
            out.push(node.getAttribute('data-parent'));
            node = byPath[node.getAttribute('data-parent')];
        }

        return out;
    }

    function refresh() {
        var parents = new Set();
        chosen.forEach(function (path) {
            ancestors(path).forEach(function (parent) { parents.add(parent); });
        });
        nodes.forEach(function (node) {
            var path = node.getAttribute('data-path');
            var isChosen = chosen.has(path);
            var isParent = parents.has(path) && !isChosen;
            node.checked = isChosen || isParent;
            node.disabled = isParent;
            var state = box.querySelector('[data-selection-state="' + path + '"]');
            if (state) {
                state.textContent = isParent ? 'included as parent' : (isChosen ? 'selected' : '');
            }
        });
        hidden.value = chosen.size > 0 ? Array.from(chosen).join(',') : '';
        everything.checked = chosen.size === 0;
    }

    everything.addEventListener('change', function () {
        if (everything.checked) {
            chosen.clear();
        } else {
            // a choice needs at least one node: until one is checked, everything stays on
            everything.checked = true;
        }
        refresh();
    });

    nodes.forEach(function (node) {
        node.addEventListener('change', function () {
            var path = node.getAttribute('data-path');
            if (node.checked) {
                chosen.add(path);
            } else {
                chosen.delete(path);
            }
            refresh();
        });
    });

    box.querySelectorAll('[data-selection-children]').forEach(function (button) {
        button.addEventListener('click', function () {
            var path = button.getAttribute('data-selection-children');
            Object.keys(byPath).forEach(function (other) {
                if (other === path || other.indexOf(path + '/') === 0) {
                    chosen.add(other);
                }
            });
            refresh();
        });
    });

    refresh();
})();
