<?php
/**
 * proyectos.php (= 18_Proyectos.gs) — La carpeta de cada cliente y el proyecto que sale de ella.
 *
 * El comercial, desde la ficha del cliente, escribe de qué va el proyecto y
 * sube las fotos de la casa y los PDF que hagan falta (factura de la luz,
 * catastro, lo que sea). En cuanto hay descripción y al menos una foto, el
 * proyecto entra solo en la cola del Centro de Mando y llega un aviso por
 * correo. Cuando allí se monta, el PDF del proyecto vuelve a esta misma
 * pantalla y el comercial lo ve y se lo puede descargar.
 *
 * Quién ve qué: exactamente lo mismo que el resto de la ficha. El comercial
 * ve lo de sus clientes y la dirección lo ve todo.
 *
 * Excepción: los documentos de clase «direccion» (p. ej. el resumen de los
 * CAE con el dinero de cada cliente) solo los ven, suben, descargan y quitan
 * quienes tienen alcance «todo». Al resto ni siquiera les llega que existen.
 */

require_once __DIR__ . '/base.php';
require_once __DIR__ . '/google.php';

/* Constantes que en Apps Script viven en 14_ResumenSemanal.gs; aquí se
   definen solo si resumen_semanal.php no las ha definido antes. */
if (!defined('LOGO_CORREO')) define('LOGO_CORREO', 'https://zerowattiosingenieria-bit.github.io/crm/assets/img/logo-h96.png');
if (!defined('WEB_CRM')) define('WEB_CRM', 'https://crm.zerowattios.com/');

const CLASES_ARCHIVO = ['foto', 'documento', 'proyecto', 'direccion', 'factura_luz', 'factura_gas',
                        'aceptacion', 'dni', 'distribucion_placas'];

/** ¿Puede este usuario saber que existe este archivo? */
function veArchivo_(array $u, array $a): bool {
  /* 27/12/2026: antes bastaba alcance «todo» (cualquier admin); ahora solo la dirección de verdad. */
  return normal_($a['clase'] ?? '') !== 'direccion' || ((permisos_($u)['alcance'] ?? '') === 'todo' && esDireccionReal_($u));
}
const TOPE_ARCHIVO_MB = 12;        // lo que aguanta cómodamente una petición
/* 27/12/2026: las fichas (fotos y vídeos de la visita) admiten más; los vídeos llegan ya reescalados desde el móvil. Medido en base64. */
const TOPE_SUBIDA_FICHA_MB = 30;
const TOPE_MINIATURA = 24000;      // caracteres de la miniatura guardada en la hoja

/* ---------- la hoja, sin tener que volver a ejecutar instalar() ---------- */

/**
 * En la hoja devolvía la pestaña, creándola con sus columnas si no existía.
 * En MySQL las columnas siempre están (esquema.php): no hay nada que hacer.
 */
function asegurarHoja_(string $nombre): void {}

function asegurarProyectos_(): void {}

/* ---------- las carpetas del Drive ---------- */

/** Id de la carpeta raíz de los proyectos (se busca o se crea). */
function carpetaRaizProyectos_(): string {
  return carpetaDeLaCasa_('ID_CARPETA_PROYECTOS', 'PROYECTOS · CRM ZERO WATTIOS');
}

/** Una carpeta por cliente, con su id guardado en la ficha del proyecto. Devuelve el id. */
function carpetaDeProyecto_(array &$proy, array $cli): string {
  if (txt_($proy['carpeta_id'] ?? '') !== '') {
    if (driveCarpetaExiste_(txt_($proy['carpeta_id']))) return txt_($proy['carpeta_id']);
    /* si no existe, se recrea */
  }
  $nombre = txt_($cli['id'] ?? '') . ' · ' . (txt_($cli['nombre'] ?? '') !== '' ? txt_($cli['nombre']) : 'sin nombre');
  $carpetaId = driveCrearCarpeta_($nombre, carpetaRaizProyectos_());
  actualizar_('PROYECTOS', $proy['id'], ['carpeta_id' => $carpetaId]);
  $proy['carpeta_id'] = $carpetaId;
  return $carpetaId;
}

/* ---------- utilidades ---------- */

function clienteVisible_(array $u, $clienteId): array {
  $cli = buscar1_('CLIENTES', fn($c) => mismo_($c['id'], $clienteId));
  if (!$cli) return ['error' => 'No existe ese cliente.'];
  if (!veCliente_($u, $cli)) return ['error' => 'Ese cliente no es tuyo.'];
  return ['cliente' => $cli];
}

/** La ficha de proyecto del cliente; se crea en blanco la primera vez. */
function proyectoDe_(array $cli, array $u): array {
  asegurarProyectos_();
  $ya = buscar1_('PROYECTOS', fn($x) => mismo_($x['cliente_id'], $cli['id']));
  if ($ya) return $ya;
  return insertar_('PROYECTOS', ['cliente_id' => $cli['id'], 'descripcion' => '', 'estado' => 'borrador',
    'creado' => ahora_(), 'creado_por' => $u['id']]);
}

function archivosDe_($clienteId): array {
  return filtrar_('ARCHIVOS', fn($a) => mismo_($a['cliente_id'], $clienteId));
}

/**
 * La regla de la cola: con descripción y al menos una foto, el proyecto se
 * pide solo. Nadie tiene que acordarse de pulsar nada.
 *
 * Y lo mismo al revés: si el proyecto estaba parado esperando datos y el
 * comercial acaba de subir o escribir algo, vuelve solo a la cola y se
 * borra la lista de lo que faltaba.
 */
function revisarCola_(array $proy, array $cli, array $u): array {
  $estado = normal_($proy['estado'] ?? '');
  if ($estado !== 'borrador' && $estado !== 'faltan_datos') return $proy;
  $fotos = array_values(array_filter(archivosDe_($cli['id']), fn($a) => normal_($a['clase']) === 'foto'));
  if (txt_($proy['descripcion'] ?? '') === '' || !count($fotos)) return $proy;
  $r = actualizar_('PROYECTOS', $proy['id'], ['estado' => 'pedido', 'faltan' => '',
    'pedido' => ahora_(), 'pedido_por' => $u['id']]);
  registrar_($u, $estado === 'faltan_datos' ? 'proyecto_completado' : 'proyecto_pedido',
    'PROYECTOS', $proy['id'], $cli['nombre'] ?? '');
  avisarProyectoPedido_($r, $cli, $u, count($fotos));
  return $r;
}

function correoDeAvisos_(): string {
  $cfg = config_();
  if (txt_($cfg['resumen_a'] ?? '') !== '') return txt_($cfg['resumen_a']);
  $jefes = filtrar_('USUARIOS', fn($x) => in_array(normal_($x['rol']), ['superadmin', 'admin'], true) && txt_($x['email']) !== '');
  return implode(',', array_map(fn($x) => txt_($x['email']), $jefes));
}

function avisarProyectoPedido_(array $proy, array $cli, array $u, int $nFotos): void {
  $destino = correoDeAvisos_();
  if ($destino === '') return;
  $archivos = archivosDe_($cli['id']);
  $html =
    '<div style="font-family:Arial,Helvetica,sans-serif;background:#f4f6f3;padding:22px">' .
    '<div style="max-width:620px;margin:auto;background:#fff;border:1px solid #e3e7e0;border-radius:10px">' .
    '<div style="padding:16px 22px;background:#242422;color:#B4FA1E;font-weight:700">' .
    'Proyecto pedido · ' . txt_($cli['nombre']) . '</div>' .
    '<div style="padding:18px 22px;color:#17191c;font-size:13.5px;line-height:1.5">' .
    '<p style="margin:0 0 10px"><b>' . txt_($cli['nombre']) . '</b><br>' .
    txt_($cli['direccion']) . (txt_($cli['municipio']) !== '' ? ', ' . txt_($cli['municipio']) : '') . '</p>' .
    '<p style="margin:0 0 10px">Lo pide ' . txt_($u['nombre'] ?? '') . ' · ' .
    $nFotos . ' foto(s) y ' . (count($archivos) - $nFotos) . ' documento(s).</p>' .
    '<p style="margin:0 0 14px;white-space:pre-wrap;background:#fafbf9;border:1px solid #e3e7e0;' .
    'border-radius:8px;padding:12px">' . txt_($proy['descripcion']) . '</p>' .
    '<p style="margin:0"><a href="' . WEB_CRM . '#cliente/' . txt_($cli['id']) .
    '" style="color:#17191c;font-weight:600">Abrir la ficha en el CRM</a></p>' .
    '</div>' .
    '<div style="padding:14px 22px;border-top:1px solid #e3e7e0;color:#8b918a;font-size:11.5px">' .
    'ZERO WATTIOS INGENIERÍA, S.L. · Correo automático del CRM, no hace falta contestar.' .
    '</div></div></div>';
  try {
    correo_(['to' => $destino, 'subject' => 'Proyecto pedido · ' . txt_($cli['nombre']),
             'htmlBody' => $html, 'name' => 'CRM ZERO WATTIOS']);
  } catch (Throwable $e) { /* si el correo falla, el proyecto se queda pedido igual */ }
}

