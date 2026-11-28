<?php
require_once dirname(__DIR__) . '/grid.php';
require_once dirname(__DIR__, 2) . '/backend/dashboard.php';
requireRole('Administrador');

$periods = listPeriods($pdo);
$campuses = activeCampuses($pdo);
$periodId = remembered('period') ?? (currentPeriod($pdo)['periodo_id'] ?? null);
$campusId = remembered('campus');
$campusId = in_array($campusId, ACTIVE_CAMPUSES, true) ? $campusId : ACTIVE_CAMPUSES[0];
if (!$periodId) {
    pageHeader('Dashboard');
    echo '<p class="empty">Registra un periodo académico antes de armar horarios.</p>';
    pageFooter();
    exit;
}

$data = dashboardData($pdo, $periodId, $campusId) + [
    'csrf' => csrfToken(), 'cycle' => intParam($_GET, 'cycle'), 'period' => $periodId, 'campus' => $campusId, 'firstHour' => FIRST_HOUR, 'lastHour' => LAST_HOUR,
    'days' => array_map(fn ($k) => ['key' => $k, 'label' => DAY_LABELS[$k]], DAYS),
    'campusName' => current(array_filter($campuses, fn ($c) => $c['sede_id'] === $campusId))['nombre'] ?? '',
];

pageHeader('Dashboard', null, ['workspace' => true, 'css' => ['dashboard.css']]);
?>
<div class="dash">
    <div class="dash-bar no-print">
        <form method="get" class="dash-sel">
            <label>Sede
                <select name="campus" onchange="this.form.submit()"><?= selectOptions($campuses, 'sede_id', 'nombre', $campusId) ?></select>
            </label>
            <label>Periodo
                <select name="period" onchange="this.form.submit()"><?= selectOptions($periods, 'periodo_id', 'nombre', $periodId) ?></select>
            </label>
            <noscript><button type="submit">Ver</button></noscript>
        </form>
        <div class="dash-js" id="bar-js"></div>
    </div>
    <div class="dash-grid" id="app"><p class="empty">Cargando el dashboard…</p></div>
</div>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script type="application/json" id="dash-data"><?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= e(asset('dashboard.js')) ?>"></script>
<noscript><p class="flash error">El dashboard necesita JavaScript. Usa «Carga horaria» para armar horarios sin él.</p></noscript>
<?php pageFooter(['workspace' => true]); ?>
