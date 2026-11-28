# SoftwareHorario

[Español](README.es.md)

Teaching timetable system for the School of Informatics of the National University of Trujillo, for its Trujillo and Valle Jequetepeque campuses (PHP + PostgreSQL). The interface and `docs/` are in Spanish.

**Status:** course project (Software Engineering II); demonstration copy with fictitious teachers.

## Screenshots

**Administrator dashboard**

![Administrator dashboard](docs/img/dashboard.png)

**Public timetable**

![Public timetable](docs/img/schedule.png)

All data in the screenshots is fictitious.

## Features

- **Public:** timetable by campus, period and cycle; timetable by room; university structure.
- **Administrator:** weekly calendar where blocks are created, dragged and resized; teaching load; periods (including copying one into the next); users, teachers and rooms.
- **Teacher:** own timetable and preferred hours.
- The database rejects room and teacher clashes; the dashboard also warns about softer problems such as exceeding a teacher's hours.
- CSV export, printing, and login lockout after 5 failed attempts.

## Structure

- `backend/`: connection, session and logic over the database.
- `frontend/`: the pages. It is the only folder published on the web server.
- `database/`: `schema.sql`, `seed.sql` and `migrations/`.
- `tests/`: logic and full-page tests.
- `docs/`: [code](docs/codigo.md), [data](docs/datos.md), [user manual](docs/manual.md) and [diagrams](docs/diagramas.md).
- `Dockerfile`: PHP 8.2 + Apache image.

## Getting started

Requires PHP 8.2+ with `pdo_pgsql` and PostgreSQL (tested with 18).

```bash
createdb horarios
psql -d horarios -f database/schema.sql
psql -d horarios -f database/seed.sql
cp .env.example .env                          # then fill in your credentials
php backend/connection.php                    # check the connection
php backend/create_user.php admin admin       # asks for a password (8+ characters)
php -S localhost:8000 -t frontend             # http://localhost:8000/
```

Always use `-t frontend`: without it the server would also publish `.env` and `backend/`. For XAMPP and Render instructions see the [Spanish README](README.es.md).

## Tests

```bash
php tests/schedule_test.php
php tests/pages_test.php
```

They use the database in `.env`, delete what they create and refuse to run on a non-local host.

## Branding and license

The university shield and logo are protected marks and are not included. [MIT](LICENSE).
