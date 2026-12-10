<?php
declare(strict_types=1);
require __DIR__.'/../app/teacher_stats.php';
$n=0;
function check_stats(bool $ok,string $name):void {
    global $n;
    if(!$ok) throw new RuntimeException($name);
    $n++;
    echo "PASS: $name\n";
}
$lessons=[['id'=>1,'title'=>'План'],['id'=>2,'title'=>'Цели']];
$rows=teacher_summary($lessons,4,[['lesson_id'=>1,'n'=>3],['lesson_id'=>99,'n'=>9]],
    [['lesson_id'=>1,'n'=>2]], [['lesson_id'=>1,'n'=>5,'correct_n'=>4]],
    [['lesson_id'=>1,'state'=>'accepted','n'=>2,'mean_score'=>8.25],['lesson_id'=>1,'state'=>'pending','n'=>1,'mean_score'=>null],['lesson_id'=>1,'state'=>'revision','n'=>1,'mean_score'=>4],['lesson_id'=>1,'state'=>'unknown','n'=>9,'mean_score'=>10]]);
$r=$rows[0];
check_stats(count($rows)===2,'published lessons only');
check_stats($r['read']===3,'reader count');
check_stats($r['read_rate']===75.0,'reading rate');
check_stats($r['coverage']===63.0,'question coverage rounded');
check_stats($r['answer_rate']===80.0,'correct answer rate');
check_stats($r['average']===8.3,'average accepted score rounded');
check_stats($r['accepted']===2 && $r['pending']===1 && $r['revision']===1,'distinct submission states');
check_stats($rows[1]['read_rate']===0.0,'not started lesson with registered students');
check_stats($rows[1]['coverage']===null && $rows[1]['answer_rate']===null,'no questions or attempts');
check_stats($rows[1]['average']===null,'no accepted works');
$empty=teacher_summary($lessons,0,[],[],[],[])[0];
check_stats($empty['read_rate']===null && $empty['coverage']===null && $empty['answer_rate']===null,'zero denominator handled');
check_stats(teacher_rate(null)==='—' && teacher_rate(0.0)==='0%','distinguish zero from no data');
$export=teacher_export_data(['lessons'=>$rows]);
check_stats(count($export)===3 && count($export[0])===13 && count($export[1])===13,'export columns align');
check_stats($export[1][3]==='75%' && $export[1][7]==='63%' && $export[1][8]==='80%','export calculated metrics');
check_stats($export[2][12]==='—','export missing average');
echo "TOTAL: $n checks\n";
