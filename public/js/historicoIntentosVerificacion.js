$(function () {
    const config = window.historicoIntentosConfig || {};
    var tabla = $('#tablaHistorial').DataTable({
        layout: {
            topStart: {
                pageLength: true,
                buttons: [
                    { extend: 'copy', text: '<i class="fa-solid fa-copy" aria-hidden="true"></i> Copiar' },
                    { extend: 'excel', text: '<i class="fa-solid fa-file-excel" aria-hidden="true"></i> Excel' },
                    { extend: 'csv', text: '<i class="fa-solid fa-file-csv" aria-hidden="true"></i> CSV' },
                    { extend: 'pdf', text: '<i class="fa-solid fa-file-pdf" aria-hidden="true"></i> PDF' },
                    {
                        text: '<i class="fa-solid fa-filter-circle-xmark" aria-hidden="true"></i> Eliminar filtros',
                        action: function (e, dt) {
                            $('#filtroPeriodo').val('*');
                            dt.search('');
                            dt.ajax.reload();
                        }
                    }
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
        searchDelay: 500,
        ajax: {
            url: config.datosUrl,
            data: function (d) {
                if (d.order && d.order.length) {
                    d.order = d.order.map(function (item) {
                        var column = parseInt(item.column, 10) - 1;
                        return { column: column < 0 ? 0 : column, dir: item.dir };
                    });
                }

                d.periodo_filtro = $('#filtroPeriodo').val();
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
        order: [[4, 'desc']],
        language: {
            url: config.datatablesLangUrl,
            paginate: { first: '\u00AB', previous: '\u2039', next: '\u203A', last: '\u00BB' },
            aria: { paginate: { first: 'Primera', previous: 'Anterior', next: 'Siguiente', last: 'Última' } }
        }
    });

    $('#filtroPeriodo').on('change', function () {
        tabla.ajax.reload();
    });
});

// Manejador de clic para el botón "Ver foto de verificación" en el historial
$(document).on('click', '.ver-foto-btn', function (e) {
    e.preventDefault();

    const foto = $(this).data('foto');
    const periodo = $(this).data('periodo');
    const fecha = $(this).data('fecha');

    if (!foto) {
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: 'No se encontró la imagen de verificación.'
        });
        return;
    }

    Swal.fire({
        title: `Verificación del periodo ${periodo}, En la fecha: ${fecha}`,
        imageUrl: foto,
        imageWidth: 320,
        imageHeight: 570,
        imageAlt: 'Foto de verificación',
        showCloseButton: true,
        showConfirmButton: false
    });
});
