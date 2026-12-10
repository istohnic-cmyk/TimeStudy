<?php
declare(strict_types=1);
require __DIR__.'/../app/core.php';
require __DIR__.'/../app/security.php';
require __DIR__.'/../app/advice.php';
function check(bool $condition,string $label): void {
    if (!$condition) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label.PHP_EOL;
}
function rejected(callable $operation,string $label): void {
    try {$operation();} catch(DomainException) {check(true,$label); return;}
    throw new RuntimeException('FAIL: '.$label);
}
$_POST=['password'=>'  abcdefghij  '];
check(password_input('password')==='  abcdefghij  ','password spaces preserved');
$_POST['password']=[]; rejected(fn()=>password_input('password'),'password array rejected');
$_POST['password']=str_repeat('x',73); rejected(fn()=>password_input('password'),'oversize password rejected');
$_POST['password']="abc\0def"; rejected(fn()=>password_input('password'),'NUL in password rejected');
$_POST['title']=[]; rejected(fn()=>value('title'),'array form value rejected');
check(scalar_input([],'field','default')==='default','scalar default');
rejected(fn()=>scalar_input(['field'=>[]],'field'),'array scalar rejected');
$old=password_hash('a long password',PASSWORD_DEFAULT);
$new=password_hash('a different password',PASSWORD_DEFAULT);
check(valid_session_stamp(session_stamp($old),$old),'current password stamp');
check(!valid_session_stamp(session_stamp($old),$new),'password change invalidates old session');
check(!valid_session_stamp(null,$old),'legacy session rejected');
check(!valid_session_stamp([],$old),'malformed session rejected');
check(valid_upload_size(1),'minimum file size');
check(valid_upload_size(1000000),'maximum file size');
check(!valid_upload_size(0),'empty file rejected');
check(!valid_upload_size(1000001),'oversize file rejected');
check(within_upload_quota(9000000,1000000),'exact storage quota allowed');
check(!within_upload_quota(9000001,1000000),'storage overflow rejected');
check(!within_upload_quota(-1,1),'negative usage rejected');
check(allowed_upload_mime('application/pdf'),'PDF MIME allowed');
check(!allowed_upload_mime('text/x-php'),'PHP MIME rejected');
check(upload_name('C:\\fakepath\\test.pdf')==='test.pdf','browser fake path removed');
check(upload_name('../../учеба.txt')==='учеба.txt','directory component removed');
rejected(fn()=>upload_name("a\nb.txt"),'control character in name rejected');
rejected(fn()=>upload_name('..'),'dot-dot name rejected');
rejected(fn()=>upload_name(str_repeat('x',181)),'long filename rejected');
$pages=fn($m)=>array_column(study_recommendations($m),'page');
check(in_array('tasks',$pages([]),true),'empty account suggests first task');
check(in_array('journal',$pages([]),true),'empty account suggests recording data');
$advice=study_recommendations(['overdue'=>2,'revision'=>1,'due_soon'=>3,'unplanned'=>2]);
check($advice[0]['page']==='deadlines' && $advice[0]['level']==='urgent','overdue before routine advice');
check($advice[1]['page']==='practice','revision prioritized');
check(in_array('smart_plan',array_column($advice,'page'),true),'near deadline with unscheduled task');
check(in_array('schedule',$pages(['unplanned'=>2]),true),'unscheduled task without urgent deadline');
$low=study_recommendations(['journal_days'=>3,'journal_plan'=>100,'journal_actual'=>69]);
check(in_array('Уточните оценку трудоемкости',array_column($low,'title'),true),'below 70 percent threshold');
$edge=study_recommendations(['journal_days'=>3,'journal_plan'=>100,'journal_actual'=>70]);
check(!in_array('Уточните оценку трудоемкости',array_column($edge,'title'),true),'70 percent boundary');
$high=study_recommendations(['journal_days'=>3,'journal_plan'=>100,'journal_actual'=>131]);
check(in_array('Проверьте перегрузку',array_column($high,'title'),true),'above 130 percent threshold');
$edge=study_recommendations(['journal_days'=>3,'journal_plan'=>100,'journal_actual'=>130]);
check(!in_array('Проверьте перегрузку',array_column($edge,'title'),true),'130 percent boundary');
$short=study_recommendations(['journal_days'=>2,'journal_plan'=>100,'journal_actual'=>10]);
check(!in_array('Уточните оценку трудоемкости',array_column($short,'title'),true),'two days insufficient for comparison');
$zero=study_recommendations(['journal_days'=>4,'journal_plan'=>0,'journal_actual'=>100]);
check(!in_array('Проверьте перегрузку',array_column($zero,'title'),true),'zero plan not interpreted as overload');
check(in_array('focus',$pages(['active'=>1]),true),'active task and no focus session');
check(in_array('learning',$pages(['questions'=>3,'correct'=>2]),true),'incorrect answer triggers review');
check(!in_array('learning',$pages(['questions'=>3,'correct'=>3]),true),'all correct no repeat advice');
check($pages(['active'=>1,'journal_days'=>7,'journal_plan'=>100,'journal_actual'=>100,'sessions'=>3])===['weekly_review'],'balanced account gets neutral next step');

check(allowed_upload_extension('file.PDF','application/pdf'),'case-insensitive extension');
check(!allowed_upload_extension('script.php','text/plain'),'PHP extension denied even if plain text');
check(!allowed_upload_extension('file.jpg','application/pdf'),'extension and MIME must agree');
