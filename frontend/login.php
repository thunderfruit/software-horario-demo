<?php
require_once __DIR__ . '/layout.php';

if ($user = currentUser()) {
    redirect(HOME_PAGES[$user['rol']]);
}

$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $username = trim($_POST['username'] ?? '');
    if (login($pdo, $username, $_POST['password'] ?? '')) {
        redirect(HOME_PAGES[currentUser()['rol']]);
    }
    $until = $pdo->prepare('SELECT locked_until FROM public.usuario WHERE nombre_usuario = ?');
    $until->execute([$username]);
    $left = (int) ceil((strtotime((string) $until->fetchColumn()) - time()) / 60);
    flash('error', $left > 0 ? "Demasiados intentos. La cuenta está bloqueada, vuelve a intentar en $left minuto(s)." : 'Usuario o contraseña incorrectos.', 'password');
}

pageHeader('Ingresar');
?>
<div class="login">
<div class="login-brand">
</div>
<form class="card narrow" method="post">
    <?= csrfField() ?>
    <label>Usuario
        <input type="text" name="username" value="<?= e($username, '') ?>" autocomplete="username" required autofocus>
    </label>
    <label>Contraseña
        <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <button type="submit">Ingresar</button>
</form>
</div>
<p class="hint">El horario es público; el ingreso es para administradores y docentes. ¿No puedes entrar? Pide a un administrador que restablezca tu contraseña.</p>
<?php pageFooter(); ?>
