<?php
require_once __DIR__ . '/includes/sesion_cookies.php';

$id_vehiculo = intval($_GET['v'] ?? 0);
if (!$id_vehiculo) {
    header('location: inicio');
    exit;
}

// Si no hay sesión, redirigir al login conservando la URL de retorno
if (empty($_COOKIE['noEmpleado'])) {
    header('location: index?redirect=' . urlencode('qr_vehiculo.php?v=' . $id_vehiculo));
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">

    <title>Control Vehicular - QR Vehículo</title>

    <!-- MESS Design System -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="css/mess-ds.css" rel="stylesheet">

    <link href="css/app.css" rel="stylesheet">
    <style>
        /* Aviso sobre el botón "Volver a la sede": qué hace, a qué nave y cuántos km. */
        .aviso-regreso {
            font-size: .85rem;
            color: var(--text-muted);
            background: var(--card-soft);
            border: 1px solid var(--border);
            border-radius: .5rem;
            padding: .5rem .75rem;
            margin: 0;
        }
        .aviso-regreso strong { color: var(--text); }
    </style>
</head>
<body id="page-top">
    <div id="wrapper">
        <?php include 'menu.php'; ?>

        <div id="content-wrapper" class="d-flex flex-column">
            <div id="content">
                <?php include 'encabezado.php'; ?>

                <div class="container-fluid pb-4" style="max-width: 720px;">

                    <!-- Spinner de carga inicial -->
                    <div id="loadingQR" class="text-center py-5">
                        <div class="spinner-border text-primary" role="status"></div>
                        <div class="mt-2 text-muted">Cargando información...</div>
                    </div>

                    <!-- Tarjeta del vehículo (se llena por JS) -->
                    <div class="card shadow mb-3" id="cardVehiculo" style="display:none;">
                        <div class="card-body">
                            <div class="d-flex gap-3 align-items-center">
                                <div id="fotoVehiculo" class="foto-vehiculo-caja">
                                    <i class="fas fa-car fa-2x text-muted"></i>
                                </div>
                                <div class="flex-grow-1 min-w-0">
                                    <h4 class="fw-bold mb-0 text-truncate" id="infoPlaca"></h4>
                                    <div class="text-muted" style="font-size: 0.95rem;" id="infoMarcaModelo"></div>
                                    <div class="d-flex flex-wrap gap-1 mt-2" id="infoBadges"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Disclaimer checklist incompleto -->
                    <!-- Arranca con d-none, NO con style="display:none". Las utilidades
                         de Bootstrap son !important, así que el d-flex le ganaba al
                         estilo inline y el aviso salía siempre, incluso con el checklist
                         completo (y el .hide() de jQuery tampoco podía taparlo). El
                         d-flex se agrega desde JS solo cuando toca mostrarlo. -->
                    <div class="alert alert-warning gap-3 align-items-start mb-3 d-none" id="disclaimerChecklist">
                        <i class="fas fa-exclamation-triangle fa-lg mt-1 flex-shrink-0"></i>
                        <div class="flex-grow-1">
                            <div class="fw-semibold mb-1">Checklist incompleto</div>
                            <div style="font-size:0.875rem;">El checklist de este vehículo está incompleto. Cualquier imperfecto no reportado previamente podrá asumirse como responsabilidad del último usuario que lo utilizó.</div>
                            <a id="btnIrChecklist" href="#" class="btn btn-warning btn-sm fw-semibold mt-2">
                                <i class="fas fa-clipboard-check me-1"></i> Llenar Checklist
                            </a>
                        </div>
                    </div>

                    <!-- Acciones rápidas -->
                    <div class="card shadow mb-3" id="cardAcciones" style="display:none;">
                        <div class="card-header bg-white py-2">
                            <h6 class="m-0 fw-bold text-dark">Acciones rápidas</h6>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">

                                <div class="col-6">
                                    <button class="btn btn-outline-primary w-100 action-btn"
                                        id="btnCheckinKM" data-bs-toggle="modal" data-bs-target="#modalCheckinKM">
                                        <i class="far fa-check-square"></i>
                                        Check-In
                                    </button>
                                </div>

                                <div class="col-6">
                                    <button class="btn btn-outline-warning w-100 action-btn"
                                        id="btnGas">
                                        <i class="fas fa-gas-pump"></i>
                                        Gasolina
                                    </button>
                                </div>

                                <div class="col-12">
                                    <button class="btn btn-outline-danger w-100 action-btn"
                                        data-bs-toggle="modal" data-bs-target="#modalAnomalia">
                                        <i class="fas fa-exclamation-triangle"></i>
                                        Anomalía
                                    </button>
                                </div>
                                <div class="col-12">
                                    <a class="btn btn-outline-secondary w-100 action-btn"
                                        href="https://messbook.com.mx/ControlVehicular/img/Manual_de_Usuario_QRide.pdf" target="_blank">
                                        <i class="fas fa-book"></i>
                                        Manual de Usuario
                                    </a>
                                </div>

                            </div>
                        </div>
                    </div>

                    <!-- Estatus (se llena por JS) -->
                    <div class="card shadow mb-3" id="cardEstatus" style="display:none;">
                        <div class="card-body py-3">
                            <div class="d-flex flex-column gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="fas fa-clipboard-check text-muted fa-fw"></i>
                                    <span class="text-muted small fw-semibold" style="min-width:110px;">Check List:</span>
                                    <span class="badge px-3 py-2" id="badgeChecklist"></span>
                                </div>
                                <div class="d-flex align-items-center gap-2" style="display:none;">
                                    <i class="fas fa-wrench text-muted fa-fw"></i>
                                    <span class="text-muted small fw-semibold" style="min-width:110px;">Mantenimiento:</span>
                                    <span class="badge px-3 py-2" id="badgeMant"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Documentación (se llena por JS) -->
                    <div class="card shadow mb-3" id="cardDocumentacion" style="display:none;">
                        <div class="card-header bg-white py-2 d-flex align-items-center justify-content-between">
                            <h6 class="m-0 fw-bold text-dark">Documentación</h6>
                            <a id="btnIrDocumentacion" href="documentacion" class="btn btn-warning btn-sm fw-semibold" style="display:none;">
                                <i class="fas fa-folder-open me-1"></i> Actualizar Docs
                            </a>
                        </div>
                        <div class="card-body py-2" id="listaDocumentacion"></div>
                    </div>

                </div>
            </div>

            <footer class="sticky-footer bg-white">
                <div class="container my-auto">
                    <div class="copyright text-center my-auto">
                        <span>Copyright &copy; MESS <?php echo date("Y"); ?></span>
                    </div>
                </div>
            </footer>
        </div>
    </div>

    <!-- Modal: Check-In + KM (combinado) -->
    <div class="modal fade" id="modalCheckinKM" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-0 pb-1">
                    <h5 class="modal-title fw-bold" id="modalCheckinKMLabel">Check-In</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body pt-2">
                    <p class="text-muted mb-3" id="checkinMensaje">Verificando estado...</p>

                    <label class="form-label fw-semibold mb-1">KM actual: <span class="text-danger">*</span></label>
                    <input type="number" class="form-control mb-3" id="checkinKM" min="0" placeholder="Ej. 45320">

                    <label class="form-label fw-semibold mb-1" for="checkinOT">OT / OV / Otro:</label>
                    <input type="text" class="form-control mb-3" id="checkinOT" placeholder="Número de OT u OV">

                    <div id="checkinFotoSection" style="display:none;">
                        <div class="foto-captura" onclick="abrirCamara('checkinFoto')">
                            <div class="foto-viewfinder">
                                <div id="checkinFotoPlaceholder" class="text-center text-muted">
                                    <i class="fas fa-camera fa-3x mb-2 d-block"></i>
                                    <span style="font-size:0.82rem;">Foto del KM</span>
                                </div>
                                <img id="checkinFotoPreview" src="" alt=""
                                    style="display:none; width:100%; height:100%; object-fit:cover; border-radius:4px;">
                            </div>
                            <span class="corner tl"></span>
                            <span class="corner tr"></span>
                            <span class="corner bl"></span>
                            <span class="corner br"></span>
                        </div>
                        <input type="file" id="checkinFoto" accept="image/*" capture="environment" style="display:none;">
                    </div>
                </div>
                <!-- "Volver a la sede": el trayecto de aquí a su nave cuenta como km de trabajo
                     aunque se vaya directo a su casa. Registra el check-in con un solo clic, sin
                     OT/OV; el aviso de arriba dice a qué nave y cuántos km para evitar errores.
                     Es opcional y se puede usar en cualquier check-in, sin límite por día. -->
                <div class="modal-footer border-0 pt-1 flex-column align-items-stretch gap-2">
                    <div class="aviso-regreso" id="avisoRegreso">
                        <i class="fas fa-house-flag me-1"></i>
                        <strong>Volver a la sede</strong> registra tu check-in y cuenta como km de
                        trabajo el trayecto de aquí a <span id="avisoRegresoDestino">tu nave</span>.
                    </div>
                    <div class="d-flex justify-content-end gap-2 m-0">
                        <button type="button" class="btn btn-outline-secondary fw-semibold"
                            id="btnRegresoSede" disabled>
                            <i class="fas fa-house-flag me-1"></i>Volver a la sede
                        </button>
                        <button type="button" class="btn btn-primary fw-semibold px-4"
                            id="btnGuardarCheckinKM" disabled>
                            Verificando...
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: Reportar Anomalía -->
    <div class="modal fade" id="modalAnomalia" tabindex="-1" aria-labelledby="modalAnomaliaLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-0 pb-1">
                    <h5 class="modal-title fw-bold" id="modalAnomaliaLabel">Reporte Anomalía</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body pt-2">
                    <!-- Área de captura de foto -->
                    <div class="foto-captura mb-3" id="fotoCaptura"
                        onclick="abrirCamara('anomaliaFoto')">
                        <div class="foto-viewfinder">
                            <div id="fotoPlaceholder" class="text-center text-muted">
                                <i class="fas fa-camera fa-3x mb-2 d-block"></i>
                                <span style="font-size:0.82rem;">Toca para capturar</span>
                            </div>
                            <img id="fotoPreviewImg" src="" alt=""
                                style="display:none; width:100%; height:100%; object-fit:cover; border-radius:4px;">
                        </div>
                        <span class="corner tl"></span>
                        <span class="corner tr"></span>
                        <span class="corner bl"></span>
                        <span class="corner br"></span>
                    </div>
                    <input type="file" id="anomaliaFoto" accept="image/*" capture="environment" style="display:none;">

                    <!-- Detalles -->
                    <label class="form-label fw-semibold mb-1">Detalles:</label>
                    <textarea class="form-control" id="anomaliaDescripcion" rows="3"
                        placeholder="Describe la anomalía encontrada..."></textarea>
                </div>
                <div class="modal-footer border-0 pt-1">
                    <button type="button" class="btn btn-primary fw-semibold px-4"
                        id="btnGuardarAnomalia" onclick="guardarAnomalia()">
                        Registrar Anomalía
                    </button>
                </div>
            </div>
        </div>
    </div>

    <a class="scroll-to-top rounded" href="#page-top">
        <i class="fas fa-angle-up"></i>
    </a>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        var idVehiculo = <?php echo $id_vehiculo; ?>;
        var idUsuarioActual = <?php echo intval($_COOKIE['id_usuario'] ?? 0); ?>;
        var vehiculoQR = { id: 0, placa: '', modelo: '' };
        var checkinEstado = { tieneCheckinActivo: false };
        var ultimoKMVehiculo = 0;
        // De dónde salió ese último km: 'checkin' o 'carga'. No se deja repetir el km de un
        // check-in, pero sí el de una carga de gasolina (ver checkInQR).
        var fuenteUltimoKM = null;
        // Ubicación del check-in, pedida al ABRIR el modal para que el GPS resuelva mientras
        // el usuario captura el km. Antes se pedía al presionar "Registrar", con alta
        // precisión y sin aceptar una lectura reciente: ahí se iban hasta 15 s de espera.
        var ubicacionCheckin = null;      // { lat, lng, t }
        var promesaUbicacion = null;      // petición en curso
        // Coordenadas de la anomalía que se está capturando. Se llena al ABRIR el modal
        // (shown.bs.modal) para que el GPS resuelva mientras el usuario escribe, y se
        // limpia al cerrarlo para no heredarla al siguiente reporte.
        var coordsAnomalia = '';

        $(document).ready(function () {
            if ($(window).width() < 768) {
                $('.sidebar').addClass('toggled');
                $('body').addClass('sidebar-toggled');
            }

            cargarVehiculo();

            // Preview de foto al seleccionar
            document.getElementById('anomaliaFoto').addEventListener('change', function () {
                var file = this.files[0];
                if (file) {
                    var reader = new FileReader();
                    reader.onload = function (e) {
                        $('#fotoPreviewImg').attr('src', e.target.result).show();
                        $('#fotoPlaceholder').hide();
                    };
                    reader.readAsDataURL(file);
                }
            });

            // Modal checkin/km: cargar estado al abrirse
            document.getElementById('modalCheckinKM').addEventListener('show.bs.modal', function () {
                $('#modalCheckinKMLabel').text('Check-In');
                $('#checkinMensaje').text('Verificando estado...');
                $('#btnGuardarCheckinKM').prop('disabled', true).text('Verificando...');
                $('#btnRegresoSede').prop('disabled', true);
                pintarAvisoRegreso(null);
                // Con la ubicación ya se puede decir a qué nave y cuántos km sería el regreso.
                pedirUbicacionCheckin().then(cargarVistaRegreso);

                var ajaxListo = { estado: false, km: false };
                function habilitarSiListo() {
                    if (ajaxListo.estado && ajaxListo.km) {
                        habilitarBotonesCheckin();
                        $('#checkinMensaje').text('¿Confirmas tu entrada para este vehículo?');
                    }
                }

                $.ajax({
                    url: 'acciones_qr.php',
                    method: 'POST',
                    dataType: 'json',
                    data: { accion: 'verificarEstadoCheckin', id_vehiculo: idVehiculo },
                    success: function (resp) {
                        checkinEstado = resp;
                        $('#checkinFotoSection').toggle(resp.primerKMDeLaSemana === true);
                        ajaxListo.estado = true;
                        habilitarSiListo();
                    },
                    error: function () {
                        $('#checkinMensaje').text('Error al verificar el estado. Intenta de nuevo.');
                    }
                });

                // Cargar ultimo KM registrado: pre-llenar el campo y usarlo como minimo
                $.ajax({
                    url: 'acciones_qr.php',
                    method: 'POST',
                    dataType: 'json',
                    data: { accion: 'obtenerUltimoKM', id_vehiculo: idVehiculo },
                    success: function (resp) {
                        ultimoKMVehiculo = parseInt(resp.ultimoKM) || 0;
                        fuenteUltimoKM = resp.fuente || null;
                        if (ultimoKMVehiculo > 0) {
                            $('#checkinKM').attr('min', ultimoKMVehiculo).val(ultimoKMVehiculo);
                        } else {
                            $('#checkinKM').attr('min', 0);
                        }
                        ajaxListo.km = true;
                        habilitarSiListo();
                    },
                    error: function () {
                        ajaxListo.km = true;
                        habilitarSiListo();
                    }
                });
            });

            // FileReader para foto de check-in
            document.getElementById('checkinFoto').addEventListener('change', function () {
                var file = this.files[0];
                if (file) {
                    var reader = new FileReader();
                    reader.onload = function (e) {
                        $('#checkinFotoPreview').attr('src', e.target.result).show();
                        $('#checkinFotoPlaceholder').hide();
                    };
                    reader.readAsDataURL(file);
                }
            });

            // Reset del modal checkin al cerrarse
            document.getElementById('modalCheckinKM').addEventListener('hidden.bs.modal', function () {
                $('#checkinFotoPreview').hide().attr('src', '');
                $('#checkinFotoPlaceholder').show();
                $('#checkinKM').val('').removeAttr('min');
                $('#checkinOT').val('');
                $('#checkinFoto').val('');
                pintarAvisoRegreso(null);
                vistaRegreso = null;
                ultimoKMVehiculo = 0;
                fuenteUltimoKM = null;
                ubicacionCheckin = null;
                promesaUbicacion = null;
            });

            // Botón guardar checkin
            document.getElementById('btnGuardarCheckinKM').addEventListener('click', guardarCheckinKM);

            // "Volver a la sede" registra directo: sin modo intermedio ni confirmación.
            document.getElementById('btnRegresoSede').addEventListener('click', function () {
                guardarCheckinKM(false, true);
            });

            // Placeholder dinámico OT/OV — efecto typewriter
            (function () {
                var ejemplos = ['MT26-01E-34', 'MESS-OV-3434-2026'];
                var idx = 0, pos = 0, borrando = false;
                var input = document.getElementById('checkinOT');
                function tick() {
                    var texto = ejemplos[idx];
                    if (!borrando) {
                        pos++;
                        input.placeholder = texto.slice(0, pos);
                        if (pos === texto.length) { borrando = true; setTimeout(tick, 1800); return; }
                        setTimeout(tick, 100);
                    } else {
                        pos--;
                        input.placeholder = texto.slice(0, pos);
                        if (pos === 0) { borrando = false; idx = (idx + 1) % ejemplos.length; setTimeout(tick, 400); return; }
                        setTimeout(tick, 55);
                    }
                }
                tick();
            })();

            // La ubicación se pide al ABRIR el modal, no al guardar.
            //
            // Antes se pedía justo al presionar "Registrar", que es el peor momento: el
            // usuario ya terminó y solo espera, y el envío quedaba detenido hasta que el
            // GPS contestara o se agotaran 8 segundos. El resultado eran reportes lentos
            // y, aun así, más de la mitad guardados sin coordenadas.
            //
            // Pidiéndola aquí, el GPS resuelve mientras se escribe la descripción y se
            // adjunta la foto: al guardar la coordenada normalmente ya está lista.
            document.getElementById('modalAnomalia').addEventListener('shown.bs.modal', function () {
                coordsAnomalia = '';
                if (!navigator.geolocation) return;
                navigator.geolocation.getCurrentPosition(
                    function (pos) {
                        coordsAnomalia = pos.coords.latitude.toFixed(6) + ', ' + pos.coords.longitude.toFixed(6);
                    },
                    function (err) {
                        console.warn('Anomalía sin coordenadas:', err && err.message);
                    },
                    // Sin alta precisión: para ubicar una anomalía sobra la precisión de
                    // calle, y forzar GPS fino es lo que tardaba. maximumAge alto para
                    // reaprovechar el fix que obtenerCoordenadas() de encabezado.php ya
                    // consiguió al cargar la página.
                    { enableHighAccuracy: false, timeout: 8000, maximumAge: 300000 }
                );
            });

            // Reset del modal al cerrarse (dismiss sin enviar)
            document.getElementById('modalAnomalia').addEventListener('hidden.bs.modal', function () {
                $('#fotoPreviewImg').hide().attr('src', '');
                $('#fotoPlaceholder').show();
                $('#anomaliaDescripcion').val('');
                $('#anomaliaFoto').val('');
                // Se limpia para que la siguiente anomalía no herede la ubicación de esta.
                coordsAnomalia = '';
            });
        });

        function cargarVehiculo() {
            $.ajax({
                url: 'acciones_qr.php',
                method: 'POST',
                dataType: 'json',
                data: { accion: 'obtenerDatosVehiculo', id_vehiculo: idVehiculo },
                success: function (v) {
                    if (v.error) {
                        $('#loadingQR').html('<div class="alert alert-danger">' + escapeHtml(v.error) + '</div>');
                        return;
                    }
                    renderVehiculo(v);
                    $('#loadingQR').hide();
                    $('#cardVehiculo, #cardAcciones, #cardEstatus, #cardDocumentacion').show();

                },
                error: function () {
                    $('#loadingQR').html('<div class="alert alert-danger">No se pudo cargar la información del vehículo.</div>');
                }
            });
        }

        function renderVehiculo(v) {
            // Ilustración del vehículo; si no hay, su foto_general o el ícono (js/global/vehiculos.js).
            $('#fotoVehiculo').html(htmlFotoVehiculo(v.id_vehiculo, v.foto_general));

            // Info principal
            $('#infoPlaca').text(v.placa || '');
            $('#infoMarcaModelo').text(
                (v.marca || '') + ' ' + (v.modelo || '') + ' · ' + (v.anio || '')
            );

            // Badges: área, usuario y verificación (color se omite para no saturar)
            var badges = '';
            if (v.area)    badges += '<span class="badge bg-light text-dark border"><i class="fas fa-building me-1"></i>' + escapeHtml(v.area) + '</span>';
            if (v.usuario) badges += '<span class="badge bg-light text-dark border"><i class="fas fa-user me-1"></i>' + escapeHtml(v.usuario) + '</span>';
            if (v.fecha_prox) {
                var diasVerif = (new Date(v.fecha_prox) - new Date()) / 86400000;
                if (diasVerif < 0)
                    badges += '<span class="badge bg-danger"><i class="fas fa-calendar-times me-1"></i>Verificación · Vencida</span>';
                else
                    badges += '<span class="badge bg-success"><i class="fas fa-calendar-check me-1"></i>Verificación · Vigente</span>';
            } else {
                badges += '<span class="badge bg-secondary">Verificación · Sin registro</span>';
            }
            $('#infoBadges').html(badges);

            // Badge checklist
            var ck = { bg: 'secondary', texto: 'Sin registro' };
            if (v.estatus_checklist === 'completo') {
                ck = { bg: 'success', texto: 'Completo · ' + formatFecha(v.fecha_checklist) };
            } else if (v.estatus_checklist === 'borrador') {
                ck = { bg: 'warning text-dark', texto: 'Borrador · ' + formatFecha(v.fecha_checklist) };
            }
            $('#badgeChecklist').removeClass().addClass('badge px-3 py-2 bg-' + ck.bg).text(ck.texto);

            // Determinar si el usuario actual es dueño o asignado del vehículo
            var esAsignado = (v.id_usuario == idUsuarioActual || v.id_us_asignado == idUsuarioActual);

            // Disclaimer: visible para todos cuando el checklist no está completo
            // El botón de llenar checklist solo aparece al usuario asignado
            // Se alterna por clases y no con show()/hide(): las utilidades d-* de
            // Bootstrap llevan !important y le ganan al display inline que pone jQuery.
            if (v.estatus_checklist !== 'completo') {
                $('#disclaimerChecklist').removeClass('d-none').addClass('d-flex');
                if (esAsignado) {
                    $('#btnIrChecklist').attr('href', 'checkVehiculo?v=' + v.id_vehiculo).show();
                } else {
                    $('#btnIrChecklist').hide();
                }
            } else {
                $('#disclaimerChecklist').removeClass('d-flex').addClass('d-none');
            }

            // Badge mantenimiento
            var mt = { bg: 'secondary', texto: 'Sin registros' };
            if (v.estatus_mant) {
                if (v.estatus_mant === 'PENDIENTE')
                    mt = { bg: 'warning text-dark', texto: 'Pendiente · ' + formatFecha(v.fecha_mant) };
                else if (v.estatus_mant === 'AUTORIZADO')
                    mt = { bg: 'info text-dark', texto: 'Autorizado · ' + formatFecha(v.fecha_mant) };
                else if (v.estatus_mant === 'DENEGADO')
                    mt = { bg: 'secondary', texto: 'Denegado · ' + formatFecha(v.fecha_mant) };
                else
                    mt = { bg: 'secondary', texto: v.estatus_mant + ' · ' + formatFecha(v.fecha_mant) };
            }
            $('#badgeMant').removeClass().addClass('badge px-3 py-2 bg-' + mt.bg).text(mt.texto);

            // Lista documentación
            var nombreDoc = {
                licencia:             'Licencia',
                tarjeta_circulacion:  'T. Circulación',
                refrendo_actual:      'Refrendo',
                seguro_vehiculo:      'Seguro',
                verificacion_vigente: 'Verificación'
            };
            var listaHtml = '';
            var faltanDocs = false;
            if (!v.fecha_reg_doc) {
                listaHtml = '<p class="text-muted small mb-0">Sin documentación registrada</p>';
                faltanDocs = true;
            } else {
                Object.keys(nombreDoc).forEach(function (c) {
                    var tiene = v[c] && v[c] !== 'S/R';
                    if (!tiene) faltanDocs = true;
                    listaHtml += '<div class="d-flex align-items-center gap-2 py-1 border-bottom">'
                        + '<i class="fas fa-' + (tiene ? 'check-circle text-success' : 'times-circle text-danger') + ' fa-fw"></i>'
                        + '<span class="small">' + nombreDoc[c] + '</span>'
                        + '</div>';
                });
            }
            $('#listaDocumentacion').html(listaHtml);
            $('#btnIrDocumentacion').attr('href', 'documentacion?v=' + v.id_vehiculo).toggle(faltanDocs && esAsignado);

            // Guardar datos del vehículo para pre-selección en modales
            vehiculoQR = { id: v.id_vehiculo, placa: v.placa, modelo: v.modelo };

            // Botón gasolina: pre-selecciona este vehículo al abrir el modal
            $('#btnGas').on('click', function () { abrirGasModal(vehiculoQR.id, vehiculoQR.placa, vehiculoQR.modelo); });
        }

        // Abre el modal de gasolina (definido en encabezado.php) con el vehículo pre-seleccionado
        function abrirGasModal(idVeh, placa, modelo) {
            $.ajax({
                url: 'acciones_kilometraje.php',
                method: 'POST',
                dataType: 'json',
                data: { accion: 'CargarVehiculos' },
                success: function (data) {
                    var lista = Array.isArray(data) ? data : [];
                    // Garantizar que el vehículo escaneado siempre aparezca en la lista
                    var enLista = lista.some(function (item) { return item.id_vehiculo == idVeh; });
                    if (!enLista) {
                        lista.unshift({ id_vehiculo: idVeh, placa: placa, modelo: modelo });
                    }
                    var select = $('#vehiculoAsignadoGas');
                    select.empty().append('<option value="">Seleccione un vehículo</option>');
                    Array.isArray(lista) && lista.forEach(function (item) {
                        select.append($('<option>', { value: item.id_vehiculo, text: item.placa + ' - ' + item.modelo }));
                    });
                    select.val(idVeh);
                    select.prop('disabled', true);
                    // Disparar el onchange para que verPlaca() cargue km, gasolina y el último saldo en Monto
                    select.trigger('change');
                    var modalEl = document.getElementById('capturaGasModal');
                    modalEl.addEventListener('hidden.bs.modal', function () {
                        select.prop('disabled', false);
                    }, { once: true });
                    new bootstrap.Modal(modalEl).show();
                },
                error: function () {
                    Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo cargar los vehículos.', confirmButtonText: 'Aceptar' });
                }
            });
        }

        function formatFecha(fechaStr) {
            if (!fechaStr) return '';
            var dateOnly = String(fechaStr).split(' ')[0];
            var p = dateOnly.split('-');
            return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : fechaStr;
        }

        function guardarAnomalia() {
            var descripcion = $('#anomaliaDescripcion').val().trim();
            var foto = $('#anomaliaFoto')[0].files[0];

            if (!descripcion) {
                Swal.fire({ icon: 'warning', title: 'Requerido', text: 'Escribe una descripción de la anomalía.', confirmButtonText: 'Aceptar' });
                return;
            }
            if (!foto) {
                Swal.fire({ icon: 'warning', title: 'Requerido', text: 'Adjunta una foto de la anomalía.', confirmButtonText: 'Aceptar' });
                return;
            }

            $('#btnGuardarAnomalia').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Guardando...');

            // Aquí ya NO se espera al GPS: la coordenada se pidió al abrir el modal
            // (shown.bs.modal) y para este momento normalmente ya está en coordsAnomalia.
            // Si no llegó, se manda vacía: la ubicación NO es obligatoria y reportar la
            // anomalía importa más que ubicarla.
            comprimirImagen(foto).then(function (fotoComprimida) {
            var formData = new FormData();
            formData.append('accion', 'registrarAnomalia');
            formData.append('id_vehiculo', idVehiculo);
            formData.append('descripcion', descripcion);
            formData.append('foto', fotoComprimida, 'foto.jpg');
            formData.append('coordenadas', coordsAnomalia || '');

            $.ajax({
                url: 'acciones_anomalias.php',
                method: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function (resp) {
                    if (resp.success) {
                        $('#anomaliaDescripcion').val('');
                        $('#anomaliaFoto').val('');
                        $('#fotoPreviewImg').hide().attr('src', '');
                        $('#fotoPlaceholder').show();
                        // Cerrar modal y limpiar backdrops residuales (conflicto BS4+BS5 en la misma página)
                        var modalEl = document.getElementById('modalAnomalia');
                        modalEl.addEventListener('hidden.bs.modal', function () {
                            document.querySelectorAll('.modal-backdrop').forEach(function (el) { el.remove(); });
                            document.body.classList.remove('modal-open');
                            document.body.style.overflow = '';
                            document.body.style.paddingRight = '';
                            Swal.fire({ icon: 'success', title: 'Reportado', text: 'Anomalía registrada correctamente.', timer: 2000, showConfirmButton: false });
                        }, { once: true });
                        bootstrap.Modal.getInstance(modalEl).hide();
                    } else {
                        Swal.fire({ icon: 'error', title: 'Error', text: resp.error || 'No se pudo guardar la anomalía.', confirmButtonText: 'Aceptar' });
                    }
                },
                error: function () {
                    Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.', confirmButtonText: 'Aceptar' });
                },
                complete: function () {
                    $('#btnGuardarAnomalia').prop('disabled', false).text('Registrar Anomalía');
                }
            });
            }); // fin comprimirImagen.then
        }

        // Sobreescribe cargarVehiculos de encabezado.php para garantizar que el vehículo del QR
        // siempre aparezca en la lista y quede pre-seleccionado, incluso si no está asignado al usuario.
        function cargarVehiculos(selectVehiculo) {
            $.ajax({
                url: 'acciones_kilometraje.php',
                method: 'POST',
                dataType: 'json',
                data: { accion: 'CargarVehiculos' },
                success: function (data) {
                    var lista = Array.isArray(data) ? data : [];

                    // Garantizar que el vehículo del QR esté en la lista
                    var enLista = lista.some(function (v) { return v.id_vehiculo == vehiculoQR.id; });
                    if (!enLista && vehiculoQR.id) {
                        lista.unshift({ id_vehiculo: vehiculoQR.id, placa: vehiculoQR.placa, modelo: vehiculoQR.modelo, id_prestamo: null, estatus: null });
                    }

                    var select = $('#' + selectVehiculo);
                    select.empty().append('<option value="">Seleccione un vehículo</option>');
                    Array.isArray(lista) && lista.forEach(function (vehiculo) {
                        if (vehiculo.id_prestamo) {
                            $('#PidPrestamo').val(vehiculo.id_vehiculo + ',' + vehiculo.id_prestamo);
                            select.append('<option value="' + vehiculo.id_vehiculo + '" style="background-color:#ffeeba;color:#212529;">PRESTAMO - ' + vehiculo.placa + ' - ' + vehiculo.modelo + ' - ' + vehiculo.estatus + '</option>');
                        } else {
                            select.append('<option value="' + vehiculo.id_vehiculo + '">' + vehiculo.placa + ' - ' + vehiculo.modelo + '</option>');
                        }
                    });

                    // Pre-seleccionar el vehículo del QR
                    select.val(vehiculoQR.id);
                    if (typeof verPlaca === 'function') {
                        try { verPlaca(selectVehiculo, 'kmActual'); } catch (e) { }
                    }
                },
                error: function () {
                    console.error('Error al cargar los vehículos');
                }
            });
        }

        /**
         * Nave y km estimados del regreso ({ sede, km }), o null mientras no se sepan.
         * Solo informan al usuario: el km que cuenta lo calcula el servidor después de
         * guardar, con la ubicación registrada (calcularRegresoAsync).
         */
        var vistaRegreso = null;

        /** Pide a calcular_ruta.php la nave y los km de aquí a ella (solo lectura). */
        function cargarVistaRegreso(u) {
            if (!u) return;
            // INEGI tarda de 1 a 7 s según la distancia: mientras, se avisa que va en camino.
            $('#avisoRegresoDestino').html('tu nave <span class="text-nowrap">(calculando km…)</span>');
            $.ajax({
                url: 'calcular_ruta.php',
                method: 'POST',
                dataType: 'json',
                data: { vista_regreso: 1, lat: u.lat, lng: u.lng },
                success: function (resp) {
                    // El modal pudo cerrarse mientras INEGI contestaba.
                    if (!ubicacionCheckin) return;
                    if (resp && resp.status === 'success') vistaRegreso = { sede: resp.sede, km: resp.km };
                    pintarAvisoRegreso(vistaRegreso);
                },
                error: function () { if (ubicacionCheckin) pintarAvisoRegreso(null); }
            });
        }

        function pintarAvisoRegreso(v) {
            $('#avisoRegresoDestino').html(v
                ? '<strong>' + $('<div>').text(v.sede).html() + '</strong> (≈ '
                  + Number(v.km).toLocaleString('es-MX') + ' km)'
                : 'tu nave');
        }

        function habilitarBotonesCheckin() {
            $('#btnGuardarCheckinKM').prop('disabled', false).text('Registrar Entrada');
            $('#btnRegresoSede').prop('disabled', false)
                .html('<i class="fas fa-house-flag me-1"></i>Volver a la sede');
        }

        // kmConfirmado llega en true cuando el usuario ya confirmó un salto grande de km
        // (confirmarSaltoKm, js/global/utils.js). Se compara con === true porque el click
        // del botón pasa el evento como primer argumento. esRegreso: lo llamó el botón
        // "Volver a la sede", que registra sin OT/OV.
        function guardarCheckinKM(kmConfirmado, esRegreso) {
            esRegreso = esRegreso === true;
            var km   = $('#checkinKM').val().trim();
            var otOv = esRegreso ? '' : $('#checkinOT').val().trim();

            if (!km || isNaN(km) || parseInt(km) <= 0) {
                Swal.fire({ icon: 'warning', title: 'Requerido', text: 'Ingresa el KM actual.', confirmButtonText: 'Aceptar' });
                return;
            }

            if (ultimoKMVehiculo > 0 && parseInt(km) < ultimoKMVehiculo) {
                Swal.fire({
                    icon: 'warning',
                    title: 'KM inválido',
                    text: 'El KM ingresado (' + parseInt(km).toLocaleString('es-MX') + ') es menor al último registrado (' + ultimoKMVehiculo.toLocaleString('es-MX') + ').',
                    confirmButtonText: 'Aceptar'
                });
                return;
            }

            // El campo viene prellenado con el último km: si nadie lo cambia se guardaba el
            // mismo valor aunque el vehículo se hubiera movido. No se permite repetir el km
            // de un check-in; el de una carga de gasolina sí (mismo punto). El servidor
            // valida lo mismo.
            if (ultimoKMVehiculo > 0 && parseInt(km) === ultimoKMVehiculo && fuenteUltimoKM !== 'carga') {
                Swal.fire({
                    icon: 'warning',
                    title: 'Captura el km actual',
                    text: 'El km (' + ultimoKMVehiculo.toLocaleString('es-MX') + ') es igual al del último check-in. Revisa el odómetro y captura la lectura actual.',
                    confirmButtonText: 'Aceptar',
                    returnFocus: false
                }).then(function () { $('#checkinKM').trigger('focus').trigger('select'); });
                return;
            }

            // Un km muy por encima del último suele ser un dígito de más, y una vez guardado
            // bloquea las siguientes capturas: se pide confirmarlo antes de seguir.
            if (kmConfirmado !== true) {
                confirmarSaltoKm(km, ultimoKMVehiculo,
                    function () { guardarCheckinKM(true, esRegreso); },
                    function () { $('#checkinKM').trigger('focus').trigger('select'); });
                return;
            }

            // La sección de foto solo se muestra cuando es el primer KM de la semana
            // (resp.primerKMDeLaSemana), y en ese caso la foto es obligatoria. Se valida
            // aquí para no hacerle subir el formulario y rebotarlo desde el servidor,
            // que igual lo rechaza. Se quitó el 02/10/2026 y se restauró el 24/11/2026.
            if ($('#checkinFotoSection').is(':visible') && !$('#checkinFoto')[0].files[0]) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Falta la foto del KM',
                    text: 'Es el primer registro de la semana para este vehículo: toma la foto del odómetro para continuar.',
                    confirmButtonText: 'Aceptar'
                });
                return;
            }

            // Los dos botones se bloquean: un segundo clic en el otro duplicaría el check-in.
            $(esRegreso ? '#btnRegresoSede' : '#btnGuardarCheckinKM')
                .html('<span class="spinner-border spinner-border-sm me-1"></span> Guardando...');
            $('#btnGuardarCheckinKM, #btnRegresoSede').prop('disabled', true);

            function enviar(latNum, lngNum) {
                var coordenadas = (latNum != null && lngNum != null) ? (latNum + ',' + lngNum) : '';

                var formData = new FormData();
                formData.append('accion', 'checkInQR');
                formData.append('id_vehiculo', idVehiculo);
                formData.append('coordenadas', coordenadas);
                formData.append('km_actual', km);
                formData.append('ot', otOv);
                formData.append('regreso_sede', esRegreso ? '1' : '0');
                var fotoOriginal = $('#checkinFoto')[0].files[0];

                var promesaFoto = fotoOriginal ? comprimirImagen(fotoOriginal) : Promise.resolve(null);
                promesaFoto.then(function (fotoComprimida) {
                if (fotoComprimida) formData.append('foto', fotoComprimida, 'foto.jpg');

                $.ajax({
                    url: 'acciones_qr.php',
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    success: function (resp) {
                        if (resp.success) {
                            var modalEl = document.getElementById('modalCheckinKM');
                            var msg = 'Entrada registrada correctamente.';
                            if (esRegreso) {
                                // El servidor responde de inmediato con la nave; los km se
                                // calculan en segundo plano (calcularRegresoAsync). Si ya se
                                // habían estimado para esa misma nave, se muestran.
                                var sede = resp.regreso && resp.regreso.sede;
                                msg = sede ? 'Regreso registrado hacia ' + sede : 'Regreso a la sede registrado';
                                if (sede && vistaRegreso && vistaRegreso.sede === sede) {
                                    msg += ' (≈ ' + Number(vistaRegreso.km).toLocaleString('es-MX') + ' km de trabajo)';
                                }
                                msg += '.';
                            }
                            modalEl.addEventListener('hidden.bs.modal', function () {
                                document.querySelectorAll('.modal-backdrop').forEach(function (el) { el.remove(); });
                                document.body.classList.remove('modal-open');
                                document.body.style.overflow = '';
                                document.body.style.paddingRight = '';
                                Swal.fire({ icon: 'success', title: '¡Listo!', text: msg, timer: esRegreso ? 3500 : 2000, showConfirmButton: false });
                            }, { once: true });
                            bootstrap.Modal.getInstance(modalEl).hide();

                            // Con GPS registramos km en paralelo. Si hay OV/OT se usa ese cliente;
                            // si no, calcular_ruta.php cae a la actividad del usuario (tabla otros).
                            // id_actividad liga el km a este check-in (marca order_code).
                            // "Volver a la sede" tiene su propia llamada: el destino es la
                            // nave y el servidor toma el origen del registro guardado.
                            if (esRegreso) {
                                calcularRegresoAsync(resp.id_actividad);
                            } else if (latNum != null && lngNum != null) {
                                calcularRutaAsync(otOv, latNum, lngNum, resp.id_actividad);
                            }

                            $.post('acciones_qr.php', { accion: 'registrarPrestamoQR', id_vehiculo: idVehiculo }, function () {}, 'json');
                        } else {
                            Swal.fire({ icon: 'error', title: 'Error', text: resp.error || 'No se pudo registrar.', confirmButtonText: 'Aceptar' });
                        }
                    },
                    error: function () {
                        Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo conectar con el servidor.', confirmButtonText: 'Aceptar' });
                    },
                    complete: habilitarBotonesCheckin
                });
                }); // fin promesaFoto.then
            }

            // La ubicación es OBLIGATORIA: sin coords de origen no se registra el check-in.
            function gpsFallo() {
                Swal.fire({
                    icon: 'error',
                    title: 'Se necesita la ubicación activada',
                    text: 'No pudimos obtener tu ubicación, y es obligatoria para registrar el check-in.',
                    confirmButtonText: 'Reintentar'
                });
                habilitarBotonesCheckin();
            }

            // Normalmente la ubicación ya llegó mientras se capturaba el km.
            obtenerUbicacionCheckin().then(function (u) {
                if (u) enviar(u.lat, u.lng);
                else gpsFallo();
            });
        }

        /**
         * Pide la ubicación del check-in al abrir el modal. Acepta una lectura de hasta 30 s
         * de antigüedad: la que ya consiguió obtenerCoordenadas() (encabezado.php) al cargar
         * la página suele servir y llega al instante.
         */
        function pedirUbicacionCheckin() {
            ubicacionCheckin = null;
            if (!navigator.geolocation) { promesaUbicacion = Promise.resolve(null); return promesaUbicacion; }
            promesaUbicacion = new Promise(function (resolve) {
                navigator.geolocation.getCurrentPosition(
                    function (pos) {
                        ubicacionCheckin = { lat: pos.coords.latitude, lng: pos.coords.longitude, t: Date.now() };
                        resolve(ubicacionCheckin);
                    },
                    function () { resolve(null); },
                    { enableHighAccuracy: true, timeout: 15000, maximumAge: 30000 }
                );
            });
            return promesaUbicacion;
        }

        /**
         * Ubicación para guardar: la ya obtenida si tiene menos de 2 minutos; si la
         * petición sigue en curso, la espera; si falló o no hay, pide una nueva (así
         * "Reintentar" después de un fallo vuelve a intentarlo de verdad).
         */
        function obtenerUbicacionCheckin() {
            if (ubicacionCheckin && Date.now() - ubicacionCheckin.t < 120000) return Promise.resolve(ubicacionCheckin);
            if (!promesaUbicacion) return pedirUbicacionCheckin();
            return promesaUbicacion.then(function (u) { return u || pedirUbicacionCheckin(); });
        }

        /** Km de "Volver a la sede" en segundo plano (calcular_ruta.php, regreso=1). */
        function calcularRegresoAsync(idActividad) {
            if (!idActividad) return;
            $.ajax({
                url: 'calcular_ruta.php',
                method: 'POST',
                data: { regreso: 1, id_actividad: idActividad },
                error: function () {
                    // Si falla, reconciliarKmPendientes() lo calcula en la siguiente importación.
                    console.warn('No se pudo calcular el regreso a la sede de la actividad ' + idActividad);
                }
            });
        }

        function calcularRutaAsync(otOv, lat, lng, idActividad) {
            $.ajax({
                url: 'calcular_ruta.php',
                method: 'POST',
                data: { ov_ot: otOv, lat: lat, lng: lng, id_actividad: idActividad || 0 },
                error: function () {
                    console.warn('No se pudo calcular la ruta para actividad ' + idActividad);
                }
            });
        }

        /**
         * Abre la cámara para una foto obligatoria y avisa si no se abrió (TKT-2026-195).
         *
         * Los inputs llevan capture="environment": en Android el navegador va directo a la
         * cámara, sin ofrecer la galería (a propósito: la foto del odómetro tiene que ser del
         * momento). Pero si el navegador no tiene permiso de cámara en el teléfono, al tocar
         * el recuadro no pasaba nada y el usuario no sabía por qué, y sin la foto del primer
         * check-in de la semana no podía registrar nada.
         *
         * Cuando la cámara se abre, la página pierde el foco y queda oculta; si en 3 s no pasó
         * eso ni se eligió foto, no se abrió y se explican los pasos. Solo en Android: es donde
         * ocurre y donde ese comportamiento está comprobado; en otros equipos no se avisa, para
         * no mostrar el aviso con la cámara abierta.
         */
        function abrirCamara(idInput) {
            var input = document.getElementById(idInput);
            if (!input) return;

            var seAbrio = false;
            var marcar = function () { seAbrio = true; };
            document.addEventListener('visibilitychange', marcar);
            window.addEventListener('blur', marcar);
            input.addEventListener('change', marcar);

            input.click();

            setTimeout(function () {
                document.removeEventListener('visibilitychange', marcar);
                window.removeEventListener('blur', marcar);
                input.removeEventListener('change', marcar);
                if (!seAbrio && /Android/i.test(navigator.userAgent)) avisarCamaraBloqueada();
            }, 3000);
        }

        function avisarCamaraBloqueada() {
            Swal.fire({
                icon: 'warning',
                title: 'No se pudo abrir la cámara',
                html: '<div class="text-start">Tu navegador no tiene permiso para usar la cámara del teléfono. Para activarlo:'
                    + '<ol class="mt-2 mb-2 ps-3">'
                    + '<li class="mb-1">En el teléfono: <b>Ajustes → Aplicaciones → Chrome</b> (o el navegador que uses) <b>→ Permisos → Cámara → Permitir</b>.</li>'
                    + '<li class="mb-1">En el navegador: toca el ícono a la izquierda de la dirección <b>→ Permisos → Cámara → Permitir</b>.</li>'
                    + '<li>Vuelve aquí y toca otra vez el recuadro de la foto.</li>'
                    + '</ol>'
                    + '<small class="text-muted">Si ya lo activaste y sigue sin abrir, cierra el navegador por completo y vuelve a escanear el QR.</small></div>',
                confirmButtonText: 'Entendido'
            });
        }

        function comprimirImagen(file, maxAncho, calidad) {
            maxAncho = maxAncho || 1280;
            calidad  = calidad  || 0.7;
            return new Promise(function (resolve) {
                if (!file || !file.type.startsWith('image/')) { resolve(file); return; }
                var reader = new FileReader();
                reader.onload = function (e) {
                    var img = new Image();
                    img.onload = function () {
                        var ancho = img.width, alto = img.height;
                        if (ancho > maxAncho) { alto = Math.round(alto * maxAncho / ancho); ancho = maxAncho; }
                        var canvas = document.createElement('canvas');
                        canvas.width = ancho; canvas.height = alto;
                        canvas.getContext('2d').drawImage(img, 0, 0, ancho, alto);
                        canvas.toBlob(function (blob) {
                            resolve(blob || file);
                        }, 'image/jpeg', calidad);
                    };
                    img.onerror = function () { resolve(file); };
                    img.src = e.target.result;
                };
                reader.onerror = function () { resolve(file); };
                reader.readAsDataURL(file);
            });
        }

        function escapeHtml(str) {
            if (str == null) return '';
            return String(str)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;')
                .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        }
    </script>
</body>
</html>
