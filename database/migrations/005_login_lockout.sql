-- Bloqueo temporal de la cuenta tras 5 contraseñas incorrectas seguidas (ver backend/auth.php).
BEGIN;

ALTER TABLE public.usuario
    ADD COLUMN failed_logins integer NOT NULL DEFAULT 0,
    ADD COLUMN locked_until timestamp with time zone;

COMMIT;
