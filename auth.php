<?php
/**
 * auth.php — validación central de sesión para ControlVehicular.
 *
 * Adaptación de loginMaster/auth.php (rama auth-sesion-caducada, commit 5c85311).
 * En CV no había nada equivalente: la identidad era solo la cookie noEmpleado sin
 * firmar y no se usaba $_SESSION en todo el repo (ver CLAUDE.md: "No usa $_SESSION.
 * Todo está en cookies"). Solo existía el parche parcial includes/sesion_caducada.php,
 * que cubre la sesión caducada a medias (hay noEmpleado pero ya no id_usuario ni
 * id_usuarioL); ese parche se conserva como segunda capa.
 *
 * Reglas (mismo patrón que loginMaster, adaptado a CV):
 *  1. La sesión dura 12 h (43200 s), con el mismo almacén que ya usa loginMaster
 *     (/var/cpanel/php/sessions/ea-php82) cuando ese directorio existe en el
 *     servidor. En local (WAMP) no se fuerza el save_path, para no romper la
 *     sesión local.
 *  2. La caducidad se verifica AQUÍ con la última actividad guardada en la sesión
 *     (cv_ultima_actividad), no solo con gc_maxlifetime: el recolector de PHP
 *     borra el archivo de sesión solo de vez en cuando, así que una sesión vencida
 *     puede seguir leyéndose. Si pasa el tiempo sin actividad, la sesión se
 *     destruye y se borran las cookies de identidad de CV, y se va al login con
 *     mensaje. Cada petición válida refresca la última actividad.
 *  3. La sesión sola no basta: la cookie noEmpleadoL debe estar presente y ser el
 *     mismo número que la sesión. Si la cookie caducó o se borró, la sesión ya no
 *     vale aunque siga viva, se destruye y se va al login con mensaje. Así nunca
 *     se queda una vista trabajando con un usuario que el sistema ya no sabe
 *     quién es (el caso de las recargas de gas con "Resolvió: S/R" del
 *     18 al 24/11/2026, con id_usuario 0).
 *  4. Si no hay sesión, se restaura SOLO desde la cookie noEmpleadoL, solo si es
 *     solo dígitos. La cookie noEmpleado sin sufijo NO se acepta: no tiene
 *     expires (la reescribía inicio.php hasta el 30/11/2026 con
 *     syncCookieNoEmpleado) y reviviría la sesión aunque todo lo demás ya venció.
 *     La cookie no se valida contra BD aquí, igual que en loginMaster.
 *  5. Si no hay sesión ni cookie válida, la sesión caducó: se niega y se hace
 *     exit SIEMPRE, con mensaje y al login (index.php):
 *     - AJAX/JSON -> 401 con JSON {success:false, sesion:'caducada',
 *       message:'Tu sesión caducó. Vuelve a iniciar sesión.',
 *       redirect:'index.php?sesion=caducada'} para que el JS muestre el mensaje
 *       y redirija al login. El 'sesion' va además porque el manejador global de
 *       encabezado.php ya redirige a logout cuando lo ve.
 *     - Vista normal -> header('Location: index.php?sesion=caducada')
 *       + fallback JS + exit. index.php lee ?sesion=caducada y muestra el aviso
 *       con SweetAlert2 (Fase 4).
 *  6. Doble validación (Fase 1b, 2026-12-07, 8 h de inactividad): la cookie
 *     noEmpleado de CV (path /ControlVehicular) TAMBIÉN debe existir y ser el
 *     mismo número que la sesión. Las escrituras leen esa cookie
 *     (p. ej. acciones_gas.php) y no tiene respaldo: si venció, guardarían sin
 *     identidad, como las recargas "S/R" de noviembre. Las cookies de CV se
 *     ponen al entrar con 8 h de vida (index.php y validaLoginMaster.php) y
 *     cada petición válida las reemite con 8 h por delante, así que las 8 h
 *     cuentan desde la última actividad, no desde el login. No se exige
 *     id_usuario: hay altas sin id en RRHH y su sesión sí vale; su respaldo
 *     (id_usuarioL -> id_usuario) ya vive en includes/sesion_cookies.php.
 *
 * Las claves de sesión llevan prefijo cv_ (cv_noEmpleado, cv_ultima_actividad)
 * para no chocar con las de loginMaster (noEmpleado, lm_ultima_actividad) si en
 * el servidor comparten el mismo almacén de sesiones. Las COOKIES no cambian de
 * nombre: no se crea ninguna cookie nueva.
 *
 * Dónde nace la sesión (Fase 1): index.php (login directo de CV) y
 * validaLoginMaster.php (puente desde loginMaster) ponen
 * $_SESSION['cv_noEmpleado'] y $_SESSION['cv_ultima_actividad'] al validar al
 * usuario. Sin eso, la primera visita a una vista restauraría la sesión desde
 * la cookie por el respaldo de la regla 4, pero el login es el lugar correcto.
 *
 * Incluir como PRIMERA línea en las vistas, antes de cualquier salida (HTML,
 * echo o header), por ejemplo en inicio.php (Fase 2):
 *   <?php require_once __DIR__ . '/auth.php'; cvRequireLogin(); ?>
 *
 * En esta fase (Fase 1 + Fase 1b) el archivo solo se crea y se siembra la sesión
 * en los dos puntos de entrada. Todavía NO se conecta en ninguna vista ni
 * endpoint: el comportamiento en producción no cambia.
 *
 * No emite salida en el camino feliz. No toca el login (index.php /
 * validaLoginMaster.php) salvo la siembra de la sesión, ni el cierre de sesión
 * (logout.php).
 */

