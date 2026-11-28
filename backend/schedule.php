<?php
require_once __DIR__ . '/connection.php';

// stored day name => label shown on screen
const DAY_LABELS = [
    'Lunes' => 'Lunes', 'Martes' => 'Martes', 'Miercoles' => 'Miércoles',
    'Jueves' => 'Jueves', 'Viernes' => 'Viernes', 'Sabado' => 'Sábado',
];
define('DAYS', array_keys(DAY_LABELS));
const SESSION_TYPES = ['Teoría', 'Práctica', 'Laboratorio'];
const FIRST_HOUR = 7;
const LAST_HOUR = 22;
// shortcut: the system serves one school and two campuses for now; to open it to other schools, replace these by a setting
const RECESS = [13, 14]; // no classes from 13:00 to 14:00, Monday to Friday
const MAIN_SCHOOL = 'Informática';
const ACTIVE_CAMPUSES = [1, 2]; // Trujillo and Valle Jequetepeque

function mainSchoolId(PDO $pdo): int
{
    static $id = null;
    return $id ??= (int) $pdo->query("SELECT escuela_id FROM public.escuela WHERE nombre = '" . MAIN_SCHOOL . "'")->fetchColumn();
}

function activeCampuses(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM public.sede WHERE sede_id IN (' . implode(',', ACTIVE_CAMPUSES) . ') ORDER BY sede_id')->fetchAll();
}

