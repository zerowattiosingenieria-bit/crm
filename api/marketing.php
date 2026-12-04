<?php
/**
 * marketing.php — Fotos y vídeos de marketing en la ficha del cliente (04/12/2026, Nando).
 *
 * «Los captadores recogen unos vídeos para marketing: una pestaña «Marketing» en la ficha del
 * cliente, subiendo los archivos diferenciando por aerotermia antes, aerotermia después,
 * fotovoltaica antes y fotovoltaica después. Fotos y vídeos, varios por cada uno.»
 *
 * - Van en ARCHIVOS con clase mk_aero_antes / mk_aero_despues / mk_fv_antes / mk_fv_despues.
 * - Los vídeos del móvil pesan mucho más de lo que aguanta una petición: se suben por trozos
 *   y se guardan en el propio servidor (api/_privado/marketing/, nunca se sirve tal cual:
 *   el enrutador bloquea todo lo que hay bajo /api/). archivo_id = «local:<fichero>».
 * - Para verlos (foto, vídeo con avance) se pide un enlace firmado que caduca (media.php).
 * - Lo ve quien ve al cliente (su captador, su comercial y dirección). Borra quien lo subió o dirección.
 */

require_once __DIR__ . '/base.php';

const MK_CATS = ['aero_antes' => 'Aerotermia · antes', 'aero_despues' => 'Aerotermia · después',
                 'fv_antes' => 'Fotovoltaica · antes', 'fv_despues' => 'Fotovoltaica · después'];
const MK_TOPE_MB = 1024;          // un vídeo largo del móvil cabe de sobra
const MK_TROZO_MAX = 8 * 1024 * 1024;

function mkDir_(): string {
  $d = __DIR__ . '/_privado/marketing';
  if (!is_dir($d)) @mkdir($d, 0750, true);
  $ht = __DIR__ . '/_privado/.htaccess';
  if (!is_file($ht)) @file_put_contents($ht, "Require all denied\nDeny from all\n");
  if (!is_file(__DIR__ . '/_privado/index.html')) @file_put_contents(__DIR__ . '/_privado/index.html', '');
  return $d;
}

function mkSecreto_(): string {
  $s = prop_('MEDIA_SECRETO');
  if (!$s) { $s = bin2hex(random_bytes(24)); setProp_('MEDIA_SECRETO', $s); }
  return $s;
}

/** Enlace firmado a media.php para ver o bajar un archivo local (caduca en 6 horas). */
function mkEnlace_(string $archivoId, bool $descargar = false): string {
  $e = time() + 6 * 3600;
  $f = hash_hmac('sha256', $archivoId . '|' . $e, mkSecreto_());
  return '/api/media?id=' . rawurlencode($archivoId) . '&e=' . $e . '&f=' . $f . ($descargar ? '&d=1' : '');
}

