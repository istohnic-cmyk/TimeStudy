<?php
require __DIR__.'/../app/groups.php';
$n=0;
foreach([[null,'2026-12-10','2026-12-10','Не отправлено'],[null,'2026-12-09','2026-12-10','Просрочено'],['accepted','2026-12-09','2026-12-10','Принято'],['pending','2026-12-09','2026-12-10','На проверке'],['revision','2026-12-10','2026-12-10','На доработке'],['revision','2026-12-09','2026-12-10','Доработка: срок истек']] as [$state,$due,$today,$expected]) {
 if(assignment_status($state,$due,$today)!==$expected) throw new RuntimeException($expected);
 echo 'PASS: assignment status '.$expected."\n"; $n++;
}
[$scope,$params]=group_scope(['role'=>'admin','id'=>1],'u.id');
if($scope!=='1=1'||$params!==[]) throw new RuntimeException('admin scope');
echo "PASS: admin scope\n"; $n++;
[$scope,$params]=group_scope(['role'=>'teacher','id'=>7],'u.id',3);
if($params!==[7,3]||!str_contains($scope,'sg.teacher_id=?')||!str_contains($scope,'sg.id=?')) throw new RuntimeException('teacher scope');
echo "PASS: teacher group scope\n"; $n++;
echo "TOTAL: $n checks\n";
