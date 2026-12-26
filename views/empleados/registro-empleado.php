<?php
require_once __DIR__ . '/../../global/managed-catalogs.php';
$employeeCatalogs = app_catalog_labels($pdo, array_keys(APP_EMPLOYEE_CATALOGS));
?>
<!-- Content Wrapper. Contains page content -->
<div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-0">
                <div class="col-md-12">
                    <div class="m-0 text-dark text-center text-lg">
                        <i class="fas fa-user-tie"></i>&nbsp;&nbsp;Registro de Empleado
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="appu-document-toolbar appu-master-toolbar" data-table="#table-empleados" data-save="#btn-save-employee" role="toolbar" aria-label="Herramientas de empleados">
        <div class="appu-document-toolbar__context"><span class="appu-document-toolbar__eyebrow">MAESTRO</span><span class="appu-document-toolbar__title">Empleados</span><span class="appu-document-toolbar__hint">Crea, busca y navega entre empleados registrados.</span></div>
        <div class="appu-document-toolbar__actions"><button type="button" class="btn btn-sm btn-light appu-master-new"><i class="fas fa-file"></i><span>Nuevo</span></button><button type="button" class="btn btn-sm btn-light appu-master-find"><i class="fas fa-search"></i><span>Buscar</span></button><span class="appu-document-toolbar__separator"></span><button type="button" class="btn btn-sm btn-light appu-master-first" title="Primero"><i class="fas fa-angle-double-left"></i></button><button type="button" class="btn btn-sm btn-light appu-master-prev" title="Anterior"><i class="fas fa-angle-left"></i></button><span class="appu-master-position text-muted" aria-live="polite">0 de 0</span><button type="button" class="btn btn-sm btn-light appu-master-next" title="Siguiente"><i class="fas fa-angle-right"></i></button><button type="button" class="btn btn-sm btn-light appu-master-last" title="Último"><i class="fas fa-angle-double-right"></i></button><span class="appu-document-toolbar__separator"></span><button type="button" class="btn btn-sm btn-primary appu-master-save"><i class="fas fa-save"></i><span>Guardar</span></button></div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="appu-workspace-page">
                <form id="FRM_INSERT_EMPLEADO" method="post" action="<?php echo $functions->direct_sistema(); ?>/modules/empleados/insert-update-empleado.php" enctype="multipart/form-data">
                    <input type="hidden" name="empleado_id">
                    <div class="card card-primary">
                        <div class="card-header">
                            <div class="card-title">Datos de Empleado</div>
                            <div class="float-right" style="height: 2rem; width: 170px">
                                <input type="text" placeholder="Código de empleado" class="form-control" name="empleado_codigo" readonly>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Nombres</label>
                                        <input type="text" class="form-control" placeholder="Ingrese nombres" name="empleado_nombres" required>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Apellido Paterno</label>
                                        <input type="text" class="form-control" placeholder="Ingrese apellido paterno (opcional)" name="empleado_apepat">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Apellido Materno</label>
                                        <input type="text" class="form-control" placeholder="Ingrese apellido materno" name="empleado_apemat">
                                    </div>
                                </div>
                            </div>
                            <?php $employeeCustomFields = $pdo->query("SELECT id,label,field_type,value_list_code,required_status FROM tbl_custom_field_definition WHERE entity='employee' AND active_status=1 ORDER BY id")->fetchAll(); if ($employeeCustomFields): ?>
                            <div class="card card-outline card-secondary mb-3"><div class="card-header"><h3 class="card-title"><i class="fas fa-tags mr-1"></i>Campos adicionales</h3></div><div class="card-body"><div class="row"><?php foreach ($employeeCustomFields as $customField): ?><div class="col-md-4 form-group"><label><?php echo e($customField['label']); ?></label><?php if ($customField['field_type'] === 'select'): ?><select class="form-control" name="custom_field[<?php echo (int) $customField['id']; ?>]" <?php echo $customField['required_status'] ? 'required' : ''; ?>><option value="">Seleccione</option><?php $options = $pdo->prepare('SELECT label,value_code FROM tbl_app_value_option WHERE list_id=(SELECT id FROM tbl_app_value_list WHERE code=?) AND active_status=1 ORDER BY sort_order,label'); $options->execute([$customField['value_list_code']]); foreach ($options->fetchAll() as $option): ?><option value="<?php echo e($option['value_code']); ?>"><?php echo e($option['label']); ?></option><?php endforeach; ?></select><?php elseif ($customField['field_type'] === 'checkbox'): ?><div class="custom-control custom-checkbox"><input class="custom-control-input" id="employee-custom-<?php echo (int) $customField['id']; ?>" type="checkbox" value="1" name="custom_field[<?php echo (int) $customField['id']; ?>]"><label class="custom-control-label" for="employee-custom-<?php echo (int) $customField['id']; ?>">Sí / No</label></div><?php else: ?><input class="form-control" type="<?php echo $customField['field_type'] === 'number' ? 'number' : ($customField['field_type'] === 'date' ? 'date' : 'text'); ?>" name="custom_field[<?php echo (int) $customField['id']; ?>]" <?php echo $customField['required_status'] ? 'required' : ''; ?>><?php endif; ?></div><?php endforeach; ?></div></div></div>
                            <?php endif; ?>
                            <div class="row">
                                <div class="col-md-12">
                                    <div class="form-group">
                                        <label>Dirección</label>
                                        <div class="input-group mb-3">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    <i class="fas fa-home"></i>
                                                </span>
                                            </div>
                                            <input type="text" class="form-control" placeholder="Ingrese dirección" name="empleado_direccion">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Tipo de Doc. Identidad</label>
                                        <select class="form-control select2" style="width: 100%;" name="empleado_tipodoc" data-catalog="DOC_EMPLEADO">
                                            <option value="">Seleccione un tipo</option>
                                            <?php app_catalog_options($employeeCatalogs, 'DOC_EMPLEADO'); ?>
                                        </select>
                                        <?php if (app_can('management.view')): ?>
                                            <a class="small" target="_blank" rel="noopener" href="../../views/gestion/index?catalog=DOC_EMPLEADO#management-values">Ver catálogo de documentos de identidad de empleados <i class="fas fa-external-link-alt" aria-hidden="true"></i></a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Número de Doc. Identidad</label>
                                        <div class="input-group mb-3">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    <i class="far fa-id-card"></i>
                                                </span>
                                            </div>
                                            <input type="text" class="form-control" placeholder="Ingrese número de Doc. (opcional)" name="empleado_numdoc">
                                        </div>
                                        
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Estado Civil</label>
                                        <select class="form-control select2" style="width: 100%;" name="empleado_estado_civ" data-catalog="ESTADO_CIVIL">
                                            <option value="">Seleccione estado</option>
                                            <?php app_catalog_options($employeeCatalogs, 'ESTADO_CIVIL'); ?>
                                        </select>
                                        <?php if (app_can('management.view')): ?>
                                            <a class="small" target="_blank" rel="noopener" href="../../views/gestion/index?catalog=ESTADO_CIVIL#management-values">Ver catálogo de estado civil <i class="fas fa-external-link-alt" aria-hidden="true"></i></a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Fecha de Nacimiento</label>
                                        <div class="input-group mb-3">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    <i class="far fa-calendar-alt"></i>
                                                </span>
                                            </div>
                                            <input type="date" class="form-control" name="empleado_fecnac">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="employee-job">Cargo</label>
                                        <select class="form-control select2" style="width: 100%;" id="employee-job" name="empleado_cargo" data-catalog="CARGO_EMPLEADO">
                                            <option value="">Seleccione un cargo</option>
                                            <?php app_catalog_options($employeeCatalogs, 'CARGO_EMPLEADO'); ?>
                                        </select>
                                        <?php if (app_can('management.view')): ?>
                                            <a class="small" target="_blank" rel="noopener" href="../../views/gestion/index?catalog=CARGO_EMPLEADO#management-values">Ver catálogo de cargos <i class="fas fa-external-link-alt" aria-hidden="true"></i></a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Fecha de Ingreso</label>
                                        <div class="input-group mb-3">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    <i class="far fa-calendar-alt"></i>
                                                </span>
                                            </div>
                                            <input type="date" class="form-control" name="empleado_fecing">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Teléfono</label>
                                        <div class="input-group mb-3">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    <i class="fas fa-phone"></i>
                                                </span>
                                            </div>
                                            <input type="phone" class="form-control" pattern="[0-9--]{0,20}" placeholder="Ingrese teléfono" name="empleado_telefono">
                                        </div>
                                        
                                    </div>
                                </div>
                                <div class="col-md-9">
                                    <div class="form-group">
                                        <label>Correo electrónico</label>
                                        <div class="input-group mb-3">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text">
                                                    <i class="fas fa-envelope"></i>
                                                </span>
                                            </div>
                                            <input type="email" class="form-control" placeholder="Ingrese un correo electrónico" name="empleado_correo">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Grado de Estudios</label>
                                        <select class="form-control select2" style="width: 100%;" name="empleado_grado_est" data-catalog="GRADO_ESTUDIO">
                                            <option value="">Seleccione grado</option>
                                            <?php app_catalog_options($employeeCatalogs, 'GRADO_ESTUDIO'); ?>
                                        </select>
                                        <?php if (app_can('management.view')): ?>
                                            <a class="small" target="_blank" rel="noopener" href="../../views/gestion/index?catalog=GRADO_ESTUDIO#management-values">Ver catálogo de grados de estudios <i class="fas fa-external-link-alt" aria-hidden="true"></i></a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="col-md-9">
                                    <div class="form-group">
                                        <label>Carrera</label>
                                        <input type="text" class="form-control" placeholder="Ingrese carrera" name="empleado_carrera">
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label>Estado</label>
                                        <select class="form-control" name="empleado_active_status">
                                            <option value="1">Activo</option>
                                            <option value="0">Inactivo</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div id="col-btn-save-employee" class="col-md-12" style="alignment-baseline: central;">
                            <button type="submit" id="btn-save-employee" class="btn btn-success btn-block"><i class="fa fa-save fa-1x"></i>&nbsp;&nbsp;<font>Guardar empleado</font></button>
                        </div>
                        <div id="col-btn-delete-employee" class="col-md-6">
                            <button type="button" id="btn-delete-employee" js-id="" class="btn btn-outline-danger btn-block"><i class="fa fa-ban fa-1x"></i>&nbsp;&nbsp;Desactivar empleado</button>
                        </div>
                    </div>
                </form>
            </div>
            <div class="card mt-3">
                <div class="card-body">
                    <div class="table-responsive">
                        <table id="table-empleados" class="table table-bordered table-hover" style="width: 100%">
                            <thead>
                                <tr>
                                    <th>Código</th>
                                    <th>Nombres</th>
                                    <th>Apellidos</th>
                                    <th>Cargo</th>
                                    <th>Doc. Identidad</th>
                                    <th>Número Doc.</th>
                                    <th>Fec. Nacimiento</th>
                                    <th>Fec. Ingreso</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
