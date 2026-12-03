function cargarVehiculos(selectVehiculo) {
    $.ajax({
        url: 'acciones_kilometraje.php',
        method: 'POST',
        dataType: 'json',
        data: { accion: 'CargarVehiculos' },
        success: function (data) {
            var select = $('#' + selectVehiculo);
            select.empty();
            select.append('<option value="">Seleccione un vehículo</option>');
            if (!Array.isArray(data)) return;
            data.forEach(function (vehiculo) {
                if (vehiculo.id_prestamo !== null && vehiculo.id_prestamo !== '') {
                    $('#PidPrestamo').val(vehiculo.id_vehiculo + ',' + vehiculo.id_prestamo);
                    select.append('<option value="' + vehiculo.id_vehiculo + '" style="background-color: #ffeeba;" selected>PRESTAMO - ' + vehiculo.placa + '-' + vehiculo.modelo + '-  ' + vehiculo.estatus + '</option>');
                } else {
                    select.append($('<option>').val(vehiculo.id_vehiculo).text(etiquetaVehiculo(vehiculo)));
                }
            });
            // Estos son los vehículos PROPIOS del usuario, casi siempre uno o dos, así
            // que el umbral interno de hacerSelectBuscable normalmente no lo activa.
            // Se llama igual para el caso de quien trae muchos asignados.
            hacerSelectBuscable(selectVehiculo, 'Buscar placa, modelo o usuario...');
            verPlaca('vehiculoAsignado', 'kmActual');
        },
        error: function () {
            console.error('Error al cargar los vehículos');
        }
    });
}

function verPlaca(selectVehiculo, inputKm, saldo) {
    var IDvehiculoAsignado = document.getElementById(selectVehiculo).value;
    if (IDvehiculoAsignado) {
        var vehiculoAsignado = document.getElementById(selectVehiculo).options[document.getElementById(selectVehiculo).selectedIndex].text;
        var primerValor = (vehiculoAsignado.split('-')[1] || '').trim();
        primerValor = primerValor.replace("Seleccione un vehículo", "");
        document.getElementById("placaElegida").value = primerValor;

        // Se olvida el último km del vehículo anterior mientras llega el del nuevo, para
        // que la confirmación de salto de km no compare contra otro vehículo.
        $('#' + inputKm).removeData('ultimoKm');

        $.ajax({
            url: 'acciones_kilometraje.php',
            method: 'POST',
            dataType: 'json',
            data: { accion: 'tomaKm', IDvehiculoAsignado: IDvehiculoAsignado },
            success: function (Registros) {
                var r = (Registros && Registros[0]) ? Registros[0] : {};
                // km y gasolina se prellenan si hay actividad previa; si no, vacío
                // (captura manual). Nunca dejar el literal "null" en el input.
                $('#' + inputKm).val(r.kmMax != null ? r.kmMax : '');
                // Referencia para confirmarSaltoKm (js/global/utils.js) al guardar.
                $('#' + inputKm).data('ultimoKm', r.kmMax != null ? parseInt(r.kmMax, 10) : 0);
                $('#gasActual').val(r.gasolina_actual != null ? r.gasolina_actual : '');
                // Monto = saldo real de la tarjeta, aunque sea 0 o negativo. Antes, con
                // saldo 0 se mostraban $4,000 y el servidor lo tomaba como una recarga que
                // nadie aprobó. Sin ciclo de tarjeta (null) va el crédito estándar, que
                // manda el servidor: con ese abre registraGas el primer ciclo.
                var saldoPrev = parseFloat(r.saldo);
                if (isNaN(saldoPrev)) saldoPrev = parseFloat(r.credito_tarjeta);
                $('#monto').val(isNaN(saldoPrev) ? '' : saldoPrev.toFixed(2));
            }
        });
    }
}

function verPlacaCheckOut() {
    var vehiculoAsignado = document.getElementById("vehiculoAsignado").textContent;
    if (vehiculoAsignado) {
        var primerValor = vehiculoAsignado.split('-')[0].trim();
        primerValor = primerValor.replace("Seleccione un vehículo", "");
        document.getElementById("placaElegida").value = primerValor;
    }
}