function avisarProyectoEntregado_(array $proy, array $cli): void {
  $com = buscar1_('USUARIOS', fn($x) => mismo_($x['id'], $cli['comercial_id'] ?? ''));
  $destino = ($com && txt_($com['email']) !== '') ? txt_($com['email']) : correoDeAvisos_();
  if ($destino === '') return;
  $html =
    '<div style="font-family:Arial,Helvetica,sans-serif;background:#f4f6f3;padding:22px">' .
    '<div style="max-width:620px;margin:auto;background:#fff;border:1px solid #e3e7e0;border-radius:10px">' .
    '<div style="padding:16px 22px;background:#242422;color:#B4FA1E;font-weight:700">' .
    'Proyecto listo · ' . txt_($cli['nombre']) . '</div>' .
    '<div style="padding:18px 22px;color:#17191c;font-size:13.5px;line-height:1.5">' .
    '<p style="margin:0 0 12px">Ya tienes el proyecto de <b>' . txt_($cli['nombre']) .
    '</b> en su ficha del CRM, listo para descargar y enviar.</p>' .
    '<p style="margin:0"><a href="' . WEB_CRM . '#cliente/' . txt_($cli['id']) .
    '" style="color:#17191c;font-weight:600">Abrir la ficha</a></p>' .
    '</div></div></div>';
  try {
    correo_(['to' => $destino, 'subject' => 'Proyecto listo · ' . txt_($cli['nombre']),
             'htmlBody' => $html, 'name' => 'CRM ZERO WATTIOS']);
  } catch (Throwable $e) { /* igual que arriba: el aviso es un extra */ }
}

function sinDatos_(array $a): array {
  $guardado = normal_($a['tipo_doc'] ?? '');
  $tipo = isset(TIPOS_DOC[$guardado]) ? $guardado : ($guardado === 'ninguno' ? '' : tipoDocDetectado_($a));
  return ['id' => $a['id'] ?? '', 'cliente_id' => $a['cliente_id'] ?? '', 'clase' => $a['clase'] ?? '', 'nombre' => $a['nombre'] ?? '',
          'mime' => $a['mime'] ?? '', 'bytes' => $a['bytes'] ?? '', 'subido' => $a['subido'] ?? '', 'subido_por' => $a['subido_por'] ?? '',
          'miniatura' => $a['miniatura'] ?? '', 'notas' => $a['notas'] ?? '',
          'tipo_doc' => $tipo, 'tipo_doc_nombre' => TIPOS_DOC[$tipo] ?? ''];
}

/* ---------- qué es cada documento (03/12/2026, Nando) ----------
   «En la ficha de cliente me gustaría identificar qué documentos metemos de forma automática, si es un CITE, si es
   foto de tejado… a medida que los subas los identifiques automáticamente; si tienes dudas de qué es, no pongas nada.»
   - Al subir: el que sube (o el agente, que mira el contenido) puede mandar tipo_doc; si no, se deduce por la clase,
     el nombre y las notas con reglas claras. Si nada encaja con seguridad, se queda vacío.
   - «ninguno» guardado = alguien lo quitó a mano: no se vuelve a deducir. */
const TIPOS_DOC = [
  'cite' => 'CITE', 'cie' => 'CIE / boletín eléctrico', 'certificado_energetico' => 'Certificado energético',
  'registro_autoconsumo' => 'Registro de autoconsumo', 'memoria_tecnica' => 'Memoria técnica', 'legalizacion' => 'Legalización',
  'ficha_tecnica' => 'Ficha técnica', 'manual' => 'Manual', 'garantia' => 'Garantía', 'acta_puesta_marcha' => 'Puesta en marcha',
  'proyecto' => 'Proyecto (PDF)', 'proyecto_firmado' => 'Aceptación firmada', 'contrato' => 'Contrato', 'financiacion' => 'Financiación',
  'presupuesto_proveedor' => 'Presupuesto de proveedor', 'albaran' => 'Albarán', 'factura' => 'Factura',
  'factura_luz' => 'Factura de luz', 'factura_gas' => 'Factura de gas / gasóleo', 'dni' => 'DNI / NIE', 'ibi' => 'Recibo IBI',
  /* 27/12/2026: los dos trámites municipales de la fotovoltaica (doctramite.php). «ibi» sigue siendo el recibo del cliente. */
  'bonificacion_ibi' => 'Bonificación del IBI', 'icio' => 'ICIO bonificado',
  'catastro' => 'Catastro', 'cae' => 'CAE', 'wixer' => 'WIXER / compañía', 'plano' => 'Plano', 'distribucion_placas' => 'Distribución de placas',
  'ubicacion' => 'Ubicación (mapa)', 'foto_fachada' => 'Foto de fachada', 'foto_tejado' => 'Foto de tejado', 'foto_cuadro' => 'Foto de cuadro eléctrico',
  'foto_contador' => 'Foto de contador', 'foto_caldera' => 'Foto de caldera', 'foto_aerotermia' => 'Foto de aerotermia',
  'foto_placas' => 'Foto de placas', 'foto_inversor' => 'Foto de inversor', 'foto_bateria' => 'Foto de batería',
  'pegatina_equipo' => 'Pegatina / placa del equipo', 'foto_antes' => 'Foto antes de la obra', 'foto_obra' => 'Foto de obra',
  'foto_danos' => 'Foto de daños', 'foto_anotada' => 'Foto con indicaciones',
];

function tipoDocDetectado_(array $a): string {
  $clase = normal_($a['clase'] ?? '');
  $porClase = ['factura_luz' => 'factura_luz', 'factura_gas' => 'factura_gas', 'dni' => 'dni', 'aceptacion' => 'proyecto_firmado',
    'distribucion_placas' => 'distribucion_placas', 'proyecto' => 'proyecto', 'foto_antes' => 'foto_antes', 'obra_foto' => 'foto_obra',
    'legalizacion' => 'legalizacion', 'manual' => 'manual', 'garantia' => 'garantia'];
  $n = ' ' . preg_replace('/[^a-z0-9]+/', ' ', normal_(txt_($a['nombre'] ?? '') . ' ' . txt_($a['notas'] ?? ''))) . ' ';
  $esImagen = strpos(normal_($a['mime'] ?? ''), 'image/') === 0 || in_array($clase, ['foto', 'obra_foto', 'foto_antes'], true);
  $hay = fn($re) => preg_match('/' . $re . '/', $n) === 1;
  /* Documentos: lo más concreto primero. */
  if ($hay(' cite |certificado (de )?instalacion termica')) return 'cite';
  if ($hay(' cie | boletin|certificado (de )?instalacion electrica')) return 'cie';
  if ($hay('certificado energetico|certificacion energetica| cee |calificacion energetica|etiqueta energetica')) return 'certificado_energetico';
  if ($hay('registro (de )?autoconsumo| radne | raipee ')) return 'registro_autoconsumo';
  if ($hay('memoria tecnica')) return 'memoria_tecnica';
  if ($hay('puesta en marcha')) return 'acta_puesta_marcha';
  if ($hay('ficha tecnica|datasheet|hoja de datos')) return 'ficha_tecnica';
  if ($hay(' albaran')) return 'albaran';
  if ($hay(' cae | caes |certificado de ahorro')) return 'cae';
  if ($hay(' wixer ')) return 'wixer';
  /* 27/12/2026: antes que el recibo del IBI. Solo cuando el nombre lo dice claro. */
  if ($hay('bonificacion (del |de )?ibi')) return 'bonificacion_ibi';
  if ($hay(' icio ')) return 'icio';
  if ($hay(' ibi ')) return 'ibi';
  if ($hay('catastr')) return 'catastro';
  if ($hay(' dni | nie ')) return 'dni';
  if ($hay(' financiacion | finlight | caixabank consumer')) return 'financiacion';
  if ($hay(' contrato ')) return 'contrato';
  if ($hay(' factura ')) {
    if ($hay(' luz |electric|iberdrola|endesa|naturgy|holaluz|octopus|totalenergies')) return 'factura_luz';
    if ($hay(' gas | gasoil | gasoleo ')) return 'factura_gas';
    return 'factura';
  }
  if ($hay('presupuesto') && $hay('polar|seissolar|seis solar|proveedor')) return 'presupuesto_proveedor';
  if ($hay(' plano ')) return 'plano';
  if ($hay('distribucion (de )?placas')) return 'distribucion_placas';
  if (isset($porClase[$clase])) return $porClase[$clase];
  /* Fotos: solo si el nombre o la nota lo dicen claro. */
  if ($esImagen) {
    if ($hay('screenshot \d+ \d+ maps|google maps| ubicacion ')) return 'ubicacion';
    if ($hay('pegatina|placa de caracteristicas|numero de serie')) return 'pegatina_equipo';
    if ($hay(' tejado | cubierta ')) return 'foto_tejado';
    if ($hay(' fachada ')) return 'foto_fachada';
    if ($hay(' cuadro ')) return 'foto_cuadro';
    if ($hay(' contador ')) return 'foto_contador';
    if ($hay(' caldera ')) return 'foto_caldera';
    if ($hay(' inversor ')) return 'foto_inversor';
    if ($hay(' bateria ')) return 'foto_bateria';
    if ($hay(' aerotermia | bomba de calor | unidad exterior ')) return 'foto_aerotermia';
    if ($hay(' placas | paneles | modulos ')) return 'foto_placas';
    if ($hay(' danos | rotura | golpe ')) return 'foto_danos';
  }
  return '';
}

/** Lo que se guarda al subir: el tipo que manden (si es válido) o el deducido; vacío si hay dudas. */
function tipoDocAlSubir_(array $p, array $fila, ?array $u = null): string {
  $t = normal_($p['tipo_doc'] ?? '');
  $restringido = function_exists('tiposDocRestringidos_') && $u && !puedeDocTramite_($u);
  if (isset(TIPOS_DOC[$t])) {
    if ($restringido && isset(tiposDocRestringidos_()[$t])) throw new Exception('Los documentos de trámites (CIE, CITE, registro, certificados…) solo los sube dirección.');
    return $t;
  }
  $d = tipoDocDetectado_($fila);
  /* Si no es dirección y parece un CIE/CITE…, se guarda sin tipo: así no cuenta como entregado. */
  if ($restringido && isset(tiposDocRestringidos_()[$d])) return 'ninguno';
  return $d;
}

