# Repositorio Git de SG-LKW

El proyecto tiene su **propio** repositorio, independiente de cualquier proyecto
anterior. El historial se conserva además en un bundle portable de respaldo:

    sg-lkw-fase0.bundle

## Estado actual

El repositorio **está recuperado** dentro de la carpeta: existe `.git`, la rama
activa es `main` y `git log --oneline` muestra el historial. Se recuperó de forma
segura desde el bundle **sin sobrescribir el código** (sin `git checkout -f` ni
`git reset --hard`): se clonó el bundle en una carpeta temporal y se copió
únicamente su `.git`. Cualquier diferencia entre el código actual y el último
commit aparece normalmente en `git status`.

Historial (de más reciente a inicial):

```
… Correcciones: worker (bootstrap/cache por contenedor), Git recuperado,
  phpunit.pgsql hereda conexion, scripts de respaldo endurecidos, docs.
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

> El bundle `sg-lkw-fase0.bundle` **no** se regeneró en esta iteración a
> propósito: se regenera después de verificar en tu entorno (worker en `Up`,
> suite en SQLite y PostgreSQL, ensayo de restauración). Hasta entonces, el `.git`
> recuperado + el commit local nuevo son la fuente de verdad; el bundle es el
> respaldo del historial previo.

## Flujo sugerido
- Ramas: `main` (producción) · `develop` (integración) · `feature/*`.
- Mensajes: `tipo: resumen` (`feat:`, `fix:`, `docs:`, `test:`).
- No hacer push a ningún remoto hasta que LKW provea el repositorio.
