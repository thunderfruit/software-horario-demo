# SoftwareHorario

[English](README.md)

Sistema de horarios docentes de la Escuela de Informática de la Universidad Nacional de Trujillo, para las sedes Trujillo y Valle Jequetepeque (PHP + PostgreSQL). Las demás escuelas existen en la base pero no aparecen en la interfaz.

**Estado:** proyecto del curso de Ingeniería de Software II; copia de demostración con docentes ficticios.

## Capturas

**Dashboard del administrador**

![Dashboard del administrador](docs/img/dashboard.png)

**Horario público**

![Horario público](docs/img/schedule.png)

Los datos de las capturas son ficticios.

## Estructura

- `backend/`: conexión, sesión y lógica sobre la base de datos.
- `frontend/`: las páginas que ve el usuario. Es la única carpeta que se publica en el servidor web.
- `database/`: `schema.sql`, `seed.sql` y `migrations/`.
- `tests/`: pruebas de la lógica y de las páginas completas.
- `docs/`: documentación detallada (abajo).
- `Dockerfile`: imagen para Render.

## Documentación

- [Código](docs/codigo.md): qué hace cada archivo PHP.
- [Datos](docs/datos.md): tablas, reglas, datos iniciales y migraciones del SQL.
- [Manual de usuario](docs/manual.md): operaciones por rol, y dónde se puede usar el sistema y dónde no.
- [Diagramas](docs/diagramas.md): casos de uso y entidad-relación.

## Requisitos

- PHP 8.2 o superior con la extensión `pdo_pgsql`.
- PostgreSQL (probado con la versión 18).
- Desarrollado en Linux con VSCode.

## Puesta en marcha

1. Crea la base de datos y cárgala:
   ```
   createdb horarios
   psql -d horarios -f database/schema.sql
   psql -d horarios -f database/seed.sql
   ```
2. Copia `.env.example` a `.env` y pon tus credenciales. `.env` no se sube al repositorio.
3. Comprueba la conexión: `php backend/connection.php`
4. Crea los usuarios. La contraseña se pide por teclado y debe tener al menos 8 caracteres:
   ```
   php backend/create_user.php admin admin
   php backend/create_user.php docente1 docente 9012
   ```
   El último argumento es el código del docente.
5. Desde la raíz del proyecto, inicia el servidor **solo con `frontend/` como raíz web**: `php -S localhost:8000 -t frontend`. Sin `-t frontend`, el servidor también publicaría `.env` (con la contraseña de la base) y `backend/`.
6. Abre http://localhost:8000/

Si ya tenías la base creada, aplica solo las migraciones nuevas en orden, por ejemplo:
`psql -d horarios -f database/migrations/006_section_campus.sql`. Las migraciones van de `001` a `008`; `schema.sql` ya las incluye.

### Con XAMPP

1. Enlaza **solo** `frontend/` dentro de `htdocs`, nunca la raíz del proyecto, porque expondría `.env` y `.git/`. Desde la raíz del proyecto:
   ```
   sudo ln -s "$PWD/frontend" /opt/lampp/htdocs/SoftwareHorario
   ```
2. Apache de XAMPP corre como el usuario `daemon`, que no puede leer tu carpeta personal (en Fedora, `/home/<usuario>` tiene permisos `700`) y responde **403 Forbidden**. En un equipo de desarrollo, haz que Apache corra con tu usuario editando `/opt/lampp/etc/httpd.conf`:
   ```
   User <tu_usuario>
   Group <tu_usuario>
   ```
   En lugar de esto podrías dar `chmod o+x` a cada carpeta de la ruta, pero tu carpeta personal quedaría accesible para cualquier usuario del sistema.
3. Arranca solo Apache, desde el panel (`sudo /opt/lampp/manager-linux-x64.run`) o con `sudo /opt/lampp/lampp startapache`. No hace falta la MySQL de XAMPP, porque la base es PostgreSQL, que debe estar corriendo aparte. El PHP de XAMPP 8.2 ya trae `pdo_pgsql`. La zona horaria de la base se fija en `America/Lima` al conectar. Si editas `httpd.conf` con Apache encendido, reinícialo.
4. Abre http://localhost/SoftwareHorario/ (`http://localhost` a secas muestra la portada de XAMPP).

### Despliegue en Render

El `Dockerfile` construye una imagen de PHP 8.2 con Apache y `pdo_pgsql` que publica solo `frontend/` (`backend/` queda fuera de la raíz web). La conexión sale de las variables de entorno `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` y `DB_SSLMODE` (por defecto `require` en la imagen; localmente `prefer`). Si `DB_HOST` está definida no se lee `.env`. Cada push a la rama principal despliega solo. Detrás del proxy de Render la cookie de sesión se marca segura según `X-Forwarded-Proto`.

## Uso