/** Corregir o quitar el tipo de un archivo (quien lo puede ver; vacío = «no sé qué es»). */
function accGuardarTipoArchivo_(array $u, array $p): array {
  $a = buscar1_('ARCHIVOS', fn($x) => mismo_($x['id'], $p['id'] ?? ''));
  if (!$a || !veArchivo_($u, $a)) return ['ok' => false, 'error' => 'No existe ese archivo.'];
  $v = clienteVisible_($u, $a['cliente_id']);
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $t = normal_($p['tipo_doc'] ?? '');
  if ($t !== '' && !isset(TIPOS_DOC[$t])) return ['ok' => false, 'error' => 'Ese tipo de documento no existe.'];
  /* 03/12/2026: CIE, CITE, registro… solo los marca dirección (doctramite.php). */
  $antes = sinDatos_($a)['tipo_doc'];
  if (function_exists('tiposDocRestringidos_') && !puedeDocTramite_($u) && (isset(tiposDocRestringidos_()[$t]) || isset(tiposDocRestringidos_()[$antes]))) {
    return ['ok' => false, 'error' => 'Los documentos de trámites (CIE, CITE, registro, certificados…) solo los gestiona dirección.'];
  }
  $r = actualizar_('ARCHIVOS', $a['id'], ['tipo_doc' => $t === '' ? 'ninguno' : $t]);
  registrar_($u, 'tipo_archivo', 'ARCHIVOS', $a['id'], txt_($a['nombre']) . ' → ' . ($t === '' ? 'sin tipo' : TIPOS_DOC[$t]));
  return ['ok' => true, 'archivo' => sinDatos_($r ?? array_merge($a, ['tipo_doc' => $t === '' ? 'ninguno' : $t]))];
}

/** La lista de tipos para el desplegable. */
function accTiposDoc_(array $u, array $p): array {
  return ['ok' => true, 'tipos' => array_map(fn($k) => ['id' => $k, 'nombre' => TIPOS_DOC[$k]], array_keys(TIPOS_DOC))];
}

/**
 * Archivos de clientes que nadie ha identificado todavía (27/12/2026, Nando, CRM nuevo: hasta hoy solo se veían
 * cliente a cliente). Solo lee.
 *
 *   p: {limite? (200 por defecto, 1000 como mucho), clase? (solo esa clase), fotos? (false = sin imágenes)}
 *
 * - «Sin identificar» = lo mismo que enseña la ficha (sinDatos_): no tiene tipo guardado y por la clase, el nombre
 *   y las notas tampoco se deduce ninguno; o alguien le quitó el tipo a mano («ninguno»). Los que se guardaron sin
 *   tipo porque parecían un trámite y no los subió dirección llevan en «sugerencia» lo que parecen.
 * - Quién: alcance «todo». Los de clase «direccion» solo salen para la dirección de verdad (veArchivo_).
 * - No lleva miniaturas ni nada económico. El material de marketing (clases mk_…) no es documentación de cliente.
 * - Del más reciente al más antiguo. «cuantos» es el recuento completo aunque la lista venga recortada.
 */
function accArchivosSinIdentificar_(array $u, array $p): array {
  if ((permisos_($u)['alcance'] ?? '') !== 'todo') return ['ok' => false, 'error' => 'Esto lo lleva administración o dirección.'];
  $limite = (int)num_($p['limite'] ?? 0);
  if ($limite <= 0) $limite = 200;
  $limite = min($limite, 1000);
  $soloClase = normal_($p['clase'] ?? '');
  $sinFotos = array_key_exists('fotos', $p) && ($p['fotos'] === false || in_array(normal_($p['fotos']), ['false', 'no', '0'], true));

  $clientes = indexar_(leer_('CLIENTES'));
  $usuarios = indexar_(leer_('USUARIOS'));
  $cuentas = null;   // las cuentas de las apps (subcontratas, clientes) solo se leen si hace falta
  $quienEs = function ($id) use ($usuarios, &$cuentas) {
    $id = txt_($id);
    if ($id === '') return '';
    if (isset($usuarios[$id])) return txt_($usuarios[$id]['nombre'] ?? '');
    if ($cuentas === null) $cuentas = isset(ESQUEMA['PORTAL_CUENTAS']) ? indexar_(leer_('PORTAL_CUENTAS')) : [];
    $c = $cuentas[$id] ?? null;
    return $c ? (txt_($c['empresa'] ?? '') ?: txt_($c['nombre'] ?? '') ?: txt_($c['usuario'] ?? '')) : '';
  };

  $filas = []; $porClase = [];
  foreach (leer_('ARCHIVOS') as $a) {
    $cid = txt_($a['cliente_id'] ?? '');
    if ($cid === '' || !isset($clientes[$cid])) continue;
    if (!veArchivo_($u, $a)) continue;
    $clase = normal_($a['clase'] ?? '');
    if (strpos($clase, 'mk_') === 0) continue;
    $guardado = normal_($a['tipo_doc'] ?? '');
    if (isset(TIPOS_DOC[$guardado])) continue;
    $detectado = tipoDocDetectado_($a);
    if ($guardado !== 'ninguno' && $detectado !== '') continue;          // la ficha ya lo enseña identificado
    $esImagen = strpos(normal_($a['mime'] ?? ''), 'image/') === 0 || in_array($clase, ['foto', 'obra_foto', 'foto_antes'], true);
    if ($sinFotos && $esImagen) continue;
    if ($soloClase !== '' && $clase !== $soloClase) continue;
    $porClase[$clase] = ($porClase[$clase] ?? 0) + 1;
    $c = $clientes[$cid];
    $filas[] = ['id' => $a['id'], 'cliente_id' => $cid, 'cliente' => txt_($c['nombre'] ?? ''),
      'direccion' => trim(txt_($c['direccion'] ?? '') . (txt_($c['municipio'] ?? '') !== '' ? ', ' . txt_($c['municipio']) : '')),
      'nombre' => txt_($a['nombre'] ?? ''), 'clase' => txt_($a['clase'] ?? ''), 'mime' => txt_($a['mime'] ?? ''), 'es_imagen' => $esImagen,
      'subido' => txt_($a['subido'] ?? ''), 'subido_por' => txt_($a['subido_por'] ?? ''), 'subido_por_nombre' => $quienEs($a['subido_por'] ?? ''),
      'notas' => trozo_(txt_($a['notas'] ?? ''), 0, 200), 'obra_id' => txt_($a['obra_id'] ?? ''),
      'quitado_a_mano' => $guardado === 'ninguno',
      'sugerencia' => $detectado, 'sugerencia_nombre' => TIPOS_DOC[$detectado] ?? ''];
  }
  usort($filas, fn($x, $y) => strcmp($y['subido'], $x['subido']) ?: strcmp(txt_($y['id']), txt_($x['id'])));
  $cuantos = count($filas);
  arsort($porClase);
  return ['ok' => true, 'archivos' => array_slice($filas, 0, $limite), 'cuantos' => $cuantos, 'limite' => $limite,
          'hay_mas' => $cuantos > $limite, 'por_clase' => $porClase];
}

/* ---------- acciones ---------- */

/** Todo lo que hay que pintar en la pestaña Proyecto de un cliente. */
function accProyecto_(array $u, array $p): array {
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $proy = proyectoDe_($v['cliente'], $u);
  $archivos = array_map('sinDatos_', array_values(array_filter(archivosDe_($v['cliente']['id']), fn($a) => veArchivo_($u, $a))));
  $archivos = ordenar_($archivos, fn($a, $b) => comparar_(txt_($b['subido']), txt_($a['subido'])));
  $r = ['ok' => true, 'proyecto' => $proy,
          'archivos' => $archivos,
          'historial' => historialProyecto_($u, $proy, $v['cliente'])];
  /* 27/12/2026: el ahorro del cliente, si el proyecto lo trae (sencillo.php). Sin cifras no se manda el campo. */
  $ahorro = function_exists('ahorroProyecto_') ? ahorroProyecto_($proy) : null;
  if ($ahorro) $r['ahorro'] = $ahorro;
  return $r;
}

/* Control de versiones del proyecto (30/10/2026): qué se ha cambiado, cuándo
   y quién, sacado del registro. Las versiones del PDF son los archivos de
   clase «proyecto», que ya llegan todos en «archivos». */
const ACCIONES_PROYECTO = [
  'guardar_proyecto' => 'Descripción o ficha actualizada',
  'entregar_proyecto' => 'Nueva versión del proyecto (PDF)',
  'estado_proyecto' => 'Cambio de estado',
  'proyecto_enviado' => 'Enviado al cliente',
  'proyecto_no_enviado' => 'Envío deshecho',
  'subir_archivo' => 'Archivo subido'
];
function historialProyecto_(array $u, array $proy, array $cli): array {
  try {
    $suyos = [];
    foreach (archivosDe_($cli['id']) as $a) { if (veArchivo_($u, $a)) $suyos[txt_($a['id'])] = true; }
    $nombres = [];
    foreach (leer_('USUARIOS') as $x) $nombres[txt_($x['id'])] = txt_($x['nombre']);
    $lista = array_values(array_filter(leer_('LOG'), function ($l) use ($suyos, $proy) {
      $acc = txt_($l['accion']);
      if (!isset(ACCIONES_PROYECTO[$acc])) return false;
      if ($acc === 'subir_archivo') return !empty($suyos[txt_($l['entidad_id'])]);
      return mismo_($l['entidad_id'], $proy['id']);
    }));
    $lista = array_map(function ($l) use ($nombres) {
      $acc = txt_($l['accion']);
      $sinDetalle = $acc === 'guardar_proyecto' || $acc === 'proyecto_enviado' || $acc === 'proyecto_no_enviado';
      $trozos = partir_($l['detalle'], ' · ');
      $det = $acc === 'entregar_proyecto' ? (string)end($trozos) : txt_($l['detalle']);
      $quien = $nombres[txt_($l['usuario_id'])] ?? '';
      return ['fecha' => txt_($l['fecha']), 'quien' => $quien !== '' ? $quien : txt_($l['usuario']),
              'que' => ACCIONES_PROYECTO[$acc],
              'detalle' => $sinDetalle ? '' : trozo_($det, 0, 160)];
    }, $lista);
    $lista = ordenar_($lista, fn($a, $b) => comparar_($b['fecha'], $a['fecha']));
    return array_slice($lista, 0, 150);
  } catch (Throwable $e) { return []; }
}

