<?php
declare(strict_types=1);

function validate_day(string $input): DateTimeImmutable
{
    $day = DateTimeImmutable::createFromFormat('!Y-m-d', $input);
    if (!$day || $day->format('Y-m-d') !== $input) {
        throw new DomainException('Введите дату в формате ГГГГ-ММ-ДД.');
    }
    return $day;
}

function week_mask(array $days): int
{
    $mask = 0;
    foreach ($days as $day) {
        if (!is_scalar($day) || !preg_match('/^[1-7]$/D', (string)$day)) {
            throw new DomainException('Некорректный день недели.');
        }
        $mask |= 1 << ((int)$day - 1);
    }
    if ($mask === 0) {
        throw new DomainException('Выберите хотя бы один день недели.');
    }
    return $mask;
}

function habit_due(int $mask, string $start, string $day): bool
{
    $date = validate_day($day);
    return $day >= $start && (bool)($mask & (1 << ((int)$date->format('N') - 1)));
}

function habit_summary(array $habit, array $checked, string $first, string $last): array
{
    $from = validate_day($first);
    $to = validate_day($last);
    if ($from > $to || $from->diff($to)->days > 366) {
        throw new DomainException('Период привычки недопустим.');
    }
    $set = array_fill_keys($checked, true);
    $planned = 0;
    $done = 0;
    $streak = 0;
    $best = 0;
    for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) {
        $key = $d->format('Y-m-d');
        if (!habit_due((int)$habit['weekdays'], $habit['start_date'], $key)) {
            continue;
        }
        $planned++;
        if (isset($set[$key])) {
            $done++;
            $streak++;
            $best = max($best, $streak);
        } else {
            $streak = 0;
        }
    }
    return [
        'planned' => $planned,
        'done' => $done,
        'rate' => completion_rate($done, $planned),
        'streak' => $streak,
        'best' => $best,
    ];
}

function free_intervals(array $blocks, int $start, int $end): array
{
    if ($start < 0 || $end > 1440 || $start >= $end) {
        throw new DomainException('Проверьте границы рабочего дня.');
    }
    usort($blocks, fn($a, $b) => (int)$a['start_minute'] <=> (int)$b['start_minute']);
    $cursor = $start;
    $free = [];
    foreach ($blocks as $block) {
        $a = max($start, (int)$block['start_minute']);
        $b = min($end, (int)$block['end_minute']);
        if ($a >= $b || $b <= $cursor) {
            continue;
        }
        if ($a > $cursor) {
            $free[] = [$cursor, $a];
        }
        $cursor = max($cursor, $b);
    }
    if ($cursor < $end) {
        $free[] = [$cursor, $end];
    }
    return $free;
}

function task_order(array $a, array $b): int
{
    return [$a['due_date'], -(int)$a['importance'], -(int)$a['urgency'], (int)$a['id']]
        <=> [$b['due_date'], -(int)$b['importance'], -(int)$b['urgency'], (int)$b['id']];
}