| Quién | Páginas |
|---|---|
| Público, sin login | **Horario:** filtra por sede, periodo y, si quieres, por ciclo; se despliega Escuela → Ciclo (con su grilla semanal) → Curso → Sección. **Horario por salón:** Sede → Tipo de salón → Salón, con su grilla. **Estructura:** Universidad → Sedes → Facultades → Escuelas y Departamentos → Docentes. |
| Administrador | **Dashboard:** espacio de trabajo a pantalla completa con un calendario semanal (lunes a sábado, 07:00 a 22:00). A la izquierda, la lista de cursos del ciclo y sección elegidos con sus horas programadas, y las propuestas de los docentes; a la derecha, el bloque seleccionado. Se crean bloques con un clic en un espacio vacío, se mueven arrastrándolos, se alargan estirando su borde inferior (o con el teclado: flechas, Mayús + flechas, Supr) y se editan docente, salón y tipo en el panel. Todo se guarda al instante; si choca con otro salón o docente, el bloque vuelve a su sitio y se explica el choque. Se cambia de sede (Trujillo o Valle Jequetepeque) arriba; en cada sede se crean las secciones que faltan desde la lista. Las vistas Salón y Docente muestran lo mismo filtrado. **Carga horaria:** crea las secciones de los cursos del plan (también las de repetición) y asigna un docente a cada parte (teoría, práctica, laboratorio); el árbol Ciclo → Curso → Sección marca los cursos sin sección. En el horario de cada sección confirma o descarta lo que proponen los docentes, eligiendo el salón, o agrega bloques directamente. **Periodos:** crea periodos y copia las secciones, con su carga y sus bloques, a un periodo vacío. **Usuarios:** crea cuentas, cambia contraseñas y elimina usuarios. **Docentes:** busca por código, apellidos, documento, facultad, departamento, categoría y modalidad; crea y edita docentes. **Salones:** registra salones y los busca por nombre, sede, tipo y escuela. |
| Docente | **Mi horario:** su horario semanal definitivo. **Horario deseado:** para cada parte de su carga propone día y hora; es una preferencia, no reserva salón ni es definitiva, y avisa si se cruza con otra propuesta o con su horario definitivo. |
| Todos los que ingresan | **Mi cuenta:** cambiar la contraseña. |

- **Árboles:** cada nivel se expande y contrae; el botón **Expandir todo** abre o cierra todos a la vez. Al imprimir sale solo lo que está expandido.

- **Bloques de horario:** cada uno tiene su tipo de sesión (teoría, práctica o laboratorio) y su propio docente, así que teoría y práctica pueden tener docentes distintos.
- **Choques:** la base de datos rechaza que un salón o un docente tenga dos bloques que se crucen en el mismo periodo, y la página explica con qué bloque choca.
- **Avisos:** además, el dashboard guarda el bloque pero avisa si es un laboratorio en un aula (o teoría en un laboratorio), si se cruza con otro curso del mismo ciclo y sección, o si el docente supera las horas asignadas del periodo. No son rechazos porque los datos de partida ya tienen cruces de ciclo.
- **CSV:** `export.php` descarga el horario por ciclo (desde Horario) o por docente (desde Mi horario y la ficha del docente).
- **Impresión:** las grillas se pueden imprimir; la impresión oculta la barra de navegación y los filtros.
- **Tema:** la interfaz es clara por defecto; el modo oscuro solo se activa con el botón de la luna del encabezado y dura mientras la pestaña siga abierta; cada visita nueva empieza en claro.
- **Sedes:** cada sección y cada salón pertenecen a una sede, y un bloque solo puede usar salones de la sede de su sección. La misma letra de sección puede existir en dos sedes.

## Pruebas

```
php tests/schedule_test.php
php tests/pages_test.php
```

La primera prueba la lógica; la segunda levanta el servidor, ingresa como administrador y como docente y carga cada página. Usan la base configurada en `.env` y borran al terminar todo lo que crean. Se niega a correr si `DB_HOST` no es local (para no escribir en producción por error); `ALLOW_REMOTE_TESTS=1` lo permite.

## Funciones implementadas

- [x] Avisos de carga docente, tipo de salón y choques por ciclo (avisan, no impiden guardar).
- [x] Avance del periodo: el dashboard cuenta las partes con horas sin programar en la lista de cursos.
- [x] Avisar al docente cuando sus propuestas se cruzan entre sí o con su horario definitivo.
- [x] Exportar los horarios a CSV por docente o por ciclo.
- [x] Copiar las secciones y bloques de un periodo al siguiente.
- [x] Página de periodos (crear; un periodo se cierra al pasar su fecha de fin), página de usuarios y cambio de contraseña.
- [x] Limitar los intentos fallidos de login (5 fallos bloquean la cuenta 15 minutos).
- [x] Pruebas de páginas completas y diagramas de casos de uso y entidad-relación, y manual de usuario (`docs/`).

## Marca

Esta copia no incluye el escudo ni el logo de la UNT (marca protegida). Los datos de docentes son ficticios.

## Licencia

[MIT](LICENSE).
