<?php
include 'includes/api_bootstrap.php';
require_once __DIR__ . '/calcular_ruta.php';

// Calcula el km de un check-in del modal global. Origen = GPS capturado en
// `coordenadas` ("lat, lng"); destino = actividad OTROS del día o cliente OV/OT.
// Síncrono (no async) porque el front redirige tras el éxito y mataría la
// petición. Se envuelve en try/catch para no romper el check-in si falla.
function calcularKmCheckinGlobal(mysqli $conn, ?string $coordenadas, ?string $ovOt, $idActividad): void {
    try {
        $p    = array_map('trim', explode(',', (string) $coordenadas));
        $oLat = isset($p[0]) && $p[0] !== '' ? floatval($p[0]) : null;
        $oLng = isset($p[1]) && $p[1] !== '' ? floatval($p[1]) : null;
        $idUsuario = intval($_COOKIE['id_usuarioL'] ?? $_COOKIE['id_usuario'] ?? 0) ?: null;
        if ($oLat !== null && $oLng !== null && intval($idActividad) > 0) {
            procesarKmCheckin($conn, (string) $ovOt, $oLat, $oLng, $idUsuario, intval($idActividad), date('Y-m-d H:i:s'));
        }
    } catch (Throwable $e) { /* el cálculo de km nunca debe tumbar el check-in */ }
}

// Obtener datos del POST
$id_vehiculo = isset($_POST['vehiculoAsignado']) ? $_POST['vehiculoAsignado'] : null;
$id_prestamo = (isset($_POST['id_prestamo']) && $_POST['id_prestamo'] !== '' && $_POST['id_prestamo'] !== 'undefined') ? $_POST['id_prestamo'] : null;
$km_inicio = isset($_POST['kmActual']) ? $_POST['kmActual'] : null;
$notas = isset($_POST['notasCheckin']) ? $_POST['notasCheckin'] : null;
$patron = (isset($_POST['patronRelacionado']) && $_POST['patronRelacionado'] !== '' && $_POST['patronRelacionado'] !== 'undefined') ? $_POST['patronRelacionado'] : null;
$accion = isset($_POST['accion']) ? $_POST['accion'] : null;
$gasActual = isset($_POST['gasActual']) ? $_POST['gasActual'] : null;
$otRelacionada = isset($_POST['otRelacionada']) ? $_POST['otRelacionada'] : null;
$tipoServicio = isset($_POST['tipoServicio']) ? $_POST['tipoServicio'] : null;
$placa = isset($_POST['placa']) ? $_POST['placa'] : null;
// El inicio de préstamo no manda 'placa', y sin ella las fotos del check-in se
// guardaban fuera de la carpeta del vehículo (img_control_vehicular//Actividades).
// Se resuelve desde la BD, que además no depende de lo que mande el cliente.
if (($placa === null || trim($placa) === '') && intval($id_vehiculo) > 0) {
    $stmtPlaca = $conn->prepare("SELECT placa FROM inventario WHERE id_vehiculo = ? LIMIT 1");
    if ($stmtPlaca) {
        $idVehPlaca = intval($id_vehiculo);
        $stmtPlaca->bind_param("i", $idVehPlaca);
        $stmtPlaca->execute();
        $rowPlaca = $stmtPlaca->get_result()->fetch_assoc();
        $stmtPlaca->close();
        if ($rowPlaca && $rowPlaca['placa'] !== '') { $placa = $rowPlaca['placa']; }
    }
}
$coordenadas = isset($_POST['coordenadas']) ? $_POST['coordenadas'] : null;
$ruta_destino_inicio = '';
$finalizarPrestamo = isset($_POST['finalizarPrestamo']) ? $_POST['finalizarPrestamo'] : 'No';
$ruta = isset($_POST['ruta']) ? $_POST['ruta'] : null;
$costoOv = isset($_POST['costoOv']) ? $_POST['costoOv'] : null;

include_once 'includes/subir_imagenes.php';

// Si recibes archivos (foto), puedes procesarlos aquí
/*
if (isset($_FILES['foto']) && $_FILES['foto']['error'] == UPLOAD_ERR_OK) {
    $nombreArchivo = uniqid('foto_', true) . '.' . pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION);
    $ruta_destino_inicio = 'uploads/' . $nombreArchivo;
    move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_destino_inicio);
}*/

