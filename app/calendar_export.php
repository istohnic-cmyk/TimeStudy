<?php
declare(strict_types=1);

function ical_text(string $text): string
{
    $text = str_replace('\\', '\\\\', $text);
    $text = str_replace(["\r\n", "\r", "\n"], '\\n', $text);
    return str_replace([';',','], ['\\;','\\,'], $text);
}

function ical_fold(string $line): string
{
    if (!preg_match('//u', $line)) {
        throw new DomainException('Текст календаря должен быть в UTF-8.');
    }
    $characters = preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY);
    $parts = [];
    $part = '';
    foreach ($characters as $char) {
        if (strlen($part.$char) > 75) {
            $parts[] = $part;
            $part = ' ';
        }
        $part .= $char;
    }
    $parts[] = $part;
    return implode("\r\n", $parts);
}

function utc_slot(string $day, int $minute): string
{
    validate_day($day);
    if ($minute < 0 || $minute > 1440) {
        throw new DomainException('Недопустимое время календаря.');
    }
    $local = new DateTimeImmutable($day.' 00:00:00', new DateTimeZone('Europe/Moscow'));
    return $local->modify('+'.$minute.' minutes')->setTimezone(new DateTimeZone('UTC'))->format('Ymd\\THis\\Z');
}

function make_ical(array $blocks, string $domain, ?string $stamp = null): string
{
    $domain = preg_replace('/[^a-zA-Z0-9.\-]/', '', $domain) ?: 'timestudy.local';
    $stamp = $stamp ?? gmdate('Ymd\\THis\\Z');
    $lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//TimeStudy//Учебный календарь//RU',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'X-WR-CALNAME:TimeStudy',
    ];
    foreach ($blocks as $block) {
        $start = (int)$block['start_minute'];
        $end = (int)$block['end_minute'];
        if ($start >= $end) {
            throw new DomainException('Некорректный учебный интервал.');
        }
        $lines[] = 'BEGIN:VEVENT';
        $lines[] = 'UID:'.hash('sha256', (string)$block['id'].'|'.$domain).'@'.$domain;
        $lines[] = 'DTSTAMP:'.$stamp;
        $lines[] = 'DTSTART:'.utc_slot($block['day'],$start);
        $lines[] = 'DTEND:'.utc_slot($block['day'],$end);
        $lines[] = 'SUMMARY:'.ical_text($block['title']);
        $lines[] = 'DESCRIPTION:'.ical_text(block_types()[$block['kind']]??'Учебный интервал');
        $lines[] = 'END:VEVENT';
    }
    $lines[] = 'END:VCALENDAR';
    return implode("\r\n", array_map('ical_fold', $lines))."\r\n";
}

function render_calendar_download(int $uid): never
{
    $week = week_start((string)($_GET['week']??date('Y-m-d')));
    $first = $week->format('Y-m-d');
    $last = $week->modify('+6 days')->format('Y-m-d');
    $blocks = rows('SELECT id,title,day,start_minute,end_minute,kind FROM schedule_blocks WHERE user_id=? AND day BETWEEN ? AND ? ORDER BY day,start_minute', [$uid,$first,$last]);
    $data = make_ical($blocks,(string)($_SERVER['SERVER_NAME']??'timestudy.local'));
    header('Content-Type: text/calendar; charset=UTF-8');
    header('Content-Disposition: attachment; filename="timestudy-'.$first.'.ics"');
    echo $data;
    exit;
}
