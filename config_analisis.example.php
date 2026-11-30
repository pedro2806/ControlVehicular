<?php
/**
 * Plantilla de config_analisis.php (ese archivo NO va en git: está en .gitignore).
 *
 * Tokens con los que los agentes usan api_analisis_mensual.php: uno por agente, cada uno
 * distinto. La clave es el nombre del agente (hasta 30 caracteres) y es lo que se guarda como
 * autor en lo que ese agente publica (analisis_mensual_vehiculo.autor). Para quitarle el acceso
 * a un agente basta con borrar su renglón; los demás siguen funcionando.
 *
 * Copiar este archivo como config_analisis.php en el servidor y poner tokens aleatorios de al
 * menos 32 caracteres (un token más corto se ignora). Para generar uno, en PowerShell:
 *     & "C:\wamp64\bin\php\php8.3.28\php.exe" -r "echo bin2hex(random_bytes(24)), PHP_EOL;"
 * Es .php y no .ini a propósito: si alguien lo pide por URL, Apache lo ejecuta y no
 * muestra nada (token.ini, en cambio, se descarga tal cual).
 *
 * El formato anterior, ['token' => '...', 'autor' => 'b4'], se sigue aceptando.
 */
return [
    'tokens' => [
        'b4' => '',   // obligatorio, mínimo 32 caracteres
        // 'otro_agente' => '',
    ],
];
