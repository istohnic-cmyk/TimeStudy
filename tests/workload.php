<?php
declare(strict_types=1);
require __DIR__.'/../app/core.php';
require __DIR__.'/../app/security.php';
require __DIR__.'/../app/study.php';
require __DIR__.'/../app/planning.php';
require __DIR__.'/../app/workload.php';
$count=0;
function expect(bool $condition,string $label): void {
 global $count;
 if(!$condition) throw new RuntimeException($label);
 echo 'PASS: '.$label.PHP_EOL; $count++;
}
function rejected(callable $fn,string $label): void {
 try {$fn();} catch(DomainException $e) {expect(true,$label); return;}
 throw new RuntimeException($label);
}
$input=['days'=>5,'daily'=>180,'fixed'=>300,'required'=>480,'reserve'=>15,'session'=>25];
$r=workload_result($input);
expect($r['gross']===900,'gross weekly minutes');
expect($r['capacity']===510,'capacity after mandatory and reserve');
expect($r['buffer']===90,'reserve');
expect($r['free']===30,'remaining after tasks');
expect($r['sessions']===20,'round up session count');
$r=workload_result(array_replace($input,['required'=>700]));
expect($r['gap']===190 && $r['daily_extra']===38,'weekly shortage');
$r=workload_result(array_replace($input,['fixed'=>1000]));
expect($r['capacity']===0 && $r['fixed_gap']===100,'mandatory activities exceed budget');
expect(workload_result(array_replace($input,['fixed'=>899,'reserve'=>1]))['capacity']===0,'round reserve upward');
expect(workload_result(array_replace($input,['required'=>0]))['sessions']===0,'no tasks');
rejected(fn()=>workload_result(array_replace($input,['days'=>0])),'invalid day count');
rejected(fn()=>workload_result(array_replace($input,['daily'=>['180']])),'array number rejected');
rejected(fn()=>workload_result(array_replace($input,['reserve'=>51])),'reserve bounded');
$dates=recurring_dates('2026-12-07',2,['1','3','5']);
expect($dates===['2026-12-07','2026-12-09','2026-12-11','2026-12-14','2026-12-16','2026-12-18'],'repeat across two weeks');
expect(count(recurring_dates('2026-12-07',12,[1,2,3,4,5,6,7]))===84,'maximum 84 dates');
expect(recurring_dates('2026-12-09',1,[1])===['2026-12-14'],'period not calendar week');
expect(recurring_dates('2026-12-07',1,[1,1])===['2026-12-07'],'duplicate weekdays deduplicated');
expect(recurring_dates('2026-12-28',2,[1])===['2026-12-28','2027-01-04'],'year boundary');
rejected(fn()=>recurring_dates('2026-02-30',1,[1]),'invalid date');
rejected(fn()=>recurring_dates('2026-12-07',13,[1]),'maximum weeks');
rejected(fn()=>recurring_dates('2026-12-07',1,[]),'empty weekdays');
$existing=[['day'=>'2026-12-07','start_minute'=>510,'end_minute'=>540,'title'=>'Adjacent'],['day'=>'2026-12-09','start_minute'=>570,'end_minute'=>630,'title'=>'Busy']];
$p=recurring_preview($dates,540,600,$existing);
expect(count($p['available'])===5,'adjacent free, intersecting busy');
expect($p['conflicts']===['2026-12-09'=>['Busy']],'conflict title and date');
rejected(fn()=>recurring_preview($dates,600,540,[]),'invalid interval');
$f=task_filters(['q'=>'  100%_!  ','filter'=>'overdue','category'=>'42','sort'=>'priority','p'=>'2']);
[$where,$params,$order]=task_query_parts(7,$f,'2026-12-10');
expect(str_contains($where,'t.user_id=?') && $params[0]===7,'owner scope required');
expect(str_contains($where,'t.due_date<?') && $params[1]==='2026-12-10','overdue dates');
expect($params===[7,'2026-12-10',42,'%100!%!_!!%'],'literal wildcard escaping');
expect(str_starts_with($order,'t.importance DESC'),'priority order');
expect(task_filters(['sort'=>'DROP TABLE tasks'])['sort']==='due','sort whitelist');
expect(task_filters([])['p']===1,'default page');
rejected(fn()=>task_filters(['q'=>['x']]),'array search rejected');
rejected(fn()=>task_filters(['category'=>'0']),'category positive');
rejected(fn()=>task_filters(['p'=>'-1']),'negative pagination rejected');
rejected(fn()=>task_filters(['q'=>str_repeat('а',101)]),'search character length');
echo "TOTAL: $count\n";
