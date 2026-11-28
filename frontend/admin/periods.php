<?php
require_once dirname(__DIR__) . '/grid.php';
require_once dirname(__DIR__, 2) . '/backend/admin.php';
requireRole('Administrador');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    try {
        if (($_POST['action'] ?? '') === 'copy') {
            $from = intParam($_POST, 'from');
            $to = intParam($_POST, 'to');
            $count = $from && $to && $from !== $to ? copyPeriod($pdo, $from, $to) : null;
            match (true) {
                $count === null => flash('error', 'Elige dos periodos distintos.'),
                $count < 0 => flash('error', 'El periodo de destino ya tiene secciones; solo se copia a un periodo vacío.'),
                default => flash('ok', "Se copiaron $count sección(es) con su carga y sus bloques."),
            };
        } else {
            $name = trim($_POST['nombre'] ?? '');
            $start = $_POST['fecha_inicio'] ?? '';
            $end = $_POST['fecha_fin'] ?? '';
            if ($name === '' || strlen($name) > 20 || $start === '' || $end <= $start) {
                flash('error', 'Escribe el nombre (hasta 20 caracteres) y fechas válidas: el fin debe ser posterior al inicio.', 'nombre');
            } else {
                createPeriod($pdo, $name, $start, $end);
                flash('ok', 'Periodo creado.');
            }
        }
    } catch (PDOException $e) {
        flash('error', $e->getCode() === '23505' ? 'Ya existe un periodo con ese nombre.' : dbErrorMessage($e), $e->getCode() === '23505' ? 'nombre' : null);
    }
    redirect('admin/periods.php');
}

$periods = listPeriods($pdo);
$current = currentPeriod($pdo)['periodo_id'] ?? null;
pageHeader('Periodos');
?>
<details class="panel">
<summary>Nuevo periodo</summary>
<form class="card form-grid" method="post">
    <?= csrfField() ?>
    <label>Nombre <input type="text" name="nombre" maxlength="20" required placeholder="2027-I"></label>
    <label>Inicio <input type="date" name="fecha_inicio" required></label>
    <label>Fin <input type="date" name="fecha_fin" required></label>
    <div class="actions"><button type="submit">Crear periodo</button></div>
</form>
</details>

<div class="table-wrap">
    <table class="sortable">
        <thead><tr><th>Nombre</th><th>Inicio</th><th>Fin</th><th>Estado</th></tr></thead>
        <tbody>
        <?php foreach ($periods as $p): ?>
            <tr>
                <td><?= e($p['nombre']) ?></td><td><?= e($p['fecha_inicio']) ?></td><td><?= e($p['fecha_fin']) ?></td>
                <td><?php if ($p['periodo_id'] === $current): ?><span class="badge ok">Vigente</span><?php elseif ($p['fecha_fin'] < date('Y-m-d')): ?><span class="badge">Cerrado</span><?php else: ?><span class="badge warn">Próximo</span><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<p class="hint">Un periodo se cierra solo al pasar su fecha de fin: deja de ser el vigente, pero su horario sigue consultable.</p>

<details class="panel">
<summary>Copiar secciones a otro periodo</summary>
<p class="hint">Copia las secciones de ambas sedes con su docente por parte y sus bloques confirmados. No copia las propuestas de los docentes. El periodo de destino debe estar vacío.</p>
<form class="card form-grid" method="post" data-confirm="¿Copiar las secciones al periodo elegido?">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="copy">
    <label>Desde <select name="from"><?= selectOptions($periods, 'periodo_id', 'nombre', $current) ?></select></label>
    <label>Hacia <select name="to"><?= selectOptions($periods, 'periodo_id', 'nombre', null, 'Elige el destino') ?></select></label>
    <div class="actions"><button type="submit">Copiar</button></div>
</form>
</details>
<?php pageFooter(); ?>
