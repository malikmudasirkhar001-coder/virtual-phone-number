<?php
function cfg($k, $default='') { $v=q('SELECT v FROM settings WHERE k=?', [$k])->fetchColumn(); return ($v===false||$v==='') ? $default : $v; }
function login_as($id) { session_regenerate_id(true); $_SESSION['uid']=$id; go('buy'); }

function google() {
  if (!cfg('g_id')) go('login','Google login is not set up.');
  $back = SITE_URL.'/index.php?p=google';
  if (empty($_GET['code'])) {
    $_SESSION['state']=bin2hex(random_bytes(16));
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id'=>cfg('g_id'),'redirect_uri'=>$back,'response_type'=>'code','scope'=>'openid email','state'=>$_SESSION['state']])); exit;
  }
  if (!hash_equals($_SESSION['state'] ?? 'x', $_GET['state'] ?? '')) go('login','Try again.');
  $c=curl_init('https://oauth2.googleapis.com/token');
  curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_POSTFIELDS=>http_build_query(['code'=>$_GET['code'],'client_id'=>cfg('g_id'),'client_secret'=>cfg('g_secret'),'redirect_uri'=>$back,'grant_type'=>'authorization_code'])]);
  $t=json_decode((string)curl_exec($c),true);
  $part=explode('.', $t['id_token'] ?? '')[1] ?? '';
  $info=json_decode(base64_decode(strtr($part,'-_','+/')),true);
  if (empty($info['email_verified'])) go('login','Google login failed.');
  $email=strtolower($info['email']);
  $u=q('SELECT * FROM users WHERE email=?',[$email])->fetch();
  $random=password_hash(bin2hex(random_bytes(20)), PASSWORD_DEFAULT);
  if (!$u) { q('INSERT INTO users(email,pass,verified) VALUES(?,?,1)',[$email,$random]); $u=q('SELECT * FROM users WHERE email=?',[$email])->fetch(); }
  elseif (!$u['verified']) q('UPDATE users SET pass=?, verified=1 WHERE id=?',[$random,$u['id']]);
  if ($u['blocked']) go('login','Account blocked.');
  login_as($u['id']);
}

function extra_post($do, $in, $me) {
  if ($do==='forgot') {
    $u=q('SELECT * FROM users WHERE email=? AND blocked=0',[strtolower($in('email'))])->fetch();
    if ($u && !q('SELECT 1 FROM resets WHERE user_id=? AND expires>?',[$u['id'],time()+3300])->fetch()) {
      $token=bin2hex(random_bytes(32));
      q('REPLACE INTO resets VALUES(?,?,?)',[$u['id'],hash('sha256',$token),time()+3600]);
      mail($u['email'],'Password reset','Set a new password (valid 1 hour): '.SITE_URL."/index.php?p=reset&t=$token",'From: '.MAIL_FROM);
    }
    go('login','If that email has an account, a reset link has been sent. Check spam too.');
  }
  if ($do==='reset') {
    $r=q('SELECT * FROM resets WHERE hash=? AND expires>?',[hash('sha256',$in('t')),time()])->fetch();
    if (!$r || strlen($in('pass'))<8) go('login','Link expired or password too short. Request again.');
    q('UPDATE users SET pass=?, verified=1 WHERE id=?',[password_hash($in('pass'),PASSWORD_DEFAULT),$r['user_id']]);
    q('DELETE FROM resets WHERE user_id=?',[$r['user_id']]);
    go('login','Password changed. Log in.');
  }
  if (!$me || !$me['is_admin']) return;
  if ($do==='settings') {
    foreach (['api_key','rate','pay_to','whatsapp','g_id','g_secret'] as $k)
      if ($in($k)!=='') q('REPLACE INTO settings VALUES(?,?)',[$k,$in($k)]);
    go('admin','Saved.');
  }
  if ($do==='money') {
    $amt=(int)$in('amount');
    $ok=q('UPDATE users SET balance=balance+? WHERE email=? AND balance+?>=0',[$amt,$in('email'),$amt])->rowCount();
    go('admin',$ok?'Balance updated.':'User not found or balance too low.');
  }
  if ($do==='notify') {
    $email=$in('email'); $uid=0;
    if ($email!=='') { $uid=q('SELECT id FROM users WHERE email=?',[$email])->fetchColumn(); if (!$uid) go('admin','User not found.'); }
    if ($in('body')!=='') q('INSERT INTO notes(user_id,body) VALUES(?,?)',[$uid,$in('body')]);
    go('admin','Sent.');
  }
  if ($do==='unblock') { q('UPDATE users SET blocked=0 WHERE id=?',[(int)$in('id')]); go('admin'); }
}

