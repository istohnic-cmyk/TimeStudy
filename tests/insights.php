<?php
require __DIR__.'/../app/assessment.php';
require __DIR__.'/../app/insights.php';
function verify_insight(bool $ok,string $name): void {
 if(!$ok) throw new RuntimeException($name);
 echo "PASS: $name\n";
}
$empty=diary_insights([]);
verify_insight($empty['n']===0&&$empty['mae']===null&&$empty['ratio']===null,'missing diary is not zero');
$d=diary_insights([['day'=>'2026-12-01','planned_minutes'=>60,'actual_minutes'=>90],['day'=>'2026-12-03','planned_minutes'=>60,'actual_minutes'=>30]]);
verify_insight($d['n']===2&&count($d['days'])===2,'missing day excluded');
verify_insight($d['planned']===120&&$d['actual']===120&&$d['delta']===0,'total deviation may cancel');
verify_insight($d['mae']===30.0&&$d['ratio']===100.0,'absolute error does not cancel');
verify_insight($d['over']===1&&$d['under']===1&&$d['equal']===0,'direction counters');
$d=diary_insights([['day'=>'2026-12-01','planned_minutes'=>0,'actual_minutes'=>20]]);
verify_insight($d['ratio']===null&&$d['mae']===20.0,'zero denominator undefined');
$d=diary_insights([['day'=>'2026-12-01','planned_minutes'=>0,'actual_minutes'=>0]]);
verify_insight($d['n']===1&&$d['equal']===1&&$d['mae']===0.0,'recorded zero valid observation');
$a=assessment_trend([]);
verify_insight($a['first']===null&&$a['last']===null&&$a['difference']===null,'no assessment');
$a=assessment_trend([['score'=>0]]);
verify_insight($a['first']===0&&$a['last']===0&&$a['difference']===null,'one attempt no comparison');
$a=assessment_trend([['score'=>8],['score'=>3]]);
verify_insight($a['difference']===-5,'decline not clipped');
$a=assessment_trend([['score'=>2],['score'=>4],['score'=>8]]);
verify_insight($a['difference']===6&&$a['n']===3,'first versus last');
$c=cohort_insights(0,[]);
verify_insight($c['coverage']===null&&$c['latest_mean']===null,'empty group');
$c=cohort_insights(5,[]);
verify_insight($c['coverage']===0.0&&$c['delta_mean']===null,'no assessed students');
$c=cohort_insights(5,[['first_score'=>8,'last_score'=>8,'attempts'=>1],['first_score'=>1,'last_score'=>5,'attempts'=>2],['first_score'=>8,'last_score'=>6,'attempts'=>3]]);
verify_insight($c['tested']===3&&$c['repeat']===2&&$c['coverage']===60.0,'unique students and repeat subset');
verify_insight($c['latest_mean']===6.33,'latest all students');
verify_insight($c['first_repeat_mean']===4.5&&$c['last_repeat_mean']===5.5&&$c['delta_mean']===1.0,'paired means not composition bias');
verify_insight($c['up']===1&&$c['down']===1&&$c['same']===0,'direction of paired change');
$c=cohort_insights(1,[['first_score'=>0,'last_score'=>0,'attempts'=>1]]);
verify_insight($c['latest_mean']===0.0&&$c['delta_mean']===null,'single zero score included without paired comparison');
verify_insight(insight_value(null)==='—'&&insight_value(0)==='0','display null distinct from zero');
