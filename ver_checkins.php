<?php
// Vista pura: sin conn.php y sin consultas. La sesión la valida menu.php. La ven todos
// los usuarios, y qué registros recibe cada quien lo decide 'consultarCheckins' en
// acciones_kilometraje.php: verTodosVehiculo ve toda la flota; el resto, lo suyo, lo de
// sus vehículos y lo del vehículo que tenga en préstamo desde que éste inició. Un jefe ve
// además los vehículos de toda su gente (organigrama, includes/alcance_equipo.php) y
// tiene el filtro "Ver" para acotar a una persona o rama.
//
// El combo de vehículos lista los propios y los del equipo (llenaTVehiculosAsignados con
// modo=ver). Los registros de un vehículo prestado salen en "Todos" y se encuentran con el
// buscador por placa.
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>Control Vehicular - Check-ins</title>
    <!-- MESS Design System -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="css/mess-ds.css" rel="stylesheet">
</head>
<body id="page-top">
    <div id="wrapper">
        <?php include 'menu.php'; ?>
        <div id="content-wrapper" class="d-flex flex-column">
            <div id="content">
                <?php include 'encabezado.php'; ?>
                <div class="container-fluid">

                    <div class="d-sm-flex align-items-center justify-content-between mb-3">
                        <h1 class="h3 mb-0 text-black-800">Check-ins de vehículos</h1>
                        <span class="badge bg-secondary fs-6" id="badgeTotal"></span>
                    </div>

                    <div class="card shadow mb-3">
                        <div class="card-body py-3">
                            <!-- Filtro de equipo: solo se dibuja para quien tiene gente a cargo. -->
                            <div id="filtroEquipo" class="d-none mb-2"></div>
                            <div class="row g-2 align-items-end">
                                <div class="col-6 col-md-3">
                                    <label for="fDesde" class="form-label mb-1 small fw-semibold">Desde</label>
                                    <input type="date" class="form-control form-control-sm" id="fDesde">
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="fHasta" class="form-label mb-1 small fw-semibold">Hasta</label>
                                    <input type="date" class="form-control form-control-sm" id="fHasta">
                                </div>
                                <div class="col-12 col-md-4">
                                    <label for="fVehiculo" class="form-label mb-1 small fw-semibold">Vehículo</label>
                                    <select class="form-select form-select-sm" id="fVehiculo">
                                        <option value="0">Todos</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-2 d-grid">
                                    <button class="btn btn-primary btn-sm" id="btnBuscar">
                                        <i class="fas fa-search me-1"></i> Buscar
                                    </button>
                                </div>
                            </div>
                            <div class="row g-2 mt-1">
                                <div class="col-12">
                                    <input type="text" class="form-control form-control-sm" id="fTexto"
                                           placeholder="Filtrar por placa, usuario, OT/OV o notas...">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card shadow mb-4">
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover table-sm align-middle mb-0" id="tablaCheckins">
                                    <thead class="table-light">
                                        <tr>
                                            <!-- d-none d-lg-table-cell: en celular estas
                                                 tres columnas no caben y aplastaban al
                                                 resto (el nombre del usuario se partía en
                                                 tres renglones). Desde lg vuelven a salir. -->
                                            <th>Fecha</th>
                                            <th>Vehículo</th>
                                            <th class="d-none d-lg-table-cell">Usuario</th>
                                            <th>Tipo</th>
                                            <th class="text-end">Km</th>
                                            <th class="d-none d-lg-table-cell">OT / OV</th>
                                            <th class="text-center">Foto</th>
                                            <th class="text-center">Ubicación</th>
                                            <th class="d-none d-lg-table-cell">Notas</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                            <div id="sinResultados" class="text-center text-muted py-5" style="display:none;">
                                <i class="fas fa-clipboard-list fa-3x mb-3 d-block"></i>
                                No hay check-ins en el rango seleccionado.
                            </div>
                        </div>
                    </div>

                </div>
            </div>
            <footer class="sticky-footer bg-white">
                <div class="container my-auto"><div class="copyright text-center my-auto">
                    <span>Grupo MESS</span>
                </div></div>
            </footer>
        </div>
    </div>

    <a class="scroll-to-top rounded" href="#page-top"><i class="fas fa-angle-up"></i></a>

    <!-- Mapa de la ubicación del check-in. Se usa el embed de Google Maps, que no
         requiere API key; el iframe se rellena al abrir para no cargar 691 mapas. -->
    <div class="modal fade" id="modalMapa" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title" id="modalMapaTitulo">Ubicación del check-in</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-0">
                    <iframe id="mapaFrame" src="" style="border:0; width:100%; height:60vh;"
                            loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                </div>
                <div class="modal-footer py-2">
                    <span class="small text-muted me-auto" id="modalMapaCoords"></span>
                    <a id="modalMapaAbrir" href="#" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-up-right-from-square me-1"></i> Abrir en Google Maps
                    </a>
                </div>
            </div>
        </div>
    </div>