function renderCardVehiculo(idVeh, placa, modelo, abierto) {
    var titulo = (placa || '') + (modelo ? ' - ' + modelo : '');
    var shown   = abierto ? ' show'    : '';
    var btnCls  = abierto ? ''          : ' collapsed';
    var spinner = '<div class="text-center text-muted p-3"><i class="fas fa-spinner fa-spin"></i></div>';

    var placaT = (placa || '').trim();
    var tenenciaBtn = placaT
        ? '<a href="TENENCIAS_2026/' + encodeURIComponent(placaT) + '.pdf" target="_blank" rel="noopener noreferrer" '
        +     'class="btn btn-info btn-sm text-white mr-2 flex-shrink-0" title="Tenencia 2026 de ' + placaT + '" '
        +     'onclick="event.stopPropagation();">'
        +   '<i class="fas fa-file-pdf mr-1"></i>Tenencia 2026'
        + '</a>'
        : '';
    var polizaBtn = placaT
        ? '<a href="poliza.php?placa=' + encodeURIComponent(placaT) + '" target="_blank" rel="noopener noreferrer" '
        +     'class="btn btn-success btn-sm text-white mr-2 flex-shrink-0" title="Póliza 2026 de ' + placaT + '" '
        +     'onclick="event.stopPropagation();">'
        +   '<i class="fas fa-file-contract mr-1"></i>Póliza 2026'
        + '</a>'
        : '';

    return ''
        + '<div class="card shadow-sm mb-3" data-vehiculo="' + idVeh + '">'
        +   '<div class="card-header p-0 d-flex align-items-center" id="headingV-' + idVeh + '" style="background: var(--card-soft); border-color: var(--border);">'
        +     '<button class="btn btn-link flex-grow-1 text-left py-2 px-3 d-flex align-items-center justify-content-between font-weight-bold' + btnCls + '" '
        +             'style="color: var(--text); text-decoration:none;" '
        +             'type="button" data-bs-toggle="collapse" data-bs-target="#collapseV-' + idVeh + '" aria-expanded="' + (abierto ? 'true' : 'false') + '" aria-controls="collapseV-' + idVeh + '">'
        +       '<span><i class="fas fa-car mr-2"></i>' + titulo + '</span>'
        +       '<i class="fas fa-chevron-down"></i>'
        +     '</button>'
        +     tenenciaBtn
        +     polizaBtn
        +   '</div>'
        +   '<div id="collapseV-' + idVeh + '" class="collapse' + shown + '" aria-labelledby="headingV-' + idVeh + '" data-parent="#accordionVehiculos">'
        +     '<div class="card-body p-2">'
        +       '<div class="row no-gutters">'
        +         '<div class="col-md-6 px-1 mb-2">'
        +           '<div class="card h-100">'
        +             '<div class="card-header py-2 d-flex align-items-center justify-content-between" style="background: var(--card-soft); border-color: var(--border);">'
        +               '<h6 class="m-0 font-weight-bold small">Documentación</h6>'
        +               '<a href="documentacion?v=' + idVeh + '" target="_blank" class="btn btn-warning btn-sm" title="Actualizar Docs">'
        +                 '<i class="fas fa-folder-open"></i>'
        +               '</a>'
        +             '</div>'
        +             '<div class="card-body p-0" id="docsVeh-' + idVeh + '">' + spinner + '</div>'
        +           '</div>'
        +         '</div>'
        +         '<div class="col-md-6 px-1 mb-2">'
        +           '<div class="card h-100">'
        +             '<div class="card-header py-2 d-flex align-items-center justify-content-between" style="background: var(--card-soft); border-color: var(--border);">'
        +               '<h6 class="m-0 font-weight-bold small">Checklist</h6>'
        +               '<a href="checkVehiculo?v=' + idVeh + '" target="_blank" class="btn btn-warning btn-sm" title="Realizar Checklist">'
        +                 '<i class="fas fa-clipboard-check"></i>'
        +               '</a>'
        +             '</div>'
        +             '<div class="card-body p-0" id="chkVeh-' + idVeh + '">' + spinner + '</div>'
        +           '</div>'
        +         '</div>'
        +       '</div>'
        +     '</div>'
        +   '</div>'
        + '</div>';
}

// Renderiza solo la lista (sin envoltorio card) — la card y header se crean en renderCardVehiculo.
function renderListaChecklist(data) {
    var subareasOrden = [
        { campo: 'asientos',          label: 'Asientos' },
        { campo: 'espejos_ventanas',  label: 'Espejos y ventanas' },
        { campo: 'estereos_aire',     label: 'Estéreos y aire' },
        { campo: 'faros',             label: 'Faros' },
        { campo: 'golpes_exterior',   label: 'Golpes exterior' },
        // 'graficas' sustituye a 'limpieza': el formulario del checklist captura
        // gráficas y ya no captura limpieza, así que limpieza salía gris siempre.
        { campo: 'graficas',          label: 'Gráficas' },
        { campo: 'limpiaparabrisas',  label: 'Limpiaparabrisas' },
        { campo: 'llantas',           label: 'Llantas' },
        { campo: 'placas',            label: 'Placas' },
        { campo: 'puertas_llave',     label: 'Puertas y llave' }
    ];
    var subareas = (data.checklist && data.checklist.subareas) ? data.checklist.subareas : {};
    var html = '<ul class="list-group list-group-flush">';
    subareasOrden.forEach(function(s){
        var estado = subareas[s.campo] || 'no_revisado';
        var icono;
        if (estado === 'ok')        icono = '<i class="fas fa-check-circle text-success fa-fw mr-2"></i>';
        else if (estado === 'mal')  icono = '<i class="fas fa-times-circle text-danger fa-fw mr-2"></i>';
        else                        icono = '<i class="fas fa-minus-circle text-muted fa-fw mr-2"></i>';
        html += '<li class="list-group-item d-flex align-items-center py-2">' + icono + '<span class="small">' + s.label + '</span></li>';
    });
    html += '</ul>';
    return html;
}

