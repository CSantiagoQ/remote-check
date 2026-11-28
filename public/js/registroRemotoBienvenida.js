document.getElementById('btnComenzar')?.addEventListener('click', () => {
    const config = window.registroRemotoBienvenidaConfig || {};
    if (config.capturaUrl) {
        window.location.href = config.capturaUrl;
    }
});