function plan_week(array $tasks, array $blocks, string $first, int $start, int $end, int $daily, int $session, int $rest, string $today, int $nowMinute = 0): array
{
    $firstDay = validate_day($first);
    validate_day($today);
    if ($daily < 15 || $daily > 720 || $session < 15 || $session > 120 || $rest < 0 || $rest > 30) {
        throw new DomainException('Недопустимая длительность учебных интервалов.');
    }
    if ($nowMinute < 0 || $nowMinute > 1440) {
        throw new DomainException('Недопустимое текущее время.');
    }
    free_intervals([], $start, $end);
    $byDay = [];
    $already = [];
    foreach ($blocks as $block) {
        $byDay[$block['day']][] = $block;
        if (!empty($block['task_id']) && $block['day'] >= $today) {
            $already[(int)$block['task_id']] = ($already[(int)$block['task_id']] ?? 0)
                + (int)$block['end_minute'] - (int)$block['start_minute'];
        }
    }
    $tasks = array_values(array_filter($tasks, fn($t) => $t['status'] === 'open'));
    usort($tasks, 'task_order');
    $slots = [];
    $remaining = [];
    foreach ($tasks as $task) {
        $remaining[(int)$task['id']] = max(0, (int)$task['estimate'] - ($already[(int)$task['id']] ?? 0));
    }
    for ($i = 0; $i < 7; $i++) {
        $day = $firstDay->modify('+'.$i.' days')->format('Y-m-d');
        if ($day < $today) {
            continue;
        }
        $availableStart = $day === $today ? max($start, $nowMinute) : $start;
        if ($availableStart >= $end) {
            continue;
        }
        $existing = $byDay[$day] ?? [];
        $used = 0;
        foreach ($existing as $block) {
            if (in_array($block['kind'], ['study','class'], true)) {
                $used += (int)$block['end_minute'] - (int)$block['start_minute'];
            }
        }
        $budget = max(0, $daily - $used);
        foreach (free_intervals($existing, $availableStart, $end) as [$a, $b]) {
            $cursor = $a;
            foreach ($tasks as $task) {
                $id = (int)$task['id'];
                if ($task['due_date'] < $day) {
                    continue;
                }
                while ($remaining[$id] > 0 && $budget > 0 && $cursor < $b) {
                    $length = min($session, $remaining[$id], $budget, $b - $cursor);
                    if ($length < min(15, $remaining[$id])) {
                        break;
                    }
                    $slots[] = [
                        'day' => $day,
                        'task_id' => $id,
                        'title' => $task['title'],
                        'start_minute' => $cursor,
                        'end_minute' => $cursor + $length,
                    ];
                    $remaining[$id] -= $length;
                    $budget -= $length;
                    $cursor += $length + $rest;
                }
                if ($cursor >= $b || !$budget) {
                    break;
                }
            }
        }
    }
    $unplaced = [];
    foreach ($tasks as $task) {
        $id = (int)$task['id'];
        if ($remaining[$id] > 0) {
            $unplaced[] = ['id'=>$id, 'title'=>$task['title'], 'due_date'=>$task['due_date'], 'minutes'=>$remaining[$id]];
        }
    }
    return ['slots'=>$slots, 'unplaced'=>$unplaced];
}

function review_metrics(array $scores): array
{
    $labels = [
        'planning' => 'Планирование',
        'priorities' => 'Приоритеты',
        'focus' => 'Концентрация',
        'recovery' => 'Восстановление',
    ];
    $advice = [
        'planning' => 'В конце дня выделите 10 минут на три задачи завтрашнего дня.',
        'priorities' => 'Распределите задачи по матрице Эйзенхауэра до начала работы.',
        'focus' => 'Начните с одного интервала концентрации без уведомлений.',
        'recovery' => 'Внесите перерывы в календарь наравне с учебными блоками.',
    ];
    $lowest = 6;
    $weak = [];
    $total = 0;
    foreach ($labels as $key => $label) {
        $score = filter_var($scores[$key] ?? null, FILTER_VALIDATE_INT);
        if ($score === false || $score < 1 || $score > 5) {
            throw new DomainException('Оценка по шкале должна быть от 1 до 5.');
        }
        $total += $score;
        if ($score < $lowest) {
            $weak = [];
            $lowest = $score;
        }
        if ($score === $lowest) {
            $weak[$label] = $advice[$key];
        }
    }
    return ['average'=>$total / count($labels), 'weak'=>$weak];
}

function step_summary(array $steps): array
{
    $done = 0;
    $estimate = 0;
    $remaining = 0;
    foreach ($steps as $step) {
        $estimate += (int)$step['minutes'];
        if ((int)$step['done'] === 1) {
            $done++;
        } else {
            $remaining += (int)$step['minutes'];
        }
    }
    return [
        'total'=>count($steps),
        'done'=>$done,
        'minutes'=>$estimate,
        'remaining'=>$remaining,
        'percent'=>completion_rate($done, count($steps)),
    ];
}
