/**
 * Filtro "Ver" de las pantallas de consulta: Todo / Solo lo mío / una persona del equipo.
 *
 * Solo aparece a quien tiene gente a cargo con vehículo en el organigrama
 * (acciones_equipo.php → miEquipo). La lista trae solo a quien tiene vehículo y a los
 * jefes que llevan a esa gente. A los demás no se les dibuja nada y su pantalla queda
 * como siempre.
 *
 * Es un dropdown de Bootstrap y no un <select>: un <option> no admite bordes ni colores
 * de forma confiable, y cada jefe con su equipo va separado por una línea. Elegir a un
 * jefe muestra a esa persona y a toda su gente de una vez (no es un menú que se despliega).
 *
 * Uso en una pantalla:
 *   <div id="filtroEquipo"></div>
 *   montarFiltroEquipo('#filtroEquipo', function () { recargarDatos(); });
 *   ... data: { accion: '...', equipo: filtroEquipo() }
 *
 * Valores que viajan en POST `equipo` (los interpreta includes/alcance_equipo.php):
 *   ''   → todo: lo mío y mi equipo (por defecto)
 *   'mio' → solo lo mío
 *   '<noEmpleado>' → esa persona y toda su gente
 * El servidor valida que la persona sea del equipo: este valor no da permisos por sí solo.
 */
(function () {
    var valor = '';

    window.filtroEquipo = function () { return valor; };

    // Estilos del menú. Van aquí y no en css/mess-ds.css porque ese archivo se carga sin ?v=
    // y los navegadores seguirían con la copia vieja; este JS sí lleva versión.
    function ponerEstilos() {
        if (document.getElementById('estilosFiltroEquipo')) return;
        $('<style id="estilosFiltroEquipo"></style>').text(
            // Más ancho que el botón para que nombre y conteo quepan en un renglón, sin
            // salirse de la pantalla en celular.
            '.filtro-equipo__menu { max-height: 60vh; overflow-y: auto; min-width: max(100%, min(28rem, 92vw)); }' +
            '.filtro-equipo__menu .dropdown-item { white-space: normal; line-height: 1.25; }' +
            // La línea entre equipos: color de acento, tenue.
            '.filtro-equipo__corte { margin: .35rem .75rem; border: 0; opacity: 1;' +
            '  border-top: 2px solid color-mix(in srgb, var(--accent) 30%, transparent); }' +
            '.filtro-equipo__dato { color: var(--text-muted); font-size: .8em; }' +
            '.filtro-equipo__menu .dropdown-item.active .filtro-equipo__dato { color: inherit; opacity: .85; }'
        ).appendTo('head');
    }

    function textoVehiculos(n) {
        n = parseInt(n, 10) || 0;
        return n + (n === 1 ? ' vehículo' : ' vehículos');
    }

    function item(valorItem, $contenido, sangriaRem) {
        var $b = $('<button type="button" class="dropdown-item"></button>')
            .attr('data-valor', valorItem).append($contenido);
        if (sangriaRem) $b.css('padding-left', sangriaRem + 'rem');
        return $('<li></li>').append($b);
    }

    function corte() {
        return $('<li aria-hidden="true"><hr class="filtro-equipo__corte"></li>');
    }

    window.montarFiltroEquipo = function (contenedor, onCambio) {
        var $cont = $(contenedor);
        if (!$cont.length) return;

        $.ajax({
            url: 'acciones_equipo.php',
            method: 'POST',
            dataType: 'json',
            data: { accion: 'miEquipo' }
        }).done(function (resp) {
            var personas = (resp && Array.isArray(resp.personas)) ? resp.personas : [];
            if (!personas.length) return;
            ponerEstilos();

            var TEXTO_TODO = 'Todo (lo mío y mi equipo)';
            var $menu = $('<ul class="dropdown-menu filtro-equipo__menu" aria-labelledby="btnFiltroEquipo"></ul>');
            $menu.append(item('', $('<span></span>').text(TEXTO_TODO)));
            $menu.append(item('mio', $('<span></span>').text('Solo lo mío')));
            $menu.append('<li><h6 class="dropdown-header">Mi equipo</h6></li>');

            // Una línea antes de cada jefe directo con su equipo; los que no tienen gente
            // van juntos al final (el servidor los ordena así), con una sola línea antes.
            // El primer grupo no lleva línea: ya lo separa el encabezado "Mi equipo".
            var primero = true, previoEraEquipo = false;
            personas.forEach(function (p) {
                var nivel = parseInt(p.nivel, 10) || 1;
                if (nivel === 1) {
                    if (!primero && (p.tieneGente || previoEraEquipo)) $menu.append(corte());
                    primero = false;
                    previoEraEquipo = !!p.tieneGente;
                }

                var $contenido = $('<span></span>');
                $('<span></span>').toggleClass('fw-semibold', !!p.tieneGente).text(p.nombre).appendTo($contenido);
                $('<span class="filtro-equipo__dato"></span>')
                    .text(' · ' + (p.tieneGente ? 'y su equipo · ' : '') + textoVehiculos(p.vehiculosRama))
                    .appendTo($contenido);
                $menu.append(item(p.noEmpleado, $contenido, 1 + (nivel - 1) * 1.1)
                    .find('button').attr('data-titulo', p.nombre + (p.tieneGente ? ' y su equipo' : '')).end());
            });

            var $boton = $('<button type="button" class="form-select form-select-sm text-start text-truncate"' +
                           ' id="btnFiltroEquipo" data-bs-toggle="dropdown" aria-expanded="false"></button>')
                .text(TEXTO_TODO);

            $cont.empty().append(
                $('<div class="d-flex align-items-center gap-2"></div>').append(
                    $('<span class="small text-muted text-nowrap"></span>').html('<i class="fas fa-sitemap me-1"></i>Ver'),
                    $('<div class="dropdown flex-grow-1" style="max-width:26rem; min-width:0;"></div>').append($boton, $menu)
                )
            ).removeClass('d-none');
            $menu.find('[data-valor=""]').addClass('active');

            $menu.on('click', '.dropdown-item', function () {
                var $b = $(this);
                valor = String($b.attr('data-valor'));
                $menu.find('.dropdown-item').removeClass('active');
                $b.addClass('active');
                $boton.text($b.attr('data-titulo') || $b.text());
                if (typeof onCambio === 'function') onCambio(valor);
            });
        });
        // Si falla, la pantalla sigue funcionando sin el filtro (con lo de siempre + equipo).
    };
})();

/**
 * Deshace hacerSelectBuscable (js/global/vehiculos.js) para volver a llenar el select:
 * quita la caja de búsqueda y olvida la lista guardada. Sin esto, al recargar las opciones
 * por un cambio del filtro de equipo, el buscador seguiría filtrando sobre la lista vieja.
 * Vive aquí y no junto a hacerSelectBuscable porque solo la usan las pantallas con este filtro.
 */
function reiniciarSelectBuscable(idSelect) {
    $('#' + idSelect + 'Buscador').remove();
    $('#' + idSelect).removeData('buscable').removeData('opcionesOriginales');
}
