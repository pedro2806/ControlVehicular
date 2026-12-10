/**
 * Deja el modal listo cada vez que se abre.
 *
 * Hace falta porque el guardado terminaba en form.reset(), que devuelve los campos a
 * sus valores del HTML: #fechaCarga vuelve a value="" y pierde la fecha que se le pone
 * por JS al cargar la página, que solo corre una vez. Resultado: a la SEGUNDA carga de
 * gas la fecha y el km salían vacíos.
 *
 * Además refresca monto/km/saldo desde el servidor si ya hay vehículo elegido: tras
 * registrar una carga el saldo cambió, así que los valores que quedaron en pantalla ya
 * no sirven.
 */
function prepararModalGas() {
    var ahora = new Date();
    // toISOString() es UTC y correría la hora; hay que compensar el offset local para
    // que datetime-local muestre la hora real del usuario.
    var local = new Date(ahora.getTime() - ahora.getTimezoneOffset() * 60000);
    $('#fechaCarga').val(local.toISOString().slice(0, 16));

    var id_vehiculo = $('#vehiculoAsignadoGas').val();
    if (id_vehiculo) {
        verPlaca('vehiculoAsignadoGas', 'kmActualGas', 'saldo');
    } else {
        $('#monto, #kmActualGas, #saldo').val('');
        $('#kmActualGas').removeData('ultimoKm');
    }
    $('#pagos').val('');
    // Cliente y OT se limpian siempre: son de la carga que se está capturando, no del
    // vehículo, así que arrastrarlos de una captura a la siguiente sería un error.
    $('#clienteGas, #idClienteGas, #otGas').val('');
    $('#listaClientesGas').empty();
}

/**
 * Autocompletado de clientes del modal de gasolina.
 *
 * Se busca en el servidor porque son 8,376 clientes: mandarlos todos al navegador para
 * filtrarlos ahí pesaría de más, sobre todo en celular. El <datalist> se repuebla en cada
 * búsqueda y el id real vive en un hidden, porque un datalist solo devuelve el texto.
 */
function buscarClientesGas() {
    var q = $('#clienteGas').val().trim();

    // El id guardado deja de ser válido en cuanto el texto cambia: si no se limpia, editar
    // el nombre después de elegir dejaría guardado el cliente anterior.
    $('#idClienteGas').val('');

    if (q.length < 2) { $('#listaClientesGas').empty(); return; }

    $.ajax({
        url: 'acciones_gas.php',
        method: 'POST',
        dataType: 'json',
        data: { accion: 'buscarClientes', q: q },
        success: function (lista) {
            var $dl = $('#listaClientesGas').empty();
            if (!Array.isArray(lista)) return;
            lista.forEach(function (c) {
                // El value del option es lo que el navegador escribe en el input, así que
                // debe ser el texto que luego se busca para recuperar el id.
                var etiqueta = c.CLIENTE + (c.CIUDAD ? ' — ' + c.CIUDAD : '');
                $dl.append($('<option>').attr('value', etiqueta).attr('data-id', c.IDCLTE));
            });
            // Si lo tecleado ya coincide exactamente con una opción (el usuario la eligió
            // de la lista), se resuelve el id de una vez.
            resolverIdClienteGas();
        }
    });
}

/** Empareja el texto del input con una opción del datalist para sacar su IDCLTE. */
function resolverIdClienteGas() {
    var txt = $('#clienteGas').val().trim();
    var op = $('#listaClientesGas option').filter(function () { return this.value === txt; }).first();
    $('#idClienteGas').val(op.length ? op.attr('data-id') : '');
}

$(function () {
    var temporizador = null;
    // Debounce: sin esto se dispara una consulta por tecla contra una tabla de 8,376 filas.
    $(document).on('input', '#clienteGas', function () {
        clearTimeout(temporizador);
        temporizador = setTimeout(buscarClientesGas, 250);
    });
    // 'change' en un input con datalist se dispara al elegir de la lista.
    $(document).on('change', '#clienteGas', resolverIdClienteGas);
});

