<?php
require __DIR__.'/../app/portfolio.php';
function pcheck(bool $ok,string $label): void {if(!$ok) throw new RuntimeException($label); echo "PASS: $label\n";}
$empty=portfolio_attempt_summary([],8);
pcheck($empty===['count'=>0,'first'=>null,'last'=>null,'best'=>null,'maximum'=>8,'delta'=>null],'empty result is missing, not zero');
$real=portfolio_attempt_summary(['0','8','4'],8);
pcheck($real===['count'=>3,'first'=>0,'last'=>4,'best'=>8,'maximum'=>8,'delta'=>4],'first last best with a real zero');
pcheck(portfolio_score(null,8)==='—','missing score label');
pcheck(portfolio_score(0,8)==='0 / 8','zero score label');
pcheck(portfolio_attempt_summary([8,2],8)['delta']===-6,'negative improvement retained');
pcheck(portfolio_attempt_summary([4],8)['delta']===0,'single attempt delta');
try {portfolio_attempt_summary([],0); $ok=false;} catch(DomainException $e) {$ok=true;} pcheck($ok,'invalid maximum rejected');
$route=[['rank'=>3],['rank'=>0,'name'=>'Тема','reasons'=>['Ошибка'],'exercise'=>'Повторить','tool'=>'trainer']];
$sim=[['id'=>1,'title'=>'Первый','count'=>1,'last'=>2,'maximum'=>8],['id'=>2,'title'=>'Второй','count'=>0,'last'=>null,'maximum'=>5],['id'=>3,'title'=>'Третий','count'=>1,'last'=>5,'maximum'=>5]];
$assigned=[['id'=>4,'title'=>'Задание','count'=>0,'due_date'=>'2026-12-27'],['id'=>5,'title'=>'Готовое','count'=>1]];
$next=portfolio_next($route,$sim,$assigned);
pcheck(count($next)===4,'only unfinished or imperfect steps recommended');
pcheck($next[0]['title']==='Тема'&&$next[0]['reason']==='Ошибка','route reason retained');
pcheck($next[1]['params']===['scenario_id'=>4]&&$next[1]['page']==='assigned_scenarios','assignment links scoped');
pcheck($next[2]['params']===['case_id'=>1]&&str_contains($next[2]['reason'],'2 / 8'),'simulation gap described');
pcheck($next[3]['params']===['case_id'=>2],'missing simulation linked');
pcheck(portfolio_next([],[],[])===[],'no fabricated recommendation');
