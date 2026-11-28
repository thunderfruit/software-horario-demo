# Manual de usuario

El sistema tiene tres tipos de usuario. Lo que ves en la barra superior depende de tu rol.

## Visitante (sin ingresar)

- **Horario:** elige sede, periodo y, si quieres, un ciclo. Abre Escuela, Ciclo, Curso y Sección para ver la grilla semanal. **Descargar CSV** guarda lo que ves en una hoja de cálculo; **Imprimir** imprime solo lo que está expandido.
- **Horario por salón:** elige sede, tipo de salón y salón para ver su ocupación.
- **Estructura:** la universidad, sus sedes, facultades, escuelas y docentes.

## Docente

Ingresa con **Ingresar** (usuario y contraseña que te dio el administrador). Cambia la contraseña en **Mi cuenta**.

- **Mi horario:** tus clases definitivas de la semana, con opción de descargarlas en CSV.
- **Avisos:** arriba en Mi horario aparece un aviso cuando el administrador confirma o descarta una propuesta tuya. Puedes agregar tu horario a tu calendario (.ics).
- **Horario deseado:** para cada parte de tu carga (teoría, práctica, laboratorio) propón día y hora. Es una preferencia: el administrador la confirma o la descarta. Si tu propuesta se cruza con otra propuesta tuya o con tu horario definitivo, la página lo avisa (se guarda igual).

## Administrador

### Inicio

Resumen del periodo: partes sin docente, partes con horas por colocar, propuestas pendientes y docentes con más horas que las asignadas. Cada dato lleva a la página donde se arregla.

### Dashboard

Calendario semanal de lunes a viernes (07:00 a 22:00); los sábados no se muestran salvo que haya clases ese día o los agregues en **Más**.

1. Elige **sede** y **periodo**, y **ciclo** y **sección**. La pantalla empieza sin ningún curso elegido.
2. **Primero la carga horaria** (página Carga horaria): una parte sin docente no se puede colocar. El dashboard muestra el docente de cada parte, pero no se cambia aquí.
3. Elige un curso a la izquierda y toca la parte que quieres colocar (T, P o L). El calendario muestra una vista previa; con **un clic** el bloque queda colocado. Sin una parte elegida un clic en el calendario no crea nada. Esc o «Dejar de colocar» cancelan.
4. Reglas: una parte nunca pasa de las horas semanales de su curso, y de 13:00 a 14:00 (lunes a viernes) es el receso. Si el salón o el docente están ocupados, el bloque no se coloca y se explica por qué.
5. **Arrastra** un bloque para moverlo y **estira su borde inferior** para alargarlo. Con el bloque elegido también sirven las flechas, Mayús + flechas y Supr. Al tocar un bloque aparece una ficha flotante con su parte, docente, hora y salón.
6. **Deshacer** (o Ctrl + Z) revierte los últimos cambios de bloques, uno por uno, mientras la página siga abierta. Quitar un bloque no pide confirmación porque se puede deshacer.
7. **Propuestas** (con contador): las propuestas de los docentes; elige un salón y **Confirmar**, o **Descartar**.
8. **Más**: ver el horario por salón o por docente, agregar sábados, los colores, la ayuda y Imprimir.
9. Hay **avisos** que no impiden guardar: laboratorio en un aula (o teoría en un laboratorio), cruce con otro curso del mismo ciclo y sección, y docente con más horas programadas que asignadas.

### Carga horaria

Abre un curso del plan: dentro del desplegable creas sus secciones (también las de repetición) y eliges el docente de cada parte; cada elección se guarda sola. En el horario de cada sección puedes agregar bloques sin el dashboard.

### Docentes y Salones

Busca, crea y edita docentes; registra y elimina salones (un salón con clases programadas no se elimina). Desde la ficha de cada docente puedes descargar su horario.

### Periodos

Crea un periodo con sus fechas. **Copiar secciones** lleva las secciones de un periodo a otro vacío, con su docente por parte y sus bloques; no copia las propuestas de los docentes. Un periodo se cierra solo cuando pasa su fecha de fin.

### Usuarios

Crea cuentas de administrador o de docente, cambia contraseñas (también desbloquea la cuenta) y elimina usuarios. Cinco contraseñas incorrectas seguidas bloquean la cuenta 15 minutos.

## Dónde se puede usar y dónde no

Se puede usar:
- En un equipo propio con PHP 8.2 o superior, la extensión `pdo_pgsql` y PostgreSQL (`php -S localhost:8000 -t frontend`). Se desarrolló en Linux con VSCode.
- En XAMPP (Apache de XAMPP con PHP 8.2), siempre que PostgreSQL corra aparte y se publique solo `frontend/`.
- En Render, con el `Dockerfile` del repositorio y una base PostgreSQL con TLS.
- Para la Escuela de Informática, en las sedes Trujillo y Valle Jequetepeque.

No se puede o no se debe usar:
- Con la MySQL de XAMPP: la base es PostgreSQL y no hay versión para MySQL/MariaDB.
- Con la raíz del proyecto como raíz web: expondría `.env` (contraseña de la base) y `backend/`. La raíz web es siempre `frontend/`.
- Con un PHP sin `pdo_pgsql`.
- Con otras escuelas ni otras sedes: existen en la base, pero no aparecen en la interfaz.
- Las pruebas (`tests/`) no deben correr contra la base de producción: borran lo que crean y se niegan a correr con una base remota.
