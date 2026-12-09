// Starts reveal.js on the slides page. The library comes from a CDN: when it is missing, say so and keep a way out.
(function () {
    var status = document.querySelector('[data-slides-status]');
    var root = document.querySelector('[data-slides-root]');

    if (typeof window.Reveal === 'undefined') {
        status.textContent = 'Slides library could not be loaded. Check the network connection, then reload the page.';
        status.setAttribute('role', 'alert');
        status.classList.add('is-error');
        return;
    }

    root.hidden = false;
    status.hidden = true;

    window.Reveal.initialize({
        hash: true,
        history: true,
        slideNumber: 'c/t',
        showSlideNumber: 'all',
        progress: true,
        controls: true,
        center: false,
        width: 1280,
        height: 720,
        margin: 0.04,
        transition: 'slide'
    });
})();
