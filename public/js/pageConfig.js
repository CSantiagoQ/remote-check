(function () {
    const configElement = document.getElementById('page-config');
    if (!configElement) return;

    try {
        const config = JSON.parse(configElement.textContent || '{}');
        Object.assign(window, config);
    } catch (error) {
        console.error('No fue posible cargar la configuración de la página.', error);
    }
})();
