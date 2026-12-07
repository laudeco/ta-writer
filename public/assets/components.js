// Components page: the filter of the menu on the left narrows its list to the names that contain what is typed.
(function () {
    'use strict';

    var input = document.querySelector('[data-component-filter]');
    if (!input) {
        return;
    }
    var links = document.querySelectorAll('[data-component-link]');

    input.addEventListener('input', function () {
        var query = input.value.trim().toLowerCase();
        links.forEach(function (item) {
            item.hidden = query !== '' && item.textContent.toLowerCase().indexOf(query) === -1;
        });
    });
})();
