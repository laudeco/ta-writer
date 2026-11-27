// While a publication runs, the page shows what the run has done so far: the run answers only at its end, so the page polls
// the progress of the document every two seconds. A dry run shows nothing (it writes nothing).
(function () {
    'use strict';

    var match = location.pathname.match(/^\/documents\/([^/]+)\/publish$/);
    if (!match) {
        return;
    }
    var progressUrl = '/documents/' + match[1] + '/publish/progress';
    var timer = null;

    function panel() {
        var box = document.querySelector('[data-progress]');
        if (box) {
            return box;
        }
        var section = document.createElement('section');
        section.className = 'result running';
        section.setAttribute('aria-live', 'polite');
        section.innerHTML = '<h2>Publishing… <span class="pill primary">running</span></h2><ol class="messages" data-progress></ol>';
        var grid = document.querySelector('.publish-grid');
        grid.parentNode.insertBefore(section, grid);

        return section.querySelector('[data-progress]');
    }

    function show(lines) {
        var box = panel();
        box.innerHTML = '';
        lines.forEach(function (line) {
            var item = document.createElement('li');
            item.textContent = line;
            box.appendChild(item);
        });
        box.lastElementChild && box.lastElementChild.scrollIntoView({ block: 'nearest' });
    }

    function poll() {
        fetch(progressUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' })
            .then(function (response) { return response.ok ? response.json() : null; })
            .then(function (state) {
                if (state) {
                    show(state.lines);
                }
            })
            .catch(function () { /* the run answers by itself; a missed poll is retried */ });
    }

    document.querySelectorAll('form[action$="/publish"]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            var button = event.submitter;
            if (!button || button.name === 'dry' || timer !== null) {
                return;
            }
            poll();
            timer = setInterval(poll, 2000);
        });
    });
})();
