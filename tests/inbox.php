<?php
declare(strict_types=1);
require __DIR__.'/../app/inbox.php';
function verify(bool $condition,string $name): void {
    if(!$condition) throw new RuntimeException($name);
    echo 'PASS: '.$name.PHP_EOL;
}
$day='2026-12-10';
$tasks=[
 ['id'=>1,'title'=>'Вчера','due_date'=>'2026-12-09','status'=>'open'],
 ['id'=>2,'title'=>'Сегодня','due_date'=>'2026-12-10','status'=>'open'],
 ['id'=>3,'title'=>'Завтра','due_date'=>'2026-12-11','status'=>'open'],
 ['id'=>4,'title'=>'Граница','due_date'=>'2026-12-13','status'=>'open'],
 ['id'=>5,'title'=>'Позже','due_date'=>'2026-12-14','status'=>'open'],
 ['id'=>6,'title'=>'Готово','due_date'=>'2026-12-09','status'=>'done'],
];
$goals=[['id'=>1,'title'=>'Цель','target_date'=>'2026-12-12','achieved'=>0],['id'=>2,'title'=>'Выполнено','target_date'=>'2026-12-10','achieved'=>1]];
$reviews=[['id'=>1,'title'=>'Урок','state'=>'revision','reviewed_at'=>'2026-12-10 12:00:00','score'=>4,'review'=>'Исправить'],['id'=>2,'title'=>'Урок 2','state'=>'accepted','reviewed_at'=>'2026-12-10 13:00:00','score'=>8,'review'=>'Принято'],['id'=>3,'title'=>'Урок 3','state'=>'pending','reviewed_at'=>null,'score'=>null,'review'=>null]];
$feedback=[['id'=>1,'status'=>'closed','response'=>'Ответ','created_at'=>'2026-12-09 01:00:00'],['id'=>2,'status'=>'new','response'=>null,'created_at'=>'2026-12-09 01:00:00']];
$items=inbox_events($tasks,$goals,$reviews,$feedback,$day);
$by=[];
foreach($items as $item) $by[$item['kind'].':'.$item['id']]=$item;
verify(count($items)===8,'only actionable and answered sources');
verify(!isset($by['task:5'],$by['task:6'])&&!isset($by['task:5'])&&!isset($by['task:6']),'far future and completed tasks excluded');
verify(isset($by['task:4']),'three-day boundary inclusive');
verify($by['task:1']['title']==='Просроченная задача','overdue label');
verify($by['task:2']['title']==='Срок задачи сегодня','today label');
verify($by['task:3']['title']==='Срок задачи в ближайшие три дня','upcoming label');
verify($by['review:1']['priority']===1 && $by['review:2']['priority']===3,'revision priority');
verify($by['feedback:1']['page']==='profile','feedback links to profile');
verify(!isset($by['goal:2'])&&!isset($by['review:3'])&&!isset($by['feedback:2']),'closed goal and pending responses excluded');
verify($items[0]['priority']===1 && end($items)['priority']===4,'priority sorting');
verify(count(array_unique(array_column($items,'fingerprint')))===count($items),'source fingerprints unique');
verify(strlen($by['task:1']['fingerprint'])===64,'hex fingerprint length');
verify($items===inbox_events($tasks,$goals,$reviews,$feedback,$day),'deterministic event generation');
$reads=[['source_kind'=>'task','source_id'=>1,'fingerprint'=>$by['task:1']['fingerprint']]];
$read=inbox_apply_reads($items,$reads);
verify(count(array_filter($read,fn($i)=>$i['read']))===1,'one mark applies only to matching source');
verify(count(array_filter(inbox_apply_reads($items,[]),fn($i)=>$i['read']))===0,'empty read set');
$next=inbox_events($tasks,$goals,$reviews,$feedback,'2026-12-11');
$nextMap=[];foreach($next as $item) $nextMap[$item['kind'].':'.$item['id']]=$item;
verify($nextMap['task:1']['fingerprint']===$by['task:1']['fingerprint'],'overdue notification does not repeat each day');
verify($nextMap['task:2']['fingerprint']!==$by['task:2']['fingerprint'],'today becomes overdue');
verify($nextMap['task:3']['fingerprint']!==$by['task:3']['fingerprint'],'upcoming becomes today');
$tasks[0]['due_date']='2026-12-12';
$updated=inbox_apply_reads(inbox_events($tasks,$goals,$reviews,$feedback,$day),$reads);
verify(count(array_filter($updated,fn($i)=>$i['read']))===0,'changed deadline invalidates old read state');
$old=$by['review:1']['fingerprint']; $reviews[0]['review']='Дополнить расчет';
$updated=inbox_events($tasks,$goals,$reviews,$feedback,$day);
$event=array_values(array_filter($updated,fn($i)=>$i['kind']==='review'&&$i['id']===1))[0];
verify($event['fingerprint']!==$old,'review text change invalidates old mark');
verify(inbox_events([],[],[],[],$day)===[],'empty inbox');