define('CV_SESSION_LIFETIME', 43200); // 12 horas
define('CV_COOKIE_LIFETIME', 28800);  // 8 horas de inactividad (Fase 1b)

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', (string)CV_SESSION_LIFETIME);
    ini_set('session.cookie_lifetime', (string)CV_SESSION_LIFETIME);
    ini_set('session.cookie_path', '/');
    $cvSessionPath = '/var/cpanel/php/sessions/ea-php82';
    if (is_dir($cvSessionPath)) {
        ini_set('session.save_path', $cvSessionPath);
    }
    session_start();
}

function cvCerrarSesion(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    // Borrar las cookies de identidad DE CV, en los dos paths donde pueden vivir
    // (sin path quedan en /ControlVehicular; la vieja copia de noEmpleado quedó
    // en path=/). Es la misma lista que borra logout.php.
    // Las *L (noEmpleadoL, id_usuarioL, ...) NO se tocan: son de loginMaster y
    // viven en path=/; logout.php las respeta por la misma razón. La sesión de
    // CV no se restaura desde una *L que ya no vale, así que dejarlas no
    // revive nada aquí.
    foreach (['id_usuario', 'nombredelusuario', 'noEmpleado', 'rol',
              'gps', 'SesionLogin', 'navSesion', 'antiguedad', 'diasD'] as $cookieName) {
        foreach (['/ControlVehicular', '/'] as $path) {
            setcookie($cookieName, '', time() - 3600, $path);
        }
    }
}

function cvCookieCVValida(string $noEmpleado): bool
{
    // Doble validación (Fase 1b): la cookie de CV también debe existir y ser
    // el mismo número que la sesión. Las escrituras leen esa cookie
    // (p. ej. acciones_gas.php) y no tiene respaldo: si venció, guardarían
    // sin identidad, como las recargas "S/R" de noviembre.
    // No se exige id_usuario: hay altas sin id en RRHH y su sesión sí vale;
    // su respaldo (id_usuarioL -> id_usuario) ya vive en sesion_cookies.php.
    $cv = trim((string)($_COOKIE['noEmpleado'] ?? ''));
    return $cv !== '' && ctype_digit($cv) && $cv === $noEmpleado;
}