if ($accion == 'CargarVehiculos'){

        // Resolver el id de usuario de forma robusta: preferir id_usuarioL (el id de
        // CV que setea el login) y caer a id_usuario si aquel viene vacío. Antes usaba
        // solo id_usuario, que en algunas sesiones venía vacío -> 0 filas -> error.
        $idU = intval($_COOKIE['id_usuarioL'] ?? 0);
        if ($idU <= 0) { $idU = intval($_COOKIE['id_usuario'] ?? 0); }
        if ($idU <= 0) {
            // Sin usuario válido no se consulta (evita hacer match con id_usuario=0 = S/A).
            echo json_encode(['status' => 'error', 'message' => 'No se encontraron vehículos activos.']);
            exit;
        }

        // Solo vehículos activos: uno dado de baja seguía saliendo a su último dueño.
        // Los préstamos que ya no aplican los cierran cancelarPrestamosNoUsados() (en
        // el bootstrap) y el siguiente check-in del vehículo, así que aquí no se filtra
        // por fecha.
        $sql = "SELECT id_vehiculo, placa, marca, modelo, color, '' as id_prestamo, '' as estatus
            FROM inventario Where (id_usuario = $idU OR id_us_asignado = $idU) AND inventario.estatus = 'Activo'
            UNION
            SELECT inv.id_vehiculo, inv.placa, inv.marca, inv.modelo, inv.color, p.id_prestamo, p.estatus
            FROM inventario inv
            INNER JOIN prestamos p ON inv.id_vehiculo = p.id_vehiculo
            WHERE (p.id_usuario = $idU) AND (p.estatus = 'AUTORIZADO' OR p.estatus = 'EN CURSO') AND inv.estatus = 'Activo'";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        $vehiculos = [];
        while ($row = $result->fetch_assoc()) {
            $vehiculos[] = $row;
        }
        echo json_encode($vehiculos);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'No se encontraron vehículos activos.']);
    }
    exit;
}

if ($accion == 'CargarVehiculosPTenencia'){
    // Sentencia preparada: antes la cookie se concatenaba directo al SQL.
    $idU = intval($_COOKIE['id_usuario'] ?? 0);
    $stmt = $conn->prepare(
        "SELECT id_vehiculo, placa, marca, modelo
         FROM inventario
         WHERE (id_usuario = ? OR id_us_asignado = ?) AND estatus = 'Activo'"
    );
    $stmt->bind_param("ii", $idU, $idU);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    if ($result->num_rows > 0) {
        $vehiculos = [];
        while ($row = $result->fetch_assoc()) {
            $vehiculos[] = $row;
        }
        echo json_encode(['success' => true, 'vehiculos' => $vehiculos]);
    } else {
        echo json_encode(['success' => false, 'message' => 'No se encontraron vehículos asignados.']);
    }
    exit;
}


if ($accion == 'tomaKm'){

    $IDvehiculoAsignado = intval($_POST['IDvehiculoAsignado'] ?? 0);

    // Subconsulta escalar: SIEMPRE devuelve 1 fila (con NULL donde no haya datos). Antes
    // usaba INNER JOIN actividad_vehiculo + carga_gasolina, que devolvía 0 filas (y
    // error) si el vehículo aún no tenía actividad NI cargas.
    $stmt = $conn->prepare(
        "SELECT
            (SELECT av.gasolina_actual FROM actividad_vehiculo av
             WHERE av.id_vehiculo = ?
             ORDER BY av.id_actividad DESC LIMIT 1) AS gasolina_actual"
    );
    $stmt->bind_param("i", $IDvehiculoAsignado);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: ['gasolina_actual' => null];
    $stmt->close();

    // El saldo ya NO sale de la última fila de carga_gasolina. Una reposición aprobada
    // abre ciclo nuevo en ciclos_tarjeta sin insertar carga, así que esa consulta seguía
    // devolviendo el saldo agotado del ciclo anterior: verPlaca() (js/global/vehiculos.js)
    // prellenaba el monto con el crédito viejo y había que corregirlo a mano.
    // saldoActualTarjeta() (includes/api_bootstrap.php) devuelve el saldo del ciclo
    // abierto; null cuando el vehículo no tiene ciclo, y ahí verPlaca muestra
    // credito_tarjeta, el saldo con el que registraGas abrirá su primer ciclo.
    $row['saldo'] = saldoActualTarjeta($conn, $IDvehiculoAsignado);
    $row['credito_tarjeta'] = CREDITO_TARJETA;

    // kmMax sale del helper compartido (includes/api_bootstrap.php), que mira las TRES
    // fuentes de odómetro y devuelve la lectura más reciente. Antes esta consulta solo
    // veía actividad_vehiculo y con MAX(): los vehículos que solo tienen cargas de
    // gasolina salían vacíos, y el veh 4 mostraba un check-in de 2025 en vez de la
    // carga de 2026. Se envía como '' cuando no hay lecturas, para que el input quede
    // en blanco (captura manual) y no con un 0.
    $ultimoKM = obtenerUltimoKM($conn, $IDvehiculoAsignado);
    $row['kmMax'] = $ultimoKM > 0 ? $ultimoKM : null;

    echo json_encode([$row]);
    exit;
}

