<?php

namespace App\Services;

/**
 * Miniaturas de las fotografías del estado del vehículo.
 *
 * Una foto de celular pesa varios megabytes. Sin miniatura, abrir una Orden de
 * Servicio con el cupo lleno descarga decenas de megabytes solo para enseñar
 * recuadros de 118 píxeles. Aquí se reduce una vez, al guardar.
 *
 * Reglas de la clase:
 *
 *   - Si GD no está compilada, devuelve null. NO es un error: la hoja enseña la
 *     imagen original y todo sigue funcionando. Así el sistema no se rompe en
 *     una máquina que aún no reconstruyó la imagen de Docker.
 *   - Si la foto ya es más pequeña que el lado máximo, devuelve null: hacer una
 *     "miniatura" más grande que el original no tiene sentido.
 *   - Si la imagen es descomunal, devuelve null antes de intentarlo, para no
 *     agotar la memoria del proceso por una foto.
 *
 * Quien llama nunca debe dejar que un fallo aquí impida guardar la fotografía.
 */
class MiniaturaImagen
{
    public function __construct(
        protected int $ladoMaximo = 320,
        protected int $calidad = 78,
        protected int $megapixelesMaximos = 25,
    ) {}

    public static function desdeConfiguracion(): self
    {
        return new self(
            (int) config('orden_servicio.evidencias.miniatura_lado', 320),
            (int) config('orden_servicio.evidencias.miniatura_calidad', 78),
            (int) config('orden_servicio.evidencias.megapixeles_maximos', 25),
        );
    }

    /** GD compilada y con las funciones que se usan aquí. */
    public static function disponible(): bool
    {
        return function_exists('imagecreatefromstring')
            && function_exists('imagecopyresampled')
            && function_exists('imagecreatetruecolor');
    }

    /**
     * @return array{contenido: string, extension: string, ancho: int, alto: int}|null
     */
    public function generar(string $rutaOriginal): ?array
    {
        if (! self::disponible() || ! is_readable($rutaOriginal)) {
            return null;
        }

        $medidas = @getimagesize($rutaOriginal);
        if (! is_array($medidas)) {
            return null;
        }

        [$ancho, $alto] = $medidas;
        $tipo = $medidas[2] ?? null;
        if ($ancho < 1 || $alto < 1) {
            return null;
        }
        if (($ancho * $alto) > ($this->megapixelesMaximos * 1000000)) {
            return null;
        }

        $giro = $this->giroSegunExif($rutaOriginal, $tipo);

        // Ya cabe y no hay que enderezarla: no hace falta una copia.
        if (max($ancho, $alto) <= $this->ladoMaximo && $giro === 0) {
            return null;
        }

        $origen = @imagecreatefromstring((string) file_get_contents($rutaOriginal));
        if ($origen === false) {
            return null;
        }

        try {
            if ($giro !== 0 && function_exists('imagerotate')) {
                $girada = @imagerotate($origen, $giro, 0);
                if ($girada !== false) {
                    imagedestroy($origen);
                    $origen = $girada;
                    // Un giro de 90° o 270° intercambia ancho y alto.
                    if ($giro === 90 || $giro === 270) {
                        [$ancho, $alto] = [$alto, $ancho];
                    }
                }
            }

            $escala = min(1, $this->ladoMaximo / max($ancho, $alto));
            $nuevoAncho = max(1, (int) round($ancho * $escala));
            $nuevoAlto = max(1, (int) round($alto * $escala));

            $destino = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
            if ($destino === false) {
                return null;
            }

            $conservaAlfa = $tipo === IMAGETYPE_PNG || $tipo === IMAGETYPE_WEBP;
            if ($conservaAlfa) {
                imagealphablending($destino, false);
                imagesavealpha($destino, true);
                $transparente = imagecolorallocatealpha($destino, 0, 0, 0, 127);
                imagefilledrectangle($destino, 0, 0, $nuevoAncho, $nuevoAlto, $transparente);
            } else {
                // Un JPEG no tiene transparencia: fondo blanco en lugar de negro.
                $blanco = imagecolorallocate($destino, 255, 255, 255);
                imagefilledrectangle($destino, 0, 0, $nuevoAncho, $nuevoAlto, $blanco);
            }

            imagecopyresampled($destino, $origen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

            $salida = $this->codificar($destino, $tipo);
            imagedestroy($destino);

            if ($salida === null) {
                return null;
            }

            return [
                'contenido' => $salida['contenido'],
                'extension' => $salida['extension'],
                'ancho' => $nuevoAncho,
                'alto' => $nuevoAlto,
            ];
        } finally {
            if (is_object($origen)) {
                imagedestroy($origen);
            }
        }
    }

    /**
     * PNG se conserva como PNG por la transparencia; el resto sale en JPEG,
     * que es el formato que todos los navegadores leen y el que menos ocupa
     * para una fotografía.
     *
     * @return array{contenido: string, extension: string}|null
     */
    protected function codificar(\GdImage $imagen, ?int $tipo): ?array
    {
        $esPng = $tipo === IMAGETYPE_PNG;

        ob_start();
        $ok = $esPng
            ? imagepng($imagen, null, 6)
            : imagejpeg($imagen, null, $this->calidad);
        $contenido = (string) ob_get_clean();

        if (! $ok || $contenido === '') {
            return null;
        }

        return ['contenido' => $contenido, 'extension' => $esPng ? 'png' : 'jpg'];
    }

    /**
     * Grados que hay que girar según la etiqueta EXIF.
     *
     * Los celulares no rotan el archivo: guardan la foto tal como salió del
     * sensor y anotan aparte cómo estaba el teléfono. Sin esto, una foto
     * tomada en vertical se ve tumbada en la miniatura.
     */
    protected function giroSegunExif(string $ruta, ?int $tipo): int
    {
        if ($tipo !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return 0;
        }

        $exif = @exif_read_data($ruta);
        $orientacion = (int) ($exif['Orientation'] ?? 0);

        return match ($orientacion) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };
    }
}
