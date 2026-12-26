<?php
require 'lib.php';
require 'features.php';
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
$me = isset($_SESSION['uid']) ? q('SELECT * FROM users WHERE id=? AND blocked=0', [$_SESSION['uid']])->fetch() : null;
$p = $_GET['p'] ?? 'buy';
if ($p==='google') google();
if (!$me && !in_array($p,['forgot','reset'])) $p = 'login';

if ($_SERVER['REQUEST_METHOD']==='POST') {
  $in = fn($k) => trim((string)($_POST[$k] ?? ''));
  if (!hash_equals($_SESSION['csrf'], $in('csrf'))) exit('Bad request');
  $do = $in('do');

  extra_post($do, $in, $me);
  if ($do==='register' || $do==='login') {
    $email = strtolower($in('email')); $pass = $in('pass');
    if ($do==='register') {
      if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass)<8) go('login','Valid email and 8+ character password needed.');
      try { q('INSERT INTO users(email,pass) VALUES(?,?)', [$email, password_hash($pass, PASSWORD_DEFAULT)]); }
      catch (PDOException $e) { go('login','Email already registered.'); }
    }
    $u = q('SELECT * FROM users WHERE email=?', [$email])->fetch();
    if (!$u || $u['blocked'] || !password_verify($pass, $u['pass'])) { sleep(2); go('login','Login failed.'); }
    session_regenerate_id(true); $_SESSION['uid']=$u['id']; go('buy');
  }
  if (!$me) go('login');
  if ($do==='logout') { session_destroy(); header('Location: ?'); exit; }

  if ($do==='deposit') {
    $amt=(int)$in('amount'); $tid=strtoupper($in('tid'));
    if ($amt<100 || strlen($tid)<6) go('wallet','Minimum Rs 100 and a valid transaction ID.');
    try { q('INSERT INTO deposits(user_id,amount,tid) VALUES(?,?,?)', [$me['id'],$amt,$tid]); }
    catch (PDOException $e) { go('wallet','This transaction ID was already used.'); }
    go('wallet','Sent. Balance is added after admin checks the payment.');
  }

  if ($do==='buy') {
    $c=$in('country'); $s=$in('service');
    if (!preg_match('/^[a-z0-9_]+$/', $c.$s) || cfg('rate')<=0) go('buy','Not available.');
    if (empty($_POST['terms'])) go("buy&c=$c",'Accept the usage rule.');
    if (q("SELECT COUNT(*) FROM orders WHERE user_id=? AND status IN ('buying','waiting','review')", [$me['id']])->fetchColumn()>=3) go('orders','Finish your 3 open orders first.');
    [$list] = api("guest/products/$c/any", false);
    if (empty($list[$s]['Qty'])) go("buy&c=$c",'Out of stock.');
    $cost=$list[$s]['Price']; $price=price($cost);
    $db->beginTransaction();
    if (!q('UPDATE users SET balance=balance-? WHERE id=? AND balance>=?', [$price,$me['id'],$price])->rowCount()) { $db->rollBack(); go('wallet','Insufficient balance.'); }
    q("INSERT INTO orders(user_id,service,country,price,status) VALUES(?,?,?,?,'buying')", [$me['id'],$s,$c,$price]);
    $oid=$db->lastInsertId(); $db->commit();
    [$d,$raw,$replied] = api("user/buy/activation/$c/any/$s?maxPrice=".urlencode($cost));
    if (!empty($d['id'])) {
      q("UPDATE orders SET api_id=?, phone=?, status='waiting' WHERE id=?", [$d['id'],$d['phone'],$oid]);
      go('orders','Number ready.');
    }
    error_log("5sim buy: $raw");
    if ($replied) { refund($oid,'failed'); go("buy&c=$c",'No number available. Money returned.'); }
    q("UPDATE orders SET status='review' WHERE id=?", [$oid]);
    go('orders','Supplier did not answer. Admin will check this order.');
  }

  if (in_array($do, ['cancel','finish','ban'])) {
    $o=q("SELECT * FROM orders WHERE id=? AND user_id=? AND status IN ('waiting','received')", [(int)$in('id'),$me['id']])->fetch();
    if (!$o || !sync($o,$do)) go('orders','Not possible right now.');
    if ($do==='finish') q("UPDATE orders SET status='finished' WHERE id=? AND status='received'", [$o['id']]);
    go('orders');
  }

  if ($me['is_admin']) {
    $id=(int)$in('id');
    if ($do==='approve') {
      $db->beginTransaction();
      $d=q("SELECT * FROM deposits WHERE id=? AND status='pending' FOR UPDATE", [$id])->fetch();
      if ($d) { q("UPDATE deposits SET status='approved' WHERE id=?", [$id]); q('UPDATE users SET balance=balance+? WHERE id=?', [$d['amount'],$d['user_id']]); }
      $db->commit();
    }
    if ($do==='reject') q("UPDATE deposits SET status='rejected' WHERE id=? AND status='pending'", [$id]);
    if ($do==='refund') refund($id,'refunded');
    if ($do==='block') q('UPDATE users SET blocked=1 WHERE id=? AND is_admin=0', [$id]);
    go('admin');
  }
  go('buy');
}

function form($do, $inner) { return "<form method=post><input type=hidden name=csrf value={$_SESSION['csrf']}><input type=hidden name=do value=$do>$inner</form>"; }
function act($do, $id, $label) { return form($do, "<input type=hidden name=id value=".(int)$id."><button>$label</button>"); }

