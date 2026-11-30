<?php
/**
 * Sesión caducada a medias: queda la cookie noEmpleado, pero ya no la del id del usuario.
 *
 * El login pone todas las cookies con la misma caducidad (~28 h), así que caducan juntas. Pero
 * hasta el 30/11/2026, inicio.php reescribía noEmpleado en path=/ sin caducidad
 * (syncCookieNoEmpleado). Con esa cookie se seguía entrando a las vistas y pasando los
 * permisos sin saber quién era el usuario, y lo que guardaba quedaba con id_usuario 0: las
 * recargas de gas con "Resolvió: S/R" del 18 al 24/11/2026. Esa sesión se cierra completa:
 * menu.php manda a logout y los endpoints (api_bootstrap.php) responden sesion = 'caducada',
 * que el manejador global de encabezado.php también manda a logout.
 *
 * Se revisa que la cookie del id EXISTA, no que valga más de 0: las altas sin id en RRHH la
 * traen vacía (o "null" en id_usuarioL) y su sesión sí es válida.
 *
 * Lo incluyen menu.php (vistas) e includes/api_bootstrap.php (endpoints).
 */
function sesionCaducada(): bool {
    $noEmpleado = trim((string) ($_COOKIE['noEmpleado'] ?? ''));
    return $noEmpleado !== '' && !isset($_COOKIE['id_usuario']) && !isset($_COOKIE['id_usuarioL']);
}
