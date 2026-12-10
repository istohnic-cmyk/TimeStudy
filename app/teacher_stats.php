<?php
declare(strict_types=1);

function teacher_summary(array $lessons,int $students,array $reads,array $questions,array $answers,array $works): array
{
    $result=[];
    foreach($lessons as $lesson) {
        $id=(int)$lesson['id'];
        $result[$id]=['id'=>$id,'title'=>$lesson['title'],'students'=>$students,
            'read'=>0,'questions'=>0,'answered'=>0,'correct'=>0,'pending'=>0,
            'revision'=>0,'accepted'=>0,'average'=>null];
    }
    foreach($reads as $row) {
        $id=(int)$row['lesson_id'];
        if(isset($result[$id])) $result[$id]['read']=(int)$row['n'];
    }
    foreach($questions as $row) {
        $id=(int)$row['lesson_id'];
        if(isset($result[$id])) $result[$id]['questions']=(int)$row['n'];
    }
    foreach($answers as $row) {
        $id=(int)$row['lesson_id'];
        if(!isset($result[$id])) continue;
        $result[$id]['answered']=(int)$row['n'];
        $result[$id]['correct']=(int)$row['correct_n'];
    }
    foreach($works as $row) {
        $id=(int)$row['lesson_id'];
        $state=$row['state'];
        if(!isset($result[$id])||!in_array($state,['pending','revision','accepted'],true)) continue;
        $result[$id][$state]=(int)$row['n'];
        if($state==='accepted' && $row['mean_score']!==null) $result[$id]['average']=round((float)$row['mean_score'],1);
    }
    foreach($result as &$row) {
        $row['read_rate']=$students>0?round(100*$row['read']/$students):null;
        $row['answer_rate']=$row['answered']>0?round(100*$row['correct']/$row['answered']):null;
        $row['coverage']=$students>0 && $row['questions']>0?round(100*$row['answered']/($students*$row['questions'])):null;
    }
    unset($row);
    return array_values($result);
}

function selected_group(array $actor): ?int
{
    if(!isset($_GET['group_id']) || $_GET['group_id']==='') return null;
    $id=get_positive_id($_GET,'group_id');
    permitted_group($actor,$id);
    return $id;
}

function teacher_course_stats(array $actor,?int $groupId=null): array
{
    if($groupId!==null) permitted_group($actor,$groupId);
    [$scope,$params]=group_scope($actor,'u.id',$groupId);
    $filter="r.code='student' AND $scope";
    $students=(int)one("SELECT COUNT(*) AS n FROM users u JOIN roles r ON r.id=u.role_id WHERE $filter",$params)['n'];
    $lessons=rows('SELECT id,title FROM lessons WHERE published=1 ORDER BY id');
    $reads=rows("SELECT p.lesson_id,COUNT(*) AS n FROM lesson_progress p JOIN users u ON u.id=p.user_id JOIN roles r ON r.id=u.role_id WHERE $filter GROUP BY p.lesson_id",$params);
    $questions=rows('SELECT lesson_id,COUNT(*) AS n FROM quiz_questions GROUP BY lesson_id');
    $answers=rows("SELECT q.lesson_id,COUNT(*) AS n,SUM(a.is_correct) AS correct_n FROM quiz_attempts a JOIN (SELECT user_id,question_id,MAX(id) AS latest FROM quiz_attempts GROUP BY user_id,question_id) b ON b.latest=a.id JOIN quiz_questions q ON q.id=a.question_id JOIN users u ON u.id=a.user_id JOIN roles r ON r.id=u.role_id WHERE $filter GROUP BY q.lesson_id",$params);
    $works=rows("SELECT s.lesson_id,s.state,COUNT(*) AS n,AVG(s.score) AS mean_score FROM submissions s JOIN users u ON u.id=s.user_id JOIN roles r ON r.id=u.role_id WHERE $filter GROUP BY s.lesson_id,s.state",$params);
    return ['students'=>$students,'lessons'=>teacher_summary($lessons,$students,$reads,$questions,$answers,$works)];
}

function teacher_rate(?float $number): string
{
    return $number===null?'—':number_format($number,0,',',' ').'%';
}