/**
 * Impide capturar decimales en el kilometraje.
 *
 * La columna km_actual es INT: un decimal no daba error, MySQL lo redondeaba en
 * silencio y el usuario nunca se enteraba de que se guardó otro número.
 *
 * Se bloquea la TECLA en vez de limpiar el valor después, porque en un input
 * type="number" el valor intermedio "45210." es inválido y el navegador devuelve
 * cadena vacía: al limpiarlo se borraría todo lo que llevaba escrito. El caso de
 * pegado sí se corrige truncando, que ahí el valor sí llega completo.
 */
function soloKmEntero(input) {
    if (!input) return;
    input.addEventListener('keydown', function (e) {
        if (e.key === '.' || e.key === ',' || e.key === 'e' || e.key === 'E') e.preventDefault();
    });
    // El pegado se intercepta ANTES de que el valor llegue al campo: con coma decimal
    // ("45210,9") el input type="number" considera el valor inválido y devuelve cadena
    // vacía, así que después ya no queda nada que truncar.
    input.addEventListener('paste', function (e) {
        var texto = ((e.clipboardData || window.clipboardData) || {}).getData
            ? (e.clipboardData || window.clipboardData).getData('text') : '';
        if (texto && /[.,]/.test(texto)) {
            e.preventDefault();
            input.value = texto.split(/[.,]/)[0].replace(/[^\d]/g, '');
        }
    });
    input.addEventListener('input', function () {
        var v = String(input.value);
        if (v !== '' && /[.,]/.test(v)) input.value = v.split(/[.,]/)[0];
    });
}

$(function () {
    var modalGas = document.getElementById('capturaGasModal');
    if (modalGas) modalGas.addEventListener('show.bs.modal', prepararModalGas);
    soloKmEntero(document.getElementById('kmActualGas'));
});

// Cerrojo de envío en curso. Deshabilitar el botón cubre el doble clic, pero no una
// segunda llamada por teclado o desde otra pantalla (qr_vehiculo.php abre este mismo
// modal), y cada llamada de más es una carga de gasolina duplicada en la BD.
var _guardandoGas = false;

// kmConfirmado: true cuando el usuario ya confirmó un salto grande de km.
function registrarGas(kmConfirmado) {
    if (_guardandoGas) return;

    var id_vehiculo = $('#vehiculoAsignadoGas').val();
    if (!id_vehiculo) {
        Swal.fire({ icon: 'warning', title: 'Vehículo requerido', text: 'Selecciona un vehículo antes de registrar.', confirmButtonText: 'Aceptar' });
        return;
    }

    // El botón es type="button" y no dispara submit, así que los `required` del HTML
    // nunca se evalúan: sin esto los campos vacíos se enviaban en silencio. Se nombra
    // cuál falta en vez de un "faltan campos" genérico.
    var faltantes = [];
    if ($.trim($('#pagos').val()) === '') faltantes.push('Pagos');
    if (!$('#fechaCarga').val())          faltantes.push('Fecha de carga');
    if ($('#kmActualGas').val() === '')   faltantes.push('Km actual');

    if (faltantes.length) {
        Swal.fire({
            icon: 'warning',
            title: faltantes.length === 1 ? 'Falta un campo' : 'Faltan campos',
            html: 'Completa antes de registrar:<br><b>' + faltantes.join('</b><br><b>') + '</b>',
            confirmButtonText: 'Aceptar'
        });
        return;
    }

    // "1,500" y "$1,500.50" valen (limpiarImporte); "abc" o 0 no. El servidor aplica la
    // misma regla y además el tope: el importe no puede pasar del saldo de la tarjeta.
    // Ese tope no se adelanta aquí con #monto porque #monto es el saldo de HOY, y una
    // carga atrasada se valida contra el crédito de su fecha, que puede tener más.
    var pagosNum = limpiarImporte($('#pagos').val());
    if (isNaN(pagosNum) || pagosNum <= 0) {
        Swal.fire({ icon: 'warning', title: 'Importe inválido', text: 'Escribe el importe como número mayor a 0, por ejemplo 1500 o 1,500.50.', confirmButtonText: 'Aceptar' })
            .then(function () { $('#pagos').trigger('focus').trigger('select'); });
        return;
    }

    if (parseFloat($('#kmActualGas').val()) < 0) {
        Swal.fire({ icon: 'warning', title: 'Km inválido', text: 'El kilometraje no puede ser negativo.', confirmButtonText: 'Aceptar' });
        return;
    }

    // Un km muy por encima del último suele ser un dígito de más: se pide confirmarlo.
    // ultimoKm lo deja verPlaca() (js/global/vehiculos.js) al elegir el vehículo. Una
    // carga atrasada trae un km menor al último, así que no dispara la pregunta.
    if (kmConfirmado !== true) {
        confirmarSaltoKm($('#kmActualGas').val(), $('#kmActualGas').data('ultimoKm'),
            function () { registrarGas(true); },
            function () { $('#kmActualGas').trigger('focus').trigger('select'); });
        return;
    }

    botonGuardando(true);

    // Bloquear si no tiene checklist completo para este vehículo
    $.ajax({
        url: 'acciones_gas.php',
        method: 'POST',
        dataType: 'json',
        data: { accion: 'verificarChecklistGas', id_vehiculo: id_vehiculo },
        success: function (resp) {
            if (!resp.tiene) {
                botonGuardando(false);
                Swal.fire({
                    icon: 'warning',
                    title: 'Checklist pendiente',
                    text: 'Debes completar el checklist del vehículo antes de registrar una carga de gasolina.',
                    confirmButtonText: 'Entendido'
                });
                return;
            }
            _enviarRegistroGas(id_vehiculo);
        },
        error: function () {
            // Si la verificación falla, permitir continuar para no bloquear al usuario
            _enviarRegistroGas(id_vehiculo);
        }
    });
}

