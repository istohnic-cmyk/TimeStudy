<?php
declare(strict_types=1);
function h(mixed $value): string {
 return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function url(string $page, array $params=[]): string {
 return 'index.php?'.http_build_query(['page'=>$page]+$params);
}
function redirect(string $page): never {
 header('Location: '.url($page), true, 303);
 exit;
}
function database_config(string $file): array {
 if (is_file($file)) return require $file;
 $dsn=getenv('TIMESTUDY_DSN');
 if ($dsn===false || $dsn==='') throw new RuntimeException('Не задана конфигурация базы данных.');
 return ['dsn'=>$dsn,'user'=>getenv('TIMESTUDY_DB_USER') ?: '',
  'password'=>getenv('TIMESTUDY_DB_PASSWORD') ?: '', 'timezone'=>'Europe/Moscow'];
}
function db(): PDO {
 static $pdo;
 if (!$pdo) {
  $file=__DIR__.'/config.php';
  $cfg=database_config($file);
  date_default_timezone_set($cfg['timezone']);
  $pdo=new PDO($cfg['dsn'],$cfg['user'],$cfg['password'],[
   PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
   PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
   PDO::ATTR_EMULATE_PREPARES=>false,
  ]);
  $pdo->exec("SET time_zone = '+03:00'");
 }
 return $pdo;
}
function query(string $sql,array $params=[]): PDOStatement {
 $s=db()->prepare($sql);
 $s->execute($params);
 return $s;
}
function rows(string $sql,array $params=[]): array {
 return query($sql,$params)->fetchAll();
}
function one(string $sql,array $params=[]): ?array {
 return query($sql,$params)->fetch() ?: null;
}
function csrf(): string {
 return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function check_csrf(): void {
 $candidate=$_POST['csrf']??null;
 if (!is_string($candidate) || !hash_equals(csrf(),$candidate)) {
  http_response_code(403);
  exit('Недействительный защитный токен. Обновите страницу.');
 }
}
function token(): string {
 return '<input type="hidden" name="csrf" value="'.h(csrf()).'">';
}
function flash(string $text): void {
 $_SESSION['flash']=$text;
}
function current_user(): ?array {
 if (empty($_SESSION['uid'])) return null;
 $user=one('SELECT u.id,u.name,u.email,u.password_hash,r.code AS role FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?',[(int)$_SESSION['uid']]);
 if (!$user || !valid_session_stamp($_SESSION['auth_stamp']??null,$user['password_hash'])) {
  unset($_SESSION['uid'],$_SESSION['auth_stamp'],$_SESSION['csrf']);
  return null;
 }
 unset($user['password_hash']);
 return $user;
}
function require_user(array $roles=[]): array {
 $u=current_user();
 if (!$u) redirect('login');
 if ($roles && !in_array($u['role'],$roles,true)) {
  http_response_code(403);
  exit('Доступ запрещен.');
 }
 return $u;
}
function value(string $key,int $max=180): string {
 $raw=$_POST[$key]??null;
 if (!is_string($raw)) throw new DomainException('Проверьте поле «'.$key.'».');
 $s=trim($raw);
 if ($s==='' || strlen($s)>$max*4 || preg_match('//u',$s)!==1 || preg_match_all('/./us',$s)>$max) throw new DomainException('Проверьте поле «'.$key.'».');
 return $s;
}
function date_value(string $key): string {
 $s=value($key,10);
 $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);
 if (!$d || $d->format('Y-m-d')!==$s) throw new DomainException('Введите корректную дату.');
 return $s;
}
function integer(string $key,int $min,int $max): int {
 $n=filter_var($_POST[$key]??null,FILTER_VALIDATE_INT);
 if ($n===false || $n<$min || $n>$max) throw new DomainException('Некорректное число: '.$key);
 return $n;
}
function email_value(): string {
 $email=filter_var(value('email',190),FILTER_VALIDATE_EMAIL);
 if (!$email) throw new DomainException('Укажите действительный адрес электронной почты.');
 return strtolower($email);
}
function owned(string $table,int $id,int $uid): array {
 if (!in_array($table,['tasks','categories','goals','attachments','focus_sessions'],true)) throw new LogicException('Unknown entity');
 $r=one("SELECT * FROM $table WHERE id=? AND user_id=?",[$id,$uid]);
 if (!$r) throw new DomainException('Запись не найдена или недоступна.');
 return $r;
}
function optional_owned(string $table,string $key,int $uid): ?int {
 if (empty($_POST[$key])) return null;
 $id=integer($key,1,2147483647);
 owned($table,$id,$uid);
 return $id;
}
function audit(?int $uid,string $action,string $detail=''): void {
 query('INSERT INTO audit_log(user_id,action,detail) VALUES(?,?,?)',[$uid,$action,$detail]);
}
function quadrant(int $important,int $urgent): string {
 return match([$important,$urgent]) {
  [1,1]=>'Выполнить', [1,0]=>'Запланировать', [0,1]=>'Сократить / делегировать', default=>'Исключить',
 };
}
function action_form(string $action,array $fields=[],string $label='Сохранить'): string {
 $html='<form method="post" class="inline">'.token().'<input type="hidden" name="action" value="'.h($action).'">';
 foreach($fields as $name=>$val) $html.='<input type="hidden" name="'.h($name).'" value="'.h($val).'">';
 return $html.'<button type="submit">'.h($label).'</button></form>';
}
