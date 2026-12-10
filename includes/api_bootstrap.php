<?php
include __DIR__ . '/../conn.php';
header('Content-Type: application/json');
mysqli_set_charset($conn, "utf8mb4");
date_default_timezone_set('America/Mexico_City');

/**
 * Un error fatal aquí debe salir como JSON, no como un 500 vacío.
 *
 * Estos endpoints prometen JSON, pero ante un fatal (función inexistente, memoria
 * agotada, excepción sin capturar) PHP responde 500 con cuerpo HTML —o vacío, porque en
 * producción display_errors está apagado—. Del lado del cliente eso solo se veía como
 * "No se pudo completar la solicitud", sin ninguna pista: así se perdieron días
 * persiguiendo el fallo de las fotos del checklist.
 *
 * Con esto, el motivo real viaja al navegador y además queda en el log del servidor.
 */
function responderFatalComoJson($mensaje, $detalle = '') {
    if (headers_sent()) return;
    http_response_code(200);   // el cliente ya distingue el fallo por el JSON, no por el código
    header('Content-Type: application/json');
    // 'message' va además de 'error' porque cada endpoint tiene su propia convención y
    // varias vistas leen respuesta.message: así el aviso se ve venga de donde venga.
    echo json_encode([
        'success' => false,
        'error'   => $mensaje,
        'message' => $mensaje,
        'detalle' => $detalle
    ]);
}

set_exception_handler(function ($e) {
    error_log('API fatal (excepción): ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    responderFatalComoJson(
        'El servidor no pudo procesar la petición.',
        $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
    );
});

register_shutdown_function(function () {
    $err = error_get_last();
    if (!$err || !in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        return;
    }
    error_log('API fatal: ' . $err['message'] . ' en ' . $err['file'] . ':' . $err['line']);
    responderFatalComoJson(
        'El servidor no pudo procesar la petición.',
        $err['message'] . ' (' . basename($err['file']) . ':' . $err['line'] . ')'
    );
});

// Normalización de $_COOKIE['id_usuario'] (ver includes/sesion_cookies.php). Está en un
// archivo aparte porque las VISTAS también la necesitan y no pueden incluir este
// bootstrap, que manda cabeceras JSON.
require_once __DIR__ . '/sesion_cookies.php';

