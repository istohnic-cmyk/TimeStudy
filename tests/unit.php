<?php
require __DIR__.'/../app/core.php';
require __DIR__.'/../app/export.php';
function verify(bool $ok,string $name): void {
 if(!$ok) throw new RuntimeException('FAIL: '.$name);
 echo 'PASS: '.$name.PHP_EOL;
}
verify(h('<script>')==='&lt;script&gt;','HTML escaping');
verify(quadrant(1,1)==='Выполнить','quadrant 1');
verify(quadrant(1,0)==='Запланировать','quadrant 2');
verify(quadrant(0,1)==='Сократить / делегировать','quadrant 3');
verify(quadrant(0,0)==='Исключить','quadrant 4');
$_POST=['due'=>'2026-12-27','number'=>'25'];
verify(date_value('due')==='2026-12-27','valid date');
verify(integer('number',1,120)===25,'valid duration');
$_POST['due']='2026-02-30';
try {date_value('due'); throw new RuntimeException('invalid date accepted');} catch(DomainException $e) {echo "PASS: invalid date rejected\n";}
$_POST['number']='0';
try {integer('number',1,120); throw new RuntimeException('invalid duration accepted');} catch(DomainException $e) {echo "PASS: invalid duration rejected\n";}
verify(xml_text('a & b')==='a &amp; b','XML escaping');
file_put_contents(__DIR__.'/test.xlsx',make_xlsx([['Задача','Срок'],['Тест & проверка','2026-12-27']]));
verify(substr(file_get_contents(__DIR__.'/test.xlsx'),0,2)==='PK','XLSX ZIP signature');
file_put_contents(__DIR__.'/test.docx',make_docx([['Задача','Срок'],['Тест & проверка','2026-12-27']]));
verify(substr(file_get_contents(__DIR__.'/test.docx'),0,2)==='PK','DOCX ZIP signature');