/** Guarda la descripción del proyecto (y mira si ya se puede pedir). */
function accGuardarProyecto_(array $u, array $p): array {
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $proy = proyectoDe_($v['cliente'], $u);
  $desc = txt_($p['descripcion'] ?? '');
  /* 27/12/2026 (sencillo.php): campos opcionales `ahorro_anual`, `reduccion_pct` y `retorno_anios`. Van en la
     descripción, en un bloque ⟦Ahorro del proyecto⟧ como el de la cotización. Si solo llegan esos campos (sin
     `descripcion`), la descripción que había no se toca; y un texto nuevo no se lleva por delante el bloque. */
  $avisosAhorro = [];
  if (function_exists('descripcionConAhorro_')) {
    $soloAhorro = !array_key_exists('descripcion', $p) && (isset($p['ahorro_anual']) || isset($p['reduccion_pct']) || isset($p['retorno_anios']) || !empty($p['borrar_ahorro']));
    [$desc, $avisosAhorro] = descripcionConAhorro_($soloAhorro ? txt_($proy['descripcion'] ?? '') : $desc, txt_($proy['descripcion'] ?? ''), $p);
  }
  $cambios = ['descripcion' => $desc, 'modificado' => ahora_(), 'modificado_por' => $u['id']];
  if (txt_($p['notas'] ?? '') !== '') $cambios['notas'] = txt_($p['notas']);
  $proy = actualizar_('PROYECTOS', $proy['id'], $cambios);
  registrar_($u, 'guardar_proyecto', 'PROYECTOS', $proy['id'], $v['cliente']['nombre']);
  $proy = revisarCola_($proy, $v['cliente'], $u);
  $r = ['ok' => true, 'proyecto' => $proy];
  $ahorro = function_exists('ahorroProyecto_') ? ahorroProyecto_($proy) : null;
  if ($ahorro) $r['ahorro'] = $ahorro;
  if ($avisosAhorro) $r['ahorro_avisos'] = $avisosAhorro;
  return $r;
}

/** Sube una foto o un documento a la carpeta del cliente. */
function accSubirArchivo_(array $u, array $p): array {
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  if (function_exists('tiposDocRestringidos_') && !puedeDocTramite_($u) && isset(tiposDocRestringidos_()[normal_($p['tipo_doc'] ?? '')])) {
    return ['ok' => false, 'error' => 'Los documentos de trámites (CIE, CITE, registro, certificados…) solo los sube dirección.'];
  }
  $datos = txt_($p['datos'] ?? '');
  /* 01/12/2026: la dirección puede enlazar un archivo que ya está en el Drive de la empresa (p.drive_id), sin volver a subirlo. */
  $driveId = txt_($p['drive_id'] ?? '');
  if ($datos === '' && $driveId !== '') {
    exigir_($u, 'editarTodo');
    try { $dr = driveDescargar_($driveId); }
    catch (Throwable $e) { return ['ok' => false, 'error' => 'No he podido leer ese archivo de Drive.']; }
    $clase = in_array(normal_($p['clase'] ?? ''), CLASES_ARCHIVO, true) ? normal_($p['clase'] ?? '') : 'documento';
    if ($clase === 'proyecto') return ['ok' => false, 'error' => 'El proyecto se entrega con «entregarProyecto».'];
    $proy = proyectoDe_($v['cliente'], $u);
    $nombre = txt_($p['nombre'] ?? '') !== '' ? txt_($p['nombre']) : txt_($dr['nombre'] ?? 'archivo');
    $fila = insertar_('ARCHIVOS', [
      'cliente_id' => $v['cliente']['id'], 'proyecto_id' => $proy['id'], 'clase' => $clase, 'nombre' => $nombre,
      'archivo_id' => $driveId, 'mime' => txt_($dr['mime'] ?? '') ?: 'application/octet-stream',
      'bytes' => (int)floor(strlen(txt_($dr['base64'] ?? '')) * 3 / 4),
      'miniatura' => trozo_($p['miniatura'] ?? '', 0, TOPE_MINIATURA),
      'subido_por' => $u['id'], 'subido' => ahora_(), 'notas' => txt_($p['notas'] ?? ''),
      'tipo_doc' => tipoDocAlSubir_($p, ['clase' => $clase, 'nombre' => $nombre, 'notas' => txt_($p['notas'] ?? ''), 'mime' => txt_($dr['mime'] ?? '')], $u)]);
    registrar_($u, 'subir_archivo', 'ARCHIVOS', $fila['id'], $v['cliente']['nombre'] . ' · ' . $nombre . ' (Drive)');
    return ['ok' => true, 'archivo' => sinDatos_($fila), 'proyecto' => revisarCola_($proy, $v['cliente'], $u)];
  }
  if ($datos === '') return ['ok' => false, 'error' => 'No ha llegado el archivo.'];
  if (strlen($datos) > TOPE_SUBIDA_FICHA_MB * 1024 * 1024) {
    return ['ok' => false, 'error' => 'El archivo pasa de ' . (int)floor(TOPE_SUBIDA_FICHA_MB * 0.75) . ' MB.'];
  }
  $clase = in_array(normal_($p['clase'] ?? ''), CLASES_ARCHIVO, true) ? normal_($p['clase'] ?? '') : 'documento';
  if ($clase === 'proyecto') return ['ok' => false, 'error' => 'El proyecto lo sube la dirección.'];
  if ($clase === 'direccion' && (permisos_($u)['alcance'] ?? '') !== 'todo') {
    return ['ok' => false, 'error' => 'Los documentos de dirección solo los sube la dirección.'];
  }

  $proy = proyectoDe_($v['cliente'], $u);
  $carpetaId = carpetaDeProyecto_($proy, $v['cliente']);
  $nombre = txt_($p['nombre'] ?? '') !== '' ? txt_($p['nombre']) : ('archivo-' . hoyISO_());
  $mime = txt_($p['mime'] ?? '') !== '' ? txt_($p['mime']) : 'application/octet-stream';
  $archivo = driveSubir_($carpetaId, $nombre, $datos, $mime);

  $fila = insertar_('ARCHIVOS', [
    'cliente_id' => $v['cliente']['id'], 'proyecto_id' => $proy['id'], 'clase' => $clase, 'nombre' => $nombre,
    'archivo_id' => $archivo['id'] ?? '', 'mime' => $mime, 'bytes' => $archivo['bytes'] ?? 0,
    'miniatura' => trozo_($p['miniatura'] ?? '', 0, TOPE_MINIATURA),
    'subido_por' => $u['id'], 'subido' => ahora_(), 'notas' => txt_($p['notas'] ?? ''),
    'tipo_doc' => tipoDocAlSubir_($p, ['clase' => $clase, 'nombre' => $nombre, 'notas' => txt_($p['notas'] ?? ''), 'mime' => $mime], $u)]);
  registrar_($u, 'subir_archivo', 'ARCHIVOS', $fila['id'], $v['cliente']['nombre'] . ' · ' . $nombre);

  $proy = revisarCola_($proy, $v['cliente'], $u);
  return ['ok' => true, 'archivo' => sinDatos_($fila), 'proyecto' => $proy];
}

/** Devuelve el archivo en base64 para verlo o descargarlo. */
function accDescargarArchivo_(array $u, array $p): array {
  asegurarProyectos_();
  $a = buscar1_('ARCHIVOS', fn($x) => mismo_($x['id'], $p['id'] ?? ''));
  if (!$a || !veArchivo_($u, $a)) return ['ok' => false, 'error' => 'No existe ese archivo.'];
  $v = clienteVisible_($u, $a['cliente_id']);
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  try { $archivo = driveDescargar_(txt_($a['archivo_id'])); }
  catch (Throwable $e) { return ['ok' => false, 'error' => 'El archivo ya no está en el Drive de la empresa.']; }
  return ['ok' => true, 'nombre' => txt_($a['nombre']) !== '' ? txt_($a['nombre']) : ($archivo['nombre'] ?? ''),
          'mime' => $archivo['mime'] ?? '',
          'datos' => $archivo['base64'] ?? ''];
}

