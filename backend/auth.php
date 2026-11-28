<?php
require_once __DIR__ . '/connection.php';

if (session_status() === PHP_SESSION_NONE) {
    // behind Render's proxy the app sees plain HTTP, so the original scheme comes in X-Forwarded-Proto
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax', 'cookie_secure' => $https]);
}

const MAX_FAILED_LOGINS = 5;
// bcrypt hash of a throwaway string, so an unknown username costs the same time as a wrong password
const DUMMY_HASH = '$2y$12$6AjHIstvbG8kbc1ezThL0uMQ2wEArpD46/iHSkzxc3HPQj.L9aqTS';

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

// shortcut: the lockout is per account, not per IP, so an attacker can lock a known user out for 15 minutes; add a per-IP limit if that happens
function login(PDO $pdo, string $username, string $password): bool
{
    $stmt = $pdo->prepare('SELECT usuario_id, nombre_usuario, password_hash, rol, docente_id,
                                  coalesce(locked_until > now(), false) AS locked
                           FROM public.usuario WHERE nombre_usuario = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    if ($user && $user['locked']) {
        return false;
    }
    if (!password_verify($password, $user['password_hash'] ?? DUMMY_HASH) || !$user) {
        if ($user) {
            // the 5th failure locks the account for 15 minutes and starts the count again
            $pdo->prepare('UPDATE public.usuario
                           SET failed_logins = CASE WHEN failed_logins + 1 >= :max THEN 0 ELSE failed_logins + 1 END,
                               locked_until = CASE WHEN failed_logins + 1 >= :max THEN now() + interval \'15 minutes\' ELSE locked_until END
                           WHERE usuario_id = :id')->execute(['max' => MAX_FAILED_LOGINS, 'id' => $user['usuario_id']]);
        }
        return false;
    }
    $pdo->prepare('UPDATE public.usuario SET failed_logins = 0, locked_until = NULL WHERE usuario_id = ?')->execute([$user['usuario_id']]);
    session_regenerate_id(true);
    unset($user['password_hash'], $user['locked']);
    $_SESSION['user'] = $user;
    return true;
}

function logout(): void
{
    $_SESSION = [];
    session_destroy();
}

function csrfToken(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function verifyCsrf(): void
{
    if (!hash_equals(csrfToken(), $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Solicitud inválida. Recarga la página e inténtalo de nuevo.');
    }
}

// $field is the name of the form field the message is about; the page shows the message next to that field.
function flash(string $type, string $text, ?string $field = null): void
{
    $_SESSION['flash'] = ['type' => $type, 'text' => $text, 'field' => $field];
}

function takeFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

// Maps PostgreSQL constraint errors to a message for the user.
function dbErrorMessage(PDOException $e): string
{
    error_log($e->getMessage());
    return match ($e->getCode()) {
        '23505' => 'Ya existe un registro con esos datos.',
        '23503' => 'No se puede completar: el registro está en uso o hace referencia a otro que no existe.',
        '23514', '22P02', '22001' => 'Algún dato no tiene un formato válido.',
        '23P01' => 'El horario choca con otro bloque.',
        default => 'Ocurrió un error al guardar. Inténtalo de nuevo.',
    };
}
