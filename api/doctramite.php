<?php
/**
 * doctramite.php — Documentación de trámites de cada cliente (03/12/2026, Nando).
 *
 * «Si falta el CIE, CITE o cualquier otro documento que necesitemos de forma normal, indícalo
 *  como que falta en el CRM. Se encarga de esto Rubén. Tiene que haber un apartado en la ficha
 *  de cliente para cada uno de estos trámites y que Rubén pueda subir el archivo. También le
 *  tiene que indicar de forma muy clara lo que falta. Esto solo lo puede subir dirección o bien
 *  meterse solo desde el correo o el WhatsApp.»
 *
 * - La lista sale de lo que lleva la venta (FV, aerotermia o las dos) y de la fase: lo de la firma
 *   se pide en cuanto se firma; lo legal (CIE, CITE, registro…), en cuanto está instalada.
 * - Un documento «está» si hay un archivo de ese tipo (tipo_doc, ver proyectos.php) en el cliente.
 * - Los de trámite solo cuentan si los ha subido o marcado dirección (alcance «todo»: Rubén, Nando,
 *   superadmin) o el agente que guarda lo que llega por correo y WhatsApp. Nadie más puede subirlos
 *   ni marcarlos (proyectos.php lo bloquea).
 * - Los del cliente (DNI, aceptación, factura eléctrica, financiación) los sube quien lleva al cliente.
 */

require_once __DIR__ . '/base.php';