/** Quita un archivo: quien lo subió o la dirección. */
function accBorrarArchivo_(array $u, array $p): array {
  asegurarProyectos_();
  $a = buscar1_('ARCHIVOS', fn($x) => mismo_($x['id'], $p['id'] ?? ''));
  if (!$a || !veArchivo_($u, $a)) return ['ok' => false, 'error' => 'No existe ese archivo.'];
  $v = clienteVisible_($u, $a['cliente_id']);
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  if (!mismo_($a['subido_por'], $u['id']) && empty(permisos_($u)['editarTodo'])) {
    return ['ok' => false, 'error' => 'Ese archivo lo subió otra persona.'];
  }
  if (normal_($a['clase']) === 'proyecto' && empty(permisos_($u)['editarTodo'])) {
    return ['ok' => false, 'error' => 'El proyecto solo lo quita la dirección.'];
  }
  /* 01/12/2026: con drive_id dos filas pueden apuntar al mismo archivo del Drive; solo se borra del Drive si nadie más lo usa. */
  $compartido = txt_($a['archivo_id']) !== '' && buscar1_('ARCHIVOS', fn($x) => !mismo_($x['id'], $a['id']) && mismo_($x['archivo_id'] ?? '', $a['archivo_id']));
  if (!$compartido) { try { driveBorrar_(txt_($a['archivo_id'])); } catch (Throwable $e) {} }
  borrar_('ARCHIVOS', $a['id']);
  registrar_($u, 'borrar_archivo', 'ARCHIVOS', $a['id'], txt_($a['nombre']));
  return ['ok' => true];
}

/**
 * La vuelta: el Centro de Mando deja aquí el PDF del proyecto y el comercial
 * lo ve en la ficha. Solo dirección.
 */
function accEntregarProyecto_(array $u, array $p): array {
  exigir_($u, 'editarTodo');
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $datos = txt_($p['datos'] ?? '');
  /* 30/11/2026: también se puede entregar un PDF que ya está en el Drive de la empresa (p.drive_id). */
  if ($datos === '' && txt_($p['drive_id'] ?? '') !== '') {
    try {
      $dr = driveDescargar_(txt_($p['drive_id']));
      $datos = txt_($dr['base64'] ?? '');
      if (txt_($p['nombre'] ?? '') === '' && txt_($dr['nombre'] ?? '') !== '') $p['nombre'] = $dr['nombre'];
      if (txt_($p['mime'] ?? '') === '' && txt_($dr['mime'] ?? '') !== '') $p['mime'] = $dr['mime'];
    } catch (Throwable $e) { return ['ok' => false, 'error' => 'No he podido leer ese archivo de Drive.']; }
  }
  if ($datos === '') return ['ok' => false, 'error' => 'No ha llegado el PDF del proyecto.'];

  $proy = proyectoDe_($v['cliente'], $u);
  $carpetaId = carpetaDeProyecto_($proy, $v['cliente']);
  $nombre = txt_($p['nombre'] ?? '') !== '' ? txt_($p['nombre']) : ('Proyecto_' . txt_($v['cliente']['id']) . '.pdf');
  $mime = txt_($p['mime'] ?? '') !== '' ? txt_($p['mime']) : 'application/pdf';
  $archivo = driveSubir_($carpetaId, $nombre, $datos, $mime);

  /* Si ya había un proyecto entregado, el anterior se queda como histórico:
     no se borra nada, solo deja de ser el vigente. */
  $fila = insertar_('ARCHIVOS', [
    'cliente_id' => $v['cliente']['id'], 'proyecto_id' => $proy['id'], 'clase' => 'proyecto', 'nombre' => $nombre,
    'archivo_id' => $archivo['id'] ?? '', 'mime' => $mime, 'bytes' => $archivo['bytes'] ?? 0,
    'subido_por' => $u['id'], 'subido' => ahora_(), 'notas' => txt_($p['notas'] ?? '')]);

  $cambiosEntrega = ['estado' => 'entregado', 'entregado' => ahora_(),
    'entregado_por' => $u['id'], 'archivo_id' => $fila['id'], 'archivo_nombre' => $nombre];
  /* 27/12/2026 (sencillo.php): el ingeniero puede mandar `ahorro_anual`, `reduccion_pct` y `retorno_anios`;
     quedan en la descripción del proyecto, en el bloque ⟦Ahorro del proyecto⟧. Sin esos campos, nada cambia. */
  $avisosAhorro = [];
  if (function_exists('descripcionConAhorro_') && (isset($p['ahorro_anual']) || isset($p['reduccion_pct']) || isset($p['retorno_anios']) || !empty($p['borrar_ahorro']))) {
    $descAntes = txt_($proy['descripcion'] ?? '');
    [$descNueva, $avisosAhorro] = descripcionConAhorro_($descAntes, $descAntes, $p);
    if ($descNueva !== $descAntes) $cambiosEntrega['descripcion'] = $descNueva;
  }
  $proy = actualizar_('PROYECTOS', $proy['id'], $cambiosEntrega);
  registrar_($u, 'entregar_proyecto', 'PROYECTOS', $proy['id'], $v['cliente']['nombre'] . ' · ' . $nombre);
  avisarProyectoEntregado_($proy, $v['cliente']);
  $r = ['ok' => true, 'proyecto' => $proy, 'archivo' => sinDatos_($fila)];
  $ahorro = function_exists('ahorroProyecto_') ? ahorroProyecto_($proy) : null;
  if ($ahorro) $r['ahorro'] = $ahorro;
  if ($avisosAhorro) $r['ahorro_avisos'] = $avisosAhorro;
  return $r;
}

/**
 * Cambia el estado a mano (ponerlo «en curso», o pararlo porque faltan
 * datos). Solo dirección, que es quien monta los proyectos.
 *
 * Con estado "faltan_datos" se manda además «faltan»: la lista corta de lo
 * que hace falta para poder sacarlo (una frase por cosa, o un array). Eso
 * es justo lo que ve el comercial en su panel y en la ficha del cliente.
 */
function accEstadoProyecto_(array $u, array $p): array {
  exigir_($u, 'editarTodo');
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $estados = ['borrador', 'pedido', 'en_curso', 'faltan_datos', 'entregado', 'enviado', 'cancelado'];
  $estado = normal_($p['estado'] ?? '');
  if (!in_array($estado, $estados, true)) return ['ok' => false, 'error' => 'Ese estado no existe.'];

  $faltanLista = is_array($p['faltan'] ?? null) ? $p['faltan'] : [$p['faltan'] ?? ''];
  $faltan = implode(' · ', array_values(array_filter(array_map(fn($x) => txt_($x), $faltanLista), fn($x) => $x !== '')));
  if ($estado === 'faltan_datos' && $faltan === '') {
    return ['ok' => false, 'error' => 'Di qué falta para poder sacar el proyecto.'];
  }

  $proy = proyectoDe_($v['cliente'], $u);
  $r = actualizar_('PROYECTOS', $proy['id'], ['estado' => $estado,
    'faltan' => $estado === 'faltan_datos' ? trozo_($faltan, 0, 500) : '',
    'modificado' => ahora_(), 'modificado_por' => $u['id']]);
  registrar_($u, 'estado_proyecto', 'PROYECTOS', $proy['id'], $estado . ($faltan !== '' ? ': ' . $faltan : ''));
  if ($estado === 'faltan_datos') avisarFaltanDatos_($r, $v['cliente'], $faltan);
  return ['ok' => true, 'proyecto' => $r];
}

/**
 * «Enviado al cliente»: el comercial dice que ya le ha mandado el proyecto.
 * Esto NO manda nada a nadie; solo deja constancia de cuándo y quién, y el
 * proyecto sale de «listos para enviar». Lo puede marcar el comercial del
 * cliente y la dirección; nadie más (ni captadores ni otros comerciales).
 *
 * Con deshacer: true, se vuelve a «no enviado» (por si se pulsó sin querer o
 * aún no le ha llegado). 23/11/2026, Nando: «el comercial indicarlo con un
 * botón si está enviado o no»: lo puede deshacer el comercial del cliente y
 * la dirección.
 *
 * Se puede marcar si el proyecto está hecho (lo entregó el ingeniero) o si en
 * la ficha hay un PDF de proyecto subido.
 *
 * Y la regla de la casa: a la semana de mandar una propuesta, se llama.
 * Se apunta un seguimiento con ese próximo paso a 7 días, salvo que el
 * cliente ya tenga uno pendiente antes (de hoy a 7 días): ese se respeta.
 */
