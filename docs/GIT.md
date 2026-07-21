# Repositorio Git de SG-LKW

El proyecto tiene su **propio** repositorio, independiente del proyecto anterior.
La historia se entrega como un bundle portable:

    sg-lkw-fase0.bundle

Contiene la rama `main` con **2 commits** (139 archivos versionados):

```
HEAD  Estabilizacion base tecnica (Docker/PostgreSQL, worker de colas,
      RolController anti-escalada + pruebas, docs). Suite 66/66.
      SG-LKW Fase 0: plataforma base. Suite 60/60.  (commit inicial)
```

Se verificó que **no** versiona `.env`, `vendor/`, `node_modules`, bases
`.sqlite`, respaldos ni artefactos de Docker; `composer.lock` **sí** se versiona.
Actualmente la carpeta **no** tiene `.git` (se dejó limpia); restáuralo así:

## Por qué un bundle

El repositorio se preparó en un entorno cuyo puente de archivos no permite las
operaciones internas de Git (borrar/renombrar objetos), por lo que no es fiable
crear el `.git` ahí. **En tu Windows, Git funciona con normalidad.** El bundle
traslada la historia intacta a tu máquina, y su commit HEAD **coincide** con los
archivos actuales de la carpeta (no se pierde nada al restaurar).

## Restaurar el repositorio (Windows, ~1 min)

### Opción A — Recuperar la historia desde el bundle (recomendada)
```bat
cd C:\Users\Zzzar\Documents\SG-LKW
git clone sg-lkw-fase0.bundle ..\_tmp_sglkw
move ..\_tmp_sglkw\.git .git
rmdir /s /q ..\_tmp_sglkw
git status
```
Como el HEAD del bundle refleja los archivos actuales, `git status` debe quedar
**limpio** (sin cambios). Si aparecieran diferencias, revísalas con `git diff`
**antes** de decidir; NO uses `git checkout -f` sin comparar, para no descartar
cambios posteriores.

### Opción B — Inicializar de cero (sin historia previa)
```bat
cd C:\Users\Zzzar\Documents\SG-LKW
git init -b main
git add -A
git commit -m "SG-LKW Fase 0: base tecnica estabilizada (pruebas 66/66)"
git status
```

En ambos casos `.gitignore` evita versionar secretos, `vendor/`, bases y
respaldos. Tras restaurar puedes borrar `sg-lkw-fase0.bundle`.

## Flujo sugerido
- Ramas: `main` (producción) · `develop` (integración) · `feature/*`.
- Mensajes: `tipo: resumen` (`feat:`, `fix:`, `docs:`, `test:`).
- No hacer push a ningún remoto hasta que LKW provea el repositorio.
