<?php
require __DIR__.'/../app/simulator.php';
require __DIR__.'/../app/custom_scenarios.php';
function check_custom(bool $ok,string $label): void {if(!$ok) throw new RuntimeException($label); echo "PASS: $label\n";}
$tasks=[['name'=>'A','duration'=>'30','deadline'=>'45','points'=>'6'],['name'=>'B','duration'=>'40','deadline'=>'85','points'=>'4']];
$case=custom_case('Test','Context',100,15,$tasks);
check_custom(simulator_optimum($case)['score']===10,'custom optimum');
check_custom(simulator_evaluate($case,[2,1])['score']===4,'late task not scored');
check_custom(simulator_evaluate($case,[1,2])['score']===10,'optimal order');
check_custom(custom_case('Test','Context',100,15,[...$tasks,['name'=>'','duration'=>'','deadline'=>'','points'=>'']])===$case,'blank optional row ignored');
foreach([[$tasks,100,100],[$tasks,20,0],[[...$tasks,$tasks[0]],100,15],[[...$tasks,['name'=>'C','duration'=>'','deadline'=>'50','points'=>'1']],100,15],[$tasks,100,90],[[$tasks[0]],100,15],[[...$tasks,['name'=>'C','duration'=>[], 'deadline'=>50,'points'=>1]],100,15]] as [$raw,$budget,$reserve]) {
    try {custom_case('Test','Context',$budget,$reserve,$raw);$ok=false;} catch(DomainException $e) {$ok=true;}
    check_custom($ok,'invalid scenario rejected');
}
foreach(['01',-1,[],true,'1.5',2147483648] as $bad) {try {custom_number($bad,1,2147483647);$ok=false;} catch(DomainException $e) {$ok=true;}check_custom($ok,'invalid integer rejected');}
check_custom(custom_number('2147483647',1,2147483647)===2147483647,'valid integer upper bound');
check_custom(custom_status([],'2026-12-09','2026-12-10')==='Просрочено','overdue without submission');
check_custom(custom_status([],'2026-12-10','2026-12-10')==='Не начато','due today not overdue');
check_custom(custom_status([['created_at'=>'2026-12-12 10:00:00'],['created_at'=>'2026-12-10 23:59:00']],'2026-12-10','2026-12-12')==='Сдано в срок','first attempt determines deadline');
check_custom(custom_status([['created_at'=>'2026-12-11 00:00:00']],'2026-12-10','2026-12-12')==='Сдано после срока','late first attempt');
