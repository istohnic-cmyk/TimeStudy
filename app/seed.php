<?php
// CLI-only: php app/seed.php admin@example.test 'long-password' teacher@example.test 'long-password'
if (PHP_SAPI!=='cli') {http_response_code(403); exit;}
require __DIR__.'/core.php';
$content=require __DIR__.'/content.php';
if ($argc!==5 || !filter_var($argv[1],FILTER_VALIDATE_EMAIL) || !filter_var($argv[3],FILTER_VALIDATE_EMAIL) || strlen($argv[2])<10 || strlen($argv[4])<10 || $argv[1]===$argv[3]) {
 exit("Usage: php app/seed.php admin-email admin-password teacher-email teacher-password\n");
}
db()->beginTransaction();
try {
 foreach($content as $slug=>$l) {
  query('INSERT INTO lessons(slug,title,body,exercise) VALUES(?,?,?,?)',[$slug,$l[0],$l[1],$l[2]]);
  $id=db()->lastInsertId();
  query('INSERT INTO quiz_questions(lesson_id,question,option_a,option_b,option_c,correct,explanation) VALUES(?,?,?,?,?,?,?)',[$id,...array_slice($l,3)]);
 }
 foreach([['admin','Администратор',$argv[1],$argv[2]],['teacher','Преподаватель',$argv[3],$argv[4]]] as [$role,$name,$email,$password]) {
  query('INSERT INTO users(role_id,name,email,password_hash) SELECT id,?,?,? FROM roles WHERE code=?',[$name,$email,password_hash($password,PASSWORD_DEFAULT),$role]);
 }
 db()->commit(); echo "Seed completed\n";
} catch(Throwable $e) {db()->rollBack(); throw $e;}
