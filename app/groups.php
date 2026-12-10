<?php
declare(strict_types=1);

// Only administrators manage enrollment. Teachers see their current groups.
function group_scope(array $actor,string $studentColumn,?int $groupId=null): array
{
    if(!in_array($studentColumn,['u.id','s.user_id','submissions.user_id'],true)) throw new LogicException('Invalid scope column');
    if($actor['role']==='admin' && $groupId===null) return ['1=1',[]];
    $sql="EXISTS (SELECT 1 FROM group_members gm JOIN study_groups sg ON sg.id=gm.group_id WHERE gm.student_id=$studentColumn";
    $params=[];
    if($actor['role']!=='admin') {
        $sql.=' AND sg.teacher_id=?';
        $params[]=(int)$actor['id'];
    }
    if($groupId!==null) {
        $sql.=' AND sg.id=?';
        $params[]=$groupId;
    }
    return [$sql.')',$params];
}

function accessible_groups(array $actor): array
{
    $sql='SELECT g.id,g.name,g.teacher_id,u.name AS teacher_name FROM study_groups g JOIN users u ON u.id=g.teacher_id';
    return $actor['role']==='admin'
        ? rows($sql.' ORDER BY g.name')
        : rows($sql.' WHERE g.teacher_id=? ORDER BY g.name',[(int)$actor['id']]);
}

function permitted_group(array $actor,int $id): array
{
    foreach(accessible_groups($actor) as $group) {
        if((int)$group['id']===$id) return $group;
    }
    throw new DomainException('Учебная группа недоступна.');
}

function group_role_user(int $id,string $role): void
{
    if(!one('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.code=?',[$id,$role])) {
        throw new DomainException('Выберите пользователя с необходимой ролью.');
    }
}

function group_choices(array $groups): array
{
    $out=[];
    foreach($groups as $group) $out[$group['id']]=$group['name'];
    return $out;
}

function group_user_choices(string $role): array
{
    $out=[];
    foreach(rows('SELECT u.id,u.name,u.email FROM users u JOIN roles r ON r.id=u.role_id WHERE r.code=? ORDER BY u.name,u.id',[$role]) as $r) {
        $out[$r['id']]=$r['name'].' — '.$r['email'];
    }
    return $out;
}

function group_action(string $action,array $actor): void
{
    $uid=(int)$actor['id'];
    if(in_array($action,['group_create','group_teacher','group_enroll','group_remove'],true)) {
        require_user(['admin']);
        if($action==='group_create') {
            $teacher=integer('teacher_id',1,2147483647);
            group_role_user($teacher,'teacher');
            $name=value('name',100);
            query('INSERT INTO study_groups(name,teacher_id) VALUES(?,?)',[$name,$teacher]);
            audit($uid,$action,$name);
        } elseif($action==='group_teacher') {
            $id=integer('group_id',1,2147483647);
            permitted_group($actor,$id);
            $teacher=integer('teacher_id',1,2147483647);
            group_role_user($teacher,'teacher');
            query('UPDATE study_groups SET teacher_id=? WHERE id=?',[$teacher,$id]);
            audit($uid,$action,(string)$id);
        } elseif($action==='group_enroll') {
            $id=integer('group_id',1,2147483647);
            permitted_group($actor,$id);
            $student=integer('student_id',1,2147483647);
            group_role_user($student,'student');
            query('INSERT INTO group_members(student_id,group_id) VALUES(?,?) ON DUPLICATE KEY UPDATE group_id=VALUES(group_id),joined_at=CURRENT_TIMESTAMP',[$student,$id]);
            audit($uid,$action,$student.':'.$id);
        } else {
            $id=integer('group_id',1,2147483647);
            $student=integer('student_id',1,2147483647);
            query('DELETE FROM group_members WHERE student_id=? AND group_id=?',[$student,$id]);
            audit($uid,$action,$student.':'.$id);
        }
        flash('Изменения сохранены.');
        redirect('admin_groups');
    }
    if($action==='group_assign') {
        require_user(['admin','teacher']);
        $group=integer('group_id',1,2147483647);
        $lesson=integer('lesson_id',1,2147483647);
        $due=date_value('due_date');
        $instructions=value('instructions',2000);
        db()->beginTransaction();
        try {
            $record=one('SELECT id,teacher_id FROM study_groups WHERE id=? FOR UPDATE',[$group]);
            if(!$record || ($actor['role']!=='admin' && (int)$record['teacher_id']!==$uid)) throw new DomainException('Учебная группа недоступна.');
            if(!one('SELECT id FROM lessons WHERE id=? AND published=1',[$lesson])) throw new DomainException('Урок недоступен.');
            query('INSERT INTO group_assignments(group_id,lesson_id,due_date,instructions) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE due_date=VALUES(due_date),instructions=VALUES(instructions)',[$group,$lesson,$due,$instructions]);
            audit($uid,$action,$group.':'.$lesson);
            db()->commit();
        } catch(Throwable $e) {
            if(db()->inTransaction()) db()->rollBack();
            throw $e;
        }
        flash('Задание сохранено.');
        redirect('teacher_groups');
    }
}

