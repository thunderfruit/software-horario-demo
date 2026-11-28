<?php
require_once __DIR__ . '/layout.php';
$role = currentUser()['rol'] ?? null;
pageHeader('Ayuda');
?>
<p class="hint">Pasos para empezar. El manual completo está en <code>docs/manual.md</code>.</p>
<?php if ($role === 'Administrador' || $role === null): ?>
    <h2>Armar los horarios (administrador)</h2>
    <ol>
        <li><strong>Carga horaria:</strong> abre un curso, crea su sección y elige el docente de cada parte (teoría, práctica, laboratorio). Cada elección se guarda sola.</li>
        <li><strong>Dashboard:</strong> elige el ciclo y la sección, toca un curso y luego la parte que quieres colocar, y haz clic en el calendario. De 13:00 a 14:00 es el receso.</li>
        <li><strong>Propuestas:</strong> si un docente propuso un horario, confírmalo o descártalo en el botón Propuestas; el docente recibe un aviso.</li>
        <li><strong>Inicio:</strong> te dice qué falta: partes sin docente, horas por colocar y docentes con más horas de las asignadas.</li>
        <li>Si te equivocas, <strong>Deshacer</strong> (o Ctrl + Z) revierte tus últimos cambios en el dashboard.</li>
    </ol>
<?php endif; ?>
<?php if ($role === 'Docente' || $role === null): ?>
    <h2>Docentes</h2>
    <ol>
        <li><strong>Mi horario:</strong> tus clases de la semana. Puedes descargarlas en CSV o agregarlas a tu calendario (.ics).</li>
        <li><strong>Horario deseado:</strong> propón el día y la hora que prefieres para cada parte de tu carga. Es una preferencia: el administrador la confirma o la descarta.</li>
        <li>Los avisos sobre tus propuestas aparecen arriba en Mi horario.</li>
    </ol>
<?php endif; ?>
<h2>Teclado en el dashboard</h2>
<p>Con un bloque elegido: flechas para moverlo, Mayús y flechas para alargarlo, Supr para quitarlo, Esc para soltarlo.</p>
<?php pageFooter(); ?>
