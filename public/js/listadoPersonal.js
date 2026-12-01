$(function () {
    const config = window.listadoPersonalConfig || {};
    window.csrfHash = config.csrfHash || window.csrfHash;

    function debounce(fn, delay) {
        let timer = null;
        return function () {
            const args = arguments;
            clearTimeout(timer);
            timer = setTimeout(() => fn.apply(null, args), delay);
        };
    }

    var tabla = $('#tablaPersonal').DataTable({
        layout: {
            topStart: {
                pageLength: true,
                buttons: [
                    { extend: 'copy', text: '<i class="fa-solid fa-copy" aria-hidden="true"></i> Copiar' },
                    { extend: 'excel', text: '<i class="fa-solid fa-file-excel" aria-hidden="true"></i> Excel' },
                    { extend: 'csv', text: '<i class="fa-solid fa-file-csv" aria-hidden="true"></i> CSV' },
                    { extend: 'pdf', text: '<i class="fa-solid fa-file-pdf" aria-hidden="true"></i> PDF' },
                    {
                        text: '<i class="fa-solid fa-filter-circle-xmark"></i> Eliminar filtros',
                        action: function (e, dt) {
                            $('.col-search').val('');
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
        ajax: {
            url: config.datosUrl,
            data: function (d) {
                if (d.order && d.order.length) {
                    d.order = d.order.map(function (item) {
                        var column = parseInt(item.column, 10) - 1;
                        return { column: column < 0 ? 0 : column, dir: item.dir };
                    });
                }

                d.search_user_id = $('#search_id').val();
                d.search_user_names = $('#search_nombre').val();
                d.search_first_last_name = $('#search_primer_apellido').val();
                d.search_second_last_name = $('#search_segundo_apellido').val();
                d.search_rfc = $('#search_rfc').val();
                d.search_curp = $('#search_curp').val();
                d.search_email = $('#search_correo').val();
            }
        },
        columns: [
            { data: null, defaultContent: '', className: 'dtr-control', orderable: false, searchable: false },
            { data: 0, orderable: false, searchable: false, responsivePriority: 1 },
            { data: 1, responsivePriority: 2 },
            { data: 2, responsivePriority: 3 },
            { data: 3, responsivePriority: 4 },
            { data: 4, responsivePriority: 5 },
            { data: 5, responsivePriority: 6 },
            { data: 6, responsivePriority: 7 },
            { data: 7, responsivePriority: 8 }
        ],
        order: [[2, 'asc']],
        language: {
            url: config.datatablesLangUrl,
            paginate: { first: '\u00AB', previous: '\u2039', next: '\u203A', last: '\u00BB' },
            aria: { paginate: { first: 'Primera', previous: 'Anterior', next: 'Siguiente', last: 'Última' } }
        }
    });

    var recargar = debounce(() => tabla.ajax.reload(), 500);
    $('.col-search').on('input', recargar);
    $('.col-search').on('keydown', function (e) {
        if (e.key === 'Escape') {
            $(this).val('');
            tabla.ajax.reload();
        }
    });

    $('#tablaPersonal').on('click', '.btn-generar-enlace', async function (e) {
        e.preventDefault();
        const btn = this;
        const idPersona = $(btn).data('id');
        const iconOriginal = btn.innerHTML;

        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';

        try {
            const resp = await fetch(config.generarEnlaceUrl + '/' + idPersona, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': window.csrfHash, 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await resp.json();
            if (data.csrf_token) window.csrfHash = data.csrf_token;

            if (data.success) {
                Swal.fire({
                    title: 'Enlace generado',
                    html: `<p>Enlace válido por 24 horas:</p>
                       <input type="text" value="${data.url}" id="linkInput" readonly
                              style="width:100%; padding:8px; margin:10px 0;">
                       <button id="btnCopiarEnlace" class="swal2-confirm swal2-styled">
                          <i class="fa-solid fa-copy"></i> Copiar enlace
                       </button>`,
                    icon: 'success',
                    showConfirmButton: false,
                    didOpen: () => {
                        Swal.getHtmlContainer()
                            .querySelector('#btnCopiarEnlace')
                            ?.addEventListener('click', () => navigator.clipboard.writeText(data.url));
                    }
                });
                tabla.ajax.reload();
            } else {
                Swal.fire({ title: 'Error', text: data.message || 'No se pudo generar el enlace.', icon: 'error' });
            }
        } catch (error) {
            Swal.fire({ title: 'Error de conexión', text: 'No se pudo contactar al servidor.', icon: 'error' });
        } finally {
            if (btn.disabled) {
                btn.disabled = false;
                btn.innerHTML = iconOriginal;
            }
        }
    });
});
