<?php
require __DIR__.'/../app/trainer.php';
require __DIR__.'/../app/assessment.php';
$n=0;
function check_assessment(bool $ok,string $label): void {
 global $n;
 if(!$ok) throw new RuntimeException($label);
 echo "PASS: $label\n"; $n++;
}
$bank=assessment_bank();
$all=[]; $wrong=[];
foreach($bank as $id=>$q) { $all[$id]=$q[3]; $wrong[$id]=($q[3]+1)%3; }
check_assessment(count($bank)===8,'eight distinct assessment questions');
check_assessment(assessment_score($all)['score']===8,'perfect score');
check_assessment(assessment_score($wrong)['score']===0,'all wrong score');
check_assessment(assessment_score(array_map('strval',$all))['score']===8,'HTTP string answers');
foreach(assessment_score($all)['topics'] as $topic) check_assessment($topic['correct']===2 && $topic['total']===2,'balanced bank '.$topic['name']);
foreach($bank as $id=>$q) {
 foreach($q[2] as $choice=>$text) {
  $a=$all; $a[$id]=$choice;
  check_assessment(assessment_score($a)['score']===($choice===$q[3]?8:7),'scoring '.$id.':'.$choice);
 }
}
foreach([[],array_slice($all,0,7,true),$all+[9=>0],array_replace($all,[1=>[]]),array_replace($all,[1=>9]),array_replace($all,[1=>'01']),array_replace($all,[1=>true]),array_replace($all,[1=>1.0]),array_replace($all,[1=>-1])] as $bad) {
 try { assessment_score($bad); $reject=false; } catch(DomainException $e) { $reject=true; }
 check_assessment($reject,'reject malformed answers');
}
$empty=trainer_summary([]);
$route=learning_route($empty,null);
check_assessment(count($route)===4&&count(array_filter($route,fn($r)=>$r['rank']===1))===4,'empty route incomplete not wrong');
$partial=trainer_summary([['case_id'=>7,'is_correct'=>0]]);
check_assessment(learning_route($partial,null)[0]['key']==='focus','trainer mistake prioritized');
$test=$all; $test[7]=1; $test[8]=0;
$route=learning_route($empty,assessment_score($test));
check_assessment($route[0]['key']==='reflection'&&$route[0]['errors']===2,'assessment errors prioritized');
$full=[]; foreach(trainer_cases() as $id=>$q) $full[]=['case_id'=>$id,'is_correct'=>1];
$complete=trainer_summary($full);
check_assessment(count(array_filter(learning_route($complete,null),fn($r)=>$r['rank']===2))===4,'assessment missing');
check_assessment(count(array_filter(learning_route($complete,assessment_score($all)),fn($r)=>$r['rank']===3))===4,'complete route practice');
check_assessment(assessment_latest([])===null,'empty assessment history');
check_assessment(assessment_latest([['answers_json'=>json_encode($wrong)],['answers_json'=>json_encode($all)]])['score']===8,'latest assessment not first');
echo "TOTAL: $n checks\n";
