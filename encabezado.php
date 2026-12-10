<!-- Topbar (MESS Design System) -->
<nav class="topbar mb-2">
    <!-- Bootstrap 5.3 JS (necesario para modales/collapse; el CSS se carga en el <head> de cada vista) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- SweetAlert2 CDN -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- CSS personalizado (stickers QR / páginas específicas) -->
    <link href="css/app.css?v=04112026" rel="stylesheet">

    <!-- Izquierda: toggle sidebar + branding -->
    <div class="d-flex align-items-center gap-2">
        <button id="sidebarToggleTop" class="btn btn-link text-secondary p-0 me-2" type="button" aria-label="Mostrar/ocultar menú" title="Mostrar/ocultar menú">
            <i class="fas fa-bars fa-lg"></i>
        </button>
        <img src="img/QRide_grande.png" height="36" alt="QRide" style="max-width:160px;object-fit:contain;">
    </div>

    <!-- Derecha: usuario + tema + salir -->
    <div class="d-flex align-items-center">
        <div class="text-end me-2 d-none d-md-block">
            <div class="fw-600 fs-7">
                <?php echo htmlspecialchars($_COOKIE['nombredelusuarioL'] ?? $_COOKIE['nombredelusuario'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
            </div>
            <div class="text-muted fs-8"># <?php echo htmlspecialchars($_COOKIE['noEmpleado'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
        </div>
        <div class="topbar-divider d-none d-md-block"></div>
        <button id="themeToggle" type="button" class="theme-toggle-btn me-2" title="Cambiar tema">
            <i class="fas fa-moon"></i>
        </button>
        <div class="dropdown no-arrow">
            <a class="nav-link dropdown-toggle p-0" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                <img class="img-profile rounded-circle" src="img/undraw_profile.svg">
            </a>
            <input type="hidden" id="coordenadasCheck" name="coordenadasCheck">
            <input type="hidden" id="placaElegida" name="placaElegida">
            <input type="hidden" class="form-control" id="PidPrestamo" name="PidPrestamo">
            <!-- Dropdown - User Information -->
            <div class="dropdown-menu dropdown-menu-end shadow animated--grow-in" aria-labelledby="userDropdown">
                <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#logoutModalN">
                    <i class="fas fa-sign-out-alt fa-sm fa-fw me-2 text-gray-400"></i>
                    Salir
                </a>
            </div>
        </div>
    </div>
</nav>
<!-- End of Topbar -->

<!-- Modales globales: DEBEN vivir fuera del .topbar. El topbar es position:sticky
     + z-index, lo que crea un stacking context que atrapa el modal por debajo del
     backdrop (pantalla oscura y sin clicks). No mover estos modales dentro del <nav>. -->
    <!-- Logout Modal-->
    <div class="modal fade" id="logoutModalN" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content border-left-danger">
                <div class="modal-header">
                    <h4 class="modal-title" id="exampleModalLabel"> Cerrar sesión </h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <h5><b>¿Estas seguro?</b></h5>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-warning" type="button" data-bs-dismiss="modal">Cancelar</button>
                    <a class="btn btn-danger" href="logout">Salir</a>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL PARA CAPTURAR KM DE UN AUTO -->
    <div class="modal fade" id="capturaKmModal" tabindex="-1" aria-labelledby="capturaKmModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="capturaKmModalLabel">Check In Uso Vehiculo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <form id="formCapturaKm">
                        <div class="mb-2">
                            <label for="vehiculoAsignado" class="form-label">Vehículo Asignado</label>
                            <select class="form-select" id="vehiculoAsignado" name="vehiculoAsignado" onchange="verPlaca('vehiculoAsignado', 'kmActual')" required>
                                <option value="">Seleccione un vehículo</option>                                
                            </select>                            
                        </div>
                        <div class="mb-2 row g-2">
                            <div class="col-6 col-md-6">
                                <label>Tipo de uso:</label>
                                <select class="form-select" id="tipoServicio" name="tipoServicio" onchange="cambiaLabelTServicio()" required>
                                    <option value="" disabled selected>Seleccione una opción</option>
                                    <option value="Entrega">Entrega</option>
                                    <option value="Recoleccion">Recolección</option>
                                    <option value="Prospeccion">Prospección</option>
                                    <option value="Negociacion">Negociación</option>
                                    <option value="Proyecto">Proyecto</option>
                                    <option value="OV">OV</option>
                                    <option value="OT">OT</option>
                                </select>
                            </div>
                            <div class="col-6 col-md-6">
                                <label id="labelTServicio" name="labelTServicio" class="form-label">OT Relacionada</label>
                                <input type="text" class="form-control" id="otRelacionada" name="otRelacionada" required>
                            </div>                            
                        </div>
                        <div class="mb-2 row g-2">
                            <div class="col-4 col-md-4">
                                <label id="KmActual" for="kmActual" class="form-label">Km Actual</label>
                                <input type="number" class="form-control" id="kmActual" name="kmActual" min="0" required>
                            </div>
                            <div class="col-4 col-md-4">
                                <label id="GasActual" for="gasActual" class="form-label">Gas. Actual</label>                                
                                <select class = "form-select" id = "gasActual" name = "gasActual">
                                    <option value = "">Seleccione...</option>
                                    <option value = "SD">Sin Datos</option>
                                    <option value = "1/8">1/8</option>
                                    <option value = "2/8">2/8</option>
                                    <option value = "3/8">3/8</option>    
                                    <option value = "4/8">4/8</option>
                                    <option value = "5/8">5/8</option>
                                    <option value = "6/8">6/8</option>
                                    <option value = "7/8">7/8</option>
                                    <option value = "8/8">8/8</option>
                                </select> 
                            </div>
                            <div class="col-4 col-md-4">
                                <label class="form-label" id="labelpatronRelacionado" name="labelpatronRelacionado">Patron</label>
                                <input type="text" class="form-control" id="patronRelacionado" name="patronRelacionado" required>
                            </div>
                        </div>
                        <div class="mb-2 row g-2">
                            <div class="col-12 col-md-12">
                                <label id="Notas" for="notasCheckin" class="form-label">Notas</label>
                                <textarea name="notasCheckin" id="notasCheckin" class="form-control" rows="2" cols="5"></textarea>
                            </div>
                        </div>
                        <?php
                        $autorizados = ['42', '290', '492', '502', '183', '276'];
                        if (in_array($_COOKIE['noEmpleado'], $autorizados)):
                        ?>
                            <div class="mb-2 row g-2">
                                <div class="col-6 col-md-6">
                                    <label id="Ruta" for="ruta" class="form-label">Ruta</label>
                                    <select class="form-select" id="ruta" name="ruta" required>
                                        <option value="">Seleccione una ruta</option>
                                        <option value="Ruta 1">Ruta 1</option>
                                        <option value="Ruta 2">Ruta 2</option>
                                        <option value="Ruta 3">Ruta 3</option>
                                        <option value="Ruta 4">Ruta 4</option>
                                    </select>
                                </div>
                                <div class="col-6 col-md-6">
                                    <label id="CostoOvs" for="costoOv" class="form-label">Costo Ovs.</label>
                                    <input type="text" class="form-control" id="costoOv" name="costoOv">
                                </div>
                            </div>
                    <?php endif; ?>
                        <div class="mb-2 row g-2">
                            <div class="col-12 col-md-12">
                                <label id="Img" for="imgCheckin" class="form-label">Img.</label>
                                <input type="file" class="form-control" id="imgCheckin" name="imgCheckin[]" accept=".jpg,.jpeg,.png">
                                <div id="contenedorImgCheckin"></div>
                                <button type="button" class="btn btn-sm btn-outline-primary mt-1" onclick="agregarInputImagen()">Agregar otra imagen</button>
                            </div>    
                        </div>
                        <div id="msgKm" class="form-text text-danger"></div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" onclick="guardarCheckIn()">Guardar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL PARA VER ACTIVIDADES PENDIENTES -->
    <div class="modal fade" id="actividadesPendientesModal" tabindex="-1" aria-labelledby="actividadesPendientesModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="actividadesPendientesModalLabel">Actividades Pendientes</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div id="actividadesPendientesContent">
                        <div class="text-center">
                            <table class="table table-bordered table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>Título</th>
                                        <th>Descripción</th>
                                        <th>Vehículo</th>                                    
                                    </tr>
                                </thead>
                                <tbody id="tablaActividadesPendientes">                                    
                                </tbody>
                            </table>
                            <form id="formNuevaActividadPendiente" class="mb-3">                                
                                <div class="row g-2 mt-2">

                                    <div class="col-md-3">
                                        <label for="kmActualNuevo" class="form-label">Km Actual</label>
                                        <input type="number" class="form-control" id="kmActualNuevo" name="kmActualNuevo" min="0" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="gasActualNuevo" class="form-label">Gas. Actual</label>
                                        <select class = "form-select" id = "gasActualNuevo" name = "gasActualNuevo">
                                            <option value = "">Seleccione...</option>
                                            <option value = "SD">Sin Datos</option>
                                            <option value = "1/8">1/8</option>
                                            <option value = "2/8">2/8</option>
                                            <option value = "3/8">3/8</option>    
                                            <option value = "4/8">4/8</option>
                                            <option value = "5/8">5/8</option>
                                            <option value = "6/8">6/8</option>
                                            <option value = "7/8">7/8</option>
                                            <option value = "8/8">8/8</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="notasCheckinNuevo" class="form-label">Notas</label>
                                        <textarea name="notasCheckinNuevo" id="notasCheckinNuevo" class="form-control" rows="1"></textarea>
                                    </div>
                                </div>
                                <?php
                                    $autorizados = ['42', '290', '492', '502', '183', '276'];
                                    if (in_array($_COOKIE['noEmpleado'], $autorizados)):
                                    ?>
                                        <div class="mb-2 row g-2">
                                            <div class="col-6 col-md-6">
                                                <label id="ruta" for="ruta" class="form-label">Ruta</label>
                                                <select class="form-select" id="rutaNuevo" name="rutaNuevo" required>
                                                    <option value="">Seleccione una ruta</option>
                                                    <option value="Ruta 1">Ruta 1</option>
                                                    <option value="Ruta 2">Ruta 2</option>
                                                    <option value="Ruta 3">Ruta 3</option>
                                                    <option value="Ruta 4">Ruta 4</option>
                                                </select>
                                            </div>
                                            <div class="col-6 col-md-6">
                                                <label for="kmActual" class="form-label">Costo Ovs.</label>
                                                <input type="text" class="form-control" id="costoOvNuevo" name="costoOvNuevo">
                                            </div>
                                        </div>
                                <?php endif; ?>
                                <div class="row g-2 mt-2">
                                    <div class="col-12 col-md-12 alert alert-primary me-0" id="divFinalizarPrestamo" name="divFinalizarPrestamo">
                                        <div class="form-check form-switch d-flex align-items-center mb-2" style="font-size: 1.1em;">
                                            <input class="form-check-input me-4" type="checkbox" id="finalizarPrestamo" name="finalizarPrestamo" style="width:2.5em; height:1.5em;">
                                            <label class="form-check-label fw-bold text-primary" for="finalizarPrestamo" style="margin-left: 1.5em;">                                                
                                                Marca esta casilla si vas a <span class="text-success">finalizar tu préstamo</span>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-2 mt-2">
                                    <div class="col-12 col-md-12">                                        
                                        <input type="file" class="form-control" id="imgCheckinNuevo" name="imgCheckinNuevo[]" accept=".jpg,.jpeg,.png,.pdf">
                                        <div id="contenedorImgCheckout"></div>
                                        <button type="button" class="btn btn-sm btn-outline-primary mt-1" onclick="agregarInputImagenOut()">Agregar otra imagen</button>
                                    </div>                                      
                                    <input type="hidden" class="form-control" id="PidVehiculo" name="PidVehiculo">
                                    <input type="hidden" class="form-control" id="PtipoActividad" name="¨PtipoActividad">
                                    <input type="hidden" class="form-control" id="Ppatron" name="Ppatron">
                                    <input type="hidden" class="form-control" id="Pot" name="Pot">
                                </div>
                                <div class="mt-2" id ="cerrarActividadPendiente">                                    
                                </div>
                            </form>                            
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL PARA CAPTURAR GASOLINA -->
    <div class="modal fade" id="capturaGasModal" tabindex="-1" aria-labelledby="capturaGasModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="capturaGasModalLabel">Captura de Gasolina</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <form id="formCapturaGas">
                        <div class="mb-2">
                            <label for="vehiculoAsignadoGas" class="form-label">Vehículo Asignado</label>
                            <select class="form-select" id="vehiculoAsignadoGas" name="vehiculoAsignadoGas" onchange="verPlaca('vehiculoAsignadoGas', 'kmActualGas', 'saldo')" required>
                                <option value="">Seleccione un vehículo</option>                                
                            </select>                           
                        </div>
                        <div class="mb-2 row g-2">    
                            <div class="col-4 col-md-4">
                                <label for="monto" class="form-label">Monto <i class="fas fa-lock text-muted small" title="Se calcula solo"></i></label>
                                <!-- Sigue siendo readonly (no disabled) para que gas.js lo lea, pero se
                                     presenta como dato fijo: los usuarios reportaron que con apariencia
                                     de input creían que podían editarlo. tabindex=-1 lo saca del tab. -->
                                <input type="text" class="form-control-plaintext bg-body-secondary rounded px-2 fw-semibold"
                                       id="monto" name="monto" placeholder="$00.00" readonly required
                                       tabindex="-1" aria-readonly="true" style="cursor:not-allowed;">
                            </div>
                        
                            <div class="col-4 col-md-4">
                                <label for="pagos" class="form-label">Pagos</label>
                                <input type="text" class="form-control" id="pagos" name="pagos" placeholder="$00.00" oninput="calcularSaldo()" required>
                            </div>

                            <div class="col-4 col-md-4">
                                <label for="saldo" class="form-label">Saldo <i class="fas fa-lock text-muted small" title="Se calcula solo"></i></label>
                                <!-- Mismo tratamiento que Monto: readonly para que gas.js lo lea, pero
                                     presentado como dato fijo. Lo calcula calcularSaldo() (monto - pagos). -->
                                <input type="number" class="form-control-plaintext bg-body-secondary rounded px-2 fw-semibold"
                                       id="saldo" name="saldo" placeholder="$00.00" readonly required
                                       tabindex="-1" aria-readonly="true" style="cursor:not-allowed;">
                            </div>
                        </div>
                        <div class="mb-2 row g-2">
                            <div class="col-4 col-md-6">
                                <label for="fechaCarga" class="form-label">Fecha de Carga</label>
                                <input type="datetime-local" class="form-control" id="fechaCarga" name="fechaCarga" value= "" required>
                            </div>
                            <div class="col-4 col-md-6">
                                <label id="kmActual" for="kmActual" class="form-label">Km Actual</label>
                                <!-- step=1 + inputmode numeric: la columna km_actual es INT, los
                                     decimales solo se redondeaban en silencio. gas.js además impide
                                     teclear el separador (ver soloKmEntero). -->
                                <input type="number" class="form-control" id="kmActualGas" name="kmActualGas"
                                       min="0" step="1" inputmode="numeric" required>
                            </div>
                        </div>

                        <!-- DESTINO DEL VIAJE (Cliente y OT/OV): OCULTO, ya no se captura en
                             ninguna carga de gasolina. Se oculta el row completo, no cada campo
                             por separado, para que no quede una fila vacía ocupando espacio.

                             Este modal es el mismo que abren qr_vehiculo.php y el resto de las
                             pantallas (no hay una versión "QR" aparte), así que ocultarlo aquí lo
                             quita de todos los flujos a la vez.

                             Los inputs se dejan en el DOM A PROPÓSITO: gas.js sigue leyendo
                             #idClienteGas y #otGas para armar el POST. Al ir vacíos se manda
                             id_cliente='' y ot='', y acciones_gas.php los guarda como NULL (no
                             como 0 ni como cadena vacía), así que el LEFT JOIN a clientes no
                             intenta emparejar un id inexistente.

                             Las columnas carga_gasolina.id_cliente y .ot NO se tocan: conservan lo
                             capturado antes de ocultar los campos, y historial_gasolina.php,
                             historial_vehiculo.php y validar_recargas.php lo siguen mostrando para
                             esas cargas viejas (todos con guardas tipo `if (r.ot)`, así que el NULL
                             no los rompe). Las cargas NUEVAS quedan sin dato de destino: si algún
                             reporte lo necesita, esa columna saldrá vacía de aquí en adelante.

                             Queda inactivo, que no roto: el autocompletado de clientes de gas.js
                             (buscarClientesGas y sus listeners sobre #clienteGas) ya no se dispara
                             porque nadie puede teclear en un campo oculto; y la resolución
                             automática de cliente por OT/OV en acciones_gas.php (resolverCliente()
                             de calcular_ruta.php) tampoco, porque depende de que llegue una OT.

                             OJO: la OT del CHECK-IN es otra cosa (actividad_vehiculo.ot, campo
                             #Pot) y sigue capturándose. Esto solo aplica a la carga de gasolina.

                             Para volver a mostrarlos: quitar el d-none de este row. Si solo se
                             quiere el Cliente, dejarle col-md-8 y al OT/OV su col-md-4. -->
                        <div class="mb-2 row g-2 d-none">
                            <div class="col-12">
                                <label for="clienteGas" class="form-label">Cliente <span class="text-muted small fw-normal">(opcional)</span></label>
                                <!-- Autocompletado por AJAX: son 8,376 clientes, así que no caben
                                     ni en un <select> ni en un datalist estático. El id real viaja
                                     en el hidden; el texto visible es solo para buscar. -->
                                <input type="text" class="form-control" id="clienteGas" name="clienteGas"
                                       list="listaClientesGas" autocomplete="off"
                                       placeholder="Escribe 2 letras para buscar...">
                                <datalist id="listaClientesGas"></datalist>
                                <input type="hidden" id="idClienteGas" name="idClienteGas" value="">
                            </div>
                            <div class="col-12 col-md-4">
                                <label for="otGas" class="form-label">OT / OV <span class="text-muted small fw-normal">(opcional)</span></label>
                                <input type="text" class="form-control" id="otGas" name="otGas"
                                       maxlength="50" placeholder="Número de OT u OV">
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" onclick="registrarGas()">Guardar</button>
                </div>
            </div>
        </div>
    </div>
<!-- Fin de modales globales -->

<!-- Aviso global de permisos de ubicacion -->
<div id="avisoUbicacion" class="alert alert-warning alert-dismissible fade show mb-2 mx-3 d-none" role="alert" style="border-left: 4px solid #f6c23e;">
    <div class="d-flex align-items-start gap-2">
        <i class="fas fa-map-marker-alt mt-1"></i>
        <div class="flex-grow-1">
            <!-- Estos son los valores por defecto; verificarPermisoUbicacion() los ajusta
                 según el permiso real (js/global/modals.js). -->
            <div class="fw-semibold" id="avisoUbicacionTitulo">Se necesita la ubicación activada</div>
            <div class="small mb-1" id="avisoUbicacionMsg">
                Acepta el permiso de ubicación cuando el navegador te lo solicite.
            </div>
            <button type="button" class="btn btn-sm btn-warning fw-semibold mt-1" id="btnAceptarUbicacion">
                <i class="fas fa-check me-1"></i> Habilitar ubicación
            </button>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.7.1.js" integrity="sha256-eKhayi8LEQwp4NKxN+CfCh+3qOVUtJn3QNZ0TciWLP4=" crossorigin="anonymous"></script>
<script src="js/global/utils.js?v=10122026"></script>
<script src="js/global/modals.js?v=27112026"></script>
<script src="js/global/vehiculos.js?v=02122026"></script>
<script src="js/global/gas.js?v=10122026"></script>
<script src="js/mess-ds.js"></script>
<script src="js/global/filtro_equipo.js?v=01122026"></script>
<script type="text/javascript">
    // Sesión caducada: cualquier endpoint (includes/api_bootstrap.php) responde
    // sesion = 'caducada' y aquí se cierra la sesión, aunque la página llevara horas abierta.
    $(document).ajaxComplete(function (e, xhr) {
        var r = xhr && xhr.responseJSON;
        if (!r) { try { r = JSON.parse(xhr.responseText); } catch (err) { return; } }
        if (r && r.sesion === 'caducada') window.location.assign('logout');
    });

    $(document).ready(function () {
        obtenerCoordenadas();
        verificarPermisoUbicacion();
    });
    window.addEventListener('load', function () {
        // La fecha de carga ya no se pone aquí: la establece prepararModalGas() cada vez
        // que se abre el modal (js/global/gas.js). Además, aquí se usaba toISOString()
        // sin compensar la zona horaria, así que proponía la hora en UTC (6 h adelantada).
        var cookieValue = getCookie("noEmpleado");
        if (cookieValue) {
            var noEmpleadoInput = document.getElementById("noEmpleado");
            if (noEmpleadoInput) noEmpleadoInput.value = cookieValue;
        }
    });
</script>

