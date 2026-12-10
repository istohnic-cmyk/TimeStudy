<?php
require __DIR__.'/../app/simulator.php';
$n=0;
function verify_sim(bool $ok,string $msg): void {
    global $n;
    if(!$ok) throw new RuntimeException($msg);
    echo "PASS: $msg\n"; $n++;
}
$cases=simulator_cases(); $case=$cases[1];
verify_sim(count($cases)===3,'three fictional scenarios');
verify_sim(simulator_order($case,[1=>2,2=>1,3=>0,4=>0,5=>4])===[2,1,5],'rank order with gaps');
verify_sim(simulator_order($case,array_fill(1,5,'0'))===[],'all tasks deferred');
verify_sim(simulator_order($case,[1=>'1',2=>'2',3=>'3',4=>'0',5=>'0'])===[1,2,3],'HTTP rank values');
foreach([[1,2],array_fill(1,5,1),[1=>[],2=>0,3=>0,4=>0,5=>0],[1=>-1,2=>0,3=>0,4=>0,5=>0],[1=>6,2=>0,3=>0,4=>0,5=>0],[1=>true,2=>0,3=>0,4=>0,5=>0],[1=>'01',2=>0,3=>0,4=>0,5=>0],[1=>0,2=>0,3=>0,4=>0,6=>0]] as $bad) {
    try {simulator_order($case,$bad);$ok=false;} catch(DomainException $e) {$ok=true;}
    verify_sim($ok,'invalid rank set rejected');
}
$r=simulator_evaluate($case,[1,2,3]);
verify_sim($r['score']===18&&$r['used']===95&&$r['free']===35&&$r['reserve']===20,'on-time schedule and reserve');
$r=simulator_evaluate($case,[2,1]);
verify_sim($r['score']===8&&$r['results'][1]['state']==='late','late deadline gives zero points');
$r=simulator_evaluate($case,[1,2,3,4,5]);
verify_sim($r['used']===130&&$r['free']===0&&$r['results'][4]['state']==='no_time','exact budget and overflow');
$r=simulator_evaluate($case,[2,3,4,5,1]);
verify_sim($r['results'][3]['state']==='no_time'&&$r['results'][4]['state']==='late'&&$r['used']===130,'shorter task after overflow can run');
$r=simulator_evaluate($case,[]);
verify_sim($r['score']===0&&$r['used']===0&&count($r['results'])===5,'empty schedule is zero');
foreach([[1,1],[9],['1']] as $bad) {
    try {simulator_evaluate($case,$bad);$ok=false;} catch(DomainException $e) {$ok=true;}
    verify_sim($ok,'invalid ordered task IDs rejected');
}
foreach($cases as $id=>$scenario) {
    $best=simulator_optimum($scenario); $actual=simulator_evaluate($scenario,$best['order']);
    verify_sim($actual['score']===$best['score']&&$actual['used']===$best['used'],'optimum reconstructs scenario '.$id);
    verify_sim($actual['used']+$actual['free']+$actual['reserve']===$scenario['budget'],'budget conserved scenario '.$id);
    verify_sim($best['score']>=simulator_evaluate($scenario,array_reverse(array_keys($scenario['tasks'])))['score'],'reference bounds reverse plan '.$id);
    echo 'REFERENCE: '.$id.' score='.$best['score'].' used='.$best['used'].' order='.json_encode($best['order'])."\n";
}
verify_sim(simulator_optimum($cases[1])['score']===21,'known optimum case one');
verify_sim(simulator_optimum($cases[2])['score']===18,'known optimum case two');
verify_sim(simulator_optimum($cases[3])['score']===25,'known optimum case three');
echo "TOTAL: $n checks\n";
