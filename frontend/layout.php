<?php
require_once dirname(__DIR__) . '/backend/auth.php';

function e(?string $value, string $empty = '—'): string
{
    return htmlspecialchars($value ?? $empty, ENT_QUOTES, 'UTF-8');
}

// Path of the running page relative to frontend/, e.g. "admin/rooms.php".
function currentPage(): string
{
    return substr(realpath($_SERVER['SCRIPT_FILENAME']), strlen(__DIR__) + 1);
}

// Relative URL to a page under frontend/, so the app works at any mount point (/frontend/, /SoftwareHorario/, ...).
function url(string $path): string
{
    return str_repeat('../', substr_count(currentPage(), '/')) . $path;
}

// Asset URL with its modification time, so browsers load the new file after a deploy instead of a cached old one.
function asset(string $path): string
{
    return url($path) . '?v=' . (@filemtime(__DIR__ . '/' . $path) ?: 0);
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function requireRole(string $role): array
{
    $user = currentUser();
    if ($user === null) {
        redirect('login.php');
    }
    if ($user['rol'] !== $role) {
        http_response_code(403);
        exit('No tienes permiso para ver esta página.');
    }
    return $user;
}

// Period or campus chosen on any page stays chosen on the others (kept in the session); null when never chosen.
function remembered(string $key): ?int
{
    $value = intParam($_GET, $key);
    if ($value !== null && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['last_' . $key] = $value;
    }
    return $value ?? ($_SESSION['last_' . $key] ?? null);
}

// Reads an optional integer from GET/POST input; null when missing or not a positive integer.
function intParam(array $source, string $key): ?int
{
    $value = filter_var($source[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $value === false ? null : $value;
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrfToken()) . '">';
}

function selectOptions(array $rows, string $valueKey, string $labelKey, $selected, string $placeholder = ''): string
{
    $html = $placeholder !== '' ? '<option value="">' . e($placeholder) . '</option>' : '';
    foreach ($rows as $row) {
        $isSelected = (string) $row[$valueKey] === (string) $selected ? ' selected' : '';
        $html .= '<option value="' . e((string) $row[$valueKey]) . '"' . $isSelected . '>' . e($row[$labelKey]) . '</option>';
    }
    return $html;
}

// Groups rows by a column, keeping the order in which each group first appears.
function groupBy(array $rows, string $key): array
{
    $groups = [];
    foreach ($rows as $row) {
        $groups[$row[$key]][] = $row;
    }
    return $groups;
}

// Buttons over a tree of <details class="node">: expand/collapse all, and print (prints only what is expanded).
function pageTools(bool $tree = true): void
{
    ?>
    <p class="tools no-print">
        <?php if ($tree): ?>
            <button type="button" class="button secondary" aria-pressed="false" onclick="
                const open = this.getAttribute('aria-pressed') !== 'true';
                document.querySelectorAll('details.node').forEach(d => d.open = open);
                this.setAttribute('aria-pressed', open);
                this.textContent = open ? 'Contraer todo' : 'Expandir todo';">Expandir todo</button>
        <?php endif; ?>
        <button type="button" class="button secondary" onclick="window.print()">Imprimir</button>
    </p>
    <?php
}

// Role of the user's home page.
const HOME_PAGES = ['Administrador' => 'admin/home.php', 'Docente' => 'teacher/index.php'];

// $aside prints what goes to the right of the title, usually the filters form.
// $opts: 'workspace' => full-width app screen (no title block, no footer; close it with pageFooter(['workspace' => true])),
//        'css' => extra stylesheets under frontend/.
function pageHeader(string $title, ?callable $aside = null, array $opts = []): void
{
    $user = currentUser();
    // grouped so the menu fits one row: [label, href] is a link, [label, [links]] is a drop-down
    $schedules = ['Horarios', [['index.php', 'Horario'], ['rooms.php', 'Horario por salón']]];
    if (($user['rol'] ?? null) === 'Administrador') {
        $links = [['Inicio', 'admin/home.php'], ['Dashboard', 'admin/dashboard.php'], $schedules, ['Carga horaria', 'admin/sections.php'],
            ['Datos', [['admin/teachers.php', 'Docentes'], ['admin/rooms.php', 'Salones'], ['admin/periods.php', 'Periodos'], ['admin/users.php', 'Usuarios'], ['structure.php', 'Estructura']]]];
    } elseif (($user['rol'] ?? null) === 'Docente') {
        $links = [['Mi horario', 'teacher/index.php'], ['Horario deseado', 'teacher/preferences.php'], $schedules, ['Estructura', 'structure.php']];
    } else {
        $links = [$schedules, ['Estructura', 'structure.php']];
    }
    $flash = takeFlash();
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | Horarios UNT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="<?= e(asset('styles.css')) ?>">
    <?php foreach ($opts['css'] ?? [] as $css): ?>
    <link rel="stylesheet" href="<?= e(asset($css)) ?>">
    <?php endforeach; ?>
    <script>try { localStorage.removeItem('theme'); if (sessionStorage.getItem('theme') === 'dark') document.documentElement.dataset.theme = 'dark'; } catch (e) {}</script>
</head>
<body<?= !empty($opts['workspace']) ? ' class="workspace"' : '' ?><?= $user ? ' data-session="1"' : '' ?>>
<header class="topbar">
    <a class="brand" href="<?= e(url('index.php')) ?>">
        <span class="brand-text">
            <span class="brand-name">Universidad Nacional de Trujillo</span>
            <span class="brand-app">Sistema de horarios</span>
        </span>
    </a>
    <nav>
        <?php foreach ($links as [$label, $target]): ?>
            <?php if (is_array($target)): ?>
                <details class="menu<?= in_array(currentPage(), array_column($target, 0), true) ? ' current' : '' ?>">
                    <summary><?= e($label) ?></summary>
                    <div class="menu-list">
                        <?php foreach ($target as [$href, $text]): ?>
                            <a href="<?= e(url($href)) ?>"<?= $href === currentPage() ? ' aria-current="page"' : '' ?>><?= e($text) ?></a>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php else: ?>
                <a href="<?= e(url($target)) ?>"<?= $target === currentPage() ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if ($user): ?>
            <details class="menu<?= currentPage() === 'account.php' ? ' current' : '' ?>">
                <summary><?= e($user['nombre_usuario']) ?></summary>
                <div class="menu-list">
                    <a href="<?= e(url('account.php')) ?>"<?= currentPage() === 'account.php' ? ' aria-current="page"' : '' ?>>Mi cuenta</a>
                    <a href="<?= e(url('help.php')) ?>"<?= currentPage() === 'help.php' ? ' aria-current="page"' : '' ?>>Ayuda</a>
                    <button type="button" class="no-print" onclick="
                        const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
                        document.documentElement.dataset.theme = next;
                        try { sessionStorage.setItem('theme', next); } catch (e) {}">Cambiar a modo claro u oscuro</button>
                    <hr>
                    <form method="post" action="<?= e(url('logout.php')) ?>">
                        <?= csrfField() ?>
                        <button type="submit">Salir</button>
                    </form>
                </div>
            </details>
        <?php else: ?>
            <a href="<?= e(url('help.php')) ?>">Ayuda</a>
            <a href="<?= e(url('login.php')) ?>">Ingresar</a>
        <?php endif; ?>
    </nav>
</header>
<?php if (!empty($opts['workspace'])) {
    return;
} ?>
<main>
    <?php if (!empty($opts['crumbs'])): ?>
        <nav class="crumbs no-print" aria-label="Ruta">
            <?php foreach ($opts['crumbs'] as [$href, $text]): ?><a href="<?= e(url($href)) ?>"><?= e($text) ?></a> › <?php endforeach; ?><?= e($title) ?>
        </nav>
    <?php endif; ?>
    <div class="page-head">
        <h1><?= e($title) ?></h1>
        <?php if ($aside) {
            $aside();
        } ?>
    </div>
    <?php if ($flash): ?>
        <p class="flash <?= e($flash['type']) ?>"<?= !empty($flash['field']) ? ' data-field="' . e($flash['field']) . '"' : '' ?> role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($flash['text']) ?></p>
    <?php endif;
}

// Replaces the browser's confirm(): a form with data-confirm="Question" asks in a dialog first. Also closes open menus when clicking elsewhere.
function pageScripts(): void
{
    ?>
<dialog class="confirm" id="confirm-dialog">
    <h2 id="confirm-title">¿Seguro?</h2>
    <p id="confirm-text"></p>
    <div class="actions"><button type="button" class="secondary" id="confirm-no">Cancelar</button><button type="button" id="confirm-yes">Confirmar</button></div>
</dialog>
<script>
(() => {
    const dlg = document.getElementById('confirm-dialog');
    let pending = null;
    document.addEventListener('submit', (e) => {
        const f = e.target;
        if (!f.dataset.confirm || f.dataset.ok) return;
        e.preventDefault();
        pending = f;
        document.getElementById('confirm-text').textContent = f.dataset.confirm;
        dlg.showModal();
    });
    document.getElementById('confirm-no').onclick = () => dlg.close();
    document.getElementById('confirm-yes').onclick = () => { dlg.close(); if (pending) { pending.dataset.ok = '1'; pending.requestSubmit(); } };
    // a message about one field moves next to that field (and opens the panel that holds it)
    document.querySelectorAll('.flash[data-field]').forEach((msg) => {
        const field = document.querySelector(`[name="${msg.dataset.field}"]`);
        if (!field) return;
        field.closest('details')?.setAttribute('open', '');
        field.setAttribute('aria-invalid', 'true');
        msg.classList.add('field-error');
        (field.closest('label') || field).after(msg);
        field.focus();
    });
    // long selects (teachers) get a search box that narrows the options
    document.querySelectorAll('select.searchable').forEach((sel) => {
        if (sel.options.length < 15) return;
        const original = sel.innerHTML, all = [...sel.querySelectorAll('option')];
        const box = document.createElement('input');
        box.type = 'search'; box.placeholder = 'Buscar por nombre'; box.className = 'sel-search'; box.setAttribute('aria-label', 'Buscar por nombre');
        sel.before(box);
        box.addEventListener('input', () => {
            const q = box.value.trim().toLowerCase(), cur = sel.value;
            if (!q) { sel.innerHTML = original; sel.value = cur; return; }
            sel.replaceChildren(...all.filter((o) => o.value === '' || o.value === cur || o.textContent.toLowerCase().includes(q)).map((o) => o.cloneNode(true)));
            sel.value = cur;
        });
    });
    // password fields get a show/hide button
    document.querySelectorAll('input[type=password]').forEach((input) => {
        const btn = document.createElement('button');
        btn.type = 'button'; btn.className = 'link reveal'; btn.textContent = 'Mostrar'; btn.setAttribute('aria-label', 'Mostrar u ocultar la contraseña');
        btn.onclick = () => { const show = input.type === 'password'; input.type = show ? 'text' : 'password'; btn.textContent = show ? 'Ocultar' : 'Mostrar'; };
        input.after(btn);
    });
    // validation messages in Spanish, next to the field, instead of the browser's own
    document.addEventListener('invalid', (e) => {
        const f = e.target, v = f.validity;
        f.setCustomValidity(v.valueMissing ? 'Completa este campo.' : v.tooShort ? `Escribe al menos ${f.minLength} caracteres.` : v.rangeUnderflow ? `El valor mínimo es ${f.min}.` : '');
        f.addEventListener('input', () => f.setCustomValidity(''), { once: true });
    }, true);
    // tables with class "sortable": click a header to sort; more than 25 rows are paged
    document.querySelectorAll('table.sortable').forEach((table) => {
        const body = table.tBodies[0], rows = [...body.rows], per = 25;
        let page = 0;
        const nav = document.createElement('p'); nav.className = 'pager no-print';
        table.closest('.table-wrap').after(nav);
        const draw = () => {
            rows.forEach((r, i) => { r.hidden = i < page * per || i >= (page + 1) * per; });
            const pages = Math.ceil(rows.length / per);
            nav.replaceChildren();
            if (pages > 1) {
                const mk = (t, to, off) => { const b = document.createElement('button'); b.type = 'button'; b.className = 'secondary'; b.textContent = t; b.disabled = off; b.onclick = () => { page = to; draw(); }; return b; };
                nav.append(mk('Anterior', page - 1, page === 0), ` Página ${page + 1} de ${pages} `, mk('Siguiente', page + 1, page === pages - 1));
            }
        };
        table.tHead.querySelectorAll('th').forEach((th, col) => {
            if (th.dataset.nosort !== undefined || !th.textContent.trim()) return;
            th.style.cursor = 'pointer'; th.title = 'Ordenar por esta columna';
            th.onclick = () => {
                const dir = th.dataset.dir === 'asc' ? -1 : 1;
                table.tHead.querySelectorAll('th').forEach((o) => delete o.dataset.dir);
                th.dataset.dir = dir === 1 ? 'asc' : 'desc';
                rows.sort((a, b) => dir * a.cells[col].textContent.trim().localeCompare(b.cells[col].textContent.trim(), 'es', { numeric: true }));
                rows.forEach((r) => body.append(r)); page = 0; draw();
            };
        });
        draw();
    });
    // a search box with data-filter="CSS selector" hides the items that do not contain what you type
    document.querySelectorAll('input[data-filter]').forEach((box) => box.addEventListener('input', () => {
        const q = box.value.trim().toLowerCase();
        document.querySelectorAll(box.dataset.filter).forEach((n) => { n.hidden = q !== '' && !n.textContent.toLowerCase().includes(q); if (q && !n.hidden && n.tagName === 'DETAILS') n.open = true; });
    }));
    // a signed-in session ends after a while without activity: warn before and let the person keep it
    if (document.body.dataset.session) {
        let idle = Date.now();
        ['click', 'keydown', 'pointerdown'].forEach((ev) => document.addEventListener(ev, () => { idle = Date.now(); }));
        setInterval(() => {
            if (Date.now() - idle < 20 * 60 * 1000 || document.getElementById('session-warn')) return;
            const bar = document.createElement('div'); bar.id = 'session-warn'; bar.setAttribute('role', 'alert');
            bar.innerHTML = '<span>Tu sesión está por caducar por inactividad.</span> ';
            const keep = document.createElement('button'); keep.type = 'button'; keep.textContent = 'Seguir conectado';
            keep.onclick = () => fetch('ping.php', { credentials: 'same-origin' }).finally(() => { idle = Date.now(); bar.remove(); });
            bar.append(keep); document.body.append(bar);
        }, 30000);
    }
    document.addEventListener('click', (e) => document.querySelectorAll('details.menu[open], details.row-menu[open]').forEach((d) => { if (!d.contains(e.target)) d.open = false; }));
})();
</script>
    <?php
}

function pageFooter(array $opts = []): void
{
    if (!empty($opts['workspace'])) {
        pageScripts();
        echo "</body>\n</html>\n";
        return;
    }
    ?>
</main>
<footer class="footer">
    <span>Universidad Nacional de Trujillo</span>
</footer>
<?php pageScripts(); ?>
</body>
</html>
    <?php
}