function extra_view($p, $me) {
  if ($p==='login') echo '<p><a href=?p=google>Continue with Google</a><a href=?p=forgot>Forgot password?</a></p>';
  if ($p==='forgot') echo form('forgot','<input name=email type=email placeholder=Email required><button>Send reset link</button>');
  if ($p==='reset') echo form('reset','<input type=hidden name=t value="'.h($_GET['t'] ?? '').'"><input name=pass type=password minlength=8 placeholder="New password" required><button>Save</button>');
  if ($me && $p!=='admin') foreach (q('SELECT * FROM notes WHERE user_id IN (0,?) ORDER BY id DESC LIMIT 3',[$me['id']]) as $n) echo '<div class=card>🔔 '.h($n['body']).'</div>';
  if ($p==='admin' && $me && $me['is_admin']) {
    echo '<h3>Settings (empty = keep old)</h3>';
    $f='';
    foreach (['api_key'=>'5sim API key','rate'=>'Rs per 1 5sim unit: '.h(cfg('rate')),'pay_to'=>'Payment account: '.h(cfg('pay_to')),'whatsapp'=>'WhatsApp, e.g. 923001234567: '.h(cfg('whatsapp')),'g_id'=>'Google client ID','g_secret'=>'Google client secret'] as $k=>$label)
      $f.="<input name=$k placeholder=\"$label\" autocomplete=off>";
    echo form('settings',$f.'<button>Save</button>');
    echo '<h3>Add or remove balance</h3>'.form('money','<input name=email type=email placeholder="User email" required><input name=amount type=number placeholder="Rs (minus to remove)" required><button>Update</button>');
    echo '<h3>Notification</h3>'.form('notify','<input name=email placeholder="User email (empty = everyone)"><input name=body placeholder=Message required><button>Send</button>');
    $tops=['Top payments added'=>"SELECT u.email, SUM(d.amount) n FROM deposits d JOIN users u ON u.id=d.user_id WHERE d.status='approved' GROUP BY u.id",
      'Most orders'=>'SELECT u.email, COUNT(*) n FROM orders o JOIN users u ON u.id=o.user_id GROUP BY u.id',
      'Most spent (Rs)'=>"SELECT u.email, SUM(o.price) n FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status IN ('received','finished') GROUP BY u.id"];
    foreach ($tops as $title=>$sql) { echo "<h3>$title</h3>"; foreach (q("$sql ORDER BY n DESC LIMIT 5") as $r) echo '<div>'.h($r['email'].' : '.$r['n']).'</div>'; }
    echo '<h3>Blocked users</h3>';
    foreach (q('SELECT * FROM users WHERE blocked=1') as $u) echo '<div class=card>'.h($u['email']).act('unblock',$u['id'],'Unblock').'</div>';
  }
  if ($wa=preg_replace('/\D/','',cfg('whatsapp'))) echo "<p><a href=https://wa.me/$wa target=_blank>💬 WhatsApp support</a></p>";
  echo <<<'HTML'
<details class=card><summary>Help assistant (beta)</summary><input id=ask placeholder="How do I add balance?"><p id=ans></p></details>
<script>
const faq=[[/balance|payment|wallet|پیسے|بیلنس/i,'Open Wallet, send the money, then submit the transaction ID. Admin approves it.'],
[/otp|code|sms|کوڈ/i,'Open My numbers. The page refreshes and shows the code when it arrives.'],
[/refund|cancel|واپس/i,'If no code has arrived, press Cancel and refund.'],
[/buy|number|نمبر/i,'Open Buy, choose a country and a service, then press Buy number.'],
[/password|login|پاسورڈ/i,'Use Forgot password on the login page.']];
document.getElementById('ask').onchange=e=>{const m=faq.find(f=>f[0].test(e.target.value));document.getElementById('ans').textContent=m?m[1]:'Please contact support on WhatsApp.'};
</script>
HTML;
}
