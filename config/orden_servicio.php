<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Versión del catálogo
    |--------------------------------------------------------------------------
    |
    | Cada respuesta guardada anota con qué versión del catálogo se registró.
    | Así una Orden de Servicio antigua sigue siendo legible aunque el catálogo
    | crezca o cambie de etiquetas. Súbela solo cuando cambie el SIGNIFICADO de
    | una clave; añadir ítems nuevos no obliga a subirla.
    |
    */
    'catalogo_version' => 2,

    /*
    |--------------------------------------------------------------------------
    | Inventario de recepción
    |--------------------------------------------------------------------------
    |
    | Las claves son estables porque forman parte del documento histórico.
    | Se pueden cambiar las etiquetas sin alterar los registros guardados.
    |
    | Las primeras existían desde la versión 1 y NO se renombran: hay OS ya
    | guardadas que las usan. Las siguientes vienen del formulario impreso de
    | LKW, que detalla por lado y por pieza.
    |
    | Donde el papel divide lo que aquí era general (luces, vidrios, espejos,
    | tapacubos), la clave antigua se conserva en 'inventario_heredado' para no
    | romper el historial, y las OS nuevas usan las detalladas.
    |
    */
    'inventario_recepcion' => [
        // --- Catálogo original (versión 1). No renombrar. ---
        'radio' => 'Radio / CD / MP3',
        'parlantes' => 'Parlantes',
        'encendedor' => 'Encendedor',
        'tapasol' => 'Tapasol',
        'cabeceras' => 'Cabeceras',
        'pisos' => 'Sobre pisos',
        'cinturones' => 'Cinturones de seguridad',
        'herramientas' => 'Estuche de herramientas',
        'botiquin' => 'Botiquín de primeros auxilios',
        'gata' => 'Gata',
        'llave_ruedas' => 'Llave de ruedas',
        'manivela' => 'Manivela',
        'triangulo' => 'Triángulo de seguridad',
        'manual' => 'Manual',
        'extintor' => 'Extintor',
        'llanta_auxilio' => 'Llanta de auxilio',

        // --- Detalle del formulario impreso (versión 2). ---
        'cinturon_conductor' => 'Cinturón seguridad conductor',
        'cinturon_acompanante' => 'Cinturón seguridad acompañante',
        'luz_interior' => 'Luz interior',
        'guinche' => 'Guinche',
        'halogenos' => 'Halógenos',
        'farol_izquierdo' => 'Farol izquierdo',
        'farol_derecho' => 'Farol derecho',
        'guinador_izquierdo' => 'Guiñador izquierdo',
        'guinador_derecho' => 'Guiñador derecho',
        'stop_izquierdo' => 'Stop izquierdo',
        'stop_derecho' => 'Stop derecho',
        'luz_placa' => 'Luz de placa',
        'espejo_izquierdo' => 'Espejo izquierdo',
        'espejo_derecho' => 'Espejo derecho',
        'parabrisas' => 'Parabrisas',
        'limpia_parabrisas' => 'Limpia parabrisas',
        'vidrio_trasero' => 'Vidrio trasero',
        'vidrio_lateral_izquierdo' => 'Vidrio lateral izquierdo',
        'vidrio_lateral_derecho' => 'Vidrio lateral derecho',
        'vidrio_deflector_izquierdo' => 'Vidrio deflector lateral izquierdo',
        'vidrio_deflector_derecho' => 'Vidrio deflector lateral derecho',
        'tapacubos_delantero_izquierdo' => 'Tapacubos delantero izquierdo',
        'tapacubos_delantero_derecho' => 'Tapacubos delantero derecho',
        'tapa_tanque_combustible' => 'Tapa de tanque de combustible',
        'antena' => 'Antena',
        'emblema' => 'Emblema',
    ],

    /*
    | Claves generales de la versión 1 que el formulario impreso desglosa.
    | Las OS antiguas las siguen mostrando; las nuevas usan el detalle.
    | PENDIENTE DE LKW: confirmar si alguna debe retirarse del catálogo.
    */
    'inventario_heredado' => [
        'luces' => 'Luces completas',
        'vidrios' => 'Vidrios completos',
        'espejos' => 'Espejos completos',
        'tapacubos' => 'Tapacubos',
    ],

    /*
    |--------------------------------------------------------------------------
    | Servicio de mantenimiento preventivo
    |--------------------------------------------------------------------------
    | Casillas del formulario. Se marcan las que correspondan al ingreso.
    */
    'servicios_preventivos' => [
        'entrega' => 'Entrega',
        'asentamiento' => 'Asentamiento',
        'lubricacion' => 'Lubricación',
        'mp1' => 'MP 1',
        'mp2' => 'MP 2',
        'mp3' => 'MP 3',
        'garantia_interna' => 'Garantía interna',
        'garantia_externa' => 'Garantía externa',
    ],

    /*
    |--------------------------------------------------------------------------
    | Servicio de lubricación
    |--------------------------------------------------------------------------
    | Cada conjunto admite revisión o cambio, nunca ambos.
    */
    'servicio_lubricacion' => [
        'motor' => 'Motor',
        'caja' => 'Caja',
        'corona' => 'Corona',
        'otro' => 'Otro',
    ],
    'servicio_lubricacion_valores' => [
        'revision' => 'Revisión',
        'cambio' => 'Cambio',
    ],

    /*
    |--------------------------------------------------------------------------
    | Lavado
    |--------------------------------------------------------------------------
    */
    'lavado_mantenimiento' => [
        'motor' => 'Motor',
        'caja' => 'Caja',
        'corona' => 'Corona',
        'ruedas' => 'Ruedas',
        'tanque_combustible' => 'Tanque de combustible',
        'camion' => 'Camión',
        'implemento' => 'Implemento',
        'repuesto' => 'Repuesto',
    ],
    'lavado_entrega' => [
        'camion' => 'Camión',
        'implemento' => 'Implemento',
    ],

    /*
    |--------------------------------------------------------------------------
    | Categorías de la tabla de respuestas
    |--------------------------------------------------------------------------
    | categoría => [etiqueta, clave del catálogo, tipo de valor]
    */
    'checklist_categorias' => [
        'inventario' => ['Inventario de equipo', 'inventario_recepcion', 'si_no'],
        'preventivo' => ['Servicio de mantenimiento preventivo', 'servicios_preventivos', 'si_no'],
        'lubricacion' => ['Servicio de lubricación', 'servicio_lubricacion', 'revision_cambio'],
        'lavado_mantenimiento' => ['Lavado para el mantenimiento', 'lavado_mantenimiento', 'si_no'],
        'lavado_entrega' => ['Lavado para entrega al cliente', 'lavado_entrega', 'si_no'],
    ],

    'formas_contacto' => [
        'presencial' => 'Presencial',
        'telefono' => 'Teléfono',
        'whatsapp' => 'WhatsApp',
        'correo' => 'Correo electrónico',
        'otro' => 'Otro',
    ],

    /*
    |--------------------------------------------------------------------------
    | Límites de las listas abiertas
    |--------------------------------------------------------------------------
    | El formulario impreso trae 10 líneas de mantenimiento correctivo y 3 de
    | servicios recomendados. Se respetan como máximo.
    */
    'max_trabajos_correctivos' => 10,
    'max_servicios_recomendados' => 3,

    /*
    |--------------------------------------------------------------------------
    | Estado físico del vehículo en la recepción
    |--------------------------------------------------------------------------
    | El formulario impreso trae el dibujo del camión con sus cuatro vistas y
    | el jefe de taller marca ahí los golpes. El diagrama es el mismo que está
    | incrustado en el Excel original, así que la hoja en pantalla y la hoja en
    | papel muestran el mismo vehículo.
    */
    'diagrama_vehiculo' => 'img/os/camion-vistas.png',

    // Cuadrantes del diagrama, en porcentaje. Sirven para deducir de qué vista
    // es una marca a partir de dónde se hizo clic: [x_hasta, y_hasta].
    'diagrama_cuadrantes' => [
        'lateral_izq' => ['Lateral izquierdo', 62, 48],
        'frontal' => ['Frontal', 100, 48],
        'posterior' => ['Posterior', 38, 100],
        'lateral_der' => ['Lateral derecho', 100, 100],
    ],

    'tipos_dano' => [
        'golpe' => 'Golpe',
        'rayon' => 'Rayón',
        'abolladura' => 'Abolladura',
        'rotura' => 'Rotura / fisura',
        'faltante' => 'Faltante',
        'oxido' => 'Óxido / corrosión',
        'fuga' => 'Fuga',
        'otro' => 'Otro',
    ],

    'max_marcas_dano' => 30,

    /*
    | Fotografías del estado del vehículo. Son datos del cliente: el disco es
    | privado y las imágenes se sirven por una ruta que comprueba sucursal.
    | [PENDIENTE LKW] al contratar el almacenamiento de objetos basta con
    | EVIDENCIAS_DISCO=s3; no se toca el código.
    */
    'evidencias' => [
        'disco' => env('EVIDENCIAS_DISCO', 'evidencias'),
        'max_por_orden' => 12,
        'max_kb' => 5120,
        'mimes' => ['jpg', 'jpeg', 'png', 'webp'],

        // Miniaturas. La hoja enseña recuadros de ~118 px; 320 cubre pantallas
        // de alta densidad sin desperdiciar. Requiere GD: si no está, la hoja
        // recurre a la imagen original y nada se rompe.
        'miniatura_lado' => 320,
        'miniatura_calidad' => 78,
        // Tope de seguridad: una foto mayor que esto no se reduce, para no
        // agotar la memoria del proceso. GD necesita ~4 bytes por píxel.
        'megapixeles_maximos' => 25,
    ],
];
