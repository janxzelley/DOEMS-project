(function () {
    var nav = document.querySelector('.side-nav');
    if (!nav) return;

    var groups = Array.prototype.slice.call(nav.querySelectorAll('.side-group'));

    function setOpen(group, open) {
        group.classList.toggle('open', open);
        var btn = group.querySelector('.side-group-btn');
        if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    groups.forEach(function (group) {
        var btn = group.querySelector('.side-group-btn');
        if (!btn) return;
        btn.setAttribute('aria-expanded', group.classList.contains('open') ? 'true' : 'false');
        btn.addEventListener('click', function () {
            var willOpen = !group.classList.contains('open');
            groups.forEach(function (g) { if (g !== group) setOpen(g, false); });
            setOpen(group, willOpen);
        });
    });

    var KEY = 'doems-side-scroll';
    try {
        var saved = sessionStorage.getItem(KEY);
        if (saved !== null) nav.scrollTop = parseInt(saved, 10) || 0;
    } catch (e) {}

    var active = nav.querySelector('a.active');
    if (active) {
        var top = active.offsetTop, bottom = top + active.offsetHeight;
        if (top < nav.scrollTop || bottom > nav.scrollTop + nav.clientHeight) {
            nav.scrollTop = Math.max(0, top - nav.clientHeight / 2);
        }
    }

    nav.addEventListener('scroll', function () {
        try { sessionStorage.setItem(KEY, String(nav.scrollTop)); } catch (e) {}
    }, { passive: true });
})();
