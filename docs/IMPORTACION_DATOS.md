# Importación de datos por lotes

La Fase 0 **prepara** un motor de importación extensible para grandes volúmenes.
Los importadores concretos llegarán con cada módulo y con el archivo definitivo
de LKW; aquí queda el mecanismo, probado y listo.

## Dos caminos: por archivo (escalable) y por array (lotes pequeños)

Hay **dos** jobs. Para grandes volúmenes se usa el de **archivo**.

| Pieza | Ubicación | Rol |
|---|---|---|
| `lotes_importacion` | migración | Un lote; `hash_contenido` único; guarda `disco`, `ruta` y `ultima_fila` (cursor). |
| `errores_importacion` | migración | Un registro por fila con error. |
| `LoteImportacion` | `app/Models` | `desdeArchivo()` (escalable) e `iniciar()` (array). |
| `ErrorImportacion` | `app/Models` | Errores por fila (con la fila cruda). |
| `ImportadorLote` | `app/Support/Importacion` | Contrato: `reglas()` y `persistir()` (idempotente). |
| **`ProcesarArchivoImportacion`** | `app/Jobs` | **Recomendado.** Payload pequeño (solo el ID); lee el archivo desde `Storage` por bloques. |
| `ProcesarLoteImportacion` | `app/Jobs` | Camino simple para lotes pequeños ya en memoria (array de filas). |
| `config/importacion.php` | config | `tipo → importador`, `tamano_lote`, `disco`. |

## Cómo funciona (por archivo — escalable)

1. **Guardar el archivo** en un disco de `Storage` (privado en dev, S3 en prod):
   `Storage::disk(config('importacion.disco'))->put(...)`.
2. **Registrar el lote:** `LoteImportacion::desdeArchivo($tipo, $disco, $ruta, $meta)`.
   El SHA-256 se calcula **leyendo el archivo por bloques de 1 MB** (no se carga
   entero). Si ese hash ya existe → lote **duplicado**, no se reprocesa.
3. **Despachar** `ProcesarArchivoImportacion::dispatch($lote->id)`. El payload en
   la tabla `jobs` es diminuto (un entero), no miles de filas.
4. **Procesar por bloques:** el job abre el archivo con `readStream` y lee
   **fila a fila** (`fgetcsv`); la memoria se mantiene acotada sin importar el
   tamaño. Cada `bloque_tamano` filas persiste el progreso (`ultima_fila`).
5. **Reanudar sin duplicar:** si el job falla, el reintento **salta** las filas
   `≤ ultima_fila`. Con un `persistir()` idempotente (updateOrCreate por clave de
   negocio) no hay duplicados aunque se reintente o continúe tras un error.
6. **Errores por fila** en `errores_importacion` (fila, columna, mensaje, datos
   crudos) sin detener el resto.
7. **Cerrar:** estado `completado`/`completado_con_errores`; se **borra el
   archivo temporal solo al terminar correctamente**. Un `tipo` sin importador o
   un archivo ausente marcan el lote `fallido` y **conservan** el archivo para
   diagnóstico.

## Añadir un importador (fases posteriores)

```php
// app/Support/Importacion/Importadores/ClientesImportador.php
class ClientesImportador implements ImportadorLote
{
    public function reglas(): array
    {
        return ['nombre' => 'required|string', 'nit' => 'required'];
    }

    public function persistir(array $fila): void
    {
        Cliente::updateOrCreate(['nit' => $fila['nit']], $fila); // idempotente
    }
}
```

```php
// config/importacion.php
'importadores' => [
    'clientes' => \App\Support\Importacion\Importadores\ClientesImportador::class,
],
```

## Registro de errores y reproceso

Cada error guarda la fila cruda en `datos`, de modo que se puede corregir el
origen y volver a importar. Como la deduplicación es por hash del contenido,
reenviar el mismo archivo no duplica; un archivo corregido tiene otro hash y sí
se procesa.

## Almacenamiento del archivo (S3 en producción)

Los archivos se guardan con `Storage` en el disco `config('importacion.disco')`
(por defecto `importaciones`, local **privado**). En producción se pone
`IMPORTACION_DISCO=s3` sin tocar el código. Para usar S3 hace falta la
dependencia oficial de Flysystem:

```bash
composer require league/flysystem-aws-s3-v3 "^3.0"
```

(No se instaló en esta iteración porque el entorno de construcción no tiene
acceso a Packagist; queda documentada para instalarse y verificarse.) Límites,
tipos permitidos, tamaño máximo y nombres seguros se documentan en
`ARQUITECTURA.md`.

## Pruebas

- `ImportacionArchivoTest` (motor por archivo): payload pequeño (solo el ID),
  procesamiento por bloques desde `Storage::fake`, reanudación desde el cursor
  sin reprocesar, idempotencia, registro de errores, deduplicación por hash de
  archivo, y borrado del temporal solo al completar (se conserva si falla).
- `ImportacionMemoriaTest`: 20.000 filas sintéticas con memoria acotada
  (demuestra la lectura por bloques).
- `ImportacionLotesTest` (camino por array): deduplicación, errores por fila,
  idempotencia y `tipo` sin importador.

Ver `PRUEBAS_FASE_0.md`.

## Ejecución en segundo plano (worker de colas)

> **Estado verificado el 28/07/2026:** el worker tuvo un error de arranque
> (`CollisionServiceProvider not found`) porque el bind mount de desarrollo le
> exponía el `bootstrap/cache/packages.php` que la app genera **con**
> dependencias de desarrollo, mientras la imagen del worker se construye con
> `--no-dev`. Se corrigió dándole a cada contenedor su **propio** `bootstrap/cache`
> (volumen anónimo en `docker-compose.yml`), sin mover `collision` a producción ni
> quitar `--no-dev`. La imagen fue reconstruida; worker y scheduler quedaron
> `Up`, ejecutándose como `www-data`, sin jobs fallidos. El job de prueba produjo
> un latido visible en `/health/worker`.

`QUEUE_CONNECTION=database`; las tablas de colas (`jobs`, `failed_jobs`,
`job_batches`) ya existen. El `docker-compose.yml` incluye un servicio
**`worker`** (`sg-lkw-worker`) que ejecuta `php artisan queue:work`, espera a que
PostgreSQL esté disponible y se reinicia (`unless-stopped`). Se comprueba con
`docker compose ps` (estado `Up`) y `docker compose logs worker`. Sin
Docker, se procesa con `php artisan queue:work`.

> **Alcance actual:** existe el **motor** de importación y el **worker** que
> procesa la cola, pero **no** hay todavía un importador empresarial real
> (clientes, vehículos, repuestos…). Esos importadores se implementarán cuando
> LKW entregue el archivo definitivo. Hasta entonces, el mapa
> `config('importacion.importadores')` está vacío a propósito.