function renderListaDocs(v) {
    var docs = [{
            campo: 'licencia',
            label: 'Licencia'
        },
        {
            campo: 'tarjeta_circulacion',
            label: 'T. Circulación'
        },
        {
            campo: 'refrendo_actual',
            label: 'Refrendo'
        },
        {
            campo: 'seguro_vehiculo',
            label: 'Seguro'
        },
        {
            campo: 'verificacion_vigente',
            label: 'Verificación'
        }
    ];
    if (!v.fecha_reg_doc) {
        return '<p class="text-muted small mb-0 p-3">Sin documentación registrada</p>';
    }
    var html = '<ul class="list-group list-group-flush">';
    docs.forEach(function(d) {
        var tiene = v[d.campo] && v[d.campo] !== 'S/R';
        var icono = tiene ?
            '<i class="fas fa-check-circle text-success fa-fw mr-2"></i>' :
            '<i class="fas fa-times-circle text-danger fa-fw mr-2"></i>';
        html += '<li class="list-group-item d-flex align-items-center py-2">' + icono + '<span>' + d.label + '</span></li>';
    });
    html += '</ul>';
    return html;
}

function evaluarValidaciones(data) {
    var total = 0, ok = 0;

    // Checklist (10 subáreas)
    var subareas = (data.checklist && data.checklist.subareas) ? data.checklist.subareas : {};
    ['asientos','espejos_ventanas','estereos_aire','faros','golpes_exterior',
        'graficas','limpiaparabrisas','llantas','placas','puertas_llave'].forEach(function(k){
        total++;
        if (subareas[k] === 'ok') ok++;
    });

    // Mantenimiento excluido del semáforo por decisión de negocio: la tarjeta es solo
    // INFORMATIVA. Un mantenimiento pendiente o sin fecha próxima no es un incumplimiento
    // del usuario del vehículo, así que no debe bajarle el semáforo.
    //
    // messbook (loginMaster/inicio.php) ya lo excluía; aquí seguía sumando 3 items, así
    // que el mismo vehículo daba semáforos distintos según dónde se mirara.

    return { ok: ok, total: total };
}

var vehiculosEstado = {};
var vehiculosDocsCargados = false;

function evaluarDocs(v) {
    var docs = ['licencia', 'tarjeta_circulacion', 'refrendo_actual', 'seguro_vehiculo', 'verificacion_vigente'];
    var total = docs.length;
    var ok = 0;
    if (v.fecha_reg_doc) {
        docs.forEach(function(c){
            if (v[c] && v[c] !== 'S/R') ok++;
        });
    }
    return { ok: ok, total: total };
}
/* ===================== SELECT DE VEHÍCULOS CON BUSCADOR =====================
 *
 * La flota son 107 vehículos y los <select> nativos obligaban a bajar la lista a mano.
 * Esto le agrega un campo de búsqueda arriba, filtrando por placa, modelo, marca Y
 * nombre del usuario asignado.
 *
 * NO usa ninguna librería. select2 solo está en dos pantallas y por CDN, y aquí lo que
 * se necesita es filtrar una lista corta: no vale traer una dependencia para eso.
 *
 * Se conserva el <select> nativo a propósito, en vez de sustituirlo por un componente:
 * todo el código existente lee estos selects con .val() y escucha su 'change', y así
 * sigue funcionando sin tocarlo. Al filtrar se reconstruyen los <option> en lugar de
 * esconderlos, porque ocultar un <option> con CSS no funciona en todos los navegadores.
 */

/**
 * @param {string} idSelect  id del <select>, sin '#'
 * @param {string} [placeholder]
 */
