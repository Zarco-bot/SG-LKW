# SG-LKW · Notas de los prototipos de interfaz

Documento técnico. Todo lo que antes se explicaba dentro de la pantalla vive ahora aquí.
Los prototipos son estáticos y viven solo en `docs/`: no tocan Blade, CSS de producción,
controladores, modelos, rutas, base de datos ni pruebas.

| Archivo | Qué es |
|---|---|
| `docs/prototipo-ui-documento-simple.html` | **Propuesta vigente.** Interfaz «documento primero». |
| `docs/prototipo-ui.html` | Versión anterior, más cargada. Se conserva solo para comparar. |

---

# A · Variante «documento primero»

## A.1 Qué se eliminó

| Elemento retirado | Por qué |
|---|---|
| Conmutador «Modo trabajo / Modo documento» | Daba la impresión de dos sistemas distintos. Ahora la edición **ya es** el documento. |
| El segundo formulario del modo documento | Había dos representaciones separadas. Ahora hay una sola hoja; «Vista previa» solo cambia su apariencia. |
| Índice lateral de secciones | Ocupaba una columna permanente. Sustituido por un desplegable «Ir a sección…». |
| Barra horizontal de chips | Segunda navegación redundante. |
| Subtotales repetidos (índice + cabecera de sección + resumen) | Queda **un solo** subtotal por tabla, en su pie, como en el formulario impreso. |
| Barra inferior de cuatro bloques | Reducida a una línea: total, pendientes y dos acciones. |
| Cabecera fija con cuatro bloques de identidad | Los datos del cliente y del camión ya están en la hoja; no hacía falta repetirlos arriba. |
| Etiquetas de estado repetidas por sección | Solo queda el estado del documento, una vez, en la barra superior. |
| Cajas de notas de diseño, avisos explicativos y textos «así funciona» | Pasan a este archivo. |
| Menú lateral fijo de 192–216 px | Reducido a un riel de 56 px. |
| Errores mostrados al abrir | La validación ahora es diferida. |
| Tarjetas, sombras y bordes redondeados alrededor de cada sección | La hoja es una sola pieza. |

## A.2 Cómo funciona el menú

Tres estados, ninguno de los cuales roba ancho a la hoja:

1. **Riel de 56 px**, siempre visible, con cuatro iconos: inicio, proformas, órdenes de servicio y el
   avatar del usuario. Cada icono tiene `title` y `aria-label`.
2. **Panel desplegable de 224 px** que se abre con el botón de menú del riel. Es
   `position: fixed` y **se superpone** al contenido con un velo semitransparente: la hoja no se
   reencuadra ni cambia de ancho al abrirlo o cerrarlo.
3. Se cierra al pulsar el velo, al elegir un destino o con la tecla `Esc`.

El riel se mantiene en todas las pantallas. En las secundarias (proformas, órdenes, inicio) no estorba
porque esas pantallas no necesitan el ancho completo.

## A.3 Cómo se conserva el formato de hoja

Una única hoja blanca sobre un escritorio gris azulado (`#D9E0E7`), con la trama del formulario impreso:
recuadros de 1 px en `#2A3644`, celdas de etiqueta en `#F1F4F7` y cabeceras de tabla en azul claro
(`#CFE0F0` y `#E2ECF6`), tipografía Arial dentro de la hoja y Segoe UI solo en el cromo de la aplicación.

Orden vertical, sin cortes ni tarjetas:

encabezado con número, fecha y OS → datos del cliente → datos del camión y del implemento →
trabajos aprobados anteriormente → mano de obra → servicios externos → insumos y lavado →
lubricantes → repuestos → condiciones y total → firmas.

Los campos editables no llevan caja propia: la trama del formulario ya los delimita. Se reconocen al
pasar el puntero (fondo azul muy claro) y al enfocarlos (recuadro azul de 2 px). Es el mismo gesto que
en una planilla.

**Vista previa** aplica la clase `previa` al `<body>` sobre **el mismo HTML**: los campos dejan de
responder y pierden el fondo, desaparecen los controles de decisión, el botón de borrar fila, el de
añadir fila y la barra inferior, y se ocultan todos los datos internos. No hay una segunda plantilla.
`@media print` hace lo mismo y además retira el riel y la barra superior.

## A.4 Qué se muestra en 1366 × 768

- Riel de 56 px + barra superior de 42 px. La hoja ocupa el resto: unos **1 278 px de ancho**, con un
  máximo de 1 240 px, así que prácticamente toda la pantalla es documento.
- **Sin desplazamiento horizontal de la página.** Cada tabla vive dentro de un contenedor
  `overflow-x: auto`; si alguna se pasara de ancho, el desplazamiento ocurre dentro de esa tabla y no
  arrastra la interfaz.
- Con los datos internos ocultos —el estado por defecto— ninguna tabla llega a necesitarlo: la de
  repuestos usa 7 columnas y sobra espacio, que absorbe la columna de descripción.
- La barra inferior mide 46 px y la pantalla reserva 62 px de relleno, así que **nunca tapa una fila**.
  Las filas llevan además `scroll-margin-bottom`, de modo que al saltar a un pendiente o a un error la
  fila queda por encima de la barra.
- Verticalmente son visibles de una vez el encabezado del documento, los datos del cliente y el
  arranque del bloque del camión; el resto está a un desplazamiento natural o a un salto con
  «Ir a sección…».
- 1440 × 900 y 1920 × 1080 se comportan igual: la hoja se centra a 1 240 px y crece el margen del
  escritorio a los lados, que es lo que hace que se lea como papel.

