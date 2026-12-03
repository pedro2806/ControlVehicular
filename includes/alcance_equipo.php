<?php
/**
 * Visibilidad por organigrama, en cascada.
 *
 * Cada jefe ve, solo para CONSULTAR, los vehículos de toda su gente: subordinados directos
 * e indirectos, hacia abajo hasta el último nivel (decisión del 01/12/2026). Las acciones
 * (registrar, autorizar, editar) no cambian.
 *
 * - El organigrama es mess_rrhh.usuarios.jefe, que guarda el noEmpleado del jefe. Es el mismo
 *   dato con el que Gestión Personal dibuja el organigrama (gestionPersonal/action_controller.php).
 *   El DG es su propio jefe; por eso se excluye noEmpleado = jefe al recorrer.
 * - "La gente de X" son solo empleados activos (estatus = 1).
 * - Sus vehículos son los activos donde son dueño o responsable (inventario.id_usuario /
 *   id_us_asignado). Lo que registraron en vehículos ajenos (préstamos) no entra.
 * - CV guarda todo por id_usuario, que en RRHH NO es único. Un id compartido solo cuenta si
 *   todas las personas que lo comparten están en el conjunto: así nadie ve lo de otro equipo.
 * - El recorrido se hace dentro de mess_rrhh (latin1) y se cruza con CV por id_usuario (int);
 *   comparar noEmpleado contra columnas utf8mb4 de CV da "Illegal mix of collations".
 * - verTodosVehiculo y los demás permisos de "ver todo" siguen igual; esto se SUMA.
 *
 * Filtro de pantalla (POST `equipo`, lo arma js/global/filtro_equipo.js):
 *   ''     → modo 'todo': lo que la pantalla mostraba antes + todo el equipo (por defecto).
 *            Para quien no tiene gente a cargo es exactamente lo de antes.
 *   'mio'  → modo 'mio': solo lo propio (vehículos propios y registros propios), aunque la
 *            persona tenga un permiso de "ver todo".
 *   '<noEmpleado X>' → modo 'rama': solo X y toda su gente, si X está en el equipo.
 */

/**
 * Nombre para mostrar: nombres + apellidos de RRHH, nunca las columnas `nombre` ni
 * `usuario`. Algunas filas traen tabuladores y saltos de línea pegados.
 */
function nombreEquipo($nombres, $apellidos, $noEmpleado) {
    $n = trim(preg_replace('/\s+/u', ' ', trim((string) $nombres) . ' ' . trim((string) $apellidos)));
    return $n !== '' ? $n : 'Sin nombre en RRHH (No. ' . $noEmpleado . ')';
}

/**
 * Gente debajo de $noEmpleado en el organigrama (directos e indirectos), solo activos.
 * Cada fila: noEmpleado, nombre, jefe, nivel (1 = directo), id_usuario (int o 0).
 * Se cachea por petición: varias acciones lo piden más de una vez.
 */
function equipoDe(mysqli $conn, $noEmpleado): array {
    static $cache = [];
    $ne = trim((string) $noEmpleado);
    // Sin sesión (o un intval de cookie vacía, '0') no hay equipo: con '0' se colaría la gente
    // que en RRHH tiene jefe = 0.
    if ($ne === '' || !ctype_digit($ne) || intval($ne) <= 0) return [];
    if (isset($cache[$ne])) return $cache[$ne];

    // UNION DISTINCT y el tope de nivel cortan un ciclo si alguien llegara a capturarlo en
    // RRHH (hoy no hay); sin ellos la consulta recursiva no terminaría.
    $stmt = $conn->prepare(
        "WITH RECURSIVE sub (noEmpleado, nivel) AS (
             SELECT u.noEmpleado, 1 FROM mess_rrhh.usuarios u
              WHERE u.jefe = ? AND u.estatus = 1 AND u.noEmpleado <> u.jefe
             UNION DISTINCT
             SELECT u.noEmpleado, s.nivel + 1 FROM mess_rrhh.usuarios u
               JOIN sub s ON u.jefe = s.noEmpleado
              WHERE u.estatus = 1 AND u.noEmpleado <> u.jefe AND s.nivel < 20
         )
         SELECT s.noEmpleado, MIN(s.nivel) AS nivel, u.jefe, IFNULL(u.id_usuario, 0) AS id_usuario,
                u.nombres, u.apellidos
           FROM sub s
           JOIN mess_rrhh.usuarios u ON u.noEmpleado = s.noEmpleado AND u.estatus = 1
          WHERE s.noEmpleado <> ?
          GROUP BY s.noEmpleado, u.jefe, u.id_usuario, u.nombres, u.apellidos"
    );
    if (!$stmt) {
        error_log('equipoDe: prepare falló - ' . $conn->error);
        return $cache[$ne] = [];
    }
    $stmt->bind_param('ss', $ne, $ne);
    $stmt->execute();
    $res = $stmt->get_result();
    $equipo = [];
    while ($f = $res->fetch_assoc()) {
        $equipo[] = [
            'noEmpleado' => (string) $f['noEmpleado'],
            'nombre'     => nombreEquipo($f['nombres'], $f['apellidos'], $f['noEmpleado']),
            'jefe'       => (string) $f['jefe'],
            'nivel'      => intval($f['nivel']),
            'id_usuario' => intval($f['id_usuario']),
        ];
    }
    $stmt->close();
    return $cache[$ne] = $equipo;
}

