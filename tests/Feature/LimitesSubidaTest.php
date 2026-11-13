<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Los límites de subida tienen que estar coordinados entre capas.
 *
 * Esta prueba existe por un fallo real: la aplicación validaba fotografías de
 * hasta 5 MB mientras PHP tenía upload_max_filesize en 2 MB. PHP descartaba la
 * foto ANTES de que Laravel la viera, el formulario guardaba todo lo demás sin
 * quejarse y la fotografía desaparecía sin ningún mensaje. Costó encontrarlo
 * precisamente porque no fallaba: no pasaba nada.
 *
 * La cadena, de más externo a más interno:
 *
 *   nginx client_max_body_size  >=  post_max_size
 *   post_max_size               >=  upload_max_filesize
 *   upload_max_filesize         >=  orden_servicio.evidencias.max_kb
 *
 * nginx no se puede comprobar desde PHP; se revisa leyendo docker/nginx.conf.
 */
class LimitesSubidaTest extends TestCase
{
    public function test_php_admite_al_menos_lo_que_valida_la_aplicacion(): void
    {
        $limiteApp = (int) config('orden_servicio.evidencias.max_kb', 5120);
        $limitePhp = $this->aKilobytes((string) ini_get('upload_max_filesize'));

        $this->assertGreaterThanOrEqual(
            $limiteApp,
            $limitePhp,
            "upload_max_filesize ({$limitePhp} KB) es menor que el máximo que valida la "
            ."aplicación ({$limiteApp} KB). PHP descartará la fotografía sin avisar. "
            .'Ajusta docker/subidas.ini y reconstruye la imagen.'
        );
    }

    public function test_una_peticion_admite_al_menos_un_archivo_entero(): void
    {
        $subida = $this->aKilobytes((string) ini_get('upload_max_filesize'));
        $peticion = $this->aKilobytes((string) ini_get('post_max_size'));

        $this->assertGreaterThanOrEqual(
            $subida,
            $peticion,
            "post_max_size ({$peticion} KB) es menor que upload_max_filesize ({$subida} KB): "
            .'ni un solo archivo del tamaño permitido cabría en la petición.'
        );
    }

    public function test_nginx_no_es_mas_estrecho_que_php(): void
    {
        $configuracion = base_path('docker/nginx.conf');
        $this->assertFileExists($configuracion);

        preg_match('/client_max_body_size\s+(\S+);/', (string) file_get_contents($configuracion), $coincidencias);
        $this->assertNotEmpty($coincidencias, 'nginx debe declarar client_max_body_size de forma explícita.');

        $nginx = $this->aKilobytes($coincidencias[1]);
        $peticion = $this->aKilobytes((string) ini_get('post_max_size'));

        $this->assertGreaterThanOrEqual(
            $peticion,
            $nginx,
            "client_max_body_size ({$nginx} KB) corta antes que post_max_size ({$peticion} KB). "
            .'nginx devolvería un 413 propio y la petición no llegaría a Laravel.'
        );
    }

    public function test_la_memoria_alcanza_para_generar_una_miniatura(): void
    {
        $memoria = $this->aKilobytes((string) ini_get('memory_limit'));
        if ($memoria < 0) {
            $this->assertTrue(true, 'Sin límite de memoria.');

            return;
        }

        // GD necesita unos 4 bytes por píxel descomprimido.
        $megapixeles = (int) config('orden_servicio.evidencias.megapixeles_maximos', 25);
        $necesarios = (int) ceil($megapixeles * 1000000 * 4 / 1024);

        $this->assertGreaterThanOrEqual(
            $necesarios,
            $memoria,
            "memory_limit ({$memoria} KB) no alcanza para reducir una imagen de {$megapixeles} "
            ."megapíxeles (hacen falta ~{$necesarios} KB). Baja megapixeles_maximos o sube la memoria."
        );
    }

    /** Convierte 2M, 80M, 512K, 1G o -1 a kilobytes. */
    protected function aKilobytes(string $valor): int
    {
        $valor = trim($valor);
        if ($valor === '' || $valor === '-1') {
            return -1;
        }

        $numero = (float) $valor;
        $sufijo = strtolower(substr($valor, -1));

        return (int) match ($sufijo) {
            'g' => $numero * 1024 * 1024,
            'm' => $numero * 1024,
            'k' => $numero,
            default => $numero / 1024,
        };
    }
}
