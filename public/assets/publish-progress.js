// While a publication runs, the page shows what the run has done so far: the run answers only at its end, so the page polls
// the progress of the document every second. Only the lines of the run started by this submit are shown: the lines of an
// earlier run stay in the file until the new run starts, and a run that writes nothing (a dry run, an export) shows nothing.
(function () {
    'use strict';

    var match = location.pathname.match(/^\/documents\/([^/]+)\/publish$/);
    if (!match) {
        return;
    }
    var progressUrl = '/documents/' + match[1] + '/publish/progress';
    var timer = null;
    var seenRunning = false;

    function panel() {
        var section = document.querySelector('[data-progress-panel]');
        if (section) {
            return section;
        }
        section = document.createElement('section');
        section.className = 'result running';
        section.setAttribute('data-progress-panel', '');
        section.setAttribute('aria-live', 'polite');
        section.innerHTML = '<h2><span data-progress-title>Publication en cours</span> <span class="pill primary" data-progress-state>running</span></h2><ol class="messages" data-progress></ol>';
        var grid = document.querySelector('.publish-grid');
        grid.parentNode.insertBefore(section, grid);

        return section;
    }

    function show(state) {
        var section = panel();
        var box = section.querySelector('[data-progress]');
        box.textContent = '';
        state.lines.forEach(function (line) {
            var item = document.createElement('li');
            item.textContent = line;
            box.appendChild(item);
        });
        section.querySelector('[data-progress-title]').textContent = state.running ? 'Publication en cours' : 'Publication terminée';
        section.querySelector('[data-progress-state]').textContent = state.running ? 'running' : 'done';
        section.className = state.running ? 'result running' : 'result done';
        if (box.lastElementChild) {
            box.lastElementChild.scrollIntoView({ block: 'nearest' });
        }
    }

    function stop() {
        clearInterval(timer);
        timer = null;
    }

    function poll() {
        fetch(progressUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' })
            .then(function (response) { return response.ok ? response.json() : null; })
            .then(function (state) {
                if (!state) {
                    return;
                }
                if (state.running) {
                    seenRunning = true;
                }
                if (!seenRunning) {
                    return;
                }
                show(state);
                if (!state.running) {
                    stop();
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
            seenRunning = false;
            timer = setInterval(poll, 1000);
            poll();
        });
    });
})();