if ($p==='orders') {
  foreach (q("SELECT * FROM orders WHERE user_id=? AND status IN ('waiting','received') AND created > NOW() - INTERVAL 1 DAY", [$me['id']])->fetchAll() as $o) sync($o);
}
if ($me) $me = q('SELECT * FROM users WHERE id=?', [$me['id']])->fetch();
?>
<!doctype html><html><head><meta charset=utf-8><meta name=viewport content="width=device-width,initial-scale=1">
<?php if ($p==='orders') echo '<meta http-equiv=refresh content=20>'; ?>
<title>NumberDesk</title><style>
body{font:16px/1.5 system-ui,sans-serif;max-width:620px;margin:auto;padding:16px;background:#0f1d23;color:#e6f0f2}
a{color:#5fd4cc;margin-right:12px}
input,select,button{box-sizing:border-box;width:100%;padding:11px;margin:5px 0;border-radius:7px;border:1px solid #34505a;background:#182b33;color:#e6f0f2;font:inherit}
button{background:#0b7a75}input[type=checkbox]{width:auto}
.card{background:#182b33;padding:12px;border-radius:9px;margin:10px 0;overflow-wrap:anywhere}
</style></head><body><h2>NumberDesk</h2>
<?php
if (isset($_SESSION['msg'])) { echo '<p class=card>'.h($_SESSION['msg']).'</p>'; unset($_SESSION['msg']); }

if ($p==='login') {
  $f='<input name=email type=email placeholder=Email required><input name=pass type=password placeholder=Password required>';
  echo '<h3>Login</h3>'.form('login',$f.'<button>Login</button>').'<h3>New account</h3>'.form('register',$f.'<button>Register</button>');
} elseif ($me) {
  echo '<p><b>Balance: Rs '.(int)$me['balance'].'</b></p><nav><a href=?p=buy>Buy</a><a href=?p=orders>My numbers</a><a href=?p=wallet>Wallet</a>'.($me['is_admin']?'<a href=?p=admin>Admin</a>':'').'</nav>';
}

if ($p==='buy') {
  [$countries] = api('guest/countries', false);
  $c = preg_match('/^[a-z0-9_]+$/', $_GET['c'] ?? '') ? $_GET['c'] : '';
  echo '<form><select name=c onchange=this.form.submit()><option value="">Choose country</option>';
  foreach ($countries ?? [] as $k=>$v) echo '<option value="'.h($k).'"'.($k===$c?' selected':'').'>'.h($v['text_en'] ?? $k).'</option>';
  echo '</select></form>';
  if (!$countries) echo '<p>Could not load countries from 5sim.</p>';
  if (cfg('rate')<=0) echo '<p>Owner: set the rate in Admin.</p>';
  elseif ($c) {
    [$list] = api("guest/products/$c/any", false);
    $opts='';
    foreach ($list ?? [] as $k=>$v) if ($v['Category']==='activation' && $v['Qty']>0)
      $opts.='<option value="'.h($k).'">'.h($k).' : Rs '.price($v['Price']).' ('.(int)$v['Qty'].')</option>';
    echo $opts ? form('buy', "<input type=hidden name=country value=$c><select name=service>$opts</select><label><input type=checkbox name=terms value=1 required> I will not use this for fraud, spam or someone else's account.</label><button>Buy number</button>") : '<p>No service available.</p>';
  }
}

if ($p==='orders') foreach (q('SELECT * FROM orders WHERE user_id=? ORDER BY id DESC LIMIT 30', [$me['id']]) as $o) {
  echo '<div class=card>'.h("{$o['service']} / {$o['country']} / Rs {$o['price']} / {$o['status']}").'<br><b>'.h($o['phone']).'</b><br>'.h($o['code']);
  if ($o['status']==='waiting') echo act('cancel',$o['id'],'Cancel and refund').act('ban',$o['id'],'Number already used');
  if ($o['status']==='received') echo act('finish',$o['id'],'Finish');
  echo '</div>';
}

if ($p==='wallet') {
  echo '<p>Send money to <b>'.h(cfg('pay_to',PAY_TO)).'</b>, then enter the details.</p>';
  echo form('deposit','<input name=amount type=number min=100 placeholder="Amount (Rs)" required><input name=tid placeholder="Transaction ID" required><button>Submit</button>');
  foreach (q('SELECT * FROM deposits WHERE user_id=? ORDER BY id DESC LIMIT 20', [$me['id']]) as $d) echo '<div class=card>'.h("{$d['tid']} / Rs {$d['amount']} / {$d['status']}").'</div>';
}

if ($p==='admin' && $me['is_admin']) {
  echo '<h3>Pending payments</h3>';
  foreach (q("SELECT d.*,u.email FROM deposits d JOIN users u ON u.id=d.user_id WHERE status='pending'") as $d)
    echo '<div class=card>'.h("{$d['email']} / Rs {$d['amount']} / {$d['tid']}").act('approve',$d['id'],'Approve').act('reject',$d['id'],'Reject').'</div>';
  echo '<h3>Orders to check (see 5sim history first)</h3>';
  foreach (q("SELECT * FROM orders WHERE status IN ('review','buying')") as $o)
    echo '<div class=card>'.h("#{$o['id']} {$o['service']} Rs {$o['price']}").act('refund',$o['id'],'Refund').'</div>';
  echo '<h3>Users</h3>';
  foreach (q('SELECT * FROM users WHERE is_admin=0 AND blocked=0 ORDER BY id DESC LIMIT 50') as $u)
    echo '<div class=card>'.h("{$u['email']} / Rs {$u['balance']}").act('block',$u['id'],'Block').'</div>';
}
extra_view($p, $me);
if ($me) echo form('logout','<button>Logout</button>');
?>
</body></html>
