<?php
require_once dirname(__DIR__) . '/grid.php';
require_once dirname(__DIR__, 2) . '/backend/teaching_load.php';
require_once dirname(__DIR__, 2) . '/backend/teachers.php';
requireRole('Administrador');

$periods = listPeriods($pdo);
$schools = listSchoolsWithPlan($pdo);
$campuses = activeCampuses($pdo);
$periodId = remembered('period') ?? (currentPeriod($pdo)['periodo_id'] ?? null);
$schoolId = $schools[0]['escuela_id'] ?? null; // the system serves one school
$campusId = remembered('campus');
$campusId = in_array($campusId, ACTIVE_CAMPUSES, true) ? $campusId : ACTIVE_CAMPUSES[0];
$cycle = intParam($_REQUEST, 'cycle');
$open = intParam($_REQUEST, 'open'); // the course that stays expanded after an action
$back = "admin/sections.php?period=$periodId&campus=$campusId&cycle=$cycle&open=$open";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'delete') {
            deleteSection($pdo, intParam($_POST, 'section') ?? 0);
            flash('ok', 'Sección eliminada junto con su horario.');
        } elseif ($action === 'copy_load') {
            $from = getSection($pdo, intParam($_POST, 'from') ?? 0);
            $to = getSection($pdo, intParam($_POST, 'section') ?? 0);
            if ($from && $to) {
                $fromLoads = array_filter(listLoads($pdo, (int) $from['periodo_id'], (int) $from['escuela_id']), fn ($l) => $l['seccion_id'] === $from['seccion_id']);
                $teacherByType = [];
                foreach (array_keys(sessionHours($to)) as $type) {
                    $teacherByType[$type] = null;
                }
                foreach ($fromLoads as $l) {
                    if (array_key_exists($l['tipo_sesion'], $teacherByType)) {
                        $teacherByType[$l['tipo_sesion']] = (int) $l['docente_id'];
                    }
                }
                saveLoads($pdo, $to['seccion_id'], $teacherByType);
                flash('ok', 'Carga copiada de la sección ' . $from['letra'] . ' a la ' . $to['letra'] . '.');
            }
        } elseif ($action === 'assign') {
            $section = getSection($pdo, intParam($_POST, 'section') ?? 0);
            $posted = is_array($_POST['teacher'] ?? null) ? $_POST['teacher'] : [];
            // only the parts the course has; an empty choice unassigns the part
            $teacherByType = [];
            foreach (array_keys($section ? sessionHours($section) : []) as $type) {
                $teacherByType[$type] = intParam($posted, $type);
            }
            if ($section) {
                saveLoads($pdo, $section['seccion_id'], $teacherByType);
                flash('ok', 'Carga horaria guardada.');
            }
        } else {
            $letter = strtoupper(trim($_POST['letra'] ?? ''));
            $courseId = intParam($_POST, 'course');
            if (!$courseId || !preg_match('/^[A-Z0-9]{1,5}$/', $letter) || !$periodId || !$schoolId) {
                flash('error', 'Elige un curso y escribe una sección de 1 a 5 letras o dígitos.', 'letra');
                redirect($back);
            }
            createSection($pdo, [
                'escuela_id' => $schoolId, 'curso_id' => $courseId, 'periodo_id' => $periodId,
                'letra' => $letter, 'extraordinaria' => isset($_POST['extraordinaria']), 'sede_id' => $campusId,
            ]);
            flash('ok', 'Sección creada. Ahora asigna sus docentes.');
        }
    } catch (PDOException $e) {
        flash('error', $e->getCode() === '23505' ? 'Esa sección ya existe para el curso en este periodo.' : dbErrorMessage($e));
    } catch (RuntimeException $e) { // PDOException is a RuntimeException, so it must be caught first
        flash('error', $e->getMessage());
    }
    redirect($back);
}