/* clave => [tipo_doc, nombre, para (ambos|fv|aero|financiado), desde (firmada|instalada), mínimo, grupo, icono] */
const DOCS_TRAMITE = [
  'dni'          => ['dni', 'DNI / NIE del titular', 'ambos', 'firmada', 1, 'cliente', '🪪'],
  'aceptacion'   => ['proyecto_firmado', 'Proyecto firmado (aceptación)', 'ambos', 'firmada', 1, 'cliente', '✍️'],
  /* 04/12/2026 (Nando): «en documentos cámbiame el IBI por subir factura eléctrica». */
  'factura_luz'  => ['factura_luz', 'Factura eléctrica', 'ambos', 'firmada', 1, 'cliente', '💡'],
  'financiacion' => ['financiacion', 'Contrato de financiación', 'financiado', 'firmada', 1, 'cliente', '🏦'],
  'cee_antes'    => ['certificado_energetico', 'Certificado energético (antes)', 'ambos', 'firmada', 1, 'tramite', '📊'],
  /* 27/12/2026 (Nando): IBI e ICIO como trámites; los gestiona Zero Wattios en casi todas las instalaciones residenciales.
     Los dos son bonificaciones municipales por energía SOLAR (Ley de Haciendas Locales: art. 103.2.b, ICIO hasta el 95 %;
     art. 74.5, IBI hasta el 50 %), así que van con la fotovoltaica y no con la aerotermia sola.
     - ICIO: se liquida con la licencia o declaración responsable de la obra, antes de instalar → se pide desde la firma.
     - IBI: se solicita con la instalación terminada y legalizada (CIE, registro, factura) → se pide al estar instalada.
     Llevan su propio tipo de documento: «ibi» (el recibo del IBI que aporta el cliente) sigue siendo otra cosa.
     Donde el ayuntamiento no los bonifica o el cliente no los quiere: botón «No hace falta» (DOCT_OPCIONALES). */
  'icio'         => ['icio', 'ICIO bonificado (hasta el 95 %)', 'fv', 'firmada', 1, 'tramite', '🏛️'],
  'cie'          => ['cie', 'CIE / boletín eléctrico', 'fv', 'instalada', 1, 'tramite', '⚡'],
  'memoria'      => ['memoria_tecnica', 'Memoria técnica', 'fv', 'instalada', 1, 'tramite', '📐'],
  'registro'     => ['registro_autoconsumo', 'Registro de autoconsumo', 'fv', 'instalada', 1, 'tramite', '🗂️'],
  'cite'         => ['cite', 'CITE (instalación térmica)', 'aero', 'instalada', 1, 'tramite', '🔥'],
  'puesta'       => ['acta_puesta_marcha', 'Acta de puesta en marcha', 'aero', 'instalada', 1, 'tramite', '🔧'],
  /* 03/12/2026 (Nando): «los CAE son dos documentos». */
  'cae'          => ['cae', 'CAE · convenio de cesión de ahorros', 'aero', 'instalada', 1, 'tramite', '♻️'],
  'cae2'         => ['cae', 'CAE · certificado de ahorro', 'aero', 'instalada', 2, 'tramite', '♻️'],
  'wixer'        => ['wixer', 'Cambio de compañía (WIXER)', 'fv', 'instalada', 1, 'tramite', '🔌'],
  'ibi'          => ['bonificacion_ibi', 'Bonificación del IBI (documentación)', 'fv', 'instalada', 1, 'tramite', '🏠'],
  'cee_despues'  => ['certificado_energetico', 'Certificado energético (después)', 'ambos', 'instalada', 2, 'tramite', '📈'],
];
/* 03/12/2026 (Nando): «hay veces que no hay que hacer lo de WIXER o los CAEs: un botón para decir que ese cliente no hace falta». */
/* 27/12/2026: también el ICIO y la bonificación del IBI (no todos los ayuntamientos los dan ni todas las obras los llevan). */
const DOCT_OPCIONALES = ['cae' => 'CAE', 'wixer' => 'WIXER', 'icio' => 'ICIO', 'bonificacion_ibi' => 'Bonificación del IBI'];
function noHaceFalta_(string $que, $clienteId): bool { return normal_(prop_('NOHACE_' . strtoupper($que) . '_' . txt_($clienteId)) ?? '') === 'si'; }
/** El expediente de CAE o WIXER ya terminado cuenta como hecho aunque no haya archivo. */
function tramiteHecho_(string $que, $clienteId): bool {
  if ($que !== 'cae' && $que !== 'wixer') return false;   // 27/12/2026: IBI e ICIO no tienen expediente en TRAMITES
  $fin = $que === 'cae' ? ['cobrado', 'presentado'] : ['pte_facturar', 'finalizado'];
  foreach (leer_('TRAMITES') as $t) if (mismo_($t['cliente_id'], $clienteId) && normal_($t['tipo']) === $que && in_array(normal_($t['estado']), $fin, true)) return true;
  return false;
}
/* 27/12/2026, decisión PROVISIONAL a falta de que Nando lo confirme: IBI e ICIO solo se piden en las ventas con fotovoltaica
   firmadas desde esta fecha (sin fecha de firma, cuenta la de alta). Las anteriores no los enseñan: ni casilla ni «FALTA».
   Único sitio que tocar: otra fecha para mover el corte, o '' para pedirlos en todas. */
const DOCS_IBI_ICIO_DESDE = '2026-12-28';
const DOCS_CON_CORTE = ['icio', 'ibi'];
function ibiIcioToca_(array $op): bool {
  if (DOCS_IBI_ICIO_DESDE === '') return true;
  $f = substr(txt_($op['fecha_firma'] ?? ''), 0, 10);
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) $f = substr(txt_($op['creado'] ?? ''), 0, 10);
  return preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) && strcmp($f, DOCS_IBI_ICIO_DESDE) >= 0;
}
const DOCT_FASE = ['firmada' => 1, 'financiacion' => 1, 'tramite' => 1, 'material' => 1, 'instalacion' => 1,
                   'instalada' => 2, 'legalizada' => 2, 'cerrada' => 2];

/** Tipos de documento que solo sube o marca dirección (o el agente de correo/WhatsApp). */
function tiposDocRestringidos_(): array {
  $t = [];
  foreach (DOCS_TRAMITE as $d) if ($d[5] === 'tramite') $t[$d[0]] = true;
  return $t;
}
function puedeDocTramite_(array $u): bool {
  return (permisos_($u)['alcance'] ?? '') === 'todo' || normal_($u['rol'] ?? '') === 'agente';
}

