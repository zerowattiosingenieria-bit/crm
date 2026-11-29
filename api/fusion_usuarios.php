<?php
/**
 * fusion_usuarios.php — Unir dos usuarios que son la misma persona (29/11/2026, Nando).
 *
 * «Unifícame a Fernando en el perfil de Nando, con todos los permisos que tenías
 * de Fernando. Es la misma persona.»
 *
 *  - Pasa al usuario «a» todo lo que estaba a nombre de «de» (clientes, citas,
 *    tareas, seguimientos, proyectos, archivos, obras…). El registro de
 *    conexiones (LOG) y las sesiones no se tocan: son historia.
 *  - Al usuario «a» le da el rol de «de» si este tenía más permisos.
 *  - Desactiva «de» (no lo borra).
 *  - p.simular = true: solo cuenta lo que cambiaría.
 * Solo superadmin o dirección con alcance total.
 */

const FUSION_COLUMNAS = ['comercial_id', 'captador_id', 'usuario_id', 'responsable_id', 'creado_por', 'modificado_por',
  'hecho_por', 'subida_por', 'reag_por', 'resuelta_por', 'entregado_por', 'pedido_por', 'enviado_por', 'subido_por',
  'revisado_por', 'aprobado_por', 'emitida_por', 'actualizado_por'];
const FUSION_TABLAS_FUERA = ['USUARIOS', 'LOG', 'SESIONES', 'EQUIPOS', 'CONFIG', 'PORTAL_SESIONES'];
const FUSION_ORDEN_ROL = ['captador' => 1, 'comercial' => 2, 'admin' => 3, 'superadmin' => 4];

function accFusionarUsuario_(array $u, array $p): array {
  if (normal_($u['rol'] ?? '') !== 'superadmin' && (permisos_($u)['alcance'] ?? '') !== 'todo') return ['ok' => false, 'error' => 'Solo dirección.'];
  $de = txt_($p['de'] ?? ''); $a = txt_($p['a'] ?? '');
  $simular = !empty($p['simular']);
  if ($de === '' || $a === '' || $de === $a) return ['ok' => false, 'error' => 'Faltan los dos usuarios.'];
  $ud = buscar1_('USUARIOS', fn($x) => txt_($x['id']) === $de);
  $ua = buscar1_('USUARIOS', fn($x) => txt_($x['id']) === $a);
  if (!$ud || !$ua) return ['ok' => false, 'error' => 'No encuentro alguno de los dos usuarios.'];

  $db = db_();
  $detalle = []; $total = 0;
  foreach (ESQUEMA as $tabla => $cab) {
    if (in_array($tabla, FUSION_TABLAS_FUERA, true)) continue;
    $t = tablaSql_($tabla);
    foreach (array_intersect($cab, FUSION_COLUMNAS) as $col) {
      $st = $db->prepare("SELECT COUNT(*) FROM `$t` WHERE `$col` = ?");
      $st->execute([$de]);
      $n = (int)$st->fetchColumn();
      if (!$n) continue;
      $detalle[] = $tabla . '.' . $col . ': ' . $n;
      $total += $n;
      if (!$simular) { $db->prepare("UPDATE `$t` SET `$col` = ? WHERE `$col` = ?")->execute([$a, $de]); olvidarTabla_($tabla); }
    }
  }

  /* Permisos: el rol más alto de los dos. El área, la que ya tenía «a» (Nando sigue vendiendo). */
  $rolD = normal_($ud['rol'] ?? ''); $rolA = normal_($ua['rol'] ?? '');
  $rolNuevo = (FUSION_ORDEN_ROL[$rolD] ?? 0) > (FUSION_ORDEN_ROL[$rolA] ?? 0) ? $rolD : $rolA;
  $cambiosA = [];
  if ($rolNuevo !== $rolA) $cambiosA['rol'] = $rolNuevo;
  if (txt_($ua['area'] ?? '') === '') $cambiosA['area'] = $rolA === 'comercial' ? 'comercial' : txt_($ud['area'] ?? '');
  $notaA = trim(txt_($ua['notas'] ?? '') . ' Unificado con ' . txt_($ud['nombre']) . ' (' . $de . ') el ' . hoyISO_() . '.');
  $cambiosA['notas'] = $notaA;

  /* Directorio: va por nombre de usuario. */
  $dir = txt_(config_()['directorio_usuarios'] ?? '');
  $dirNuevo = '';
  if ($dir !== '') {
    $l = array_map('trim', partir_($dir, ','));
    $tieneDe = in_array(normal_($ud['usuario']), array_map('normal_', $l), true);
    $tieneA = in_array(normal_($ua['usuario']), array_map('normal_', $l), true);
    if ($tieneDe && !$tieneA) { $l[] = txt_($ua['usuario']); $dirNuevo = implode(',', $l); }
  }

  if (!$simular) {
    actualizar_('USUARIOS', $a, $cambiosA);
    actualizar_('USUARIOS', $de, ['activo' => 'no', 'notas' => trim(txt_($ud['notas'] ?? '') . ' Unificado en ' . txt_($ua['nombre']) . ' (' . $a . ') el ' . hoyISO_() . '; desactivado.')]);
    if ($dirNuevo !== '') escribirConfig_('directorio_usuarios', $dirNuevo);
    $db->prepare('DELETE FROM `' . tablaSql_('SESIONES') . '` WHERE `usuario_id` = ?')->execute([$de]);
    olvidarTabla_('SESIONES');
    registrar_($u, 'fusionar_usuario', 'USUARIOS', $a, $de . ' → ' . $a . ' · ' . $total . ' registros · rol ' . $rolA . ' → ' . $rolNuevo);
  }
  return ['ok' => true, 'simulado' => $simular, 'registros' => $total, 'detalle' => $detalle,
    'rol_antes' => $rolA, 'rol_despues' => $rolNuevo, 'directorio' => $dirNuevo ?: 'sin cambios'];
}
