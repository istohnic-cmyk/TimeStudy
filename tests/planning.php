<?php
declare(strict_types=1);
require __DIR__.'/../app/study.php';
require __DIR__.'/../app/planning.php';
require __DIR__.'/../app/progress.php';
require __DIR__.'/../app/calendar_export.php';
require __DIR__.'/../app/planning_actions.php';

function same(mixed $actual, mixed $expected, string $name): void
{
    if ($actual !== $expected) {
        throw new RuntimeException('FAIL '.$name.': '.var_export($actual,true).' expected '.var_export($expected,true));
    }
    echo 'PASS: '.$name.PHP_EOL;
}
function invalid(callable $function, string $name): void
{
    try {
        $function();
    } catch (DomainException) {
        echo 'PASS: '.$name.PHP_EOL;
        return;
    }
    throw new RuntimeException('FAIL '.$name);
}
function sample_task(int $id, int $minutes, string $due, int $importance=1, int $urgency=0, string $status='open'): array
{
    return ['id'=>$id,'title'=>'Задача '.$id,'estimate'=>$minutes,'due_date'=>$due,'importance'=>$importance,'urgency'=>$urgency,'status'=>$status];
}
function sample_block(int $start, int $end, string $day='2026-12-14', ?int $task=null, string $kind='study'): array
{
    return ['id'=>1,'day'=>$day,'start_minute'=>$start,'end_minute'=>$end,'task_id'=>$task,'kind'=>$kind,'title'=>'Учебный блок'];
}
same(week_mask([1,3,5]),21,'weekday bitmask');
same(week_mask([1,1,7]),65,'duplicate weekday ignored');
invalid(fn()=>week_mask([]),'empty weekday mask rejected');
invalid(fn()=>week_mask([8]),'invalid weekday rejected');
invalid(fn()=>week_mask([[]]),'non-scalar weekday rejected');
same(habit_due(21,'2026-12-14','2026-12-16'),true,'scheduled Wednesday');
same(habit_due(21,'2026-12-14','2026-12-17'),false,'unscheduled Thursday');
same(habit_due(127,'2026-12-14','2026-12-13'),false,'before start');
$habit=['weekdays'=>21,'start_date'=>'2026-12-14'];
same(habit_summary($habit,['2026-12-14','2026-12-18'],'2026-12-14','2026-12-20'),['planned'=>3,'done'=>2,'rate'=>67,'streak'=>1,'best'=>1],'habit completion and streak');
same(habit_summary($habit,['2026-12-14','2026-12-16'],'2026-12-14','2026-12-20')['best'],2,'best streak across non-scheduled days');
invalid(fn()=>habit_summary($habit,[],'2026-12-20','2026-12-14'),'reversed habit period');
invalid(fn()=>validate_day('2026-02-30'),'invalid calendar date');
same(free_intervals([],540,720),[[540,720]],'empty calendar');
same(free_intervals([sample_block(600,650),sample_block(580,620)],540,720),[[540,580],[650,720]],'overlapping occupied intervals merged');
same(free_intervals([sample_block(480,550),sample_block(700,800)],540,720),[[550,700]],'clip busy blocks at workday edges');
same(free_intervals([sample_block(500,800)],540,720),[],'fully occupied day');
invalid(fn()=>free_intervals([],720,540),'reversed workday');
$tasks=[sample_task(1,75,'2026-12-14'),sample_task(2,45,'2026-12-15')];
$p=plan_week($tasks,[sample_block(600,630,'2026-12-14',null,'class')],'2026-12-14',540,720,120,45,10,'2026-12-14');
same(array_column($p['slots'],'task_id'),[1,1,2,2],'deadlines then remaining task');
same($p['slots'][0]['start_minute'],540,'first free slot');
same($p['slots'][1]['start_minute'],630,'no overlap with class');
same($p['slots'][3]['day'],'2026-12-15','daily study limit respected');
same($p['unplaced'],[],'all tasks placed');
$p=plan_week([sample_task(3,60,'2026-12-14')],[sample_block(540,570,'2026-12-14',3)],'2026-12-14',540,720,120,45,10,'2026-12-14');
same(array_sum(array_map(fn($s)=>$s['end_minute']-$s['start_minute'],$p['slots'])),30,'existing scheduled minutes subtracted');
$p=plan_week([sample_task(1,60,'2026-12-13')],[],'2026-12-14',540,720,120,45,10,'2026-12-14');
same(count($p['slots']),0,'overdue task not silently rescheduled');
same($p['unplaced'][0]['minutes'],60,'unplaced effort retained');
$p=plan_week([sample_task(1,30,'2026-12-14',0),sample_task(2,30,'2026-12-14',1)],[],'2026-12-14',540,720,120,45,10,'2026-12-14');
same(array_column($p['slots'],'task_id'),[2,1],'importance breaks equal deadline');
same($p['slots'][1]['start_minute'],580,'rest gap inserted');
$p=plan_week([sample_task(1,60,'2026-12-14')],[],'2026-12-14',540,720,120,45,10,'2026-12-14',660);
same($p['slots'][0]['start_minute'],660,'does not schedule in past today');
same(plan_week([sample_task(1,60,'2026-12-14',1,0,'done')],[],'2026-12-14',540,720,120,45,10,'2026-12-14')['slots'],[],'completed tasks excluded');
invalid(fn()=>plan_week([],[],'2026-12-14',540,720,0,45,10,'2026-12-14'),'invalid daily limit');
$metrics=review_metrics(['planning'=>2,'priorities'=>4,'focus'=>2,'recovery'=>4]);
same($metrics['average'],3,'mean self-assessment');
same(array_keys($metrics['weak']),['Планирование','Концентрация'],'all lowest aspects selected');
invalid(fn()=>review_metrics(['planning'=>6,'priorities'=>4,'focus'=>2,'recovery'=>4]),'invalid self-assessment');
same(step_summary([['done'=>1,'minutes'=>30],['done'=>0,'minutes'=>50]]),['total'=>2,'done'=>1,'minutes'=>80,'remaining'=>50,'percent'=>50],'step completion summary');
same(step_summary([])['percent'],0,'no steps');
$lessons=[['id'=>1,'slug'=>'time','title'=>'Время'],['id'=>2,'slug'=>'plan','title'=>'План']];
$questions=[['id'=>11,'lesson_id'=>1],['id'=>12,'lesson_id'=>1],['id'=>13,'lesson_id'=>2]];
$attempts=[['id'=>2,'question_id'=>11,'is_correct'=>1],['id'=>1,'question_id'=>11,'is_correct'=>0],['id'=>3,'question_id'=>12,'is_correct'=>1],['id'=>4,'question_id'=>13,'is_correct'=>0]];
$course=summarize_course($lessons,$questions,$attempts,[['lesson_id'=>1]],[['lesson_id'=>1,'state'=>'accepted','score'=>8]]);
same($course[0]['answered'],2,'repeat attempt does not double-count');
same($course[0]['correct'],2,'latest answer wins independently of input order');
same($course[0]['complete'],true,'all three mastery criteria');
same($course[1]['complete'],false,'incomplete lesson');
same(progress_totals($course),['lessons'=>2,'read'=>1,'complete'=>1,'accepted'=>1,'questions'=>3,'correct'=>2],'course totals');
same(course_export($course)[1],['Время','Да',2,2,2,'Принято',8],'course export row');
same(deadline_status('2026-12-13','2026-12-14')['code'],'late','late deadline');
same(deadline_status('2026-12-14','2026-12-14')['code'],'today','today deadline');
same(deadline_status('2026-12-17','2026-12-14')['code'],'soon','three day deadline');
same(deadline_status('2026-12-18','2026-12-14')['code'],'later','later deadline');
same(count(deadline_groups([sample_task(1,30,'2026-12-14',1,0,'done')],'2026-12-14')['today']),0,'finished excluded from deadlines');
same(utc_slot('2026-12-14',540),'20261214T060000Z','Moscow to UTC');
same(utc_slot('2026-12-14',1440),'20261214T210000Z','midnight next day');
same(ical_text("а,б;в\nг"),'а\\,б\\;в\\nг','calendar text escaping');
$line='SUMMARY:'.str_repeat('Учеба ',25);
$folded=ical_fold($line);
same(str_replace("\r\n ",'',$folded),$line,'UTF-8 calendar unfolding');
same(max(array_map('strlen',explode("\r\n",$folded)))<=75,true,'calendar line byte limit');
$ical=make_ical([sample_block(540,600)],'example.test','20261210T120000Z');
same(str_contains($ical,'DTSTART:20261214T060000Z'),true,'calendar start in UTC');
same(str_contains($ical,'END:VCALENDAR'),true,'calendar terminator');
same(substr_count($ical,'BEGIN:VEVENT'),1,'one calendar event');
invalid(fn()=>make_ical([sample_block(600,540)],'example.test'),'invalid calendar interval');