// kmFechaConfirmado: true cuando el usuario ya confirmó un km que no corresponde con lo
// registrado en la fecha de la carga (respuesta 'confirmar' / 'km_fecha' del servidor).
function _enviarRegistroGas(id_vehiculo, kmFechaConfirmado) {
    // Se manda el número ya limpio ("1,500" → 1500). Monto y saldo no viajan: los
    // calcula el servidor con el saldo real de la tarjeta.
    var pagos       = limpiarImporte($('#pagos').val());
    var fecha_carga = $('#fechaCarga').val();
    var km_actual   = $('#kmActualGas').val();
    // Cliente y OT/OV son opcionales: si el usuario escribió en el campo de cliente pero
    // no eligió uno de la lista, el hidden queda vacío y se manda sin cliente en vez de
    // guardar un id inventado.
    var id_cliente  = $('#idClienteGas').val() || '';
    var ot          = $('#otGas').val() || '';

    $.ajax({
        url: 'acciones_gas.php',
        method: 'POST',
        dataType: 'json',
        data: { accion: 'registraGas', id_vehiculo: id_vehiculo, pagos: pagos,
                fecha_carga: fecha_carga, km_actual: km_actual, id_cliente: id_cliente, ot: ot,
                km_confirmado: kmFechaConfirmado === true ? 1 : 0 },
        success: function (resp) {
            // El km no cabe entre las lecturas de antes y después de la fecha de la carga:
            // no se guardó nada. Se corrige o se confirma y se reenvía.
            if (resp && resp.status === 'confirmar' && resp.motivo === 'km_fecha') {
                botonGuardando(false);
                confirmarKmFechaGas(resp,
                    function () { botonGuardando(true); _enviarRegistroGas(id_vehiculo, true); },
                    function () { $('#kmActualGas').trigger('focus').trigger('select'); });
                return;
            }
            // jQuery entra aquí con cualquier HTTP 200, incluso cuando el servidor
            // respondió {"status":"error"}. Sin esta comprobación el modal se cerraba
            // diciendo "¡Guardado!" aunque el INSERT hubiera fallado.
            if (!resp || resp.status !== 'success') {
                botonGuardando(false);
                // motivo 'saldo' o 'importe': el problema es el importe, así que se
                // regresa el foco a #pagos para corregirlo sin buscar el campo.
                var motivo = resp && resp.motivo;
                var aviso = {
                    icon: motivo ? 'warning' : 'error',
                    title: motivo === 'saldo' ? 'Importe mayor al saldo'
                         : motivo === 'importe' ? 'Importe inválido'
                         : 'No se registró la carga',
                    text: (resp && resp.message) ? resp.message : 'El servidor rechazó el registro.',
                    confirmButtonText: 'Aceptar'
                };
                // Saldo insuficiente: saldo, importe y con quién verificar la solicitud, en
                // renglones (retro del 10/12/2026). Con una carga atrasada el saldo es el del
                // crédito de esa fecha.
                if (motivo === 'saldo' && resp.saldo_disponible !== undefined) {
                    var dinero = function (n) {
                        return '$' + Number(n).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    };
                    delete aviso.text;
                    aviso.html = (resp.atrasada ? 'Tu saldo en esa fecha era: ' : 'Tu saldo actual es: ')
                               + '<b>' + dinero(resp.saldo_disponible) + '</b>'
                               + '<br>Tu recarga actual: <b>' + dinero(resp.importe) + '</b>'
                               + '<p class="mt-3 mb-0">Verifica el estatus de tu solicitud con Ana Victoria.</p>';
                }
                Swal.fire(aviso).then(function () {
                    if (motivo) $('#pagos').trigger('focus').trigger('select');
                });
                return;
            }

            // Se avisa con el saldo VIGENTE de la tarjeta que regresa el servidor. Con una
            // carga atrasada el saldo de la fila no sirve: el servidor recalcula el crédito
            // en orden de fecha (recalcularSaldosCiclo en acciones_gas.php).
            var saldoNum = (resp.saldo_tarjeta !== null && resp.saldo_tarjeta !== undefined)
                ? parseFloat(resp.saldo_tarjeta)
                : (parseFloat(resp.saldo) || 0);
            var avisoRecalculo = resp.recalculado
                ? '<br><span class="small text-muted">Es de una fecha anterior: se recalculó el saldo del crédito.</span>'
                : '';

            var modalEl = document.getElementById('capturaGasModal');
            var finalizar = function () {
                document.querySelectorAll('.modal-backdrop').forEach(function(el) { el.remove(); });
                document.body.classList.remove('modal-open');
                document.body.style.overflow = '';
                document.body.style.paddingRight = '';

                if (saldoNum <= 0) {
                    // Saldo agotado — ofrecer solicitar reposición
                    Swal.fire({
                        icon: 'success',
                        title: '¡Guardado!',
                        html: 'Carga registrada correctamente.<br><span class="text-danger fw-bold">Saldo agotado ($' + saldoNum.toFixed(2) + ')</span>. ¿Deseas solicitar reposición de crédito?' + avisoRecalculo,
                        showCancelButton: true,
                        confirmButtonText: '<i class="fas fa-paper-plane me-1"></i> Solicitar reposición',
                        cancelButtonText: 'No por ahora',
                        confirmButtonColor: '#050D9E'
                    }).then(function (result) {
                        if (result.isConfirmed) {
                            solicitarReposicion(id_vehiculo, saldoNum, '');
                        }
                    });
                } else if (saldoNum < 500) {
                    Swal.fire({
                        icon: 'success',
                        title: '¡Guardado!',
                        html: 'Carga registrada correctamente.<br><span class="text-warning fw-bold">Saldo bajo: $' + saldoNum.toFixed(2) + '</span>' + avisoRecalculo,
                        // Con el aviso de recálculo hay más que leer: se da más tiempo.
                        timer: resp.recalculado ? 5000 : 2500,
                        timerProgressBar: true
                    });
                } else {
                    Swal.fire({
                        title: '¡Guardado!',
                        html: 'Carga de gasolina registrada correctamente.' + avisoRecalculo,
                        icon: 'success',
                        timer: resp.recalculado ? 5000 : 1500,
                        timerProgressBar: true
                    });
                }

                // Solo se limpia el importe pagado. Antes iba un form.reset() completo,
                // que borraba también el vehículo y la fecha y dejaba el modal inservible
                // para una segunda carga. Lo demás lo repone prepararModalGas() al abrir.
                $('#pagos').val('');
                botonGuardando(false);
            };

            // El cierre del modal no puede ser la única vía para liberar el botón: si el
            // usuario cerró el modal a mano mientras la petición iba en vuelo, el evento
            // 'hidden' ya pasó y nunca vuelve a dispararse, dejando el guardado trabado
            // hasta recargar. Por eso se comprueba si sigue visible.
            if (modalEl.classList.contains('show')) {
                modalEl.addEventListener('hidden.bs.modal', finalizar, { once: true });
                // getInstance() devuelve null si el modal nunca se inicializó por JS, y
                // el .hide() reventaba dejando el modal abierto y el botón bloqueado.
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            } else {
                finalizar();
            }
        },
        error: function (jqXHR, textStatus, errorThrown) {
            console.error('Error al registrar la carga de gasolina', errorThrown);
            botonGuardando(false);
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo registrar la carga de gasolina.' });
        }
    });
}