if($accion == 'CapturaCheckIn'){
    // La foto del odómetro es OBLIGATORIA en el primer registro de KM de la semana.
    // Misma regla y misma condición que 'checkInQR' en acciones_qr.php: el inicio de
    // préstamo es el otro camino que llega a actividad_vehiculo, y sin esto se
    // saltaba la regla. Se resuelve en el servidor, no con un flag del cliente.
    $stmtSem = $conn->prepare("
        SELECT 1 FROM actividad_vehiculo
        WHERE id_vehiculo = ? AND km_actual > 0
          AND YEARWEEK(fecha_actividad, 1) = YEARWEEK(CURDATE(), 1)
        LIMIT 1
    ");
    if ($stmtSem) {
        $idVehSem = intval($id_vehiculo);
        $stmtSem->bind_param("i", $idVehSem);
        $stmtSem->execute();
        $hayKMEstaSemana = (bool) $stmtSem->get_result()->fetch_assoc();
        $stmtSem->close();

        $traeFoto = false;
        if (isset($_FILES['imgCheckin']['error'])) {
            foreach ((array) $_FILES['imgCheckin']['error'] as $errFoto) {
                if ($errFoto === UPLOAD_ERR_OK) { $traeFoto = true; break; }
            }
        }

        // Se quitó el 02/10/2026 y se restauró el 24/11/2026 (ver checkInQR en acciones_qr.php).
        if (!$hayKMEstaSemana && !$traeFoto) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'La foto del kilometraje es obligatoria en el primer registro de la semana.'
            ]);
            exit;
        }
    }

    // Insertar los datos en la base de datos
    $sql = "INSERT INTO actividad_vehiculo (id_prestamo, id_vehiculo, id_usuario, km_actual, foto_url, fecha_actividad, tipo_actividad, notas, patron, gasolina_actual, ot, detalle_tipo_uso, coordenadas, ruta, costoOv)
            VALUES ('$id_prestamo', '$id_vehiculo', '".$_COOKIE['id_usuario']."', '$km_inicio', '$ruta_destino_inicio', NOW(), 'INICIO', '$notas', '$patron', '$gasActual','$otRelacionada', '$tipoServicio', '$coordenadas', '$ruta', '$costoOv')";

    if ($conn->query($sql) === TRUE) {
        // El check-in cierra el préstamo anterior del vehículo (ya no hay check-out).
        cerrarPrestamosDelVehiculo($conn, $id_vehiculo, intval($id_prestamo));

        //actualizar el estatus del préstamo a 'EN CURSO'
            if (!empty($id_prestamo)) {
                $updatePrestamo = "UPDATE prestamos SET estatus = 'EN CURSO' WHERE id_prestamo = '$id_prestamo'";
                if ($conn->query($updatePrestamo) !== TRUE) {
                    //echo json_encode(['status' => 'error', 'message' => 'Error al actualizar el préstamo: ' . $conn->error]);
                    //exit;
                }
            }

            $consultaUltimaActividad = "SELECT id_actividad FROM actividad_vehiculo WHERE id_usuario = '" . $_COOKIE['id_usuario'] . "' ORDER BY fecha_actividad DESC, id_actividad DESC LIMIT 1";
            $resultUltimaActividad = $conn->query($consultaUltimaActividad);
            $idUltimaActividad = null;

            if ($resultUltimaActividad && $resultUltimaActividad->num_rows > 0) {
                $rowUltimaActividad = $resultUltimaActividad->fetch_assoc();
                $idUltimaActividad = $rowUltimaActividad['id_actividad'];
                // Ahora $idUltimaActividad contiene solo el id de la última actividad
            }
            // Procesar imágenes de check-in si existen
            if (isset($_FILES['imgCheckin'])) {
                subirImagenesCheckin($_FILES['imgCheckin'], $idUltimaActividad, $id_vehiculo, $conn, $placa, 'checkin');
            }

            // update asignado SI del inventario
            $updateInventario = "UPDATE inventario SET asignado = 'SI' WHERE id_vehiculo = '$id_vehiculo'";
            if ($conn->query($updateInventario) !== TRUE) {
                //echo json_encode(['status' => 'error', 'message' => 'Error al actualizar el vehículo asignado: ' . $conn->error]);
                //exit;
            }

            // Calcular km recorrido de este check-in (origen GPS -> destino actividad/cliente)
            calcularKmCheckinGlobal($conn, $coordenadas, $otRelacionada, $idUltimaActividad);

        echo json_encode(['status' => 'success', 'message' => 'Check-in realizado correctamente.', 'id_actividad' => $idUltimaActividad]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Error al realizar el check-in: ' . $conn->error]);
    }
    exit;
}

