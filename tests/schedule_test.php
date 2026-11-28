<?php
// Run: php tests/schedule_test.php
// Uses the configured database; every row it creates is removed at the end, even on failure.
$_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__) . '/frontend/index.php';
require_once dirname(__DIR__) . '/frontend/grid.php';
require_once dirname(__DIR__) . '/backend/teachers.php';
require_once dirname(__DIR__) . '/backend/teaching_load.php';
require_once dirname(__DIR__) . '/backend/dashboard.php';
require_once dirname(__DIR__) . '/backend/summary.php';
require_once dirname(__DIR__) . '/backend/admin.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException("FALLÓ: $message");
    }
    echo "ok - $message\n";
}

// the test creates and deletes rows: never run it against a remote (production) database by accident
if (!in_array($env['DB_HOST'], ['localhost', '127.0.0.1', '::1'], true) && getenv('ALLOW_REMOTE_TESTS') !== '1') {
    exit("Esta prueba escribe en la base: DB_HOST no es local. Usa una base local o define ALLOW_REMOTE_TESTS=1.\n");
}

// Runs requireRole() in a separate process (it calls exit) with a fake session; returns what the page would print.
$asRole = fn (?string $role, string $required) => (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg(
    '$_SERVER["SCRIPT_FILENAME"] = ' . var_export(dirname(__DIR__) . '/frontend/index.php', true)
    . '; require ' . var_export(dirname(__DIR__) . '/frontend/layout.php', true) . ';'
    . ($role ? '$_SESSION["user"] = ["rol" => ' . var_export($role, true) . '];' : '')
    . 'requireRole(' . var_export($required, true) . '); echo "allowed";'));

$period = currentPeriod($pdo);
$school = $pdo->query("SELECT escuela_id FROM escuela WHERE nombre = 'Informática'")->fetchColumn();
$course = fn ($code) => (int) $pdo->query("SELECT curso_id FROM curso WHERE codigo = '$code'")->fetchColumn();
$created = ['rooms' => [], 'sections' => [], 'teachers' => [], 'users' => [], 'periods' => []];

