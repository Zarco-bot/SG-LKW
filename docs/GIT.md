# Repositorio Git de SG-LKW

El proyecto tiene su **propio** repositorio, independiente del proyecto anterior.
Se entrega la historia como un bundle portable:

    sg-lkw-fase0.bundle

Contiene un commit inicial en la rama `main` con el estado actual (137 archivos
versionados). Se verificó que **no** versiona `.env`, `vendor/`, `node_modules`,
bases `.sqlite`, respaldos ni artefactos de Docker; `composer.lock` **sí** se
versiona.

## Por qué un bundle

El repositorio se preparó en un entorno cuyo puente de archivos no permite las
operaciones internas de Git (borrar/renombrar objetos), por lo que el `.git`
generado ahí no es fiable. **En tu Windows, Git funciona con normalidad.** El
bundle traslada la historia intacta a tu máquina.

## Dejar el repositorio funcionando (Windows, ~1 min)

Si dentro de `SG-LKW` quedó una carpeta `.git` incompleta, bórrala primero con el
Explorador (o `rmdir /s /q .git`).

### Opción A — Restaurar la historia desde el bundle (recomendada)
```bat
cd C:\Users\Zzzar\Documents\SG-LKW
rmdir /s /q .git
git clone sg-lkw-fase0.bundle ..\_tmp_sglkw
move ..\_tmp_sglkw\.git .git
rmdir /s /q ..\_tmp_sglkw
git checkout -f main
git status
```

### Opción B — Inicializar de cero (sin historia previa)
```bat
cd C:\Users\Zzzar\Documents\SG-LKW
rmdir /s /q .git
git init -b main
git add -A
git commit -m "SG-LKW Fase 0: plataforma base (pruebas 60/60)"
git status
```

En ambos casos `.gitignore` evita versionar secretos, `vendor/`, bases y
respaldos. Tras restaurar puedes borrar `sg-lkw-fase0.bundle`.

## Flujo sugerido
- Ramas: `main` (producción) · `develop` (integración) · `feature/*`.
- Mensajes: `tipo: resumen` (`feat:`, `fix:`, `docs:`, `test:`).
- No hacer push a ningún remoto hasta que LKW provea el repositorio.
