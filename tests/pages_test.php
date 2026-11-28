<?php
// Run: php tests/pages_test.php
// Starts the PHP server on frontend/, logs in as an admin and a teacher, loads every page and checks the HTTP status and the content.
// Creates two temporary users and removes them at the end. Refuses a remote database like schedule_test.php.
require_once dirname(__DIR__) . '/backend/auth.php';

if (!in_array($env['DB_HOST'], ['localhost', '127.0.0.1', '::1'], true) && getenv('ALLOW_REMOTE_TESTS') !== '1') {
    exit("Esta prueba escribe en la base: DB_HOST no es local. Usa una base local o define ALLOW_REMOTE_TESTS=1.\n");
}

$port = 8765;
$base = "http://127.0.0.1:$port/";
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', dirname(__DIR__) . '/frontend'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
$users = [];
$failed = 0;

// One HTTP session per jar file; returns [status, body].
$get = function (string $path, string $jar, array $post = null) use ($base) {
    $cmd = ['curl', '-s', '-o', '-', '-w', "\n%{http_code}", '-b', $jar, '-c', $jar, $base . $path];
    if ($post !== null) {
        array_push($cmd, '--data', http_build_query($post));
    }
    $out = (string) shell_exec(implode(' ', array_map('escapeshellarg', $cmd)));
    $status = (int) substr($out, strrpos($out, "\n") + 1);
    return [$status, $out];
};
$check = function (bool $ok, string $message) use (&$failed) {
    echo ($ok ? 'ok' : 'FALLÓ') . " - $message\n";
    $failed += !$ok;
};
$login = function (string $name, string $jar) use ($get) {
    [, $page] = $get('login.php', $jar);
    preg_match('/name="csrf" value="([^"]+)"/', $page, $m);
    $get('login.php', $jar, ['csrf' => $m[1] ?? '', 'username' => $name, 'password' => 'clave-de-prueba']);
};

try {
    usleep(500000);
    $teacherId = (int) $pdo->query('SELECT docente_id FROM docente WHERE docente_id NOT IN (SELECT docente_id FROM usuario WHERE docente_id IS NOT NULL) LIMIT 1')->fetchColumn();
    foreach ([['test-page-admin', 'Administrador', null], ['test-page-teacher', 'Docente', $teacherId]] as [$name, $role, $teacher]) {
        $pdo->prepare('INSERT INTO usuario (nombre_usuario, password_hash, rol, docente_id) VALUES (?, ?, ?, ?)')
            ->execute([$name, password_hash('clave-de-prueba', PASSWORD_DEFAULT), $role, $teacher]);
        $users[] = $name;
    }
    $anon = tempnam(sys_get_temp_dir(), 'jar');
    $admin = tempnam(sys_get_temp_dir(), 'jar');
    $teacher = tempnam(sys_get_temp_dir(), 'jar');
    $login('test-page-admin', $admin);
    $login('test-page-teacher', $teacher);

    $pages = [
        'public' => [$anon, ['index.php', 'index.php?cycle=3', 'rooms.php', 'structure.php', 'login.php', 'export.php']],
        'admin' => [$admin, ['admin/home.php', 'admin/dashboard.php', 'admin/sections.php', 'admin/teachers.php', 'admin/teacher.php', 'admin/rooms.php', 'admin/periods.php', 'admin/users.php', 'account.php', 'export.php?teacher=1']],
        'docente' => [$teacher, ['teacher/index.php', 'teacher/preferences.php', 'account.php']],
    ];
    foreach ($pages as $who => [$jar, $paths]) {
        foreach ($paths as $path) {
            [$status, $body] = $get($path, $jar);
            $check($status === 200 && !preg_match('/Fatal error|Warning:|Notice:|Deprecated:|Parse error/', $body), "$who: $path carga sin errores");
        }
    }
    $check($get('admin/users.php', $anon)[0] === 302 && $get('admin/users.php', $teacher)[0] === 403, 'las páginas de administrador piden ser administrador');
    $check($get('teacher/index.php', $admin)[0] === 403, 'las páginas de docente piden ser docente');
    [, $csv] = $get('export.php?cycle=1', $anon);
    $check(str_contains($csv, 'Ciclo,Código,Curso'), 'export.php devuelve el CSV');
    [, $dash] = $get('admin/dashboard.php', $admin);
    $check(str_contains($dash, 'id="dash-data"'), 'el dashboard incluye sus datos');
} finally {
    foreach ($users as $name) {
        $pdo->prepare('DELETE FROM usuario WHERE nombre_usuario = ?')->execute([$name]);
    }
    proc_terminate($server);
    foreach ([$anon ?? null, $admin ?? null, $teacher ?? null] as $jar) {
        $jar && @unlink($jar);
    }
}
echo $failed ? "Fallaron $failed prueba(s).\n" : "Todas las pruebas pasaron.\n";
exit($failed ? 1 : 0);