if($accion == 'CapturaCheckOut'){
    // Insertar los datos en la base de datos
    $sql = "INSERT INTO actividad_vehiculo (id_prestamo, id_vehiculo, id_usuario, km_actual, foto_url, fecha_actividad, tipo_actividad, notas, patron, gasolina_actual, ot, detalle_tipo_uso, coordenadas, ruta, costoOv)
            VALUES ('$id_prestamo', '$id_vehiculo', '".$_COOKIE['id_usuario']."', '$km_inicio', '$ruta_destino_inicio', NOW(), 'FINALIZACION', '$notas', '$patron', '$gasActual', '$otRelacionada', '$tipoServicio', '$coordenadas', '$ruta', '$costoOv')";

    if ($conn->query($sql) === TRUE) {
        // Actualizar el estatus del préstamo a 'FINALIZADO'
        $updatePrestamo = "UPDATE prestamos SET estatus = 'FINALIZADO' WHERE id_prestamo = '$id_prestamo'";
        if (!empty($id_prestamo) && $finalizarPrestamo == 'Si') {
            if ($conn->query($updatePrestamo) === TRUE) {
                //echo json_encode(['status' => 'success', 'message' => 'Préstamo actualizado a FINALIZADO.']);
            }
        }

        // Obtener el ID de la última actividad del usuario
            $consultaUltimaActividad = "SELECT id_actividad FROM actividad_vehiculo WHERE id_usuario = '" . $_COOKIE['id_usuario'] . "' ORDER BY fecha_actividad DESC, id_actividad DESC LIMIT 1";
            $resultUltimaActividad = $conn->query($consultaUltimaActividad);
            $idUltimaActividad = null;

            if ($resultUltimaActividad && $resultUltimaActividad->num_rows > 0) {
                $rowUltimaActividad = $resultUltimaActividad->fetch_assoc();
                $idUltimaActividad = $rowUltimaActividad['id_actividad'];
                // Ahora $idUltimaActividad contiene solo el id de la última actividad
            }
        // Procesar imágenes de check-out si existen
            if (isset($_FILES['imgCheckinNuevo'])) {
                subirImagenesCheckin($_FILES['imgCheckinNuevo'], $idUltimaActividad, $id_vehiculo, $conn, $placa, 'checkout');
            }

            // update asignado SI del inventario
            $updateInventario = "UPDATE inventario SET asignado = 'NO' WHERE id_vehiculo = '$id_vehiculo'";
            if ($conn->query($updateInventario) !== TRUE) {
                //echo json_encode(['status' => 'error', 'message' => 'Error al actualizar el vehículo asignado: ' . $conn->error]);
                //exit;
            }

            // Calcular km recorrido de este check-out (origen GPS -> destino actividad/cliente)
            calcularKmCheckinGlobal($conn, $coordenadas, $otRelacionada, $idUltimaActividad);

        echo json_encode(['status' => 'success', 'message' => 'Check-out realizado correctamente.', 'id_actividad' => $idUltimaActividad]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Error al realizar el check-out: ' . $conn->error]);
    }
    exit;
}

if($accion == 'ActividadesPendientes'){
    // Consultar las actividades pendientes de inicio para el usuario actual
    $sql = "SELECT
                av_ultima.id_usuario,
                av_ultima.id_vehiculo,
                i.placa,
                i.marca,
                i.modelo,
                av_ultima.notas,
                av_ultima.tipo_actividad AS ultima_actividad_registrada,
                av_ultima.fecha_actividad AS fecha_ultima_actividad,
                av_ultima.patron,
                av_ultima.ot,
                av_ultima.detalle_tipo_uso,
                av_ultima.id_prestamo,
                av_ultima.km_actual,
                av_ultima.gasolina_actual                
            FROM
                actividad_vehiculo av_ultima
            INNER JOIN
                inventario i ON av_ultima.id_vehiculo = i.id_vehiculo
            WHERE
                av_ultima.id_usuario = $_COOKIE[id_usuario]
                AND av_ultima.fecha_actividad = (
                    SELECT MAX(av_max.fecha_actividad)
                    FROM actividad_vehiculo av_max
                    WHERE av_max.id_usuario = av_ultima.id_usuario
                    AND av_max.id_vehiculo = av_ultima.id_vehiculo
                )
                AND av_ultima.tipo_actividad = 'INICIO'";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        $actividades = [];
        while ($row = $result->fetch_assoc()) {
        $actividades[] = $row;
        }
        echo json_encode($actividades);
    } else {
        echo json_encode(['status' => 'success', 'data' => []]);
    }
    exit;
}

