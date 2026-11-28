-- Cada sección se dicta en una sede. La misma letra puede existir en dos sedes (Trujillo y Valle Jequetepeque).
BEGIN;

ALTER TABLE public.seccion
    ADD COLUMN sede_id integer NOT NULL DEFAULT 1 REFERENCES public.sede(sede_id);

ALTER TABLE public.seccion DROP CONSTRAINT seccion_escuela_id_curso_id_periodo_id_letra_key;
ALTER TABLE public.seccion
    ADD CONSTRAINT seccion_escuela_id_curso_id_periodo_id_letra_sede_id_key UNIQUE (escuela_id, curso_id, periodo_id, letra, sede_id);

COMMIT;
