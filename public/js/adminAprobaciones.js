$(function () {
    const config = window.aprobacionesConfig || {};
    window.csrfHash = config.csrfHash || window.csrfHash;

    var tabla = $('#tablaAprobaciones').DataTable({
        layout: {
            topStart: {
                pageLength: true,
                buttons: [
                    { extend: 'copy', text: '<i class="fa-solid fa-copy"></i> Copiar' },
                    { extend: 'excel', text: '<i class="fa-solid fa-file-excel"></i> Excel' },
                    { extend: 'csv', text: '<i class="fa-solid fa-file-csv"></i> CSV' },
                    { extend: 'pdf', text: '<i class="fa-solid fa-file-pdf"></i> PDF' }
                ]
            },
            topEnd: 'search',
            bottomStart: 'info',
            bottomEnd: 'paging'
        },
        responsive: { details: { type: 'column', target: 0 } },
        pagingType: 'full_numbers',
        serverSide: true,
        processing: true,
        ajax: {
            url: config.datosUrl,
            data: function (d) {
                if (d.order && d.order.length) {
                    d.order = d.order.map(function (item) {
                        var col = parseInt(item.column, 10) - 1;
                        return { column: col < 0 ? 0 : col, dir: item.dir };
                    });
                }
                d.estado = $('#filtroEstado').val();
            }
        },
        columns: [
            { data: null, defaultContent: '', className: 'dtr-control', orderable: false, searchable: false },
            { data: 0, orderable: false, searchable: false, responsivePriority: 1 },
            { data: 1, responsivePriority: 2 },
            { data: 2, responsivePriority: 3 },
            { data: 3, responsivePriority: 4 },
            { data: 4, responsivePriority: 5 },
            { data: 5, responsivePriority: 6 }
        ],
        order: [[5, 'desc']],
        language: {
            url: config.datatablesLangUrl,
            paginate: { first: '\u00AB', previous: '\u2039', next: '\u203A', last: '\u00BB' }
        }
    });

    $('#filtroEstado').on('change', function () {
        tabla.ajax.reload();
    });

    $('#tablaAprobaciones').on('click', '.btn-visualizar', async function () {
        const id = $(this).data('id');
        const row = tabla.row($(this).closest('tr')).data();
        const estado = row[5].trim();
        const imgUrl = `${config.verFotoUrl}/${id}`;

        let html = `<div style="text-align:center;">
            <img src="${imgUrl}" style="max-width:100%; max-height:70vh; border-radius:12px;"/>
        </div>`;

        if (estado === 'pendiente') {
            html += `<div style="margin-top:20px; text-align:center;">
                <button id="btnAprobar" class="swal2-confirm swal2-styled" style="background-color:#539738;">Aprobar</button>
                <button id="btnRechazar" class="swal2-deny swal2-styled" style="background-color:#a4303c;">Rechazar</button>
            </div>`;
        }

        await Swal.fire({
            title: 'Foto para revisión',
            html: html,
            width: '90%',
            showConfirmButton: false,
            showCloseButton: true,
            didOpen: () => {
                if (estado !== 'pendiente') return;

                const btnAprobar = Swal.getHtmlContainer().querySelector('#btnAprobar');
                const btnRechazar = Swal.getHtmlContainer().querySelector('#btnRechazar');

                btnAprobar?.addEventListener('click', async function () {
                    const confirmacion = await Swal.fire({
                        title: '¿Aprobar foto?',
                        text: 'Se verificará a la persona trabajadora en el periodo actual.',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Sí, aprobar',
                        cancelButtonText: 'Cancelar'
                    });
                    if (confirmacion.isConfirmed) {
                        $.post(`${config.aprobarUrl}/${id}`, { [config.csrfTokenName]: window.csrfHash }, function (data) {
                            if (data.csrf_token) window.csrfHash = data.csrf_token;
                            if (data.success) {
                                Swal.fire('Aprobada', data.message, 'success');
                                tabla.ajax.reload();
                            } else {
                                Swal.fire('Error', data.message, 'error');
                            }
                        }).fail(() => Swal.fire('Error', 'Error de conexión', 'error'));
                    }
                });

                btnRechazar?.addEventListener('click', async function () {
                    const { value: motivo } = await Swal.fire({
                        title: 'Rechazar foto',
                        input: 'text',
                        inputLabel: 'Motivo del rechazo (opcional)',
                        inputPlaceholder: 'Escriba el motivo...',
                        showCancelButton: true,
                        confirmButtonText: 'Rechazar',
                        cancelButtonText: 'Cancelar'
                    });
                    if (motivo !== undefined) {
                        $.post(`${config.rechazarUrl}/${id}`, {
                            [config.csrfTokenName]: window.csrfHash,
                            motivo: motivo
                        }, function (data) {
                            if (data.csrf_token) window.csrfHash = data.csrf_token;
                            if (data.success) {
                                Swal.fire('Rechazada', data.message, 'success');
                                tabla.ajax.reload();
                            } else {
                                Swal.fire('Error', data.message, 'error');
                            }
                        }).fail(() => Swal.fire('Error', 'Error de conexión', 'error'));
                    }
                });
            }
        });
    });
});