function mkNombreSeguro_(string $n): string {
  $n = preg_replace('/[^A-Za-z0-9._-]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $n) ?: 'archivo');
  return trozo_(trim($n, '._') ?: 'archivo', 0, 80);
}

function mkFila_(array $a, array $nombres): array {
  $local = strpos(txt_($a['archivo_id']), 'local:') === 0;
  return ['id' => $a['id'], 'cat' => substr(txt_($a['clase']), 3), 'nombre' => txt_($a['nombre']), 'mime' => txt_($a['mime']),
          'bytes' => (int)num_($a['bytes']), 'subido' => txt_($a['subido']), 'subido_por' => $nombres[txt_($a['subido_por'])] ?? '',
          'subido_por_id' => txt_($a['subido_por']),
          'url' => $local ? mkEnlace_($a['id']) : '', 'bajar' => $local ? mkEnlace_($a['id'], true) : ''];
}

function accMarketing_(array $u, array $p): array {
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $nombres = []; foreach (leer_('USUARIOS') as $x) $nombres[txt_($x['id'])] = txt_($x['nombre']);
  $filas = array_values(array_filter(leer_('ARCHIVOS'), fn($a) => mismo_($a['cliente_id'], $v['cliente']['id']) && strpos(txt_($a['clase']), 'mk_') === 0));
  usort($filas, fn($a, $b) => strcmp(txt_($b['subido']), txt_($a['subido'])));
  $cats = [];
  foreach (MK_CATS as $k => $et) $cats[] = ['clave' => $k, 'nombre' => $et, 'archivos' => []];
  foreach ($filas as $a) {
    $f = mkFila_($a, $nombres);
    foreach ($cats as &$c) if ($c['clave'] === $f['cat']) $c['archivos'][] = $f;
    unset($c);
  }
  return ['ok' => true, 'categorias' => $cats, 'puede_borrar_todo' => !empty(permisos_($u)['editarTodo']), 'yo' => $u['id']];
}

/** Empieza una subida por trozos. p: {cliente_id, cat, nombre, mime, bytes} */
function accMarketingInicio_(array $u, array $p): array {
  $v = clienteVisible_($u, $p['cliente_id'] ?? '');
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  $cat = txt_($p['cat'] ?? '');
  if (!isset(MK_CATS[$cat])) return ['ok' => false, 'error' => 'Elige aerotermia o fotovoltaica, antes o después.'];
  $mime = txt_($p['mime'] ?? '');
  if (!preg_match('#^(image|video)/#', $mime)) return ['ok' => false, 'error' => 'Solo fotos o vídeos.'];
  $bytes = (int)num_($p['bytes'] ?? 0);
  if ($bytes <= 0) return ['ok' => false, 'error' => 'El archivo está vacío.'];
  if ($bytes > MK_TOPE_MB * 1024 * 1024) return ['ok' => false, 'error' => 'El archivo pasa de ' . MK_TOPE_MB . ' MB.'];
  $id = bin2hex(random_bytes(12));
  mkDir_();
  @file_put_contents(mkDir_() . '/tmp_' . $id, '');
  setProp_('mk_subida_' . $id, aJson_(['u' => $u['id'], 'cliente_id' => $v['cliente']['id'], 'cat' => $cat, 'nombre' => trozo_(txt_($p['nombre'] ?? '') ?: 'archivo', 0, 150),
    'mime' => $mime, 'bytes' => $bytes, 'trozos' => 0, 'inicio' => ahora_()]));
  return ['ok' => true, 'subida' => $id, 'trozo' => 4 * 1024 * 1024];
}

function mkSubida_(array $u, string $id): ?array {
  if (!preg_match('/^[a-f0-9]{24}$/', $id)) return null;
  $s = deJson_(prop_('mk_subida_' . $id) ?: '', null);
  return (is_array($s) && mismo_($s['u'] ?? '', $u['id'])) ? $s : null;
}

/** Un trozo, en orden. p: {subida, n, datos (base64)} */
function accMarketingTrozo_(array $u, array $p): array {
  $id = txt_($p['subida'] ?? '');
  $s = mkSubida_($u, $id);
  if (!$s) return ['ok' => false, 'error' => 'Esa subida ya no existe. Vuelve a empezar.'];
  $n = (int)($p['n'] ?? -1);
  if ($n !== (int)$s['trozos']) return ['ok' => false, 'error' => 'Trozo fuera de orden.', 'esperado' => (int)$s['trozos']];
  $bin = base64_decode(txt_($p['datos'] ?? ''), true);
  if ($bin === false || $bin === '' || strlen($bin) > MK_TROZO_MAX) return ['ok' => false, 'error' => 'Trozo dañado.'];
  $f = mkDir_() . '/tmp_' . $id;
  $ya = is_file($f) ? filesize($f) : 0;
  if ($ya + strlen($bin) > (int)$s['bytes']) return ['ok' => false, 'error' => 'Llega más de lo anunciado.'];
  if (file_put_contents($f, $bin, FILE_APPEND | LOCK_EX) === false) return ['ok' => false, 'error' => 'No se ha podido guardar en el servidor (¿espacio?).'];
  $s['trozos'] = $n + 1;
  setProp_('mk_subida_' . $id, aJson_($s));
  clearstatcache(true, $f);
  return ['ok' => true, 'recibido' => filesize($f)];
}

/** Cierra la subida y la apunta en la ficha. p: {subida} */
function accMarketingFin_(array $u, array $p): array {
  $id = txt_($p['subida'] ?? '');
  $s = mkSubida_($u, $id);
  if (!$s) return ['ok' => false, 'error' => 'Esa subida ya no existe. Vuelve a empezar.'];
  $tmp = mkDir_() . '/tmp_' . $id;
  clearstatcache(true, $tmp);
  if (!is_file($tmp) || filesize($tmp) !== (int)$s['bytes']) return ['ok' => false, 'error' => 'El archivo no ha llegado entero. Vuelve a subirlo.'];
  $arId = nuevoId_('ARCHIVOS');
  $fichero = $s['cliente_id'] . '_' . $arId . '_' . mkNombreSeguro_($s['nombre']);
  if (!@rename($tmp, mkDir_() . '/' . $fichero)) return ['ok' => false, 'error' => 'No se ha podido guardar el archivo.'];
  $fila = insertar_('ARCHIVOS', ['id' => $arId, 'cliente_id' => $s['cliente_id'], 'clase' => 'mk_' . $s['cat'], 'nombre' => $s['nombre'],
    'archivo_id' => 'local:' . $fichero, 'mime' => $s['mime'], 'bytes' => (int)$s['bytes'], 'subido_por' => $u['id'], 'subido' => ahora_(),
    'notas' => 'Marketing · ' . MK_CATS[$s['cat']]]);
  setProp_('mk_subida_' . $id, '');
  registrar_($u, 'subir_marketing', 'ARCHIVOS', $fila['id'] ?? $arId, MK_CATS[$s['cat']] . ' · ' . $s['nombre']);
  $nombres = []; foreach (leer_('USUARIOS') as $x) $nombres[txt_($x['id'])] = txt_($x['nombre']);
  return ['ok' => true, 'archivo' => mkFila_($fila, $nombres)];
}

function accMarketingBorrar_(array $u, array $p): array {
  $a = buscar1_('ARCHIVOS', fn($x) => mismo_($x['id'], $p['id'] ?? ''));
  if (!$a || strpos(txt_($a['clase']), 'mk_') !== 0) return ['ok' => false, 'error' => 'No existe ese archivo.'];
  $v = clienteVisible_($u, $a['cliente_id']);
  if (isset($v['error'])) return ['ok' => false, 'error' => $v['error']];
  if (!mismo_($a['subido_por'], $u['id']) && empty(permisos_($u)['editarTodo'])) return ['ok' => false, 'error' => 'Ese archivo lo subió otra persona.'];
  $ref = txt_($a['archivo_id']);
  if (strpos($ref, 'local:') === 0) { $f = mkDir_() . '/' . basename(substr($ref, 6)); if (is_file($f)) @unlink($f); }
  borrar_('ARCHIVOS', $a['id']);
  registrar_($u, 'borrar_marketing', 'ARCHIVOS', $a['id'], txt_($a['nombre']));
  return ['ok' => true];
}
