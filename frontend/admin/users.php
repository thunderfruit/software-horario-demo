<?php
require_once dirname(__DIR__) . '/grid.php';
require_once dirname(__DIR__, 2) . '/backend/admin.php';
$me = requireRole('Administrador');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $userId = intParam($_POST, 'user') ?? 0;
    switch ($_POST['action'] ?? '') {
        case 'delete':
            if ($userId === (int) $me['usuario_id']) {
                flash('error', 'No puedes eliminar tu propia cuenta.');
            } else {
                deleteUser($pdo, $userId);
                flash('ok', 'Usuario eliminado.');
            }
            break;
        case 'password':
            $password = (string) ($_POST['password'] ?? '');
            if (strlen($password) < MIN_PASSWORD) {
                flash('error', 'La contraseña debe tener al menos ' . MIN_PASSWORD . ' caracteres.', 'password');
            } else {
                setPassword($pdo, $userId, $password);
                flash('ok', 'Contraseña cambiada.');
            }
            break;
        default:
            $error = createUser($pdo, trim($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''), intParam($_POST, 'teacher'));
            $error ? flash('error', $error) : flash('ok', 'Usuario creado.');
    }
    redirect('admin/users.php');
}

$users = listUsers($pdo);
pageHeader('Usuarios');
?>
<details class="panel">
<summary>Nuevo usuario</summary>
<form class="card form-grid" method="post">
    <?= csrfField() ?>
    <label>Usuario <input type="text" name="username" maxlength="50" required autocomplete="off"></label>
    <label>Contraseña (mín. <?= MIN_PASSWORD ?>) <input type="password" name="password" minlength="<?= MIN_PASSWORD ?>" required autocomplete="new-password"></label>
    <label>Docente
        <select name="teacher" class="searchable"><?= selectOptions(teachersWithoutUser($pdo), 'docente_id', 'nombre', null, 'Ninguno (administrador)') ?></select>
    </label>
    <div class="actions"><button type="submit">Crear usuario</button></div>
</form>
</details>

<div class="table-wrap">
    <table class="sortable">
        <thead><tr><th>Usuario</th><th>Rol</th><th>Docente</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= e($u['nombre_usuario']) ?></td><td><?= e($u['rol']) ?></td><td><?= e($u['docente']) ?></td>
                <td>
                    <details class="row-menu"><summary aria-label="Acciones de <?= e($u['nombre_usuario']) ?>">...</summary>
                        <div class="menu-list">
                            <form method="post" class="form-grid">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="password">
                                <input type="hidden" name="user" value="<?= (int) $u['usuario_id'] ?>">
                                <label>Nueva contraseña (mín. <?= MIN_PASSWORD ?>)
                                    <input type="password" name="password" minlength="<?= MIN_PASSWORD ?>" required autocomplete="new-password"></label>
                                <button type="submit">Cambiar contraseña</button>
                            </form>
                            <?php if ($u['usuario_id'] !== (int) $me['usuario_id']): ?>
                                <hr>
                                <form method="post" data-confirm="¿Eliminar al usuario <?= e($u['nombre_usuario']) ?>?">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="user" value="<?= (int) $u['usuario_id'] ?>">
                                    <button type="submit">Eliminar usuario</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </details>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php pageFooter(); ?>
