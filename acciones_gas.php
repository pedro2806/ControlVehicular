<?php
include 'includes/api_bootstrap.php';

$id_usuario = $_COOKIE['id_usuario'] ?? null;
$noEmpleado = $_COOKIE['noEmpleado'] ?? null;
$id_vehiculo = isset($_POST['id_vehiculo']) ? $_POST['id_vehiculo'] : null;

$accion = isset($_POST['accion']) ? $_POST['accion'] : null;

$placa = isset($_POST['placa']) ? $_POST['placa'] : null;
$monto = isset($_POST['monto']) ? $_POST['monto'] : null;
$pagos = isset($_POST['pagos']) ? $_POST['pagos'] : null;
$saldo = isset($_POST['saldo']) ? $_POST['saldo'] : null;
$km_actual = isset($_POST['km_actual']) ? $_POST['km_actual'] : null;
$fecha_carga = isset($_POST['fecha_carga']) ? $_POST['fecha_carga'] : null;
$fecha_registro = isset($_POST['fecha_registro']) ? $_POST['fecha_registro'] : null;

    /**
     * Conjunto de vehículos que el usuario puede consultar en gasolina.
     * Replica el criterio de consultarInventario (acciones_siniestro.php):
     * super usuario = acceso registrarMantenimiento con inf_adicional='TODAS'.
     * Devuelve ['todas'=>bool, 'ids'=>int[]].
     */
    function vehiculosPermitidosGas($conn, $id_usuario, $noEmpleado) {
        $id_usuario = intval($id_usuario);
        $noEmpleado = intval($noEmpleado);

        $infAdicional = null;
        $stmtReg = $conn->prepare("SELECT inf_adicional FROM mess_rrhh.accesos_especiales WHERE noEmpleado = ? AND sistema = 'ctrlVehicular' AND opcion = 'registrarMantenimiento' AND estatus = 1 LIMIT 1");
        if ($stmtReg) {
            $stmtReg->bind_param("i", $noEmpleado);
            $stmtReg->execute();
            $rowReg = $stmtReg->get_result()->fetch_assoc();
            if ($rowReg && !empty($rowReg['inf_adicional']) && $rowReg['inf_adicional'] !== '-') {
                $infAdicional = trim($rowReg['inf_adicional']);
            }
            $stmtReg->close();
        }

        if ($infAdicional === 'TODAS') {
            return ['todas' => true, 'ids' => []];
        }

        $areas = [];
        $deptos = [];
        if ($infAdicional) {
            foreach (array_map('trim', explode(',', $infAdicional)) as $item) {
                if (stripos($item, 'LAB:') === 0) {
                    $id = (int) substr($item, 4);
                    if ($id > 0) $deptos[] = $id;
                } else {
                    $areas[] = $conn->real_escape_string($item);
                }
            }
        }

        // Solo vehículos activos: los dados de baja solo se consultan en Vehículos.
        $sql = "SELECT inv.id_vehiculo FROM inventario inv
                WHERE (inv.id_us_asignado = $id_usuario OR inv.id_usuario = $id_usuario) AND inv.estatus = 'Activo'
                UNION
                SELECT inv.id_vehiculo FROM prestamos p
                INNER JOIN inventario inv ON p.id_vehiculo = inv.id_vehiculo
                WHERE p.id_usuario = $id_usuario AND p.estatus = 'AUTORIZADO' AND inv.estatus = 'Activo'";
        if (!empty($areas)) {
            $areasEsc = implode("','", $areas);
            $sql .= " UNION SELECT inv.id_vehiculo FROM inventario inv WHERE inv.area IN ('$areasEsc') AND inv.estatus = 'Activo'";
        }
        if (!empty($deptos)) {
            $deptosEsc = implode(',', $deptos);
            $sql .= " UNION SELECT inv.id_vehiculo FROM inventario inv INNER JOIN mess_rrhh.usuarios us ON inv.id_usuario = us.id_usuario WHERE us.departamento IN ($deptosEsc) AND inv.estatus = 'Activo'";
        }

        $ids = [];
        $res = $conn->query($sql);
        if ($res) { while ($r = $res->fetch_assoc()) { $ids[] = intval($r['id_vehiculo']); } }

        // Más los vehículos de su gente (organigrama, includes/alcance_equipo.php): un jefe
        // consulta su historial de cargas. Solicitar reposición sigue con su propia regla
        // (evaluarReposicion), así que esto no le da acciones nuevas.
        $ids = array_values(array_unique(array_merge($ids, alcanceEquipo($conn, (string) $noEmpleado)['vehiculos'])));
        return ['todas' => false, 'ids' => $ids];
    }

    /* =========================== CICLOS DE TARJETA ===========================
     *
     * Un ciclo es el periodo de vida de un crédito: desde que se abona dinero a la
     * tarjeta hasta que se abona el siguiente. Cada abono abre un ciclo nuevo, también
     * los parciales.
     *
     * Antes esto se adivinaba de dos formas, las dos frágiles: el correo de solicitud
     * buscaba la última carga con `monto >= 4000`, y el detalle de la solicitud tomaba
     * una ventana de fechas entre solicitudes aprobadas. Ninguna de las dos aguanta una
     * recarga parcial, y la de los 4000 además ignora las tarjetas que nunca se llenan
     * (en la BD hay ciclos que arrancan en 748.77 y en 1493.92).
     *
     * Recordar que en carga_gasolina `monto` es el saldo ANTES de la carga y `saldo` el
     * que queda después. Desde el 02/12/2026 los dos los calcula el servidor: una carga
     * no puede pasar del saldo de la tarjeta, así que ya no se deducen abonos de las
     * cargas (los ciclos DETECTADO que existen son de antes).
     *
     * El crédito estándar es la constante CREDITO_TARJETA de includes/api_bootstrap.php.
     */

    /**
     * ¿Puede este usuario pedir reposición de crédito para este vehículo?
     *
     * Una sola regla para los dos lados: solicitarReposicionGas la aplica y
     * obtenerHistorialGas la manda a la vista, que solo pinta el resultado. Antes cada
     * lado tenía la suya: la pantalla bloqueaba la tarjeta llena y a quien no hizo la
     * última carga, pero el servidor solo revisaba que no hubiera otra solicitud abierta,
     * así que bastaba mandar la petición directo para saltarse lo demás.
     *
     * En orden: vehículo activo → tiene saldo registrado → tarjeta no llena → sin otra
     * solicitud en trámite → quien pide es el responsable (dueño o asignado, que siempre
     * puede) o quien hizo la última carga.
     * Se puede pedir con cualquier saldo debajo del crédito: el tope de 25% ($1,000) del
     * 2026-10-26 se quitó el 2026-11-25.
     * La tarjeta llena va ANTES que la solicitud en trámite porque una PARCIAL puede
     * quedarse abierta aunque el crédito ya se haya completado por otra vía.
     *
     * El saldo es el del ciclo abierto (saldoActualTarjeta), nunca el que manda el
     * navegador: ese puede venir desactualizado o alterado y es el que se guardaba en la
     * solicitud y se mandaba en el correo.
     *
     * @return array{puede: bool, motivo: string, mensaje: string, saldo: ?float}
     */
    function evaluarReposicion($conn, $idVeh, $idUsr) {
        $idVeh  = intval($idVeh);
        $idUsr  = intval($idUsr);
        $res = function ($puede, $motivo, $mensaje, $saldo = null) {
            return ['puede' => $puede, 'motivo' => $motivo, 'mensaje' => $mensaje, 'saldo' => $saldo];
        };

        $stmt = $conn->prepare(
            "SELECT id_usuario, id_us_asignado, TRIM(estatus) AS estatus, TRIM(usuario) AS usuario
             FROM inventario WHERE id_vehiculo = ? LIMIT 1"
        );
        $stmt->bind_param("i", $idVeh);
        $stmt->execute();
        $veh = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$veh || $veh['estatus'] !== 'Activo') {
            return $res(false, 'vehiculo', 'El vehículo no existe o está dado de baja.');
        }

        // Quién hizo la última carga: la de mayor id, el mismo criterio que la vista.
        $stmt = $conn->prepare(
            "SELECT id_usuario, saldo FROM carga_gasolina WHERE id_vehiculo = ? ORDER BY id DESC LIMIT 1"
        );
        $stmt->bind_param("i", $idVeh);
        $stmt->execute();
        $ultima = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // Sin ciclo de tarjeta se cae al saldo de la última carga, igual que la vista.
        $saldo = saldoActualTarjeta($conn, $idVeh);
        if ($saldo === null) {
            if (!$ultima) return $res(false, 'sin_cargas', 'Este vehículo todavía no tiene cargas registradas.');
            $saldo = (float) $ultima['saldo'];
        }
        $saldo = round((float) $saldo, 2);

        if ($saldo >= CREDITO_TARJETA - 0.01) {
            return $res(false, 'al_corriente', 'La tarjeta está al corriente: no hay nada que reponer.', $saldo);
        }

        $stmt = $conn->prepare(
            "SELECT 1 FROM solicitudes_gas
             WHERE id_vehiculo = ? AND estatus IN ('PENDIENTE', 'PARCIAL') LIMIT 1"
        );
        $stmt->bind_param("i", $idVeh);
        $stmt->execute();
        $enTramite = (bool) $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($enTramite) {
            return $res(false, 'en_tramite', 'Este vehículo ya tiene una solicitud de reposición en trámite.', $saldo);
        }

        $esResponsable   = $idUsr > 0 && ($idUsr === intval($veh['id_usuario']) || $idUsr === intval($veh['id_us_asignado']));
        $hizoUltimaCarga = $idUsr > 0 && $ultima && $idUsr === intval($ultima['id_usuario']);
        if ($esResponsable || $hizoUltimaCarga) {
            return $res(true, 'ok', '', $saldo);
        }

        return $res(false, 'no_autorizado',
            'La solicita el responsable del vehículo' . ($veh['usuario'] !== '' ? ' (' . $veh['usuario'] . ')' : '')
            . ' o quien hizo la última carga.', $saldo);
    }

    /**
     * Lo que se lleva abonado a una solicitud, sumando todas sus recargas.
     *
     * Una solicitud puede recibir varios abonos parciales antes de quedar cubierta, y cada
     * abono abre su propio ciclo, así que el acumulado sale de ahí.
     */
    function abonadoDeSolicitud($conn, $idSolicitud) {
        $stmt = $conn->prepare("SELECT IFNULL(SUM(monto_abonado), 0) AS total
                                FROM ciclos_tarjeta WHERE id_solicitud = ?");
        if (!$stmt) return 0.0;
        $stmt->bind_param("i", $idSolicitud);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (float) ($row['total'] ?? 0);
    }

    /** Ciclo abierto del vehículo, o null si no tiene. */
    function cicloAbiertoTarjeta($conn, $id_vehiculo) {
        $stmt = $conn->prepare(
            "SELECT id_ciclo, saldo_inicial, fecha_inicio FROM ciclos_tarjeta
             WHERE id_vehiculo = ? AND estatus = 'ABIERTO'
             ORDER BY fecha_inicio DESC, id_ciclo DESC LIMIT 1"
        );
        if (!$stmt) return null;
        $stmt->bind_param("i", $id_vehiculo);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    /**
     * Cierra el ciclo abierto (si hay) y abre uno nuevo. Devuelve el id del nuevo.
     *
     * $origen: 'APROBACION' cuando lo dispara una recarga autorizada, 'INICIAL' para el
     * primer ciclo. 'DETECTADO' (deducido de una carga cuyo monto subió) ya no se abre
     * desde el 02/12/2026, pero quedan ciclos así en la BD.
     */
    function abrirCicloTarjeta($conn, $id_vehiculo, $fecha, $saldoInicial, $montoAbonado, $origen, $idSolicitud = null, $idUsuario = null) {
        $idVeh = intval($id_vehiculo);

        // Cerrar-y-abrir tiene que ser atómico. Antes eran dos consultas sueltas, sin
        // transacción ni bloqueo, y con dos defectos:
        //
        //   1. Se cerraba UN solo ciclo, el que devolvía cicloAbiertoTarjeta() con LIMIT 1.
        //      Si por lo que fuera ya había dos abiertos, se cerraba uno y se abría otro:
        //      el problema se perpetuaba solo.
        //   2. Entre el SELECT y el INSERT no había nada. Dos peticiones simultáneas del
        //      mismo vehículo —dos aprobaciones, un doble clic, dos cargas a la vez— leían
        //      las dos el mismo ciclo abierto, lo cerraban las dos e insertaban las dos.
        //
        // Ahora: transacción, se bloquean las filas del vehículo con FOR UPDATE para que la
        // segunda petición espere, y se cierran TODOS los abiertos, no solo el último.
        $conn->begin_transaction();
        try {
            $lock = $conn->prepare(
                "SELECT id_ciclo FROM ciclos_tarjeta
                  WHERE id_vehiculo = ? AND estatus = 'ABIERTO' FOR UPDATE"
            );
            $lock->bind_param("i", $idVeh);
            $lock->execute();
            $lock->get_result();
            $lock->close();

            $cerrar = $conn->prepare(
                "UPDATE ciclos_tarjeta SET fecha_fin = ?, estatus = 'CERRADO'
                  WHERE id_vehiculo = ? AND estatus = 'ABIERTO'"
            );
            $cerrar->bind_param("si", $fecha, $idVeh);
            $cerrar->execute();
            $cerrar->close();

            $stmt = $conn->prepare(
                "INSERT INTO ciclos_tarjeta
                    (id_vehiculo, fecha_inicio, saldo_inicial, monto_abonado, id_solicitud, id_usuario, origen, estatus)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'ABIERTO')"
            );
            $stmt->bind_param("isddiis", $idVeh, $fecha, $saldoInicial, $montoAbonado, $idSolicitud, $idUsuario, $origen);
            $stmt->execute();
            $id = $conn->insert_id;
            $stmt->close();

            $conn->commit();
            return intval($id);
        } catch (Throwable $e) {
            $conn->rollback();
            // Incluye el choque contra uk_ciclo_abierto, el índice que impide dos ciclos
            // abiertos del mismo vehículo: si otra petición ganó la carrera, esta no abre
            // un segundo ciclo, se queda sin hacer nada y lo deja registrado.
            error_log("abrirCicloTarjeta: no se pudo abrir ciclo del vehículo $idVeh - " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Ciclo al que pertenece una carga del día (no atrasada): el ciclo abierto, o uno
     * INICIAL con el crédito estándar si el vehículo nunca ha tenido crédito.
     *
     * Antes, si el monto del formulario era mayor al saldo del ciclo abierto, se suponía
     * una recarga hecha fuera del sistema y se abría un ciclo DETECTADO. Como verPlaca()
     * prellenaba $4,000 con el saldo en 0, cualquier carga sin saldo inventaba un abono;
     * y una carga mayor al saldo lo dejaba en negativo (14 desde octubre, revisado el
     * 02/12/2026). Ahora una carga no puede pasar del saldo (registraGas lo valida) y las
     * recargas solo entran al aprobar una solicitud.
     */
    function resolverCicloParaCarga($conn, $id_vehiculo, $fecha, $idUsuario) {
        $abierto = cicloAbiertoTarjeta($conn, $id_vehiculo);
        if ($abierto) return intval($abierto['id_ciclo']);

        return abrirCicloTarjeta($conn, $id_vehiculo, $fecha, CREDITO_TARJETA, null, 'INICIAL', null, $idUsuario);
    }

    /**
     * Lo que le queda al crédito en el que caerá una carga, sin escribir nada.
     *
     * registraGas lo usa para rechazar un importe mayor ANTES de tocar la BD, con las
     * mismas reglas que deciden el ciclo de la carga:
     *   - atrasada ($cicloAtrasada, de buscarCicloParaCargaAtrasada): saldo_inicial menos
     *     todo lo cargado en ese ciclo. Todo y no solo lo anterior a la fecha, porque las
     *     cargas posteriores ya gastaron ese dinero;
     *   - del día: el saldo del ciclo abierto (saldoActualTarjeta);
     *   - sin ciclo: CREDITO_TARJETA, el saldo con el que se abrirá el INICIAL.
     *
     * @return float
     */
    function saldoDisponibleParaCarga($conn, $idVeh, $cicloAtrasada) {
        if ($cicloAtrasada) {
            $stmt = $conn->prepare("SELECT IFNULL(SUM(pagos), 0) AS cargado FROM carga_gasolina WHERE id_ciclo = ?");
            $stmt->bind_param("i", $cicloAtrasada['id_ciclo']);
            $stmt->execute();
            $cargado = (float) $stmt->get_result()->fetch_assoc()['cargado'];
            $stmt->close();
            return round((float) $cicloAtrasada['saldo_inicial'] - $cargado, 2);
        }

        $saldo = saldoActualTarjeta($conn, $idVeh);
        return $saldo === null ? (float) CREDITO_TARJETA : round($saldo, 2);
    }

    /**
     * ¿La carga que se registra es atrasada? Lo es si el vehículo ya tiene alguna carga
     * con fecha posterior.
     *
     * Se compara en SQL y no como texto en PHP: fecha_carga es DATETIME en producción
     * pero DATE en algunas copias locales, y MySQL convierte los dos a fecha para comparar.
     */
    function esCargaAtrasada($conn, $id_vehiculo, $fecha) {
        $stmt = $conn->prepare(
            "SELECT 1 FROM carga_gasolina WHERE id_vehiculo = ? AND fecha_carga > ? LIMIT 1"
        );
        if (!$stmt) return false;
        $stmt->bind_param("is", $id_vehiculo, $fecha);
        $stmt->execute();
        $hay = (bool) $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $hay;
    }

    /**
     * Ciclo al que pertenece una carga ATRASADA: el que estaba vigente en su fecha.
     *
     * No pasa por resolverCicloParaCarga(), que solo conoce el ciclo abierto (el de hoy).
     *
     * Si la fecha es anterior a todos los ciclos, la carga cae en el primero y su inicio
     * se recorre a esa fecha. El primer ciclo es el INICIAL, que el sistema abrió al
     * capturar la primera carga con el crédito estándar; una carga anterior quiere decir
     * que ese crédito ya se venía usando (caso UNF765E, 21/10/2026: tres cargas del 29/09
     * al 14/10 capturadas después de que el control arrancara el 13/10).
     *
     * La búsqueda (buscarCicloParaCargaAtrasada) va aparte y no escribe: registraGas la
     * usa también para validar el importe antes de guardar nada.
     *
     * @return int id_ciclo, o 0 si el vehículo no tiene ciclos.
     */
    function cicloParaCargaAtrasada($conn, $id_vehiculo, $fecha, $ciclo = null) {
        $ciclo = $ciclo ?: buscarCicloParaCargaAtrasada($conn, $id_vehiculo, $fecha);
        if (!$ciclo) return 0;

        $idCiclo = intval($ciclo['id_ciclo']);
        if ($ciclo['mover_inicio']) {
            $stmt = $conn->prepare("UPDATE ciclos_tarjeta SET fecha_inicio = ? WHERE id_ciclo = ?");
            $stmt->bind_param("si", $fecha, $idCiclo);
            $stmt->execute();
            $stmt->close();
        }
        return $idCiclo;
    }

    /**
     * Ciclo que le toca a una carga atrasada, sin escribir nada: el vigente en su fecha,
     * o el primero del vehículo si la fecha es anterior a todos (mover_inicio = true:
     * cicloParaCargaAtrasada recorrerá su inicio a esa fecha).
     *
     * @return array{id_ciclo:int, saldo_inicial:float, mover_inicio:bool}|null
     */
    function buscarCicloParaCargaAtrasada($conn, $id_vehiculo, $fecha) {
        $stmt = $conn->prepare(
            "SELECT id_ciclo, saldo_inicial FROM ciclos_tarjeta
             WHERE id_vehiculo = ? AND fecha_inicio <= ?
             ORDER BY fecha_inicio DESC, id_ciclo DESC LIMIT 1"
        );
        $stmt->bind_param("is", $id_vehiculo, $fecha);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $moverInicio = false;

        if (!$row) {
            $stmt = $conn->prepare(
                "SELECT id_ciclo, saldo_inicial FROM ciclos_tarjeta WHERE id_vehiculo = ?
                 ORDER BY fecha_inicio ASC, id_ciclo ASC LIMIT 1"
            );
            $stmt->bind_param("i", $id_vehiculo);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$row) return null;
            $moverInicio = true;
        }

        return ['id_ciclo'      => intval($row['id_ciclo']),
                'saldo_inicial' => (float) $row['saldo_inicial'],
                'mover_inicio'  => $moverInicio];
    }

    /**
     * Rehace la cadena de saldos de un ciclo en orden de fecha de carga.
     *
     * En carga_gasolina cada fila guarda el saldo antes (monto) y después (saldo) de la
     * carga, y el monto de una es el saldo de la anterior. Una carga capturada días
     * después se insertaba con el monto de HOY y sin tocar las posteriores: el saldo de
     * la tarjeta quedaba mal (UNF765E mostraba $2,300 cuando quedaban $200). Aquí la
     * cadena arranca en el saldo_inicial del ciclo y se recorre carga por carga.
     *
     * Solo toca el ciclo indicado. Si la carga atrasada cae en un ciclo ya cerrado, el
     * siguiente no se recalcula: su saldo_inicial sale del abono que lo abrió, y una
     * reposición deja la tarjeta en el crédito completo sin importar con cuánto venía.
     */
    function recalcularSaldosCiclo($conn, $idCiclo) {
        $stmt = $conn->prepare("SELECT saldo_inicial FROM ciclos_tarjeta WHERE id_ciclo = ?");
        $stmt->bind_param("i", $idCiclo);
        $stmt->execute();
        $ciclo = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$ciclo) return;

        $stmt = $conn->prepare(
            "SELECT id, monto, pagos, saldo FROM carga_gasolina
             WHERE id_ciclo = ? ORDER BY fecha_carga ASC, id ASC"
        );
        $stmt->bind_param("i", $idCiclo);
        $stmt->execute();
        $cargas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $upd = $conn->prepare("UPDATE carga_gasolina SET monto = ?, saldo = ? WHERE id = ?");
        $corriente = round((float) $ciclo['saldo_inicial'], 2);
        foreach ($cargas as $c) {
            $monto = $corriente;
            $saldo = round($monto - (float) $c['pagos'], 2);
            // Solo se escriben las filas que cambian; el 0.005 es redondeo de DECIMAL(10,2).
            if (abs($monto - (float) $c['monto']) > 0.005 || abs($saldo - (float) $c['saldo']) > 0.005) {
                $idCarga = intval($c['id']);
                $upd->bind_param("ddi", $monto, $saldo, $idCarga);
                $upd->execute();
            }
            $corriente = $saldo;
        }
        $upd->close();
    }

    /**
     * Cargas y recorridos de un ciclo de tarjeta, hasta un corte.
     *
     * La comparten el detalle de una solicitud (modal de validar_recargas.php) y el reporte
     * descargable del historial, para que las dos den exactamente las mismas cifras.
     *
     * - $ciclo null: devuelve las cargas SIN ciclo (anteriores al control de créditos) y
     *   ningún recorrido, porque no hay un crédito que acote la ventana.
     * - $hasta: fin de la ventana de recorridos. Si el ciclo tiene cargas posteriores se
     *   extiende hasta la última: si no, esas cargas aparecerían sin los viajes que las
     *   rodean (pasa con una solicitud rechazada, que deja el crédito abierto).
     */
    function detalleCicloTarjeta($conn, $idVehiculo, $ciclo, $hasta) {
        $stmtC = $conn->prepare(
            "SELECT cg.id, cg.monto, cg.pagos, cg.saldo, cg.km_actual,
                    cg.fecha_carga, cg.fecha_registro, cg.ot,
                    -- Datos del destino. `PARQUE-IND` lleva guion en el nombre, así que
                    -- necesita backticks o MySQL lo lee como una resta.
                    cli.CLIENTE AS cliente,
                    cli.CLIENTE_CORTO AS cliente_corto,
                    -- El catálogo usa marcadores para 'sin parque': 77 clientes traen
                    -- '-- y otros solo guiones. Se normalizan a NULL aquí para que la
                    -- vista no tenga que conocer esos valores y no pinte basura.
                    CASE WHEN TRIM(REPLACE(REPLACE(IFNULL(cli.`PARQUE-IND`, ''), '-', ''), '''', '')) = ''
                         THEN NULL ELSE cli.`PARQUE-IND` END AS parque_industrial,
                    cli.CIUDAD AS ciudad,
                    cli.ESTADO AS estado,
                    -- Km recorridos desde la carga anterior del mismo vehículo. Mismo
                    -- cálculo que la columna 'Km Consumidos' de obtenerHistorialGas, para
                    -- que las dos vistas no den cifras distintas. La carga anterior se
                    -- busca por id y no por fecha: la captura en lote deja varias cargas
                    -- con la misma fecha_registro y el id es el único orden estable.
                    -- En la primera carga del vehículo no hay contra qué comparar y queda
                    -- NULL, que la vista pinta con un guion en vez de un 0 engañoso.
                    -- Un resultado NEGATIVO también se descarta: significa que el odómetro
                    -- de alguna de las dos capturas está mal (hay lecturas con un dígito
                    -- de más, como 1,681,614 km, que darían cifras absurdas). Es el mismo
                    -- criterio con el que solicitudes_gas.km_recorrido se deja en null.
                    (SELECT CASE WHEN cg.km_actual - prev.km_actual >= 0
                                 THEN cg.km_actual - prev.km_actual END
                     FROM carga_gasolina prev
                     WHERE prev.id_vehiculo = cg.id_vehiculo AND prev.id < cg.id
                     ORDER BY prev.id DESC LIMIT 1) AS km_recorridos,
                    IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),''), u.nombre) AS usuario
             FROM carga_gasolina cg
             LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) u_k ON u_k.id_usuario = cg.id_usuario LEFT JOIN mess_rrhh.usuarios u ON u.id = u_k.id
             LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = u.noEmpleado
             LEFT JOIN clientes cli ON cli.IDCLTE = cg.id_cliente
             WHERE cg.id_vehiculo = ? AND " . ($ciclo ? "cg.id_ciclo = ?" : "cg.id_ciclo IS NULL") . "
             ORDER BY cg.fecha_carga DESC, cg.id DESC"
        );
        if ($ciclo) {
            $idCiclo = intval($ciclo['id_ciclo']);
            $stmtC->bind_param("ii", $idVehiculo, $idCiclo);
        } else {
            $stmtC->bind_param("i", $idVehiculo);
        }
        $stmtC->execute();
        $resC = $stmtC->get_result();
        $cargas = [];
        // Se suma 'pagos', NO 'monto'. En carga_gasolina 'monto' es el saldo que había
        // ANTES de la carga (el monto de cada fila es el saldo de la anterior, y siempre
        // se cumple monto - pagos = saldo), así que sumarlo daba una cifra sin sentido:
        // el acumulado de saldos corrientes, muy por encima de lo realmente gastado.
        $totalGastado = 0.0;
        $kmMin = null; $kmMax = null;
        while ($row = $resC->fetch_assoc()) {
            $cargas[] = $row;
            $totalGastado += floatval($row['pagos']);
            // Lectura más baja y más alta de las cargas del ciclo, para el km_ciclo de
            // abajo. Es más robusto que sumar los deltas, porque los deltas que se
            // descartan por odómetro incoherente dejarían huecos en la suma.
            $km = intval($row['km_actual']);
            if ($km > 0) {
                if ($kmMin === null || $km < $kmMin) $kmMin = $km;
                if ($kmMax === null || $km > $kmMax) $kmMax = $km;
            }
        }
        $stmtC->close();

        $corte = $hasta;
        foreach ($cargas as $cg) {
            if ($corte === null || $cg['fecha_carga'] > $corte) $corte = $cg['fecha_carga'];
        }

        // Km recorridos con el crédito: de la carga más baja del ciclo a la última lectura
        // del vehículo (cargas, check-ins y kilometrajes) hasta el corte. Antes terminaba
        // en la carga más alta, y con una sola carga en el ciclo salía "Sin dato" aunque el
        // vehículo se hubiera movido después (solicitud 129: carga a 44,290 y check-ins
        // hasta 44,541). Hasta el corte, no hasta hoy: una solicitud vieja sumaría los km
        // de los créditos siguientes.
        // La carga más alta es el piso: hay cargas con fecha mal capturada que dejan como
        // "última" una lectura menor (solicitud 131: una carga de 105,533 fechada después
        // de otra de 106,700), y el recorrido bajaría.
        // Sin ciclo no hay ventana y se queda en las cargas, como antes.
        $kmFin = $kmMax;
        if ($ciclo && $kmMax !== null && $corte !== null) {
            $lectura = ultimaLecturaKm($conn, $idVehiculo, $corte);
            if ($lectura && $lectura['km'] > $kmFin) $kmFin = $lectura['km'];
        }

        // Solo se reporta si es coherente: un crédito de $4,000 rinde del orden de 1,500
        // km, así que una cifra desbordada delata una lectura mal capturada.
        $kmCiclo = null;
        if ($kmMin !== null && $kmFin !== null && $kmFin > $kmMin && ($kmFin - $kmMin) <= 10000) {
            $kmCiclo = $kmFin - $kmMin;
        }

        $recorridos = $ciclo ? recorridosVehiculo($conn, $idVehiculo, $ciclo['fecha_inicio'], $corte) : [];

        return [
            'cargas'        => $cargas,
            'total_gastado' => $totalGastado,
            'km_ciclo'      => $kmCiclo,
            'corte'         => $corte,
            'recorridos'    => $recorridos
        ];
    }

    /**
     * Recorridos de un vehículo en una ventana: un par INICIO -> FINALIZACION por viaje.
     *
     * Se empareja por MISMO usuario, igual que en el resto del sistema (en un préstamo dos
     * personas mueven el auto). Los registros sueltos NO se descartan: un INICIO sin
     * cierre o una FINALIZACION cuyo INICIO quedó antes de la ventana también son uso del
     * vehículo, y son justo los que hay que revisar.
     */
    function recorridosVehiculo($conn, $idVehiculo, $desde, $hasta) {
        // Mismo JOIN a usuarios que consultarCheckins: MAX(id) porque
        // usuarios.id_usuario no es único y un JOIN directo duplicaría filas.
        $stmtA = $conn->prepare(
            "SELECT av.id_actividad, av.id_usuario, av.tipo_actividad, av.fecha_actividad,
                    av.km_actual, av.ot, av.notas,
                    IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),''), u.nombre) AS usuario
             FROM actividad_vehiculo av
             LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) u_k ON u_k.id_usuario = av.id_usuario LEFT JOIN mess_rrhh.usuarios u ON u.id = u_k.id
             LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = u.noEmpleado
             WHERE av.id_vehiculo = ? AND av.fecha_actividad >= ? AND av.fecha_actividad <= ?
             ORDER BY av.fecha_actividad ASC, av.id_actividad ASC"
        );
        $stmtA->bind_param("iss", $idVehiculo, $desde, $hasta);
        $stmtA->execute();
        $resA = $stmtA->get_result();

        $armar = function ($ini, $fin) {
            $km = null;
            if ($ini && $fin && intval($fin['km_actual']) - intval($ini['km_actual']) >= 0) {
                $km = intval($fin['km_actual']) - intval($ini['km_actual']);
            }
            $base = $ini ?: $fin;
            return [
                'id_inicio'     => $ini ? intval($ini['id_actividad']) : null,
                'fecha_inicio'  => $ini['fecha_actividad'] ?? null,
                'fecha_fin'     => $fin['fecha_actividad'] ?? null,
                'km_inicio'     => $ini ? intval($ini['km_actual']) : null,
                'km_fin'        => $fin ? intval($fin['km_actual']) : null,
                // Negativo = odómetro mal capturado; mismo criterio que km_recorridos
                // de las cargas, se deja en null en vez de dar una cifra falsa.
                'km_recorridos' => $km,
                'usuario'       => $base['usuario'],
                // OT y notas: el cierre suele traer el destino real del viaje.
                'ot'            => !empty($fin['ot']) ? $fin['ot'] : ($ini['ot'] ?? null),
                'notas_inicio'  => $ini['notas'] ?? null,
                'notas_fin'     => $fin['notas'] ?? null,
                'tipo'          => null
            ];
        };

        $recorridos = [];
        $abiertos = [];
        while ($a = $resA->fetch_assoc()) {
            $uid = $a['id_usuario'];
            if ($a['tipo_actividad'] === 'INICIO') {
                if (isset($abiertos[$uid])) $recorridos[] = $armar($abiertos[$uid], null);
                $abiertos[$uid] = $a;
            } elseif ($a['tipo_actividad'] === 'FINALIZACION') {
                $recorridos[] = $armar($abiertos[$uid] ?? null, $a);
                unset($abiertos[$uid]);
            } else {
                // Otros registros (p. ej. KM_SEMANAL): un solo punto en el tiempo.
                $r = $armar($a, null);
                $r['tipo'] = $a['tipo_actividad'];
                $recorridos[] = $r;
            }
        }
        foreach ($abiertos as $ini) $recorridos[] = $armar($ini, null);
        $stmtA->close();

        // Orden cronológico por el momento en que empezó el viaje (o terminó, si su
        // inicio quedó antes de la ventana). Los abiertos se agregaron al final.
        usort($recorridos, function ($x, $y) {
            return strcmp($x['fecha_inicio'] ?? $x['fecha_fin'], $y['fecha_inicio'] ?? $y['fecha_fin']);
        });
        return $recorridos;
    }

    /**
     * Busca clientes por nombre para el autocompletado del modal de gasolina.
     *
     * La tabla tiene 8,376 clientes, así que no se mandan todos al navegador ni cabe un
     * <select>: se busca desde 2 letras y se devuelve un máximo de 20. Se ordena poniendo
     * primero los que EMPIEZAN con lo tecleado, que es lo que la gente espera.
     */
    if ($accion == 'buscarClientes') {
        $q = trim($_POST['q'] ?? '');
        if (mb_strlen($q) < 2) { echo json_encode([]); exit; }

        $like = '%' . $q . '%';
        $prefijo = $q . '%';
        $stmt = $conn->prepare(
            "SELECT IDCLTE, CLIENTE, CIUDAD FROM clientes
             WHERE CLIENTE LIKE ?
             ORDER BY CASE WHEN CLIENTE LIKE ? THEN 0 ELSE 1 END, CLIENTE
             LIMIT 20"
        );
        if (!$stmt) { echo json_encode([]); exit; }
        $stmt->bind_param("ss", $like, $prefijo);
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        while ($row = $res->fetch_assoc()) { $out[] = $row; }
        $stmt->close();

        echo json_encode($out);
        exit;
    }

    //FUNCION PARA REGISTRAR CARGA
    if ($accion == 'registraGas'){
        // Validación y normalización en servidor. Antes se concatenaba todo directo al
        // INSERT y se confiaba en que MySQL acomodara los tipos: en local funciona
        // porque sql_mode está vacío y MySQL convierte en silencio, pero con
        // STRICT_TRANS_TABLES (lo normal en producción) el mismo INSERT falla. Como el
        // front daba por buena cualquier respuesta HTTP 200, el usuario veía "Guardado"
        // sin que se hubiera guardado nada.
        $idVeh = intval($id_vehiculo);
        $idUsr = intval($id_usuario);
        if ($idVeh <= 0 || $idUsr <= 0) {
            echo json_encode(["status" => "error", "message" => "Falta el vehículo o la sesión no es válida."]);
            exit;
        }

        // km_actual es INT en la tabla: se rechaza el decimal en vez de dejar que MySQL
        // lo redondee sin avisar (un odómetro no lleva fracciones).
        if ($km_actual === null || $km_actual === '' || !is_numeric($km_actual)) {
            echo json_encode(["status" => "error", "message" => "El kilometraje es obligatorio y debe ser un número."]);
            exit;
        }
        if (floor((float)$km_actual) != (float)$km_actual) {
            echo json_encode(["status" => "error", "message" => "El kilometraje debe ser un número entero, sin decimales."]);
            exit;
        }
        $km = intval($km_actual);
        if ($km < 0) {
            echo json_encode(["status" => "error", "message" => "El kilometraje no puede ser negativo."]);
            exit;
        }

        // fecha_carga es DATETIME y el input es datetime-local ("2026-08-20T12:43"), así
        // que se guarda con hora. Antes la columna era DATE y aquí se recortaba a Y-m-d:
        // el usuario capturaba la hora y se tiraba. Eso dejaba todas las cargas ordenadas
        // como las 00:00 de su día, y cualquier check-in de esa fecha las tapaba al
        // calcular el último kilometraje (ver obtenerUltimoKM en includes/api_bootstrap.php).
        $fechaLimpia = null;
        if (!empty($fecha_carga)) {
            $ts = strtotime(str_replace('T', ' ', $fecha_carga));
            if ($ts) $fechaLimpia = date('Y-m-d H:i:s', $ts);
        }
        if (!$fechaLimpia) {
            echo json_encode(["status" => "error", "message" => "La fecha de carga es obligatoria y debe tener un formato válido."]);
            exit;
        }

        // Importe: se acepta "1,500" o "$1,500.50" (normalizarImporte en
        // includes/api_bootstrap.php). Antes, con una coma, is_numeric daba falso y se
        // guardaba la carga con pagos = 0: una carga fantasma que no descontaba nada.
        $pagosNum = normalizarImporte($pagos);
        if ($pagosNum === null || $pagosNum <= 0) {
            echo json_encode(["status" => "error", "motivo" => "importe",
                              "message" => "El importe debe ser un número mayor a 0, por ejemplo 1500 o 1,500.50."]);
            exit;
        }

        // Una carga ATRASADA (hay otras con fecha posterior) va al ciclo vigente en su
        // fecha y después se recalcula la cadena de saldos de ese ciclo. Aquí solo se
        // busca el ciclo: nada se escribe hasta que el importe pasa el tope.
        $esAtrasada = esCargaAtrasada($conn, $idVeh, $fechaLimpia);
        $cicloAtrasada = $esAtrasada ? buscarCicloParaCargaAtrasada($conn, $idVeh, $fechaLimpia) : null;
        if (!$cicloAtrasada) $esAtrasada = false;

        // Tope: no se carga más que el saldo de la tarjeta. Antes el tope era $4,000 fijo
        // y, si el importe pasaba del saldo, resolverCicloParaCarga suponía una recarga
        // hecha fuera del sistema: con saldo en 0 se inventaba un crédito de $4,000. Si la
        // tarjeta se recargó, la recarga entra al aprobar la solicitud de reposición.
        // monto (saldo antes) y saldo (después) ya no se toman del formulario: los calcula
        // el servidor con el mismo saldo con el que se valida.
        $disponible = saldoDisponibleParaCarga($conn, $idVeh, $cicloAtrasada);
        if ($pagosNum - $disponible > 0.005) {
            // Textos de la retro del 10/12/2026: saldo, importe y con quién verificar la
            // solicitud. El front arma el aviso con saldo_disponible e importe; message va
            // como texto plano por si se muestra tal cual. Con una carga atrasada el saldo
            // es el del crédito de esa fecha, no el de hoy, y así se dice.
            $fmt = function ($v) { return '$' . number_format($v, 2); };
            echo json_encode(["status" => "error", "motivo" => "saldo",
                              "message" => ($esAtrasada ? "Tu saldo en esa fecha era: " : "Tu saldo actual es: ")
                                         . $fmt($disponible) . ". Tu recarga actual: " . $fmt($pagosNum) . ". "
                                         . "Verifica el estatus de tu solicitud con Ana Victoria.",
                              "saldo_disponible" => round($disponible, 2),
                              "importe"          => round($pagosNum, 2),
                              "atrasada"         => $esAtrasada]);
            exit;
        }
        $montoNum = $disponible;
        $saldoNum = round($disponible - $pagosNum, 2);

        // El km tiene que caber entre lo que el vehículo tenía registrado justo antes y justo
        // después de la fecha de la carga. Antes no se comparaba: una carga capturada con
        // fecha atrasada entraba con cualquier km (UMD269K, octubre 2026) y una del día con
        // un km menor al último, también. Tampoco uno muy por debajo de la lectura siguiente
        // (un dígito de menos, UNF497E): ver kmNoCuadraConFecha() en includes/api_bootstrap.php.
        // No bloquea, avisa: el error puede estar en la otra lectura (un check-in con km
        // inflado), así que el usuario corrige o confirma, y al confirmar el front reenvía
        // con km_confirmado=1. Va después de las validaciones que rechazan, para no pedir
        // confirmar algo que de todos modos no se guardaría, y antes de resolver el ciclo,
        // que ya escribe.
        if (($_POST['km_confirmado'] ?? '') !== '1') {
            $noCuadra = kmNoCuadraConFecha($conn, $idVeh, $fechaLimpia, $km);
            if ($noCuadra) {
                echo json_encode(["status" => "confirmar", "motivo" => "km_fecha",
                                  "message" => "El km no corresponde con lo registrado en esa fecha.",
                                  "km" => $km, "fecha" => $fechaLimpia,
                                  "antes" => $noCuadra['antes'], "despues" => $noCuadra['despues']]);
                exit;
            }
        }

        // $fechaLimpia ya viene con hora. Antes era solo Y-m-d y aquí se le pegaba
        // ' 00:00:00' para que ciclos_tarjeta.fecha_inicio (DATETIME) la aceptara;
        // concatenarlo ahora produciría "2026-09-04 13:20:00 00:00:00", una fecha inválida.
        $idCiclo = $esAtrasada
            ? cicloParaCargaAtrasada($conn, $idVeh, $fechaLimpia, $cicloAtrasada)
            : resolverCicloParaCarga($conn, $idVeh, $fechaLimpia, $idUsr);

        // A qué fue el viaje. Los dos son opcionales: no toda carga de gasolina va ligada
        // a una visita. id_cliente se guarda como NULL (no 0) cuando no se eligió, para
        // que el LEFT JOIN a clientes no intente emparejar un id inexistente.
        $idCliente = isset($_POST['id_cliente']) && intval($_POST['id_cliente']) > 0
            ? intval($_POST['id_cliente']) : null;
        $otCarga = trim($_POST['ot'] ?? '');
        if ($otCarga === '') { $otCarga = null; }

        // Si capturaron un OT/OV pero no eligieron cliente, se resuelve solo, igual que
        // hace el check-in del QR: resolverCliente() busca el número primero en la tabla
        // OT y luego en OV. Se reutiliza la función de calcular_ruta.php en vez de
        // duplicar la consulta, para que las dos vías den el mismo cliente.
        // El archivo solo declara funciones y constantes al incluirse (su parte
        // ejecutable está detrás de un guard de "me están corriendo directo").
        if ($idCliente === null && $otCarga !== null) {
            require_once __DIR__ . '/calcular_ruta.php';
            $idCliente = resolverCliente($conn, $otCarga);
        }

        $stmt = $conn->prepare(
            "INSERT INTO carga_gasolina
                (id_usuario, id_vehiculo, id_ciclo, monto, pagos, saldo, km_actual, id_cliente, ot, fecha_carga, fecha_registro)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())"
        );
        if (!$stmt) {
            echo json_encode(["status" => "error", "message" => "Error al preparar el registro: " . $conn->error]);
            exit;
        }
        $stmt->bind_param("iiidddiiss", $idUsr, $idVeh, $idCiclo, $montoNum, $pagosNum, $saldoNum, $km, $idCliente, $otCarga, $fechaLimpia);
        $ok = $stmt->execute();
        $err = $stmt->error;
        $idCargaNueva = $stmt->insert_id;
        $stmt->close();

        if ($ok) {
            // La carga ya quedó guardada: si el recálculo falla, se registra en el log y
            // no se le dice al usuario que no se guardó.
            if ($esAtrasada) {
                try {
                    recalcularSaldosCiclo($conn, $idCiclo);
                } catch (Throwable $e) {
                    error_log("registraGas: recalcularSaldosCiclo($idCiclo) falló - " . $e->getMessage());
                }
            }
            // saldo_tarjeta es el saldo VIGENTE tras guardar. La vista lo usa para avisar
            // de saldo bajo o agotado; con una carga atrasada difiere del saldo de la fila.
            echo json_encode([
                "status"        => "success",
                "message"       => "Carga de gasolina registrada correctamente.",
                "saldo"         => $saldoNum,
                "saldo_tarjeta" => saldoActualTarjeta($conn, $idVeh),
                "recalculado"   => $esAtrasada,
                "id_carga"      => $idCargaNueva
            ]);
        } else {
            echo json_encode(["status" => "error", "message" => "Error al registrar la carga de gasolina: " . $err]);
        }
        exit;
    }

    //FUNCION PARA OBTENER DATOS DE LA ULTIMA CARGA
    if ($accion == 'obtenerRegistrosGas'){
        $sqlU = "SELECT ca.*, CONCAT(inv.placa, ' - ', inv.modelo, ' - ', inv.marca) AS Vehiculo,
                        IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),'' ), inv.usuario) AS usuario
                FROM carga_gasolina ca
                INNER JOIN inventario inv ON inv.id_vehiculo = ca.id_vehiculo
                LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) cv_u_k ON cv_u_k.id_usuario = inv.id_usuario LEFT JOIN mess_rrhh.usuarios cv_u ON cv_u.id = cv_u_k.id
                LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = cv_u.noEmpleado
                WHERE inv.id_vehiculo IN (SELECT id_vehiculo FROM inventario WHERE id_usuario = '".$_COOKIE['id_usuario']."')
                ORDER BY ca.id DESC";
        
        $resultU = $conn->query($sqlU);
        $registros = array();
        if ($resultU) {
            while ($row = $resultU->fetch_assoc()) {
                $registros[] = $row;
            }
            echo json_encode($registros);
        } else {
            echo json_encode(array("status" => "error", "message" => "Error al obtener la última carga de gasolina: " . $conn->error));
        }
        exit;
    }
        //FUNCION PARA OBTENER TODOS LOS REGISTROS DE GASOLINA
        if ($accion == 'obtenerRegistrosGasTodos'){
        $sqlU = "SELECT ca.*, CONCAT(inv.placa, ' - ', inv.modelo, ' - ', inv.marca) AS Vehiculo,
                        IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),'' ), inv.usuario) AS usuario
                FROM carga_gasolina ca
                INNER JOIN inventario inv ON inv.id_vehiculo = ca.id_vehiculo
                LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) cv_u_k ON cv_u_k.id_usuario = inv.id_usuario LEFT JOIN mess_rrhh.usuarios cv_u ON cv_u.id = cv_u_k.id
                LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = cv_u.noEmpleado
                ORDER BY ca.id DESC";

        $resultU = $conn->query($sqlU);
        $registros = array();
        if ($resultU) {
            while ($row = $resultU->fetch_assoc()) {
                $registros[] = $row;
            }
            echo json_encode($registros);
        } else {
            echo json_encode(array("status" => "error", "message" => "Error al obtener la última carga de gasolina: " . $conn->error));
        }
        exit;
    }

    // Historial de UN vehículo (tarjeta de gas por vehículo) con km_consumidos calculado
    if ($accion == 'obtenerHistorialGas') {
        $idVeh = isset($_POST['id_vehiculo']) ? intval($_POST['id_vehiculo']) : 0;

        // La vista es por-vehículo: sin vehículo no se devuelve nada.
        if ($idVeh <= 0) { echo json_encode([]); exit; }

        // Salvaguarda anti-IDOR: solo vehículos permitidos (asignados, o todos si super).
        $perm = vehiculosPermitidosGas($conn, $id_usuario, $noEmpleado);
        if (!$perm['todas'] && !in_array($idVeh, $perm['ids'], true)) {
            echo json_encode([]);
            exit;
        }

        $sqlU = "SELECT
                    cg.*,
                    CONCAT(inv.placa, ' - ', inv.modelo, ' ', inv.marca) AS Vehiculo,
                    inv.placa,
                    IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),'' ), u.nombre) AS nombre_usuario,
                    -- km desde la carga anterior EN FECHA, no en captura: una carga registrada
                    -- tarde (fecha_carga atrasada) se comparaba contra la última capturada y
                    -- salía en negativo. El id desempata las cargas viejas, que comparten la
                    -- medianoche como hora.
                    (cg.km_actual - IFNULL(
                        LAG(cg.km_actual) OVER (PARTITION BY cg.id_vehiculo ORDER BY cg.fecha_carga, cg.id),
                        cg.km_actual
                    )) AS km_consumidos,
                    cli.CLIENTE AS cliente,
                    ct.saldo_inicial AS ciclo_saldo_inicial,
                    ct.fecha_inicio  AS ciclo_fecha_inicio,
                    ct.origen        AS ciclo_origen
                 FROM carga_gasolina cg
                 INNER JOIN inventario inv ON inv.id_vehiculo = cg.id_vehiculo
                 -- MAX(id) porque usuarios.id_usuario no es único: el join directo duplicaba
                 -- la carga, y LAG tomaba la copia como carga anterior (0 km consumidos).
                 LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) u_k ON u_k.id_usuario = cg.id_usuario LEFT JOIN mess_rrhh.usuarios u ON u.id = u_k.id
                 LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = u.noEmpleado
                 LEFT JOIN clientes cli ON cli.IDCLTE = cg.id_cliente
                 -- Datos del ciclo al que pertenece la carga. Alimentan el separador que la
                 -- vista dibuja entre créditos: sin ellos se veían seguidas la última carga
                 -- de un crédito agotado y la primera del siguiente, como si fueran la
                 -- misma secuencia.
                 LEFT JOIN ciclos_tarjeta ct ON ct.id_ciclo = cg.id_ciclo
                 WHERE cg.id_vehiculo = ?
                 ORDER BY cg.id DESC";

        $registros = [];
        $stmt = $conn->prepare($sqlU);
        if ($stmt) {
            $stmt->bind_param("i", $idVeh);
            $stmt->execute();
            $resultU = $stmt->get_result();
            while ($row = $resultU->fetch_assoc()) {
                $registros[] = $row;
            }
            $stmt->close();

            // El saldo de la tarjeta NO es el de la última carga: una reposición
            // aprobada abre ciclo nuevo sin insertar carga, así que la última fila de
            // carga_gasolina sigue trayendo el saldo agotado del ciclo anterior.
            // saldoActualTarjeta() (includes/api_bootstrap.php) lo resuelve contra el
            // ciclo abierto. Se manda aparte de los registros para que la vista pinte el
            // saldo real sin tener que inventar una fila de carga que no existió.
            $saldoTarjeta = saldoActualTarjeta($conn, $idVeh);

            // Si ya hay una solicitud abierta, el botón de reposición debe salir
            // deshabilitado: sin esto se podían mandar varias solicitudes seguidas para
            // el mismo vehículo porque nada en la pantalla cambiaba al enviarla.
            $solicitudAbierta = false;
            $stmtSol = $conn->prepare(
                "SELECT 1 FROM solicitudes_gas
                 WHERE id_vehiculo = ? AND estatus IN ('PENDIENTE', 'PARCIAL') LIMIT 1"
            );
            if ($stmtSol) {
                $stmtSol->bind_param("i", $idVeh);
                $stmtSol->execute();
                $solicitudAbierta = (bool) $stmtSol->get_result()->fetch_assoc();
                $stmtSol->close();
            }

            // Última solicitud de reposición del VEHÍCULO, la haya pedido quien sea: es la
            // que se muestra en el panel de estado de historial_gasolina.php. Antes solo
            // viajaba si había una abierta (sí/no), y en qué quedó solo se veía en la
            // pantalla de quien autoriza.
            $ultimaSolicitud = null;
            $stmtUlt = $conn->prepare(
                "SELECT s.id, s.estatus, s.fecha, s.saldo_solicitud, s.fecha_resuelto, s.notas_resolucion,
                        (SELECT IFNULL(SUM(ct.monto_abonado), 0)
                           FROM ciclos_tarjeta ct WHERE ct.id_solicitud = s.id) AS abonado_acumulado,
                        IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),''), u.nombre) AS solicitante,
                        COALESCE(NULLIF(TRIM(REPLACE(CONCAT(IFNULL(ur.nombres,''),' ',IFNULL(ur.apellidos,'')),'  ',' ')),''), TRIM(ur.nombre)) AS resolvio
                 FROM solicitudes_gas s
                 LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) u_k ON u_k.id_usuario = s.id_usuario LEFT JOIN mess_rrhh.usuarios u ON u.id = u_k.id
                 LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = u.noEmpleado
                 LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) ur_k ON ur_k.id_usuario = s.id_resuelve LEFT JOIN mess_rrhh.usuarios ur ON ur.id = ur_k.id
                 WHERE s.id_vehiculo = ?
                 ORDER BY s.fecha DESC, s.id DESC LIMIT 1"
            );
            if ($stmtUlt) {
                $stmtUlt->bind_param("i", $idVeh);
                $stmtUlt->execute();
                $ultimaSolicitud = $stmtUlt->get_result()->fetch_assoc() ?: null;
                $stmtUlt->close();
            }

            // credito_tarjeta viaja para que la vista no tenga que hardcodear otro 4000.
            // El número ya está repetido en verPlaca() (js/global/vehiculos.js) y en
            // validar_recargas.php; mandarlo desde aquí evita sumar una cuarta copia.
            // ciclo_abierto: desde cuándo corre el crédito vigente. No siempre se puede
            // sacar de los registros: tras una reposición el ciclo nuevo aún no tiene cargas.
            echo json_encode([
                'status'            => 'success',
                'registros'         => $registros,
                'saldo_actual'      => $saldoTarjeta,
                'solicitud_abierta' => $solicitudAbierta,
                'ultima_solicitud'  => $ultimaSolicitud,
                'ciclo_abierto'     => cicloAbiertoTarjeta($conn, $idVeh),
                // Si este usuario puede pedir reposición y, si no, por qué. La vista no
                // decide nada: pinta esto, que es lo mismo que valida solicitarReposicionGas.
                'reposicion'        => evaluarReposicion($conn, $idVeh, $id_usuario),
                'credito_tarjeta'   => CREDITO_TARJETA
            ]);
        } else {
            echo json_encode(['status' => 'error', 'message' => $conn->error]);
        }
        exit;
    }

    // Vehículo a precargar en el historial: el de más km recorridos del usuario
    // (o el de más km global si es super). Fallback: primer vehículo asignado.
    if ($accion == 'vehiculoPrincipalGas') {
        $perm = vehiculosPermitidosGas($conn, $id_usuario, $noEmpleado);
        $idElegido = 0;

        // Primero, el vehículo DEL USUARIO. Antes se elegía siempre el de más kilómetros
        // acumulados, así que a quien tiene permiso 'TODAS' (los administradores) la
        // pantalla le abría siempre el mismo coche de la flota —nunca el suyo— y había que
        // buscarlo a mano en cada visita. El criterio de más km solo tiene sentido como
        // respaldo, para quien no trae vehículo asignado.
        // Si trae varios asignados se toma el de más km entre ellos, que es el que más
        // probablemente esté usando.
        $idUsuarioPref = intval($id_usuario);
        if ($idUsuarioPref > 0) {
            $stmtPropio = $conn->prepare(
                "SELECT inv.id_vehiculo
                   FROM inventario inv
                   LEFT JOIN reporte_km_vehiculo rk ON rk.id_vehiculo = inv.id_vehiculo
                  WHERE (inv.id_usuario = ? OR inv.id_us_asignado = ?)
                    AND TRIM(inv.estatus) = 'Activo'
                  GROUP BY inv.id_vehiculo
                  ORDER BY IFNULL(SUM(rk.km_registrado), 0) DESC, inv.id_vehiculo
                  LIMIT 1"
            );
            if ($stmtPropio) {
                $stmtPropio->bind_param("ii", $idUsuarioPref, $idUsuarioPref);
                $stmtPropio->execute();
                $rowPropio = $stmtPropio->get_result()->fetch_assoc();
                $stmtPropio->close();
                if ($rowPropio) { $idElegido = intval($rowPropio['id_vehiculo']); }
            }
        }

        if ($idElegido) {
            // Ya está: es suyo, así que no hace falta pasar por el filtro de permisos.
        } elseif ($perm['todas']) {
            // El de más km, pero solo entre los activos: uno dado de baja también puede
            // tener el acumulado más alto.
            $res = $conn->query("SELECT rk.id_vehiculo FROM reporte_km_vehiculo rk
                                 INNER JOIN inventario inv ON inv.id_vehiculo = rk.id_vehiculo AND inv.estatus = 'Activo'
                                 GROUP BY rk.id_vehiculo ORDER BY SUM(rk.km_registrado) DESC LIMIT 1");
            if ($res && ($row = $res->fetch_assoc())) { $idElegido = intval($row['id_vehiculo']); }
            if (!$idElegido) {
                $res2 = $conn->query("SELECT id_vehiculo FROM inventario WHERE estatus = 'Activo' ORDER BY id_vehiculo LIMIT 1");
                if ($res2 && ($row2 = $res2->fetch_assoc())) { $idElegido = intval($row2['id_vehiculo']); }
            }
        } else {
            $ids = $perm['ids'];
            if (!empty($ids)) {
                $idsEsc = implode(',', array_map('intval', $ids));
                $res = $conn->query("SELECT id_vehiculo FROM reporte_km_vehiculo WHERE id_vehiculo IN ($idsEsc) GROUP BY id_vehiculo ORDER BY SUM(km_registrado) DESC LIMIT 1");
                if ($res && ($row = $res->fetch_assoc())) { $idElegido = intval($row['id_vehiculo']); }
                if (!$idElegido) { $idElegido = intval($ids[0]); } // fallback: primero asignado
            }
        }

        $placaElegida = '';
        if ($idElegido) {
            $stmtP = $conn->prepare("SELECT placa FROM inventario WHERE id_vehiculo = ? LIMIT 1");
            $stmtP->bind_param("i", $idElegido);
            $stmtP->execute();
            $rp = $stmtP->get_result()->fetch_assoc();
            $placaElegida = $rp ? $rp['placa'] : '';
            $stmtP->close();
        }

        echo json_encode(['id_vehiculo' => $idElegido, 'placa' => $placaElegida]);
        exit;
    }

    // Solicitar reposición de crédito de gasolina — envía correo al encargado
    if ($accion == 'solicitarReposicionGas') {
        $id_vehiculo_req = isset($_POST['id_vehiculo']) ? intval($_POST['id_vehiculo']) : 0;
        $noEmp           = $_COOKIE['noEmpleado'] ?? '';

        // Todas las reglas (una abierta a la vez, tarjeta no llena, quién puede pedirla)
        // viven en evaluarReposicion(). La de "una a la vez" salió de pruebas: se mandaban
        // varias seguidas porque nada cambiaba en pantalla y el encargado recibía correos
        // duplicados de la misma tarjeta. La barrera tiene que estar aquí y no solo en la
        // vista: el botón se puede reactivar desde el navegador.
        $evaluacion = evaluarReposicion($conn, $id_vehiculo_req, $id_usuario);
        if (!$evaluacion['puede']) {
            echo json_encode([
                'status'  => 'error',
                'motivo'  => $evaluacion['motivo'],
                'message' => $evaluacion['mensaje']
            ]);
            exit;
        }

        // El saldo que se guarda en la solicitud y va en el correo es el que calcula el
        // servidor. Antes se tomaba el que mandaba el navegador ($_POST['saldo']).
        $saldo_actual = $evaluacion['saldo'];

        $stmt = $conn->prepare("SELECT COALESCE(NULLIF(TRIM(REPLACE(CONCAT(IFNULL(nombres,''),' ',IFNULL(apellidos,'')),'  ',' ')),''), TRIM(nombre)) AS nombre FROM mess_rrhh.usuarios WHERE noEmpleado = ?");
        $stmt->bind_param("s", $noEmp);
        $stmt->execute();
        $row_u = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $nombre_sol = $row_u ? $row_u['nombre'] : 'Empleado #' . $noEmp;

        $stmt2 = $conn->prepare("SELECT placa, modelo, marca, efecticard FROM inventario WHERE id_vehiculo = ?");
        $stmt2->bind_param("i", $id_vehiculo_req);
        $stmt2->execute();
        $row_v = $stmt2->get_result()->fetch_assoc();
        $stmt2->close();
        $vehiculo_info = $row_v
            ? $row_v['placa'] . ' - ' . $row_v['modelo'] . ' ' . $row_v['marca']
            : 'Vehículo #' . $id_vehiculo_req;
        // Número de tarjeta Efecticard: es el dato con el que cuentas de gastos
        // identifica la tarjeta a reponer. No todos los vehículos lo tienen cargado,
        // así que se avisa explícitamente en lugar de mandar una celda vacía.
        $tarjeta_txt = ($row_v && !empty($row_v['efecticard']))
            ? htmlspecialchars((string) $row_v['efecticard'])
            : '<span style="color:#999">Sin tarjeta registrada</span>';

        // Km recorridos con el crédito que se está agotando. El ciclo arranca en la carga
        // donde el monto vuelve al crédito completo (CREDITO_TARJETA), así que el
        // recorrido es la diferencia entre la última lectura del odómetro y la de esa
        // carga. Sirve para juzgar si el consumo fue razonable antes de reponer.
        // Se toma la ÚLTIMA lectura por fecha, no MAX(km_actual): hay dedazos en la
        // captura (por ejemplo un 1681614 entre lecturas de ~169000) y con MAX salía un
        // recorrido de más de un millón de kilómetros.
        //
        // km_ultimo sale del helper compartido, que además de carga_gasolina mira los
        // check-ins: si el vehículo se usó después de la última carga, ese kilometraje es
        // el bueno. km_inicio sí es propio de carga_gasolina, porque el ciclo se define
        // por la carga en la que el monto vuelve al crédito completo.
        $stmtKm = $conn->prepare(
            "SELECT km_actual FROM carga_gasolina
              WHERE id_vehiculo = ? AND monto >= ?
              ORDER BY fecha_carga DESC, id DESC LIMIT 1"
        );
        $creditoTarjeta = CREDITO_TARJETA;
        $stmtKm->bind_param("ii", $id_vehiculo_req, $creditoTarjeta);
        $stmtKm->execute();
        $rowKm = $stmtKm->get_result()->fetch_assoc();
        $stmtKm->close();

        $kmUltimo = obtenerUltimoKM($conn, $id_vehiculo_req);
        $kmInicio = isset($rowKm['km_actual']) ? intval($rowKm['km_actual']) : 0;

        // Tope de coherencia: un crédito de $4,000 rinde del orden de 1,500 km. Un
        // resultado muy por encima solo puede venir de una lectura mal capturada, y es
        // preferible no decir nada a mandar una cifra absurda en el correo.
        $LIMITE_KM_CREDITO = 10000;
        $kmRecorrido = null;
        if ($kmUltimo > 0 && $kmInicio > 0 && $kmUltimo >= $kmInicio) {
            $diff = $kmUltimo - $kmInicio;
            if ($diff <= $LIMITE_KM_CREDITO) $kmRecorrido = $diff;
        }

        $kmRecorridoTxt = $kmRecorrido !== null
            ? number_format($kmRecorrido) . ' km'
            : 'Sin datos suficientes';
        $kmUltimoTxt = $kmUltimo > 0 ? number_format($kmUltimo) . ' km' : 'S/R';

        // Se reutiliza enviarCorreoMess() (includes/enviar_notificacion.php) en vez de
        // repetir aquí la configuración SMTP. Además acepta un destinatario alterno, que
        // sirve para mandar muestras sin escribirle a cuentas de gastos; el parámetro NO
        // se lee del POST, así que no se puede desviar el correo desde el cliente.
        require_once __DIR__ . '/includes/enviar_notificacion.php';

        // Cuentas de gastos (Ana Victoria Torres Lezama), que es quien repone el crédito.
        // Durante el desarrollo esto apuntaba al correo del programador para no molestar a
        // cuentas de gastos con cada prueba; ya en uso real va a quien resuelve.
        $destinatariosGas = isset($destinatariosGasPrueba) && $destinatariosGasPrueba
            ? $destinatariosGasPrueba
            : ['cuentasdegastos@mess.com.mx'];

        $cuerpoGas = '
            <html><body style="font-family:Arial,sans-serif;color:#222">
            <div style="text-align:center">
                <img width="20%" src="https://www.mess.com.mx/incidencias/img/MESS_05_Imagotipo_1.png">
                <hr style="border:2px solid #050D9E">
            </div>
            <div style="max-width:600px;margin:auto;padding:20px">
                <h2 style="color:#050D9E">Solicitud de Reposición de Crédito de Gasolina</h2>
                <p><strong>' . htmlspecialchars($nombre_sol) . '</strong> solicita reposición de crédito de gasolina a través del sistema de Control Vehicular.</p>
                <table style="border-collapse:collapse;width:100%;margin-top:16px">
                    <tr style="background:#f0f4ff">
                        <td style="padding:10px;border:1px solid #ccc"><strong>Vehículo</strong></td>
                        <td style="padding:10px;border:1px solid #ccc">' . htmlspecialchars($vehiculo_info) . '</td>
                    </tr>
                    <tr>
                        <td style="padding:10px;border:1px solid #ccc"><strong>No. de tarjeta Efecticard</strong></td>
                        <td style="padding:10px;border:1px solid #ccc">' . $tarjeta_txt . '</td>
                    </tr>
                    <tr style="background:#f0f4ff">
                        <td style="padding:10px;border:1px solid #ccc"><strong>Saldo actual</strong></td>
                        <td style="padding:10px;border:1px solid #ccc">$' . number_format($saldo_actual, 2) . '</td>
                    </tr>
                    <tr>
                        <td style="padding:10px;border:1px solid #ccc"><strong>Km recorridos con este crédito</strong></td>
                        <td style="padding:10px;border:1px solid #ccc">' . $kmRecorridoTxt . '</td>
                    </tr>
                    <tr style="background:#f0f4ff">
                        <td style="padding:10px;border:1px solid #ccc"><strong>Kilometraje actual</strong></td>
                        <td style="padding:10px;border:1px solid #ccc">' . $kmUltimoTxt . '</td>
                    </tr>
                    <tr>
                        <td style="padding:10px;border:1px solid #ccc"><strong>Fecha</strong></td>
                        <td style="padding:10px;border:1px solid #ccc">' . date('d/m/Y H:i') . '</td>
                    </tr>
                </table>
                <p style="margin-top:20px">
                    <a href="https://messbook.com.mx/ControlVehicular/historial_gasolina"
                       style="background:#050D9E;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none">
                        Ver historial de gasolina
                    </a>
                </p>
            </div>
            <p style="text-align:center;color:#888;font-size:12px">Mensaje automático — no responder.</p>
            </body></html>';

        // La solicitud se PERSISTE antes de enviar el correo. Hasta ahora solo se mandaba
        // el aviso y no quedaba rastro: no se podía saber cuántas había pendientes, quién
        // las resolvió ni cuándo. Es lo que alimenta la vista de validación.
        $idSolicitante = intval($_COOKIE['id_usuario'] ?? 0);
        $stmtSol = $conn->prepare(
            "INSERT INTO solicitudes_gas
                (id_vehiculo, id_usuario, saldo_solicitud, km_actual, km_recorrido, estatus, fecha)
             VALUES (?, ?, ?, ?, ?, 'PENDIENTE', NOW())"
        );
        $kmUltimoBd   = $kmUltimo > 0 ? $kmUltimo : null;
        $kmRecorridoBd = $kmRecorrido;   // null si no se pudo calcular con certeza
        $stmtSol->bind_param("iidii", $id_vehiculo_req, $idSolicitante, $saldo_actual, $kmUltimoBd, $kmRecorridoBd);
        $stmtSol->execute();
        $stmtSol->close();

        $resGas = enviarCorreoMess($destinatariosGas, 'Solicitud de reposición de crédito de gasolina', $cuerpoGas);
        if ($resGas['ok']) {
            echo json_encode(['status' => 'success', 'message' => 'Solicitud enviada correctamente al encargado.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error al enviar: ' . $resGas['error']]);
        }
        exit;
    }

    /**
     * Listado de solicitudes de recarga para la vista de validación.
     *
     * Ver la lista y resolverla son permisos distintos: verSolicitudesGas deja consultar
     * (BI, Roger, Óscar) y autorizaRecargaGas deja aprobar o rechazar (solo Vico). Se
     * devuelve `puedeResolver` para que la vista muestre u oculte los botones, aunque la
     * validación real se repite en el servidor al resolver.
     */
    if ($accion == 'consultarSolicitudesGas') {
        $noEmpSol = $_COOKIE['noEmpleado'] ?? 0;
        if (!tieneAccesoEspecial($conn, $noEmpSol, 'verSolicitudesGas')) {
            echo json_encode(['status' => 'error', 'message' => 'No tienes acceso a esta vista.']);
            exit;
        }

        // usuarios.id_usuario no es único: se empareja con la fila de mayor id para que
        // el JOIN no multiplique las solicitudes.
        $sql = "SELECT s.id, s.id_vehiculo, s.saldo_solicitud, s.km_actual, s.km_recorrido,
                       s.estatus, s.fecha, DATE(s.fecha) AS fecha_dia,
                       s.fecha_resuelto, s.notas_resolucion,
                       inv.placa, inv.marca, inv.modelo, inv.efecticard,
                       IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),''), u.nombre) AS solicitante,
                       COALESCE(NULLIF(TRIM(REPLACE(CONCAT(IFNULL(ur.nombres,''),' ',IFNULL(ur.apellidos,'')),'  ',' ')),''), TRIM(ur.nombre)) AS resolvio,
                       -- Lo que se lleva abonado a esta solicitud. Con una parcialidad la
                       -- tarjeta ya recibió dinero, así que el saldo real es
                       -- saldo_solicitud + esto, y es contra ese que se calcula el resto.
                       (SELECT IFNULL(SUM(ct.monto_abonado), 0)
                          FROM ciclos_tarjeta ct WHERE ct.id_solicitud = s.id) AS abonado_acumulado
                FROM solicitudes_gas s
                LEFT JOIN inventario inv ON inv.id_vehiculo = s.id_vehiculo
                LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) u_k ON u_k.id_usuario = s.id_usuario LEFT JOIN mess_rrhh.usuarios u ON u.id = u_k.id
                LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) ur_k ON ur_k.id_usuario = s.id_resuelve LEFT JOIN mess_rrhh.usuarios ur ON ur.id = ur_k.id
                LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = u.noEmpleado
                WHERE inv.estatus = 'Activo'
                ORDER BY FIELD(s.estatus,'PENDIENTE','APROBADA','RECHAZADA'), s.fecha DESC";

        $res = $conn->query($sql);
        $solicitudes = [];
        if ($res) { while ($row = $res->fetch_assoc()) $solicitudes[] = $row; }

        echo json_encode([
            'status'        => 'success',
            'puedeResolver' => tieneAccesoEspecial($conn, $noEmpSol, 'autorizaRecargaGas'),
            'credito'       => CREDITO_TARJETA,
            'solicitudes'   => $solicitudes
        ]);
        exit;
    }

    /**
     * Solicitudes que hizo el usuario logueado, para que pueda seguirlas.
     *
     * A diferencia de consultarSolicitudesGas, esta NO pide acceso especial: cualquiera
     * puede ver lo que él mismo pidió. Antes, quien solicitaba una reposición no tenía
     * forma de saber si se la habían aprobado, rechazado o abonado a medias — el estado
     * solo existía en la pantalla de quien autoriza.
     *
     * El filtro va contra s.id_usuario, o sea SUS solicitudes, no las de sus vehículos:
     * un vehículo prestado lo pide quien lo trae, y es esa persona la que da seguimiento.
     */
    if ($accion == 'misSolicitudesGas') {
        $idUsrSol = intval($id_usuario);
        if ($idUsrSol <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Sesión no válida.']);
            exit;
        }

        $stmt = $conn->prepare(
            "SELECT s.id, s.id_vehiculo, s.saldo_solicitud, s.km_actual, s.km_recorrido,
                    s.estatus, s.fecha, s.fecha_resuelto, s.notas_resolucion,
                    inv.placa, inv.marca, inv.modelo, inv.efecticard,
                    COALESCE(NULLIF(TRIM(REPLACE(CONCAT(IFNULL(ur.nombres,''),' ',IFNULL(ur.apellidos,'')),'  ',' ')),''), TRIM(ur.nombre)) AS resolvio,
                    (SELECT IFNULL(SUM(ct.monto_abonado), 0)
                       FROM ciclos_tarjeta ct WHERE ct.id_solicitud = s.id) AS abonado_acumulado
             FROM solicitudes_gas s
             LEFT JOIN inventario inv ON inv.id_vehiculo = s.id_vehiculo
             LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) ur_k ON ur_k.id_usuario = s.id_resuelve LEFT JOIN mess_rrhh.usuarios ur ON ur.id = ur_k.id
             WHERE s.id_usuario = ? AND inv.estatus = 'Activo'
             ORDER BY FIELD(s.estatus,'PENDIENTE','PARCIAL','APROBADA','RECHAZADA'), s.fecha DESC"
        );
        if (!$stmt) {
            echo json_encode(['status' => 'error', 'message' => 'Error al preparar la consulta.']);
            exit;
        }
        $stmt->bind_param("i", $idUsrSol);
        $stmt->execute();
        $res = $stmt->get_result();
        $mias = [];
        while ($row = $res->fetch_assoc()) { $mias[] = $row; }
        $stmt->close();

        echo json_encode([
            'status'      => 'success',
            'credito'     => CREDITO_TARJETA,
            'solicitudes' => $mias
        ]);
        exit;
    }

    /** Aprobar o rechazar una solicitud. Solo con autorizaRecargaGas. */
    if ($accion == 'resolverSolicitudGas') {
        $noEmpRes = $_COOKIE['noEmpleado'] ?? 0;
        if (!tieneAccesoEspecial($conn, $noEmpRes, 'autorizaRecargaGas')) {
            echo json_encode(['status' => 'error', 'message' => 'No tienes permiso para resolver solicitudes.']);
            exit;
        }

        $idSol      = intval($_POST['id_solicitud'] ?? 0);
        $resolucion = strtoupper(trim($_POST['resolucion'] ?? ''));
        $notas      = trim($_POST['notas'] ?? '');
        // Cuánto se abonó realmente a la tarjeta. Puede diferir de lo solicitado (recarga
        // parcial), y es lo que define el saldo con el que arranca el ciclo nuevo.
        $montoRecarga = isset($_POST['monto_recarga']) && is_numeric($_POST['monto_recarga'])
            ? round((float) $_POST['monto_recarga'], 2) : 0;

        if ($idSol <= 0 || !in_array($resolucion, ['APROBADA', 'RECHAZADA'], true)) {
            echo json_encode(['status' => 'error', 'message' => 'Datos incompletos.']);
            exit;
        }

        // Las notas son obligatorias en las dos resoluciones: si se aprueba hay que poder
        // reconstruir con qué criterio, y si se rechaza el solicitante necesita el motivo.
        if ($notas === '') {
            echo json_encode(['status' => 'error', 'message' => 'Las notas son obligatorias para resolver la solicitud.']);
            exit;
        }

        if ($resolucion === 'APROBADA' && $montoRecarga <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Captura el monto que se abonó a la tarjeta.']);
            exit;
        }

        // Fecha de recarga (o de respuesta, si se rechaza) editada por quien autoriza: p. ej.
        // abonó un día y lo registra después, o lo aprueba antes de abonar. La vista solo la
        // manda si la cambiaron; vacía = NOW(), como siempre.
        // Llega de un <input type="datetime-local"> ('2026-11-27T10:30').
        $fechaResuelto = null;
        $fechaPost = trim($_POST['fecha_resuelto'] ?? '');
        // Mismo nombre que ve quien autoriza en el modal.
        $nombreFecha = ($resolucion === 'APROBADA') ? 'La fecha de recarga' : 'La fecha de respuesta';
        if ($fechaPost !== '') {
            $dt = DateTime::createFromFormat('Y-m-d\TH:i', $fechaPost)
               ?: DateTime::createFromFormat('Y-m-d\TH:i:s', $fechaPost);
            if (!$dt) {
                echo json_encode(['status' => 'error', 'message' => $nombreFecha . ' no es válida.']);
                exit;
            }
            // Sin rango a propósito (27/11/2026): se acepta cualquier fecha, futura o
            // anterior a la solicitud. Solo se valida que sea una fecha.
            $fechaResuelto = $dt->format('Y-m-d H:i:00');
        }

        // Una recarga PARCIAL no cierra la solicitud: se queda abierta con estatus
        // 'PARCIAL' para no perder de vista que falta abonar el resto. Solo se marca
        // APROBADA cuando la tarjeta alcanza el crédito completo.
        //
        // El saldo efectivo es el que tenía al solicitar MÁS lo que ya se le abonó en
        // resoluciones anteriores; sin eso, el segundo abono volvería a compararse contra
        // el saldo original y nunca cerraría.
        $estatusFinal = $resolucion;
        $saldoEfectivo = 0.0;
        if ($resolucion === 'APROBADA') {
            $qs = $conn->prepare("SELECT saldo_solicitud FROM solicitudes_gas WHERE id = ? LIMIT 1");
            $qs->bind_param("i", $idSol);
            $qs->execute();
            $rs = $qs->get_result()->fetch_assoc();
            $qs->close();

            $saldoEfectivo = (float) ($rs['saldo_solicitud'] ?? 0) + abonadoDeSolicitud($conn, $idSol);
            // Tolerancia de centavo: DECIMAL(10,2) y sumas de floats no dan exacto.
            if ($saldoEfectivo + $montoRecarga < CREDITO_TARJETA - 0.01) {
                $estatusFinal = 'PARCIAL';
            }
        }

        // Se resuelve lo que sigue abierto: PENDIENTE o PARCIAL (esta última justamente
        // para poder abonarle el resto). Evita que dos personas la cambien dos veces o
        // que se reabra algo ya cerrado.
        // Con la sesión caducada ya no se llega aquí (includes/sesion_caducada.php): antes se
        // guardaba 0 y la solicitud salía con "Resolvió: S/R".
        $idResuelve = intval($_COOKIE['id_usuario'] ?? 0);
        // COALESCE: sin fecha editada ($fechaResuelto null) queda NOW().
        $stmt = $conn->prepare(
            "UPDATE solicitudes_gas
                SET estatus = ?, id_resuelve = ?, fecha_resuelto = COALESCE(?, NOW()), notas_resolucion = ?
              WHERE id = ? AND estatus IN ('PENDIENTE', 'PARCIAL')"
        );
        $stmt->bind_param("sissi", $estatusFinal, $idResuelve, $fechaResuelto, $notas, $idSol);
        $stmt->execute();
        $cambio = $stmt->affected_rows > 0;
        $stmt->close();

        if (!$cambio) {
            echo json_encode(['status' => 'error', 'message' => 'La solicitud ya fue resuelta o no existe.']);
            exit;
        }

        // Aprobar es lo que abre un ciclo de tarjeta nuevo: es el momento en que entra
        // dinero. El saldo inicial es lo que le quedaba más lo abonado, no el abono
        // solo — así una recarga parcial arranca con el saldo real de la tarjeta.
        $idCicloNuevo = 0;
        if ($resolucion === 'APROBADA') {
            $qv = $conn->prepare("SELECT id_vehiculo, saldo_solicitud FROM solicitudes_gas WHERE id = ? LIMIT 1");
            $qv->bind_param("i", $idSol);
            $qv->execute();
            $sv = $qv->get_result()->fetch_assoc();
            $qv->close();

            if ($sv) {
                // $saldoEfectivo ya trae el saldo original MÁS los abonos previos de esta
                // misma solicitud: en el segundo abono de una parcialidad, partir otra vez
                // de saldo_solicitud daría un saldo inicial más bajo que el real.
                $saldoInicial = round($saldoEfectivo + $montoRecarga, 2);
                $idCicloNuevo = abrirCicloTarjeta(
                    $conn, intval($sv['id_vehiculo']), date('Y-m-d H:i:s'),
                    $saldoInicial, $montoRecarga, 'APROBACION', $idSol, $idResuelve
                );
            }
        }

        // El aviso al solicitante no debe tumbar la resolución: si el correo falla, la
        // solicitud ya quedó resuelta igual.
        $avisado = false;
        try {
            require_once __DIR__ . '/includes/enviar_notificacion.php';
            $q = $conn->prepare(
                "SELECT s.saldo_solicitud, s.notas_resolucion, inv.placa, inv.marca, inv.modelo,
                        COALESCE(NULLIF(TRIM(REPLACE(CONCAT(IFNULL(u.nombres,''),' ',IFNULL(u.apellidos,'')),'  ',' ')),''), TRIM(u.nombre)) AS nombre_sol, u.correo AS correo_sol
                 FROM solicitudes_gas s
                 LEFT JOIN inventario inv ON inv.id_vehiculo = s.id_vehiculo
                 LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) u_k ON u_k.id_usuario = s.id_usuario LEFT JOIN mess_rrhh.usuarios u ON u.id = u_k.id
                 WHERE s.id = ? LIMIT 1"
            );
            $q->bind_param("i", $idSol);
            $q->execute();
            $d = $q->get_result()->fetch_assoc();
            $q->close();

            if ($d && !empty($d['correo_sol'])) {
                $aprobada = ($resolucion === 'APROBADA');
                $esc = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
                $vehiculo = trim($d['marca'] . ' ' . $d['modelo']) . ' — ' . $d['placa'];
                $contenido = '<h2>Hola ' . $esc($d['nombre_sol']) . ',</h2>'
                    . '<h3 style="font-weight:normal">Tu solicitud de reposición de crédito de gasolina fue <b>'
                    . ($aprobada ? 'aprobada' : 'rechazada') . '</b>.</h3>'
                    . '<table style="margin:0 auto; font-size:15px; line-height:1.6">'
                    . '<tr><td align="right"><b>Vehículo:</b></td><td align="left">' . $esc($vehiculo) . '</td></tr>'
                    // El monto abonado solo aplica cuando se aprobó. Es el dato que el
                    // solicitante necesita para saber con cuánto quedó su tarjeta, sobre
                    // todo cuando la recarga fue parcial y no por lo que pidió.
                    . ($aprobada
                        ? '<tr><td align="right"><b>Monto abonado:</b></td><td align="left">$'
                          . number_format($montoRecarga, 2) . '</td></tr>'
                          . '<tr><td align="right"><b>Saldo de la tarjeta:</b></td><td align="left">$'
                          . number_format((float) $d['saldo_solicitud'] + $montoRecarga, 2) . '</td></tr>'
                        : '')
                    . ($notas !== '' ? '<tr><td align="right"><b>Notas:</b></td><td align="left">' . $esc($notas) . '</td></tr>' : '')
                    . '</table>';

                $r = enviarCorreoMess(
                    [$d['correo_sol']],
                    ($aprobada ? 'Recarga de gasolina aprobada' : 'Recarga de gasolina rechazada') . ' — Control Vehicular',
                    plantillaCorreoMess(
                        $aprobada ? 'Recarga aprobada' : 'Recarga rechazada',
                        $aprobada ? 'rgb(29, 179, 47)' : 'rgb(200, 45, 45)',
                        $contenido
                    )
                );
                $avisado = $r['ok'];
            }
        } catch (Throwable $e) {
            error_log("Fallo al notificar resolución de recarga $idSol: " . $e->getMessage());
        }

        echo json_encode(['status' => 'success', 'notificado' => $avisado]);
        exit;
    }

    // Verificar si el vehículo tiene checklist completo antes de registrar gas
    /**
     * ¿El vehículo tiene su checklist al día para poder cargar gasolina?
     *
     * Se evalúa POR VEHÍCULO: el checklist más reciente del vehículo debe estar
     * 'completo'. Es exactamente la misma regla con la que qr_vehiculo.php pinta su
     * badge (ver obtenerDatosVehiculo en acciones_qr.php), y esa consistencia es el
     * punto: antes aquí se filtraba además por el id_usuario que estaba capturando, así
     * que en un préstamo el que maneja —que no llenó el checklist— veía "Checklist
     * pendiente" al mismo tiempo que la tarjeta del QR le decía "Completo".
     */
    if ($accion == 'verificarChecklistGas') {
        $id_vehiculo_chk = isset($_POST['id_vehiculo']) ? intval($_POST['id_vehiculo']) : 0;

        if (!$id_vehiculo_chk) {
            echo json_encode(['tiene' => false]);
            exit;
        }

        $stmt = $conn->prepare(
            "SELECT estatus FROM checklist
             WHERE id_vehiculo = ?
             ORDER BY fecha DESC, id_checklist DESC
             LIMIT 1"
        );
        $stmt->bind_param("i", $id_vehiculo_chk);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $tiene = $row && $row['estatus'] === 'completo';

        // Se devuelve también el estatus para que el front pueda decir POR QUÉ está
        // bloqueado (sin checklist vs. con un borrador a medias) en vez de un genérico.
        echo json_encode(['tiene' => $tiene, 'estatus' => $row['estatus'] ?? null]);
        exit;
    }

    /**
     * Cargas de gasolina que consumieron el crédito de una solicitud.
     *
     * Se resuelven por CICLO DE TARJETA, no por una ventana de fechas.
     *
     * Antes esto tomaba el rango entre la última solicitud aprobada y esta. Funcionaba
     * mientras cada crédito naciera de una solicitud, pero se rompía justo en el caso
     * que reportaron: una recarga parcial hecha fuera del flujo no movía la ventana, así
     * que sus cargas se sumaban al crédito anterior y el total gastado salía inflado.
     *
     * Ahora cada carga trae su id_ciclo y basta con pedir el ciclo que estaba vigente
     * cuando se hizo la solicitud.
     */
    if ($accion == 'historialCargasSolicitud') {
        $noEmpHist = $_COOKIE['noEmpleado'] ?? 0;
        if (!tieneAccesoEspecial($conn, $noEmpHist, 'verSolicitudesGas')) {
            echo json_encode(['status' => 'error', 'message' => 'No tienes acceso a esta vista.']);
            exit;
        }

        $idSolHist = isset($_POST['id_solicitud']) ? intval($_POST['id_solicitud']) : 0;
        if ($idSolHist <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Solicitud inválida.']);
            exit;
        }

        $stmtS = $conn->prepare(
            "SELECT s.id, s.id_vehiculo, s.fecha, s.saldo_solicitud, s.estatus,
                    inv.placa, inv.marca, inv.modelo, inv.efecticard,
                    -- Usuario del VEHÍCULO (su dueño/asignado), que no es necesariamente
                    -- quien pidió la recarga. Se prefiere el nombre de RRHH y se cae al
                    -- texto que guarda inventario cuando el id_usuario quedó huérfano.
                    IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),''),
                           NULLIF(TRIM(inv.usuario), '')) AS usuario_vehiculo
             FROM solicitudes_gas s
             LEFT JOIN inventario inv ON inv.id_vehiculo = s.id_vehiculo
             LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) uv_k ON uv_k.id_usuario = inv.id_usuario LEFT JOIN mess_rrhh.usuarios uv ON uv.id = uv_k.id
             LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = uv.noEmpleado
             WHERE s.id = ? LIMIT 1"
        );
        $stmtS->bind_param("i", $idSolHist);
        $stmtS->execute();
        $sol = $stmtS->get_result()->fetch_assoc();
        $stmtS->close();

        if (!$sol) {
            echo json_encode(['status' => 'error', 'message' => 'No se encontró la solicitud.']);
            exit;
        }

        // Ciclo vigente al momento de la solicitud: empezó antes y todavía no había sido
        // reemplazado por el siguiente.
        $stmtCi = $conn->prepare(
            "SELECT id_ciclo, fecha_inicio, fecha_fin, saldo_inicial, monto_abonado, origen, estatus
             FROM ciclos_tarjeta
             WHERE id_vehiculo = ? AND fecha_inicio <= ?
               AND (fecha_fin IS NULL OR fecha_fin > ?)
             ORDER BY fecha_inicio DESC, id_ciclo DESC LIMIT 1"
        );
        $stmtCi->bind_param("iss", $sol['id_vehiculo'], $sol['fecha'], $sol['fecha']);
        $stmtCi->execute();
        $ciclo = $stmtCi->get_result()->fetch_assoc();
        $stmtCi->close();

        // Cargas y recorridos hasta el corte de la solicitud. La misma función arma cada
        // ciclo del reporte descargable (reporteGasVehiculo), para que el modal y el Excel
        // no den cifras distintas.
        $det = detalleCicloTarjeta($conn, intval($sol['id_vehiculo']), $ciclo ?: null, $sol['fecha']);

        echo json_encode([
            'status'        => 'success',
            'solicitud'     => $sol,
            'ciclo'         => $ciclo ?: null,
            'desde'         => $ciclo['fecha_inicio'] ?? null,
            'hasta'         => $ciclo['fecha_fin'] ?? $sol['fecha'],
            'total_gastado' => $det['total_gastado'],
            'km_ciclo'      => $det['km_ciclo'],
            'cargas'        => $det['cargas'],
            'corte'         => $det['corte'],
            'recorridos'    => $det['recorridos']
        ]);
        exit;
    }

    /**
     * Reporte de gasolina de UN vehículo, para descargar en Excel desde el historial.
     *
     * Es el mismo contenido que el detalle de una solicitud (recorridos intercalados con
     * cargas), pero de TODOS los ciclos de la tarjeta. Lo usa cada ingeniero, así que el
     * permiso es el del historial (vehículos asignados, prestados o de su área), no
     * verSolicitudesGas, que solo tienen quienes autorizan.
     *
     * A diferencia del modal, cada ciclo se toma completo hasta su cierre (o hasta hoy si
     * sigue abierto): entre la solicitud y la aprobación el vehículo también se usa, y en
     * un reporte de todo el historial esos viajes no deben perderse entre dos ciclos. Las
     * solicitudes que caen dentro del ciclo se marcan como cortes donde ocurrieron.
     */
    if ($accion == 'reporteGasVehiculo') {
        $idVehRep = isset($_POST['id_vehiculo']) ? intval($_POST['id_vehiculo']) : 0;
        if ($idVehRep <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Selecciona un vehículo.']);
            exit;
        }

        // Salvaguarda anti-IDOR, igual que obtenerHistorialGas.
        $perm = vehiculosPermitidosGas($conn, $id_usuario, $noEmpleado);
        if (!$perm['todas'] && !in_array($idVehRep, $perm['ids'], true)) {
            echo json_encode(['status' => 'error', 'message' => 'No tienes acceso a este vehículo.']);
            exit;
        }

        $stmtV = $conn->prepare(
            "SELECT inv.id_vehiculo, inv.placa, inv.marca, inv.modelo, inv.efecticard,
                    IFNULL(NULLIF(TRIM(CONCAT(IFNULL(rrhh.nombres,''),' ',IFNULL(rrhh.apellidos,''))),''),
                           NULLIF(TRIM(inv.usuario), '')) AS usuario_vehiculo
             FROM inventario inv
             LEFT JOIN (SELECT id_usuario, id FROM (SELECT id_usuario, id, ROW_NUMBER() OVER (PARTITION BY id_usuario ORDER BY estatus = 1 DESC, id) AS rn FROM mess_rrhh.usuarios WHERE id_usuario > 0) rrhh_uno WHERE rn = 1) uv_k ON uv_k.id_usuario = inv.id_usuario LEFT JOIN mess_rrhh.usuarios uv ON uv.id = uv_k.id
             LEFT JOIN mess_rrhh.usuarios rrhh ON rrhh.noEmpleado = uv.noEmpleado
             WHERE inv.id_vehiculo = ? LIMIT 1"
        );
        $stmtV->bind_param("i", $idVehRep);
        $stmtV->execute();
        $veh = $stmtV->get_result()->fetch_assoc();
        $stmtV->close();
        if (!$veh) {
            echo json_encode(['status' => 'error', 'message' => 'No se encontró el vehículo.']);
            exit;
        }

        $stmtCs = $conn->prepare(
            "SELECT id_ciclo, fecha_inicio, fecha_fin, saldo_inicial, monto_abonado, origen, estatus
             FROM ciclos_tarjeta WHERE id_vehiculo = ?
             ORDER BY fecha_inicio DESC, id_ciclo DESC"
        );
        $stmtCs->bind_param("i", $idVehRep);
        $stmtCs->execute();
        $resCs = $stmtCs->get_result();
        $ciclosRep = [];
        while ($row = $resCs->fetch_assoc()) $ciclosRep[] = $row;
        $stmtCs->close();

        $stmtSo = $conn->prepare(
            "SELECT id, fecha, saldo_solicitud, estatus FROM solicitudes_gas
             WHERE id_vehiculo = ? AND fecha >= ? AND (? IS NULL OR fecha < ?)
             ORDER BY fecha ASC, id ASC"
        );

        $secciones = [];
        foreach ($ciclosRep as $ci) {
            $hasta = $ci['fecha_fin'] ?? date('Y-m-d H:i:s');
            $det = detalleCicloTarjeta($conn, $idVehRep, $ci, $hasta);

            $solicitudes = [];
            $stmtSo->bind_param("isss", $idVehRep, $ci['fecha_inicio'], $ci['fecha_fin'], $ci['fecha_fin']);
            $stmtSo->execute();
            $resSo = $stmtSo->get_result();
            while ($row = $resSo->fetch_assoc()) $solicitudes[] = $row;

            $secciones[] = [
                'ciclo'         => $ci,
                'solicitudes'   => $solicitudes,
                'cargas'        => $det['cargas'],
                'recorridos'    => $det['recorridos'],
                'total_gastado' => $det['total_gastado'],
                'km_ciclo'      => $det['km_ciclo']
            ];
        }
        $stmtSo->close();

        // Cargas de antes de que existieran los ciclos de tarjeta. Van sin recorridos: no
        // hay un crédito que acote la ventana y traerían todo el historial del vehículo.
        $det = detalleCicloTarjeta($conn, $idVehRep, null, null);

        echo json_encode([
            'status'       => 'success',
            'vehiculo'     => $veh,
            'saldo_actual' => saldoActualTarjeta($conn, $idVehRep),
            'generado'     => date('Y-m-d H:i:s'),
            'secciones'    => $secciones,
            'sin_ciclo'    => $det['cargas']
        ]);
        exit;
    }
?>