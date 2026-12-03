<?php
include 'includes/api_bootstrap.php';

$accion = $_POST["accion"] ?? '';

$id_vehiculo = $_POST["id_vehiculo"] ?? null;
$fecha_registro = date("Y-m-d H:i:s");
$id_dueno = $_POST["id_dueno"] ?? null;
$noEmpleado = $_COOKIE['noEmpleado'] ?? null;
$id_usuario = $_COOKIE['id_usuario'] ?? null;
$foto = $_POST["rutaImagen"] ?? null;
$placa = $_POST["placa"] ?? null;
$estatus = $_POST["estatus"] ?? null;

/*---------------------------------------------*/
// Consulta para obtener los vehículos del inventario
if ($_POST['accion'] == 'ver_inventario') {
    $id_usuario_cookie = intval($_COOKIE['id_usuario']);
        $sql = "SELECT id_vehiculo, placa, modelo, marca, anio, COALESCE(NULLIF(TRIM(REPLACE(CONCAT(IFNULL(u.nombres,''),' ',IFNULL(u.apellidos,'')),'  ',' ')),''), TRIM(u.nombre)) as usuario, color
                FROM inventario
                LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) u_k ON u_k.id_usuario = inventario.id_usuario LEFT JOIN mess_rrhh.usuarios u ON u.id = u_k.id
                WHERE (inventario.id_usuario = $id_usuario OR inventario.id_us_asignado = $id_usuario)
                  AND inventario.estatus = 'Activo'";
            
    $result = $conn->query($sql);

    $data = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $data[] = [
                'id_vehiculo' => $row['id_vehiculo'],
                'placa' => $row['placa'],
                'modelo' => $row['modelo'],
                'marca' => $row['marca'],
                'color' => $row['color'],
                'anio' => $row['anio'],
                'usuario' => $row['usuario'] ?? 'Sin asignar',
            ];
        }
    }
    echo json_encode($data);
    exit;
}

// Consulta para obtener los documentos del vehículo
if ($_POST['accion'] == 'documentosVehiculo') {
    $sql = "SELECT inv.placa, inv.modelo, inv.marca, inv.anio, inv.color,
                   IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),'' ), inv.usuario) AS usuario,
                   doc.licencia, doc.tarjeta_circulacion, doc.refrendo_actual, doc.seguro_vehiculo,
                   doc.verificacion_vigente, doc.fecha_registro, doc.fecha_prox, doc.contacto
            FROM inventario inv
            LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) cv_u_k ON cv_u_k.id_usuario = inv.id_usuario LEFT JOIN mess_rrhh.usuarios cv_u ON cv_u.id = cv_u_k.id
            LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = cv_u.noEmpleado
            LEFT JOIN documentacion doc ON inv.id_vehiculo = doc.id_vehiculo
            WHERE inv.id_vehiculo = $id_vehiculo
            ORDER BY doc.fecha_registro DESC
            LIMIT 1";
    $result = $conn->query($sql);

    if ($result->num_rows > 0) {
        $vehiculo = $result->fetch_assoc();
        echo json_encode($vehiculo);
    } else {
        echo json_encode(["error" => "No se encontró información para la placa proporcionada."]);
    }
    exit;
}

// Consulta para obtener los mantenimiento del vehículo 
if ($_POST['accion'] == 'mantenimientoVehiculo') {
    $sql = "SELECT m.fecha_registro, m.tipo_mantenimiento, m.descripcion, m.foto,
                   inv.placa, inv.modelo, inv.marca, inv.anio, inv.color,
                   IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),'' ), inv.usuario) AS usuario
            FROM mantenimientos m
            JOIN inventario inv ON m.id_vehiculo = inv.id_vehiculo
            LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) cv_u_k ON cv_u_k.id_usuario = inv.id_usuario LEFT JOIN mess_rrhh.usuarios cv_u ON cv_u.id = cv_u_k.id
            LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = cv_u.noEmpleado
            WHERE m.id_vehiculo = $id_vehiculo
            ORDER BY m.fecha_registro DESC
            LIMIT 1";
    $result = $conn->query($sql);

    if ($result->num_rows > 0) {
        $mantenimiento = $result->fetch_assoc();
        echo json_encode($mantenimiento);
    } else {
        echo json_encode(["error" => "No se encontró información de mantenimiento."]);
    }
    exit;
}

