-- Avisos para el docente: se crean cuando el administrador confirma o descarta una de sus propuestas de horario.
BEGIN;

CREATE TABLE public.aviso (
    aviso_id serial PRIMARY KEY,
    docente_id integer NOT NULL REFERENCES public.docente(docente_id) ON DELETE CASCADE,
    texto text NOT NULL,
    creado timestamp with time zone NOT NULL DEFAULT now(),
    leido boolean NOT NULL DEFAULT false
);

CREATE INDEX ix_aviso_docente ON public.aviso (docente_id, leido);

COMMIT;
