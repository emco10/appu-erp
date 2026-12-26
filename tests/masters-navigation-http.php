<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../global/connection.php';require_once __DIR__.'/qa-http-client.php';
if(!str_ends_with(DB,'_qa'))throw new RuntimeException('Use una base QA.');
$http=new AppQaHttpClient(getenv('APPU_QA_URL')?:'http://127.0.0.1:8767',DB);$key='QA-MASTER-'.bin2hex(random_bytes(4));$testOption=$employee=$user=$customer=$provider=null;$failed=false;
function masterAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
try{
 foreach(['clientes/registro-cliente','proveedores/registro-proveedor','empleados/registro-empleado','usuarios/registro-usuario'] as $view){[$status,,$html]=$http->request('/views/'.$view);masterAssert($status===200&&str_contains($html,'legacy-master-workspace.js')&&str_contains($html,'appu-master-toolbar'),'La vista no carga completa: '.$view);}
 [$status,,$employeePage]=$http->request('/views/empleados/registro-empleado');
 $dom=new DOMDocument();
 $dom->loadHTML('<?xml encoding="utf-8" ?>'.$employeePage,LIBXML_NOERROR|LIBXML_NOWARNING);
 $options=(new DOMXPath($dom))->query('//select[@name="empleado_cargo"]/option[@value!=""]');
 $listId=(int)$pdo->query("SELECT id FROM tbl_app_value_list WHERE code='CARGO_EMPLEADO'")->fetchColumn();
 $expected=$pdo->query("SELECT label FROM tbl_app_value_option WHERE list_id=$listId AND active_status=1 ORDER BY sort_order,label,id")->fetchAll(PDO::FETCH_COLUMN);
 $jobs=[];
 foreach($options as $option){
     $jobs[]=$option->getAttribute('value');
     masterAssert($option->getAttribute('value')===trim($option->textContent),'El cargo mostrado difiere del valor enviado.');
 }
 masterAssert($listId>0 && $jobs===$expected,'El selector de cargos no coincide con el catálogo.');
 $employeeData=['empleado_id'=>'','empleado_nombres'=>'QA HTTP '.$key,'empleado_apepat'=>'','empleado_apemat'=>'','empleado_direccion'=>'Dirección QA','empleado_tipodoc'=>'','empleado_numdoc'=>'','empleado_estado_civ'=>'','empleado_fecnac'=>'','empleado_cargo'=>'','empleado_fecing'=>'','empleado_telefono'=>'','empleado_correo'=>'qa@example.test','empleado_grado_est'=>'','empleado_carrera'=>'','empleado_active_status'=>'1'];
 [$status,,$result]=$http->request('/modules/empleados/insert-update-empleado.php',$employeeData);masterAssert($status===200&&trim($result)==='OK_INSERT','No creó empleado: '.$result);$q=$pdo->prepare('SELECT id FROM tbl_employee WHERE name=? ORDER BY id DESC LIMIT 1');$q->execute([$employeeData['empleado_nombres']]);$employee=(int)$q->fetchColumn();masterAssert($employee>0,'El empleado no persistió.');
 [$status,$listing]=$http->request('/modules/empleados/consultar-empleado.php',['FILTER'=>'ALL']);masterAssert($status===200&&count(array_filter($listing['data'],fn($row)=>$row['CODIGO']==='EMP-'.$employee))===1,'La búsqueda no incluye al empleado.');
 [$status,$record]=$http->request('/modules/empleados/consultar-empleado.php',['FILTER'=>'EMP-'.$employee]);masterAssert($status===200&&(int)$record[0]['CODIGO']===$employee&&$record[0]['DIRECCION']==='Dirección QA','No recuperó la ficha del empleado.');masterAssert($record[0]['APE_PAT']===''&&$record[0]['NUM_DOC']===''&&$record[0]['FEC_NAC']===''&&$record[0]['FEC_ING']==='','Los datos personales opcionales no permanecen vacíos.');
 foreach ($jobs as $job) {
     $update=array_replace($employeeData,['empleado_id'=>$employee,'empleado_cargo'=>$job]);
     [$status,,$result]=$http->request('/modules/empleados/insert-update-empleado.php',$update);
     masterAssert($status===200 && trim($result)==='OK_UPDATE','No se guardó el cargo '.$job);
     [$status,$record]=$http->request('/modules/empleados/consultar-empleado.php',['FILTER'=>'EMP-'.$employee]);
     masterAssert($status===200 && $record[0]['CARGO']===$job,'No se recuperó el cargo completo '.$job);
 }
 $role=(int)$pdo->query("SELECT id FROM tbl_role WHERE code<>'admin' ORDER BY id LIMIT 1")->fetchColumn();if(!$role)$role=(int)$pdo->query('SELECT id FROM tbl_role ORDER BY id LIMIT 1')->fetchColumn();
 $endpoint='/modules/gestion/configuracion.php';
 $create=['action'=>'value_option','list_id'=>$listId,'label'=>$key,'sort_order'=>75];
 [$status]=$http->request($endpoint,$create);
 $optionQuery=$pdo->prepare('SELECT id,value_code FROM tbl_app_value_option WHERE list_id=? AND label=?');
 $optionQuery->execute([$listId,$key]);
 $option=$optionQuery->fetch();
 $testOption=$option['id']??null;
 masterAssert($status===200 && $testOption && $option['value_code']!=='','No se creó el cargo con código automático.');
 foreach([strtolower($key),str_repeat('a',51),'🚀'] as $bad){
     [$status]=$http->request($endpoint,array_replace($create,['label'=>$bad]));
     masterAssert($status===422,'Aceptó un nombre duplicado o incompatible.');
 }
 $assigned=array_replace($employeeData,['empleado_id'=>$employee,'empleado_cargo'=>$key]);
 [$status,,$result]=$http->request('/modules/empleados/insert-update-empleado.php',$assigned);
 masterAssert($status===200 && trim($result)==='OK_UPDATE','El cargo nuevo no se pudo asignar.');
 $toggle=['action'=>'value_option_toggle','option_id'=>$testOption,'active_status'=>0];
 [$status]=$http->request($endpoint,$toggle);
 masterAssert($status===200,'No se desactivó el cargo.');
 [$status,,$page]=$http->request('/views/empleados/registro-empleado');
 masterAssert($status===200 && !str_contains($page,$key),'Cargo inactivo en el selector.');
 [$status,,$result]=$http->request('/modules/empleados/insert-update-empleado.php',$assigned);
 masterAssert($status===200 && trim($result)==='OK_UPDATE','No conservó el cargo anterior.');
 [$status]=$http->request('/modules/empleados/insert-update-empleado.php',array_replace($assigned,['empleado_id'=>'']));
 masterAssert($status===422,'Se asignó un cargo inactivo a otro empleado.');
 foreach(['empleado_estado_civ','empleado_grado_est','empleado_tipodoc'] as $field){
     [$status]=$http->request('/modules/empleados/insert-update-empleado.php',array_replace($assigned,[$field=>$key]));
     masterAssert($status===422,'Se aceptó un valor ajeno al catálogo de '.$field);
 }
 [$status]=$http->request($endpoint,array_replace($create,['option_id'=>$testOption,'value_code'=>$option['value_code'],'label'=>$key.' editado']));
 masterAssert($status===200,'No se editó el nombre del cargo.');
 [$status]=$http->request($endpoint,array_replace($toggle,['active_status'=>1]));
 masterAssert($status===200,'No se reactivó el cargo.');
 [$status,,$page]=$http->request('/views/empleados/registro-empleado');
 masterAssert($status===200 && str_contains($page,$key.' editado'),'No se mostró el cargo reactivado.');
 masterAssert($pdo->query("SELECT job FROM tbl_employee WHERE id=$employee")->fetchColumn()===$key,'Se reescribió la ficha anterior.');
 $userData=['usuario_id'=>'','usuario_nombre'=>'qa_'.substr($key,-8),'usuario_pass'=>'Prueba#2026','usuario_pass_conf'=>'Prueba#2026','usuario_empleado_id'=>$employee,'usuario_rol_id'=>$role,'usuario_active_status'=>'1'];
 [$status,,$result]=$http->request('/modules/usuarios/insert-update-usuario.php',$userData);masterAssert($status===200&&trim($result)==='OK_INSERT','No creó usuario: '.$result);$q=$pdo->prepare('SELECT id FROM tbl_user WHERE username=?');$q->execute([$userData['usuario_nombre']]);$user=(int)$q->fetchColumn();masterAssert($user>0,'El usuario no persistió.');
 [$status,$record]=$http->request('/modules/usuarios/consultar-usuario.php',['FILTER'=>'USR-'.$user]);masterAssert($status===200&&(int)$record[0]['CODIGO']===$user&&(int)$record[0]['ACTIVE_STATUS']===1,'El usuario no devolvió identidad y estado.');
 $employeeData['empleado_id']=$employee;$employeeData['empleado_active_status']='0';[$status,,$result]=$http->request('/modules/empleados/insert-update-empleado.php',$employeeData);masterAssert($status===409&&trim($result)==='EMPLOYEE_HAS_ACTIVE_USER','El formulario permitió desactivar empleado con acceso activo.');
 $userData['usuario_id']=$user;$userData['usuario_pass']='Cambio#2026';$userData['usuario_pass_conf']='Diferente#2026';[$status,,$result]=$http->request('/modules/usuarios/insert-update-usuario.php',$userData);masterAssert($status===422&&trim($result)==='ERROR_PASSWORD_CONFIRMATION','El servidor aceptó contraseñas distintas.');
 $userData['usuario_pass']='';$userData['usuario_pass_conf']='';$userData['usuario_active_status']='0';[$status,,$result]=$http->request('/modules/usuarios/insert-update-usuario.php',$userData);masterAssert($status===200&&trim($result)==='OK_UPDATE','No actualizó usuario: '.$result);
 [$status,$record]=$http->request('/modules/usuarios/consultar-usuario.php',['FILTER'=>'USR-'.$user]);masterAssert($status===200&&(int)$record[0]['ACTIVE_STATUS']===0,'El estado inactivo no se recuperó.');
 [$status,,$result]=$http->request('/modules/empleados/insert-update-empleado.php',$employeeData);masterAssert($status===200&&trim($result)==='OK_UPDATE','No desactivó empleado con usuario inactivo.');
 [$status,$choices]=$http->request('/modules/empleados/consultar-empleado.php',['FILTER'=>'SELECT_LIST','current_id'=>$employee]);masterAssert($status===200&&count(array_filter($choices,fn($row)=>(int)$row['id']===$employee))===1,'No conserva la referencia al empleado actual inactivo.');
 foreach(['clientes/consultar-cliente.php','empleados/consultar-empleado.php','usuarios/consultar-usuario.php'] as $endpoint){[$status,$missing]=$http->request('/modules/'.$endpoint,['FILTER'=>'999999999']);masterAssert($status===200&&$missing===[],'El registro inexistente no devuelve lista vacía: '.$endpoint);}
 echo "PASS HTTP master views employee/user create search detail status password and identity guards\n";
}catch(Throwable $e){fwrite(STDERR,'FAIL master navigation HTTP: '.$e->getMessage().PHP_EOL);$failed=true;}
finally{
 if($testOption)$pdo->prepare('DELETE FROM tbl_app_value_option WHERE id=?')->execute([$testOption]);
 if($pdo->inTransaction())$pdo->rollBack();$pdo->beginTransaction();if($user){$pdo->prepare("DELETE FROM tbl_custom_field_value WHERE entity='user' AND record_id=?")->execute([$user]);$pdo->prepare('DELETE FROM tbl_user WHERE id=?')->execute([$user]);}if($employee){$pdo->prepare("DELETE FROM tbl_custom_field_value WHERE entity='employee' AND record_id=?")->execute([$employee]);$pdo->prepare('DELETE FROM tbl_employee WHERE id=?')->execute([$employee]);}$pdo->commit();
}exit($failed?1:0);