// Consulta para obtener los siniestros del vehículo 
if ($_POST['accion'] == 'siniestrosVehiculo') {
    $sql = "SELECT s.fecha_registro, s.fecha, FORMAT(s.hora, 'HH:mm:ss') AS hora, s.lugar, s.descripcion, s.partes_dañadas, s.ubicacion_vehiculo, f.imagen,
                   inv.placa, inv.modelo, inv.marca, inv.anio, inv.color,
                   IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),'' ), inv.usuario) AS usuario
            FROM siniestros s
            LEFT JOIN fotos f ON s.id_siniestro = f.id_formato
            LEFT JOIN inventario inv ON s.id_vehiculo = inv.id_vehiculo
            LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) cv_u_k ON cv_u_k.id_usuario = inv.id_usuario LEFT JOIN mess_rrhh.usuarios cv_u ON cv_u.id = cv_u_k.id
            LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = cv_u.noEmpleado
            WHERE s.id_vehiculo = $id_vehiculo
            ORDER BY s.fecha_registro DESC
            LIMIT 4";
    $result = $conn->query($sql);

    if ($result->num_rows > 0) {
        $siniestros = [];
        while ($row = $result->fetch_assoc()) {
            $siniestros[] = $row;
        }
        echo json_encode($siniestros);
    } else {
        echo json_encode(["error" => "No se encontró información de siniestros."]);
    }
    exit;
}

//Llena la tabla ver siniestros x vehiculo
if ($_POST['accion'] == 'verSiniestrosXVehiculo') {
    $sql = "SELECT 
                s.*, 
                GROUP_CONCAT(f.imagen) AS imagenes
            FROM siniestros s
            LEFT JOIN fotos f ON s.id_siniestro = f.id_formato
            WHERE s.id_vehiculo = $id_vehiculo
            GROUP BY s.id_siniestro
            ORDER BY s.fecha_registro DESC";
    $result = $conn->query($sql);

    if ($result->num_rows > 0) {
        $siniestros = [];
        while ($row = $result->fetch_assoc()) {
            // Convertir las imágenes concatenadas en un array
            $row['imagenes'] = isset($row['imagenes']) ? explode(',', $row['imagenes']) : [];
            $siniestros[] = $row;
        }
        echo json_encode($siniestros);
    } else {
        echo json_encode(["error" => "No se encontró información de siniestros."]);
    }
    exit;
}

// Consulta para obtener los registros de documentación
if ($_POST['accion'] == 'verDocumentacionXVehiculo') {
    $id_usuario_int  = intval($id_usuario);
    $noEmpleado_int  = intval($noEmpleado);

    // Verificar acceso especial para ver todos los vehículos
    $tieneAccesoTotal = false;
    $stmtAcc = $conn->prepare("SELECT id FROM mess_rrhh.accesos_especiales WHERE noEmpleado = ? AND sistema = 'ctrlVehicular' AND opcion = 'verTodosVehiculo' AND estatus = 1 LIMIT 1");
    if ($stmtAcc) {
        $stmtAcc->bind_param("i", $noEmpleado_int);
        $stmtAcc->execute();
        $stmtAcc->store_result();
        $tieneAccesoTotal = $stmtAcc->num_rows > 0;
        $stmtAcc->close();
    }

    // Equipo por organigrama (includes/alcance_equipo.php): un jefe ve además la
    // documentación de los vehículos de su gente.
    $alc = alcanceEquipo($conn, $noEmpleado, filtroEquipoPost());
    $equipoSql = $alc['vehiculos'] ? " OR inv.id_vehiculo IN " . listaEnterosSql($alc['vehiculos']) : "";

    // Solo vehículos activos, también con acceso total: los dados de baja solo se
    // consultan en la pantalla de Vehículos.
    if ($alc['modo'] === 'rama') {
        $whereClause = "WHERE inv.id_vehiculo IN " . listaEnterosSql($alc['vehiculos']) . " AND inv.estatus = 'Activo'";
    } elseif ($tieneAccesoTotal && $alc['modo'] !== 'mio') {
        $whereClause = "WHERE inv.estatus = 'Activo'";
    } else {
        $whereClause = "WHERE (inv.id_usuario = $id_usuario_int OR inv.id_us_asignado = $id_usuario_int $equipoSql) AND inv.estatus = 'Activo'";
    }

    $sql = "SELECT doc.id, doc.id_vehiculo, doc.fecha_registro, doc.id_usuario_registro, doc.contacto,
                   doc.fecha_prox, doc.licencia, doc.tarjeta_circulacion, doc.refrendo_actual, doc.seguro_vehiculo, doc.verificacion_vigente,
                   inv.id_usuario, inv.placa, inv.modelo, inv.marca, inv.anio, inv.color,
                   IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),'' ), inv.usuario) AS usuario
            FROM documentacion doc
            LEFT JOIN inventario inv ON doc.id_vehiculo = inv.id_vehiculo
            LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) cv_u_k ON cv_u_k.id_usuario = inv.id_usuario LEFT JOIN mess_rrhh.usuarios cv_u ON cv_u.id = cv_u_k.id
            LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = cv_u.noEmpleado
            $whereClause
            ORDER BY doc.fecha_registro ASC";
    $result = $conn->query($sql);

    $documentos = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $documentos[] = $row;
        }
    }
    echo json_encode($documentos);
    exit;
}

