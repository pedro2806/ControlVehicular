<?php
/**
 * Equipo del usuario según el organigrama, para el filtro "Ver" de las pantallas de
 * consulta (js/global/filtro_equipo.js). La regla de alcance vive en
 * includes/alcance_equipo.php.
 */
include 'includes/api_bootstrap.php';

$accion     = $_POST['accion'] ?? '';
$noEmpleado = trim((string) ($_COOKIE['noEmpleado'] ?? ''));

if ($accion === 'miEquipo') {
    // Solo gente con vehículo y los jefes que llevan a ella (arbolEquipoConVehiculos).
    // Quien no tiene a nadie así recibe la lista vacía y la pantalla no muestra el filtro.
    $personas = array_map(function ($p) {
        return [
            'noEmpleado'    => $p['noEmpleado'],
            'nombre'        => $p['nombre'],
            'nivel'         => $p['nivel'],
            'tieneGente'    => $p['tieneGente'],
            'vehiculosRama' => $p['vehiculosRama'],
        ];
    }, arbolEquipoConVehiculos($conn, $noEmpleado));

    echo json_encode(['status' => 'success', 'personas' => $personas], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Acción no reconocida.']);
