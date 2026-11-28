<?php
require_once __DIR__ . '/grid.php';

$periods = listPeriods($pdo);
$schools = listSchoolsWithPlan($pdo);
$periodId = remembered('period') ?? (currentPeriod($pdo)['periodo_id'] ?? null);
$campuses = activeCampuses($pdo);
$campusId = remembered('campus');
$campusId = in_array($campusId, ACTIVE_CAMPUSES, true) ? $campusId : ACTIVE_CAMPUSES[0];
$school = $schools[0] ?? null; // the system serves one school
$lastCycle = $school['ultimo_ciclo'] ?? 1;
$cycle = intParam($_GET, 'cycle');
$cycle = $cycle <= $lastCycle ? $cycle : null;

$blocks = $periodId
    ? scheduleBlocks($pdo, ['periodo_id' => $periodId, 'escuela_id' => $school['escuela_id'] ?? null, 'ciclo' => $cycle, 'sede_seccion' => $campusId])
    : [];
$bySchool = groupBy($blocks, 'escuela');
ksort($bySchool);

pageHeader('Horario', function () use ($periods, $periodId, $campuses, $campusId, $lastCycle, $cycle) { ?>
    <form class="filters no-print" method="get">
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
        <button type="submit">Ver horario</button>
    </form>
<?php });
?>
<?php if (!$blocks): ?>
    <p class="empty">No hay clases registradas para esta selección.</p>
<?php else: ?>
    <?php pageTools(); ?>
    <p class="no-print"><input type="search" data-filter=".tree details.node details.node details.node" placeholder="Buscar un curso" aria-label="Buscar un curso" size="28"></p>
    <p class="tools no-print"><a href="export.php?period=<?= (int) $periodId ?>&amp;campus=<?= $campusId ?><?= $cycle ? '&amp;cycle=' . $cycle : '' ?>">Descargar CSV</a></p>
    <div class="tree">
        <?php foreach ($bySchool as $schoolName => $schoolBlocks): ?>
            <?php $byCycle = groupBy($schoolBlocks, 'ciclo');
            ksort($byCycle); ?>
            <details class="node"<?= $school || count($bySchool) === 1 ? ' open' : '' ?>>
                <summary>Escuela de <?= e($schoolName) ?> <span class="count"><?= count($byCycle) ?> ciclo(s)</span></summary>
                <?php foreach ($byCycle as $cycleNumber => $cycleBlocks): ?>
                    <?php $byCourse = groupBy($cycleBlocks, 'codigo');
                    ksort($byCourse); ?>
                    <details class="node"<?= $cycle || $cycleNumber === array_key_first($byCycle) ? ' open' : '' ?>>
                        <summary>Ciclo <?= cycleLabel($cycleNumber) ?> <span class="count"><?= count($byCourse) ?> curso(s)</span></summary>
                        <?php renderGrid($cycleBlocks, fn ($b) => [
                            $b['codigo'] . ' ' . $b['curso'],
                            sectionLabel($b) . ', ' . $b['tipo_sesion'],
                            $b['docente'],
                            $b['salon'],
                        ]); ?>
                        <?php foreach ($byCourse as $courseBlocks): ?>
                            <?php $bySection = groupBy($courseBlocks, 'letra');
                            ksort($bySection); ?>
                            <details class="node">
                                <summary><?= e($courseBlocks[0]['codigo'] . ' ' . $courseBlocks[0]['curso']) ?>
                                    <span class="count"><?= count($bySection) ?> sección(es)</span></summary>
                                <?php foreach ($bySection as $sectionBlocks): ?>
                                    <details class="node">
                                        <summary><?= e(sectionLabel($sectionBlocks[0])) ?></summary>
                                        <ul class="block-list">
                                            <?php foreach ($sectionBlocks as $b): ?>
                                                <li><strong><?= e(blockTime($b)) ?></strong>
                                                    <?= e($b['tipo_sesion']) ?> con <?= e($b['docente']) ?>, en <?= e($b['salon']) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </details>
                                <?php endforeach; ?>
                            </details>
                        <?php endforeach; ?>
                    </details>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<p class="hint no-print">Las secciones marcadas como <strong>Repetición</strong> se dictan de manera extraordinaria para quienes llevan el curso nuevamente.</p>
<?php pageFooter(); ?>
