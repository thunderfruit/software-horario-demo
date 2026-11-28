# Diagramas

Los diagramas están en Mermaid: GitHub los dibuja directamente, y para otros editores se pegan en https://mermaid.live.

## Casos de uso

```mermaid
flowchart LR
    V([Visitante])
    D([Docente])
    A([Administrador])
    D -. es un .-> V
    A -. es un .-> V

    subgraph Publico[Sin ingresar]
        U1(Ver horario por ciclo)
        U2(Ver horario por salón)
        U3(Ver la estructura de la universidad)
        U4(Descargar horario en CSV)
    end
    subgraph Doc[Docente]
        U5(Ver su horario definitivo)
        U6(Proponer día y hora de cada parte de su carga)
        U7(Cambiar su contraseña)
    end
    subgraph Adm[Administrador]
        U8(Armar horarios en el dashboard)
        U9(Asignar docentes a las secciones)
        U10(Confirmar o descartar propuestas)
        U11(Gestionar docentes y salones)
        U12(Crear periodos y copiar secciones)
        U13(Gestionar usuarios)
    end

    V --- U1 & U2 & U3 & U4
    D --- U5 & U6 & U7
    A --- U8 & U9 & U10 & U11 & U12 & U13
    U8 -. incluye .-> U14(Detectar choques y avisos)
    U10 -. incluye .-> U14
```

## Entidad-relación

Resumen de las tablas principales (`database/schema.sql` tiene todas las columnas). Un salón o un docente no puede tener dos bloques que se crucen en el mismo periodo (restricción `EXCLUDE` en `horario_detalle`).

```mermaid
erDiagram
    SEDE ||--o{ SALON : tiene
    SEDE ||--o{ SECCION : "se dicta en"
    SEDE ||--o{ ESCUELA : "funciona en"
    CATEGORIA_SALON ||--o{ SALON : clasifica
    FACULTAD ||--o{ ESCUELA : agrupa
    FACULTAD ||--o{ DEPARTAMENTO : agrupa
    DEPARTAMENTO ||--o{ DOCENTE : "pertenece"
    ESCUELA ||--o{ ESCUELA_CURSO : "plan de estudios"
    CURSO ||--o{ ESCUELA_CURSO : "ciclo"
    CURSO ||--o{ CURSO_PRERREQUISITO : requiere
    ESCUELA_CURSO ||--o{ SECCION : "se abre como"
    PERIODO ||--o{ SECCION : contiene
    SECCION ||--o{ CARGA_HORARIA : "una por parte"
    DOCENTE ||--o{ CARGA_HORARIA : "dicta"
    CARGA_HORARIA ||--o{ HORARIO_DESEADO : "propuestas"
    SECCION ||--o{ HORARIO_DETALLE : "bloques"
    DOCENTE ||--o{ HORARIO_DETALLE : dicta
    SALON ||--o{ HORARIO_DETALLE : aloja
    DOCENTE ||--o{ DOCENTE_ASIGNACION_PERIODO : "horas del periodo"
    PERIODO ||--o{ DOCENTE_ASIGNACION_PERIODO : tiene
    CATEGORIA ||--o{ DOCENTE_ASIGNACION_PERIODO : tiene
    MODALIDAD ||--o{ DOCENTE_ASIGNACION_PERIODO : tiene
    DOCENTE ||--o| USUARIO : "cuenta"

    SECCION {
        int seccion_id PK
        string letra
        bool extraordinaria
    }
    CARGA_HORARIA {
        int carga_horaria_id PK
        string tipo_sesion "Teoría, Práctica o Laboratorio"
    }
    HORARIO_DETALLE {
        int horario_detalle_id PK
        string tipo_sesion
        string dia_semana
        time hora_inicio
        time hora_fin
    }
    HORARIO_DESEADO {
        int horario_deseado_id PK
        string dia_semana
        time hora_inicio
        time hora_fin
    }
    SALON {
        int salon_id PK
        string nombre
        int capacidad
    }
    USUARIO {
        int usuario_id PK
        string rol "Administrador o Docente"
    }
```