// Period that contains today; otherwise the most recent one.
function currentPeriod(PDO $pdo): ?array
{
    return $pdo->query('SELECT * FROM public.periodo
                        ORDER BY (CURRENT_DATE BETWEEN fecha_inicio AND fecha_fin) DESC, fecha_inicio DESC
                        LIMIT 1')->fetch() ?: null;
}

// ORDER BY expression that sorts a day column Monday to Saturday instead of alphabetically.
function dayOrder(string $column): string
{
    return "array_position(ARRAY['" . implode("','", DAYS) . "']::varchar[], $column)";
}

function listPeriods(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM public.periodo ORDER BY fecha_inicio DESC')->fetchAll();
}

// Only the main school, and only if it has a loaded study plan.
function listSchoolsWithPlan(PDO $pdo): array
{
    return $pdo->query('SELECT e.escuela_id, e.nombre, max(ec.ciclo) AS ultimo_ciclo
                        FROM public.escuela e JOIN public.escuela_curso ec USING (escuela_id)
                        WHERE e.escuela_id = ' . mainSchoolId($pdo) . '
                        GROUP BY e.escuela_id, e.nombre ORDER BY e.nombre')->fetchAll();
}

function planCourses(PDO $pdo, int $schoolId): array
{
    $stmt = $pdo->prepare('SELECT c.curso_id, c.codigo, c.nombre, ec.ciclo
                           FROM public.escuela_curso ec JOIN public.curso c USING (curso_id)
                           WHERE ec.escuela_id = ? ORDER BY ec.ciclo, c.nombre');
    $stmt->execute([$schoolId]);
    return $stmt->fetchAll();
}

function listCampuses(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM public.sede ORDER BY sede_id')->fetchAll();
}

// Every school with its faculty and campus, for the university structure.
function listSchoolsByCampus(PDO $pdo): array
{
    return $pdo->query('SELECT se.sede_id, se.nombre AS sede, f.facultad_id, f.nombre AS facultad, e.escuela_id, e.nombre AS escuela
                        FROM public.escuela e
                        JOIN public.facultad f USING (facultad_id)
                        JOIN public.sede se USING (sede_id)
                        WHERE e.escuela_id = ' . mainSchoolId($pdo) . '
                        ORDER BY se.sede_id, f.nombre, e.nombre')->fetchAll();
}

function listRoomTypes(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM public.categoria_salon ORDER BY nombre')->fetchAll();
}

/**
 * Rooms ordered by campus, type and name.
 * Optional filters: categoria_salon_id, sede_id, escuela_id, salon_id and nombre (case-insensitive partial match).
 */
function listRooms(PDO $pdo, array $filters = []): array
{
    $where = [];
    $params = [];
    foreach (['categoria_salon_id', 'sede_id', 'escuela_id', 'salon_id'] as $key) {
        if (isset($filters[$key])) {
            $where[] = "s.$key = :$key";
            $params[$key] = $filters[$key];
        }
    }
    if (($filters['nombre'] ?? '') !== '') {
        $where[] = 's.nombre ILIKE :nombre';
        $params['nombre'] = likePattern($filters['nombre']);
    }
    $stmt = $pdo->prepare('SELECT s.*, cs.nombre AS categoria, e.nombre AS escuela, se.nombre AS sede
                           FROM public.salon s
                           JOIN public.categoria_salon cs USING (categoria_salon_id)
                           JOIN public.escuela e ON e.escuela_id = s.escuela_id
                           JOIN public.sede se ON se.sede_id = s.sede_id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY s.sede_id, cs.nombre, s.nombre');
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function createRoom(PDO $pdo, array $data): void
{
    $pdo->prepare('INSERT INTO public.salon (nombre, categoria_salon_id, escuela_id, sede_id, capacidad)
                   VALUES (:nombre, :categoria_salon_id, :escuela_id, :sede_id, :capacidad)')->execute($data);
}

function deleteRoom(PDO $pdo, int $roomId): void
{
    $pdo->prepare('DELETE FROM public.salon WHERE salon_id = ?')->execute([$roomId]);
}

function listSections(PDO $pdo, int $periodId, int $schoolId, int $campusId = 1): array
{
    $stmt = $pdo->prepare('SELECT s.*, c.codigo, c.nombre AS curso, ec.ciclo, c.horas_teoria, c.horas_practica, c.horas_laboratorio,
                                  (SELECT count(*) FROM public.horario_detalle h WHERE h.seccion_id = s.seccion_id) AS bloques
                           FROM public.seccion s
                           JOIN public.curso c USING (curso_id)
                           JOIN public.escuela_curso ec USING (escuela_id, curso_id)
                           WHERE s.periodo_id = ? AND s.escuela_id = ? AND s.sede_id = ?
                           ORDER BY ec.ciclo, c.nombre, s.letra');
    $stmt->execute([$periodId, $schoolId, $campusId]);
    return $stmt->fetchAll();
}

function getSection(PDO $pdo, int $sectionId): ?array
{
    $stmt = $pdo->prepare('SELECT s.*, c.codigo, c.nombre AS curso, c.horas_teoria, c.horas_practica, c.horas_laboratorio,
                                  ec.ciclo, e.nombre AS escuela, p.nombre AS periodo, se.nombre AS sede
                           FROM public.seccion s
                           JOIN public.curso c USING (curso_id)
                           JOIN public.escuela_curso ec USING (escuela_id, curso_id)
                           JOIN public.escuela e USING (escuela_id)
                           JOIN public.periodo p USING (periodo_id)
                           JOIN public.sede se ON se.sede_id = s.sede_id
                           WHERE s.seccion_id = ?');
    $stmt->execute([$sectionId]);
    return $stmt->fetch() ?: null;
}

function createSection(PDO $pdo, array $data): int
{
    $stmt = $pdo->prepare('INSERT INTO public.seccion (escuela_id, curso_id, periodo_id, letra, extraordinaria, sede_id)
                           VALUES (:escuela_id, :curso_id, :periodo_id, :letra, :extraordinaria, :sede_id)
                           RETURNING seccion_id');
    $stmt->bindValue('sede_id', $data['sede_id'] ?? 1, PDO::PARAM_INT);
    $stmt->bindValue('escuela_id', $data['escuela_id'], PDO::PARAM_INT);
    $stmt->bindValue('curso_id', $data['curso_id'], PDO::PARAM_INT);
    $stmt->bindValue('periodo_id', $data['periodo_id'], PDO::PARAM_INT);
    $stmt->bindValue('letra', $data['letra']);
    $stmt->bindValue('extraordinaria', $data['extraordinaria'], PDO::PARAM_BOOL);
    $stmt->execute();
    return (int) $stmt->fetchColumn();
}

function deleteSection(PDO $pdo, int $sectionId): void
{
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM public.horario_detalle WHERE seccion_id = ?')->execute([$sectionId]);
        $pdo->prepare('DELETE FROM public.seccion WHERE seccion_id = ?')->execute([$sectionId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * Schedule blocks with everything needed to display them.
 * Filters (all optional except periodo_id): escuela_id, ciclo, salon_id, categoria_salon_id, sede_id (campus of the room),
 * sede_seccion (campus of the section), docente_id, seccion_id.
 */
function scheduleBlocks(PDO $pdo, array $filters): array
{
    $where = ['h.periodo_id = :periodo_id'];
    $params = ['periodo_id' => $filters['periodo_id']];
    $columns = [
        'escuela_id' => 's.escuela_id', 'ciclo' => 'ec.ciclo', 'salon_id' => 'h.salon_id',
        'categoria_salon_id' => 'sa.categoria_salon_id', 'sede_id' => 'sa.sede_id', 'docente_id' => 'h.docente_id',
        'seccion_id' => 'h.seccion_id', 'sede_seccion' => 's.sede_id',
    ];
    foreach ($columns as $key => $column) {
        if (isset($filters[$key])) {
            $where[] = "$column = :$key";
            $params[$key] = $filters[$key];
        }
    }

    $stmt = $pdo->prepare('
        SELECT h.*, s.letra, s.extraordinaria, s.escuela_id, e.nombre AS escuela, c.curso_id, c.codigo, c.nombre AS curso, ec.ciclo,
               d.apellidos || \', \' || d.nombres AS docente, sa.nombre AS salon, cs.nombre AS categoria_salon
        FROM public.horario_detalle h
        JOIN public.seccion s USING (seccion_id)
        JOIN public.escuela e ON e.escuela_id = s.escuela_id
        JOIN public.curso c ON c.curso_id = s.curso_id
        JOIN public.escuela_curso ec ON ec.escuela_id = s.escuela_id AND ec.curso_id = s.curso_id
        JOIN public.docente d ON d.docente_id = h.docente_id
        JOIN public.salon sa ON sa.salon_id = h.salon_id
        JOIN public.categoria_salon cs ON cs.categoria_salon_id = sa.categoria_salon_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY ' . dayOrder('h.dia_semana') . ', h.hora_inicio');
    $stmt->execute($params);
    return $stmt->fetchAll();
}

// Blocks in the same period and day that overlap the given block in its room or with its teacher.
// $block['ignore_id'] leaves out the block being edited, so it never clashes with its own old position.
function findConflicts(PDO $pdo, array $block): array
{
    $stmt = $pdo->prepare('
        SELECT h.*, c.codigo, c.nombre AS curso, s.letra, sa.nombre AS salon,
               d.apellidos || \', \' || d.nombres AS docente,
               h.salon_id = :salon_id AS mismo_salon, h.docente_id = :docente_id AS mismo_docente
        FROM public.horario_detalle h
        JOIN public.seccion s USING (seccion_id)
        JOIN public.curso c ON c.curso_id = s.curso_id
        JOIN public.salon sa ON sa.salon_id = h.salon_id
        JOIN public.docente d ON d.docente_id = h.docente_id
        WHERE h.periodo_id = :periodo_id AND h.dia_semana = :dia_semana
          AND h.hora_inicio < :hora_fin AND :hora_inicio < h.hora_fin
          AND h.horario_detalle_id <> :ignore_id
          AND (h.salon_id = :salon_id OR h.docente_id = :docente_id)');
    $stmt->execute(array_intersect_key($block, array_flip(
        ['periodo_id', 'dia_semana', 'hora_inicio', 'hora_fin', 'salon_id', 'docente_id'])) + ['ignore_id' => $block['ignore_id'] ?? 0]);
    return $stmt->fetchAll();
}

/**
 * Inserts a block. Returns [] when saved, or the blocks it clashes with; $newId receives the id of the saved block.
 * The database guarantees there are no clashes; findConflicts only explains the rejection.
 */
function addBlock(PDO $pdo, array $block, ?int &$newId = null): array
{
    try {
        $stmt = $pdo->prepare('INSERT INTO public.horario_detalle
                                   (seccion_id, periodo_id, docente_id, salon_id, tipo_sesion, dia_semana, hora_inicio, hora_fin)
                               VALUES (:seccion_id, :periodo_id, :docente_id, :salon_id, :tipo_sesion, :dia_semana, :hora_inicio, :hora_fin)
                               RETURNING horario_detalle_id');
        $stmt->execute($block);
        $newId = (int) $stmt->fetchColumn();
        return [];
    } catch (PDOException $e) {
        // with nothing to show (e.g. deleted meanwhile) rethrow instead of reporting success
        $conflicts = $e->getCode() === '23P01' ? findConflicts($pdo, $block) : [];
        if (!$conflicts) {
            throw $e;
        }
        return $conflicts;
    }
}

/**
 * Moves or edits a block: $block carries the full new values (seccion_id, periodo_id, docente_id, salon_id, tipo_sesion,
 * dia_semana, hora_inicio, hora_fin). Returns [] when saved, or the blocks it clashes with (nothing changes then).
 */
function updateBlock(PDO $pdo, int $blockId, array $block): array
{
    try {
        $pdo->prepare('UPDATE public.horario_detalle
                       SET docente_id = :docente_id, salon_id = :salon_id, tipo_sesion = :tipo_sesion, dia_semana = :dia_semana,
                           hora_inicio = :hora_inicio, hora_fin = :hora_fin
                       WHERE horario_detalle_id = :id AND seccion_id = :seccion_id')
            ->execute(array_intersect_key($block, array_flip(
                ['docente_id', 'salon_id', 'tipo_sesion', 'dia_semana', 'hora_inicio', 'hora_fin', 'seccion_id'])) + ['id' => $blockId]);
        return [];
    } catch (PDOException $e) {
        $conflicts = $e->getCode() === '23P01' ? findConflicts($pdo, $block + ['ignore_id' => $blockId]) : [];
        if (!$conflicts) {
            throw $e;
        }
        return $conflicts;
    }
}

// Message when the block overlaps the weekday recess, null when it does not. $block has dia_semana, hora_inicio and hora_fin ('13:00' or '13:00:00').
function recessConflict(array $block): ?string
{
    if ($block['dia_semana'] === 'Sabado') {
        return null;
    }
    $from = (int) substr($block['hora_inicio'], 0, 2) + (int) substr($block['hora_inicio'], 3, 2) / 60;
    $to = (int) substr($block['hora_fin'], 0, 2) + (int) substr($block['hora_fin'], 3, 2) / 60;
    return $from < RECESS[1] && RECESS[0] < $to ? 'De ' . RECESS[0] . ':00 a ' . RECESS[1] . ':00 es el receso: no puede haber clases.' : null;
}

/**
 * A part (teoría, práctica, laboratorio) of a section cannot be scheduled for more hours than its course has per week.
 * $block is a full block; $ignoreId leaves out the block being edited. Returns the message that explains the refusal, or null when it fits.
 */
function hoursExcess(PDO $pdo, array $block, int $ignoreId = 0): ?string
{
    $column = ['Teoría' => 'horas_teoria', 'Práctica' => 'horas_practica', 'Laboratorio' => 'horas_laboratorio'][$block['tipo_sesion']] ?? null;
    if (!$column) {
        return 'Tipo de sesión no válido.';
    }
    $stmt = $pdo->prepare("
        SELECT c.$column AS need, c.nombre,
               coalesce((SELECT sum(extract(epoch FROM h.hora_fin - h.hora_inicio)) / 3600 FROM public.horario_detalle h
                         WHERE h.seccion_id = s.seccion_id AND h.tipo_sesion = :type AND h.horario_detalle_id <> :ignore), 0)
               + extract(epoch FROM CAST(:end AS time) - CAST(:start AS time)) / 3600 AS total
        FROM public.seccion s JOIN public.curso c USING (curso_id) WHERE s.seccion_id = :section");
    $stmt->execute(['type' => $block['tipo_sesion'], 'ignore' => $ignoreId, 'end' => $block['hora_fin'], 'start' => $block['hora_inicio'], 'section' => $block['seccion_id']]);
    $r = $stmt->fetch();
    if (!$r) {
        return 'La sección no existe.';
    }
    if ($r['need'] <= 0) {
        return "{$r['nombre']} no tiene horas de {$block['tipo_sesion']}.";
    }
    return $r['total'] > $r['need']
        ? "{$block['tipo_sesion']} de {$r['nombre']} tiene {$r['need']} h por semana y con este bloque llegaría a " . (float) $r['total'] . ' h. No se puede pasar de las horas del curso.'
        : null;
}

// One line that explains a clash returned by findConflicts().
function conflictText(array $c): string
{
    $when = DAY_LABELS[$c['dia_semana']] . ' ' . substr($c['hora_inicio'], 0, 5) . '–' . substr($c['hora_fin'], 0, 5);
    return ($c['mismo_salon'] ? "El salón {$c['salon']} está ocupado" : "El docente {$c['docente']} ya dicta")
        . " por {$c['codigo']} {$c['curso']} (secc. {$c['letra']}), $when"
        . ($c['mismo_salon'] && $c['mismo_docente'] ? ', con el mismo docente' : '') . '.';
}

function deleteBlock(PDO $pdo, int $sectionId, int $blockId): void
{
    $pdo->prepare('DELETE FROM public.horario_detalle WHERE seccion_id = ? AND horario_detalle_id = ?')
        ->execute([$sectionId, $blockId]);
}

/**
 * Soft checks on a block that the database does not enforce: the block is saved anyway and the admin is only told.
 * $block is the full block ('salon_id', 'docente_id', 'tipo_sesion', 'seccion_id', 'periodo_id', 'dia_semana', times);
 * $ignoreId leaves out the block being edited. Returns a list of messages (empty when all is fine).
 */
function blockWarnings(PDO $pdo, array $block, int $ignoreId = 0): array
{
    $warnings = [];

    $room = $pdo->prepare('SELECT s.nombre, cs.nombre AS categoria FROM public.salon s JOIN public.categoria_salon cs USING (categoria_salon_id) WHERE s.salon_id = ?');
    $room->execute([$block['salon_id']]);
    $room = $room->fetch();
    if ($room && ($block['tipo_sesion'] === 'Laboratorio') !== ($room['categoria'] === 'Laboratorio')) {
        $warnings[] = $block['tipo_sesion'] === 'Laboratorio'
            ? "Es un bloque de laboratorio y {$room['nombre']} es de tipo {$room['categoria']}."
            : "{$room['nombre']} es un laboratorio y el bloque es de {$block['tipo_sesion']}.";
    }

    // same cycle, letter and campus, different course: the students of that group cannot attend both
    $clash = $pdo->prepare('
        SELECT DISTINCT c.codigo, c.nombre, h.dia_semana, h.hora_inicio, h.hora_fin
        FROM public.seccion me JOIN public.escuela_curso mec ON mec.escuela_id = me.escuela_id AND mec.curso_id = me.curso_id
        JOIN public.seccion s ON s.escuela_id = me.escuela_id AND s.periodo_id = me.periodo_id AND s.sede_id = me.sede_id AND s.letra = me.letra AND s.curso_id <> me.curso_id
        JOIN public.escuela_curso ec ON ec.escuela_id = s.escuela_id AND ec.curso_id = s.curso_id AND ec.ciclo = mec.ciclo
        JOIN public.horario_detalle h ON h.seccion_id = s.seccion_id AND h.horario_detalle_id <> :ignore
        JOIN public.curso c ON c.curso_id = s.curso_id
        WHERE me.seccion_id = :section AND h.dia_semana = :day AND h.hora_inicio < :end AND :start < h.hora_fin');
    $clash->execute(['ignore' => $ignoreId, 'section' => $block['seccion_id'], 'day' => $block['dia_semana'], 'start' => $block['hora_inicio'], 'end' => $block['hora_fin']]);
    foreach ($clash->fetchAll() as $c) {
        $warnings[] = "Se cruza con {$c['codigo']} {$c['nombre']} del mismo ciclo y sección (" . blockTime($c) . ').';
    }

    // weekly hours already scheduled for the teacher plus this block, against the hours assigned for the period
    $load = $pdo->prepare('
        SELECT a.horas_asignadas,
               coalesce((SELECT sum(extract(epoch FROM h.hora_fin - h.hora_inicio)) / 3600 FROM public.horario_detalle h
                         WHERE h.docente_id = a.docente_id AND h.periodo_id = a.periodo_id AND h.horario_detalle_id <> :ignore), 0)
               + extract(epoch FROM CAST(:end AS time) - CAST(:start AS time)) / 3600 AS programadas
        FROM public.docente_asignacion_periodo a WHERE a.docente_id = :teacher AND a.periodo_id = :period');
    $load->execute(['ignore' => $ignoreId, 'end' => $block['hora_fin'], 'start' => $block['hora_inicio'], 'teacher' => $block['docente_id'], 'period' => $block['periodo_id']]);
    if (($l = $load->fetch()) && $l['programadas'] > $l['horas_asignadas']) {
        $warnings[] = "El docente queda con {$l['programadas']} h programadas y tiene {$l['horas_asignadas']} h asignadas en el periodo.";
    }
    return $warnings;
}

// "Lunes 08:00–10:00" for any row with dia_semana, hora_inicio and hora_fin.
function blockTime(array $b): string
{
    return DAY_LABELS[$b['dia_semana']] . ' ' . substr($b['hora_inicio'], 0, 5) . '–' . substr($b['hora_fin'], 0, 5);
}