/**
 * Vista "Check-ins" del menú: los check-in en crudo. La ven todos los usuarios, pero
 * cada quien solo recibe lo que le corresponde:
 *   - verTodosVehiculo: toda la flota.
 *   - El resto: sus propios registros (en cualquier vehículo), todos los de los
 *     vehículos de los que es dueño o asignado, y los de un vehículo que tenga en
 *     préstamo AUTORIZADO / EN CURSO, pero solo desde el día en que inició el préstamo.
 *
 * Deliberadamente NO cruza INICIO con FINALIZACION como hace 'Actividades' más abajo.
 * Ese cruce solo devuelve viajes cerrados y los usuarios no cierran la actividad: de
 * 379 INICIO hay 312 FINALIZACION, así que un listado por pares esconde justo los
 * registros que hay que auditar. Aquí sale una fila por registro.
 *
 * ultimo_uso = 1 marca el check-in más reciente de cada vehículo: quien lo usó por última
 * vez. Reemplaza al antiguo 'abierto' (INICIO sin FINALIZACION del mismo usuario), que
 * dejó de tener sentido al quitar el check-out: casi cualquier entrada salía "Abierto"
 * para siempre y se leía como un pendiente. Es el mismo criterio con el que se cierran
 * los préstamos: el siguiente check-in del vehículo, de quien sea.
 *
 * El alcance se decide en servidor con accesos_especiales y el id_usuario de la sesión
 * (nunca con la cookie `rol`, que la escribe el cliente). Ver includes/api_bootstrap.php.
 * Como el filtro va en el WHERE, pedir un id_vehiculo ajeno solo devuelve los registros
 * propios de ese vehículo.
 */
