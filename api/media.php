<?php
/**
 * media.php — Sirve las fotos y vídeos de marketing guardados en el servidor (04/12/2026).
 *
 * Solo con un enlace firmado por marketing.php (mkEnlace_, caduca a las 6 horas): id, e (caducidad), f (firma).
 * Admite Range para que los vídeos se puedan adelantar. d=1 lo da como descarga.
 */

ini_set('display_errors', '0');
set_time_limit(0);
require_once __DIR__ . '/cargar.php';

header('X-Robots-Tag: noindex, nofollow');
$id = (string)($_GET['id'] ?? ''); $e = (int)($_GET['e'] ?? 0); $f = (string)($_GET['f'] ?? '');
$secreto = prop_('MEDIA_SECRETO');
if (!$secreto || $e < time() || !hash_equals(hash_hmac('sha256', $id . '|' . $e, $secreto), $f)) { http_response_code(403); header('Content-Type: text/plain'); echo 'Enlace caducado'; exit; }
$a = buscar1_('ARCHIVOS', fn($x) => mismo_($x['id'], $id));
$ref = $a ? (string)$a['archivo_id'] : '';
if (!$a || strpos($ref, 'local:') !== 0) { http_response_code(404); exit; }
$ruta = __DIR__ . '/_privado/marketing/' . basename(substr($ref, 6));
if (!is_file($ruta)) { http_response_code(404); exit; }

$tam = filesize($ruta);
$ini = 0; $fin = $tam - 1;
header('Accept-Ranges: bytes');
header('Content-Type: ' . (preg_match('#^(image|video)/[\w.+-]+$#', (string)$a['mime']) ? $a['mime'] : 'application/octet-stream'));
header('Cache-Control: private, max-age=3600');
$nombre = preg_replace('/[^\w. -]+/u', '_', (string)$a['nombre']) ?: 'archivo';
header('Content-Disposition: ' . (!empty($_GET['d']) ? 'attachment' : 'inline') . '; filename="' . $nombre . '"');
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
  if ($m[1] === '' && $m[2] !== '') { $ini = max(0, $tam - (int)$m[2]); }
  else { $ini = (int)$m[1]; if ($m[2] !== '') $fin = min((int)$m[2], $tam - 1); }
  if ($ini > $fin || $ini >= $tam) { http_response_code(416); header('Content-Range: bytes */' . $tam); exit; }
  http_response_code(206);
  header('Content-Range: bytes ' . $ini . '-' . $fin . '/' . $tam);
}
header('Content-Length: ' . ($fin - $ini + 1));
while (ob_get_level()) ob_end_clean();
$h = fopen($ruta, 'rb');
fseek($h, $ini);
$quedan = $fin - $ini + 1;
while ($quedan > 0 && !feof($h)) {
  $trozo = fread($h, min(1024 * 1024, $quedan));
  echo $trozo; flush();
  $quedan -= strlen($trozo);
}
fclose($h);
