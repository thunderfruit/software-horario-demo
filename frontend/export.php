<?php
// CSV of the schedule (public, like the schedule pages): ?period=&campus=&cycle= for a cycle, ?period=&teacher= for a teacher.
require_once __DIR__ . '/grid.php';

$periodId = intParam($_GET, 'period') ?? (currentPeriod($pdo)['periodo_id'] ?? null);
$teacherId = intParam($_GET, 'teacher');
$campusId = intParam($_GET, 'campus');
$filters = ['periodo_id' => $periodId, 'escuela_id' => mainSchoolId($pdo), 'ciclo' => intParam($_GET, 'cycle'), 'docente_id' => $teacherId,
    'sede_seccion' => in_array($campusId, ACTIVE_CAMPUSES, true) ? $campusId : null];
$blocks = $periodId ? scheduleBlocks($pdo, array_filter($filters, fn ($v) => $v !== null)) : [];

if (($_GET['format'] ?? '') === 'ics') {
    // calendar file: each block repeats weekly from the first matching weekday of the period until its end date
    $period = current(array_filter(listPeriods($pdo), fn ($p) => $p['periodo_id'] === $periodId));
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="horario.ics"');
    $nl = "\r\n";
    $weekday = ['Lunes' => 1, 'Martes' => 2, 'Miercoles' => 3, 'Jueves' => 4, 'Viernes' => 5, 'Sabado' => 6];
    $byDay = ['Lunes' => 'MO', 'Martes' => 'TU', 'Miercoles' => 'WE', 'Jueves' => 'TH', 'Viernes' => 'FR', 'Sabado' => 'SA'];
    $text = fn (string $v) => str_replace(["\\", ';', ',', "\n"], ["\\\\", '\\;', '\\,', '\\n'], $v);
    echo 'BEGIN:VCALENDAR' . $nl . 'VERSION:2.0' . $nl . 'PRODID:-//UNT//Horarios//ES' . $nl . 'CALSCALE:GREGORIAN' . $nl;
    foreach ($period ? $blocks : [] as $b) {
        $start = new DateTimeImmutable($period['fecha_inicio']);
        $shift = ($weekday[$b['dia_semana']] - (int) $start->format('N') + 7) % 7;
        $day = $start->modify("+$shift days")->format('Ymd');
        $until = (new DateTimeImmutable($period['fecha_fin']))->format('Ymd') . 'T235959';
        echo 'BEGIN:VEVENT' . $nl . 'UID:horario-' . (int) $b['horario_detalle_id'] . '@unitru' . $nl . 'DTSTAMP:' . gmdate('Ymd\THis\Z') . $nl
            . "DTSTART;TZID=America/Lima:{$day}T" . str_replace(':', '', substr($b['hora_inicio'], 0, 5)) . '00' . $nl
            . "DTEND;TZID=America/Lima:{$day}T" . str_replace(':', '', substr($b['hora_fin'], 0, 5)) . '00' . $nl
            . "RRULE:FREQ=WEEKLY;BYDAY={$byDay[$b['dia_semana']]};UNTIL={$until}" . $nl
            . 'SUMMARY:' . $text($b['codigo'] . ' ' . $b['curso'] . ' (' . $b['tipo_sesion'] . ')') . $nl
            . 'LOCATION:' . $text($b['salon']) . $nl . 'DESCRIPTION:' . $text('Ciclo ' . cycleLabel($b['ciclo']) . ', sección ' . $b['letra'] . ', ' . $b['docente']) . $nl . 'END:VEVENT' . $nl;
    }
    echo 'END:VCALENDAR' . $nl;
    exit;
}
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="horario.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel reads the accents
fputcsv($out, ['Ciclo', 'Código', 'Curso', 'Sección', 'Tipo', 'Día', 'Inicio', 'Fin', 'Docente', 'Salón'], ',', '"', '');
foreach ($blocks as $b) {
    fputcsv($out, [cycleLabel($b['ciclo']), $b['codigo'], $b['curso'], $b['letra'], $b['tipo_sesion'], DAY_LABELS[$b['dia_semana']],
        substr($b['hora_inicio'], 0, 5), substr($b['hora_fin'], 0, 5), $b['docente'], $b['salon']], ',', '"', '');
}
