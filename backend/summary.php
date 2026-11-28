<?php
// What the administrator should look at first: parts without teacher, parts without all their hours, pending proposals, overloaded teachers.
require_once __DIR__ . '/schedule.php';

function adminSummary(PDO $pdo, int $periodId, int $schoolId): array
{
    $parts = $pdo->prepare('
        SELECT s.seccion_id, s.sede_id, se.nombre AS sede, s.letra, c.codigo, c.nombre AS curso, ec.ciclo, t.tipo,
               (CASE t.tipo WHEN \'Teoría\' THEN c.horas_teoria WHEN \'Práctica\' THEN c.horas_practica ELSE c.horas_laboratorio END) AS need,
               ch.docente_id,
               coalesce((SELECT sum(extract(epoch FROM h.hora_fin - h.hora_inicio)) / 3600 FROM public.horario_detalle h
                         WHERE h.seccion_id = s.seccion_id AND h.tipo_sesion = t.tipo), 0) AS done
        FROM public.seccion s
        JOIN public.curso c USING (curso_id)
        JOIN public.escuela_curso ec ON ec.escuela_id = s.escuela_id AND ec.curso_id = s.curso_id
        JOIN public.sede se ON se.sede_id = s.sede_id
        CROSS JOIN (VALUES (\'Teoría\'), (\'Práctica\'), (\'Laboratorio\')) t(tipo)
        LEFT JOIN public.carga_horaria ch ON ch.seccion_id = s.seccion_id AND ch.tipo_sesion = t.tipo
        WHERE s.periodo_id = ? AND s.escuela_id = ?
        ORDER BY se.nombre, ec.ciclo, c.nombre, s.letra');
    $parts->execute([$periodId, $schoolId]);
    $noTeacher = $incomplete = [];
    foreach ($parts->fetchAll() as $p) {
        if ($p['need'] <= 0) {
            continue;
        }
        if (!$p['docente_id']) {
            $noTeacher[] = $p;
        } elseif ($p['done'] < $p['need']) {
            $incomplete[] = $p;
        }
    }
    $proposals = (int) $pdo->query('SELECT count(*) FROM public.horario_deseado hd JOIN public.carga_horaria ch USING (carga_horaria_id)
                                    JOIN public.seccion s USING (seccion_id) WHERE s.periodo_id = ' . $periodId)->fetchColumn();
    $over = $pdo->prepare('
        SELECT d.apellidos || \', \' || d.nombres AS docente, a.horas_asignadas,
               sum(extract(epoch FROM h.hora_fin - h.hora_inicio)) / 3600 AS programadas
        FROM public.horario_detalle h JOIN public.docente d USING (docente_id)
        JOIN public.docente_asignacion_periodo a ON a.docente_id = h.docente_id AND a.periodo_id = h.periodo_id
        WHERE h.periodo_id = ? GROUP BY d.docente_id, d.apellidos, d.nombres, a.horas_asignadas
        HAVING sum(extract(epoch FROM h.hora_fin - h.hora_inicio)) / 3600 > a.horas_asignadas ORDER BY 1');
    $over->execute([$periodId]);
    return ['noTeacher' => $noTeacher, 'incomplete' => $incomplete, 'proposals' => $proposals, 'overloaded' => $over->fetchAll()];
}
