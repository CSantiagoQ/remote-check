const BASE_URL = window.BASE_URL;

function normalizarIdPersona(valor) {
    const id = String(valor ?? '').trim();
    return /^[1-9]\d*$/.test(id) ? id : '';
}

document.addEventListener('DOMContentLoaded', function () {

    const select = document.querySelector('select[name="persona_id"]');
    const img = document.getElementById('previewImagen');
    const IMAGEN_DEFAULT = img.getAttribute('src');

    select.addEventListener('change', function () {

        const id = normalizarIdPersona(this.value);

        if (!id) {
            img.onerror = null;
            img.src = IMAGEN_DEFAULT;
            return;
        }

        const ruta = BASE_URL + "uploads/fotos/" + id + ".png";
        const urlRegistro = BASE_URL + "registro";

        img.onload = function () {
        };

        img.onerror = function () {
            img.onerror = null;
            img.src = IMAGEN_DEFAULT;

            const idActual = normalizarIdPersona(select.value);
            if (!idActual) return;

            const urlRegistro = BASE_URL + "registro/" + idActual;

            Swal.fire({
                title: "Aún no hay una foto registrada",
                text: "Registre la foto ahora",
                icon: "warning",
                showCancelButton: true,
                cancelButtonText: "Cancelar",
                confirmButtonColor: "#3085d6",
                cancelButtonColor: "#d33",
                confirmButtonText: "Ir a registro"
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = urlRegistro;
                }
            });
        };

        img.src = ruta;

    });

});

document.addEventListener('DOMContentLoaded', function () {
    const selectPersona = document.getElementById('selectPersona');
    const preview = document.getElementById('previewImagen');
    const inputNombre = document.getElementById('nombre');
    const inputTelefono = document.getElementById('telefono');
    const inputCorreo = document.getElementById('correo');
    const inputRfc = document.getElementById('rfc');

    if (selectPersona) {
        selectPersona.addEventListener('change', function () {
            const personaId = normalizarIdPersona(this.value);
            if (!personaId) {
                if (inputNombre) inputNombre.value = '';
                if (inputTelefono) inputTelefono.value = '';
                if (inputCorreo) inputCorreo.value = '';
                if (inputRfc) inputRfc.value = '';
                return;
            }

            const url = `${BASE_URL}actualizarDatos/getPersonaData/${personaId}`;

            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        if (inputNombre) inputNombre.value = data.cbennombre;
                        if (inputTelefono) inputTelefono.value = data.benetelefono;
                        if (inputCorreo) inputCorreo.value = data.benecorreo;
                        if (inputRfc) inputRfc.value = data.benerfc;
                        if (preview && data.foto_url) preview.src = data.foto_url;
                    } else {
                        console.error('Error:', data.message);
                    }
                })
                .catch(error => console.error('Error en la petición:', error));
        });
    }
});

// Carga automática si la ruta contiene el ID de la persona
document.addEventListener('DOMContentLoaded', function () {
    const idUrl = normalizarIdPersona(window.currentUserId);
    if (idUrl) {
        const select = document.getElementById('selectPersona');
        if (select) {
            if (select.querySelector(`option[value="${idUrl}"]`)) {
                select.value = idUrl;
                // Dispara el evento change para que se ejecuten los listeners existentes
                select.dispatchEvent(new Event('change'));
            } else {
                console.warn('El ID ' + idUrl + ' no está en el listado de personal.');
            }
        }
    }
});