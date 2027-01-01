# Diseño de Checador remoto

Referencia visual: [Verificación presencial](app/Views/operador/VW_verificacionLocal.php), con estilos en [verificacion-presencial.css](public/css/verificacion-presencial.css) y los colores de [checador-ui.css](public/css/checador-ui.css).

## Tipografía

- **En las fichas de identidad para operadores, el encabezado de sección debe ser visible en escritorio y móvil, y distinguirse del nombre de la persona.** Use un encabezado semántico más pequeño, con peso `600` y `--ui-muted`. Muestre el nombre en un renglón separado, más grande y con `--ui-ink`: con peso `300` cuando se presenta en gran tamaño, como en la verificación presencial de escritorio, y con peso `700` en tamaños compactos.
  Razón: el encabezado identifica la sección; el nombre debe poder reconocerse de un vistazo.
  <!-- 2026-12-04: "It looks pretty much the same as the name of the worker, we need to difference them" -->

## Espaciado y composición

- **En las listas breves de preparación que se distribuyen en una o más filas, cada viñeta debe quedar junto a su propia instrucción.** Para viñetas nativas, use `list-style-position: inside`; separe los elementos con `gap` y permita el salto de fila. No use espacios en el HTML para ajustar la separación.
  Razón: la viñeta no debe parecer pegada al final de la instrucción anterior, incluso cuando la lista cambia de fila.
  <!-- 2026-12-04: "there should be a space between each Dot and instruction" -->

- **En las pantallas de captura para operadores, la cámara y la indicación en curso tienen prioridad sobre la ficha y la guía.** En escritorio, dé más espacio a la cámara y mantenga la ficha de identidad a su lado. En móvil, conserve el nombre, la miniatura y el estado de la foto junto a la cámara. Mantenga visibles los preparativos esenciales y deje el procedimiento completo en un desplegable.
  Razón: el operador puede seguir la indicación de captura sin perder de vista a quién está atendiendo ni tener que recorrer la guía completa.
  <!-- 2026-12-04: "i like the design we use here on verificacion local"; "the camera-first layout sould also become a rule" -->