function hacerSelectBuscable(idSelect, placeholder) {
    var $sel = $('#' + idSelect);
    if (!$sel.length || $sel.data('buscable')) return;   // idempotente

    // Con pocas opciones el buscador estorba más de lo que ayuda: en el modal de
    // check-in la lista son los vehículos propios del usuario, casi siempre uno o dos.
    // El umbral deja llamar a esta función en TODOS los selects sin pensarlo.
    var MINIMO_PARA_BUSCADOR = 8;
    if ($sel.find('option').length < MINIMO_PARA_BUSCADOR) return;

    $sel.data('buscable', true);

    var $caja = $('<input type="text" class="form-control mb-1" autocomplete="off">')
        .attr('placeholder', placeholder || 'Buscar placa, modelo o usuario...')
        .attr('id', idSelect + 'Buscador');

    // Hereda el tamaño del select para no romper el ritmo visual de los filtros.
    if ($sel.hasClass('form-select-sm')) $caja.addClass('form-control-sm');
    $sel.before($caja);

    function opciones() {
        // La lista original se guarda una sola vez; de ahí se reconstruye en cada filtro.
        var guardadas = $sel.data('opcionesOriginales');
        if (!guardadas) {
            guardadas = $sel.find('option').map(function () {
                return { valor: this.value, texto: this.text, estilo: this.getAttribute('style') || '' };
            }).get();
            $sel.data('opcionesOriginales', guardadas);
        }
        return guardadas;
    }

    function filtrar() {
        var q = $caja.val().trim().toLowerCase();
        var seleccionado = $sel.val();
        var lista = opciones();

        var visibles = q === '' ? lista : lista.filter(function (o) {
            // El valor vacío es el "Seleccione un vehículo": siempre se conserva para
            // que el select no quede sin opción neutra.
            return o.valor === '' || o.texto.toLowerCase().indexOf(q) !== -1;
        });

        $sel.empty();
        visibles.forEach(function (o) {
            var $op = $('<option>').val(o.valor).text(o.texto);
            if (o.estilo) $op.attr('style', o.estilo);
            $sel.append($op);
        });

        // Se respeta lo que ya estaba elegido si sobrevivió al filtro; si no, no se
        // fuerza nada, para no cambiar la selección a espaldas del usuario.
        if (seleccionado !== null && $sel.find('option[value="' + seleccionado + '"]').length) {
            $sel.val(seleccionado);
        }
    }

    $caja.on('input', filtrar);
}

/**
 * Etiqueta de un vehículo para los selects: placa - modelo marca · usuario.
 *
 * El nombre del usuario se incluye porque es como la gente identifica los autos
 * ("el de Amram"), y además lo vuelve buscable desde el campo de arriba.
 */
function etiquetaVehiculo(v) {
    var partes = [v.placa || 'S/P'];
    var mm = [v.modelo, v.marca].filter(Boolean).join(' ').trim();
    if (mm) partes.push(mm);

    // Se aceptan las varias formas en que los endpoints nombran al usuario.
    var usuario = v.nombre_usuario || v.asignado || v.usuario || '';
    var etiqueta = partes.join(' - ');
    return usuario ? etiqueta + ' · ' + usuario : etiqueta;
}

/**
 * Imagen del vehículo para los recuadros de "foto del vehículo": QR del vehículo, checklist,
 * documentación, siniestros, verificación de check-in y panel del mapa. En orden:
 *   1. img/QRide_vehiculos_ilustraciones/web/{id_vehiculo}.jpg, la copia ligera (~21 KB) que
 *      genera reportes/ilustraciones_web.php;
 *   2. la ilustración original {id_vehiculo}.png (~650 KB), por si falta la copia;
 *   3. la foto_general del inventario;
 *   4. el ícono.
 * Devuelve el HTML que va dentro de un recuadro .foto-vehiculo-caja (css/app.css), que pone
 * tamaño y fondo.
 */
var RUTA_ILUSTRACIONES = 'img/QRide_vehiculos_ilustraciones/';
var ICONO_FOTO_VEHICULO = '<i class="fas fa-car fa-2x text-muted"></i>';

function htmlFotoVehiculo(idVehiculo, fotoGeneral) {
    var id = parseInt(idVehiculo, 10);
    var fuentes = [];
    if (id > 0) fuentes.push(RUTA_ILUSTRACIONES + 'web/' + id + '.jpg', RUTA_ILUSTRACIONES + id + '.png');
    if (fotoGeneral) fuentes.push(String(fotoGeneral));
    if (!fuentes.length) return ICONO_FOTO_VEHICULO;
    var attr = function (s) { return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;'); };
    return '<img class="foto-vehiculo" alt="" src="' + attr(fuentes[0]) + '"'
        + ' data-respaldo="' + attr(fuentes.slice(1).join('|')) + '" onerror="fotoVehiculoRespaldo(this)">';
}

// onerror de htmlFotoVehiculo: pasa a la siguiente fuente (muchas rutas de foto_general
// están rotas) y, cuando ya no quedan, al ícono.
function fotoVehiculoRespaldo(img) {
    var resto = (img.getAttribute('data-respaldo') || '').split('|').filter(Boolean);
    if (resto.length) {
        img.setAttribute('data-respaldo', resto.slice(1).join('|'));
        img.src = resto[0];
        return;
    }
    img.outerHTML = ICONO_FOTO_VEHICULO;
}
