<?php
require __DIR__.'/../app/study.php';
require __DIR__.'/../app/analytics.php';
function assert_equal(mixed $actual,mixed $expected,string $name): void {
    if ($actual !== $expected) throw new RuntimeException('FAIL '.$name.': '.var_export($actual,true));
    echo 'PASS: '.$name.PHP_EOL;
}
function rejects(callable $test,string $name): void {
    try {$test();} catch(DomainException) {echo 'PASS: '.$name.PHP_EOL;return;}
    throw new RuntimeException('FAIL '.$name);
}
assert_equal(minute_of_day('00:00'),0,'midnight');
assert_equal(minute_of_day('09:35'),575,'time conversion');
assert_equal(minute_of_day('23:59'),1439,'last minute');
rejects(fn()=>minute_of_day('24:00'),'reject invalid hour');
rejects(fn()=>minute_of_day('12:60'),'reject invalid minute');
rejects(fn()=>minute_of_day('9:00'),'reject ambiguous format');
assert_equal(clock_label(575),'09:35','time label');
assert_equal(week_start('2026-12-10')->format('Y-m-d'),'2026-12-07','week Thursday');
assert_equal(week_start('2026-12-13')->format('Y-m-d'),'2026-12-07','week Sunday');
rejects(fn()=>week_start('2026-02-30'),'invalid week date');
assert_equal(overlapping(540,600,600,660),false,'adjacent blocks');
assert_equal(overlapping(540,600,599,660),true,'one-minute overlap');
assert_equal(overlapping(540,600,550,560),true,'contained block');
assert_equal(overlapping(540,600,480,540),false,'previous adjacent block');
assert_equal(duration_delta(120,90),-30,'negative variance');
assert_equal(duration_delta(60,75),15,'positive variance');
assert_equal(completion_rate(0,0),0,'zero tasks');
assert_equal(completion_rate(2,3),67,'completion rounding');
rejects(fn()=>period_dates('2026-12-10','2026-12-09'),'reversed report period');
rejects(fn()=>period_dates('2026-01-01','2026-05-01'),'too long report period');
rejects(fn()=>period_dates('2026-02-30','2026-03-05'),'invalid report date');
[$a,$b]=period_dates('2026-12-09','2026-12-11');
$s=daily_series([
    ['due_date'=>'2026-12-10','estimate'=>60,'status'=>'done'],
    ['due_date'=>'2026-12-10','estimate'=>30,'status'=>'open'],
    ['due_date'=>'2026-12-12','estimate'=>20,'status'=>'open'],
],[['day'=>'2026-12-10','seconds'=>1500]],[['day'=>'2026-12-10','minutes'=>45]],$a,$b);
assert_equal(count($s),3,'include empty days');
assert_equal($s['2026-12-10'],['tasks'=>2,'done'=>1,'planned'=>90,'focus'=>1500,'scheduled'=>45],'aggregate separate indicators');
assert_equal($s['2026-12-09']['tasks'],0,'empty day');
assert_equal(period_export_data($s)[2],['2026-12-10',2,1,90,45,25.0],'export correct row');