/**
 * El equipo en orden de árbol (cada jefe seguido de su gente), para el selector. En cada
 * nivel van primero quienes tienen gente y luego los demás, por nombre: así el selector
 * separa cada jefe con su equipo y junta al final a los que no tienen a nadie.
 * Agrega tieneGente a cada persona.
 */
function arbolEquipo(array $equipo, $raiz): array {
    $hijos = [];
    foreach ($equipo as $p) $hijos[$p['jefe']][] = $p;
    foreach ($hijos as &$lista) {
        usort($lista, function ($a, $b) use ($hijos) {
            $gente = !empty($hijos[$b['noEmpleado']]) <=> !empty($hijos[$a['noEmpleado']]);
            return $gente ?: strcasecmp($a['nombre'], $b['nombre']);
        });
    }
    unset($lista);

    $orden = [];
    $visitados = [];
    // nivel se recalcula como la profundidad en ESTE árbol (cambia si se quitaron jefes).
    $recorrer = function ($jefe, $nivel) use (&$recorrer, &$orden, &$visitados, $hijos) {
        foreach ($hijos[$jefe] ?? [] as $p) {
            if (isset($visitados[$p['noEmpleado']])) continue;
            $visitados[$p['noEmpleado']] = true;
            $p['tieneGente'] = !empty($hijos[$p['noEmpleado']]);
            $p['nivel'] = $nivel;
            $orden[] = $p;
            $recorrer($p['noEmpleado'], $nivel + 1);
        }
    };
    $recorrer((string) $raiz, 1);
    return $orden;
}

/**
 * El árbol del selector, solo con gente activa que tiene vehículo propio (dueño o
 * responsable). Sin la poda la lista se llenaba de gente sin auto (con Hugo Soria: 37
 * personas, 15 vehículos). Un jefe sin vehículo tampoco se pinta (decisión del 01/12/2026):
 * su gente sube a colgar del jefe visible más cercano. Elegir a ese jefe visible sigue
 * trayendo toda su rama real, porque el servidor la calcula con el organigrama completo.
 * Cada fila lleva vehiculosRama: los vehículos de esa persona y su gente.
 */
