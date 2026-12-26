<?php
require __DIR__.'/config.php';
session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','cookie_secure'=>!empty($_SERVER['HTTPS'])]);
$db = new PDO(DB_DSN, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);

function q($sql, $args=[]) { global $db; $s=$db->prepare($sql); $s->execute($args); return $s; }
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES); }
function go($page, $msg='') { if ($msg) $_SESSION['msg']=$msg; header("Location: ?p=$page"); exit; }
function price($cost) { return (int)ceil($cost * (float)cfg('rate') * MARKUP); }

// returns [data|null, raw text, got_reply]
function api($path, $auth=true) {
  $c = curl_init("https://5sim.net/v1/$path");
  $head = ['Accept: application/json'];
  if ($auth) $head[] = 'Authorization: Bearer '.cfg('api_key', API_KEY);
  curl_setopt_array($c, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>25, CURLOPT_HTTPHEADER=>$head]);
  $raw = curl_exec($c);
  $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
  $data = json_decode((string)$raw, true);
  return [$code==200 && is_array($data) ? $data : null, (string)$raw, $raw!==false && $code>0 && $code<500];
}

// refund exactly once
function refund($id, $status) {
  global $db;
  $db->beginTransaction();
  $o = q('SELECT * FROM orders WHERE id=? FOR UPDATE', [$id])->fetch();
  if ($o && in_array($o['status'], ['waiting','buying','review']) && !$o['code']) {
    q('UPDATE orders SET status=? WHERE id=?', [$status, $id]);
    q('UPDATE users SET balance=balance+? WHERE id=?', [$o['price'], $o['user_id']]);
  }
  $db->commit();
}

// update one order from 5sim
function sync($o, $action='check') {
  [$d] = api("user/$action/".(int)$o['api_id']);
  if (!$d) return false;
  $codes = [];
  foreach ($d['sms'] ?? [] as $s) $codes[] = ($s['code'] ?? '') ?: ($s['text'] ?? '');
  $st = $d['status'] ?? '';
  if ($codes) q('UPDATE orders SET code=?, status=? WHERE id=?', [implode(', ', $codes), 'received', $o['id']]);
  elseif (in_array($st, ['CANCELED','TIMEOUT','BANNED'])) refund($o['id'], 'refunded');
  return true;
}