if ($accion == 'consultarCheckins') {
    $verTodos = tieneAccesoEspecial($conn, $_COOKIE['noEmpleado'] ?? 0, 'verTodosVehiculo');
    // api_bootstrap ya normalizó id_usuario desde id_usuarioL. Sin id no se consulta:
    // hay préstamos con id_usuario = 0 y un usuario sin id empataría con ellos.
    $idU = intval($_COOKIE['id_usuario'] ?? 0);
    if ((!$verTodos || filtroEquipoPost() === 'mio') && $idU <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Tu sesión expiró. Vuelve a iniciar sesión.']);
        exit;
    }

    $desde = $_POST['desde'] ?? '';
    $hasta = $_POST['hasta'] ?? '';
    $idVeh = intval($_POST['id_vehiculo'] ?? 0);

    // Por defecto los últimos 30 días: la tabla crece sin tope y traerla completa
    // castiga al navegador del que abre la vista.
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) $desde = date('Y-m-d', strtotime('-30 days'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) $hasta = date('Y-m-d');

    $tipos  = "ss";
    $params = [$desde, $hasta];

    $filtroVeh = "";
    if ($idVeh > 0) {
        $filtroVeh = " AND av.id_vehiculo = ? ";
        $tipos    .= "i";
        $params[]  = $idVeh;
    }

    // Del préstamo solo se ve desde el día en que inició, nada del historial anterior.
    $propio = "(av.id_usuario = ?
                OR av.id_vehiculo IN (SELECT id_vehiculo FROM inventario WHERE id_usuario = ? OR id_us_asignado = ?)
                OR EXISTS (SELECT 1 FROM prestamos p
                           WHERE p.id_vehiculo = av.id_vehiculo AND p.id_usuario = ?
                             AND p.estatus IN ('AUTORIZADO', 'EN CURSO')
                             AND av.fecha_actividad >= DATE(p.fecha_inc_prestamo)))";

    // Equipo por organigrama (includes/alcance_equipo.php): un jefe ve además todos los
    // check-ins de los vehículos de su gente, de quien sea.
    $alc = alcanceEquipo($conn, $_COOKIE['noEmpleado'] ?? '', filtroEquipoPost());
    $filtroUsuario = "";
    if ($alc['modo'] === 'rama') {
        $filtroUsuario = " AND av.id_vehiculo IN " . listaEnterosSql($alc['vehiculos']) . " ";
    } elseif ($alc['modo'] === 'mio' || !$verTodos) {
        $equipoSql = $alc['vehiculos'] ? " OR av.id_vehiculo IN " . listaEnterosSql($alc['vehiculos']) : "";
        $filtroUsuario = " AND ($propio $equipoSql) ";
        $tipos .= "iiii";
        array_push($params, $idU, $idU, $idU, $idU);
    }

    // El JOIN a usuarios usa MAX(id) porque usuarios.id_usuario NO es único; un LEFT
    // JOIN directo multiplicaría las filas del listado.
    $sql = "SELECT av.id_actividad, av.id_vehiculo, av.tipo_actividad, av.fecha_actividad,
                   av.km_actual, av.gasolina_actual, av.coordenadas, av.foto_url,
                   av.notas, av.ot, av.patron, av.detalle_tipo_uso,
                   inv.placa, inv.marca, inv.modelo,
                   IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),''), u.nombre) AS usuario,
                   -- El desempate por id cubre dos check-ins del mismo segundo.
                   CASE WHEN av.tipo_actividad = 'INICIO' AND NOT EXISTS (
                            SELECT 1 FROM actividad_vehiculo n
                            WHERE n.id_vehiculo = av.id_vehiculo
                              AND n.tipo_actividad = 'INICIO'
                              AND (n.fecha_actividad > av.fecha_actividad
                                   OR (n.fecha_actividad = av.fecha_actividad AND n.id_actividad > av.id_actividad))
                        ) THEN 1 ELSE 0 END AS ultimo_uso
            FROM actividad_vehiculo av
            LEFT JOIN inventario inv ON inv.id_vehiculo = av.id_vehiculo
            LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) u_k ON u_k.id_usuario = av.id_usuario LEFT JOIN mess_rrhh.usuarios u ON u.id = u_k.id
            LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = u.noEmpleado
            WHERE DATE(av.fecha_actividad) BETWEEN ? AND ?
              -- Solo vehículos activos, para todos (también verTodosVehiculo): un vehículo
              -- dado de baja le seguía saliendo a su último responsable. Los inactivos
              -- solo se consultan en la pantalla de Vehículos.
              AND inv.estatus = 'Activo'
              -- Fuera las Salidas automáticas: checkInQR cierra el viaje anterior del
              -- mismo usuario en ese vehículo insertando una FINALIZACION con la misma hora,
              -- km y ubicación que la entrada nueva, y en la lista se veía cada check-in
              -- duplicado. Se ocultan solo aquí; los datos siguen y los usan los
              -- recorridos (entrada -> salida) del detalle de recargas.
              AND NOT (av.tipo_actividad = 'FINALIZACION' AND EXISTS (
                    SELECT 1 FROM actividad_vehiculo ini
                    WHERE ini.tipo_actividad = 'INICIO'
                      AND ini.id_usuario = av.id_usuario
                      AND ini.id_vehiculo = av.id_vehiculo
                      AND ini.fecha_actividad = av.fecha_actividad))
            $filtroVeh
            $filtroUsuario
            ORDER BY av.fecha_actividad DESC, av.id_actividad DESC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'Error al preparar la consulta.']);
        exit;
    }
    $stmt->bind_param($tipos, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    $checkins = [];
    while ($row = $res->fetch_assoc()) $checkins[] = $row;
    $stmt->close();

    echo json_encode(['status' => 'success', 'desde' => $desde, 'hasta' => $hasta, 'checkins' => $checkins]);
    exit;
}

if($accion == 'Actividades'){
    // Consultar las actividades del usuario actual
    /*$sql = "SELECT av.*, i.placa, i.marca, i.modelo, (select u.nombre from usuarios u where u.id_usuario = av.id_usuario) as usuario
        FROM actividad_vehiculo av
        INNER JOIN inventario i ON av.id_vehiculo = i.id_vehiculo        
        WHERE av.id_usuario = '".$_COOKIE['id_usuario']."'";
    $result = $conn->query($sql);*/
    $sql = "SELECT 
                i.id_usuario,
                i.id_vehiculo,
                i.id_actividad AS actividad_inicio,
                f.id_actividad AS actividad_fin,
                i.km_actual AS km_inicio,
                f.km_actual AS km_final,
                f.km_actual - i.km_actual AS km_recorridos,
                i.fecha_actividad AS Fecha_Inicio,
                f.fecha_actividad AS Fecha_Fin,
                inv.placa, inv.marca, inv.modelo,
                IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),'' ), inv.usuario) AS usuario,
                f.notas AS notasF, 
                i.notas AS notasI,
                f.ot
            FROM actividad_vehiculo i
            JOIN actividad_vehiculo f
                ON i.id_vehiculo = f.id_vehiculo
                AND i.id_usuario = f.id_usuario 
                AND f.tipo_actividad = 'FINALIZACION'
                AND f.fecha_actividad = (
                    SELECT MIN(fecha_actividad)
                    FROM actividad_vehiculo
                    WHERE tipo_actividad = 'FINALIZACION'
                    AND id_vehiculo = i.id_vehiculo
                    AND id_usuario = i.id_usuario
                    AND fecha_actividad > i.fecha_actividad
                )
            INNER JOIN inventario inv ON i.id_vehiculo = inv.id_vehiculo
            LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) cv_u_k ON cv_u_k.id_usuario = inv.id_usuario LEFT JOIN mess_rrhh.usuarios cv_u ON cv_u.id = cv_u_k.id
            LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = cv_u.noEmpleado
            WHERE i.tipo_actividad = 'INICIO'
                AND inv.estatus = 'Activo'
                AND inv.id_vehiculo IN (SELECT id_vehiculo FROM inventario WHERE id_usuario = '".$_COOKIE['id_usuario']."')";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        $actividades = [];
        while ($row = $result->fetch_assoc()) {
            $actividades[] = $row;
        }
        echo json_encode(['status' => 'success', 'actividades' => $actividades]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'No se encontraron actividades.']);
    }
    exit;
}

