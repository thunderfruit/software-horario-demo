<?php
// JSON endpoint of the admin dashboard. POST only, with the session cookie and the CSRF token in the X-CSRF-Token header.
require_once dirname(__DIR__, 2) . '/backend/auth.php';
require_once dirname(__DIR__, 2) . '/backend/dashboard.php';

header('Content-Type: application/json; charset=utf-8');

function reply(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = currentUser();
if (($user['rol'] ?? null) !== 'Administrador') {
    reply(['ok' => false, 'error' => 'Tu sesión terminó. Vuelve a ingresar.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrfToken(), $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    reply(['ok' => false, 'error' => 'Solicitud inválida. Recarga la página.'], 400);
}
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) {
    reply(['ok' => false, 'error' => 'Solicitud inválida.'], 400);
}

// a clash is not a server error: the reply says what the block collides with
$clash = fn (array $conflicts) => reply(['ok' => false, 'error' => implode(' ', array_map('conflictText', $conflicts)), 'conflicts' => count($conflicts)], 409);
$int = fn ($key) => filter_var($in[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;

try {
    switch ($in['action'] ?? '') {
        case 'data':
            $periodId = $int('period');
            $campusId = $int('campus');
            if (!$periodId || !in_array($campusId, ACTIVE_CAMPUSES, true)) {
                reply(['ok' => false, 'error' => 'Periodo o sede no válidos.'], 400);
            }
            reply(['ok' => true, 'data' => dashboardData($pdo, $periodId, $campusId)]);

        case 'create_block':
            $block = checkedBlock($pdo, $in);
            if (is_string($block)) {
                reply(['ok' => false, 'error' => $block], 422);
            }
            $conflicts = addBlock($pdo, $block, $newId);
            $conflicts ? $clash($conflicts) : reply(['ok' => true, 'block' => dashBlock(getBlockRow($pdo, (int) $newId)), 'warnings' => blockWarnings($pdo, $block, (int) $newId)]);

        case 'update_block':
            $current = getBlockRow($pdo, $int('id'));
            if (!$current) {
                reply(['ok' => false, 'error' => 'El bloque ya no existe. Recarga la página.'], 404);
            }
            $block = checkedBlock($pdo, $in, $current);
            if (is_string($block)) {
                reply(['ok' => false, 'error' => $block], 422);
            }
            $conflicts = updateBlock($pdo, $current['horario_detalle_id'], $block);
            $conflicts ? $clash($conflicts) : reply(['ok' => true, 'block' => dashBlock(getBlockRow($pdo, $current['horario_detalle_id'])), 'warnings' => blockWarnings($pdo, $block, (int) $current['horario_detalle_id'])]);

        case 'delete_block':
            $current = getBlockRow($pdo, $int('id'));
            if ($current) {
                deleteBlock($pdo, $current['seccion_id'], $current['horario_detalle_id']);
            }
            reply(['ok' => true]);

        case 'confirm_proposal':
            $section = getSection($pdo, $int('seccion_id'));
            $room = current(array_filter(listRooms($pdo, ['salon_id' => $int('salon_id')]))) ?: null;
            if (!$section || (int) $section['escuela_id'] !== mainSchoolId($pdo) || !$room) {
                reply(['ok' => false, 'error' => 'Elige un salón.'], 422);
            }
            if ((int) $room['sede_id'] !== (int) $section['sede_id']) {
                reply(['ok' => false, 'error' => "El salón {$room['nombre']} es de otra sede."], 422);
            }
            $conflicts = confirmDesiredBlock($pdo, $section['seccion_id'], $int('id'), $room['salon_id']);
            if ($conflicts === null) {
                reply(['ok' => false, 'error' => 'La propuesta ya no existe.', 'reload' => true], 404);
            }
            $conflicts ? $clash($conflicts) : reply(['ok' => true, 'reload' => true]);

        case 'discard_proposal':
            $gone = current(array_filter(desiredBlocks($pdo, ['seccion_id' => $int('seccion_id')]), fn ($d) => $d['horario_deseado_id'] === $int('id'))) ?: null;
            if ($gone) {
                notifyTeacher($pdo, (int) $gone['docente_id'], "No se usó tu propuesta de {$gone['codigo']} {$gone['curso']} ({$gone['tipo_sesion']}): "
                    . DAY_LABELS[$gone['dia_semana']] . ' ' . substr($gone['hora_inicio'], 0, 5) . ' a ' . substr($gone['hora_fin'], 0, 5) . '. Puedes proponer otro horario.');
            }
            deleteDesiredBlock($pdo, $int('id'), 'seccion_id', $int('seccion_id'));
            reply(['ok' => true, 'reload' => true]);

        case 'create_section':
            $letter = strtoupper(trim((string) ($in['letra'] ?? '')));
            if (!preg_match('/^[A-Z0-9]{1,5}$/', $letter) || !in_array($int('campus'), ACTIVE_CAMPUSES, true) || !$int('period') || !$int('curso')) {
                reply(['ok' => false, 'error' => 'Datos de la sección no válidos.'], 422);
            }
            createSection($pdo, ['escuela_id' => mainSchoolId($pdo), 'curso_id' => $int('curso'), 'periodo_id' => $int('period'),
                'letra' => $letter, 'extraordinaria' => in_array($letter, ['R', 'U'], true), 'sede_id' => $int('campus')]);
            reply(['ok' => true, 'reload' => true]);

        default:
            reply(['ok' => false, 'error' => 'Acción desconocida.'], 400);
    }
} catch (RuntimeException $e) {
    reply(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (PDOException $e) {
    reply(['ok' => false, 'error' => $e->getCode() === '23505' ? 'Esa sección ya existe para el curso en este periodo y sede.' : dbErrorMessage($e)], 409);
}