/**
 * Estado del botón Guardar durante el envío.
 *
 * Sin esto, el botón no daba señal de estar haciendo algo mientras iban las dos
 * peticiones (verificar checklist + registrar), y volver a pulsarlo registraba la
 * carga dos veces.
 */
function botonGuardando(activo) {
    _guardandoGas = activo;
    var btn = document.querySelector('#capturaGasModal .modal-footer .btn-primary');
    if (!btn) return;
    if (activo) {
        btn.dataset.textoOriginal = btn.dataset.textoOriginal || btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Guardando...';
    } else {
        btn.disabled = false;
        if (btn.dataset.textoOriginal) btn.innerHTML = btn.dataset.textoOriginal;
    }
}

/**
 * Aviso de km que no corresponde con lo registrado en la fecha de la carga.
 *
 * resp viene de registraGas: km y fecha de la carga, y antes / despues, las lecturas (km,
 * fecha, fuente) con las que no cuadra, según kmNoCuadraConFecha
 * (includes/api_bootstrap.php): menor que la anterior, mayor que la siguiente, o más de
 * 10,000 km por debajo de la siguiente (un dígito de menos). Como confirmarSaltoKm
 * (utils.js), no bloquea: el error puede estar en la otra lectura. continuar() si
 * confirma, alCorregir() si elige corregir.
 *
 * Textos de la retro del 10/12/2026: el título es el problema y no lleva preguntas, la
 * distancia va como "Diferencia", y las lecturas se pintan como línea de tiempo con el
 * registro en medio (borde rojo).
 */