$courses = $schoolId ? array_filter(planCourses($pdo, $schoolId), fn ($c) => !$cycle || $c['ciclo'] === $cycle) : [];
$sections = $periodId && $schoolId ? groupBy(listSections($pdo, $periodId, $schoolId, $campusId), 'curso_id') : [];
$loads = [];
foreach ($periodId && $schoolId ? listLoads($pdo, $periodId, $schoolId) : [] as $load) {
    $loads[$load['seccion_id']][$load['tipo_sesion']] = $load;
}
$teachers = array_map(fn ($t) => $t + ['label' => $t['apellidos'] . ', ' . $t['nombres']], listAllTeachers($pdo));
// each teacher with their scheduled and assigned weekly hours, shown next to the name, and the teachers that already teach each course
$scheduled = [];
foreach ($periodId ? scheduleBlocks($pdo, ['periodo_id' => $periodId]) : [] as $b) {
    $scheduled[$b['docente_id']] = ($scheduled[$b['docente_id']] ?? 0) + blockHours($b);
}
$assigned = $periodId ? $pdo->query('SELECT docente_id, horas_asignadas FROM public.docente_asignacion_periodo WHERE periodo_id = ' . (int) $periodId)->fetchAll(PDO::FETCH_KEY_PAIR) : [];
$sectionCourse = [];
foreach ($sections as $courseId => $courseSections) {
    foreach ($courseSections as $cs) {
        $sectionCourse[$cs['seccion_id']] = $courseId;
    }
}
$teachesCourse = [];
foreach ($loads as $sectionId => $parts) {
    foreach ($parts as $l) {
        $teachesCourse[$sectionCourse[$sectionId] ?? 0][$l['docente_id']] = true;
    }
}
function teacherOptions(array $teachers, array $scheduled, array $assigned, array $already, ?int $selected): string
{
    $option = function ($t) use ($scheduled, $assigned, $selected) {
        $hours = isset($assigned[$t['docente_id']]) ? ' (' . formatHours($scheduled[$t['docente_id']] ?? 0) . ' de ' . $assigned[$t['docente_id']] . ' h)' : '';
        return '<option value="' . (int) $t['docente_id'] . '"' . ($t['docente_id'] === $selected ? ' selected' : '') . '>' . e($t['label'] . $hours) . '</option>';
    };
    $mine = array_filter($teachers, fn ($t) => isset($already[$t['docente_id']]));
    $rest = array_filter($teachers, fn ($t) => !isset($already[$t['docente_id']]));
    return '<option value="">Sin asignar</option>'
        . ($mine ? '<optgroup label="Ya dictan este curso">' . implode('', array_map($option, $mine)) . '</optgroup><optgroup label="Otros docentes">' : '')
        . implode('', array_map($option, $rest)) . ($mine ? '</optgroup>' : '');
}
$lastCycle = max(array_column($schools, 'ultimo_ciclo') ?: [1]);

pageHeader('Carga horaria', function () use ($periods, $periodId, $campuses, $campusId, $lastCycle, $cycle) { ?>
    <form class="filters" method="get">
        <label>Periodo
            <select name="period"><?= selectOptions($periods, 'periodo_id', 'nombre', $periodId) ?></select>
        </label>
        <label>Sede
            <select name="campus"><?= selectOptions($campuses, 'sede_id', 'nombre', $campusId) ?></select>
        </label>
        <label>Ciclo
            <select name="cycle">
                <option value="">Todos</option>
                <?php for ($c = 1; $c <= $lastCycle; $c++): ?>
                    <option value="<?= $c ?>"<?= $c === $cycle ? ' selected' : '' ?>><?= cycleLabel($c) ?></option>
                <?php endfor; ?>
            </select>
        </label>
        <button type="submit">Ver</button>
    </form>
<?php });
?>
<p class="hint">Abre un curso, crea su sección y elige el docente de cada parte. Cada elección se guarda sola.
    Después coloca las horas en el dashboard.</p>