function assignment_status(?string $state,string $due,string $today): string
{
    if($state==='accepted') return 'Принято';
    if($state==='pending') return 'На проверке';
    if($state==='revision') return $due<$today?'Доработка: срок истек':'На доработке';
    return $due<$today?'Просрочено':'Не отправлено';
}

function group_student_assignments(int $uid): array
{
    return rows('SELECT a.id,a.due_date,a.instructions,l.title,l.published,g.name AS group_name,s.state,s.score,s.review FROM group_members m JOIN study_groups g ON g.id=m.group_id JOIN group_assignments a ON a.group_id=g.id JOIN lessons l ON l.id=a.lesson_id LEFT JOIN submissions s ON s.lesson_id=a.lesson_id AND s.user_id=m.student_id WHERE m.student_id=? ORDER BY a.due_date,a.id',[$uid]);
}

function render_group_assignments(array $actor): void
{
    if($actor['role']!=='student') {echo '<p>Раздел предназначен для студентов.</p>';return;}
    $items=group_student_assignments((int)$actor['id']);
    ?>
    <p class="lead">Задания вашей текущей учебной группы. Результат берется из последней практической работы по соответствующему уроку.</p>
    <?php empty_note($items,'Нет назначенных заданий. Обратитесь к администратору для зачисления в группу.'); ?>
    <?php foreach($items as $item): ?>
        <article class="panel">
            <h2><?=h($item['title'])?></h2>
            <p><?=h($item['group_name'])?> · Срок: <?=h($item['due_date'])?></p>
            <p class="status-label"><?=h(assignment_status($item['state'],$item['due_date'],date('Y-m-d')))?></p>
            <p><?=nl2br(h($item['instructions']))?></p>
            <?php if($item['score']!==null): ?><p>Балл: <?=h($item['score'])?> / 10. <?=h($item['review'])?></p><?php endif; ?>
            <?php if((int)$item['published']===1): ?><a href="<?=h(url('practice'))?>">Открыть практикум</a><?php else: ?><p>Урок временно закрыт.</p><?php endif; ?>
        </article>
    <?php endforeach;
}

