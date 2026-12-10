<?php
declare(strict_types=1);
require __DIR__.'/../app/security.php';
require __DIR__.'/../app/agenda.php';
function verify(bool $ok,string $label): void {if(!$ok) throw new RuntimeException($label); echo "PASS: $label\n";}
$tasks=[['id'=>1,'due_date'=>'2026-12-09','status'=>'open','estimate'=>30],['id'=>2,'due_date'=>'2026-12-10','status'=>'open','estimate'=>45],['id'=>3,'due_date'=>'2026-12-10','status'=>'done','estimate'=>20],['id'=>4,'due_date'=>'2026-12-11','status'=>'open','estimate'=>90]];
$blocks=[['id'=>1,'start_minute'=>540,'end_minute'=>600,'kind'=>'class'],['id'=>2,'start_minute'=>600,'end_minute'=>660,'kind'=>'study'],['id'=>3,'start_minute'=>720,'end_minute'=>750,'kind'=>'study']];
$sessions=[['state'=>'finished','actual_seconds'=>1200],['state'=>'running','actual_seconds'=>600]];
$r=agenda_summary($tasks,$blocks,$sessions,'2026-12-10',600);
verify(count($r['due'])===1,'one active due today');
verify(count($r['overdue'])===1,'one overdue');
verify($r['estimate']===75,'active estimate excludes future and completed');
verify($r['completed']===1,'completed due today');
verify($r['busy']===150,'total calendar occupancy');
verify($r['study']===90,'only study intervals counted');
verify($r['active']['id']===2,'adjacent interval boundary');
verify($r['next']['id']===3,'next interval');
verify($r['focused']===1200,'only finished focus sessions');
verify(agenda_summary([],$blocks,[],'2026-12-11',-1)['next']['id']===1,'future day first event');
verify(agenda_summary([],$blocks,[],'2026-12-09',1440)['next']===null,'past day no future event');
verify(agenda_summary([],[],[],'2026-12-10',600)['busy']===0,'empty calendar');
verify(agenda_day(['day'=>'2028-02-29'])==='2028-02-29','valid leap date');
foreach([['day'=>'2026-02-29'],['day'=>['2026-12-10']]] as $bad) {try {agenda_day($bad); throw new RuntimeException('expected rejection');} catch(DomainException) {verify(true,'invalid agenda date rejected');}}
verify(get_positive_id(['id'=>'42'],'id')===42,'valid ID');
foreach([[],['id'=>['1']],['id'=>'0'],['id'=>'2147483648'],['id'=>'1x']] as $bad) {try {get_positive_id($bad,'id'); throw new RuntimeException('expected rejection');} catch(DomainException) {verify(true,'invalid ID rejected');}}
