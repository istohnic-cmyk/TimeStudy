<?php
require __DIR__.'/../app/groups.php';
require __DIR__.'/../app/gradebook.php';
$n=0;
function expect_grade(bool $ok,string $label):void {
    global $n;
    if(!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
    $n++;
}
$today='2026-12-10';
$items=[['state'=>'accepted','score'=>8,'due_date'=>'2026-12-01'],['state'=>'accepted','score'=>9,'due_date'=>'2026-12-11'],['state'=>'revision','score'=>4,'due_date'=>'2026-12-09'],['state'=>'pending','score'=>null,'due_date'=>'2026-12-09'],['state'=>null,'score'=>null,'due_date'=>'2026-12-09'],['state'=>null,'score'=>null,'due_date'=>$today]];
$s=gradebook_summary($items,$today);
expect_grade($s['total']===6,'assigned pairs');
expect_grade($s['accepted']===2,'accepted count');
expect_grade($s['pending']===1,'pending count');
expect_grade($s['revision']===1,'revision count');
expect_grade($s['overdue']===2,'overdue excludes pending and today');
expect_grade($s['average']===8.5,'mean only accepted');
expect_grade(gradebook_summary([],$today)['average']===null,'empty group has no mean');
expect_grade(event_label('resubmitted')==='Работа отправлена повторно','resubmission label');
expect_grade(event_label('unknown')==='Неизвестное событие','unknown label');
$r=$items[4]+['student_name'=>'Иван','lesson_title'=>'Урок','reviewed_at'=>null];
$export=gradebook_export([$r],$today);
expect_grade($export[1][3]==='Просрочено' && $export[1][4]==='—','export distinguishes missing score');
echo "TOTAL: $n checks\n";