function teacher_export_data(array $data): array
{
    $output=[['Урок','Студентов','Изучили','Охват чтения','Вопросов','Ответов','Верных','Охват ответов','Точность','На проверке','Доработка','Принято','Средний балл']];
    foreach($data['lessons'] as $r) {
        $output[]=[$r['title'],$r['students'],$r['read'],teacher_rate($r['read_rate']),$r['questions'],$r['answered'],$r['correct'],teacher_rate($r['coverage']),teacher_rate($r['answer_rate']),$r['pending'],$r['revision'],$r['accepted'],$r['average']??'—'];
    }
    return $output;
}

function render_teacher_stats(array $actor): void
{
    $groupId=selected_group($actor);
    $data=teacher_course_stats($actor,$groupId);
    $lessons=$data['lessons'];
    ?>
    <p class="lead">Сводные результаты опубликованного курса. Личные задачи, конспекты и календарь обучающихся не отображаются.</p>
    <form method="get" class="form panel">
        <input type="hidden" name="page" value="teacher_stats">
        <?php select_field('group_id','Учебная группа',[''=>'Все доступные группы']+group_choices(accessible_groups($actor)),$groupId??''); ?>
        <button type="submit">Показать</button>
    </form>
    <div class="cards">
        <?php score_card('Студентов',$data['students'],'Студенты в пределах выбранного доступа'); ?>
        <?php score_card('Уроков',count($lessons),'Опубликованные материалы'); ?>
        <?php score_card('Ожидают проверки',array_sum(array_column($lessons,'pending')),'Практические работы'); ?>
        <?php score_card('Работ принято',array_sum(array_column($lessons,'accepted')),'По всем урокам'); ?>
    </div>
    <section class="panel">
        <h2>Сводный отчет по урокам</h2>
        <p>Охват ответов — доля отвеченных пар «студент — вопрос»; точность — доля верных среди последних ответов. Пропуск ответа не считается ошибкой. Знак «—» означает отсутствие данных для расчета.</p>
        <div class="toolbar"><a class="button" href="<?=h(url('teacher_export',$groupId===null?[]:['group_id'=>$groupId]))?>">Скачать XLSX</a><a href="<?=h(url('review_work'))?>">Перейти к проверке работ</a></div>
    </section>
    <?php empty_note($lessons,'Нет опубликованных уроков.'); ?>
    <div class="cards teacher-stats-grid">
        <?php foreach($lessons as $r): ?>
            <article class="panel teacher-stat" data-lesson="<?=$r['id']?>">
                <h2><?=h($r['title'])?></h2>
                <dl class="teacher-metrics">
                    <div><dt>Изучили материал</dt><dd data-metric="read"><?=$r['read']?> / <?=$r['students']?></dd></div>
                    <div><dt>Охват чтения</dt><dd><?=h(teacher_rate($r['read_rate']))?></dd></div>
                    <div><dt>Последние ответы</dt><dd data-metric="answered"><?=$r['answered']?> / <?=$r['students']*$r['questions']?></dd></div>
                    <div><dt>Охват ответов</dt><dd><?=h(teacher_rate($r['coverage']))?></dd></div>
                    <div><dt>Точность ответов</dt><dd data-metric="accuracy"><?=h(teacher_rate($r['answer_rate']))?></dd></div>
                    <div><dt>Ожидают проверки</dt><dd><?=$r['pending']?></dd></div>
                    <div><dt>На доработке</dt><dd><?=$r['revision']?></dd></div>
                    <div><dt>Принято</dt><dd data-metric="accepted"><?=$r['accepted']?></dd></div>
                    <div><dt>Средний балл принятых работ</dt><dd data-metric="average"><?=h($r['average']??'—')?><?php if($r['average']!==null): ?> / 10<?php endif; ?></dd></div>
                </dl>
                <?php if($r['read_rate']!==null): ?><progress max="100" value="<?=$r['read_rate']?>" aria-label="Охват чтения"></progress><?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
    <p class="muted">Показатели формируются на момент запроса, с учетом выбранной группы и прав доступа. Администратор без фильтра видит всех студентов, преподаватель — только студентов своих групп. Повторные попытки не увеличивают охват.</p>
    <?php
}