function confirmarKmFechaGas(resp, continuar, alCorregir) {
    var fmtKm = function (n) { return (parseInt(n, 10) || 0).toLocaleString('es-MX') + ' km'; };
    // 'Y-m-d H:i:s' → 'dd/mm/aaaa hh:mm'. A las 00:00 solo el día: las lecturas de
    // kilometrajes no guardan hora.
    var fmtFecha = function (f) {
        var m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(String(f || ''));
        if (!m) return String(f || '');
        return m[3] + '/' + m[2] + '/' + m[1] + (m[4] + m[5] === '0000' ? '' : ' ' + m[4] + ':' + m[5]);
    };
    var km = parseInt(resp.km, 10) || 0;
    var antes = resp.antes, despues = resp.despues;

    // El título y la diferencia salen del problema principal: la lectura anterior si no
    // cuadra (el odómetro no baja); si no, la siguiente, por arriba o muy por debajo.
    var titulo, contra;
    if (antes) {
        titulo = 'El km es menor al registro anterior';
        contra = antes;
    } else if (km > despues.km) {
        titulo = 'El km es mayor al registro siguiente';
        contra = despues;
    } else {
        titulo = 'El km es mucho menor al registro siguiente';
        contra = despues;
    }

    // Línea de tiempo: la lectura anterior y/o la siguiente que no cuadran, con el registro
    // que se captura en medio (borde rojo). Siempre el mismo formato, venga una lectura o
    // las dos. Columnas fijas (etiqueta | fecha | km): la etiqueta con ancho fijo deja las
    // fechas alineadas aunque "Antes", "Registro" y "Después" midan distinto.
    var fila = function (etiqueta, fecha, kmFila, resaltar) {
        return '<div style="display:grid;grid-template-columns:5.5em 1fr auto;align-items:center;gap:8px;padding:6px 10px;margin-bottom:6px;border-radius:6px;'
             + 'border:' + (resaltar ? '2px solid var(--danger)' : '1px solid var(--border)') + '">'
             + '<b>' + etiqueta + '</b>'
             + '<span style="color:var(--text-muted)">' + fmtFecha(fecha) + '</span>'
             + '<b>' + fmtKm(kmFila) + '</b></div>';
    };
    var html = '<div class="text-start">'
             + (antes ? fila('Antes', antes.fecha, antes.km, false) : '')
             + fila('Registro', resp.fecha, km, true)
             + (despues ? fila('Después', despues.fecha, despues.km, false) : '')
             + '</div>'
             + '<p class="mt-3 mb-1">Diferencia: <b>' + fmtKm(Math.abs(contra.km - km)) + '</b></p>'
          + 'Verifica el km y la fecha de la carga.';

    Swal.fire({
        icon: 'warning',
        title: titulo,
        html: html,
        showCancelButton: true,
        confirmButtonText: 'Sí, es correcto',
        cancelButtonText: 'Corregir',
        reverseButtons: true,
        focusCancel: true,
        returnFocus: false
    }).then(function (r) {
        if (r.isConfirmed) continuar();
        else if (typeof alCorregir === 'function') alCorregir();
    });
}