// Sesión caducada a medias: no se atiende la petición. sesion = 'caducada' lo detecta el
// manejador global de encabezado.php, que cierra la sesión (logout). Sin esto, lo que se
// guardaba quedaba con id_usuario 0 (ver includes/sesion_caducada.php).
require_once __DIR__ . '/sesion_caducada.php';
if (sesionCaducada()) {
    http_response_code(401);
    $msgSesion = 'Tu sesión caducó. Vuelve a iniciar sesión.';
    echo json_encode(['success' => false, 'status' => 'error', 'sesion' => 'caducada',
                      'error' => $msgSesion, 'message' => $msgSesion], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Consulta un acceso especial de ctrlVehicular para un empleado.
 *
 * Se resuelve SIEMPRE en el servidor. Ojo: la cookie `rol` la escribe el cliente sin
 * firma (index.php / validaLoginMaster.php la ponen con document.cookie), así que no
 * sirve como barrera de permisos — cualquiera puede editarla en el navegador. Todo
 * permiso nuevo debe pasar por aquí.
 *
 * @return array{tiene: bool, inf_adicional: ?string}
 *         inf_adicional se normaliza a null cuando viene vacío o '-' (= sin filtro).
 */
function accesoEspecial($conn, $noEmpleado, $opcion) {
    $vacio = ['tiene' => false, 'inf_adicional' => null];
    $ne = intval($noEmpleado);
    if ($ne <= 0) return $vacio;

    $stmt = $conn->prepare(
        "SELECT inf_adicional FROM mess_rrhh.accesos_especiales
         WHERE noEmpleado = ? AND sistema = 'ctrlVehicular' AND opcion = ? AND estatus = 1
         LIMIT 1"
    );
    if (!$stmt) { error_log("accesoEspecial: prepare falló - " . $conn->error); return $vacio; }
    $stmt->bind_param("is", $ne, $opcion);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) return $vacio;

    $inf = trim((string) ($row['inf_adicional'] ?? ''));
    return ['tiene' => true, 'inf_adicional' => ($inf === '' || $inf === '-') ? null : $inf];
}

/** Atajo cuando solo importa si tiene el acceso, sin el filtro de inf_adicional. */
function tieneAccesoEspecial($conn, $noEmpleado, $opcion) {
    return accesoEspecial($conn, $noEmpleado, $opcion)['tiene'];
}

// Visibilidad por organigrama: cada jefe consulta los vehículos de toda su gente.
require_once __DIR__ . '/alcance_equipo.php';

/**
 * Última lectura de odómetro del vehículo, mirando TODAS las fuentes.
 *
 * El kilometraje se captura en tres lados distintos y antes cada consumidor miraba un
 * subconjunto diferente: el modal de gasolina solo veía actividad_vehiculo, el del QR
 * veía kilometrajes + actividad_vehiculo, y el de gas solo carga_gasolina. Resultado:
 * el mismo vehículo mostraba kilometrajes distintos según por dónde entraras, y en los
 * vehículos que solo tienen cargas de gasolina el campo salía vacío.
 *
 * Devuelve la lectura MÁS RECIENTE, no la mayor. Con MAX un dedazo de captura (hay un
 * 1681614 entre lecturas de ~169000) se quedaba pegado para siempre y además bloqueaba
 * la validación de "el km no puede ser menor al último".
 *
 * kilometrajes la alimentan los check-ins QR; cuenta como lectura de check-in.
 *
 * @return int 0 si el vehículo no tiene ninguna lectura.
 */
function obtenerUltimoKM($conn, $id_vehiculo) {
    $l = ultimaLecturaKm($conn, $id_vehiculo);
    return $l ? $l['km'] : 0;
}

/**
 * Igual que obtenerUltimoKM(), pero dice además de dónde salió la lectura: 'checkin'
 * (actividad_vehiculo o kilometrajes) o 'carga' (carga_gasolina).
 *
 * El check-in no puede repetir el km de otro check-in (el campo viene prellenado y se
 * guardaba el mismo valor aunque el vehículo se hubiera movido), pero sí el de una carga:
 * es normal cargar y hacer check-in en el mismo punto.
 *
 * $hasta ('Y-m-d H:i:s', opcional) limita a las lecturas con fecha <= $hasta: el último
 * km que tenía el vehículo en ese momento. Lo usa el detalle de una solicitud de gas, que
 * no debe sumar los km de créditos posteriores al abrirse semanas después.
 *
 * @return array{km:int,fuente:string}|null null si el vehículo no tiene ninguna lectura.
 */
function ultimaLecturaKm($conn, $id_vehiculo, $hasta = null) {
    $id = intval($id_vehiculo);
    if ($id <= 0) return null;

    // fecha_carga y no fecha_registro para carga_gasolina: la captura en lote deja
    // varias cargas registradas el mismo minuto, y la fecha de carga es cuándo se leyó
    // de verdad el odómetro.
    //
    // fecha_carga ya es DATETIME, así que las cargas NUEVAS se ordenan por su hora real.
    // Pero las que existían antes de la migración quedaron todas en 00:00:00, porque esa
    // hora nunca se guardó (el formulario la capturaba y el servidor la recortaba). Para
    // ésas, cualquier check-in del mismo día les ganaba aunque hubiera ocurrido antes:
    // se registraban dos cargas seguidas (km 1000 y luego 1010) y la siguiente captura
    // seguía proponiendo 1000, el km del check-in de esa mañana.
    //
    // El CASE cubre los dos mundos y por eso se conserva tras la migración:
    //   fila vieja  -> fecha_carga es medianoche, así que DATE(fecha_registro) coincide
    //                  con ella y se usa fecha_registro, que sí trae hora
    //   fila nueva  -> fecha_carga trae hora propia, no coincide con la medianoche que
    //                  resulta de DATE(fecha_registro), y se usa fecha_carga: la buena
    //   carga vieja en lote -> fecha_registro es de otro día, se queda fecha_carga
    $stmt = $conn->prepare(
        "SELECT km, fuente FROM (" . sqlLecturasKm() . ") t
         WHERE (? IS NULL OR t.f <= ?)
         ORDER BY t.f DESC, t.km DESC
         LIMIT 1"
    );
    if (!$stmt) { error_log("ultimaLecturaKm: prepare falló - " . $conn->error); return null; }
    $stmt->bind_param("iiiss", $id, $id, $id, $hasta, $hasta);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? ['km' => intval($row['km']), 'fuente' => $row['fuente']] : null;
}

/**
 * Todas las lecturas de km de un vehículo (check-ins, cargas y kilometrajes) con su fecha
 * (f) y fuente: 'checkin' o 'carga'. Lleva tres `?` con el id del vehículo. La fecha de
 * las cargas sigue el CASE explicado en ultimaLecturaKm(); la comparten las dos
 * funciones para que no puedan dar lecturas distintas.
 */
function sqlLecturasKm(): string {
    return "SELECT km_actual AS km, fecha_actividad AS f, 'checkin' AS fuente
              FROM actividad_vehiculo WHERE id_vehiculo = ? AND km_actual > 0
            UNION ALL
            SELECT km_actual AS km,
                   CASE WHEN DATE(fecha_registro) = fecha_carga THEN fecha_registro
                        ELSE CAST(fecha_carga AS DATETIME) END AS f,
                   'carga' AS fuente
              FROM carga_gasolina    WHERE id_vehiculo = ? AND km_actual > 0
            UNION ALL
            SELECT km AS km, fecha AS f, 'checkin' AS fuente
              FROM kilometrajes      WHERE id_vehiculo = ? AND km > 0";
}

/**
 * La lectura de km inmediatamente anterior y la inmediatamente posterior a $fecha
 * ('Y-m-d H:i:s'), de todas las fuentes.
 *
 * Sirve para revisar que el km de una carga corresponda con lo que el vehículo tenía
 * registrado en esa fecha. Una carga capturada con fecha atrasada (UMD269K: la del
 * 26/10/2026 se capturó el 05/11) se aceptaba sin compararla con las lecturas de esos
 * días, y dejaba "km que baja" entre los check-ins. Las lecturas con la misma fecha
 * exacta no cuentan: no se sabe cuál fue primero.
 *
 * Las lecturas a las 00:00 del MISMO día de la carga no cuentan como "antes": kilometrajes
 * guarda solo el día (todas sus filas están a las 00:00) con el km de un check-in que pudo
 * ser más tarde que la carga, y daría una alerta falsa. Las de días anteriores, y las de
 * días posteriores para "después", sí sirven.
 *
 * @return array{antes:?array{km:int,fecha:string,fuente:string},despues:?array{km:int,fecha:string,fuente:string}}
 */
function lecturasKmAlrededor($conn, $id_vehiculo, $fecha) {
    $res = ['antes' => null, 'despues' => null];
    $id = intval($id_vehiculo);
    if ($id <= 0 || !$fecha) return $res;

    // Antes: la más reciente (con empate, la mayor). Después: la más antigua (con empate,
    // la menor). Así, con lecturas repetidas, se compara contra la más estricta.
    $consultas = [
        'antes'   => ["WHERE t.f < ? AND NOT (DATE(t.f) = DATE(?) AND TIME(t.f) = '00:00:00')
                       ORDER BY t.f DESC, t.km DESC LIMIT 1", [$fecha, $fecha]],
        'despues' => ["WHERE t.f > ? ORDER BY t.f ASC, t.km ASC LIMIT 1", [$fecha]],
    ];
    foreach ($consultas as $clave => [$filtro, $fechas]) {
        $stmt = $conn->prepare("SELECT km, f, fuente FROM (" . sqlLecturasKm() . ") t $filtro");
        if (!$stmt) { error_log("lecturasKmAlrededor: prepare falló - " . $conn->error); continue; }
        $stmt->bind_param("iii" . str_repeat("s", count($fechas)), $id, $id, $id, ...$fechas);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) $res[$clave] = ['km' => intval($row['km']), 'fecha' => $row['f'], 'fuente' => $row['fuente']];
    }
    return $res;
}

/**
 * ¿El km de una carga no corresponde con lo que el vehículo tenía registrado en su fecha?
 *
 * null si cuadra. Si no, las lecturas de lecturasKmAlrededor() contra las que no cuadra
 * (la que sí cuadra va en null):
 *   - antes:   el km es menor que la lectura anterior. El odómetro no baja.
 *   - despues: el km es mayor que la lectura siguiente, o queda más de 10,000 km por
 *              debajo de ella. Lo segundo suele ser un dígito de menos: en UNF497E una
 *              carga del 03/11/2026 se capturó con fecha 03/10 y 22,118 km (el ticket decía
 *              291,502). Con esa fecha el vehículo no tenía ninguna lectura anterior, así
 *              que la comparación con "antes" no la veía, y el recorrido del crédito salió
 *              "Sin dato". 10,000 km es el mismo tope con el que detalleCicloTarjeta()
 *              (acciones_gas.php) descarta ese recorrido: un crédito rinde del orden de
 *              1,500 km.
 *
 * @return array{antes:?array,despues:?array}|null
 */
function kmNoCuadraConFecha($conn, $id_vehiculo, $fecha, $km) {
    $alrededor = lecturasKmAlrededor($conn, $id_vehiculo, $fecha);
    $antes   = $alrededor['antes'];
    $despues = $alrededor['despues'];
    if ($antes && $km >= $antes['km']) $antes = null;
    if ($despues && $km <= $despues['km'] && $despues['km'] - $km <= 10000) $despues = null;
    return ($antes || $despues) ? ['antes' => $antes, 'despues' => $despues] : null;
}

/**
 * Saldo vigente de la tarjeta de gasolina de un vehículo.
 *
 * El saldo NO se puede leer de la última fila de carga_gasolina: una reposición de
 * crédito aprobada abre un ciclo nuevo en ciclos_tarjeta y NO inserta carga (no hubo
 * carga física de combustible). Quien mire solo carga_gasolina sigue viendo el saldo
 * agotado del ciclo anterior, que es justo lo que se reportó en pruebas: se aprueba la
 * reposición y la pantalla —y el monto que se prellena en la siguiente carga— siguen
 * mostrando el crédito viejo.
 *
 * Por eso el saldo sale del ciclo ABIERTO: la última carga de ESE ciclo, o su
 * saldo_inicial si todavía no tiene cargas. Es la misma regla que ya aplicaba
 * resolverCicloParaCarga() en acciones_gas.php para decidir a qué ciclo pertenece una
 * carga nueva; aquí se centraliza para que lectura y escritura no diverjan.
 *
 * @return float|null null si el vehículo no tiene ningún ciclo abierto (nunca se le ha
 *                    registrado crédito); quien llama decide el valor por defecto.
 */
function saldoActualTarjeta($conn, $id_vehiculo) {
    $id = intval($id_vehiculo);
    if ($id <= 0) return null;

    $stmtCiclo = $conn->prepare(
        "SELECT id_ciclo, saldo_inicial FROM ciclos_tarjeta
         WHERE id_vehiculo = ? AND estatus = 'ABIERTO'
         ORDER BY fecha_inicio DESC, id_ciclo DESC LIMIT 1"
    );
    if (!$stmtCiclo) { error_log("saldoActualTarjeta: prepare ciclo falló - " . $conn->error); return null; }
    $stmtCiclo->bind_param("i", $id);
    $stmtCiclo->execute();
    $ciclo = $stmtCiclo->get_result()->fetch_assoc();
    $stmtCiclo->close();

    if (!$ciclo) return null;

    $stmtCarga = $conn->prepare(
        "SELECT saldo FROM carga_gasolina WHERE id_ciclo = ?
         ORDER BY fecha_carga DESC, id DESC LIMIT 1"
    );
    if (!$stmtCarga) { error_log("saldoActualTarjeta: prepare carga falló - " . $conn->error); return (float) $ciclo['saldo_inicial']; }
    $stmtCarga->bind_param("i", $ciclo['id_ciclo']);
    $stmtCarga->execute();
    $ultima = $stmtCarga->get_result()->fetch_assoc();
    $stmtCarga->close();

    return $ultima ? (float) $ultima['saldo'] : (float) $ciclo['saldo_inicial'];
}

/**
 * Crédito estándar de una tarjeta de gasolina: el tope al que se repone.
 *
 * Es también el saldo con el que arranca el primer ciclo de un vehículo que nunca ha
 * tenido crédito registrado. Las vistas lo reciben del servidor (tomaKm → verPlaca,
 * consultarSolicitudesGas → validar_recargas, obtenerHistorialGas y misSolicitudesGas →
 * historial_gasolina): no repetir el número en JS. Vivía en acciones_gas.php y estaba
 * copiado a mano en tres vistas.
 */
const CREDITO_TARJETA = 4000;

/**
 * Importe capturado (texto del formulario) a número, o null si no es un importe.
 *
 * #pagos es un input de texto y la gente escribe "1,500" o "$1,500.50". El servidor lo
 * pasaba por is_numeric(), que con la coma da falso, y guardaba la carga con pagos = 0:
 * una carga fantasma que no descontaba nada del crédito.
 *
 * Acepta:
 *   - "$" y espacios, que se ignoran;
 *   - coma de miles: "1,500", "12,345.50";
 *   - coma decimal con 1 o 2 dígitos: "1500,5", "1500,50".
 * Cualquier otra cosa ("abc", "1.500,50", "1,50,0", "-100") es inválida. La misma regla
 * está en limpiarImporte() de js/global/gas.js.
 *
 * @return float|null redondeado a 2 decimales, como DECIMAL(10,2).
 */
function normalizarImporte($v) {
    if ($v === null) return null;
    if (is_int($v) || is_float($v)) return round((float) $v, 2);

    $s = preg_replace('/[\s$]+/u', '', (string) $v);
    if ($s === '') return null;

    if (preg_match('/^\d{1,3}(,\d{3})+(\.\d*)?$/', $s)) {
        $s = str_replace(',', '', $s);
    } elseif (preg_match('/^\d+,\d{1,2}$/', $s)) {
        $s = str_replace(',', '.', $s);
    }
    if (!preg_match('/^(\d+(\.\d*)?|\.\d+)$/', $s)) return null;

    return round((float) $s, 2);
}

/**
 * El nuevo check-in de un vehículo cierra el préstamo anterior.
 *
 * Ya no hay check-out (CapturaCheckOut y checkOutQR no los llama nadie): un préstamo
 * termina cuando alguien vuelve a hacer check-in en ese vehículo, sea el asignado, otro
 * usuario o la entrega de un préstamo nuevo. Antes solo se cerraba el préstamo del
 * MISMO usuario, así que si el vehículo cambiaba de manos el préstamo anterior quedaba
 * EN CURSO para siempre y el vehículo le seguía saliendo a quien lo pidió.
 *
 * Nunca debe tumbar el check-in que la dispara: si falla, solo se registra en el log.
 *
 * @param int $exceptoPrestamo préstamo que se está iniciando en este check-in.
 */
function cerrarPrestamosDelVehiculo($conn, $id_vehiculo, $exceptoPrestamo = 0) {
    $id      = intval($id_vehiculo);
    $excepto = intval($exceptoPrestamo);
    if ($id <= 0) return;

    try {
        $stmt = $conn->prepare(
            "UPDATE prestamos
                SET estatus = 'FINALIZADO', fecha_fin_prestamo = NOW(),
                    notas_devolucion = LEFT(CONCAT_WS(' | ', NULLIF(notas_devolucion, ''), 'Cerrado por nuevo check-in del vehículo'), 200)
              WHERE id_vehiculo = ? AND estatus = 'EN CURSO' AND id_prestamo <> ?"
        );
        if (!$stmt) { error_log("cerrarPrestamosDelVehiculo: prepare falló - " . $conn->error); return; }
        $stmt->bind_param("ii", $id, $excepto);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('cerrarPrestamosDelVehiculo: ' . $e->getMessage());
    }
}

/**
 * Cancela los préstamos que nunca arrancaron y cuya fecha ya pasó.
 *
 * Un AUTORIZADO o PENDIENTE que nadie usó se quedaba así para siempre, y las listas de
 * "mis vehículos" (CargarVehiculos, gasolina, siniestros...) lo seguían tomando como
 * vigente: el vehículo le aparecía a quien lo pidió meses después. No hay cron, así que
 * se corre en cada petición; la lectura previa hace que casi siempre cueste un SELECT.
 *
 * - Fin de día y no la hora exacta: da gracia a quien arranca tarde su propia ventana.
 * - GREATEST porque hay registros capturados con el fin antes que el inicio.
 * - Hoy sale de PHP (hora de México): las fechas del préstamo las captura el usuario en
 *   hora local y el reloj de MySQL puede estar en otra zona.
 * - Los EN CURSO no se tocan: esos solo los cierra el siguiente check-in.
 */
function cancelarPrestamosNoUsados($conn) {
    $hoy = date('Y-m-d');
    $condicion = "estatus IN ('AUTORIZADO', 'PENDIENTE', 'PENDIENTEAREA')
                  AND DATE(GREATEST(fecha_inc_prestamo, fecha_fin_prestamo)) < ?";

    try {
        $stmt = $conn->prepare("SELECT 1 FROM prestamos WHERE $condicion LIMIT 1");
        if (!$stmt) { error_log("cancelarPrestamosNoUsados: prepare falló - " . $conn->error); return; }
        $stmt->bind_param("s", $hoy);
        $stmt->execute();
        $hayVencidos = (bool) $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$hayVencidos) return;

        $stmt = $conn->prepare(
            "UPDATE prestamos
                SET estatus = 'CANCELADO',
                    notas_devolucion = LEFT(CONCAT_WS(' | ', NULLIF(notas_devolucion, ''), 'Cancelado automático: pasó la fecha sin usarse'), 200)
              WHERE $condicion"
        );
        if (!$stmt) { error_log("cancelarPrestamosNoUsados: prepare falló - " . $conn->error); return; }
        $stmt->bind_param("s", $hoy);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        // Es limpieza de fondo: la petición que la disparó tiene que seguir.
        error_log('cancelarPrestamosNoUsados: ' . $e->getMessage());
    }
}

cancelarPrestamosNoUsados($conn);

$tieneVehiculo = false;
if (!empty($_COOKIE['noEmpleadoL'])) {
    $connCV = new mysqli("localhost", "mess_incidencias", "Pipmytrade123", "mess_control_vehicular");
    if (!$connCV->connect_error) {
        $noEmpVeh = intval($_COOKIE['noEmpleadoL']);
        $stmtVeh = $connCV->prepare(
            "SELECT 1 FROM mess_rrhh.usuarios u
             WHERE u.noEmpleado = ?
               AND (
                 EXISTS (SELECT 1 FROM inventario i WHERE i.id_usuario = u.id_usuario OR i.id_us_asignado = u.id_usuario)
                 OR EXISTS (SELECT 1 FROM prestamos p WHERE p.id_usuario = u.id_usuario AND p.estatus IN ('AUTORIZADO','EN CURSO'))
               )
             LIMIT 1"
        );
        $stmtVeh->bind_param("i", $noEmpVeh);
        $stmtVeh->execute();
        $tieneVehiculo = (bool) $stmtVeh->get_result()->fetch_assoc();
        $stmtVeh->close();
        $connCV->close();
    }
}