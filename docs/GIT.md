# Repositorio Git de SG-LKW

El proyecto tiene su **propio** repositorio, independiente de cualquier proyecto
anterior. El bundle `sg-lkw-fase0.bundle` conserva el historial de la base
original; el desarrollo actual continúa en el repositorio real.

    sg-lkw-fase0.bundle

## Estado actual

El repositorio **está recuperado** dentro de la carpeta: existe `.git`, la rama
de trabajo es `codex/fase1-cierre` y `git log --oneline` muestra el historial. Se recuperó de forma
segura desde el bundle **sin sobrescribir el código** (sin `git checkout -f` ni
`git reset --hard`): se clonó el bundle en una carpeta temporal y se copió
únicamente su `.git`. Cualquier diferencia entre el código actual y el último
commit aparece normalmente en `git status`.

Puntos de control principales:

```
1ca68fb Checkpoint: flujo funcional de proformas y OS fase 1.
875097c Escalabilidad Fase 0.
7a6b965 Correcciones Fase 0: worker, Git, PostgreSQL, respaldo y docs.
8764439 Paginacion: vistas propias vendor.pagination.lkw / lkw-simple + pruebas.
9ea22e1 Docker build: .dockerignore + limpieza de bootstrap/cache (--no-dev).
97a0dec Estabilizacion base tecnica (Docker/PostgreSQL, worker, RolController).
8e3ccde SG-LKW Fase 0: plataforma base.
```

No versiona `.env`, `vendor/`, `node_modules`, bases `.sqlite`, respaldos ni
artefactos de Docker; `composer.lock` **sí** se versiona. No hay remoto externo
configurado y **no** se hace push.

## Si necesitas re-recuperarlo en otra máquina (Windows)

```bat
cd C:\Users\Zzzar\Documents\SG-LKW
git clone sg-lkw-fase0.bundle ..\_tmp_sglkw
move ..\_tmp_sglkw\.git .git
rmdir /s /q ..\_tmp_sglkw
git status
```

Revisa las diferencias con `git diff` **antes** de decidir nada; NO uses
`git checkout -f` sin comparar, para no descartar cambios posteriores. El bundle
se conserva como respaldo (no lo borres).

El bundle de Fase 0 es histórico y no sustituye al repositorio actual. Después de
cada entrega se genera un bundle nuevo fuera del repositorio y se verifica con
`git bundle verify`. No hay remoto configurado, por lo que los commits y ese
bundle son las copias locales disponibles.

## Flujo sugerido
- Ramas: `main` (producción) · `develop` (integración) · `feature/*`.
- Mensajes: `tipo: resumen` (`feat:`, `fix:`, `docs:`, `test:`).
- No hacer push a ningún remoto hasta que LKW provea el repositorio.