try {
    $pdo->prepare("INSERT INTO usuario (nombre_usuario, password_hash, rol) VALUES ('test-admin', ?, 'Administrador')")
        ->execute([password_hash('clave-de-prueba', PASSWORD_DEFAULT)]);
    $created['users'][] = 'test-admin';
    // all logins run before any output: session_regenerate_id() refuses to run once output has started
    $wrongPassword = !login($pdo, 'test-admin', 'otra-clave') && currentUser() === null;
    $unknownUser = !login($pdo, 'no-existe', 'clave-de-prueba');
    $rightPassword = login($pdo, 'test-admin', 'clave-de-prueba') && currentUser()['rol'] === 'Administrador'
        && !isset(currentUser()['password_hash']);
    logout();
    // five wrong passwords lock the account, even for the right password, until locked_until passes
    for ($i = 0; $i < MAX_FAILED_LOGINS; $i++) {
        login($pdo, 'test-admin', 'mala');
    }
    $locked = !login($pdo, 'test-admin', 'clave-de-prueba');
    $pdo->exec("UPDATE usuario SET locked_until = now() - interval '1 minute' WHERE nombre_usuario = 'test-admin'");
    session_start(); // logout() destroyed the session
    $unlocked = login($pdo, 'test-admin', 'clave-de-prueba');
    logout();
    check($wrongPassword, 'login rechaza una contraseña incorrecta');
    check($unknownUser, 'login rechaza un usuario inexistente');
    check($rightPassword, 'login correcto guarda el rol y no el hash');
    check($locked, 'tras 5 contraseñas incorrectas la cuenta se bloquea aunque la contraseña sea correcta');
    check($unlocked, 'pasado el bloqueo, el login correcto vuelve a funcionar');
    check(str_contains($asRole('Docente', 'Administrador'), 'No tienes permiso'), 'un docente no entra a páginas de administrador');
    check($asRole(null, 'Administrador') === '', 'sin sesión se redirige al login');
    check($asRole('Administrador', 'Administrador') === 'allowed', 'el administrador entra a sus páginas');

    // Two teachers created through saveTeacher, which also exercises the category history.
    $teacherData = fn ($code) => [
        'codigo_docente' => $code, 'apellidos' => 'PRUEBA', 'nombres' => $code, 'tipo_documento' => 'DNI',
        'numero_documento' => null, 'departamento_id' => null, 'grado_academico_id' => null,
        'categoria_id' => 1, 'modalidad_id' => 2, 'horas_asignadas' => 40,
    ];
    $t1 = $created['teachers'][] = saveTeacher($pdo, null, $teacherData('TEST-1'), $period['periodo_id']);
    $t2 = $created['teachers'][] = saveTeacher($pdo, null, $teacherData('TEST-2'), $period['periodo_id']);
    saveTeacher($pdo, $t1, ['categoria_id' => 2, 'modalidad_id' => null] + $teacherData('TEST-1'), $period['periodo_id']);
    $saved = getTeacher($pdo, $t1, $period['periodo_id']);
    check($saved['categoria_id'] === 2 && $saved['modalidad_id'] === null, 'cambio de categoría y retiro de la asignación');
    check((int) $pdo->query("SELECT count(*) FROM docente_categoria_historial WHERE docente_id = $t1 AND fecha_fin IS NULL")->fetchColumn() === 1,
        'solo una categoría vigente tras el cambio');

    foreach (['TEST Lab A', 'TEST Lab B'] as $name) {
        createRoom($pdo, ['nombre' => $name, 'categoria_salon_id' => 2, 'escuela_id' => $school, 'sede_id' => 1, 'capacidad' => 30]);
        $created['rooms'][] = (int) $pdo->lastInsertId('salon_salon_id_seq');
    }
    [$labA, $labB] = $created['rooms'];

    // a regular closure (not fn) so the id is recorded in the outer $created for cleanup
    $section = function ($code, $letter, $extra = false) use ($pdo, $school, $course, $period, &$created) {
        return $created['sections'][] = createSection($pdo, [
            'escuela_id' => $school, 'curso_id' => $course($code), 'periodo_id' => $period['periodo_id'],
            'letra' => $letter, 'extraordinaria' => $extra,
        ]);
    };
    $bdA = $section('13641', 'TA');
    $bdB = $section('13641', 'TB');
    $repeat = $section('13021', 'TR', true);

    $block = fn ($sectionId, $teacher, $room, $type, $start, $end) => addBlock($pdo, [
        'seccion_id' => $sectionId, 'periodo_id' => $period['periodo_id'], 'docente_id' => $teacher, 'salon_id' => $room,
        'tipo_sesion' => $type, 'dia_semana' => 'Lunes', 'hora_inicio' => $start, 'hora_fin' => $end,
    ]);
    check($block($bdA, $t1, $labA, 'Teoría', '08:00', '10:00') === [], 'bloque de teoría guardado');
    check($block($bdA, $t2, $labB, 'Práctica', '08:00', '10:00') === [], 'práctica simultánea con otro docente y salón');

    $roomClash = $block($bdB, $t2, $labA, 'Teoría', '09:00', '11:00');
    check(count($roomClash) === 2 && $roomClash[0]['mismo_salon'] !== $roomClash[1]['mismo_salon'],
        'choque de salón y de docente reportados con sus bloques');
    $teacherClash = $block($bdB, $t1, $labB, 'Teoría', '07:00', '09:00');
    check(count($teacherClash) === 2, 'choque detectado aunque solo se cruce una hora');
    check($block($bdB, $t1, $labA, 'Teoría', '10:00', '12:00') === [], 'bloque contiguo (10:00 tras 08–10) permitido');
    check($block($repeat, $t2, $labB, 'Laboratorio', '14:00', '16:00') === [], 'sección de repetición con horario');

    $cycle5 = scheduleBlocks($pdo, ['periodo_id' => $period['periodo_id'], 'escuela_id' => $school, 'ciclo' => 5]);
    check(count(array_filter($cycle5, fn ($b) => str_starts_with($b['letra'], 'T'))) === 3, 'filtro por escuela y ciclo');
    check(count(scheduleBlocks($pdo, ['periodo_id' => $period['periodo_id'], 'docente_id' => $t2])) === 2, 'filtro por docente');
    check(count(scheduleBlocks($pdo, ['periodo_id' => $period['periodo_id'], 'salon_id' => $labA])) === 2, 'filtro por salón');

    ob_start();
    renderGrid(scheduleBlocks($pdo, ['periodo_id' => $period['periodo_id'], 'salon_id' => $labA]), fn ($b) => [$b['letra']]);
    $html = ob_get_clean();
    $rows = array_slice(explode('<tr>', $html), 2);
    check(count($rows) === 4, 'la grilla va de 08:00 a 12:00');
    check(substr_count($rows[0], 'TA') === 1 && substr_count($rows[2], 'TB') === 1 && substr_count($rows[2], 'TA') === 0,
        'cada bloque aparece en las horas que cubre');

    $repeatBlock = scheduleBlocks($pdo, ['periodo_id' => $period['periodo_id'], 'seccion_id' => $repeat])[0]['horario_detalle_id'];
    deleteBlock($pdo, $bdA, $repeatBlock);
    check(count(scheduleBlocks($pdo, ['periodo_id' => $period['periodo_id'], 'seccion_id' => $repeat])) === 1,
        'no se borra un bloque desde otra sección');
    deleteBlock($pdo, $repeat, $repeatBlock);
    check(!scheduleBlocks($pdo, ['periodo_id' => $period['periodo_id'], 'seccion_id' => $repeat]), 'quitar bloque de su sección');

    deleteSection($pdo, $bdB);
    $created['sections'] = array_diff($created['sections'], [$bdB]);
    check(count(scheduleBlocks($pdo, ['periodo_id' => $period['periodo_id'], 'salon_id' => $labA])) === 1, 'borrar sección borra sus bloques');

    // Teaching load: the admin assigns each part, the teacher proposes a time, the admin confirms it.
    saveLoads($pdo, $bdA, ['Teoría' => $t1, 'Práctica' => $t2]);
    $theory = teacherLoads($pdo, $t1, $period['periodo_id']);
    check(count($theory) === 1 && $theory[0]['tipo_sesion'] === 'Teoría', 'el docente ve solo su parte de la carga');
    $theory = $theory[0]['carga_horaria_id'];
    check(!addDesiredBlock($pdo, $t2, $theory, 'Martes', '08:00', '10:00'), 'un docente no propone en la carga de otro');
    check(addDesiredBlock($pdo, $t1, $theory, 'Martes', '08:00', '10:00'), 'propuesta del docente registrada');
    $proposal = desiredBlocks($pdo, ['seccion_id' => $bdA])[0]['horario_deseado_id'];
    deleteDesiredBlock($pdo, $proposal, 'docente_id', $t2);
    check(count(desiredBlocks($pdo, ['seccion_id' => $bdA])) === 1, 'un docente no borra la propuesta de otro');
    $tooMany = false;
    try {
        confirmDesiredBlock($pdo, $bdA, $proposal, $labA); // the Monday theory block already uses the 2 h of the course
    } catch (RuntimeException $e) {
        $tooMany = true;
    }
    check($tooMany && desiredBlocks($pdo, ['seccion_id' => $bdA]), 'confirmar una propuesta que pasa las horas del curso se rechaza y la deja pendiente');
    $pdo->prepare("DELETE FROM horario_detalle WHERE seccion_id = ? AND tipo_sesion = 'Teoría'")->execute([$bdA]);
    check(confirmDesiredBlock($pdo, $bdA, $proposal, $labA) === [] && !desiredBlocks($pdo, ['seccion_id' => $bdA]),
        'confirmar convierte la propuesta en bloque');
    check((int) $pdo->query("SELECT count(*) FROM aviso WHERE docente_id = $t1")->fetchColumn() === 1, 'confirmar una propuesta deja un aviso al docente');
    $confirmed = array_filter(scheduleBlocks($pdo, ['periodo_id' => $period['periodo_id'], 'seccion_id' => $bdA]),
        fn ($b) => $b['dia_semana'] === 'Martes');
    check(count($confirmed) === 1 && current($confirmed)['docente_id'] === $t1, 'el bloque confirmado lleva el docente de la carga');
    $block($bdA, $t1, $labA, 'Teoría', '08:00', '10:00'); // the Monday block is back for the clash tests below (addBlock does not check the cap)
    check(confirmDesiredBlock($pdo, $bdA, $proposal, $labA) === null, 'una propuesta ya confirmada no se repite');

    addDesiredBlock($pdo, $t1, $theory, 'Jueves', '08:00', '10:00');
    // t2 already teaches the practice of this section at the same hour as the theory: the change is refused as a whole
    $clash = false;
    try {
        saveLoads($pdo, $bdA, ['Teoría' => $t2]);
    } catch (PDOException $e) {
        $clash = $e->getCode() === '23P01';
    }
    check($clash && in_array('Teoría', array_column(teacherLoads($pdo, $t1, $period['periodo_id']), 'tipo_sesion'), true)
        && count(desiredBlocks($pdo, ['seccion_id' => $bdA])) === 1, 'reasignar a un docente que choca se rechaza y no cambia nada');
    foreach (scheduleBlocks($pdo, ['periodo_id' => $period['periodo_id'], 'seccion_id' => $bdA]) as $b) {
        if ($b['tipo_sesion'] === 'Práctica') {
            deleteBlock($pdo, $bdA, $b['horario_detalle_id']);
        }
    }
    saveLoads($pdo, $bdA, ['Teoría' => $t2]);
    check(!desiredBlocks($pdo, ['seccion_id' => $bdA]) && in_array('Teoría', array_column(teacherLoads($pdo, $t2, $period['periodo_id']), 'tipo_sesion'), true),
        'cambiar el docente descarta las propuestas del anterior');
    $moved = array_filter(scheduleBlocks($pdo, ['periodo_id' => $period['periodo_id'], 'seccion_id' => $bdA]), fn ($b) => $b['tipo_sesion'] === 'Teoría');
    check($moved && array_unique(array_column($moved, 'docente_id')) === [$t2], 'cambiar el docente pasa también sus bloques confirmados al nuevo');
    $refused = false;
    try {
        saveLoads($pdo, $bdA, ['Teoría' => null]);
    } catch (RuntimeException $e) {
        $refused = true;
    }
    check($refused && teacherLoads($pdo, $t2, $period['periodo_id']), 'no se deja sin docente una parte que ya tiene bloques');
    deleteSection($pdo, $bdA);
    $created['sections'] = array_diff($created['sections'], [$bdA]);
    check(!teacherLoads($pdo, $t2, $period['periodo_id']), 'borrar la sección borra su carga');
    // Moving blocks (the dashboard): a clash leaves the block where it was, and a block never clashes with its own old position.
    $bdC = $section('13641', 'TC');
    $base = fn (array $over = []) => $over + ['seccion_id' => $bdC, 'periodo_id' => $period['periodo_id'], 'docente_id' => $t1, 'salon_id' => $labA,
        'tipo_sesion' => 'Teoría', 'dia_semana' => 'Lunes', 'hora_inicio' => '14:00', 'hora_fin' => '16:00'];
    addBlock($pdo, $base(), $movableId);
    check(updateBlock($pdo, $movableId, $base(['hora_fin' => '17:00'])) === [], 'estirar un bloque no choca con su propia posición anterior');
    check(updateBlock($pdo, $movableId, $base(['dia_semana' => 'Martes', 'hora_inicio' => '08:00', 'hora_fin' => '10:00'])) === [], 'mover un bloque a un hueco libre');
    addBlock($pdo, $base(['docente_id' => $t2, 'dia_semana' => 'Miercoles', 'hora_inicio' => '08:00', 'hora_fin' => '10:00']));
    $refused = updateBlock($pdo, $movableId, $base(['dia_semana' => 'Miercoles', 'hora_inicio' => '09:00', 'hora_fin' => '11:00']));
    $stillThere = getBlockRow($pdo, $movableId);
    check(count($refused) === 1 && $refused[0]['mismo_salon'] && str_contains(conflictText($refused[0]), 'TEST Lab A') && str_ends_with(conflictText($refused[0]), '.'),
        'mover sobre otro bloque del mismo salón se rechaza y explica el choque');
    check($stillThere['dia_semana'] === 'Martes' && $stillThere['hora_inicio'] === '08:00:00', 'un movimiento rechazado deja el bloque donde estaba');

    $pdo->prepare("DELETE FROM horario_detalle WHERE seccion_id = ? AND dia_semana = 'Miercoles'")->execute([$bdC]); // keeps the section within its 2 h of theory
    $summary = adminSummary($pdo, $period['periodo_id'], $school);
    check(isset($summary['noTeacher'], $summary['incomplete'], $summary['overloaded']) && $summary['proposals'] >= 0
        && !array_filter($summary['noTeacher'], fn ($p) => $p['docente_id']), 'el resumen del administrador lista solo partes sin docente en noTeacher');
    // what the dashboard sends is checked on the server
    $input = ['seccion_id' => $bdC, 'docente_id' => $t1, 'salon_id' => $labA, 'tipo_sesion' => 'Teoría', 'dia_semana' => 'Lunes', 'start' => 8, 'end' => 10];
    $noLoad = checkedBlock($pdo, $input);
    check(is_string($noLoad) && str_contains($noLoad, 'Primero asigna'), 'sin docente en la carga horaria no se crea el bloque');
    saveLoads($pdo, $bdC, ['Teoría' => $t1]);
    $capped = checkedBlock($pdo, $input);
    check(is_string($capped) && str_contains($capped, 'No se puede pasar'), 'un bloque que pasa las horas del curso se rechaza');
    $stretch = checkedBlock($pdo, ['end' => 12], getBlockRow($pdo, $movableId));
    check(is_string($stretch) && str_contains($stretch, 'No se puede pasar'), 'estirar un bloque más allá de las horas del curso se rechaza');
    $valid = checkedBlock($pdo, ['dia_semana' => 'Martes'], getBlockRow($pdo, $movableId));
    check(is_array($valid) && $valid['docente_id'] === $t1 && hoursExcess($pdo, $valid, $movableId) === null, 'mover un bloque dentro de sus horas se acepta');
    $recess = checkedBlock($pdo, ['start' => 13, 'end' => 15, 'dia_semana' => 'Martes'] + $input, getBlockRow($pdo, $movableId));
    check(is_string($recess) && str_contains($recess, 'receso') && is_string(checkedBlock($pdo, ['start' => 12, 'end' => 14] + $input, getBlockRow($pdo, $movableId))),
        'un bloque que toca el receso de 13:00 a 14:00 se rechaza');
    check(is_array(checkedBlock($pdo, ['start' => 13, 'end' => 15, 'dia_semana' => 'Sabado'] + $input, getBlockRow($pdo, $movableId))), 'el sábado no tiene receso');
    $input = ['start' => 8, 'end' => 10] + $input;
    $valid = checkedBlock($pdo, $input, getBlockRow($pdo, $movableId));
    check(is_array($valid) && $valid['hora_inicio'] === '08:00' && $valid['hora_fin'] === '10:00', 'el bloque del dashboard válido se acepta');
    check(is_string(checkedBlock($pdo, ['start' => 6] + $input)) && is_string(checkedBlock($pdo, ['end' => 23] + $input))
        && is_string(checkedBlock($pdo, ['start' => 10, 'end' => 8] + $input)) && is_string(checkedBlock($pdo, ['start' => 8.5] + $input)),
        'horas fuera del rango, invertidas o con minutos se rechazan');
    check(is_string(checkedBlock($pdo, ['tipo_sesion' => 'Otro'] + $input)) && is_string(checkedBlock($pdo, ['dia_semana' => 'Domingo'] + $input)),
        'tipo de sesión y día desconocidos se rechazan');
    createRoom($pdo, ['nombre' => 'TEST Valle', 'categoria_salon_id' => 1, 'escuela_id' => $school, 'sede_id' => 2, 'capacidad' => 30]);
    $created['rooms'][] = (int) $pdo->lastInsertId('salon_salon_id_seq');
    $other = checkedBlock($pdo, ['salon_id' => end($created['rooms'])] + $input);
    check(is_string($other) && str_contains($other, 'otra sede'), 'un salón de otra sede no sirve para la sección');
    $keep = checkedBlock($pdo, ['dia_semana' => 'Jueves'], getBlockRow($pdo, $movableId));
    check(is_array($keep) && $keep['hora_inicio'] === '08:00:00' && $keep['hora_fin'] === '10:00:00', 'cambiar solo el día conserva las horas del bloque');

    // the same section letter can exist in two campuses, but not twice in one
    $valleSection = createSection($pdo, ['escuela_id' => $school, 'curso_id' => $course('13641'), 'periodo_id' => $period['periodo_id'], 'letra' => 'TC',
        'extraordinaria' => false, 'sede_id' => 2]);
    $created['sections'][] = $valleSection;
    $duplicate = false;
    try {
        createSection($pdo, ['escuela_id' => $school, 'curso_id' => $course('13641'), 'periodo_id' => $period['periodo_id'], 'letra' => 'TC', 'extraordinaria' => false, 'sede_id' => 2]);
    } catch (PDOException $e) {
        $duplicate = $e->getCode() === '23505';
    }
    check($valleSection > 0 && $duplicate, 'la misma letra de sección existe en dos sedes, pero no dos veces en la misma');
    // soft checks: the block is allowed, the admin is told
    $sibling = (int) $pdo->query("SELECT ec2.curso_id FROM escuela_curso ec1 JOIN escuela_curso ec2 ON ec2.escuela_id = ec1.escuela_id AND ec2.ciclo = ec1.ciclo AND ec2.curso_id <> ec1.curso_id
                                  WHERE ec1.escuela_id = $school AND ec1.curso_id = " . $course('13641') . ' LIMIT 1')->fetchColumn();
    $siblingSection = $created['sections'][] = createSection($pdo, ['escuela_id' => $school, 'curso_id' => $sibling, 'periodo_id' => $period['periodo_id'],
        'letra' => 'TC', 'extraordinaria' => false]);
    addBlock($pdo, ['seccion_id' => $siblingSection, 'periodo_id' => $period['periodo_id'], 'docente_id' => $t2, 'salon_id' => $labB,
        'tipo_sesion' => 'Teoría', 'dia_semana' => 'Martes', 'hora_inicio' => '09:00', 'hora_fin' => '11:00']);
    $movable = getBlockRow($pdo, $movableId); // Martes 08-10, section TC of the same cycle, room TEST Lab A
    $texts = implode(' ', blockWarnings($pdo, $movable, $movableId));
    check(str_contains($texts, 'laboratorio') && str_contains($texts, 'mismo ciclo'), 'avisa de teoría en un laboratorio y de cruce con otro curso del mismo ciclo');
    check(!array_filter(blockWarnings($pdo, ['tipo_sesion' => 'Laboratorio', 'dia_semana' => 'Viernes'] + $movable, $movableId), fn ($w) => str_contains($w, 'laboratorio') || str_contains($w, 'mismo ciclo')),
        'un laboratorio en un laboratorio, sin cruces, no avisa');
    $pdo->exec("UPDATE docente_asignacion_periodo SET horas_asignadas = 8 WHERE docente_id = $t2");
    check(str_contains(implode(' ', blockWarnings($pdo, ['docente_id' => $t2, 'dia_semana' => 'Sabado', 'hora_inicio' => '07:00', 'hora_fin' => '15:00'] + $movable)), 'h asignadas'),
        'avisa cuando las horas programadas superan la asignación del docente');
    check(str_contains(implode(' ', proposalWarnings($pdo, $t1, $period['periodo_id'], 'Martes', '09:00', '11:00')), 'horario definitivo')
        && !proposalWarnings($pdo, $t1, $period['periodo_id'], 'Viernes', '09:00', '11:00'), 'avisa cuando una propuesta se cruza con el horario definitivo del docente');

    // periods: create, copy the sections into an empty one, and refuse to copy into one that already has sections
    createPeriod($pdo, 'TEST-P', '2099-01-01', '2099-06-01');
    $newPeriod = $created['periods'][] = (int) $pdo->query("SELECT periodo_id FROM periodo WHERE nombre = 'TEST-P'")->fetchColumn();
    $count = fn (string $table, int $id) => (int) $pdo->query("SELECT count(*) FROM $table WHERE periodo_id = $id")->fetchColumn();
    $copied = copyPeriod($pdo, $period['periodo_id'], $newPeriod);
    check($copied > 0 && $copied === $count('seccion', $period['periodo_id']) && $count('horario_detalle', $newPeriod) === $count('horario_detalle', $period['periodo_id']),
        'copiar un periodo copia sus secciones y sus bloques');
    check(copyPeriod($pdo, $period['periodo_id'], $newPeriod) === -1, 'no se copia a un periodo que ya tiene secciones');

    // user accounts
    check(createUser($pdo, 'test-user', 'corta', null) !== null && createUser($pdo, 'test-user', 'clave-larga-1', null) === null, 'usuario nuevo: contraseña corta rechazada, larga aceptada');
    $created['users'][] = 'test-user';
    check(createUser($pdo, 'test-user', 'clave-larga-1', null) !== null, 'usuario repetido rechazado');
    $userId = (int) $pdo->query("SELECT usuario_id FROM usuario WHERE nombre_usuario = 'test-user'")->fetchColumn();
    setPassword($pdo, $userId, 'otra-clave-2');
    $hash = $pdo->query("SELECT password_hash FROM usuario WHERE usuario_id = $userId")->fetchColumn();
    check(password_verify('otra-clave-2', $hash) && !password_verify('clave-larga-1', $hash), 'cambiar la contraseña invalida la anterior');
    echo "Todas las pruebas pasaron.\n";
} finally {
    foreach ($created['periods'] as $id) {
        $pdo->exec("DELETE FROM carga_horaria WHERE seccion_id IN (SELECT seccion_id FROM seccion WHERE periodo_id = $id)");
        $pdo->exec("DELETE FROM horario_detalle WHERE periodo_id = $id");
        $pdo->exec("DELETE FROM seccion WHERE periodo_id = $id");
        $pdo->exec("DELETE FROM periodo WHERE periodo_id = $id");
    }
    foreach ($created['users'] as $name) {
        $pdo->prepare('DELETE FROM usuario WHERE nombre_usuario = ?')->execute([$name]);
    }
    foreach ($created['sections'] as $id) {
        deleteSection($pdo, $id);
    }
    foreach ($created['rooms'] as $id) {
        deleteRoom($pdo, $id);
    }
    foreach ($created['teachers'] as $id) {
        foreach (['docente_asignacion_periodo', 'docente_categoria_historial', 'docente'] as $table) {
            $pdo->exec("DELETE FROM $table WHERE docente_id = $id");
        }
    }
}
