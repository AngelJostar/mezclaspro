# Revisión del último respaldo de SAS y Administración de Plazas

## Resultado de la conciliación

Se compararon `brexiaco_ordenes_compra (2).sql` y `farmasoma_laravel (2).sql` con sus respaldos anteriores. Los datos operativos del SAS más reciente coinciden con el lote original que ya se importó. El respaldo de Farmasoma conserva **11,716 registros operativos reconciliados**, con **0 faltantes, 0 diferencias operativas y 10,138 relaciones verificadas**. Las diferencias de fechas técnicas de importación se contabilizaron por separado. El archivo original completo conserva **11,830 filas** idénticas.

| Datos | SAS reciente | Farmasoma reciente | Resultado |
| --- | ---: | ---: | --- |
| Órdenes de compra | 426 | 427 | Las 426 originales están presentes. Farmasoma tiene una adicional. |
| Partidas de órdenes | 972 | 974 | Las 972 originales están presentes. Farmasoma tiene dos adicionales. |
| Proveedores | 90 | 90 | Los 90 registros están presentes. |
| Pagos de órdenes | 384 | 384 | Los 384 registros están presentes. |
| Recepciones de órdenes | 127 | 127 | Los 127 registros están presentes. |

El SQL de SAS contiene 60 tablas y carece de un catálogo de Administración de Plazas. El esquema de SAS coincide con el de su respaldo anterior. En las tablas operativas compartidas, el esquema reciente de Farmasoma añade `purchase_orders.mezclas_purchase_order`. En SAS, `public/modules/rentas360-plazas/app.js` carga el catálogo desde `localStorage` y aplica reglas de demostración. Farmasoma lee `plaza_catalogs` en MySQL a través de `catalogo-compartido`.

## Administración de Plazas

`plaza_catalogs` tiene **revisión 1** y el mismo contenido en los dos respaldos de Farmasoma. Las diez colecciones también coinciden con `farmasoma-plazas-respaldo.json` al normalizar el orden de las claves y considerar las colecciones vacías.

Las cinco páginas de Plazas y la página de Reportes de Recursos Humanos abrieron en Farmasoma local en el puerto 8080. Marketing local mostró 9 pantallas registradas. También se ejecutaron ambas versiones de JavaScript en un entorno aislado con el mismo respaldo y el alcance **Todas las plazas**. Las filas siguientes describen el catálogo del respaldo y el comportamiento reproducido.

| Ruta dentro de Administración de Plazas | Resultado |
| --- | --- |
| **Administración** | Las dos versiones muestran las **3 plazas**. El catálogo contiene **7 unidades**. SAS construye 15 meses de una cartera de demostración por unidad. El respaldo recuperado conserva estados por concepto, con **0 unidades con historial mensual guardado** y **0 con capturas de pago**. Farmasoma genera como máximo el mes actual cuando corresponde al periodo de la unidad. |
| **Contratos** | Las dos versiones muestran **7 unidades** con datos y fechas de contrato. El catálogo conserva nombres o referencias de machotes y contratos, con **0 adjuntos identificados**. La carga de machotes de ambas versiones guarda el nombre, el tipo y la fecha del archivo sin guardar el PDF. |
| **Catálogo de arrendatarios** | Farmasoma muestra los **6 perfiles guardados**. Con el mismo conjunto de datos, SAS llega a **18** al aplicar perfiles de demostración de Plaza Argentina y generar perfiles a partir de sus cuentas precargadas. Esos 12 perfiles adicionales provienen del código y de la normalización, por lo que su presencia en pantalla no permite verificar arrendatarios reales faltantes. |
| **Marketplace** | Las dos versiones muestran **7 unidades** de inventario. En el JSON guardado hay **1 disponible** y **0 de 3 plazas con Marketplace habilitado**. Las reglas de demostración de SAS cambian asignaciones de unidades, lo que afecta la disponibilidad mostrada. |
| **Marketing local** | El catálogo conserva **9 pantallas**, **0 listas de reproducción** y **0 tickets de mantenimiento**. Ambos JavaScript generaron la pantalla de inventario con el respaldo. Si se capturaron listas o tickets en SAS, hay que contrastarlos con el almacenamiento del navegador de origen. |

