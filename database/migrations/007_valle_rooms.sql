-- Salones y secciones de práctica de la sede Valle Jequetepeque (datos de ejemplo, no son los reales).
-- shortcut: nombres y aforos inventados; reemplazar por los salones reales de la sede.
BEGIN;

INSERT INTO public.salon (categoria_salon_id, escuela_id, nombre, capacidad, sede_id)
SELECT cs.categoria_salon_id, e.escuela_id, s.nombre, s.capacidad, se.sede_id
FROM (VALUES ('VALLE 101', 'Aula', 35), ('VALLE 102', 'Aula', 35), ('VALLE 103', 'Aula', 30), ('VALLE 201', 'Aula', 40),
             ('VALLE LAB 1', 'Laboratorio', 25), ('VALLE LAB 2', 'Laboratorio', 25), ('VALLE AUDITORIO', 'Auditorio', 80)) AS s(nombre, categoria, capacidad)
JOIN public.categoria_salon cs ON cs.nombre = s.categoria
JOIN public.escuela e ON e.nombre = 'Informática'
JOIN public.sede se ON se.nombre = 'Valle Jequetepeque'
WHERE NOT EXISTS (SELECT 1 FROM public.salon x WHERE x.nombre = s.nombre AND x.sede_id = se.sede_id);

-- Secciones A de los tres primeros ciclos, para que la sede tenga cursos donde colocar los horarios; sin docentes: se asignan en Carga horaria.
INSERT INTO public.seccion (escuela_id, curso_id, periodo_id, letra, extraordinaria, sede_id)
SELECT ec.escuela_id, ec.curso_id, p.periodo_id, 'A', false, se.sede_id
FROM public.escuela_curso ec
JOIN public.escuela e ON e.escuela_id = ec.escuela_id AND e.nombre = 'Informática'
JOIN public.periodo p ON p.nombre = '2026-II'
JOIN public.sede se ON se.nombre = 'Valle Jequetepeque'
WHERE ec.ciclo <= 3
ON CONFLICT DO NOTHING;

COMMIT;
