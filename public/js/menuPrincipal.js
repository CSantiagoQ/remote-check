(function () {
    const menu = document.querySelector('.ui-nav-links');
    const actual = menu?.querySelector('[aria-current="page"]');
    if (!actual) return;

    const posicion = actual.getBoundingClientRect();
    const marco = menu.getBoundingClientRect();
    menu.scrollLeft += posicion.left - marco.left - (marco.width - posicion.width) / 2;
})();