function accEnviadoProyecto_(array $u, array $p): array {
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $cli = $v['cliente'];
  $per = permisos_($u);
  $suyo = esComercialDe_($u, $cli);
  if (empty($per['editarTodo']) && !(esComercial_($u) && $suyo)) {
    return ['ok' => false, 'error' => 'Solo el comercial del cliente o la dirección pueden marcarlo.'];
  }
  $proy = proyectoDe_($cli, $u);
  $estado = normal_($proy['estado']);
  $hayPdf = count(array_filter(archivosDe_($cli['id']), fn($a) => normal_($a['clase'] ?? '') === 'proyecto')) > 0;
  $capsEnviadas = array_values(array_filter(leer_('CAPTACIONES'), fn($k) => mismo_($k['cliente_id'], $cli['id']) && txt_($k['proyecto_enviado'] ?? '') !== ''));

  if (!empty($p['deshacer'])) {
    if ($estado !== 'enviado' && !count($capsEnviadas)) return ['ok' => true, 'proyecto' => $proy, 'ya' => true];
    $vuelve = ($hayPdf || txt_($proy['entregado'] ?? '') !== '') ? 'entregado' : ($estado === 'enviado' ? 'entregado' : $estado);
    $r = actualizar_('PROYECTOS', $proy['id'], ['estado' => $vuelve, 'enviado' => '', 'enviado_por' => '',
      'modificado' => ahora_(), 'modificado_por' => $u['id']]);
    foreach ($capsEnviadas as $k) actualizar_('CAPTACIONES', $k['id'], ['proyecto_enviado' => '']);
    registrar_($u, 'proyecto_no_enviado', 'PROYECTOS', $proy['id'], etiquetaCliente_($cli));
    insertar_('SEGUIMIENTO', ['cliente_id' => $cli['id'], 'operacion_id' => '', 'usuario_id' => $u['id'], 'fecha' => hoyISO_(), 'canal' => 'otro',
      'nota' => 'Proyecto marcado como NO enviado al cliente.', 'proximo_paso' => '', 'proxima_fecha' => '', 'estado_resultante' => '',
      'origen' => 'proyecto_enviado', 'creado' => ahora_()]);
    return ['ok' => true, 'proyecto' => $r];
  }

  if ($estado === 'enviado') return ['ok' => true, 'proyecto' => $proy, 'ya' => true];
  if ($estado !== 'entregado' && !$hayPdf) {
    return ['ok' => false, 'error' => 'El proyecto todavía no está hecho: no se puede marcar como enviado.'];
  }
  $r = actualizar_('PROYECTOS', $proy['id'], ['estado' => 'enviado', 'enviado' => ahora_(), 'enviado_por' => $u['id'],
    'modificado' => ahora_(), 'modificado_por' => $u['id']]);
  registrar_($u, 'proyecto_enviado', 'PROYECTOS', $proy['id'], etiquetaCliente_($cli));
  /* Que en «Mis visitas» salga igual: la última visita del cliente queda como «enviado». */
  $caps = array_values(array_filter(leer_('CAPTACIONES'), fn($k) => mismo_($k['cliente_id'], $cli['id']) && normal_($k['resultado'] ?? '') !== 'cancelada'));
  usort($caps, fn($a, $b) => strcmp(txt_($b['fecha']) ?: txt_($b['creado']), txt_($a['fecha']) ?: txt_($a['creado'])));
  if ($caps && txt_($caps[0]['proyecto_enviado'] ?? '') === '') actualizar_('CAPTACIONES', $caps[0]['id'], ['proyecto_enviado' => ahora_()]);
  if (in_array(normal_($cli['estado'] ?? ''), ['', 'nuevo', 'captado', 'cita', 'sentada'], true)) {
    actualizar_('CLIENTES', $cli['id'], ['estado' => 'propuesta', 'modificado' => ahora_(), 'modificado_por' => $u['id']]);
    $cli['estado'] = 'propuesta';
  }

  /* El recordatorio de llamar a la semana. */
  $llamada = ''; $yaTenia = '';
  try {
    $dentro7 = sumarDias_(hoyISO_(), 7);
    $hay = trozo_($cli['proxima_fecha'] ?? '', 0, 10);
    $antes = $hay !== '' && $hay >= hoyISO_() && $hay <= $dentro7;
    /* 30/11/2026: si el cliente ya ha firmado, no se le apunta «seguimiento de la propuesta». */
    $yaFirmado = in_array(normal_($cli['estado'] ?? ''), ['ganado'], true);
    if ($yaFirmado) {
      $yaTenia = 'firmado';
    } elseif (!$antes) {
      insertar_('SEGUIMIENTO', ['cliente_id' => $cli['id'], 'operacion_id' => '', 'usuario_id' => $u['id'],
        'fecha' => hoyISO_(), 'canal' => 'email', 'nota' => 'Proyecto enviado al cliente (marcado en el CRM).',
        'proximo_paso' => 'Llamar: seguimiento de la propuesta', 'proxima_fecha' => $dentro7,
        'estado_resultante' => '', 'origen' => 'proyecto_enviado', 'creado' => ahora_()]);
      actualizar_('CLIENTES', $cli['id'], ['proxima_accion' => 'Llamar: seguimiento de la propuesta',
        'proxima_fecha' => $dentro7, 'modificado' => ahora_(), 'modificado_por' => $u['id']]);
      $llamada = $dentro7;
    } else {
      $yaTenia = $hay;
    }
  } catch (Throwable $e) { /* el recordatorio es un extra: el enviado queda igual */ }
  return ['ok' => true, 'proyecto' => $r, 'llamada' => $llamada, 'proximo_ya' => $yaTenia];
}

/* Los clientes se nombran siempre «dirección · nombre». */
function etiquetaCliente_(array $cli): string {
  $partes = array_values(array_filter([txt_($cli['direccion'] ?? ''), txt_($cli['nombre'] ?? '')], fn($s) => $s !== ''));
  $s = implode(' · ', $partes);
  return $s !== '' ? $s : txt_($cli['id'] ?? '');
}

/** Aviso por correo al comercial del cliente cuando el proyecto se para. */
function avisarFaltanDatos_(array $proy, array $cli, string $faltan): void {
  $usuarios = indexar_(leer_('USUARIOS'));
  $comercial = $usuarios[txt_($cli['comercial_id'] ?? '')] ?? [];
  $destino = implode(',', array_values(array_filter([txt_($comercial['email'] ?? ''), correoDeAvisos_()], fn($s) => $s !== '')));
  if ($destino === '') return;
  $html =
    '<div style="font-family:Arial,Helvetica,sans-serif;background:#f4f6f3;padding:22px">' .
    '<div style="max-width:620px;margin:auto;background:#fff;border:1px solid #e3e7e0;border-radius:10px">' .
    '<div style="padding:16px 22px;background:#242422;color:#B4FA1E;font-weight:700">' .
    'Falta algo para sacar el proyecto · ' . txt_($cli['nombre']) . '</div>' .
    '<div style="padding:18px 22px;color:#17191c;font-size:13.5px;line-height:1.5">' .
    '<p style="margin:0 0 10px"><b>' . txt_($cli['nombre']) . '</b><br>' .
    txt_($cli['direccion']) . (txt_($cli['municipio']) !== '' ? ', ' . txt_($cli['municipio']) : '') . '</p>' .
    '<p style="margin:0 0 6px"><b>Qué falta:</b></p><ul style="margin:0 0 12px;padding-left:18px">' .
    implode('', array_map(fn($x) => '<li>' . $x . '</li>', partir_($faltan, ' · '))) . '</ul>' .
    '<p style="margin:0">En cuanto lo subas a la pestaña Proyecto del cliente, vuelve solo a la cola.</p>' .
    '</div></div></div>';
  try {
    correo_(['to' => $destino, 'subject' => 'Proyecto parado: falta algo · ' . txt_($cli['nombre']),
             'htmlBody' => $html]);
  } catch (Throwable $e) { /* si el correo falla, el panel lo sigue enseñando igual */ }
}

/** La cola para el Centro de Mando: lo que está pedido y sin entregar. */
/**
 * La cola de proyectos. La dirección la ve entera; un comercial, solo la de
 * sus clientes; los captadores no la ven. Sin estado, devuelve los pedidos y
 * los que están en preparación; con estado "entregado", los que ya tienen el
 * PDF y están listos para enviar al cliente; con "faltan_datos", los que
 * están parados esperando algo del comercial.
 */
function accProyectosPendientes_(array $u, array $p): array {
  $per = permisos_($u);
  /* El captador también ve los proyectos ya enviados de los clientes que
     ha captado, para poder descargarlos (orden de Nando, 30/10/2026). */
  $esCaptador = ($per['alcance'] ?? '') === 'captador';
  if (($per['alcance'] ?? '') !== 'todo' && ($u['rol'] ?? '') !== 'comercial' && !$esCaptador) {
    return ['ok' => true, 'proyectos' => []];
  }
  asegurarProyectos_();
  $clientes = [];
  foreach (leer_('CLIENTES') as $c) $clientes[txt_($c['id'])] = $c;
  $usuarios = [];
  foreach (leer_('USUARIOS') as $x) $usuarios[txt_($x['id'])] = txt_($x['nombre']);
  $archivos = leer_('ARCHIVOS');
  $quiero = $esCaptador ? ['enviado']
    : (txt_($p['estado'] ?? '') !== '' ? [normal_($p['estado'])] : ['pedido', 'en_curso']);
  /* Con «dias», solo los enviados en esos últimos días (lo que mira la
     dirección para ver quién ha mandado qué). */
  $desdeEnvio = num_($p['dias'] ?? 0) > 0 ? sumarDias_(hoyISO_(), -num_($p['dias'])) : '';
  $lista = array_values(array_filter(leer_('PROYECTOS'), function ($x) use ($quiero, $desdeEnvio, $clientes, $per, $esCaptador, $u) {
    if (!in_array(normal_($x['estado']), $quiero, true)) return false;
    /* «Listos para enviar»: fuera los que ya están marcados como enviados en una visita (23/11/2026). */
    if (normal_($x['estado']) === 'entregado' && function_exists('marcasCliente_') && !empty(marcasCliente_(txt_($x['cliente_id']))['enviado'])) return false;
    if ($desdeEnvio !== '' && trozo_($x['enviado'], 0, 10) < $desdeEnvio) return false;
    $c = $clientes[txt_($x['cliente_id'])] ?? null;
    if (!$c) return false;
    if (($per['alcance'] ?? '') === 'todo') return true;
    return $esCaptador ? mismo_($c['captador_id'], $u['id']) : esComercialDe_($u, $c);
  }));
  $lista = array_map(function ($x) use ($clientes, $usuarios, $archivos, $u) {
    $c = $clientes[txt_($x['cliente_id'])] ?? [];
    $pdfs = array_values(array_filter($archivos, fn($a) => mismo_($a['cliente_id'], $x['cliente_id']) && normal_($a['clase']) === 'proyecto'));
    $pdfs = ordenar_($pdfs, fn($a, $b) => comparar_(txt_($b['subido']), txt_($a['subido'])));
    $pdf = $pdfs[0] ?? null;
    $suyos = array_values(array_filter($archivos, fn($a) => mismo_($a['cliente_id'], $x['cliente_id']) && veArchivo_($u, $a)));
    $cuenta = fn($clase) => count(array_filter($suyos, fn($a) => normal_($a['clase']) === $clase));
    $modificado = txt_($x['modificado']) !== '' ? txt_($x['modificado']) : (txt_($x['pedido']) !== '' ? txt_($x['pedido']) : txt_($x['creado']));
    return ['id' => $x['id'], 'cliente_id' => $x['cliente_id'], 'cliente' => txt_($c['nombre'] ?? ''),
            'direccion' => txt_($c['direccion'] ?? ''), 'municipio' => txt_($c['municipio'] ?? ''),
            'telefono' => txt_($c['telefono'] ?? ''), 'email' => txt_($c['email'] ?? ''),
            'comercial' => $usuarios[txt_($c['comercial_id'] ?? '')] ?? '',
            'descripcion' => txt_($x['descripcion']), 'estado' => txt_($x['estado']), 'pedido' => txt_($x['pedido']),
            'entregado' => txt_($x['entregado']), 'faltan' => txt_($x['faltan']),
            'enviado' => txt_($x['enviado']), 'enviado_por' => $usuarios[txt_($x['enviado_por'])] ?? '',
            'modificado' => $modificado,
            'archivo_id' => $pdf ? $pdf['id'] : '', 'archivo_nombre' => $pdf ? txt_($pdf['nombre']) : '',
            'fotos' => $cuenta('foto'),
            'documentos' => $cuenta('documento'),
            'facturas_luz' => $cuenta('factura_luz'),
            'facturas_gas' => $cuenta('factura_gas'),
            'archivos' => array_values(array_map(fn($a) => ['id' => $a['id'], 'clase' => $a['clase'], 'nombre' => $a['nombre']],
                             array_filter($suyos, fn($a) => normal_($a['clase']) !== 'proyecto')))];
  }, $lista);
  /* Los listos para enviar, el más reciente primero; la cola, el más viejo. */
  $lista = ordenar_($lista, function ($a, $b) {
    if (normal_($a['estado']) === 'enviado') return comparar_(txt_($b['enviado']), txt_($a['enviado']));
    return normal_($a['estado']) === 'entregado'
      ? comparar_(txt_($b['entregado']), txt_($a['entregado']))
      : comparar_(txt_($a['pedido']), txt_($b['pedido']));
  });
  return ['ok' => true, 'proyectos' => $lista];
}

