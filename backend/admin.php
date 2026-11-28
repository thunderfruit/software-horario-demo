<?php
// Periods and user accounts (frontend/admin/periods.php, users.php and frontend/account.php).
require_once __DIR__ . '/schedule.php';

const MIN_PASSWORD = 8;

function createPeriod(PDO $pdo, string $name, string $start, string $end): void
{
    $pdo->prepare('INSERT INTO public.periodo (nombre, fecha_inicio, fecha_fin) VALUES (?, ?, ?)')->execute([$name, $start, $end]);
}

/**
 * Copies the sections of $fromId (every campus, with their teacher assignments and confirmed blocks) into $toId.
 * Returns the number of sections copied, or -1 when $toId already has sections (nothing is copied then).
 * Teacher proposals are not copied: each period starts them again.
 */
function copyPeriod(PDO $pdo, int $fromId, int $toId): int
{
    $has = $pdo->prepare('SELECT count(*) FROM public.seccion WHERE periodo_id = ?');
    $has->execute([$toId]);
    if ($has->fetchColumn() > 0) {
        return -1;
    }
    $pdo->beginTransaction();
    try {
        $sections = $pdo->prepare('SELECT * FROM public.seccion WHERE periodo_id = ?');
        $sections->execute([$fromId]);
        $rows = $sections->fetchAll();
        foreach ($rows as $s) {
            $new = createSection($pdo, ['escuela_id' => $s['escuela_id'], 'curso_id' => $s['curso_id'], 'periodo_id' => $toId, 'letra' => $s['letra'],
                'extraordinaria' => $s['extraordinaria'], 'sede_id' => $s['sede_id']]);
            $pdo->prepare('INSERT INTO public.carga_horaria (seccion_id, tipo_sesion, docente_id)
                           SELECT ?, tipo_sesion, docente_id FROM public.carga_horaria WHERE seccion_id = ?')->execute([$new, $s['seccion_id']]);
            // a block that clashes in the new period is a 23P01 and cancels the whole copy: the source period never clashed with itself
            $pdo->prepare('INSERT INTO public.horario_detalle (seccion_id, periodo_id, docente_id, salon_id, tipo_sesion, dia_semana, hora_inicio, hora_fin)
                           SELECT ?, ?, docente_id, salon_id, tipo_sesion, dia_semana, hora_inicio, hora_fin FROM public.horario_detalle WHERE seccion_id = ?')
                ->execute([$new, $toId, $s['seccion_id']]);
        }
        $pdo->commit();
        return count($rows);
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function listUsers(PDO $pdo): array
{
    return $pdo->query('SELECT u.usuario_id, u.nombre_usuario, u.rol, d.apellidos || \', \' || d.nombres AS docente
                        FROM public.usuario u LEFT JOIN public.docente d USING (docente_id) ORDER BY u.rol, u.nombre_usuario')->fetchAll();
}

// Docentes without an account, for the new-user form.
function teachersWithoutUser(PDO $pdo): array
{
    return $pdo->query('SELECT d.docente_id, d.apellidos || \', \' || d.nombres AS nombre FROM public.docente d
                        WHERE NOT EXISTS (SELECT 1 FROM public.usuario u WHERE u.docente_id = d.docente_id) ORDER BY d.apellidos, d.nombres')->fetchAll();
}

// $teacherId set means a Docente account, null an Administrador. Returns an error text or null.
function createUser(PDO $pdo, string $username, string $password, ?int $teacherId): ?string
{
    if ($username === '' || strlen($username) > 50) {
        return 'Escribe un usuario de hasta 50 caracteres.';
    }
    if (strlen($password) < MIN_PASSWORD) {
        return 'La contraseña debe tener al menos ' . MIN_PASSWORD . ' caracteres.';
    }
    try {
        $pdo->prepare('INSERT INTO public.usuario (nombre_usuario, password_hash, rol, docente_id) VALUES (?, ?, ?, ?)')
            ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $teacherId ? 'Docente' : 'Administrador', $teacherId]);
    } catch (PDOException $e) {
        return $e->getCode() === '23505' ? 'Ese usuario ya existe o el docente ya tiene cuenta.' : dbErrorMessage($e);
    }
    return null;
}

function setPassword(PDO $pdo, int $userId, string $password): void
{
    $pdo->prepare('UPDATE public.usuario SET password_hash = ?, failed_logins = 0, locked_until = NULL WHERE usuario_id = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
}

function deleteUser(PDO $pdo, int $userId): void
{
    $pdo->prepare('DELETE FROM public.usuario WHERE usuario_id = ?')->execute([$userId]);
}