function render_admin_groups(array $actor): void
{
    $groups=accessible_groups($actor);
    $teachers=group_user_choices('teacher');
    $students=group_user_choices('student');
    ?>
    <p class="lead">Каждый студент состоит не более чем в одной группе. Перевод меняет доступ преподавателей к учебным результатам, но не удаляет работы.</p>
    <section class="panel"><h2>Создание группы</h2>
    <?php if($teachers): start_form('group_create');
        field('name','Название группы','text','','maxlength="100"');
        select_field('teacher_id','Преподаватель',$teachers);
        end_form('Создать группу');
    else: ?><p>Сначала назначьте преподавателя в разделе пользователей.</p><?php endif; ?>
    </section>
    <?php if($groups && $students): ?>
        <section class="panel"><h2>Зачисление или перевод</h2>
        <?php start_form('group_enroll');
        select_field('group_id','Группа',group_choices($groups));
        select_field('student_id','Студент',$students);
        end_form('Сохранить зачисление'); ?>
        </section>
    <?php endif; ?>
    <?php empty_note($groups,'Группы пока не созданы.'); ?>
    <?php foreach($groups as $g): ?>
        <article class="panel"><h2><?=h($g['name'])?></h2><p>Преподаватель: <?=h($g['teacher_name'])?></p>
        <?php if($teachers): start_form('group_teacher');hidden_field('group_id',$g['id']);select_field('teacher_id','Ответственный преподаватель',$teachers,$g['teacher_id']);end_form('Изменить преподавателя');endif; ?>
        <h3>Состав группы</h3>
        <?php $members=rows("SELECT u.id,u.name FROM group_members m JOIN users u ON u.id=m.student_id JOIN roles r ON r.id=u.role_id WHERE m.group_id=? AND r.code='student' ORDER BY u.name",[$g['id']]);
        empty_note($members,'В группе нет студентов.'); ?>
        <?php foreach($members as $member): ?><div class="toolbar"><span><?=h($member['name'])?></span><?=action_form('group_remove',['group_id'=>$g['id'],'student_id'=>$member['id']],'Исключить')?></div><?php endforeach; ?>
        </article>
    <?php endforeach;
}

function render_teacher_groups(array $actor): void
{
    $groups=accessible_groups($actor);
    $lessons=[];
    foreach(rows('SELECT id,title FROM lessons WHERE published=1 ORDER BY id') as $l) $lessons[$l['id']]=$l['title'];
    ?>
    <p class="lead">Назначьте практикум группе и задайте срок. Одна запись на урок и группу; повторное назначение обновляет срок и пояснение, не удаляя работы.</p>
    <?php empty_note($groups,'Нет доступных групп. Администратор назначает преподавателя.'); ?>
    <?php if($groups && $lessons): ?>
        <section class="panel"><h2>Назначить или обновить задание</h2>
        <?php start_form('group_assign');select_field('group_id','Группа',group_choices($groups));select_field('lesson_id','Урок',$lessons);field('due_date','Срок','date',date('Y-m-d'));area('instructions','Пояснение к работе','',2000);end_form('Сохранить задание'); ?>
        </section>
    <?php endif; ?>
    <?php foreach($groups as $g): ?>
        <section class="panel"><h2><?=h($g['name'])?></h2>
        <?php $members=rows("SELECT u.id,u.name FROM group_members m JOIN users u ON u.id=m.student_id JOIN roles r ON r.id=u.role_id WHERE m.group_id=? AND r.code='student' ORDER BY u.name",[$g['id']]); ?>
        <p>Студентов: <?=count($members)?> · <a href="<?=h(url('teacher_stats',['group_id'=>$g['id']]))?>">Аналитика группы</a></p>
        <?php $assignments=rows('SELECT a.*,l.title FROM group_assignments a JOIN lessons l ON l.id=a.lesson_id WHERE a.group_id=? ORDER BY a.due_date,a.id',[$g['id']]);empty_note($assignments,'Задания не назначены.'); ?>
        <?php foreach($assignments as $a): ?>
            <article class="panel"><h3><?=h($a['title'])?></h3><p>Срок: <?=h($a['due_date'])?> · <?=nl2br(h($a['instructions']))?></p>
            <?php $results=rows("SELECT u.name,s.state,s.score FROM group_members m JOIN users u ON u.id=m.student_id JOIN roles r ON r.id=u.role_id LEFT JOIN submissions s ON s.user_id=u.id AND s.lesson_id=? WHERE m.group_id=? AND r.code='student' ORDER BY u.name",[$a['lesson_id'],$g['id']]); ?>
            <?php foreach($results as $r): ?><p><?=h($r['name'])?> — <?=h(assignment_status($r['state'],$a['due_date'],date('Y-m-d')))?><?php if($r['score']!==null): ?> · <?=h($r['score'])?> / 10<?php endif; ?></p><?php endforeach; ?>
            </article>
        <?php endforeach; ?>
        </section>
    <?php endforeach;
}
