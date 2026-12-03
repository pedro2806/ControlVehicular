<?php
session_start();
include 'conn.php';
if ($_COOKIE['noEmpleado'] == '' || $_COOKIE['noEmpleado'] == null) {
    echo '<script>window.location.assign("index")</script>';
}
$noEmpleado = intval($_COOKIE['noEmpleado'] ?? 0);
$tieneAccesoTotal = false;
$stmtAcc = $conn->prepare("SELECT id FROM mess_rrhh.accesos_especiales WHERE noEmpleado = ? AND sistema = 'ctrlVehicular' AND opcion = 'verTodosVehiculo' AND estatus = 1 LIMIT 1");
if ($stmtAcc) {
    $stmtAcc->bind_param("i", $noEmpleado);
    $stmtAcc->execute();
    $tieneAccesoTotal = $stmtAcc->get_result()->num_rows > 0;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="description" content="">
    <meta name="author" content="">

    <title>Control Vehicular</title>

    <!-- Custom fonts for this template-->

    <!-- Custom styles for this template-->
    <!-- MESS Design System -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="css/mess-ds.css" rel="stylesheet">

    <script src="https://unpkg.com/sweetalert/dist/sweetalert.min.js"></script>
    <!-- Bootstrap CSS -->
    <!-- DataTables CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    
</head>

<body id="page-top">

    <!-- Page Wrapper -->
    <div id="wrapper">
        <?php
        include 'menu.php';
        ?>

        <!-- Content Wrapper -->
        <div id="content-wrapper" class="d-flex flex-column">

            <!-- Main Content -->
            <div id="content">

                <?php
                include 'encabezado.php';
                ?>

                <!-- Begin Page Content -->
                <div class="container-fluid">
                    <h1 class="h3 mb-3 text-black-800">Consulta de Check List</h1>
                    <!-- Filtro de equipo: solo se dibuja para quien tiene gente a cargo. -->
                    <div id="filtroEquipo" class="d-none mb-3"></div>
                    <div class="row" name="DivVehiculosAsignados" id="DivVehiculosAsignados">
                        <div class="col-12">
                            <div class="table-responsive">
                                <table id="TVehiculosAsignados" name="TVehiculosAsignados" class="table table-striped table-bordered w-100">
                                    <thead>
                                        <tr>
                                            <th class="text-center">Estado</th>
                                            <th class="text-center">Placa</th>
                                            <th class="text-center">Modelo</th>
                                            <th class="text-center">Color</th>
                                            <th class="text-center">Año</th>
                                            <th class="text-center">Asignado</th>
                                            <th class="text-center">Acciones</th>
                                            <th>Área</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>                    
                    
                    <div class="card shadow-sm mb-3" id="DivInfoVehiculo" style="display:none;">
                        <div class="card-body py-3 px-3">
                            <div class="d-flex align-items-center">
                                <div id="fotoVehiculo" class="foto-vehiculo-caja">
                                    <i class="fas fa-car fa-2x text-muted"></i>
                                </div>
                                <div class="ml-3">
                                    <h5 class="mb-0 font-weight-bold text-primary" id="placa"></h5>
                                    <span class="text-dark" id="modeloMarca"></span><br>
                                    <small class="text-muted" id="color"></small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row mb-2">
                        <div class="col-12 text-end">
                            <button id="btnSeleccionarOtro" type="button" class="btn btn-outline-primary btn-sm" style="display: none;" onclick="seleccionarOtroVehiculo()">
                                Seleccionar otro vehiculo
                            </button>
                        </div>
                    </div>

                    <div class="row" name="DivChecksVehiculo" id="DivChecksVehiculo" style="display:none;">
                        <div class="col-12">
                            <div class="table-responsive">
                                <table id="TChecksVehiculo" name="TChecksVehiculo" class="table table-striped table-bordered w-100">
                                    <thead>
                                        <tr>
                                            <th class="text-center">Estatus</th>
                                            <th class="text-center">Fecha</th>
                                            <th class="text-center">Motivo</th>
                                            <th class="text-center">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    
                        <div class="row" id="contenedorTarjetas">
                            </div>
                    
                <!-- /.container-fluid -->

            </div>
            <!-- End of Main Content -->

            <!-- Footer -->
            <footer class="sticky-footer bg-white">
                <div class="container my-auto">
                    <div class="copyright text-center my-auto">
                        <span>Copyright &copy; MESS <?php echo date("Y"); ?></span>
                    </div>
                </div>
            </footer>
            <!-- End of Footer -->

        </div>
        <!-- End of Content Wrapper -->

    </div>
    <!-- End of Page Wrapper -->

    <!-- Scroll to Top Button-->
    <a class="scroll-to-top rounded" href="#page-top">
        <i class="fas fa-angle-up"></i>
    </a>
</body>
<!-- Bootstrap core JavaScript-->
    <!-- Core plugin JavaScript-->
    <!-- Bootstrap JS -->
    <!-- Custom scripts for all pages-->
    <!-- DataTables JavaScript -->
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    
<script type="text/javascript">
    var tieneAccesoTotal = <?php echo $tieneAccesoTotal ? 'true' : 'false'; ?>;
                        

                        
    $(document).ready(function () {
        llenaTVehiculosAsignados(); //LLENAR TABLA DE VEHICULOS ASIGNADOS

        // Filtro "Ver" de un jefe: al cambiarlo se vuelve a la lista con los vehículos de
        // esa persona o rama (includes/alcance_equipo.php).
        montarFiltroEquipo('#filtroEquipo', function () {
            seleccionarOtroVehiculo();
            llenaTVehiculosAsignados();
        });

        $('#TVehiculosAsignados').DataTable({
            destroy: true,
            paging: true,
            ordering: true,
            searching: true,
            info: true,
            autoWidth: false,
            columnDefs: [{ visible: false, targets: 7 }],
            language: {
                decimal: ",",
                thousands: ".",
                processing: "Procesando...",
                loadingRecords: "Cargando...",
                zeroRecords: "No se encontraron resultados",
                emptyTable: "No hay datos disponibles en la tabla",
                lengthMenu: "Mostrar _MENU_ registros",
                search: "Buscar:",
                info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
                infoEmpty: "Mostrando 0 a 0 de 0 registros",
                infoFiltered: "(filtrado de _MAX_ registros totales)",
                paginate: {
                    first: "Primero",
                    last: "Último",
                    next: "Siguiente",
                    previous: "Anterior"
                }
            },
            initComplete: function() {
                if (!tieneAccesoTotal) return;
                var selectArea = $('<select id="filtroArea" class="form-select form-select-sm me-2" style="width:auto;display:inline-block;"><option value="">Todas las áreas</option></select>');
                selectArea.on('change', function() {
                    $('#TVehiculosAsignados').DataTable().column(7).search($(this).val()).draw();
                });
                $('#TVehiculosAsignados_filter').prepend(selectArea);
            },
            createdRow: function(row, data, dataIndex) {
                $(row).css('font-size', '12px');
            }
        });

        $('#TChecksVehiculo').DataTable({
            destroy: true,
            paging: true,
            pageLength: 5,
            autoWidth: false,
            order: [[1, 'desc']],
            language: {
                decimal: ",",
                thousands: ".",
                processing: "Procesando...",
                loadingRecords: "Cargando...",
                zeroRecords: "No se encontraron resultados",
                emptyTable: "No hay datos disponibles en la tabla",
                lengthMenu: "Mostrar _MENU_ registros",
                search: "Buscar:",
                info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
                infoEmpty: "Mostrando 0 a 0 de 0 registros",
                infoFiltered: "(filtrado de _MAX_ registros totales)",
                paginate: {
                    first: "Primero",
                    last: "Último",
                    next: "Siguiente",
                    previous: "Anterior"
                }
            },
            createdRow: function(row, data, dataIndex) {
                $(row).css('font-size', '12px');
            }
        });
        
    });

    function llenaTVehiculosAsignados() {
            // modo=ver: es pantalla de consulta, así que la lista incluye los vehículos del
            // equipo de un jefe. El noEmpleado ya no viaja en el POST: el servidor usa la cookie.
            $.ajax({
                url: 'AccionesCheckVehiculo.php',
                method: 'POST',
                dataType: 'json', //TIPO DE DATO JSON
                data: { opcion: 'llenaTVehiculosAsignados', modo: 'ver', equipo: filtroEquipo() },
                success: function(registros) {                    
                    var table = $('#TVehiculosAsignados').DataTable();
                    
                    table.clear().draw();                            
                    Array.isArray(registros) && registros.forEach(function(Registro) {
                        var badgeEstado;
                        if (Registro.estatusChecklist === 'completo') {
                            badgeEstado = '<span style="background-color:#198754;color:#fff;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:bold;">Completo</span>';
                        } else if (Registro.estatusChecklist === 'borrador') {
                            badgeEstado = '<span style="background-color:#FFC107;color:#000;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:bold;">Incompleto</span>';
                        } else {
                            badgeEstado = '<span style="background-color:#6c757d;color:#fff;padding:2px 8px;border-radius:4px;font-size:11px;font-weight:bold;">S/R</span>';
                        }

                        table.row.add([
                            '<div class="text-center">' + badgeEstado + '</div>',
                            '<i class="fas fa-car fa-1x"></i><b> ' + Registro.placa + ' </b>',
                            '<b> ' + Registro.modelo + ' </b>',
                            '<b> ' + Registro.color + ' </b>',
                            '<b> ' + Registro.anio + ' </b>',
                            '<b> ' + Registro.asignado + ' </b>',
                            '<div class="text-center"><button type="button" class="btn btn-sm btn-outline-success" onclick=\'SeleccionaVehiculo(' + JSON.stringify(Registro) + ')\'><i class="fas fa-check fa-1x"></i></button></div>',
                            Registro.area || ''
                        ]).draw(false);
                    });

                    // Poblar el select de área (solo visible para usuarios con acceso total)
                    if (tieneAccesoTotal && Array.isArray(registros)) {
                        var areas = [...new Set(registros.map(function(r){ return r.area; }).filter(Boolean))].sort();
                        // El select de área vuelve a "Todas": también hay que quitar su
                        // búsqueda de la columna, o la tabla recargada seguiría filtrada.
                        table.column(7).search('').draw();
                        var sel = $('#filtroArea').val('');
                        sel.find('option:not(:first)').remove();
                        areas.forEach(function(area) {
                            sel.append('<option value="' + area + '">' + area + '</option>');
                        });
                    }
                },
                error: function(jqXHR, textStatus, errorThrown) {
                    
                }
            });
    }

    function SeleccionaVehiculo(Registro) {
        $('#placa').text(Registro.placa);
        $('#modeloMarca').text(Registro.modelo + ' ' + Registro.marca);
        $('#color').text(Registro.color);
        // Ilustración del vehículo; si no hay, su foto_general o el ícono (js/global/vehiculos.js).
        $('#fotoVehiculo').html(htmlFotoVehiculo(Registro.idCoche, Registro.fotoGeneral));
        verChecks(Registro.idCoche);
        $('#DivVehiculosAsignados').hide();
        $('#DivInfoVehiculo').show();
        $('#btnSeleccionarOtro').show();
        $('#DivChecksVehiculo').show();
    }

    function seleccionarOtroVehiculo() {
        $('#DivVehiculosAsignados').show();
        $('#DivInfoVehiculo').hide();
        $('#btnSeleccionarOtro').hide();
        $('#DivChecksVehiculo').hide();
        $('#placa').text('');
        $('#modeloMarca').text('');
        $('#color').text('');

        var checksTable = $('#TChecksVehiculo').DataTable();
        checksTable.clear().draw();
        $('#contenedorTarjetas').html('');
    }

    function verChecks(idCoche) { // Función para mostrar los checks del vehículo seleccionado
        var opcion = "verChecks";                                                
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCoche}, 
            success: function(registros) {                
                var table = $('#TChecksVehiculo').DataTable();
                table.clear().draw();
                Array.isArray(registros) && registros.forEach(function(Registro) { 
                    table.row.add([                           
                        '<b> ' + Registro.estatus + ' </b>',
                        '<b> ' + Registro.fecha + ' </b>',
                        '<b> ' + Registro.motivo + ' </b>',
                        '<div class="text-center"><button type="button" class="btn btn-sm btn-outline-primary" onclick=\'VerCheck(' + JSON.stringify(Registro.id) + ')\'><i class="fas fa-eye fa-1x"></i></button></div>'
                    ]).draw(false);
                });
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }
    
    function VerCheck(Registro) { // Función para ver el check seleccionado

        const contenedorTarjetas = document.getElementById('contenedorTarjetas');
        contenedorTarjetas.innerHTML = ''; // Limpiar el contenedor antes de agregar nuevas tarjetas
        var idCheck = Registro; // Obtener el id del check        
        checklist_asientos(idCheck);
        checklist_espejos_ventanas(idCheck);
        checklist_estereos_aire(idCheck);
        checklist_faros(idCheck);
        checklist_golpes_exterior(idCheck);
        checklist_graficas(idCheck);
        checklist_limpiaparabrisas(idCheck);
        checklist_limpieza(idCheck);
        checklist_llantas(idCheck);
        checklist_placas(idCheck);
        checklist_puertas_llaves(idCheck);
        checklist_documentacion(idCheck);
    }

    function checklist_limpiaparabrisas(idCheck) {
        // Implementación de la función para checklist_limpiaparabrisas        
        opcion = "checklist_limpiaparabrisas";
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCheck}, 
            success: function(registros) {
                generarTarjetas(registros); // Llamar a la función para generar tarjetas con los registros
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }

    function checklist_documentacion(idCheck) {
        // Implementación de la función para checklist_documentacion        
        opcion = "checklist_documentacion";
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCheck}, 
            success: function(registros) {
                generarTarjetas(registros); // Llamar a la función para generar tarjetas con los registros
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }

    function checklist_asientos(idCheck) {
        // Implementación de la función para checklist_asientos        
        opcion = "checklist_asientos";
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCheck}, 
            success: function(registros) {
                generarTarjetas(registros); // Llamar a la función para generar tarjetas con los registros
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }

    function checklist_espejos_ventanas(idCheck) {
        // Implementación de la función para checklist_espejos_ventanas        
        opcion = "checklist_espejos_ventanas";
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCheck}, 
            success: function(registros) {
                generarTarjetas(registros); // Llamar a la función para generar tarjetas con los registros
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }

    function checklist_estereos_aire(idCheck) {
        // Implementación de la función para checklist_estereos_aire        
        opcion = "checklist_estereos_aire";
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCheck}, 
            success: function(registros) {
                generarTarjetas(registros); // Llamar a la función para generar tarjetas con los registros
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }

    function checklist_faros(idCheck) {
        // Implementación de la función para checklist_faros        
        opcion = "checklist_faros";
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCheck}, 
            success: function(registros) {
                generarTarjetas(registros); // Llamar a la función para generar tarjetas con los registros
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }

    function checklist_golpes_exterior(idCheck) {
        // Implementación de la función para checklist_golpes_exterior        
        opcion = "checklist_golpes_exterior";
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCheck}, 
            success: function(registros) {
                generarTarjetas(registros); // Llamar a la función para generar tarjetas con los registros
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }

    function checklist_graficas(idCheck) {
        // Implementación de la función para checklist_graficas        
        opcion = "checklist_graficas";
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCheck}, 
            success: function(registros) {
                generarTarjetas(registros); // Llamar a la función para generar tarjetas con los registros
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }

    function checklist_limpiaparabrisas(idCheck) {
        // Implementación de la función para checklist_limpiaparabrisas        
        opcion = "checklist_limpiaparabrisas";
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCheck}, 
            success: function(registros) {
                generarTarjetas(registros); // Llamar a la función para generar tarjetas con los registros
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }

    function checklist_limpieza(idCheck) {
        // Implementación de la función para checklist_limpieza        
        opcion = "checklist_limpieza";
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCheck}, 
            success: function(registros) {
                generarTarjetas(registros); // Llamar a la función para generar tarjetas con los registros
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }

    function checklist_llantas(idCheck) {
        // Implementación de la función para checklist_llantas        
        opcion = "checklist_llantas";
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCheck}, 
            success: function(registros) {
                generarTarjetas(registros); // Llamar a la función para generar tarjetas con los registros
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }

    function checklist_placas(idCheck) {
        // Implementación de la función para checklist_placas        
        opcion = "checklist_placas";
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCheck}, 
            success: function(registros) {
                generarTarjetas(registros); // Llamar a la función para generar tarjetas con los registros
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }

    function checklist_puertas_llaves(idCheck) {
        // Implementación de la función para checklist_puertas_llaves        
        opcion = "checklist_puertas_llaves";
        $.ajax({
            url: 'AccionesCheckVehiculo.php', 
            method: 'POST',
            dataType: 'json', //TIPO DE DATO JSON
            data:{opcion, idCheck}, 
            success: function(registros) {
                generarTarjetas(registros); // Llamar a la función para generar tarjetas con los registros
            },
            error: function(jqXHR, textStatus, errorThrown) {
                
            }
        });
    }


/// FUNCION PARA GENERAR TARJETAS DINAMICAMENTE    

    function generarTarjetas(registros) {
        const contenedorTarjetas = document.getElementById('contenedorTarjetas');
        //contenedorTarjetas.innerHTML = ''; // Limpiar el contenedor antes de agregar nuevas tarjetas

        Array.isArray(registros) && registros.forEach(function(registro) {
            // Mismo criterio que el semáforo (obtenerValidacionesVehiculo en acciones_qr.php).
            // Antes el chip de presencia leía solo si_no, y el formulario ya no captura si_no
            // en ninguna sección: todas las tarjetas salían "Ausente", aun con foto. Y el
            // de estado pintaba "Mal estado" también cuando buen_estado venía vacío (sin
            // responder), mientras el semáforo daba esa misma sección por buena.
            const foto = (registro.imagen || '').trim();
            const tieneFoto = foto !== '' && foto !== 'S-R.jpg' && foto.slice(-3) !== 'S/R';
            const presente = registro.Si_No == 1 || tieneFoto;

            // 'ok' | 'mal' | 'sin_revisar' | null (la sección no lleva estado)
            let estado = null;
            if (registro.Buen_estado !== undefined) {
                const be = String(registro.Buen_estado ?? '').trim().toUpperCase();
                if (be === '1' || be === 'SI')   estado = 'ok';
                else if (be === '0')             estado = 'mal';
                else                             estado = tieneFoto ? 'ok' : 'sin_revisar';
            }

            let colorBorde = presente ? 'var(--success)' : 'var(--text-muted)';
            if (estado === 'mal') colorBorde = 'var(--danger)';

            // Crear el div principal de la tarjeta
            const tarjetaDiv = document.createElement('div');
            tarjetaDiv.classList.add('col-lg-3', 'col-md-3', 'col-sm-6', 'col-6');

            // Crear el div de la card
            const cardDiv = document.createElement('div');
            cardDiv.classList.add('card', 'shadow', 'h-60', 'py-0');
            cardDiv.style.borderLeft = '4px solid ' + colorBorde;

            // Crear el header de la card
            const cardHeaderDiv = document.createElement('div');
            cardHeaderDiv.classList.add('card-header');
            const tituloH6 = document.createElement('h6');
            tituloH6.classList.add('m-0', 'font-weight-bold', 'text-info');

            // Determinar el título de la tarjeta (puedes ajustarlo según la estructura de tu JSON)
            tituloH6.textContent = registro.nombre_seccion || 'Elemento'; // Ejemplo: si tu JSON tiene un campo 'nombre_seccion'
            cardHeaderDiv.appendChild(tituloH6);
            cardDiv.appendChild(cardHeaderDiv);

            // Crear el body de la card
            const cardBodyDiv = document.createElement('div');
            cardBodyDiv.classList.add('card-body');

            // Chip row para Si_No y Buen_estado
            const chipRow = document.createElement('div');
            chipRow.classList.add('d-flex', 'gap-2', 'mb-2', 'flex-wrap');

            // Los íconos eran de Bootstrap Icons (bi-*), que esta vista no carga: no se veían.
            const crearChip = function (color, icono, texto) {
                const chip = document.createElement('span');
                chip.style.cssText = 'display:inline-block;padding:2px 10px;border-radius:50rem;font-size:0.85rem;color:#fff;background-color:' + color;
                chip.innerHTML = '<i class="fas ' + icono + ' me-1"></i>' + texto;
                return chip;
            };

            if (registro.Si_No !== undefined) {
                chipRow.appendChild(presente
                    ? crearChip('var(--success)', 'fa-check-circle', 'Presente')
                    : crearChip('var(--text-muted)', 'fa-minus-circle', 'Sin evidencia'));
            }

            if (estado === 'ok') {
                chipRow.appendChild(crearChip('var(--success)', 'fa-check-circle', 'Buen estado'));
            } else if (estado === 'mal') {
                chipRow.appendChild(crearChip('var(--danger)', 'fa-exclamation-triangle', 'Mal estado'));
            } else if (estado === 'sin_revisar') {
                chipRow.appendChild(crearChip('var(--text-muted)', 'fa-minus-circle', 'Sin revisar'));
            }

            if (chipRow.children.length > 0) cardBodyDiv.appendChild(chipRow);

            // Iterar sobre las propiedades del registro para crear las labels dinámicamente
            for (const key in registro) {
                // Excluir el ID o cualquier otra propiedad que no quieras mostrar como label
                if (key !== 'idCheck' && key !== 'nombre_seccion' && !key.includes('imagen') && key !== 'Si_No' && key !== 'Buen_estado') {
                    const labelTitulo = document.createElement('label');
                    labelTitulo.classList.add('font-weight-bold');
                    labelTitulo.textContent = `${formatearNombreLabel(key)}:`;

                    const labelInfo = document.createElement('label');
                    labelInfo.id = formatearIdNombre(key);
                    labelInfo.name = formatearIdNombre(key);
                    labelInfo.textContent = registro[key] || 'N/A'; // Mostrar 'N/A' si el valor es null o undefined

                    cardBodyDiv.appendChild(labelTitulo);
                    cardBodyDiv.appendChild(document.createTextNode(' '));
                    cardBodyDiv.appendChild(labelInfo);
                    cardBodyDiv.appendChild(document.createElement('br'));
                }
            }

            // Antes solo reconocía 'S/R' como "sin foto": con la columna vacía armaba un
            // <img src=""> invisible, y con NULL (checklist_limpieza lo admite)
            // registro.imagen.slice() tronaba y la tarjeta no se dibujaba.
            if (tieneFoto) {
                const imagen = document.createElement('img');
                imagen.src = foto;
                imagen.alt = registro.nombre_seccion || 'Imagen';
                imagen.classList.add('img-fluid', 'mt-1');
                imagen.style.maxHeight = '120px';
                imagen.onerror = function() { this.style.display = 'none'; };
                cardBodyDiv.appendChild(imagen);
            } else {
                const sinImagenLabel = document.createElement('label');
                sinImagenLabel.textContent = 'Sin imagen';
                sinImagenLabel.classList.add('text-muted', 'd-block', 'mt-1');
                cardBodyDiv.appendChild(sinImagenLabel);
            }

            cardDiv.appendChild(cardBodyDiv);
            tarjetaDiv.appendChild(cardDiv);
            contenedorTarjetas.appendChild(tarjetaDiv);
        });
    }

    function formatearNombreLabel(nombrePropiedad) {
        const palabras = nombrePropiedad.replace(/_/g, ' ').replace(/([A-Z])/g, ' $1').trim().split(' ');
        return palabras.map(palabra => palabra.charAt(0).toUpperCase() + palabra.slice(1)).join(' ');
    }

    function formatearIdNombre(nombrePropiedad) {
        const palabras = nombrePropiedad.split('_');
        return palabras.map(palabra => palabra.charAt(0).toUpperCase() + palabra.slice(1)).join('');
    }

    $(document).on('mouseenter', 'img.img-fluid', function () {
        // Crear un clon de la imagen para el zoom
        var $img = $(this);
        var offset = $img.offset();
        var $zoomImg = $img.clone()
            .addClass('zoom-img-fixed')
            .css({
                'position': 'fixed',
                'top': '50%',
                'left': '50%',
                'transform': 'translate(-50%, -50%) scale(2.5)',
                'z-index': 99999,
                'transition': 'transform 0.2s',
                'box-shadow': '0 0 20px rgba(0,0,0,0.5)',
                'background': '#fff',
                'border-radius': '8px',
                'max-width': '20vw',
                'max-height': '20vh',
                'width': 'auto',
                'height': 'auto',
                'pointer-events': 'none'
            });
        $('body').append($zoomImg);
    }).on('mouseleave', 'img.img-fluid', function () {
        // Eliminar la imagen de zoom
        $('.zoom-img-fixed').remove();
    });
</script>
</html>