function cvRefrescarCookiesCV(string $noEmpleado): void
{
    // 8 h de INACTIVIDAD, no desde el login: cada petición válida reemite
    // las cookies de identidad de CV con 8 h por delante. Sin esto, las 8 h
    // contarían desde el login y sacarían al usuario en mitad del trabajo.
    // Solo se reemiten las dos que usa la identidad para guardar; el resto
    // (nombre, rol, gps, ...) conserva el valor del login.
    if (headers_sent()) return;
    $expira = time() + CV_COOKIE_LIFETIME;
    setcookie('noEmpleado', $noEmpleado, ['expires' => $expira, 'path' => '/ControlVehicular', 'samesite' => 'Lax']);
    $_COOKIE['noEmpleado'] = $noEmpleado;
    $idL = trim((string)($_COOKIE['id_usuarioL'] ?? ''));
    if ($idL !== '' && ctype_digit($idL) && intval($idL) > 0) {
        // La *L manda, igual que en sesion_cookies.php.
        setcookie('id_usuario', $idL, ['expires' => $expira, 'path' => '/ControlVehicular', 'samesite' => 'Lax']);
        $_COOKIE['id_usuario'] = $idL;
    } elseif (isset($_COOKIE['id_usuario']) && trim((string)$_COOKIE['id_usuario']) !== '') {
        setcookie('id_usuario', (string)$_COOKIE['id_usuario'], ['expires' => $expira, 'path' => '/ControlVehicular', 'samesite' => 'Lax']);
    }
}

function cvNoEmpleado(): string
{
    $ahora = time();
    $noEmpleado = trim((string)($_SESSION['cv_noEmpleado'] ?? ''));
    if ($noEmpleado !== '' && ctype_digit($noEmpleado)) {
        $ultimo = (int)($_SESSION['cv_ultima_actividad'] ?? 0);
        if ($ultimo > 0 && ($ahora - $ultimo) > CV_SESSION_LIFETIME) {
            // Vencida por inactividad: el recolector de PHP no la borró,
            // así que se destruye aquí y se va al login con mensaje.
            cvCerrarSesion();
            return '';
        }
        // La sesión sola no basta (ver regla 3): sin la cookie
        // noEmpleadoL, o con otro número, el login ya terminó aunque
        // la sesión siga viva. Sin cookie, al login con mensaje.
        $cookie = trim((string)($_COOKIE['noEmpleadoL'] ?? ''));
        if ($cookie === '' || !ctype_digit($cookie) || $cookie !== $noEmpleado) {
            cvCerrarSesion();
            return '';
        }
        // Doble validación (ver regla 6): sin la cookie de CV, o con otro
        // número, la sesión ya no vale aunque el login siga vivo.
        if (!cvCookieCVValida($noEmpleado)) {
            cvCerrarSesion();
            return '';
        }
        $_SESSION['cv_ultima_actividad'] = $ahora;
        cvRefrescarCookiesCV($noEmpleado);
        return $noEmpleado;
    }

    // Fallback: la sesión PHP murió o nunca se sembró, pero el login
    // sigue vigente por su cookie persistente noEmpleadoL (Path /), que
    // sí tiene vencimiento. La cookie sin sufijo no se acepta (ver regla 4).
    $desdeCookie = trim((string)($_COOKIE['noEmpleadoL'] ?? ''));
    if ($desdeCookie !== '' && ctype_digit($desdeCookie)) {
        // La doble validación también aplica al respaldo: si las cookies
        // de CV ya vencieron, no se restaura la sesión aunque el login
        // siga vivo; se va al login con mensaje.
        if (!cvCookieCVValida($desdeCookie)) {
            cvCerrarSesion();
            return '';
        }
        $_SESSION['cv_noEmpleado'] = $desdeCookie;
        $_SESSION['cv_ultima_actividad'] = $ahora;
        cvRefrescarCookiesCV($desdeCookie);
        return $desdeCookie;
    }

    return '';
}

function cvRequireLogin(): void
{
    if (cvNoEmpleado() !== '') {
        return;
    }

    $mensaje = 'Tu sesión caducó. Vuelve a iniciar sesión.';
    $destino = 'index.php?sesion=caducada';

    $esAjax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_SERVER['HTTP_ACCEPT']) && strpos((string)$_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

    if ($esAjax) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'sesion' => 'caducada', 'message' => $mensaje, 'redirect' => $destino]);
        exit;
    }

    header('Location: ' . $destino);
    echo '<script>window.location.assign("' . $destino . '")</script>';
    exit;
}