## A.5 Reglas de la demostración

**Validación diferida.** Nada aparece marcado al abrir. Un campo se marca en rojo únicamente cuando:

- el usuario lo abandona (`focusout`) y está incompleto, o
- se pulsa «Guardar borrador» o «Revisar con cliente», que validan la hoja entera, marcan todos los
  campos incompletos, muestran un aviso con el primero y llevan el foco hasta él.

Reglas usadas: si una fila tiene cantidad o precio pero no descripción, falta la descripción; si tiene
descripción, la cantidad y el precio deben ser mayores que cero. En el prototipo hay una fila de
servicios externos sin precio para poder probar el recorrido.

**Decisiones.** Cada trabajo nuevo tiene «Sí / No» con `aria-pressed` y etiqueta de texto encima
(`Aceptado`, `Rechazado`, `Sin decisión`), de modo que no dependen del color. Pulsar de nuevo el mismo
botón deshace la decisión. Lo rechazado sigue visible y tachado, pero no entra en el total. «Revisar con
cliente» permanece deshabilitado mientras quede alguna decisión pendiente; la barra inferior indica
cuántas y su `title` enumera sección y trabajo exactos, y el enlace «ver» salta al primero.

**Filas.** `Enter` en la última fila de una sección crea otra, vacía y enfocada; el aspa la elimina. La
fila nueva no hereda valores, decisiones ni identificadores.

**Datos internos.** Proveedor, costo, margen y ratio están **ocultos por defecto**. El botón «Datos
internos» de la barra superior los muestra; al ocultarlos las columnas se retiran del `<table>` con
`display:none`, sin dejar huecos, y la tabla recupera el ancho. En vista previa y al imprimir nunca
aparecen, esté como esté el botón: la regla es
`body.previa .int, @media print .int { display:none !important }`.

## A.6 Qué falta para llevarlo a Laravel

| Tema | Qué hay que resolver |
|---|---|
| Cálculo | En el prototipo lo hace JavaScript sobre el DOM. En producción el servidor sigue siendo la fuente de verdad: el JS solo adelanta el resultado y el total definitivo se recalcula y valida en el backend. |
| Filas nuevas | Cada fila creada en el navegador necesita `name` con índice único (`items[3][descripcion]`) y, si corresponde a un registro existente, su `id` oculto. El prototipo ya elimina los `id` al clonar y no copia valores ni decisiones, pero la numeración de `name` es trabajo de la plantilla Blade. |
| Validación | Los mensajes del prototipo están escritos a mano. En producción vienen del `FormRequest`; hay que mapear cada error a su campo y conservar el salto al primero. |
| Vista previa e impresión | Una sola plantilla Blade con una clase en `<body>`. En modo edición renderiza `<input>`; en vista previa e impresión, los mismos valores como texto. Nunca dos plantillas. |
| Portada «Mi trabajo de hoy» | Las listas de documentos detenidos y de camiones en taller necesitan consultas que hoy no existen. En el prototipo están escritas a mano y **no se tocó ningún controlador ni consulta**. Es una tarea funcional posterior. |
| Ratio de beneficio | Sigue como «por definir». El bloque interno calcula costo y margen bruto sobre lo aceptado, pero la fórmula la debe fijar LKW. |
| Firma | La hoja reserva el espacio. Mientras no se defina el método, el registro sigue siendo manual. |
| Logotipo | Ver sección C. |

---

# B · Variante anterior (`prototipo-ui.html`)

Se conserva únicamente para comparar. Su problema es el que motivó esta segunda dirección: menú fijo,
barra superior, conmutador de modo, índice lateral, chips, cajas de notas, subtotales repetidos,
validaciones visibles al abrir y una barra inferior de cuatro bloques, todo a la vez. La proforma
quedaba reducida a una franja central y parecía un panel de control.

Lo único que merece rescatarse de esa versión es la escala de color, que la variante nueva reutiliza en
el cromo de la aplicación:

| Uso | Valor |
|---|---|
| Menú y riel | `#0C2B4E` |
| Acción principal | `#1D5A99` |
| Azul de selección y foco suave | `#EAF2FB` |
| Aceptado | `#1B7048` sobre `#E4F0E9` |
| Interno o requiere atención | `#8A5A05` sobre `#FBF1DF` |
| Rechazado | `#A8291F` sobre `#FBEEEC` |
| Neutro o borrador | `#5A6672` sobre `#E7ECF1` |
| Bloqueado | `#EFF2F5` |

El ámbar sigue reservado a dos cosas y nada más: datos internos y elementos sin decisión.

---

# C · Pendiente de LKW: recursos gráficos

En el repositorio no existe ningún archivo de imagen. `public/` contiene solo `css/` e `index.php`, y no
hay ningún `.png`, `.jpg` ni `.svg` en todo el proyecto: el logotipo actual del sistema es texto con CSS.
Por eso la hoja muestra un recuadro punteado con la leyenda «Logotipo LKW · espacio reservado».

Para cerrarlo hacen falta:

1. Logotipo oficial de LKW Bolivia en vectorial (SVG o EPS) o PNG de alta resolución con fondo transparente.
2. Logotipos de las marcas representadas, con autorización de uso, si deben ir en el encabezado.
3. Un ejemplar impreso o escaneado del formulario actual, para verificar medidas, orden de los recuadros
   y textos legales al pie.

Mientras no estén, el encabezado de la hoja es **aproximado** y así queda indicado en pantalla.