// Consulta para obtener los registros de mantenimiento
if ($_POST['accion'] == 'verMantenimientoXVehiculo') {
    $idU = intval($id_usuario);

    // Equipo por organigrama (includes/alcance_equipo.php): un jefe ve además los
    // mantenimientos de los vehículos de su gente. Solo para consultar: es_mio dice a la
    // vista en cuáles puede marcar "realizado" (los que pidió él, como antes).
    $alc = alcanceEquipo($conn, $noEmpleado, filtroEquipoPost());
    if ($alc['modo'] === 'rama') {
        $condicion = "mant.id_vehiculo IN " . listaEnterosSql($alc['vehiculos']);
    } else {
        $equipoSql = $alc['vehiculos'] ? " OR mant.id_vehiculo IN " . listaEnterosSql($alc['vehiculos']) : "";
        $condicion = "(mant.solicitante = $idU $equipoSql)";
    }

    // Preparada: antes el estatus del POST iba concatenado entre comillas directo al SQL.
    $stmt = $conn->prepare(
        "SELECT mant.*, mant.VoBo_jefe, inv.id_us_asignado, inv.placa, inv.modelo, inv.marca, inv.anio, inv.color,
                IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),'' ), inv.usuario) AS usuario,
                CASE WHEN mant.solicitante = $idU THEN 1 ELSE 0 END AS es_mio,
                TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))) AS nombre_dueno
         FROM mantenimientos mant
         LEFT JOIN inventario inv ON mant.id_vehiculo = inv.id_vehiculo
         LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) cv_u_k ON cv_u_k.id_usuario = inv.id_usuario LEFT JOIN mess_rrhh.usuarios cv_u ON cv_u.id = cv_u_k.id
         LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = cv_u.noEmpleado
         WHERE $condicion AND mant.VoBo_jefe = ? AND inv.estatus = 'Activo'
         ORDER BY mant.fecha_registro DESC"
    );
    $mantenimientos = [];
    if ($stmt) {
        $estatusMant = (string) $estatus;
        $stmt->bind_param("s", $estatusMant);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $mantenimientos[] = $row;
        }
        $stmt->close();
    }
    echo json_encode($mantenimientos);
    exit;
}

// Actualiza el estado de mantenimiento a "REALIZADO"
if($_POST['accion'] == 'mantenimientoRealizado'){
    $id_mantenimiento = $_POST['id_mantenimiento'];
    $sql = "UPDATE mantenimientos SET VoBo_jefe = 'REALIZADO' WHERE id_mantenimiento = $id_mantenimiento";
    if ($conn->query($sql) === TRUE) {
        echo json_encode(["success" => true]);
    } else {
        echo json_encode(["error" => "Error al actualizar el mantenimiento: " . $conn->error]);
    }
    exit;
}
?>