/**
 * Importe capturado a número, o NaN si no es un importe.
 *
 * Misma regla que normalizarImporte() en includes/api_bootstrap.php: ignora "$" y
 * espacios, acepta coma de miles ("1,500", "12,345.50") y coma decimal con 1 o 2
 * dígitos ("1500,5"). Antes se mandaba el texto tal cual y el servidor guardaba
 * pagos = 0 cuando traía coma.
 */
function limpiarImporte(v) {
    var s = String(v == null ? '' : v).replace(/[\s$]+/g, '');
    if (s === '') return NaN;
    if (/^\d{1,3}(,\d{3})+(\.\d*)?$/.test(s)) s = s.replace(/,/g, '');
    else if (/^\d+,\d{1,2}$/.test(s))         s = s.replace(',', '.');
    if (!/^(\d+(\.\d*)?|\.\d+)$/.test(s)) return NaN;
    return Math.round(parseFloat(s) * 100) / 100;
}

function calcularSaldo() {
    // #monto lo llena verPlaca() con el saldo del servidor y puede ser negativo.
    var monto = parseFloat(String($('#monto').val()).replace(/[^0-9.-]+/g, ''));
    var pagos = limpiarImporte($('#pagos').val());
    if (isNaN(monto)) monto = 0;
    if (isNaN(pagos)) pagos = 0;
    var saldo = monto - pagos;
    $('#saldo').val(saldo.toFixed(2));
}

function solicitarReposicion(id_vehiculo, saldo, placa) {
    var htmlMsg = placa
        ? 'Se notificará al encargado para el vehículo <strong>' + placa + '</strong>.'
        : 'Se notificará al encargado que necesitas reposición de crédito de gasolina.';
    if (saldo !== undefined && saldo !== '') {
        htmlMsg += '<br>Saldo actual: <strong>$' + parseFloat(saldo).toFixed(2) + '</strong>';
    }

    Swal.fire({
        title: '¿Solicitar reposición?',
        html: htmlMsg,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: '<i class="fas fa-paper-plane me-1"></i> Enviar solicitud',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#050D9E'
    }).then(function (result) {
        if (!result.isConfirmed) return;
        $.ajax({
            url: 'acciones_gas.php',
            method: 'POST',
            dataType: 'json',
            data: { accion: 'solicitarReposicionGas', id_vehiculo: id_vehiculo || 0, saldo: saldo || 0 },
            success: function (resp) {
                Swal.fire({
                    icon: resp.status === 'success' ? 'success' : 'error',
                    title: resp.status === 'success' ? '¡Enviado!' : 'Error',
                    text: resp.message,
                    timer: 2500,
                    showConfirmButton: false
                });
            },
            error: function () {
                Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo enviar la solicitud.' });
            }
        });
    });
}
