<?php
require_once dirname(__DIR__) . '/grid.php';
requireRole('Administrador');

$roomTypes = listRoomTypes($pdo);
$campuses = activeCampuses($pdo);
$filters = [
    'sede_id' => intParam($_GET, 'campus'),
    'categoria_salon_id' => intParam($_GET, 'type'),
    'nombre' => trim($_GET['name'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    try {
        if (($_POST['action'] ?? '') === 'delete') {
            deleteRoom($pdo, intParam($_POST, 'room') ?? 0);
            flash('ok', 'Salón eliminado.');
        } else {
            $room = [
                'nombre' => trim($_POST['nombre'] ?? ''),
                'categoria_salon_id' => intParam($_POST, 'categoria_salon_id'),
                'escuela_id' => mainSchoolId($pdo), // every room belongs to the school the system serves
                'sede_id' => intParam($_POST, 'sede_id'),
                'capacidad' => intParam($_POST, 'capacidad'),
            ];
            if (in_array(null, $room, true) || $room['nombre'] === '') {
                flash('error', 'Completa todos los campos; la capacidad debe ser mayor que cero.', 'capacidad');
            } else {
                createRoom($pdo, $room);
                flash('ok', 'Salón registrado.');
            }
        }
    } catch (PDOException $e) {
        flash('error', $e->getCode() === '23503' ? 'No se puede eliminar: el salón tiene clases programadas.' : dbErrorMessage($e));
    }
    redirect('admin/rooms.php');
}

$rooms = listRooms($pdo, $filters);
$filtered = array_filter($filters, fn ($v) => $v !== '' && $v !== null) !== [];
pageHeader('Salones');
?>
<details class="panel"<?= !$rooms && !$filtered ? ' open' : '' ?>>
<summary>Nuevo salón</summary>
<form class="card form-grid" method="post">
    <?= csrfField() ?>
    <label>Nombre
        <input type="text" name="nombre" maxlength="100" required placeholder="Lab. 3 / Aula 201">
    </label>
    <label>Tipo
        <select name="categoria_salon_id" required><?= selectOptions($roomTypes, 'categoria_salon_id', 'nombre', null, 'Elige el tipo') ?></select>
    </label>
    <label>Capacidad
        <input type="number" name="capacidad" min="1" required>
    </label>
    <label>Sede
        <select name="sede_id" required><?= selectOptions($campuses, 'sede_id', 'nombre', $campuses[0]['sede_id'] ?? null) ?></select>
    </label>
    <div class="actions"><button type="submit">Registrar salón</button></div>
</form>
</details>

<form class="filters" method="get">
    <label>Nombre
        <input type="text" name="name" value="<?= e($filters['nombre'], '') ?>">
    </label>
    <label>Sede
        <select name="campus"><?= selectOptions($campuses, 'sede_id', 'nombre', $filters['sede_id'], 'Todas') ?></select>
    </label>
    <label>Tipo
        <select name="type"><?= selectOptions($roomTypes, 'categoria_salon_id', 'nombre', $filters['categoria_salon_id'], 'Todos') ?></select>
    </label>
    <div class="actions">
        <button type="submit">Buscar</button>
        <a class="button secondary" href="?">Mostrar todos</a>
    </div>
</form>

<?php if (!$rooms): ?>
    <p class="empty"><?= $filtered ? 'No hay salones con esos criterios. Prueba con menos filtros.' : 'Aún no hay salones. Registra el primero con «Nuevo salón».' ?></p>
<?php else: ?>
    <?php pageTools(); ?>
    <div class="tree">
        <?php foreach (groupBy($rooms, 'sede') as $campus => $campusRooms): ?>
            <details class="node"<?= $filtered ? ' open' : '' ?>>
                <summary>Sede <?= e($campus) ?> <span class="count"><?= count($campusRooms) ?> salón(es)</span></summary>
                <?php foreach (groupBy($campusRooms, 'categoria') as $type => $typeRooms): ?>
                    <details class="node"<?= $filtered ? ' open' : '' ?>>
                        <summary><?= e($type) ?> <span class="count"><?= count($typeRooms) ?> salón(es)</span></summary>
                        <div class="table-wrap">
                            <table class="sortable">
                                <thead><tr><th>Nombre</th><th>Capacidad</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($typeRooms as $room): ?>
                                    <tr>
                                        <td><?= e($room['nombre']) ?></td>
                                        <td><?= (int) $room['capacidad'] ?></td>
                                        <td>
                                            <details class="row-menu"><summary aria-label="Acciones de <?= e($room['nombre']) ?>">...</summary>
                                                <div class="menu-list">
                                                    <form method="post" data-confirm="¿Eliminar el salón <?= e($room['nombre']) ?>? Si tiene clases programadas no se podrá eliminar.">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="room" value="<?= (int) $room['salon_id'] ?>">
                                                        <button type="submit">Eliminar</button>
                                                    </form>
                                                </div>
                                            </details>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </details>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php pageFooter(); ?>