if($accion == 'ActividadesCalendario'){
    // Consultar las actividades del usuario actual
    $sql ="WITH ActividadesOrdenadas AS (
        SELECT
            av.*,
            ROW_NUMBER() OVER (PARTITION BY av.id_usuario, av.id_vehiculo ORDER BY av.fecha_actividad, av.id_actividad) as rn,
            LEAD(av.tipo_actividad) OVER (PARTITION BY av.id_usuario, av.id_vehiculo ORDER BY av.fecha_actividad, av.id_actividad) as siguiente_tipo_actividad,
            LEAD(av.fecha_actividad) OVER (PARTITION BY av.id_usuario, av.id_vehiculo ORDER BY av.fecha_actividad, av.id_actividad) as siguiente_fecha_actividad,
            LEAD(av.km_actual) OVER (PARTITION BY av.id_usuario, av.id_vehiculo ORDER BY av.fecha_actividad, av.id_actividad) as siguiente_km_actual,
            LEAD(av.gasolina_actual) OVER (PARTITION BY av.id_usuario, av.id_vehiculo ORDER BY av.fecha_actividad, av.id_actividad) as siguiente_gasolina_actual,
            LEAD(av.foto_url) OVER (PARTITION BY av.id_usuario, av.id_vehiculo ORDER BY av.fecha_actividad, av.id_actividad) as siguiente_foto_url,
            LEAD(av.notas) OVER (PARTITION BY av.id_usuario, av.id_vehiculo ORDER BY av.fecha_actividad, av.id_actividad) as siguiente_notas,
            LEAD(av.patron) OVER (PARTITION BY av.id_usuario, av.id_vehiculo ORDER BY av.fecha_actividad, av.id_actividad) as siguiente_patron,
            LEAD(av.ot) OVER (PARTITION BY av.id_usuario, av.id_vehiculo ORDER BY av.fecha_actividad, av.id_actividad) as siguiente_ot,
            LEAD(av.id_actividad) OVER (PARTITION BY av.id_usuario, av.id_vehiculo ORDER BY av.fecha_actividad, av.id_actividad) as id_actividad_fin,
            LEAD(av.id_prestamo) OVER (PARTITION BY av.id_usuario, av.id_vehiculo ORDER BY av.fecha_actividad, av.id_actividad) as id_prestamo_fin
            -- Agrega más columnas de LEAD si necesitas más datos de la fila 'FIN'
        FROM
            actividad_vehiculo av
        WHERE av.id_usuario = '$_COOKIE[id_usuario]' -- Considera un usuario específico como en tu ejemplo
    )
    SELECT
        ao.id_usuario,
        ao.id_vehiculo,
        i.placa,
        i.marca,
        i.modelo,
        ao.id_actividad AS id_actividad_inicio,
        ao.id_prestamo AS id_prestamo_inicio,
        ao.tipo_actividad AS tipo_actividad_inicio,
        ao.fecha_actividad AS fecha_inicio,
        ao.km_actual AS km_inicio,
        ao.gasolina_actual AS gasolina_inicio,
        ao.coordenadas AS coordenadas_inicio,
        ao.foto_url AS foto_url_inicio,
        ao.notas AS notas_inicio,
        ao.patron AS patron_inicio,
        ao.ot AS ot_inicio,
        COALESCE(NULLIF(TRIM(REPLACE(CONCAT(IFNULL(u.nombres,''),' ',IFNULL(u.apellidos,'')),'  ',' ')),''), TRIM(u.nombre)) AS nombre,
        -- Datos de la FINALIZACION
        CASE WHEN ao.siguiente_tipo_actividad = 'FINALIZACION' THEN ao.id_actividad_fin ELSE NULL END AS id_actividad_fin,
        CASE WHEN ao.siguiente_tipo_actividad = 'FINALIZACION' THEN ao.id_prestamo_fin ELSE NULL END AS id_prestamo_fin,
        CASE WHEN ao.siguiente_tipo_actividad = 'FINALIZACION' THEN ao.siguiente_tipo_actividad ELSE NULL END AS tipo_actividad_fin,
        CASE WHEN ao.siguiente_tipo_actividad = 'FINALIZACION' THEN ao.siguiente_fecha_actividad ELSE NULL END AS fecha_fin,
        CASE WHEN ao.siguiente_tipo_actividad = 'FINALIZACION' THEN ao.siguiente_km_actual ELSE NULL END AS km_fin,
        CASE WHEN ao.siguiente_tipo_actividad = 'FINALIZACION' THEN ao.siguiente_gasolina_actual ELSE NULL END AS gasolina_fin,
        -- No hay 'coordenadas_fin' si solo se registra al inicio
        CASE WHEN ao.siguiente_tipo_actividad = 'FINALIZACION' THEN ao.siguiente_foto_url ELSE NULL END AS foto_url_fin,
        CASE WHEN ao.siguiente_tipo_actividad = 'FINALIZACION' THEN ao.siguiente_notas ELSE NULL END AS notas_fin,
        CASE WHEN ao.siguiente_tipo_actividad = 'FINALIZACION' THEN ao.siguiente_patron ELSE NULL END AS patron_fin,
        CASE WHEN ao.siguiente_tipo_actividad = 'FINALIZACION' THEN ao.siguiente_ot ELSE NULL END AS ot_fin
    FROM
        ActividadesOrdenadas ao
    INNER JOIN inventario i ON ao.id_vehiculo = i.id_vehiculo
    LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) u_k ON u_k.id_usuario = ao.id_usuario LEFT JOIN mess_rrhh.usuarios u ON u.id = u_k.id
    WHERE ao.tipo_actividad = 'INICIO' AND i.estatus = 'Activo'
    ORDER BY ao.id_usuario, ao.id_vehiculo, ao.fecha_actividad;";
        /*$sql = "SELECT av.*, i.placa, i.marca, i.modelo, (select u.nombre from usuarios u where u.id_usuario = av.id_usuario) as usuario
            FROM actividad_vehiculo av
            INNER JOIN inventario i ON av.id_vehiculo = i.id_vehiculo        
            WHERE av.id_usuario = '".$_COOKIE['id_usuario']."'";*/
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        $actividades = [];
        while ($row = $result->fetch_assoc()) {
            $actividades[] = $row;
        }
        echo json_encode(['status' => 'success', 'actividades' => $actividades]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'No se encontraron actividades.']);
    }
    exit;
}

