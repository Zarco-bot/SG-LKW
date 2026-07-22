# Importación de datos por lotes

La Fase 0 **prepara** un motor de importación extensible para grandes volúmenes.
Los importadores concretos llegarán con cada módulo y con el archivo definitivo
de LKW; aquí queda el mecanismo, probado y listo.

## Piezas

| Pieza | Ubicación | Rol |
|---|---|---|
| `lotes_importacion` | migración | Un lote por archivo/bloque; `hash_contenido` único. |
| `errores_importacion` | migración | Un registro por fila con error. |
| `LoteImportacion` | `app/Models` | Registra lotes de forma idempotente (`iniciar`). |
| `ErrorImportacion` | `app/Models` | Errores por fila (con la fila cruda). |
| `ImportadorLote` | `app/Support/Importacion` | Contrato: `reglas()` y `persistir()`. |
| `ProcesarLoteImportacion` | `app/Jobs` | Procesa el lote en segundo plano (cola). |
| `config/importacion.php` | config | Mapa `tipo → importador` y tamaño de lote. |

## Cómo funciona

1. **Registrar el lote:** `LoteImportacion::iniciar($tipo, $contenido, $meta)`
   calcula el SHA-256 del contenido. Si ese hash ya existe, devuelve el lote
   previo marcado como **duplicado** y no se reprocesa (evita duplicar cuando un
   lote se repite).
2. **Trocear y despachar:** las filas se dividen en bloques
   (`config('importacion.tamano_lote')`, por defecto 500) y se despacha
   `ProcesarLoteImportacion` a la cola. Así **no se carga todo en memoria**.
3. **Procesar fila por fila:** cada fila se valida con las `reglas()` del
   importador del `tipo`. Las válidas se persisten; las inválidas generan un
   registro en `errores_importacion` (fila, columna, mensaje y datos crudos) sin
   detener el resto.
4. **Cerrar el lote:** se actualizan los conteos y el estado
   (`completado` o `completado_con_errores`). Reprocesar un lote ya terminado no
   hace nada (idempotente). Un `tipo` sin importador registrado marca el lote
   como `fallido` con claridad.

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

## Pruebas

`ImportacionLotesTest` cubre: deduplicación por hash, registro de errores por
fila, idempotencia del reproceso y el caso de `tipo` sin importador. Ver
`PRUEBAS_FASE_0.md`.

## Ejecución en segundo plano (worker de colas)

> **Nota de estado:** el worker tuvo un error de arranque
> (`CollisionServiceProvider not found`) porque el bind mount de desarrollo le
> exponía el `bootstrap/cache/packages.php` que la app genera **con**
> dependencias de desarrollo, mientras la imagen del worker se construye con
> `--no-dev`. Se corrigió dándole a cada contenedor su **propio** `bootstrap/cache`
> (volumen anónimo en `docker-compose.yml`), sin mover `collision` a producción ni
> quitar `--no-dev`. Debe **reverificarse** con `docker compose up -d --build`,
> `docker compose ps` (worker en `Up`) y `docker compose logs worker` (sin el
> error) antes de darlo por funcionando.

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