/** Lo que pide la ley y la empresa para este cliente, con lo que hay y lo que falta. */
function docsTramiteDe_(array $cli, ?array $usuariosPorId = null): array {
  $ops = array_values(array_filter(filtrar_('OPERACIONES', fn($o) => mismo_($o['cliente_id'], $cli['id'])),
    fn($o) => isset(DOCT_FASE[normal_($o['estado'] ?? '')])));
  if (!$ops) return ['aplica' => false, 'docs' => [], 'faltan' => 0];
  $fv = $aero = $financiado = $ibiIcio = false; $fase = 0;
  foreach ($ops as $o) {
    $tipo = normal_($o['tipo'] ?? '');
    if (str_contains($tipo, 'fv') || num_($o['importe_fv'] ?? 0) > 0 || num_($o['paneles_num'] ?? 0) > 0) { $fv = true; if (ibiIcioToca_($o)) $ibiIcio = true; }
    if (str_contains($tipo, 'aero') || num_($o['importe_aero'] ?? 0) > 0 || num_($o['aero_kw'] ?? 0) > 0) $aero = true;
    if (normal_($o['forma_pago'] ?? '') === 'financiado') $financiado = true;
    $fase = max($fase, DOCT_FASE[normal_($o['estado'])]);
  }
  if ($usuariosPorId === null) $usuariosPorId = indexar_(leer_('USUARIOS'));
  $restr = tiposDocRestringidos_();
  /* Archivos del cliente que valen, por tipo (los más antiguos primero: el 1.º certificado es el «antes»). */
  $porTipo = [];
  $archivos = archivosDe_($cli['id']);
  usort($archivos, fn($a, $b) => strcmp(txt_($a['subido']), txt_($b['subido'])));
  foreach ($archivos as $a) {
    $guardado = normal_($a['tipo_doc'] ?? '');
    $tipo = isset(TIPOS_DOC[$guardado]) ? $guardado : ($guardado === 'ninguno' ? '' : tipoDocDetectado_($a));
    if ($tipo === '') continue;
    if (isset($restr[$tipo]) && $guardado !== $tipo) {
      /* deducido por el nombre: solo vale si lo subió dirección o el agente */
      $quien = $usuariosPorId[txt_($a['subido_por'])] ?? null;
      if (!$quien || !puedeDocTramite_($quien)) continue;
    }
    $quien = $usuariosPorId[txt_($a['subido_por'])] ?? null;
    $porTipo[$tipo][] = ['id' => $a['id'], 'nombre' => txt_($a['nombre']), 'subido' => txt_($a['subido']),
                         'mime' => txt_($a['mime']), 'por' => $quien ? txt_($quien['nombre']) : ''];
  }
  $docs = []; $faltan = 0; $nombresFaltan = [];
  foreach (DOCS_TRAMITE as $k => [$tipo, $nombre, $para, $desde, $min, $grupo, $ico]) {
    if ($para === 'fv' && !$fv) continue;
    if ($para === 'aero' && !$aero) continue;
    if ($para === 'financiado' && !$financiado) continue;
    if (in_array($k, DOCS_CON_CORTE, true) && !$ibiIcio) continue;   // obras anteriores al corte: no se piden
    $lista = $porTipo[$tipo] ?? [];
    $archivo = $lista[$min - 1] ?? null;
    $toca = $fase >= DOCT_FASE[$desde];
    $estado = $archivo ? 'ok' : ($toca ? 'falta' : 'luego');
    if (isset(DOCT_OPCIONALES[$tipo])) {
      if (noHaceFalta_($tipo, $cli['id'])) $estado = 'no_aplica';
      elseif (!$archivo && tramiteHecho_($tipo, $cli['id'])) $estado = 'ok';
    }
    if ($estado === 'falta') { $faltan++; $nombresFaltan[] = $nombre; }
    $docs[] = ['clave' => $k, 'tipo_doc' => $tipo, 'nombre' => $nombre, 'icono' => $ico, 'grupo' => $grupo,
               'estado' => $estado, 'archivo' => $archivo,
               'cuando' => $desde === 'firmada' ? 'desde la firma' : 'al terminar la instalación',
               'responsable' => $grupo === 'tramite' ? 'Rubén' : 'Comercial / captador', 'opcional' => isset(DOCT_OPCIONALES[$tipo]), 'que' => $tipo];
  }
  return ['aplica' => true, 'docs' => $docs, 'faltan' => $faltan, 'nombres_faltan' => $nombresFaltan,
          'fv' => $fv, 'aero' => $aero, 'fase' => $fase === 2 ? 'instalada' : 'firmada'];
}

