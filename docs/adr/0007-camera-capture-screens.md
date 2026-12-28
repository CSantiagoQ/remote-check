# 0007. Camera capture screens

- **Date recorded:** 2026-12-28
- **Status:** in effect in the code, except for the gap described below
- **Code:** `public/js/utilidadesCamara.js`, `public/css/procesos-con-Camara.css`, `public/css/checador-ui.css`

## Context

Photo registration or change, in-person verification, verification without the liveness check and link-based registration share the `face-api.js` models, the preview and the oval. The preview must fit on short screens without hiding the instructions or the controls, and must show the same framing that is sent to the server.

## Decision

1. **The models load before the camera is requested.** If they fail to load, the camera is never opened. `prepararCamaraLocal()` applies this order.
2. **The preview and the capture share their proportions.** The preview uses `32 / 57` and the captured image measures 320 × 570 pixels.
3. **The preview gives up height, not the controls.** `--camera-space-reserved` sets aside space for the header and the status, and the preview width is calculated from the remaining height. Each type of screen defines its own value. Self-service reserves more on narrow screens because its navigation wraps.
4. **The oval outline is separate from the background mask.** The mask cuts out the oval, so an outline drawn in the same pseudo-element would be clipped. `::before` holds the background and `::after` holds the outline.
5. **Styling does not change the elements used by the scripts.** The capture scripts locate the video, the overlay, the oval, the instructions and the progress bar by ID or class.

## Known gap

Link-based registration does not follow the first rule: it starts loading the models and requests the camera at the same time, without handling failures. This is a bug, not an accepted exception. It is tracked in [issue #11](https://github.com/CSantiagoQ/remote-check/issues/11).

## Consequences

- Any new screen that uses `face-api.js` must load the models before opening the camera.
- Changing the preview proportions requires changing the capture size as well, and vice versa.
- If the header, the navigation or the status changes height, `--camera-space-reserved` must be reviewed.
- Renaming the IDs or classes of the capture screens requires reviewing their scripts.