Los documentos, pagos, cambios de arrendatario, listas y tickets que nunca salieron del navegador de SAS requieren una copia del almacenamiento de ese navegador o sus archivos originales. `storage.zip` carece de rutas identificables de Plazas, Rentas360, arrendatarios, Marketplace o Marketing local. El respaldo de Plazas disponible conserva el mismo contenido que ya está en Farmasoma.

## Comparación con el navegador de producción

Se inspeccionó `localStorage` de `https://sasordenesdecompra.com` en el perfil de Chrome con acceso a **Administración y Cobranza**. El filtro de Rentas360 mostró dos claves, `rentas360-plazas-superadmin-session-v1` y `rentas360-plazas-superadmin-selected-property-v1`. La búsqueda exacta de `rentas360-plazas-superadmin-state-v1` devolvió **cero entradas**, con el módulo abierto. Esa es la clave donde el código de SAS guarda los cambios al catálogo, incluidas las capturas de pago, las listas y los tickets. Cuando falta, SAS carga su catálogo inicial y aplica las reglas de demostración descritas arriba.

Se consultó por separado el catálogo de MySQL mediante `GET /superadmin/administracion-plazas/catalogo-compartido` en Farmasoma local. Sigue en **revisión 1** y sus ocho colecciones de catálogo coinciden con la copia local al comparar su JSON normalizado. Los dos campos adicionales del servidor, `users` y `deletedPropertyIds`, están vacíos. La copia actual coincide byte por byte con la anterior y con el catálogo preparado durante la recuperación. Las ocho colecciones coinciden además con los datos iniciales del código de SAS después de retirar las referencias a sus cuentas locales. La copia anterior corresponde a esos datos iniciales.

| Datos revisados | Farmasoma en MySQL | Comparación con el Chrome revisado |
| --- | --- | --- |
| Pagos, historial mensual y validaciones de anticipos | 0 unidades con capturas, historial guardado o validaciones | El navegador carece del estado operativo de SAS. |
| Listas de reproducción y tickets de mantenimiento | 0 listas y 0 tickets | El navegador carece del estado operativo de SAS. |
| Plazas, unidades, arrendatarios y pantallas | 3 plazas, 7 unidades, 6 perfiles y 9 pantallas | Coinciden con el catálogo inicial del código. No se pudieron verificar cambios capturados en SAS. |
| Contratos | 7 unidades con referencias y 0 adjuntos identificados | Las referencias coinciden con el catálogo inicial. No verifican que existan archivos PDF. |

Este resultado corresponde al origen y al perfil revisados. Si se guardaron registros en otro equipo, perfil de navegador u origen, hace falta una copia de ese almacenamiento para compararlos. La ausencia de la clave en el perfil revisado no establece si alguna vez existieron capturas.

## Reportes de Recursos Humanos

`/recursos-humanos/reportes` pertenece a un módulo separado. Su estado `staff` coincide en los dos respaldos de Farmasoma y contiene **25 fichas de empleados, 20 contratos, 3 periodos de nómina y 25 recibos**. La serie `payrollHistory` está ausente. Farmasoma usa esa serie para la gráfica mensual. La versión SAS dibuja una serie fija de ejemplo, por eso se ve diferente.

Las acciones de exportación de ambas versiones generan archivos de texto de ejemplo, aunque los botones estén rotulados Excel, PDF y CSV. La exportación real es una funcionalidad pendiente del módulo de Reportes.

## Alcance de la comprobación

La conciliación fila por fila de las órdenes de compra se hizo sobre los respaldos. Para Plazas se verificaron el navegador de producción, el catálogo de MySQL de Farmasoma local y el catálogo inicial del código de SAS. La revisión fue de solo lectura.
