# Código

El proyecto es PHP 8.2 sin framework. La carpeta `backend/` tiene la lógica y las consultas SQL; la carpeta `frontend/` tiene las páginas, que llaman a esas funciones. Solo `frontend/` se publica en el servidor web.

Cómo fluye una petición: la página (`frontend/*.php`) carga `layout.php`, que carga `backend/connection.php` y `backend/auth.php`; la página llama a funciones de `backend/` y dibuja el resultado. Todas las consultas usan sentencias preparadas de PDO.

## backend/

| Archivo | Para qué sirve |
|---|---|
| `connection.php` | Crea la conexión PDO a PostgreSQL. Lee las variables `DB_*` del entorno (Render) o de `.env` (local), fija la zona horaria `America/Lima` y envía los errores al registro del servidor, no a la página. Tiene `likePattern()` para buscar `%` y `_` como texto. Con `php backend/connection.php` prueba la conexión (solo desde la consola). |
| `auth.php` | Sesión y seguridad: `login()` (5 fallos bloquean la cuenta 15 minutos), `logout()`, `currentUser()`, token CSRF (`csrfToken()`, `verifyCsrf()`), mensajes de una sola vez (`flash()`) y `dbErrorMessage()`, que traduce los errores de restricciones de PostgreSQL a un texto para el usuario. |
| `schedule.php` | Núcleo del horario. Periodos, sedes y salones; secciones (`createSection()`, `listSections()`); bloques de horario (`addBlock()`, `updateBlock()`, `deleteBlock()`); `findConflicts()` detecta choques de salón y docente y `conflictText()` los explica; `blockWarnings()` calcula los avisos que no impiden guardar (laboratorio en aula, cruce de ciclo, horas de más del docente). |
| `teaching_load.php` | Carga horaria: qué docente dicta cada parte (teoría, práctica, laboratorio) de una sección (`saveLoads()`), y las propuestas de horario del docente (`addDesiredBlock()`, `confirmDesiredBlock()` las vuelve bloques definitivos, `proposalWarnings()` avisa si se cruzan). |
| `summary.php` | `adminSummary()`: lo que falta por periodo (partes sin docente, horas por colocar, propuestas, docentes con exceso); lo usa la página Inicio. |
| `dashboard.php` | Datos y ediciones del dashboard: `dashboardData()` reúne en un solo paquete secciones, bloques, salones, docentes y propuestas de un periodo y una sede; `checkedBlock()` valida lo que envía el navegador antes de guardarlo. |
| `teachers.php` | Búsqueda de docentes por varios filtros, ficha, creación y edición (`saveTeacher()`), categoría vigente e historial, y los catálogos de los formularios. |
| `admin.php` | Periodos (`createPeriod()`, `copyPeriod()` copia secciones, carga y bloques a un periodo vacío) y usuarios (`createUser()`, `setPassword()`, `deleteUser()`). |
| `create_user.php` | Script de consola para crear el primer usuario. Pide la contraseña por teclado para que no quede en el historial. |

## frontend/

### Páginas públicas

| Archivo | Para qué sirve |
|---|---|
| `index.php` | Horario: filtros de sede, periodo y ciclo; árbol Escuela, Ciclo, Curso, Sección con su grilla. |
| `rooms.php` | Horario por salón: Sede, Tipo de salón, Salón. |
| `structure.php` | Estructura: Universidad, Sedes, Facultades, Escuelas y Departamentos, Docentes. |
| `export.php` | Descarga el horario en CSV, por ciclo o por docente. |
| `login.php`, `logout.php` | Ingreso y salida (la salida solo acepta POST). |
| `account.php` | Cambio de contraseña (para cualquier usuario con sesión). |

### Piezas compartidas

| Archivo | Para qué sirve |
|---|---|
| `home.php` (admin) | Inicio del administrador: estado del periodo y enlaces a lo que falta. |
| `help.php` | Ayuda corta por rol. |
| `ping.php` | Mantiene viva la sesión (botón «Seguir conectado»). |
| `layout.php` | Cabecera, barra de navegación según el rol, pie, `requireRole()` (protege cada página), `e()` (escapa HTML), `selectOptions()` y otras ayudas. |
| `grid.php` | `renderGrid()` dibuja la grilla semanal de lunes a sábado, una fila por hora. |
| `styles.css` | Estilos de todo el sitio (modo claro y oscuro, impresión). |
| `dashboard.css`, `dashboard.js` | Estilos y script del dashboard: calendario, arrastrar, estirar y teclado. Cada cambio se envía a `admin/api.php`; si el servidor lo rechaza, el bloque vuelve a su sitio. |
| `img/` | Escudo, logo y favicon. |

### admin/ (solo Administrador)

| Archivo | Para qué sirve |
|---|---|
| `dashboard.php` | Espacio de trabajo a pantalla completa; entrega los datos a `dashboard.js`. |
| `api.php` | Punto JSON del dashboard: cargar los datos, crear, mover, alargar y borrar bloques, crear secciones, confirmar o descartar propuestas. Solo POST, con cookie de sesión y cabecera `X-CSRF-Token`. |
| `sections.php`, `section.php` | Carga horaria: árbol de secciones y detalle de una sección (docentes, bloques, propuestas). |
| `teachers.php`, `teacher.php` | Lista con filtros y ficha de docente. |
| `rooms.php` | Salones: registrar, buscar y eliminar. |
| `periods.php` | Crear periodos y copiar un periodo a otro. |
| `users.php` | Crear usuarios, cambiar contraseñas, eliminar. |

### teacher/ (solo Docente)

| Archivo | Para qué sirve |
|---|---|
| `index.php` | Mi horario: sus clases definitivas. |
| `preferences.php` | Horario deseado: propone día y hora para cada parte de su carga. |

## tests/

- `schedule_test.php`: prueba la lógica de `backend/` (choques, avisos, copia de periodos) contra la base de `.env`.
- `pages_test.php`: levanta el servidor, ingresa como administrador y como docente y carga cada página.
- Ambas borran lo que crean y se niegan a correr contra una base remota (salvo `ALLOW_REMOTE_TESTS=1`).

## Despliegue

`Dockerfile` construye PHP 8.2 con Apache y `pdo_pgsql` y publica solo `frontend/`. Se usa en Render.
