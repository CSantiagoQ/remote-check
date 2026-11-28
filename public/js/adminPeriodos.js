$(function () {
    const config = window.periodosConfig || {};
    window.csrfHash = config.csrfHash || window.csrfHash;

    $('#formAbrirPeriodo').on('submit', async function (e) {
        e.preventDefault();

        const confirmacion = $('#confirmacion').val().trim();
        const esperado = config.confirmacionEsperada || '';
        if (confirmacion !== esperado) {
            Swal.fire('Confirmación inválida', 'Debe escribir exactamente: ' + esperado, 'warning');
            return;
        }

        const respuesta = await Swal.fire({
            title: '¿Abrir nuevo periodo?',
            text: 'Esta acción reiniciará la verificación de todo el personal y hará que caduquen los tokens activos del periodo anterior.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, abrir periodo',
            cancelButtonText: 'Cancelar'
        });

        if (!respuesta.isConfirmed) return;

        $.post(config.abrirUrl, {
            fecha_inicio: $('#fecha_inicio').val(),
            fecha_fin: $('#fecha_fin').val(),
            confirmacion: confirmacion,
            [config.csrfTokenName]: window.csrfHash
        }, function (data) {
            if (data.csrf_token) window.csrfHash = data.csrf_token;
            if (data.success) {
                Swal.fire('Periodo abierto', data.message, 'success').then(() => window.location.reload());
            } else {
                Swal.fire('No fue posible abrir el periodo', data.message, 'error');
            }
        }).fail(function () {
            Swal.fire('Error', 'Error de conexión', 'error');
        });
    });
});