<script>
    var filas = [];

    function esc(s) {
        return $('<div>').text(s == null ? '' : s).html();
    }

    function fmtFecha(f) {
        if (!f) return '';
        var p = f.split(/[- :]/);
        return p[2] + '/' + p[1] + '/' + p[0] + ' ' + (p[3] || '00') + ':' + (p[4] || '00');
    }

    // Cada tipo con su color, para poder barrer la tabla de un vistazo.
    //
    // "Último check-in" reemplaza al antiguo "Abierto" (INICIO sin salida del mismo
    // usuario), que confundía: ya no hay check-out, así que casi cualquier entrada salía
    // "Abierto" para siempre y se leía como un pendiente. Ahora marca el check-in más
    // reciente de cada vehículo: quién lo usó por última vez. Ver consultarCheckins en
    // acciones_kilometraje.php.
    function badgeTipo(f) {
        // Volver a la sede: el trayecto de ese punto a la nave del usuario se contó como km
        // de trabajo (checkInQR + procesarKmRegresoSede). Va antes que "Último check-in".
        if (f.tipo_actividad === 'INICIO' && f.detalle_tipo_uso === 'REGRESO_SEDE') {
            return '<span class="badge bg-dark" title="El regreso a su nave cuenta como km de trabajo">'
                 + '<i class="fas fa-house-flag me-1"></i>Volver a la sede</span>';
        }
        if (f.tipo_actividad === 'INICIO') {
            return f.ultimo_uso == 1
                ? '<span class="badge bg-primary" title="Es el check-in más reciente de este vehículo: nadie ha registrado entrada después">Último check-in</span>'
                : '<span class="badge bg-success">Entrada</span>';
        }
        if (f.tipo_actividad === 'FINALIZACION') return '<span class="badge bg-secondary">Salida</span>';
        if (f.tipo_actividad === 'KM_SEMANAL')   return '<span class="badge bg-info text-dark">Km semanal</span>';
        return '<span class="badge bg-light text-dark">' + esc(f.tipo_actividad) + '</span>';
    }

    function pintar() {
        var texto = $('#fTexto').val().toLowerCase().trim();
        var $tb = $('#tablaCheckins tbody').empty();
        var mostradas = 0;

        filas.forEach(function (f) {
            if (texto) {
                var blob = [f.placa, f.usuario, f.ot, f.notas, f.marca, f.modelo].join(' ').toLowerCase();
                if (blob.indexOf(texto) === -1) return;
            }
            mostradas++;

            var vehiculo = esc(f.placa || 'S/P');
            if (f.marca || f.modelo) {
                vehiculo += '<br><span class="small text-muted">' + esc([f.marca, f.modelo].filter(Boolean).join(' ')) + '</span>';
            }
            // En celular las columnas Usuario, OT/OV y Notas están ocultas porque no
            // caben; su contenido se repite aquí debajo del vehículo (d-lg-none) para
            // que esconderlas no signifique perder el dato.
            var extrasMovil = '';
            if (f.usuario) extrasMovil += '<div class="small text-muted">' + esc(f.usuario) + '</div>';
            if (f.ot)      extrasMovil += '<div class="small text-muted">OT/OV: ' + esc(f.ot) + '</div>';
            if (f.notas)   extrasMovil += '<div class="small text-muted fst-italic">' + esc(f.notas) + '</div>';
            if (extrasMovil) vehiculo += '<div class="d-lg-none mt-1">' + extrasMovil + '</div>';

            var foto = f.foto_url
                ? '<a href="' + esc(f.foto_url) + '" target="_blank" rel="noopener" title="Ver foto"><i class="fas fa-image"></i></a>'
                : '<span class="text-muted">&mdash;</span>';

            // Sin coordenadas no se pinta nada: un enlace de mapa vacío solo estorba.
            // El mapa se abre en un modal dentro de la misma vista, para no perder la
            // tabla ni los filtros al consultar una ubicación.
            var ubic = f.coordenadas
                ? '<button type="button" class="btn btn-link btn-sm p-0 btn-mapa" data-coords="' + esc(f.coordenadas) + '"'
                    + ' data-titulo="' + esc((f.placa || '') + ' · ' + fmtFecha(f.fecha_actividad)) + '"'
                    + ' title="' + esc(f.coordenadas) + '"><i class="fas fa-map-marker-alt"></i></button>'
                : '<span class="text-muted">&mdash;</span>';

            $tb.append(
                '<tr>' +
                '<td class="text-nowrap small">' + fmtFecha(f.fecha_actividad) + '</td>' +
                '<td class="small">' + vehiculo + '</td>' +
                '<td class="small d-none d-lg-table-cell">' + esc(f.usuario || 'S/R') + '</td>' +
                '<td>' + badgeTipo(f) + '</td>' +
                // Con la unidad explícita: junto a la columna de OT/OV el número solo no
                // dejaba claro qué representaba.
                '<td class="text-end small text-nowrap">' + (f.km_actual ? Number(f.km_actual).toLocaleString('es-MX') + ' km' : '') + '</td>' +
                '<td class="small d-none d-lg-table-cell">' + esc(f.ot || '') + '</td>' +
                '<td class="text-center">' + foto + '</td>' +
                '<td class="text-center">' + ubic + '</td>' +
                '<td class="small text-muted d-none d-lg-table-cell">' + esc(f.notas || '') + '</td>' +
                '</tr>'
            );
        });

        $('#sinResultados').toggle(mostradas === 0);
        // Sin el antiguo "· N sin cerrar": contaba entradas a las que nunca les seguiría
        // una salida, porque el check-out ya no existe.
        $('#badgeTotal').text(mostradas + ' registros');
    }

    // Número de la última consulta pedida. La consulta tarda varios segundos y con el filtro
    // de equipo es fácil pedir otra antes de que llegue la anterior: sin esto, una respuesta
    // vieja que llegaba tarde pisaba la tabla con datos de otra selección.
    var consultaActual = 0;

    function cargar() {
        var miConsulta = ++consultaActual;
        $('#tablaCheckins tbody').html('<tr><td colspan="9" class="text-center py-4"><i class="fas fa-spinner fa-spin"></i></td></tr>');
        $.ajax({
            url: 'acciones_kilometraje.php',
            method: 'POST',
            dataType: 'json',
            data: {
                accion: 'consultarCheckins',
                desde: $('#fDesde').val(),
                hasta: $('#fHasta').val(),
                id_vehiculo: $('#fVehiculo').val(),
                equipo: filtroEquipo()
            },
            success: function (resp) {
                if (miConsulta !== consultaActual) return;   // ya se pidió otra
                if (!resp || resp.status !== 'success') {
                    $('#tablaCheckins tbody').empty();
                    // El permiso lo decide el servidor. Si no lo tiene, no se le deja una
                    // pantalla vacía sin explicación: se avisa y se le manda a inicio.
                    if (resp && /acceso/i.test(resp.message || '')) {
                        Swal.fire({
                            icon: 'warning', title: 'Sin acceso', text: resp.message,
                            confirmButtonText: 'Entendido'
                        }).then(function () { window.location.assign('inicio'); });
                        return;
                    }
                    Swal.fire({ icon: 'error', title: 'Error', text: (resp && resp.message) ? resp.message : 'No se pudieron cargar los check-ins.' });
                    return;
                }
                // Array.isArray antes del forEach: las acciones_*.php devuelven un objeto
                // de error cuando algo falla y iterar sobre él rompe en silencio.
                filas = Array.isArray(resp.checkins) ? resp.checkins : [];
                $('#fDesde').val(resp.desde);
                $('#fHasta').val(resp.hasta);
                pintar();
            },
            error: function () {
                if (miConsulta !== consultaActual) return;
                $('#tablaCheckins tbody').empty();
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudieron cargar los check-ins.' });
            }
        });
    }

    $(document).ready(function () {
        // Filtros por URL: permite llegar aquí desde otra pantalla ya filtrado.
        // Lo usa el detalle de una solicitud de recarga para mostrar los check-ins del
        // vehículo durante ese ciclo de tarjeta.  ver_checkins?v=93&desde=...&hasta=...
        var params = new URLSearchParams(window.location.search);
        var vURL = parseInt(params.get('v'), 10) || 0;
        // Solo se aceptan fechas con formato ISO: lo que llega por URL es dato de fuera y
        // un valor cualquiera dejaría el input de fecha en blanco sin explicación.
        var esFecha = function (s) { return /^\d{4}-\d{2}-\d{2}$/.test(s || ''); };
        if (esFecha(params.get('desde'))) $('#fDesde').val(params.get('desde'));
        if (esFecha(params.get('hasta'))) $('#fHasta').val(params.get('hasta'));

        // Lista de vehículos para el filtro. Se reutiliza la acción que ya existe; con
        // modo=ver incluye los vehículos del equipo según el filtro "Ver".
        // alTerminar: lo que se hace cuando ya están las opciones (puede ser null).
        function cargarVehiculos(alTerminar) {
            reiniciarSelectBuscable('fVehiculo');
            $('#fVehiculo').html('<option value="0">Todos</option>');
            $.ajax({
                url: 'AccionesCheckVehiculo.php',
                method: 'POST',
                dataType: 'json',
                data: { opcion: 'llenaTVehiculosAsignados', modo: 'ver', equipo: filtroEquipo() },
                success: function (data) {
                    if (!Array.isArray(data)) return;
                    data.forEach(function (v) {
                        // etiquetaVehiculo (js/global/vehiculos.js) agrega el nombre del
                        // usuario, que es como la gente identifica los autos y además lo
                        // vuelve buscable desde el campo de arriba.
                        $('#fVehiculo').append($('<option>').val(v.id).text(etiquetaVehiculo(v)));
                    });
                    // Después de llenarlo: el buscador guarda la lista de opciones y hay
                    // que hacerlo cuando ya están todas.
                    hacerSelectBuscable('fVehiculo', 'Buscar placa, modelo o usuario...');
                    if (alTerminar) alTerminar();
                }
            });
        }

        cargarVehiculos(function () {
            // El vehículo se preselecciona AQUÍ y no antes: el <select> se llena por
            // AJAX, así que ponerle un valor antes de que existan las opciones no
            // hace nada. Se recarga para aplicar el filtro.
            if (vURL) {
                if ($('#fVehiculo option[value="' + vURL + '"]').length) {
                    $('#fVehiculo').val(vURL);
                }
                cargar();
            }
        });

        // Al cambiar de persona o rama, la lista de vehículos y los registros cambian juntos
        // (el vehículo elegido podría no ser de la nueva selección, por eso vuelve a "Todos").
        montarFiltroEquipo('#filtroEquipo', function () {
            cargarVehiculos(null);
            cargar();
        });

        // Con ?v= la carga la dispara el callback de arriba, ya con el vehículo puesto;
        // hacerla también aquí solo traería la lista completa para descartarla enseguida.
        if (!vURL) cargar();
        $('#btnBuscar').on('click', cargar);
        $('#fTexto').on('input', pintar);

        // El botón de la columna Ubicación se dibujaba con sus data-* y el modal ya
        // existía, pero nadie los conectaba: al tocarlo no pasaba nada. Va delegado
        // porque las filas se vuelven a pintar en cada búsqueda y en cada filtrado.
        $(document).on('click', '.btn-mapa', function () {
            var coords = ($(this).data('coords') || '').toString().trim();
            if (!coords) return;

            // La BD las guarda como "lat, lng" con espacio. El embed de Google Maps
            // no acepta el espacio en la query, así que se normaliza a "lat,lng".
            var limpias = coords.replace(/\s+/g, '');

            $('#modalMapaTitulo').text($(this).data('titulo') || 'Ubicación del check-in');
            $('#modalMapaCoords').text(limpias);
            $('#modalMapaAbrir').attr('href', 'https://www.google.com/maps?q=' + encodeURIComponent(limpias));
            // El src se asigna aquí y no al pintar la tabla: con 691 filas serían 691
            // iframes cargando mapas de golpe.
            $('#mapaFrame').attr('src', 'https://maps.google.com/maps?q=' + encodeURIComponent(limpias) + '&z=16&output=embed');

            // getOrCreateInstance y no new: con new se acumula una instancia por clic.
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalMapa')).show();
        });

        // Al cerrar se vacía el iframe: si no, el mapa anterior sigue vivo en segundo
        // plano y al reabrir se alcanza a ver la ubicación de la fila pasada.
        document.getElementById('modalMapa').addEventListener('hidden.bs.modal', function () {
            $('#mapaFrame').attr('src', '');
        });
    });
</script>
</body>
</html>
