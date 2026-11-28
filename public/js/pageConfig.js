(function () {
    const configElement = document.getElementById('page-config');
    if (!configElement) return;

    try {
        const config = JSON.parse(configElement.textContent || '{}');
        Object.assign(window, config);
        if (config.MODELS_URL) {
            window.MODELS_URL = config.MODELS_URL;
        }
    } catch (error) {
        console.error('No fue posible cargar la configuración de la página.', error);
    }
})();
