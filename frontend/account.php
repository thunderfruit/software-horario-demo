<?php
require_once __DIR__ . '/layout.php';
require_once dirname(__DIR__) . '/backend/admin.php';
$me = currentUser() ?? redirect('login.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $stmt = $pdo->prepare('SELECT password_hash FROM public.usuario WHERE usuario_id = ?');
    $stmt->execute([$me['usuario_id']]);
    $new = (string) ($_POST['new'] ?? '');
    if (!password_verify((string) ($_POST['current'] ?? ''), (string) $stmt->fetchColumn())) {
        flash('error', 'La contraseña actual no es correcta.', 'current');
    } elseif (strlen($new) < MIN_PASSWORD) {
        flash('error', 'La contraseña nueva debe tener al menos ' . MIN_PASSWORD . ' caracteres.', 'new');
    } elseif ($new !== ($_POST['confirm'] ?? '')) {
        flash('error', 'La confirmación no coincide con la contraseña nueva.', 'confirm');
    } else {
        setPassword($pdo, (int) $me['usuario_id'], $new);
        flash('ok', 'Contraseña cambiada.');
    }
    redirect('account.php');
}

pageHeader('Mi cuenta');
?>
<form class="card narrow" method="post">
    <?= csrfField() ?>
    <label>Contraseña actual <input type="password" name="current" autocomplete="current-password" required></label>
    <label>Contraseña nueva (mín. <?= MIN_PASSWORD ?>) <input type="password" name="new" minlength="<?= MIN_PASSWORD ?>" autocomplete="new-password" required></label>
    <label>Repite la contraseña nueva <input type="password" name="confirm" autocomplete="new-password" required></label>
    <p class="hint" id="pw-hint" aria-live="polite"></p>
    <button type="submit">Cambiar contraseña</button>
</form>
<script>
(() => {
    const [n, c] = [document.querySelector('[name=new]'), document.querySelector('[name=confirm]')], hint = document.getElementById('pw-hint');
    const check = () => {
        hint.textContent = !n.value ? '' : n.value.length < n.minLength ? `Faltan ${n.minLength - n.value.length} caracteres.` : c.value && c.value !== n.value ? 'Las dos contraseñas no coinciden.' : c.value ? 'Las contraseñas coinciden.' : 'Longitud correcta. Repítela abajo.';
        c.setCustomValidity(c.value && c.value !== n.value ? 'Las dos contraseñas no coinciden.' : '');
    };
    n.addEventListener('input', check); c.addEventListener('input', check);
})();
</script>
<?php pageFooter(); ?>
