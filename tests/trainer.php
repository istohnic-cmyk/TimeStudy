<?php
require __DIR__.'/../app/trainer.php';
$n=0;
function trainer_check(bool $ok,string $label):void {
    global $n;
    if(!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n"; $n++;
}
$cases=trainer_cases();
trainer_check(count($cases)===12,'12 distinct cases');
foreach($cases as $id=>$case) {
    trainer_check(count($case[3])===3 && count($case[5])===3,'three choices and explanations '.$id);
    foreach($case[3] as $choice=>$text) {
        $evaluation=trainer_evaluate($id,$choice);
        trainer_check($evaluation['correct']===($choice===$case[4]),'server scoring '.$id.':'.$choice);
    }
}
foreach([[0,0],[1,3],[99,1],[1,-1]] as [$id,$choice]) {
    try {trainer_evaluate($id,$choice); $rejected=false;} catch(DomainException $e) {$rejected=true;}
    trainer_check($rejected,'invalid choice/case rejected');
}
$empty=trainer_summary([]);
trainer_check($empty['first_rate']===null&&$empty['latest_rate']===null,'empty no rate');
$attempts=[['case_id'=>1,'is_correct'=>0],['case_id'=>1,'is_correct'=>1],['case_id'=>2,'is_correct'=>1]];
$s=trainer_summary($attempts);
trainer_check($s['covered']===2&&$s['first']===1&&$s['latest']===2,'repeat does not inflate coverage');
trainer_check($s['first_rate']===50.0&&$s['latest_rate']===100.0,'matched first and latest rate');
trainer_check($s['achievements']['Первый шаг']&&!$s['achievements']['Все ситуации'],'partial achievement');
$all=[]; foreach($cases as $id=>$case) $all[]=['case_id'=>$id,'is_correct'=>1];
$s=trainer_summary($all);
trainer_check($s['achievements']['Уверенное решение'],'full coverage and correct');
$all[]=['case_id'=>1,'is_correct'=>0];
trainer_check(!trainer_summary($all)['achievements']['Уверенное решение'],'latest wrong removes current mastery');
echo "TOTAL: $n checks\n";