function arbolEquipoConVehiculos(mysqli $conn, $noEmpleado): array {
    $equipo = equipoDe($conn, $noEmpleado);
    if (!$equipo) return [];

    // Vehículos por id_usuario, con la misma regla de ids compartidos que el alcance.
    $ids = idsUsuarioDe($conn, $equipo);
    $porId = [];
    if ($ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $conn->prepare(
            "SELECT id_vehiculo, id_usuario, id_us_asignado FROM inventario
              WHERE estatus = 'Activo' AND (id_usuario IN ($ph) OR id_us_asignado IN ($ph))"
        );
        if ($stmt) {
            $params = array_merge($ids, $ids);
            $stmt->bind_param(str_repeat('i', count($params)), ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            $validos = array_flip($ids);
            while ($f = $res->fetch_assoc()) {
                foreach ([intval($f['id_usuario']), intval($f['id_us_asignado'])] as $u) {
                    if (isset($validos[$u])) $porId[$u][intval($f['id_vehiculo'])] = true;
                }
            }
            $stmt->close();
        }
    }

    // Vehículos de cada rama, de las hojas hacia arriba (más profundo primero).
    $hijos = [];
    $propios = [];
    foreach ($equipo as $p) {
        $hijos[$p['jefe']][] = $p['noEmpleado'];
        $propios[$p['noEmpleado']] = $porId[$p['id_usuario']] ?? [];
    }
    $porNivel = $equipo;
    usort($porNivel, function ($a, $b) { return $b['nivel'] - $a['nivel']; });
    $rama = [];
    foreach ($porNivel as $p) {
        $v = $propios[$p['noEmpleado']];
        foreach ($hijos[$p['noEmpleado']] ?? [] as $h) $v += $rama[$h] ?? [];
        $rama[$p['noEmpleado']] = $v;
    }

    // Se poda y se arma el orden de árbol; tieneGente cuenta solo a la gente que quedó.
    $conVehiculos = array_values(array_filter($equipo, function ($p) use ($rama) {
        return !empty($rama[$p['noEmpleado']]);
    }));
    return array_map(function ($p) use ($rama) {
        $p['vehiculosRama'] = count($rama[$p['noEmpleado']]);
        return $p;
    }, arbolEquipo($conVehiculos, $noEmpleado));
}

/** noEmpleado de X y de toda su gente, tomados del equipo ya calculado (sin otra consulta). */
function ramaDe(array $equipo, $noEmpleadoX): array {
    $hijos = [];
    foreach ($equipo as $p) $hijos[$p['jefe']][] = $p['noEmpleado'];
    $rama = [];
    $pendientes = [(string) $noEmpleadoX];
    while ($pendientes) {
        $ne = array_pop($pendientes);
        if (isset($rama[$ne])) continue;
        $rama[$ne] = true;
        foreach ($hijos[$ne] ?? [] as $h) $pendientes[] = $h;
    }
    return array_keys($rama);
}

/**
 * id_usuario de CV de un conjunto de personas. Quita los vacíos (altas sin id en RRHH) y
 * los ids compartidos con alguien de fuera del conjunto (ver encabezado).
 */
function idsUsuarioDe(mysqli $conn, array $personas): array {
    $porId = [];
    foreach ($personas as $p) {
        if ($p['id_usuario'] > 0) $porId[$p['id_usuario']][] = (string) $p['noEmpleado'];
    }
    if (!$porId) return [];

    $ids = array_keys($porId);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare(
        "SELECT id_usuario, GROUP_CONCAT(noEmpleado) AS duenos
           FROM mess_rrhh.usuarios
          WHERE id_usuario IN ($ph)
          GROUP BY id_usuario HAVING COUNT(*) > 1"
    );
    if ($stmt) {
        $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($f = $res->fetch_assoc()) {
            $duenos = array_map('trim', explode(',', $f['duenos']));
            if (array_diff($duenos, $porId[intval($f['id_usuario'])])) {
                unset($porId[intval($f['id_usuario'])]);
            }
        }
        $stmt->close();
    }
    return array_map('intval', array_keys($porId));
}

/** Vehículos activos donde alguno de esos id_usuario es dueño o responsable. */
function vehiculosDeUsuarios(mysqli $conn, array $idsUsuario): array {
    $idsUsuario = array_values(array_unique(array_filter(array_map('intval', $idsUsuario))));
    if (!$idsUsuario) return [];
    $ph = implode(',', array_fill(0, count($idsUsuario), '?'));
    $stmt = $conn->prepare(
        "SELECT id_vehiculo FROM inventario
          WHERE estatus = 'Activo' AND (id_usuario IN ($ph) OR id_us_asignado IN ($ph))"
    );
    if (!$stmt) return [];
    $params = array_merge($idsUsuario, $idsUsuario);
    $stmt->bind_param(str_repeat('i', count($params)), ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    $ids = [];
    while ($f = $res->fetch_assoc()) $ids[] = intval($f['id_vehiculo']);
    $stmt->close();
    return $ids;
}

/**
 * Alcance de equipo del usuario para una pantalla de consulta.
 *
 * @return array{esJefe: bool, modo: string, usuarios: int[], vehiculos: int[]}
 *   modo 'todo' → la pantalla filtra como antes (incluido su "ver todo") OR equipo.
 *                 Sin gente a cargo, usuarios/vehiculos van vacíos: nada cambia.
 *   modo 'mio'  → SOLO lo propio, ignorando los permisos de "ver todo"
 *   modo 'rama' → SOLO los vehículos/usuarios de la rama elegida
 */
function alcanceEquipo(mysqli $conn, $noEmpleado, $filtro = ''): array {
    $equipo = equipoDe($conn, $noEmpleado);
    $filtro = trim((string) $filtro);
    if ($filtro === 'mio') {
        return ['esJefe' => !empty($equipo), 'modo' => 'mio', 'usuarios' => [], 'vehiculos' => []];
    }
    if (!$equipo) {
        return ['esJefe' => false, 'modo' => 'todo', 'usuarios' => [], 'vehiculos' => []];
    }

    if ($filtro === '' || $filtro === 'todo') {
        $modo = 'todo';
        $personas = $equipo;
    } else {
        // Solo se acepta a alguien del propio equipo: el filtro llega del navegador y no
        // puede servir para asomarse a la rama de otro jefe.
        $enEquipo = false;
        foreach ($equipo as $p) { if ($p['noEmpleado'] === $filtro) { $enEquipo = true; break; } }
        if (!$enEquipo) return ['esJefe' => true, 'modo' => 'rama', 'usuarios' => [], 'vehiculos' => []];
        $modo = 'rama';
        $rama = array_flip(ramaDe($equipo, $filtro));
        $personas = array_values(array_filter($equipo, function ($p) use ($rama) {
            return isset($rama[$p['noEmpleado']]);
        }));
    }

    $usuarios = idsUsuarioDe($conn, $personas);
    return [
        'esJefe'    => true,
        'modo'      => $modo,
        'usuarios'  => $usuarios,
        'vehiculos' => vehiculosDeUsuarios($conn, $usuarios),
    ];
}

/** Filtro de equipo que mandó la pantalla (POST `equipo`). */
function filtroEquipoPost(): string {
    return trim((string) ($_POST['equipo'] ?? ''));
}

/**
 * "(1,2,3)" para un IN. Los ids salen de la BD y pasan por intval: nada del usuario llega
 * aquí (el filtro solo entra por la consulta preparada de equipoDe). Vacío → "(0)", que no
 * empata con nada.
 */
function listaEnterosSql(array $ids): string {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    return '(' . ($ids ? implode(',', $ids) : '0') . ')';
}