if($accion == 'ActividadesCalendarioPlaneadas'){
    // Consultar las actividades planeadas del usuario actual
    $sql = "SELECT p.fecha_inc_prestamo, p.fecha_fin_prestamo, p.motivo_us, p.detalle_tipo_uso, p.estatus, COALESCE(NULLIF(TRIM(REPLACE(CONCAT(IFNULL(u.nombres,''),' ',IFNULL(u.apellidos,'')),'  ',' ')),''), TRIM(u.nombre)) AS nombre,
                IF(i.placa IS NULL OR i.placa = '', 'Vehiculo por asignar', i.placa) AS placa,
                IF(i.modelo IS NULL OR i.modelo = '', '', i.modelo) AS modelo,
                IF(i.marca IS NULL OR i.marca = '', '', i.marca) AS marca
            FROM prestamos p
            LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) u_k ON u_k.id_usuario = p.id_usuario LEFT JOIN mess_rrhh.usuarios u ON u.id = u_k.id
            LEFT JOIN inventario i ON p.id_vehiculo = i.id_vehiculo
            -- Se conservan los préstamos sin vehículo ('Vehiculo por asignar').
            WHERE i.id_vehiculo IS NULL OR i.estatus = 'Activo'";
    $result = $conn->query($sql);
    if ($result && $result->num_rows > 0) {
        $actividades = [];
        while ($row = $result->fetch_assoc()) {
            $actividades[] = $row;
        }
        echo json_encode(['status' => 'success', 'actividades' => $actividades]);
    }   
}
?>