/* ---------- cotizaciones (09/11/2026) ----------
   Cada «Guardar» del cotizador es una versión nueva (v1, v2…). La última
   se copia en la descripción del proyecto, entre dos marcas, para que el
   ingeniero la tenga en cuenta al hacer la propuesta. No se guardan costes
   ni márgenes: solo equipos, precios de tarifa y total. */
function accCotizaciones_(array $u, array $p): array {
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $l = array_values(array_filter(leer_('COTIZACIONES'), fn($x) => mismo_($x['cliente_id'], $v['cliente']['id'])));
  $nombres = [];
  foreach (leer_('USUARIOS') as $x) $nombres[txt_($x['id'])] = txt_($x['nombre']);
  $l = array_map(function ($x) use ($nombres) { $x['datos'] = json_decode(txt_($x['datos']), true) ?: [];
    $x['quien'] = $nombres[txt_($x['creado_por'])] ?? ''; return $x; }, $l);
  usort($l, fn($a, $b) => num_($b['version']) <=> num_($a['version']));
  return ['ok' => true, 'cotizaciones' => $l];
}

function accGuardarCotizacion_(array $u, array $p): array {
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  if (normal_($u['rol'] ?? '') === 'captador') return ['ok' => false, 'error' => 'El cotizador es solo para comerciales y dirección.'];
  $cli = $v['cliente'];
  $prev = array_filter(leer_('COTIZACIONES'), fn($x) => mismo_($x['cliente_id'], $cli['id']));
  $n = 1; foreach ($prev as $x) $n = max($n, (int)num_($x['version']) + 1);
  $datos = is_array($p['datos'] ?? null) ? $p['datos'] : [];
  foreach (['coste', 'margen', 'margen_pct', 'margenObj'] as $k) unset($datos[$k]);
  $resumen = trozo_(txt_($p['resumen'] ?? ''), 0, 3000);
  $c = insertar_('COTIZACIONES', ['cliente_id' => $cli['id'], 'version' => $n, 'datos' => json_encode($datos, JSON_UNESCAPED_UNICODE),
    'total' => num_($p['total'] ?? 0), 'resumen' => $resumen, 'creado' => ahora_(), 'creado_por' => $u['id']]);
  registrar_($u, 'guardar_cotizacion', 'COTIZACIONES', $c['id'], etiquetaCliente_($cli) . ' · v' . $n);
  // la última versión, dentro de la descripción del proyecto
  try {
    $proy = proyectoDe_($cli, $u);
    $bloque = '⟦Cotización v' . $n . ' · ' . substr(ahora_(), 0, 10) . "⟧\n" . $resumen . "\n⟦fin cotización⟧";
    $desc = txt_($proy['descripcion'] ?? '');
    $desc = preg_match('/⟦Cotización v.*?⟦fin cotización⟧/su', $desc)
      ? preg_replace('/⟦Cotización v.*?⟦fin cotización⟧/su', str_replace(['\\', '$'], ['\\\\', '\\$'], $bloque), $desc)
      : trim($desc . "\n\n" . $bloque);
    actualizar_('PROYECTOS', $proy['id'], ['descripcion' => $desc, 'modificado' => ahora_(), 'modificado_por' => $u['id']]);
  } catch (Throwable $e) { /* la cotización ya está guardada */ }
  $c['datos'] = $datos;
  return ['ok' => true, 'cotizacion' => $c];
}

/* ---------- fichas técnicas de producto (09/11/2026) ----------
   El comercial descarga desde el cotizador la ficha técnica del producto
   propuesto. Los PDF están en el Drive de la empresa; la lista se puede
   cambiar en Ajustes con la clave «fichas_tecnicas» (JSON clave → id). */
const FICHAS_TECNICAS = [
  'kit_625' => ['1CTVF0frz8MLgM5th8QBGuIAdyXlLJ1xW', 'Kit SolaX X1-VAST + Hanersun 625 W + batería.pdf'],
  'panel_625' => ['1mIhFwUZfivXWFfxGS6QJUCN3GfSJc8MG', 'Panel Hanersun HN21N-66HT.pdf'],
  'panel_590' => ['1hrC-VFtns5RliJDQXLx9bh7GTLx3-Wwu', 'Paneles Risen.pdf'],
  'kit_590' => ['1aGrpa8zc99oAwplm0p3d0d_QYRqlxAtj', 'Kit SolaX X1 + Risen 590 W.pdf'],
  'inv_x1' => ['1hzuvIAf3AwVJqT8h6M3qbncPLbk__w8a', 'Inversor SolaX X1 Hybrid G4.pdf'],
  'inv_x3' => ['1bYq630q9vq5mDYX_b3HwIIfk_LRG6GKi', 'Inversor SolaX X3 Hybrid G4.pdf'],
  'aero_domusa' => ['1iSFw50znj3nDgRvVzGYge5nOlXoPUVAm', 'Aerotermia Domusa Dual Clima.pdf'],
  'inv_deye' => ['1nMXjmm0J-nVBkySg68mSn-a8vMe8QlQt', 'Inversor Deye SUN 7,6-12K.pdf']
];
function accFichaTecnica_(array $u, array $p): array {
  /* 21/11/2026: los captadores llevan a sus clientes de principio a fin; también ven los manuales. */
  $lista = FICHAS_TECNICAS;
  $extra = json_decode(txt_(config_()['fichas_tecnicas'] ?? ''), true);
  if (is_array($extra)) foreach ($extra as $k => $v) $lista[$k] = is_array($v) ? $v : [$v, $k . '.pdf'];
  $k = txt_($p['clave'] ?? '');
  if (!isset($lista[$k])) return ['ok' => false, 'error' => 'No hay ficha técnica para ese producto.'];
  try { $a = driveDescargar_($lista[$k][0]); }
  catch (Throwable $e) { return ['ok' => false, 'error' => 'La ficha técnica ya no está en el Drive de la empresa.']; }
  return ['ok' => true, 'nombre' => $lista[$k][1], 'mime' => 'application/pdf', 'datos' => $a['base64'] ?? ''];
}

/* ---------- la instalación del cliente, de un vistazo (21/11/2026) ----------
   Para la ficha de cliente de todo el equipo (también captadores, que llevan a
   sus clientes de principio a fin): en qué fase está, quién instala y cuándo,
   el último proyecto, fotos, manuales y documentación, CAE/WIXER e incidencias.
   Sin nada de dinero de la empresa (costes, márgenes, cobros, facturas). */
