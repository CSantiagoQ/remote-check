<section class="worker-welcome__frame" data-worker-rehearsal data-scene="off-center" aria-labelledby="worker-rehearsal-title">
    <div class="worker-welcome__illustration">
        <svg viewBox="0 0 360 276" role="img" aria-label="Rostro desplazado hacia la derecha, parcialmente fuera del óvalo" xmlns="http://www.w3.org/2000/svg">
            <defs>
                <radialGradient id="worker-frame-light" cx="50%" cy="44%" r="55%">
                    <stop stop-color="var(--worker-frame-glow)"/>
                    <stop offset="1" stop-color="var(--worker-frame-edge)"/>
                </radialGradient>
            </defs>
            <path fill="url(#worker-frame-light)" d="M0 0h360v276H0z"/>
            <path d="M120 0v276M240 0v276M0 92h360M0 184h360" stroke="#fff" opacity=".12"/>
            <path d="M50 50V37a5 5 0 0 1 5-5h13m224 0h13a5 5 0 0 1 5 5v13m0 176v13a5 5 0 0 1-5 5h-13m-224 0H55a5 5 0 0 1-5-5v-13" fill="none" stroke="var(--worker-frame-muted)" opacity=".56" stroke-width="1.5"/>
            <ellipse cx="180" cy="134" rx="70" ry="91" fill="none" stroke="var(--worker-frame-guide)" stroke-width="1.6" stroke-dasharray="5 5"/>
            <g class="worker-welcome__face" fill="none" stroke="var(--worker-frame-ink)" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M143 126c-3 0-6 3-5 9l3 10c1 4 4 6 8 7m68-26c3 0 6 3 5 9l-3 10c-1 4-4 6-8 7"/>
                <path d="M145 119c-1-24 12-41 35-41 24 0 37 17 35 41l-3 28c-1 12-7 22-17 29-5 4-10 6-15 6s-10-2-15-6c-10-7-16-17-17-29z"/>
                <path d="M145 124c8-5 12-14 13-22 14 12 34 15 57 11m-55 18 9-1m22 0 9 1m-19 4-3 13 5 1m-13 12c6 3 13 3 19 0"/>
                <path d="M164 177v9c0 4-2 6-6 8l-16 8m54-25v9c0 4 2 6 6 8l16 8" opacity=".64"/>
            </g>
        </svg>
    </div>
    <div class="worker-welcome__controls">
        <div class="worker-welcome__frame-heading">
            <h2 id="worker-rehearsal-title">Pruebe el encuadre</h2>
            <span>Sin usar la cámara</span>
        </div>
        <div class="worker-welcome__choices" data-frame-choices role="group" aria-label="Posición del rostro en el ejemplo" hidden>
            <button type="button" data-frame-choice="off-center" aria-pressed="true">Fuera del centro</button>
            <button type="button" data-frame-choice="centered" aria-pressed="false">Centrado</button>
        </div>
        <p class="worker-welcome__hint" role="status">Fuera del centro. Mueva el rostro hacia el centro del óvalo.</p>
    </div>
</section>
