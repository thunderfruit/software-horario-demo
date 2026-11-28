<?php
require_once dirname(__DIR__) . '/grid.php';
$user = requireRole('Docente');

$periods = listPeriods($pdo);
$periodId = intParam($_GET, 'period') ?? (currentPeriod($pdo)['periodo_id'] ?? null);
$blocks = $periodId ? scheduleBlocks($pdo, ['periodo_id' => $periodId, 'docente_id' => $user['docente_id']]) : [];
$hours = array_sum(array_map('blockHours', $blocks));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $pdo->prepare('UPDATE public.aviso SET leido = true WHERE docente_id = ?')->execute([$user['docente_id']]);
    redirect('teacher/index.php');
}
$notices = $pdo->prepare('SELECT texto, creado FROM public.aviso WHERE docente_id = ? AND NOT leido ORDER BY creado DESC');
$notices->execute([$user['docente_id']]);
$notices = $notices->fetchAll();

pageHeader('Mi horario', function () use ($periods, $periodId) { ?>
    <form class="filters no-print" method="get">
        <label>Periodo
            <select name="period"><?= selectOptions($periods, 'periodo_id', 'nombre', $periodId) ?></select>
        </label>
        <button type="submit">Ver</button>
    </form>
<?php });
?>
<?php if ($notices): ?>
    <section class="card" aria-label="Avisos">
        <strong><?= count($notices) ?> aviso(s) nuevo(s)</strong>
        <ul class="block-list">
            <?php foreach ($notices as $n): ?><li><?= e($n['texto']) ?> <span class="count">(<?= e(date('d/m H:i', strtotime($n['creado']))) ?>)</span></li><?php endforeach; ?>
        </ul>
        <form method="post"><?= csrfField() ?><button type="submit" class="secondary">Marcar como leídos</button></form>
    </section>
<?php endif; ?>
<p class="count"><?= formatHours($hours) ?> hora(s) de clase por semana.</p>
<?php pageTools(false); ?>
<p class="tools no-print"><a href="<?= e(url('export.php?period=' . (int) $periodId . '&teacher=' . (int) $user['docente_id'])) ?>">Descargar CSV</a>
    <a href="<?= e(url('export.php?format=ics&period=' . (int) $periodId . '&teacher=' . (int) $user['docente_id'])) ?>">Agregar a mi calendario (.ics)</a></p>
<?php renderGrid($blocks, fn ($b) => [
    $b['codigo'] . ' ' . $b['curso'],
    sectionLabel($b) . ', ' . $b['tipo_sesion'],
    'Ciclo ' . cycleLabel($b['ciclo']),
    $b['salon'],
]); ?>
<?php pageFooter(); ?>