function accInstalacionCliente_(array $u, array $p): array {
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $cli = $v['cliente'];
  $cuentas = indexar_(leer_('PORTAL_CUENTAS'));
  $nombreContrata = fn($id) => txt_(($cuentas[txt_($id)] ?? [])['empresa'] ?? '') ?: txt_(($cuentas[txt_($id)] ?? [])['nombre'] ?? '');
  $obras = array_map(fn($o) => ['id' => $o['id'], 'operacion_id' => txt_($o['operacion_id']), 'especialidad' => txt_($o['especialidad']),
      'estado' => txt_($o['estado']), 'fecha_prevista' => txt_($o['fecha_prevista']), 'llegada' => txt_($o['llegada']),
      'terminada' => txt_($o['terminada']), 'progreso' => num_($o['progreso']), 'instalador' => $nombreContrata($o['contrata_id'])],
    filtrar_('OBRAS', fn($o) => mismo_($o['cliente_id'], $cli['id'])));
  $visitas = array_map(fn($x) => ['fecha' => txt_($x['fecha']), 'hora' => txt_($x['hora']), 'tipo' => txt_($x['tipo']),
      'estado' => txt_($x['estado']), 'hecha' => txt_($x['hecha']), 'instalador' => $nombreContrata($x['contrata_id'])],
    filtrar_('VISITAS_INSTALADOR', fn($x) => mismo_($x['cliente_id'], $cli['id'])));
  usort($visitas, fn($a, $b) => strcmp($a['fecha'], $b['fecha']));
  $proy = buscar1_('PROYECTOS', fn($x) => mismo_($x['cliente_id'], $cli['id']));
  $archivos = array_map('sinDatos_', array_values(array_filter(archivosDe_($cli['id']), fn($a) => veArchivo_($u, $a))));
  usort($archivos, fn($a, $b) => strcmp(txt_($b['subido']), txt_($a['subido'])));
  $grupo = function ($a) {
    $c = normal_($a['clase']);
    if (in_array($c, ['foto', 'obra_foto', 'foto_antes'], true) || strpos(txt_($a['mime']), 'image/') === 0) return 'fotos';
    if ($c === 'proyecto') return 'proyectos';
    if (in_array($c, ['manual', 'garantia', 'certificado', 'legalizacion'], true)) return 'manuales';
    return 'documentos';
  };
  $porGrupo = ['fotos' => [], 'proyectos' => [], 'manuales' => [], 'documentos' => []];
  foreach ($archivos as $a) $porGrupo[$grupo($a)][] = $a;
  /* CAE (Novawatt) y cambio de compañía (WIXER): son parte del cliente (Nando, 21/11/2026).
     Se cogen por cliente o, si el expediente no está enlazado, por la misma calle y número. */
  $claveDir = fn($d) => preg_replace('/\b(c|calle|av|avda|avenida|de|del|la|las|los|el|pza|plaza|paseo|camino|urb)\b/', ' ', preg_replace('/[^a-z0-9 ]/', ' ', normal_(preg_replace('/,.*$/', '', txt_($d)))));
  $miDir = trim(preg_replace('/\s+/', ' ', $claveDir($cli['direccion'])));
  $nombresEstado = ['documentacion' => 'Recogiendo documentación', 'completo' => 'Documentación completa', 'presentado' => 'Presentado a Novawatt',
    'cobrado' => 'Terminado', 'cancelado' => 'Cancelado', 'pendiente' => 'Pendiente de solicitar', 'solicitado' => 'Solicitado',
    'pte_facturar' => 'Hecho · pendiente de facturar', 'finalizado' => 'Terminado'];
  $tramites = [];
  foreach (leer_('TRAMITES') as $t) {
    $suyo = mismo_($t['cliente_id'], $cli['id']);
    if (!$suyo && txt_($t['cliente_id']) === '' && $miDir !== '' && trim(preg_replace('/\s+/', ' ', $claveDir($t['direccion']))) === $miDir) $suyo = true;
    if (!$suyo) continue;
    $d = json_decode(txt_($t['datos']), true) ?: [];
    $ch = json_decode(txt_($t['checklist']), true) ?: [];
    $hechos = is_array($ch) ? count(array_filter($ch)) : 0;
    $tipo = normal_($t['tipo']) === 'wixer' ? 'wixer' : 'cae';
    $tramites[] = ['id' => txt_($t['id']), 'tipo' => $tipo, 'numero' => txt_($t['numero']), 'estado' => txt_($t['estado']),
      'estado_nombre' => $nombresEstado[normal_($t['estado'])] ?? txt_($t['estado']), 'progreso' => num_($t['progreso']), 'producto' => txt_($t['producto']),
      'documentos' => $tipo === 'cae' ? $hechos . ' de ' . count(DOCS_CAE) : '',
      'detalle' => $tipo === 'wixer' ? trim(txt_($d['compania_actual'] ?? '') . (txt_($d['compania_nueva'] ?? '') !== '' ? ' → ' . txt_($d['compania_nueva']) : '') . (txt_($d['tarifa'] ?? '') !== '' ? ' · ' . txt_($d['tarifa']) : ''))
        : (txt_($d['fecha_financiacion'] ?? '') !== '' ? 'Financiación ' . txt_($d['fecha_financiacion']) : ''),
      'puede_abrir' => function_exists('tiposVisiblesTra_') && in_array($tipo, tiposVisiblesTra_($u), true)];
  }
  $incid = array_map(fn($i) => ['titulo' => txt_($i['titulo']), 'estado' => txt_($i['estado']), 'fecha' => txt_($i['fecha'])],
    filtrar_('INCIDENCIAS', fn($i) => mismo_($i['cliente_id'], $cli['id']) && !in_array(normal_($i['estado']), ['resuelta', 'cerrada'], true)));
  /* manuales de los equipos que lleva (fichas técnicas de la empresa) */
  $fichas = [];
  foreach (filtrar_('OPERACIONES', fn($o) => mismo_($o['cliente_id'], $cli['id']) && normal_($o['estado']) !== 'cancelada') as $o) {
    $t = normal_(implode(' ', [$o['panel_modelo'], $o['panel_wp'], $o['inversor_modelo'], $o['bateria_modelo'], $o['aero_modelo']]));
    if (preg_match('/hanersun|625/', $t)) $fichas['panel_625'] = 1;
    if (preg_match('/risen|590/', $t)) $fichas['panel_590'] = 1;
    if (preg_match('/x1/', $t)) $fichas['inv_x1'] = 1;
    if (preg_match('/x3/', $t)) $fichas['inv_x3'] = 1;
    if (preg_match('/deye/', $t)) $fichas['inv_deye'] = 1;
    if (preg_match('/domusa/', $t)) $fichas['aero_domusa'] = 1;
  }
  $lista = FICHAS_TECNICAS;
  $r = ['ok' => true, 'obras' => $obras, 'visitas' => $visitas,
    'proyecto' => $proy ? ['estado' => txt_($proy['estado']), 'pedido' => txt_($proy['pedido']), 'entregado' => txt_($proy['entregado']), 'enviado' => txt_($proy['enviado']), 'faltan' => txt_($proy['faltan'])] : null,
    'archivos' => $porGrupo, 'tramites' => $tramites, 'incidencias' => $incid,
    'fichas' => array_map(fn($k) => ['clave' => $k, 'nombre' => $lista[$k][1] ?? $k], array_keys($fichas))];
  /* 27/12/2026: el ahorro del cliente para el modo visita (sencillo.php). Sin cifras no se manda el campo. */
  $ahorro = function_exists('ahorroProyecto_') ? ahorroProyecto_($proy) : null;
  if ($ahorro) $r['ahorro'] = $ahorro;
  return $r;
}


/**
 * Proyectos hechos y sin enviar al cliente, de todos los comerciales (23/11/2026, Nando).
 * Solo para SIN_ENVIAR_USUARIOS (Nando y superadmin), por separado de lo de cada comercial.
 * Hecho = el ingeniero lo entregó o hay un PDF de proyecto en la ficha. Sin enviar = el
 * proyecto no está «enviado» y ninguna visita lo tiene marcado. Fuera los ganados y los KO.
 */
function accProyectosSinEnviar_(array $u, array $p): array {
  if (empty(permisos_($u)['sinenviar'])) return ['ok' => false, 'error' => 'Este listado es solo de Nando y del superadmin.'];
  asegurarProyectos_();
  $usuarios = leer_('USUARIOS');
  $proys = [];
  foreach (leer_('PROYECTOS') as $x) $proys[txt_($x['cliente_id'])] = $x;
  $pdfs = [];
  foreach (leer_('ARCHIVOS') as $a) {
    if (normal_($a['clase'] ?? '') !== 'proyecto') continue;
    $k = txt_($a['cliente_id']);
    if (!isset($pdfs[$k]) || txt_($a['subido']) > txt_($pdfs[$k]['subido'])) $pdfs[$k] = $a;
  }
  $enviadas = [];
  foreach (leer_('CAPTACIONES') as $k) if (txt_($k['proyecto_enviado'] ?? '') !== '') $enviadas[txt_($k['cliente_id'])] = 1;
  $hoy = hoyISO_(); $l = [];
  foreach (leer_('CLIENTES') as $c) {
    $id = txt_($c['id']);
    if (in_array(normal_($c['estado']), ['ganado', 'ko', 'perdido'], true)) continue;
    $pr = $proys[$id] ?? null; $pdf = $pdfs[$id] ?? null;
    $est = $pr ? normal_($pr['estado']) : '';
    if ($est === 'enviado' || isset($enviadas[$id])) continue;
    if ($est !== 'entregado' && !$pdf) continue;
    $hecho = substr(txt_($pr['entregado'] ?? '') ?: txt_($pdf['subido'] ?? '') ?: txt_($pr['modificado'] ?? ''), 0, 10);
    $l[] = ['cliente_id' => $id, 'direccion' => txt_($c['direccion']), 'nombre' => txt_($c['nombre']), 'municipio' => txt_($c['municipio']),
      'telefono' => txt_($c['telefono']), 'estado' => txt_($c['estado']),
      'comercial_id' => txt_($c['comercial_id']), 'comercial' => nombreUsuario_(txt_($c['comercial_id']), $usuarios),
      'captador' => nombreUsuario_(txt_($c['captador_id']), $usuarios),
      'hecho' => $hecho, 'dias' => $hecho !== '' ? max(0, (int)round((strtotime($hoy) - strtotime($hecho)) / 86400)) : null,
      'puede_marcar' => !empty(permisos_($u)['editarTodo']) || esComercialDe_($u, $c)];
  }
  usort($l, fn($a, $b) => strcmp($a['hecho'] ?: '9999', $b['hecho'] ?: '9999'));
  return ['ok' => true, 'proyectos' => $l];
}
