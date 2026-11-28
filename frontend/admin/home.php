<?php
require_once dirname(__DIR__) . '/layout.php';
require_once dirname(__DIR__, 2) . '/backend/summary.php';
requireRole('Administrador');

$periodId = remembered('period') ?? (currentPeriod($pdo)['periodo_id'] ?? null);
$periodName = current(array_filter(listPeriods($pdo), fn ($p) => $p['periodo_id'] === $periodId))['nombre'] ?? '';
$s = $periodId ? adminSummary($pdo, $periodId, mainSchoolId($pdo)) : ['noTeacher' => [], 'incomplete' => [], 'proposals' => 0, 'overloaded' => []];
$total = count($s['noTeacher']) + count($s['incomplete']) + $s['proposals'] + count($s['overloaded']);

pageHeader('Inicio');
?>
<p class="hint">Estado del periodo <?= e($periodName) ?>: lo que falta para tener los horarios completos.</p>
<?php if (!$periodId): ?>
    <p class="empty">Aún no hay un periodo. Crea el primero en <a href="periods.php">Periodos</a>.</p>
<?php else: ?>
    <p>
        <a class="stat <?= $s['noTeacher'] ? 'warn' : 'ok' ?>" href="sections.php"><b><?= count($s['noTeacher']) ?></b>partes sin docente</a>
        <a class="stat <?= $s['incomplete'] ? 'warn' : 'ok' ?>" href="dashboard.php"><b><?= count($s['incomplete']) ?></b>partes con horas por colocar</a>
        <a class="stat <?= $s['proposals'] ? 'warn' : 'ok' ?>" href="dashboard.php"><b><?= $s['proposals'] ?></b>propuestas de docentes</a>
        <span class="stat <?= $s['overloaded'] ? 'warn' : 'ok' ?>"><b><?= count($s['overloaded']) ?></b>docentes con más horas que las asignadas</span>
    </p>
    <?php if (!$total): ?>
        <p class="flash ok">Todo está asignado y programado. Puedes revisar el resultado en el <a href="dashboard.php">dashboard</a>.</p>
    <?php endif; ?>
    <?php foreach ([['Partes sin docente', $s['noTeacher'], 'Asignar en Carga horaria', 'sections.php'], ['Partes con horas por colocar', $s['incomplete'], 'Colocar en el dashboard', 'dashboard.php']] as [$title, $list, $label, $href]): ?>
        <?php if ($list): ?>
            <h2><?= e($title) ?></h2>
            <div class="table-wrap"><table class="sortable">
                <thead><tr><th>Sede</th><th>Ciclo</th><th>Curso</th><th>Sección</th><th>Parte</th><th>Horas</th></tr></thead>
                <tbody>
                <?php foreach ($list as $p): ?>
                    <tr><td><?= e($p['sede']) ?></td><td><?= e(cycleLabel($p['ciclo'])) ?></td><td><?= e($p['codigo'] . ' ' . $p['curso']) ?></td>
                        <td><?= e($p['letra']) ?></td><td><?= e($p['tipo']) ?></td><td><?= (float) $p['done'] ?> de <?= (int) $p['need'] ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
            <p class="tools"><a class="button secondary" href="<?= e($href . '?period=' . $periodId) ?>"><?= e($label) ?></a></p>
        <?php endif; ?>
    <?php endforeach; ?>
    <?php if ($s['overloaded']): ?>
        <h2>Docentes con más horas que las asignadas</h2>
        <div class="table-wrap"><table class="sortable">
            <thead><tr><th>Docente</th><th>Asignadas</th><th>Programadas</th></tr></thead>
            <tbody>
            <?php foreach ($s['overloaded'] as $o): ?>
                <tr><td><?= e($o['docente']) ?></td><td><?= (int) $o['horas_asignadas'] ?> h</td><td><?= (float) $o['programadas'] ?> h</td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
<?php endif; ?>
<?php pageFooter(); ?>