/** La ficha de un cliente. */
function accDocsTramite_(array $u, array $p): array {
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  return ['ok' => true, 'puede_subir_tramite' => puedeDocTramite_($u)] + docsTramiteDe_($v['cliente']);
}

/** Para Rubén: todos los clientes con algo pendiente, los que más faltan arriba. */
function accDocsTramitePendientes_(array $u, array $p): array {
  if (!puedeDocTramite_($u)) return ['ok' => false, 'error' => 'Esto lo lleva dirección.'];
  $usuarios = indexar_(leer_('USUARIOS'));
  $conVenta = [];
  foreach (leer_('OPERACIONES') as $o) if (isset(DOCT_FASE[normal_($o['estado'] ?? '')])) $conVenta[txt_($o['cliente_id'])] = true;
  $filas = []; $total = 0;
  foreach (leer_('CLIENTES') as $c) {
    if (!isset($conVenta[txt_($c['id'])])) continue;
    $r = docsTramiteDe_($c, $usuarios);
    if (!$r['aplica']) continue;
    $faltanTram = array_values(array_filter($r['docs'], fn($d) => $d['estado'] === 'falta' && $d['grupo'] === 'tramite'));
    $faltanCli = array_values(array_filter($r['docs'], fn($d) => $d['estado'] === 'falta' && $d['grupo'] === 'cliente'));
    $hay = count(array_filter($r['docs'], fn($d) => $d['estado'] === 'ok'));
    if (!$faltanTram && !$faltanCli) continue;
    $total += count($faltanTram) + count($faltanCli);
    $filas[] = ['cliente_id' => $c['id'], 'cliente' => txt_($c['nombre']),
                'direccion' => trim(txt_($c['direccion']) . (txt_($c['municipio']) !== '' ? ', ' . txt_($c['municipio']) : '')),
                'fase' => $r['fase'], 'fv' => $r['fv'], 'aero' => $r['aero'], 'hay' => $hay, 'de' => count($r['docs']),
                'faltan_tramite' => array_map(fn($d) => ['clave' => $d['clave'], 'nombre' => $d['nombre'], 'icono' => $d['icono']], $faltanTram),
                'faltan_cliente' => array_map(fn($d) => ['clave' => $d['clave'], 'nombre' => $d['nombre'], 'icono' => $d['icono']], $faltanCli)];
  }
  usort($filas, fn($a, $b) => (count($b['faltan_tramite']) <=> count($a['faltan_tramite'])) ?: strcmp($a['cliente'], $b['cliente']));
  return ['ok' => true, 'clientes' => $filas, 'total' => $total];
}

/** Botón «No hace falta» (o deshacerlo) para el CAE o el WIXER de un cliente. Solo dirección. */
function accNoHaceFaltaTramite_(array $u, array $p): array {
  if ((permisos_($u)['alcance'] ?? '') !== 'todo') return ['ok' => false, 'error' => 'Esto lo decide dirección.'];
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $que = normal_($p['que'] ?? '');
  if (!isset(DOCT_OPCIONALES[$que])) return ['ok' => false, 'error' => 'Solo vale para CAE, WIXER, ICIO o la bonificación del IBI.'];
  $no = !empty($p['no_hace_falta']);
  setProp_('NOHACE_' . strtoupper($que) . '_' . $v['cliente']['id'], $no ? 'si' : '');
  registrar_($u, 'no_hace_falta_' . $que, 'CLIENTES', $v['cliente']['id'], txt_($v['cliente']['nombre']) . ' · ' . DOCT_OPCIONALES[$que] . ($no ? ': no hace falta' : ': sí hace falta'));
  return ['ok' => true] + docsTramiteDe_($v['cliente']);
}
