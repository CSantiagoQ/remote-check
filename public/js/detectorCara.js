export function iniciarDetector(video, { onDetect, onNoDetect }) {

    const opciones = new faceapi.TinyFaceDetectorOptions({
        inputSize: 320,
        scoreThreshold: 0.5
    });

    let framesSinRostro = 0;

    async function loop() {

        if (!video.videoWidth) {
            requestAnimationFrame(loop);
            return;
        }

        const deteccion = await faceapi
            .detectSingleFace(video, opciones)
            .withFaceLandmarks()
            .withFaceDescriptor();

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

        requestAnimationFrame(loop);
    }

    loop();
}