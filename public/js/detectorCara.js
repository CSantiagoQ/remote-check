export function iniciarDetector(video, { onDetect, onNoDetect }) {

    const opciones = new faceapi.TinyFaceDetectorOptions({
        inputSize: 320,
        scoreThreshold: 0.5
    });

    let framesSinRostro = 0;
    let activo = true;
    let frameId = null;

    async function loop() {
        if (!activo) return;

        if (!video.videoWidth) {
            frameId = requestAnimationFrame(loop);
            return;
        }

        let deteccion;
        try {
            deteccion = await faceapi
                .detectSingleFace(video, opciones)
                .withFaceLandmarks();
        } catch (error) {
            if (!activo) return;
            throw error;
        }
        if (!activo) return;

        if (deteccion) {

            framesSinRostro = 0;

            if (onDetect) {
                onDetect(deteccion);
            }

        } else {

            framesSinRostro++;

            if (framesSinRostro > 8) {
                if (onNoDetect) {
                    onNoDetect();
                }
            }
        }

        if (activo) frameId = requestAnimationFrame(loop);
    }

    void loop();

    return () => {
        activo = false;
        if (frameId !== null) cancelAnimationFrame(frameId);
    };
}