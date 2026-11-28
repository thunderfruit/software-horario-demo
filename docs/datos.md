# Datos

La base es PostgreSQL (probada con la 18). Los archivos están en `database/`.

| Archivo | Contenido |
|---|---|
| `schema.sql` | Estructura completa (tablas, restricciones, índices). Ya incluye las migraciones 001 a 006 y 008 (la 007 va en `seed.sql`). Se ejecuta sobre una base vacía. |
| `seed.sql` | Datos iniciales. Se ejecuta una sola vez, después de `schema.sql`. |
| `migrations/` | Cambios que se aplican, en orden, a una base que ya existía. |

Orden de carga: `createdb horarios`, `psql -d horarios -f database/schema.sql`, `psql -d horarios -f database/seed.sql`. Los usuarios no vienen en `seed.sql`: se crean con `php backend/create_user.php`.

## Tablas

| Grupo | Tablas | Qué guardan |
|---|---|---|
| Universidad | `facultad`, `sede`, `escuela`, `departamento` | Facultades, las sedes (el seed trae Trujillo, Valle Jequetepeque, Huamachuco y Santiago de Chuco; la interfaz usa las dos primeras), escuelas y departamentos académicos. |
| Plan de estudios | `curso`, `escuela_curso`, `curso_prerrequisito` | Cursos con sus horas de teoría, práctica y laboratorio, el ciclo y los créditos por escuela, y los prerrequisitos. |
| Docentes | `docente`, `categoria`, `grado_academico`, `modalidad`, `plaza`, `docente_categoria_historial`, `docente_asignacion_periodo` | Datos del docente, su categoría (con historial; solo una vigente a la vez), modalidad y las horas asignadas en cada periodo. |
| Espacios | `salon`, `categoria_salon` | Salones por sede y su tipo (aula o laboratorio). |
| Periodos | `periodo` | Periodos académicos (el seed trae 2026-II, del 24 de agosto al 19 de diciembre de 2026). |
| Horario | `seccion`, `carga_horaria`, `horario_deseado`, `horario_detalle` | Secciones (con su sede), el docente de cada parte, las propuestas del docente y los bloques definitivos (día, hora, salón, docente, tipo). |
| Acceso | `usuario` | Cuentas con rol (Administrador o Docente), contraseña con hash y contador de fallos de ingreso. |

## Reglas que hace cumplir la base

- `no_choque_salon` y `no_choque_docente` (restricciones `EXCLUDE` en `horario_detalle`): un salón o un docente no pueden tener dos bloques que se crucen el mismo día y periodo. La página explica el choque.
- Un solo registro vigente por docente en `docente_categoria_historial` (índice único parcial).
- `set_updated_at()`: disparador que actualiza `updated_at` en `seccion`, `plaza` y el historial de categorías.

## Datos iniciales (`seed.sql`)

Facultades, las cuatro sedes, escuelas y departamentos de la UNT; grados, modalidades y categorías; el periodo 2026-II; los salones de Informática; los docentes del Departamento Académico de Informática con su categoría y asignación; y el plan de estudios de Informática (60 cursos, 215 créditos, 47 prerrequisitos), con una comprobación al final contra esos totales.

## Origen de los datos

Los docentes del seed provienen de fuentes no oficiales (una lista previa y hojas de asistencia del departamento). No traen grado académico ni documento, y a los contratados (B1/B2) les falta la dedicación. Los salones tienen una capacidad provisional de 40. Todas las escuelas están en la sede Trujillo en el seed.

## Migraciones

| Archivo | Cambio |
|---|---|
| `001_facultad.sql` | Agrega facultades; el docente pertenece al departamento, no a la escuela. |
| `002_plan_and_sections.sql` | Plan de estudios (ciclo, créditos, horas, prerrequisitos) y secciones con docente por bloque. |
| `003_users_and_extraordinary_sections.sql` | Usuarios con rol y secciones extraordinarias (repitencia). |
| `004_campus_and_teaching_load.sql` | Sede de cada escuela, carga horaria y horario deseado. |
| `005_login_lockout.sql` | Bloqueo de cuenta tras 5 contraseñas incorrectas. |
| `006_section_campus.sql` | Sede de cada sección: la misma letra puede existir en Trujillo y en Valle Jequetepeque. |
| `007_valle_rooms.sql` | Salones y secciones A de ejemplo (ciclos I a III) para la sede Valle Jequetepeque. Datos inventados. |
| `008_notices.sql` | Tabla `aviso`: mensajes al docente cuando el administrador confirma o descarta una propuesta. |
