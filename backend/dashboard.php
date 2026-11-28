<?php
// Data and edits behind the admin dashboard (frontend/admin/dashboard.php and frontend/admin/api.php).
require_once __DIR__ . '/teaching_load.php';
require_once __DIR__ . '/teachers.php';

// '07:30:00' -> 7.5
function hoursOf(string $time): float
{
    [$h, $m] = explode(':', $time);
    return (int) $h + (int) $m / 60;
}

// A schedule block as the dashboard script uses it.
function dashBlock(array $h): array
{
    return ['id' => (int) $h['horario_detalle_id'], 's' => (int) $h['seccion_id'], 'd' => (int) $h['docente_id'], 'r' => (int) $h['salon_id'],
        't' => $h['tipo_sesion'], 'day' => $h['dia_semana'], 'a' => hoursOf($h['hora_inicio']), 'b' => hoursOf($h['hora_fin'])];
}

// Everything the dashboard shows for one period and campus: the sections, their blocks, the rooms, teachers and proposals.
function dashboardData(PDO $pdo, int $periodId, int $campusId): array
{
    $school = mainSchoolId($pdo);
    $assigned = $pdo->query('SELECT docente_id, horas_asignadas FROM public.docente_asignacion_periodo WHERE periodo_id = ' . $periodId)->fetchAll(PDO::FETCH_KEY_PAIR);
    $sections = listSections($pdo, $periodId, $school, $campusId);
    $ids = array_column($sections, 'seccion_id');
    return [
        'sections' => array_map(fn ($s) => ['id' => (int) $s['seccion_id'], 'curso' => (int) $s['curso_id'], 'codigo' => $s['codigo'], 'nombre' => $s['curso'],
            'ciclo' => (int) $s['ciclo'], 'letra' => $s['letra'], 'rep' => (bool) $s['extraordinaria'],
            'need' => ['Teoría' => (int) $s['horas_teoria'], 'Práctica' => (int) $s['horas_practica'], 'Laboratorio' => (int) $s['horas_laboratorio']]], $sections),
        'plan' => array_map(fn ($c) => ['curso' => (int) $c['curso_id'], 'codigo' => $c['codigo'], 'nombre' => $c['nombre'], 'ciclo' => (int) $c['ciclo']],
            planCourses($pdo, $school)),
        'blocks' => array_map('dashBlock', scheduleBlocks($pdo, ['periodo_id' => $periodId, 'escuela_id' => $school, 'sede_seccion' => $campusId])),
        'rooms' => array_map(fn ($r) => ['id' => (int) $r['salon_id'], 'nombre' => $r['nombre'], 'categoria' => $r['categoria']], listRooms($pdo, ['sede_id' => $campusId])),
        'teachers' => array_map(fn ($t) => ['id' => (int) $t['docente_id'], 'label' => $t['apellidos'] . ', ' . $t['nombres'], 'assigned' => $assigned[$t['docente_id']] ?? null], listAllTeachers($pdo)),
        'loads' => array_values(array_map(fn ($l) => ['s' => (int) $l['seccion_id'], 't' => $l['tipo_sesion'], 'd' => (int) $l['docente_id']],
            array_filter(listLoads($pdo, $periodId, $school), fn ($l) => in_array($l['seccion_id'], $ids, true)))),
        'proposals' => array_values(array_map(fn ($p) => ['id' => (int) $p['horario_deseado_id'], 's' => (int) $p['seccion_id'], 't' => $p['tipo_sesion'],
            'd' => (int) $p['docente_id'], 'day' => $p['dia_semana'], 'a' => hoursOf($p['hora_inicio']), 'b' => hoursOf($p['hora_fin'])],
            array_filter(desiredBlocks($pdo, ['periodo_id' => $periodId]), fn ($p) => in_array($p['seccion_id'], $ids, true)))),
    ];
}

function getBlockRow(PDO $pdo, int $blockId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM public.horario_detalle WHERE horario_detalle_id = ?');
    $stmt->execute([$blockId]);
    return $stmt->fetch() ?: null;
}

/**
 * Checks the values of a block coming from the dashboard and returns it ready for addBlock()/updateBlock(),
 * or a message (string) explaining what is wrong. $base is the block being edited, if any; $in only overrides it.
 * Whole hours only: the dashboard snaps to the hour.
 */
function checkedBlock(PDO $pdo, array $in, ?array $base = null): array|string
{
    $section = getSection($pdo, (int) ($base['seccion_id'] ?? $in['seccion_id'] ?? 0));
    if (!$section || (int) $section['escuela_id'] !== mainSchoolId($pdo)) {
        return 'La sección no existe.';
    }
    $type = $in['tipo_sesion'] ?? $base['tipo_sesion'] ?? '';
    $day = $in['dia_semana'] ?? $base['dia_semana'] ?? '';
    if (!in_array($type, SESSION_TYPES, true) || !in_array($day, DAYS, true)) {
        return 'Tipo de sesión o día no válido.';
    }
    if (isset($in['start']) || isset($in['end']) || !$base) {
        $start = $in['start'] ?? ($base ? hoursOf($base['hora_inicio']) : null);
        $end = $in['end'] ?? ($base ? hoursOf($base['hora_fin']) : null);
        if (!is_numeric($start) || !is_numeric($end) || $start < FIRST_HOUR || $end > LAST_HOUR || $end <= $start || fmod((float) $start, 1) || fmod((float) $end, 1)) {
            return 'El bloque debe estar entre las ' . FIRST_HOUR . ':00 y las ' . LAST_HOUR . ':00, en horas exactas.';
        }
        [$from, $to] = [sprintf('%02d:00', $start), sprintf('%02d:00', $end)];
    } else {
        [$from, $to] = [$base['hora_inicio'], $base['hora_fin']]; // only room, teacher or type changed: the times stay as they are
    }
    $roomId = (int) ($in['salon_id'] ?? $base['salon_id'] ?? 0);
    $room = current(array_filter(listRooms($pdo, ['salon_id' => $roomId]))) ?: null;
    if (!$room) {
        return 'El salón no existe.';
    }
    if ((int) $room['sede_id'] !== (int) $section['sede_id']) {
        return "El salón {$room['nombre']} es de otra sede; la sección se dicta en la sede {$section['sede']}.";
    }
    // step 1 comes first: the teacher of a block is the one assigned to that part in the teaching load
    $load = $pdo->prepare('SELECT docente_id FROM public.carga_horaria WHERE seccion_id = ? AND tipo_sesion = ?');
    $load->execute([$section['seccion_id'], $type]);
    $teacherId = (int) $load->fetchColumn();
    if (!$teacherId) {
        return "Primero asigna un docente a la parte de $type de {$section['curso']} (paso 1, Carga horaria).";
    }
    $block = ['seccion_id' => (int) $section['seccion_id'], 'periodo_id' => (int) $section['periodo_id'], 'docente_id' => $teacherId, 'salon_id' => $roomId,
        'tipo_sesion' => $type, 'dia_semana' => $day, 'hora_inicio' => $from, 'hora_fin' => $to];
    return recessConflict($block) ?? hoursExcess($pdo, $block, (int) ($base['horario_detalle_id'] ?? 0)) ?? $block;
}
