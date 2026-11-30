(() => {
    const rehearsal = document.querySelector('[data-worker-rehearsal]');
    if (!rehearsal) return;

    const scenes = {
        'off-center': {
            label: 'Rostro desplazado hacia la derecha, parcialmente fuera del óvalo',
            hint: 'Fuera del centro. Mueva el rostro hacia el centro del óvalo.'
        },
        centered: {
            label: 'Rostro centrado, con la frente y la barbilla dentro del óvalo',
            hint: 'Centrado. Mantenga la frente y la barbilla dentro del óvalo.'
        }
    };

    const choices = rehearsal.querySelector('[data-frame-choices]');
    const illustration = rehearsal.querySelector('svg');
    const hint = rehearsal.querySelector('[role="status"]');
    const buttons = choices.querySelectorAll('[data-frame-choice]');

    for (const button of buttons) {
        button.addEventListener('click', () => {
            const scene = button.dataset.frameChoice;
            if (rehearsal.dataset.scene === scene) return;

            rehearsal.dataset.scene = scene;
            illustration.setAttribute('aria-label', scenes[scene].label);
            for (const choice of buttons) {
                choice.setAttribute('aria-pressed', String(choice === button));
            }
            hint.textContent = scenes[scene].hint;
        });
    }

    choices.hidden = false;
})();