<?php pageTools(); ?>
<div class="tree">
    <?php foreach (groupBy($courses, 'ciclo') as $courseCycle => $cycleCourses): ?>
        <?php $withSections = count(array_filter($cycleCourses, fn ($c) => isset($sections[$c['curso_id']]))); ?>
        <details class="node"<?= $cycle || ($open && isset(array_column($cycleCourses, null, 'curso_id')[$open])) ? ' open' : '' ?>>
            <summary>Ciclo <?= cycleLabel($courseCycle) ?>
                <span class="count"><?= $withSections ?> de <?= count($cycleCourses) ?> cursos con sección</span>
                <a class="no-print" href="dashboard.php?period=<?= (int) $periodId ?>&amp;campus=<?= (int) $campusId ?>&amp;cycle=<?= (int) $courseCycle ?>" onclick="event.stopPropagation()">Ver en el dashboard</a>
                <span class="meter" title="Cursos con sección"><i style="width:<?= (int) round(100 * $withSections / max(1, count($cycleCourses))) ?>%"></i></span></summary>
            <?php foreach ($cycleCourses as $course): ?>
                <?php $courseSections = $sections[$course['curso_id']] ?? []; ?>
                <details class="node"<?= $open === (int) $course['curso_id'] ? ' open' : '' ?>>
                    <summary><?= e($course['codigo'] . ' ' . $course['nombre']) ?>
                        <?php if ($courseSections): ?>
                            <span class="count"><?= count($courseSections) ?> sección(es)</span>
                        <?php else: ?>
                            <span class="tag">Sin sección</span>
                        <?php endif; ?>
                    </summary>
                    <?php foreach ($courseSections as $section): ?>
                        <?php $parts = sessionHours($section);
                        $sectionLoads = $loads[$section['seccion_id']] ?? []; ?>
                        <details class="node" open>
                            <summary>Sección <?= e($section['letra']) ?>
                                <?= $section['extraordinaria'] ? '<span class="tag">Repetición</span>' : '' ?>
                                <span class="count"><?= count($sectionLoads) ?> de <?= count($parts) ?> parte(s) asignadas,
                                    <?= (int) $section['bloques'] ?> bloque(s)</span></summary>
                            <form class="form-grid" method="post">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="assign">
                                <input type="hidden" name="section" value="<?= (int) $section['seccion_id'] ?>">
                                <input type="hidden" name="period" value="<?= (int) $periodId ?>">
                                <input type="hidden" name="campus" value="<?= (int) $campusId ?>">
                                <input type="hidden" name="cycle" value="<?= (int) $cycle ?: '' ?>">
                                <input type="hidden" name="open" value="<?= (int) $course['curso_id'] ?>">
                                <?php foreach ($parts as $type => $hours): ?>
                                    <?php $load = $sectionLoads[$type] ?? null; ?>
                                    <label class="wide"><?= e($type) ?>, <?= (int) $hours ?> h
                                        <?= $load && $load['propuestas'] ? '<span class="hint">(' . (int) $load['propuestas'] . ' propuesta(s) del docente)</span>' : '' ?>
                                        <select name="teacher[<?= e($type) ?>]" class="searchable" onchange="this.form.requestSubmit()">
                                            <?= teacherOptions($teachers, $scheduled, $assigned, $teachesCourse[$course['curso_id']] ?? [], $load['docente_id'] ?? null) ?>
                                        </select>
                                    </label>
                                <?php endforeach; ?>
                                <noscript><div class="actions"><button type="submit">Guardar carga</button></div></noscript>
                            </form>
                            <div class="row-actions">
                                <?php foreach (array_slice($courseSections, 0, 1) as $first): if ($first['seccion_id'] !== $section['seccion_id']): ?>
                                    <form method="post" class="inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="copy_load">
                                        <input type="hidden" name="section" value="<?= (int) $section['seccion_id'] ?>">
                                        <input type="hidden" name="from" value="<?= (int) $first['seccion_id'] ?>">
                                        <input type="hidden" name="period" value="<?= (int) $periodId ?>">
                                        <input type="hidden" name="campus" value="<?= (int) $campusId ?>">
                                        <input type="hidden" name="cycle" value="<?= (int) $cycle ?: '' ?>">
                                        <input type="hidden" name="open" value="<?= (int) $course['curso_id'] ?>">
                                        <button type="submit" class="link">Copiar la carga de la sección <?= e($first['letra']) ?></button>
                                    </form>
                                <?php endif; endforeach; ?>
                                <a href="dashboard.php?period=<?= (int) $periodId ?>&amp;campus=<?= (int) $campusId ?>">Ir al dashboard</a>
                                <a href="section.php?id=<?= (int) $section['seccion_id'] ?>">Horario de esta sección</a>
                                <form method="post" class="inline" data-confirm="¿Eliminar la sección, su carga y todos sus bloques de horario?">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="section" value="<?= (int) $section['seccion_id'] ?>">
                                    <input type="hidden" name="period" value="<?= (int) $periodId ?>">
                                    <input type="hidden" name="campus" value="<?= (int) $campusId ?>">
                                    <input type="hidden" name="cycle" value="<?= (int) $cycle ?: '' ?>">
                                <input type="hidden" name="open" value="<?= (int) $course['curso_id'] ?>">
                                    <button type="submit" class="link danger">Eliminar sección</button>
                                </form>
                            </div>
                        </details>
                    <?php endforeach; ?>
                    <form class="form-grid" method="post">
                        <?= csrfField() ?>
                        <input type="hidden" name="period" value="<?= (int) $periodId ?>">
                        <input type="hidden" name="campus" value="<?= (int) $campusId ?>">
                        <input type="hidden" name="cycle" value="<?= (int) $cycle ?: '' ?>">
                        <input type="hidden" name="open" value="<?= (int) $course['curso_id'] ?>">
                        <input type="hidden" name="course" value="<?= (int) $course['curso_id'] ?>">
                        <label>Nueva sección
                            <input type="text" name="letra" value="<?= $courseSections ? '' : 'A' ?>" maxlength="5" required>
                        </label>
                        <label class="checkbox"><input type="checkbox" name="extraordinaria"> Repetición (dictado extraordinario)</label>
                        <div class="actions"><button type="submit">Crear sección</button></div>
                    </form>
                </details>
            <?php endforeach; ?>
        </details>
    <?php endforeach; ?>
    <?php if (!$courses): ?>
        <p class="empty">Esta escuela no tiene cursos en su plan<?= $cycle ? ' para ese ciclo' : '' ?>.</p>
    <?php endif; ?>
</div>
<?php pageFooter(); ?>
