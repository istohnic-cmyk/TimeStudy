<?php
declare(strict_types=1);
require __DIR__.'/../app/core.php';
require __DIR__.'/../app/security.php';
require __DIR__.'/../app/export.php';
function check(bool $condition,string $label): void {
 if (!$condition) throw new RuntimeException('FAIL: '.$label);
 echo 'PASS: '.$label.PHP_EOL;
}
function rejected(callable $operation,string $label): void {
 try {$operation();} catch(DomainException) {check(true,$label);return;}
 throw new RuntimeException('FAIL: '.$label);
}
$now=2000000000;
check(auth_session_valid(['auth_started'=>$now-100,'auth_last'=>$now-5],$now),'active session');
check(auth_session_valid(['auth_started'=>$now-1799,'auth_last'=>$now-1799],$now),'idle boundary before expiry');
check(!auth_session_valid(['auth_started'=>$now-1800,'auth_last'=>$now-1800],$now),'idle expires at 30 minutes');
check(auth_session_valid(['auth_started'=>$now-43199,'auth_last'=>$now-1],$now),'absolute boundary before expiry');
check(!auth_session_valid(['auth_started'=>$now-43200,'auth_last'=>$now-1],$now),'absolute expiry at 12 hours');
check(!auth_session_valid(['auth_started'=>$now+1,'auth_last'=>$now+1],$now),'future timestamp rejected');
check(!auth_session_valid(['auth_started'=>$now,'auth_last'=>$now-1],$now),'inverted timestamps rejected');
check(!auth_session_valid(['auth_started'=>(string)$now,'auth_last'=>$now],$now),'string timestamp rejected');
check(!auth_session_valid(['auth_stamp'=>'old'],$now),'legacy session requires login');
validate_query_shape(['page'=>'recurring','days'=>['1','3','5']],'recurring');check(true,'legitimate weekday list');
rejected(fn()=>validate_query_shape(['edit'=>['1']],'tasks'),'array edit rejected');
rejected(fn()=>validate_query_shape(['week'=>['1']],'schedule'),'array week rejected');
rejected(fn()=>validate_query_shape(['days'=>[['1']]],'recurring'),'nested weekdays rejected');
rejected(fn()=>validate_query_shape(['days'=>['x'=>'1']],'recurring'),'associative weekdays rejected');
rejected(fn()=>validate_query_shape(['days'=>array_fill(0,8,'1')],'recurring'),'too many weekdays rejected');
rejected(fn()=>validate_query_shape(['days'=>['1']],'home'),'weekday arrays restricted to recurring');
$hash=password_hash('correct-test-password',PASSWORD_DEFAULT);
check(verify_login_password('correct-test-password',['password_hash'=>$hash]),'valid login');
check(!verify_login_password('incorrect',['password_hash'=>$hash]),'incorrect login');
check(!verify_login_password('incorrect',null),'unknown account denied');
foreach([0=>'A',25=>'Z',26=>'AA',51=>'AZ',52=>'BA',701=>'ZZ',702=>'AAA',16383=>'XFD'] as $i=>$label) check(xlsx_column($i)===$label,'XLSX column '.$label);
rejected(fn()=>xlsx_column(-1),'negative XLSX column rejected');
rejected(fn()=>xlsx_column(16384),'out of range XLSX column rejected');
$doc=make_xlsx([array_fill(0,27,'=1+1')]);
check(str_contains($doc,'r="AA1" t="inlineStr"'),'wide XLSX cell reference and text type');
check(!str_contains($doc,'<f>'),'spreadsheet formulas not executed');
