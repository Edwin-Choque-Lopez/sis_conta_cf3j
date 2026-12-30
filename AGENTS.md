# AGENTS.md — Sistema Contable "Campo Ferial 3 de Julio"

Guía para agentes de IA (y personas) que trabajen en este repositorio. Léela completa antes de hacer cambios.

## Qué es este proyecto

Sistema contable web para la empresa **Campo Ferial 3 de Julio** (Oruro, Bolivia). Es un proyecto de grado.
El esquema de base de datos aprobado (`../BdD.md`) se traslada al código módulo por módulo.

### Estado de los módulos

| Módulo | Estado | Ruta Ziggy | Controlador | Permisos (`RolesPermisosSeeder`) |
|---|---|---|---|---|
| Inicio de sesión | Listo | `login`, `logout` | `Auth\LoginController` | — (limitador `login`: 5 intentos/min por correo e IP y 20 por IP; accesos en `logs/seguridad-*.log`) |
| Inicio (dashboard) | En construcción (solo la tabla de comprobantes sin escaneado) | `dashboard` | `DashboardController` | — (la tabla, con `comprobantes_escaneados.subir`) |
| Plan de cuentas | Listo | `plan_cuentas.*` | `CuentaController` | `plan_cuentas.ver/crear/editar/desactivar/eliminar/exportar` |
| Entidades | Listo (con ficha `entidades.show`) | `entidades.*` | `EntidadController` | `entidades.ver/crear/editar/desactivar` |
| Personal (tabla `personal`) | Listo (con ficha `personal.show`) | `personal.*` | `PersonalController` | `personal.ver/crear/editar/desactivar` |
| Usuarios | Listo (con ficha `usuarios.show`) | `usuarios.*` | `UsuarioController` | `usuarios.ver/crear/editar/desactivar/asignar_roles/restablecer_password` |
| Roles | Listo | `roles.*` | `RolController` | Ninguno: solo el SUPER ADMINISTRADOR (middleware `role:`) |
| Comprobantes | Listo | `comprobantes.*` | `ComprobanteController` | `comprobantes.ver/crear/copiar/editar/anular/imprimir` |
| Comprobantes escaneados (tabla `comprobantes_escaneados`, 1:1) | Listo | `comprobantes.escaneado.ver/subir/reemplazar` | `EscaneadoController` | `comprobantes_escaneados.ver/ver_historial/subir/reemplazar` |
| Documentos de identidad de entidades (tabla `documentos_identidad_entidad`, 1:N) | Listo (en `entidades/Show`) | `entidades.documentos.subir/ver/descargar/reemplazar` | `DocumentoIdentidadController` | `documentos_identidad.ver/subir/reemplazar/descargar` |
| Documentos generales (tabla `documentos_generales`: contratos, órdenes de servicio y solicitudes) | Listo | `documentos_generales.*` | `DocumentoGeneralController` | `documentos_generales.ver/subir/editar/eliminar/descargar` |
| Gestiones (tabla `gestiones`: cierre y reapertura del año contable) | Listo | `gestiones.index/cerrar/reabrir` | `GestionController` | `gestiones.ver/cerrar/reabrir` |
| Cotizaciones (tabla `cotizaciones`: dólar y UFV de cada día) | Listo | `cotizaciones.index/store/update/obtener` | `CotizacionController` | `cotizaciones.ver/crear/editar` |
| Partidas por cobrar (tablas `partidas_por_cobrar` y `cobros_partida`: deudas y los comprobantes que las cobran) | Listo | `partidas.*`, `partidas.pendientes`, `partidas.enlazar`, `partidas.cobros.*` | `PartidaController`, `CobroPartidaController` | `partidas.ver/crear/editar/eliminar/cobrar` |
| Estado de Cuenta (tabla `cuentas_estado_cuenta`: las cuentas elegidas) | Listo | `reportes.estado_cuenta`, `.cuentas` y `.exportar` | `ReporteController` | `reportes.estado_cuenta/estado_cuenta_cuentas` (y `reportes.exportar`) |
| Reportes: Libro Diario, Libro Mayor, Balance de Sumas y Saldos, Balance General, Estado de Resultados, Evolución del Patrimonio, Flujo de Efectivo y Archivo para el SIAT (sin tabla propia) | Listos | `reportes.libro_diario`, `reportes.libro_mayor`, `reportes.sumas_y_saldos`, `reportes.balance_general`, `reportes.estado_resultados`, `reportes.evolucion_patrimonio`, `reportes.flujo_efectivo`, `reportes.archivo_siat` y su `.exportar` | `ReporteController` | `reportes.libro_diario/libro_mayor/balance_comprobacion/balance_general/estado_resultados/evolucion_patrimonio/flujo_efectivo/archivo_siat/exportar` |
| Seguimiento (tablas `seguimiento_registros` y `seguimiento_detalles`: quién cambió los comprobantes y las gestiones) | Listo | `seguimiento.index/show/exportar` | `SeguimientoController` | `seguimiento.ver/exportar` (al sembrar, solo el SUPER ADMINISTRADOR) |
| Demás reportes | Pendientes | — | — | El menú los muestra solo cuando exista su ruta. **No habrá módulos de activos fijos ni de depreciación** (decisión del usuario, 30/12/2026) |

Comandos propios (`routes/console.php`): `gestiones:cerrar-vencidas` (cierre automático), `personas:repetidas` (lista los CI que
están a la vez en Personal y en Entidades; solo consulta) y `comprobantes:desordenados` (fechas que no siguen el orden del número; solo consulta).

### Documentación fuera del repositorio (carpeta padre `../`)

| Archivo | Contenido |
|---|---|
| `../BdD.md` | Esquema de base de datos aprobado (fuente de verdad del dominio) |
| `../DiccionarioDeDatos.md` | Restricciones de cada tabla, diferencias con el esquema y observaciones pendientes |
| `../ModeloBD.dbml` | Modelo actual de la base de datos para dbdiagram.io; se actualiza junto con el diccionario |
| `../CF3J/Manual de Usuario.odt` | Manual para el usuario final (contador, auxiliar, administrador), con capturas |
| `../CF3J/Manual Tecnico.odt` | Manual de mantenimiento para desarrolladores (arquitectura, flujo, dónde corregir errores) |
| `../CF3J/Informe de Auditoria.odt`, `Informe de Auditoria 2.odt`, `Informe de Auditoria 3.odt` e `Informe de Auditoria 4.odt` | Hallazgos, evidencia, correcciones y decisiones de cada auditoría (la 3, del 21/12/2026: seguridad y base de datos; la 4, del 29/12/2026: rendimiento, seguridad y limpieza) |
| `../CF3J/fuentes/` | Scripts que generan los manuales y los informes: `generar_manuales.sh` (todo), `generar_auditoria_3.sh` y `generar_auditoria_4.sh` (solo ese informe), `tomar_capturas.sh` (SQLite aparte) y `LEEME.md` |
| `../Comprovante.md` | Diseño del PDF del comprobante que pidió la empresa |
| `../HerramientasExportacion.md` | Herramientas para exportar a CSV, Excel y PDF |
| `../Aspectos.md` | Requisitos que escribe el usuario (a la fecha, vacío en disco) |
| `../CierreAutomaticoGestion.md` | Cómo funciona el cierre automático de la gestión (al iniciar sesión o con cron) y cómo cambiar de opción |
| `../GUIA_INSTALACION.md` | Guía histórica de la configuración inicial: **desactualizada** (habla de `users`, otros roles y `admin@campoferial.test`) |

Si un cambio altera lo que ve el usuario (pantallas, botones, reglas) o la arquitectura, avisa al usuario de que los
manuales `.odt` y el diccionario de datos deben actualizarse, o actualízalos si lo pide.

### Reglas del Plan de Cuentas
- Hasta **6 niveles**; cada cuenta de nivel N cuelga de una de nivel N-1. Las de **nivel 1 son fijas**
  (no se crean, editan, desactivan ni eliminan): ACTIVO, PASIVO, PATRIMONIO, INGRESOS, EGRESOS.
- Al **renombrar** una cuenta con movimientos, el servidor pide confirmar (ver «Avisos que se confirman»).
- **Nivel 6 en bloques** (para los reportes de 5 niveles): el nivel 6 **no alarga el código**. Las cuentas de nivel 5 y 6
  tienen 10 dígitos. Las de nivel 5 sin subcuentas usan 001 a 099 (`Cuenta::MAX_CORRELATIVO_HOJA`). Solo los **padres de
  bloque** 100, 200 … 900 (`esPadreDeBloque()`, `TAMANO_BLOQUE`) reciben subcuentas, que van de padre + 1 a padre + 99: el
  padre 4010102100 tiene 4010102101, 4010102102… El código de la hija es el de la cuenta de nivel 4 + su correlativo
  (`prefijoHijas()`, `codigoHijo()`). `correlativosPermitidos()` y `errorCorrelativo()` validan el correlativo.
  `puedeTenerHijas()` rechaza otros niveles 5, y el índice envía `puede_tener_hijas` por cuenta. `create`/`edit` envían
  `prefijo`, `permitidos` y `reglaCorrelativo` a `CampoCodigoCuenta`. La sugerencia del nivel 5 es el primero libre de
  001 a 099.
- Los **padres de bloque nunca aceptan movimientos**, tengan subcuentas o no (`puedeAceptarMovimientos()`), y no se sugieren: al llenarse 001 a 099,
  `siguienteCodigoHijo()` devuelve `null`, el formulario se abre sin sugerencia y la centena se crea solo si el usuario la escribe (`errorSinSugerencia()`).
- **Flujo de efectivo** (`flujo_efectivo`, `Cuenta::FLUJOS_EFECTIVO`: `EFECTIVO`, `OPERACION`, `INVERSION`, `FINANCIACION`): solo en activo, pasivo y
  patrimonio (`llevaFlujo()`), nula en el nivel 1. Una cuenta nueva hereda la de su padre (en el nivel 2 hay que elegirla) y solo se edita en las cuentas
  de movimiento. Los valores iniciales están en el CSV; depreciación, amortización y previsiones van en operación.
- El código lo genera el sistema: código del padre + el correlativo libre más bajo (`Cuenta::DIGITOS_POR_NIVEL`:
  1, +2, +2, +2, +3 y 3 en el nivel 6), así que reutiliza los códigos de cuentas eliminadas y los huecos del plan inicial; una
  cuenta desactivada conserva el suyo. Ese código es una **sugerencia**: el usuario puede cambiar el correlativo (dígitos
  exactos del nivel, distinto de cero) al crear y, si la cuenta no tiene subcuentas ni movimientos
  (`Cuenta::puedeCambiarCodigo()`), al editar. `Concerns\ValidaCorrelativo` y `Cuenta::errorCodigoOcupado()` rechazan un
  código en uso o de una cuenta desactivada; en Vue, `CampoCodigoCuenta` avisa al escribir. Nivel y padre no se editan.
  `store` (y `update` si cambia el código) bloquea al padre con `lockForUpdate()` y vuelve a revisar el código; `store` revisa además
  que el padre siga activo y sin movimientos.
- Solo las hojas aceptan movimiento (`acepta_movimiento` lo mantiene el controlador).
- Se elimina solo sin subcuentas ni movimientos (comprobantes); si no, se desactiva (siempre en cascada). Para activar, el
  padre debe estar activo; al activar una cuenta con subcuentas, la confirmación pregunta si se activa sola
  (`subcuentas=0`: las subcuentas siguen desactivadas) o con toda su rama (por defecto). `create` no abre el formulario si
  no quedan correlativos libres. En `cuentas/Create.vue`, si el usuario no cambió el correlativo sugerido se envía vacío
  y el servidor elige el libre dentro del bloqueo.
- El índice filtra por estado en Vue (Activas por defecto / Inactivas con sus padres activos como contexto / Todas).
  `plan_cuentas.show` (`cuentas/Show`, permiso `plan_cuentas.ver`) muestra cualquier cuenta en solo lectura con
  `CuentaForm` en modo `soloLectura` y sus subcuentas directas.
- El nombre se guarda en mayúsculas, sin espacios sobrantes y no se repite entre cuentas hermanas. Máximo 100 caracteres
  (`StoreCuentaRequest::MAX_NOMBRE`) con `NOMBRE_GENERAL`; la descripción, máximo 250 (`MAX_DESCRIPCION`) con
  `NormalizaTextos::TEXTO_DESCRIPTIVO` (letras, números, espacios y `. , ; : - ( ) " ' / & % ¡ ! °`; **sin** `¿ ?`, la lista para
  los mensajes está en `SIGNOS_DESCRIPTIVOS`). `CuentaForm` filtra en vivo.
- Se exporta en CSV (`;` + BOM UTF-8), Excel y PDF con `App\Exports\PlanCuentasExportador` (permiso
  `plan_cuentas.exportar`) y `?alcance=activas|inactivas|todas` (`ALCANCES`; sin él, todas). Las desactivadas salen
  con sus cuentas padre activas en cursiva para ver la jerarquía. En Vue, `BotonExportar` con la prop `alcances`
  abre una ventana de dos pasos (qué exportar y formato). Columnas, en orden: Cuenta, Nombre de la cuenta, Nivel, Mayor (código
  del padre) y Tipo (`COLUMNAS`). En PDF y Excel cada nivel tiene un estilo (`ESTILOS_NIVEL`): 1 negro, negrilla y subrayado; 2 negro
  y negrilla; 3 azul y negrilla; 4 azul; 5 negro normal; 6 gris oscuro. El PDF y la impresión del Excel salen en carta horizontal. Los datos de la empresa de los reportes están en `config/empresa.php`.
  Los textos se exportan como texto (en CSV, con `'` delante de `= + - @`) para que Excel no los ejecute como fórmula.
- Los datos iniciales salen de `database/seeders/data/plan_cuentas_2026.csv` (`PlanCuentasSeeder`, 459 cuentas). El seeder
  carga el plan **una sola vez**: si ya hay cuentas no hace nada (no pisa códigos ni nombres editados).
- `Cuenta::tieneMovimientos()` consulta `detalle_comprobantes` (vigentes o anulados): una cuenta usada no se elimina, no
  cambia de código ni recibe subcuentas.

### Reglas de comprobantes
- `comprobantes` (cabecera) y `detalle_comprobantes` (líneas, relación muchos a muchos con `plan_cuentas`). Tipos en
  `Comprobante::TIPOS`: `INGRESO`, `EGRESO`, `TRASPASO`. **Solo se registra en bolivianos** (`Comprobante::MONEDA`); `USD` queda en `MONEDAS`
  únicamente para mostrar un comprobante antiguo, que se puede anular pero no editar.
- **Tipo de cambio** (`tipo_cambio`): el formulario lo llena con el dólar de la fecha (ver «Reglas de cotizaciones») y el usuario puede
  cambiarlo o dejarlo vacío. Queda fijo en el comprobante y sale impreso (T.C.), así que está en
  `datosImpresos()`.
- **Clase de asiento** (`clase_asiento`, `Comprobante::CLASES_ASIENTO`: `NORMAL` por defecto, `APERTURA`, `AJUSTE`, `CIERRE`): es del
  asiento, no de la cuenta, y se puede corregir al editar. No sale impresa. Los reportes de saldos y resultados deberán excluir `CIERRE`.
- **Dinero sin float:** `debe`/`haber` son `decimal(15,2)` con cast `decimal:2` (texto). Toda suma o comparación usa
  centavos enteros: `App\Support\Montos` en PHP (`aCentavos`, `desdeCentavos`, `mostrar`, `literal`) y
  `resources/js/utils/montos.js` en Vue (BigInt). Se muestran con **coma de miles y punto decimal** (`1,500.00`); al escribir, solo el punto es decimal y la coma se descarta (`filtrarMonto`).
- Número: correlativo **por tipo y mes** de la gestión (cada mes empieza en 1; columna `mes` = mes de `fecha`). Se muestra
  como **Nro. Doc.** `[código del tipo]-[mes de 2 dígitos][correlativo de 4 dígitos]` (`Comprobante::CODIGOS_TIPO`: 1 ingreso,
  2 egreso, 3 traspaso; el ingreso 1 de julio es `1-070001`) con `numeroFormateado()` / `formatearNumero()`; el índice
  también lo busca así (`leerNumero()`, acepta `1-0715`). El **mes no se toca** (sale de la fecha); el **correlativo sí**:
  el usuario puede escribirlo (1 a `MAX_CORRELATIVO` = 9999) al registrar y corregirlo al editar. Vacío, `store` asigna el
  siguiente al más alto del mes dentro de la transacción (con `retry`); escrito, `StoreComprobanteRequest` rechaza uno usado
  por otro **vigente** (`Comprobante::numeroOcupado()`, `ERROR_NUMERO_OCUPADO`; el de un **anulado sí se repite**, solo si se escribe) y si choca al guardar a la vez se avisa
  en lugar de cambiarlo. Índice único `comprobantes_numero_mensual_unique` (`tipo_comprobante`, `gestion`, `mes`,
  `numero_vigente`: columna calculada, igual al correlativo si está vigente y nula si está anulado). En Vue, la franja del tipo muestra `[tipo]-[mes]` fijo y el campo del correlativo con el siguiente
  como sugerencia (`siguientesCorrelativos` por tipo y `"AAAA-MM"`, `periodoDeFecha`; `formatearNumero` en `tiposComprobante.js`). Un anulado conserva su número, así que puede haber varios anulados y un solo vigente con el mismo.
- **Orden cronológico:** en el mismo tipo, gestión y mes, un número mayor nunca lleva una fecha anterior a la de un número menor (la misma fecha
  sí). Cuentan solo los vigentes. `Comprobante::errorOrden()` rechaza con error en `fecha`; lo usan `StoreComprobanteRequest::validarOrden()` y
  otra vez `store`/`update` dentro del bloqueo. Al editar se revisa solo si cambia la fecha o el número (`cambiaOrden()`). Para registrar después
  fechas pasadas, el contador deja números libres (el día 2 registra 3, 4 y 5; el día 3, el 1 y el 2 con fecha 1). Vue muestra el límite en la
  ayuda de la fecha (`ultimasFechas` en Create, `limitesOrden` en Edit). `php artisan comprobantes:desordenados` lista los antiguos que no cumplen.
- Fecha: de la gestión en curso, desde el 1 de enero hasta **hoy + 2 días** (`Comprobante::DIAS_MARGEN`, `fechaMinima()` /
  `fechaMaxima()`, sin pasar al año siguiente), para registrar comprobantes de meses anteriores. Mientras la **gestión
  anterior esté abierta**, también se registran comprobantes de **su diciembre** (asientos de cierre): `fechaMinima()` pasa
  al 1 de diciembre del año anterior (`registraEnGestionAnterior()`, prop `gestionAnteriorAbierta`). Editar y anular se permite en las **gestiones visibles y abiertas** (`esModificable()`, ver «Reglas de
  gestiones»), pero al editar la fecha no sale del mes del comprobante
  (`UpdateComprobanteRequest::rangoFechaEdicion()`), porque el mes forma parte del número. La zona horaria
  (`APP_TIMEZONE`, por defecto `America/La_Paz`) define qué es "hoy".
- **Copiar** (`ComprobanteController::copiar()`, ruta GET `comprobantes.copiar`, permisos `comprobantes.copiar`, `ver` y `crear`): abre `comprobantes/Create`
  con la prop `copia` y **no guarda nada** hasta que el usuario guarda (`store` no cambia). Copia el tipo, el destinatario, la glosa, el tipo de documento y
  las líneas con sus montos; van nuevos la fecha (hoy), el correlativo y el T.C., y quedan vacíos el número de documento y, si está desactivado, el
  destinatario. La clase `APERTURA` o `CIERRE` pasa a `NORMAL`. Vale para vigentes y anulados de las gestiones visibles, también cerradas. `copia.avisos`
  nombra lo que ya no está disponible. Botones en la ficha y en el índice.
- Al registrar, **primero se elige el tipo** (`SelectorTipo`: tres tarjetas; el formulario no aparece hasta elegirlo). El
  formulario muestra el tipo en una franja de color (`components/comprobantes/tiposComprobante.js`) y permite «Cambiar
  tipo» (con confirmación) hasta guardar.
- **Documento de respaldo** opcional, igual en los tres tipos: `tipo_documento` (`Comprobante::TIPOS_DOCUMENTO`: `CHEQUE`
  por defecto, `RECIBO`, `BANCO`; lista fija, sin tabla) y `numero_documento` (`varchar(50)`). La etiqueta sale del tipo
  (`Comprobante::etiquetaDocumento()` y su copia en `tiposComprobante.js`: «N° de cheque/recibo/banco»); sin número, el tipo
  se guarda nulo y con número es obligatorio. Cheque: solo dígitos, de 1 a 8 (`NUMERO_CHEQUE`, `MAX_CHEQUE`); recibo y banco:
  letras, números y guiones, de 1 a 15 en mayúsculas (`NUMERO_DOCUMENTO`, `MAX_DOCUMENTO`). El PDF usa
  la misma etiqueta. Un **cheque** que ya está en otro **egreso vigente** de las gestiones visibles pide confirmar
  (`Comprobante::avisoChequeRepetido()`, `00123` y `123` son el mismo); no se rechaza porque no se guarda el banco.
- El destinatario (sección «Razón social» del formulario) es **una entidad o una persona del personal activa**
  (`entidad_id` o `personal_id`, nunca ambos; en pantalla se dice «Personal»). Solo el formulario muestra su C.I. o NIT
  (`documentoEntidad()` en `tiposComprobante.js`); la ficha, el índice y el PDF, solo el nombre. Al editar no se cambian el tipo, el mes del
  número ni el destinatario (`UpdateComprobanteRequest::CAMPOS_FIJOS` quita el tipo y el destinatario de las reglas).
- Líneas: mínimo 2, máximo 100; cada una con un solo monto > 0 (debe **o** haber), al menos una al debe y otra al haber,
  y totales iguales (`StoreComprobanteRequest::after()`). Solo cuentas activas con `acepta_movimiento`; la misma cuenta
  puede repetirse. Al guardar se retienen las cuentas (`bloquearCuentas()`, `sharedLock`) y se revisa que sigan disponibles. Glosa general obligatoria y glosa de línea opcional; escritas, ambas van de 15 a 250 caracteres
  (`Comprobante::MIN_GLOSA` / `MAX_GLOSA`, `TEXTO_DESCRIPTIVO`). Al editar se reemplazan todas las líneas.
- Las líneas se capturan en **una sola línea fija** (`LineaCaptura`: cuenta, glosa, debe, haber; Enter o «Agregar») que las
  pasa a una tabla de solo lectura debajo; «Editar» la vuelve a cargar en la línea fija y «Quitar» la elimina. Los totales
  están junto a la línea fija. Guardar se deshabilita si no cuadra o si queda una línea escrita sin agregar (`pendiente`).
- No se eliminan: se **anulan** (`comprobantes.anular`) con motivo obligatorio de 15 a 250 caracteres; se guarda quién y cuándo. Todo cambio
  queda en el seguimiento y la ficha muestra «Historial de cambios» (prop `historial`, `null` sin `seguimiento.ver`).
- El índice ordena del **más reciente al más antiguo** por `fecha` y, en la misma fecha, por tipo y correlativo descendente.
- Se ven la **gestión en curso y la anterior** (`Gestion::aniosVisibles()`): el índice filtra por `?gestion=` (por defecto el
  año actual; selector con «(cerrada)») y por mes (los doce en la anterior), y la ficha, el PDF, la edición y la anulación de
  gestiones más antiguas redirigen con `ComprobanteController::ERROR_OTRA_GESTION`. En una gestión **cerrada** solo se
  consulta (ficha, PDF, escaneados): `motivoNoModificable()` devuelve `Gestion::errorCerrada()`.
- PDF (`App\Exports\ComprobantePdf`, vista `pdf/comprobante`): sigue el diseño de la empresa (`../Comprovante.md`): logo,
  datos de la empresa, «Página N», Fecha, Nro. Doc., T.C., Razón Social, N° de cheque, documento o transferencia (según el tipo), Glosa, líneas con Debe/Haber en `Bs.` o
  `$us` (`Comprobante::SIMBOLOS_MONEDA`), totales, «Son:», firmas CONTADOR y GERENTE y Firma/Nombre/C.I. de quien recibe;
  carta vertical y marca de agua ANULADO; se abre en el navegador (`stream`). Al guardar, `store`/`update` redirigen a la ficha con `?imprimir=1` y la
  ficha lo abre en otra pestaña.
- **Escaneado firmado** (tabla `comprobantes_escaneados`, modelo `ComprobanteEscaneado`, `EscaneadoController`): **un PDF por comprobante**
  (`comprobante_id` único), hasta 10 MB (`ComprobanteEscaneado::MAX_KB`, `SubirEscaneadoRequest`: `mimes:pdf` y `mimetypes:application/pdf`).
  Solo guarda `comprobante_id`, `usuario_id` (quien lo subió o reemplazó) y `ruta_archivo`: **sin** tipo de documento,
  título ni descripción (decisión del usuario, se aparta de `BdD.md`). Se guarda en el disco privado `local`
  (`storage/app/private/comprobantes/{gestión}/{Nro. Doc.}-{aleatorio}.pdf`) y se ve con `comprobantes.escaneado.ver`
  (`inline`, permiso `comprobantes_escaneados.ver`). Subir (`comprobantes_escaneados.subir`) rechaza un segundo archivo (`ERROR_YA_TIENE`); «Reemplazar»
  (`comprobantes_escaneados.reemplazar`, ruta POST `.../escaneado/reemplazar` porque los archivos no viajan por PUT) cambia la ruta dentro
  de una transacción y mueve el PDF anterior al **historial** (`comprobantes_escaneados_historial`, modelo
  `ComprobanteEscaneadoHistorial::archivar()`, carpeta `comprobantes/historial/{gestión}/`, motivo `REEMPLAZADO`; el año no se
  repite en la tabla: está en el comprobante). Al **editar**,
  si cambian los datos impresos (`Comprobante::datosImpresos()`), `update` también lo archiva (motivo `EDITADO`) y el comprobante
  vuelve a quedar sin escaneado (Dashboard); anular lo conserva. La ficha lista `escaneados_anteriores` (ruta
  `comprobantes.escaneado.historial`, permiso `comprobantes_escaneados.ver_historial`) y `Edit.vue` avisa con `tiene_escaneado`. Vale para vigentes y anulados de las gestiones visibles; los de gestiones
  antiguas redirigen con `ERROR_OTRA_GESTION` y en una gestión cerrada no se sube ni se reemplaza (solo se ve). En Vue, `ModalEscaneado` (Show, Index y Dashboard; `forceFormData`, barra
  de progreso). El índice envía `tiene_escaneado` y la ficha `escaneado` (`subido_por`). El Dashboard lista, para quien
  tiene `comprobantes_escaneados.subir`, los **vigentes** sin escaneado de las gestiones abiertas (`Gestion::aniosAbiertos()`, con columna Gestión; más antiguos primero, 20/30/50 por página con
  `?pagina=`). Si el archivo supera `post_max_size` de PHP, `bootstrap/app.php` convierte el 413 en un regreso con aviso;
  `upload_max_filesize` y `post_max_size` deben ser de al menos 11M para aceptar los 10 MB.
- En Vue, `SelectorCuenta` (con `CampoAutocompletar`, resaltado claro para que se lea la ruta) sugiere cuentas de
  movimiento por código o nombre y muestra su ruta y descripción; `ComprobanteForm` deshabilita Guardar mientras no cuadre.

### Reglas de personal, usuarios y roles
- El módulo se llama **Personal** en todo: tabla `personal`, modelo `Personal`, rutas y permisos `personal.*`, columna `personal_id`
  (en `usuarios` y `comprobantes`), páginas `pages/personal` y `PersonalForm`.
- `personal` y `usuarios` (cuenta de acceso: `personal_id` único, `email`, `password_hash`,
  `estado`). El modelo de autenticación es `App\Models\Usuario` (no hay `User` ni tabla `users`); la
  contraseña está en `password_hash` (`$authPasswordName`) y no hay "recordarme" (`$rememberTokenName = ''`).
- Login solo si `usuarios.estado` **y** `personal.estado` son `true` (`Usuario::puedeIniciarSesion()`,
  `Auth::attemptWhen`), con un mensaje de error genérico. El middleware `activo` (`VerificarUsuarioActivo`)
  cierra la sesión en la siguiente petición si se desactivan.
- El personal y los usuarios no se eliminan: se desactivan. Un solo rol por usuario (`syncRoles([$rol])`).
- Nadie se desactiva ni se cambia el rol a sí mismo; siempre queda un SUPER ADMINISTRADOR activo
  (`Usuario::esUltimoSuperAdministrador()`). La cuenta y el registro de personal del SUPER ADMINISTRADOR **nunca se desactivan**,
  ni siquiera otro súper administrador (`Usuario::ERROR_SUPER_ADMINISTRADOR_PROTEGIDO`); si quedaron inactivos desde la
  base de datos, sí se pueden activar. Listados y fichas envían `protegido` para ocultar el botón. El rol SUPER ADMINISTRADOR no se edita ni se elimina; un rol con
  usuarios no se elimina.
- Nadie otorga ni administra más permisos de los que tiene (evita escalar privilegios; el SUPER ADMINISTRADOR
  pasa siempre): `Usuario::puedeAsignarRol()` al crear un usuario o cambiarle el rol y `Usuario::puedeAdministrar()`
  para editar, desactivar o restablecer la contraseña de otro usuario y para editar o cambiar el estado de su registro de personal.
  Los listados (y las fichas) de usuarios y personal envían `administrable`.
- El módulo **Roles** es exclusivo del SUPER ADMINISTRADOR: no existen permisos `roles.*` (no se pueden otorgar),
  `RolController` usa `role:SUPER ADMINISTRADOR` y el menú lo muestra con `rol:` en lugar de `permiso:`. El único permiso
  relacionado que se otorga es `usuarios.asignar_roles`. Un rol se elimina solo si **ningún** usuario lo tiene, aunque
  esté inactivo (integridad referencial).
- El rol SUPER ADMINISTRADOR es **único**: solo lo tiene el usuario de `UsuariosSeeder` y nadie lo asigna, ni siquiera
  otro súper administrador (`puedeAsignarRol()` lo rechaza siempre y el controlador responde `Usuario::ERROR_ROL_UNICO`).
  **Riesgo asumido** (Auditoría 2, hallazgo 3): si olvida su contraseña nadie puede restablecerla desde el sistema; la
  única salida es la base de datos. No hay comando de recuperación por decisión del usuario.
- Fichas de solo lectura con el permiso `*.ver`: `personal/Show` (datos y su usuario) y `usuarios/Show` (cuenta, personal
  y permisos efectivos agrupados por módulo; el súper administrador muestra «Acceso total»).
- Textos de personas: solo letras y espacios (`NormalizaTextos::SOLO_LETRAS`), nombres y apellidos máx. 35, cargo máx. 40.
  CI: `NormalizaTextos::CI` (`E-` al inicio si es de extranjero, 5–10 dígitos sin contar `E-` ni el complemento, y complemento opcional `-1B`;
  `ciLimpio()` guarda `E1234567` como `E-1234567`, y `1234567` y `E-1234567` son documentos distintos). Nombres de cuentas y razones
  sociales: `NormalizaTextos::NOMBRE_GENERAL`.
- Contraseñas: mínimo 8, letras y números, escritas dos veces (`confirmed`); en Vue con `CampoPassword`.
  El administrador las restablece (`usuarios.password`), lo que cierra las demás sesiones de ese usuario
  (sesiones en base de datos); no hay recuperación por correo.

### Reglas de gestiones (cierre del año contable)
- Tabla `gestiones` (modelo `Gestion`): `anio` único, `estado` (`ABIERTA`/`CERRADA`), `tipo_cierre` (`MANUAL`/`AUTOMATICO`),
  `cerrada_por`/`cerrada_en` y la última reapertura (`reabierta_por`, `reabierta_en`, `motivo_reapertura`). La fila se crea
  cuando hace falta (`Gestion::delAnio()`): **sin fila, la gestión está abierta**. No hay FK con `comprobantes.gestion`.
- Se ven dos gestiones: la del año en curso y la anterior. La del año en curso nunca se cierra; la anterior cerrada se
  consulta durante el año y al siguiente deja de verse.
- **Cierre manual** (`GestionController::cerrar`, PATCH `gestiones/{anio}/cerrar`, permiso `gestiones.cerrar`): solo la
  gestión anterior y solo si todos sus comprobantes **vigentes** tienen escaneado (`comprobantesSinEscaneado()`; los anulados
  no cuentan). **Reapertura** (`reabrir`, con motivo de 15 a 250 caracteres en `ReabrirGestionRequest`, permiso
  `gestiones.reabrir`): solo la anterior cerrada. En Vue, `pages/gestiones/Index.vue`, `components/gestiones/ModalReabrir.vue` y
  `ConteoComprobantes.vue` (tabla por tipo; la columna «Comprobantes» son los vigentes y sus números abren la lista filtrada; `conteoPorTipo()` hace una sola consulta).
- **Cierre automático** (`Gestion::cerrarVencidas()`, idempotente): cierra con `AUTOMATICO` y sin usuario, **aunque falten
  escaneados**, cuando llega `fechaCierreAutomatico()`: el 1 de julio del año siguiente (fijo) o, si se reabrió, un mes
  después de reabrirla (nunca antes del 1 de julio), desde las 00:00. Se dispara **al iniciar sesión**
  (`LoginController::store`, con aviso flash) y con el comando `php artisan gestiones:cerrar-vencidas` (`routes/console.php`);
  no hay cron configurado. Cómo activarlo o cambiar de opción: `../CierreAutomaticoGestion.md`.
- **Todo lo que cambia comprobantes o gestiones pasa por `Gestion::conBloqueo($anio, fn (Gestion $gestion) => ...)`**: registrar,
  editar, anular, subir o reemplazar el escaneado, cerrar y reabrir. Abre la transacción, bloquea la fila de la gestión
  **antes de cualquier otra lectura** y la entrega recién leída; dentro se vuelve a revisar que siga abierta. No leas nada
  antes del bloqueo dentro de la transacción: MariaDB respondería con el error 1020 o con datos viejos.
- El cierre **solo bloquea**: los asientos de cierre y de apertura los registra el contador a mano antes de cerrar.

### Reglas de cotizaciones
- Una fila por `fecha` (única) con `valor_usd` (4 decimales), `valor_ufv` (5) y `origen` (`API`/`MANUAL`). No se eliminan.
- `App\Support\CotizacionesApi` consulta la API gratuita de cucu (`config/services.php`, `COTIZACIONES_API_URL`; no es oficial: republica
  datos del BCB, 120 consultas por hora) y rechaza valores nulos, desactualizados o de otra fecha.
- `Cotizacion::delDia($fecha)` devuelve la guardada o la pide a la API **una sola vez** y la guarda; si falla devuelve `null` y no insiste en 5
  minutos. Nunca lo llames dentro de una transacción. Las páginas la reciben con `Inertia::defer`, para abrir aunque la API demore.
- El dólar es flexible desde el **29/06/2026**; antes la API solo tiene el de compra, así que esas fechas se registran a mano.
- Reemplazar un valor guardado exige `cotizaciones.editar`. Corregir una cotización no cambia los comprobantes ya registrados.
- Al cambiar la fecha del comprobante, Vue pide `?fecha_cotizacion=` (`router.reload` solo de `cotizacion`) y respeta el valor escrito a mano.

### Reglas de reportes
- Solo leen comprobantes. La lógica está en `app/Reportes` (`Periodo`, `LibroDiario`, `LibroMayor`, `SumasYSaldos`, `SaldosCuentas`, `BalanceGeneral`, `EstadoResultados`, `EvolucionPatrimonio`, `FlujoEfectivo`, `EstadosFinancieros`, trait `LeeAsientos`) y la usan la pantalla, el Excel y el PDF.
  Se agregan de uno en uno, con aprobación del usuario; cada uno suma su permiso y su opción
  en el grupo Reportes de `menu.js`: Libros, Estados financieros (sumas y saldos, resultados y, después, balance de apertura, balance general,
  evolución del patrimonio y flujo de efectivo) y Análisis (notas, razones, gráficos). No hay página índice de reportes y los pendientes no se muestran.
- **Período:** `?desde=&hasta=`, por defecto el mes actual; siempre dentro de una sola gestión visible (`Periodo::desdeFiltros()` corrige lo demás).
- Los anulados nunca suman (el Diario los muestra si se piden) y los comprobantes en `USD` no se incluyen: `avisoDolares()` los nombra.
- Los dos libros incluyen todas las clases de asiento, también `CIERRE`.
- **Libro Mayor:** el saldo crece con el debe en ACTIVO y EGRESOS, y con el haber en las demás (`RAICES_DEUDORAS`). El saldo anterior suma solo lo de la
  misma gestión: los saldos iniciales vienen del asiento de apertura. Una cuenta agrupadora incluye sus subcuentas; sin cuenta, todas.
- **Balance de Sumas y Saldos** (formato del SIAT): siempre desde el 1 de enero (`Periodo::desdeInicioDeGestion()`, solo se elige `?hasta=`) y sin los asientos
  `CIERRE`. Solo cuentas analíticas con movimiento (también con saldo cero). `Cuenta::codigoSiat()` divide el código en cinco: 2010301101 → 2, 1, 3, 001, 101 (el
  nivel 6 sale como quinto). El Excel no lleva fórmulas y se llama `SIAT-SUMASYSALDOS-NIT-AAAA-MM`; el PDF lleva firmas.
- **Estados financieros con la estructura de iContab** (`../Reportes_ICONTAB`, 28/12/2026): los cuatro y el archivo único
    del SIAT, listos; falta el análisis gráfico en PDF. **Sumas y Saldos no se cambia.**
  - `SaldosCuentas` es la base: saldos iniciales (asiento `APERTURA` o, si no existe, los finales de la gestión anterior, con aviso), movimientos sin
    `CIERRE`, resultado y saldos finales, todo como debe − haber en centavos. El resultado se suma en `CUENTA_RESULTADO` (3010401001).
  - `SaldosCuentas::arbol()`: niveles 1 a 4 y debajo solo las cuentas de movimiento con saldo; el nivel 6 sale como quinto y los padres de bloque se
    omiten. La jerarquía sale de `cuenta_padre_id` y `nivel`, **nunca del código**. Incluye las cuentas desactivadas con saldo.
  - Fecha de corte con `Periodo::alCorte()` (`?hasta=` o `?gestion=`; por defecto hoy, o el 31 de diciembre en la gestión anterior) y `FiltroCorte.vue`; la tabla en pantalla es `TablaEstado.vue`.
  - Cada hoja de Excel es una clase de `app/Exports/Hojas` (`HojaEstado`): con códigos y colores para el archivo separado, o sin ellos para el del SIAT.
    `ExportaEstado` arma el Excel de una hoja y el PDF en árbol (`pdf/estado-arbol`), con firmas CONTADOR y GERENTE. Los avisos solo salen en pantalla.
  - **Balance General:** «NOTA 5, 6…» en las cuentas de nivel 4; el botón «Notas (Word)» avisa que está en construcción (falta la plantilla).
  - **Estado de Resultados:** ingresos (clase 4) y egresos (clase 5), con «TOTAL INGRESOS», «TOTAL GASTOS» y «RESULTADO DE LA GESTIÓN» (negativo si hay
    pérdida); sin notas. Avisa de los dólares y de los asientos que pasan 4/5 a la cuenta del resultado sin la clase `CIERRE`. El IUE solo es el registrado.
  - **Evolución del Patrimonio:** una columna por cuenta de patrimonio de nivel 4 (`SaldosCuentas::agrupados()`) y el total; filas «SALDOS AL INICIO», el
    movimiento de cada cuenta (saldo final − inicial, con el resultado en la suya) y «SALDOS AL FINAL DEL PERIODO». El cero queda en blanco, salvo en la
    última fila. PDF y Excel en horizontal. Su total es el patrimonio del Balance General.
  - **Flujo de Efectivo** (método indirecto): una fila por cuenta de movimiento que varió, en la actividad de su `flujo_efectivo`; las de `EFECTIVO` son el saldo
    inicial y final. Efecto = saldo inicial − final en debe − haber: **más saldo acreedor es positivo**, también en las regularizadoras de activo
    (previsión para incobrables, depreciación). El resultado de la gestión entra completo en Operación; el de gestiones anteriores que siga en 3010401001 se
    suma a Resultados Acumulados (`CUENTA_ACUMULADOS`), así su traspaso no es un flujo y los retiros quedan en Financiación. `cuadra()`: el efectivo final es
    el de las cuentas de efectivo del Balance.
  - **Archivo para el SIAT** (`EstadosFinancieros`, `ArchivoSiatExportador`): `SIAT-ESTADOSFINANCIEROS-NIT-AAAA-12.xlsx` con las hojas `BG`, `ER`, `EEP` y `EFE`,
    siempre al 31 de diciembre y con los mismos `SaldosCuentas`. `?gestion=` (por defecto la anterior o, si no tiene comprobantes, la actual). La página muestra
    un control por hoja y los avisos (gestión sin terminar o abierta); con algo por revisar, pide confirmar pero no impide descargar.
- **PDF:** letra y encabezado del comprobante (`pdf/partes/estilos-libro` y `encabezado-libro`), todo en negro. DomPDF gasta mucha memoria: una tabla por
  asiento o por hoja (nunca una sola larga), `prepararReporteLargo()` y un tope `MAX_FILAS_PDF` con aviso.
- **Sumas:** las hace la base en centavos enteros con `LeeAsientos::sumarPorCuenta()` y `sumaCentavos()`; no se recorren las líneas en PHP para sumar (tardaba
  diez veces más) ni se usa `SUM()` directo sobre `debe` o `haber` (en SQLite son flotantes).
- **Excel de los libros:** también llama a `prepararReporteLargo()` (un año no cabe en 128 MB) y tiene el tope `MAX_LINEAS_EXCEL` (`errorExcel()`). Un estilo que se
  repite en muchas filas se crea una vez y se copia con `setXfIndex()`.

### Reglas de partidas por cobrar y Estado de Cuenta
- Reproduce la hoja de la empresa (`../CF3J/estado_de_cuentas.jpeg`): por cuenta, lo pendiente de cobro al último día de un mes. Los contadores aceptaron
  relacionar cada cobro con su deuda (30/12/2026). Solo cuentas por cobrar; por pagar se evaluará después.
- **Partida** = una deuda. Siempre nace de un comprobante con la cuenta al **debe**: no se cargan saldos anteriores al sistema (se quitó a pedido del usuario, 30/12/2026). Quien
  debe es siempre la razón social del comprobante (`Comprobante::destinatario()`): no se edita ni se guarda en la partida, igual que el detalle, que es su `glosa_general`. Las observaciones son opcionales: solo letras y puntuación, sin números (`StorePartidaRequest::OBSERVACIONES`), hasta 250. **Cobro** = un comprobante con la cuenta al **haber**; uno por par partida
  y comprobante (si se repite, se suma).
- **El saldo no se guarda:** `PartidaPorCobrar::conSaldo($hasta)` agrega `fecha_documento` y `cobrado` (centavos) y se combina con `vigentes()`, `nacidasHasta()` y
  `pendientes()`. Así un mes pasado sale igual aunque la deuda se pagara después. Un comprobante anulado deja de contar en los dos lados.
- `App\Support\EnlacesPartidas`: lo que falta enlazar por comprobante y cuenta (`pendientes()`, `disponible()`), qué comprobante no se enlaza (`motivoNoEnlazable()`:
  anulado, dólares, `APERTURA`, `CIERRE`, gestión cerrada) y los `avisos()` si se editó o anuló después de enlazarlo. Se enlaza al comprobante, no a su línea.
- Topes, revisados dentro de `Gestion::conBloqueo()`: la deuda no supera el debe del comprobante; el cobro no supera el saldo, el haber libre ni es anterior a la deuda.
  Bloquea primero el comprobante y las partidas (por id) y lee después.
- Una deuda con cobros no se elimina y su monto no baja de lo cobrado. En una gestión cerrada no cambian sus deudas ni sus cobros.
- **Cuentas** (`CuentaEstadoCuenta`): sin filas valen `CODIGOS_INICIALES`; se eligen del exigible (`GRUPOS` 10102 y 10201, sin la previsión 1020113). No se crean cuentas
  para «Devoluciones sobre ventas» ni «Cuentas incobrables» (descartado). `Cuenta::tieneMovimientos()` cuenta también las partidas.
- **Reporte** (`App\Reportes\EstadoCuenta`): `?gestion=&mes=&cuentas=1,2`. En pantalla compara cada total con el Libro Mayor (`SaldosCuentas`) y avisa lo que falta enlazar;
  el PDF y el Excel solo llevan las cuentas con saldo. El formulario y el PDF del comprobante no cambian: solo su ficha avisa (prop `porCobrar`).
- No se anota en el seguimiento.

### Reglas de entidades
- `entidades`: `tipo_entidad` (`PERSONA`, `EMPRESA`, `OTRO`: solo distingue qué se registra y es el filtro del listado),
  `tipo_documento` (`CI`/`NIT`), `nit_ci` obligatorio y único, `razon_social` y `estado`. Las listas están en
  `Entidad::TIPOS_ENTIDAD` / `TIPOS_DOCUMENTO` y se envían a Vue como props; los íconos, en
  `components/entidades/tiposEntidad.js`.
- Documento: persona siempre **CI** y empresa siempre **NIT** (`Entidad::DOCUMENTO_POR_TIPO`, lo fuerza
  `StoreEntidadRequest::prepareForValidation`); **Otro** elige CI o NIT. CI = `NormalizaTextos::CI` (el mismo del
  personal, con `E-` para extranjeros); NIT = `StoreEntidadRequest::NIT` (8–15 dígitos, solo números).
- Nombre en mayúsculas: persona máx. 35, solo letras y espacios (`SOLO_LETRAS`, «Nombre completo»); empresa u otro, máx. 150 y
  `NOMBRE_GENERAL` («Razón social»).
- No se eliminan (no hay `destroy`): se desactivan y las inactivas siguen en la lista.
- **Una persona no está activa a la vez en Personal y en Entidades** (tipo `PERSONA` u `OTRO` con documento CI, mismo número): lo revisan `StoreEntidadRequest`,
  `StorePersonalRequest` y los dos `cambiarEstado` al activar (`Personal::activoConCi()`, `Entidad::activaConCi()`). Quien
  dejó la empresa (desactivado) sí se registra como entidad. Los repetidos anteriores se pueden editar y se listan con
  `php artisan personas:repetidas`.
- **Documentos de identidad** (tabla `documentos_identidad_entidad`, modelo `DocumentoIdentidad`, `DocumentoIdentidadController`):
  varios PDF por entidad (1:N), cada uno con `tipo` **CI** o **NIT** (`DocumentoIdentidad::TIPOS`, sin tabla de tipos),
  `usuario_id` y `ruta_archivo` (`storage/app/private/entidades/{id}/`), hasta 10 MB (`SubirDocumentoIdentidadRequest`).
  No se eliminan; «Reemplazar» cambia el PDF y conserva el tipo. La ficha `entidades/Show` los lista (prop `documentos`,
  `null` sin `documentos_identidad.ver`) con `ModalDocumentoIdentidad`. Un documento de otra entidad responde 404.

### Reglas de documentos generales
- Una sola tabla (`documentos_generales`, modelo `DocumentoGeneral`), relacionada solo con `usuarios`. `razon_social` es texto libre, sin llave a `entidades` ni `personal`.
- **Solo cuatro tipos** (pedido de la empresa, 29/12/2026): `CONTRATO`, `ORDEN_SERVICIO`, `SOLICITUD_GERENCIA` y `SOLICITUD_CONTABILIDAD`. Razón social y PDF, siempre
  obligatorios; referencia, en todos menos la orden de servicio; código, opcional.
- **Tipos y reglas en un solo lugar:** `DocumentoGeneral::TIPOS` da el nombre de cada tipo y la etiqueta y si es obligatorio de `codigo`, `referencia` y `razon_social`
  (`null`: no se pide; `razon_social` no puede ser `null`). Los límites son `MAX_CODIGO` (15; la columna admite 50), `CODIGO` (letras, números, `-` y `/`), `MAX_REFERENCIA` y
  `MAX_RAZON_SOCIAL`. Validación, formulario y ficha leen de ahí; no se escriben en Vue. La clave de un tipo ya usado no se cambia ni se borra.
- `titulo()` nombra el documento: la referencia o, si falta, el tipo con su código o razón social. No se guarda la fecha del documento: el filtro usa `subido_en`.
- **Búsqueda:** `texto_busqueda` reúne todos los datos sin tildes y en minúsculas; lo arma el modelo en `saving` (no uses `update()` masivo, que no lo
  dispara). `scopeBuscar()` exige todas las palabras con `like '%…%'`, por eso no lleva índice. Los filtros usan (`tipo`, `codigo`) y `subido_en`.
- **Acceso:** los documentos son de todos (decisión de los contadores, 30/12/2026: no son sensibles). Ver, descargar, subir, editar y eliminar dependen solo
  de su permiso, sin importar quién lo subió. `eliminar` no se da a todos: se otorga por rol en Roles.
- `usuario_id` es quien lo subió y no cambia al editar. El código repetido en el mismo tipo pide confirmar y el aviso nombra el otro documento.
- Solo PDF de hasta 10 MB en `storage/app/private/documentos_generales/{año}/`. Editar puede cambiar el PDF (el anterior se borra; `update` va por POST)
  y eliminar borra el registro y el archivo, sin recuperación. Una versión nueva se sube como otro documento.

### Reglas de seguimiento
- El módulo se llamaba «Auditoría» (renombrado a pedido del usuario, 30/12/2026). «Auditoría 2, 3 y 4» son los informes de revisión, y «SERVICIOS DE AUDITORIA», una cuenta contable.
- **Solo tienen seguimiento los comprobantes (con su escaneado) y las gestiones** (decisión del usuario, 29/12/2026): registrar, editar, anular, subir y reemplazar el escaneado,
  cerrar (manual o automático) y reabrir. Los demás módulos **no** se anotan: no agregues `Seguimiento` en ellos sin que el usuario lo pida.
- `App\Support\Seguimiento` anota desde los controladores y `Gestion::cerrar()`, sin triggers (MariaDB no conoce al usuario ni su IP). Compara dos «fotos» (`foto()`: los
  datos con los nombres que lo relacionado tiene ese día) y guarda solo los campos distintos: **una fila por acción**, y ninguna si nada cambió.
- **En la misma transacción que el cambio:** `foto()` antes, `foto()` después y `registrar()`, o `Seguimiento::crear(fn () => ..., 'ACCION')` para algo nuevo.
- `registrar()` toma el usuario y la IP de la petición; `cf3j_porSistema: true` los deja nulos («Sistema»: el cierre automático, aunque corra al entrar un usuario).
  Un `CERRAR` sin usuario es automático (`tipo_cierre` en `resumen()`).
- Solo inserción: el trait `SoloInsercion` impide cambiar o borrar y no hay rutas para hacerlo. Lo que se cambie directo en MariaDB no se detecta.
- Tampoco se anota ver, imprimir ni exportar, ni entrar y salir (sigue en `logs/seguridad-*.log`).
- `detalles` (líneas) se guarda en JSON en `mediumText`: 100 líneas con glosa no caben en `text`.
- La pantalla abre con «Comprobantes y gestiones» (`MODULO_DEFECTO`). Buscar por cualquiera de los números que tuvo un comprobante muestra todo su historial. Los de
  gestiones antiguas ya no se abren, pero su seguimiento sí. Topes de exportación en `SeguimientoExportador` (`MAX_REGISTROS`, `MAX_FILAS`).

### Avisos que se confirman
- Cuando un cambio es válido pero conviene avisar, el Form Request usa el trait `Concerns\PideConfirmacion`: agrega el error
  `confirmacion` y Vue (`composables/useGuardado.js`) lo muestra y reenvía con `confirmado = true` si el usuario continúa.
- Se usa al renombrar una entidad, al personal o una cuenta que ya salen en comprobantes (`Comprobante::avisoCambioNombre()`: cuántos
  y cuántos de una gestión cerrada) con el cheque repetido y con el código repetido de un documento general. El nombre **no** se copia en los comprobantes: la ficha y el PDF
  muestran el actual, y el escaneado firmado conserva el anterior (decisión de la Auditoría 3).

### Reglas de seguridad
- **Archivos subidos:** se guardan con `Concerns\GuardaArchivos::guardarEnDisco()`, que falla con un aviso si el disco no pudo
  escribir. Nunca uses `storeAs()` suelto: devuelve `false` sin error y se perdería el documento.
- **Filtros de la dirección:** `textoFiltro()` (en `PaginaListados`) o `is_string()`; `$request->string()` da error 500 con `?buscar[]=x`.
- **Cabeceras** (`CabecerasSeguridad`, middleware global): `X-Frame-Options`, `nosniff`, `Referrer-Policy`, política de contenido solo
  en HTML, HSTS solo con HTTPS y `no-store` con sesión.
- **Historial de Inertia** cifrado (`config/inertia.php`; el navegador solo cifra con HTTPS o en localhost) y descartado al salir
  (`Inertia::clearHistory()`). El disco `local` no publica la ruta `/storage` (`'serve' => false`).
- **Registro de accesos** (`App\Listeners\RegistrarAccesos`, canal `seguridad`, 180 días): entradas, fallos, bloqueos y salidas, con
  correo e IP y nunca la contraseña. Laravel detecta solo los métodos `handle*` de `app/Listeners`.
- **Dependencias:** `composer audit` y `npm audit` sin avisos. Instalación del servidor: «Instalación segura» en `README.md`.

### Idioma
- Idioma del dominio, de la interfaz y de los comentarios: **español**. Usa nombres en español para modelos,
  tablas, rutas, permisos y textos (`Cuenta`, `cuentas.index`, `asientos.crear`).
- Los nombres de los frameworks y las APIs se mantienen en inglés (`index`, `store`, `useForm`...).

## Stack

| Capa | Tecnología | Versión instalada |
|---|---|---|
| Lenguaje backend | PHP | ^8.3 (en desarrollo, 8.5 vía Herd Lite) |
| Framework | Laravel (Symfony 8.2.2) | 13.46 |
| Puente backend ↔ frontend | Inertia.js (`inertiajs/inertia-laravel` / `@inertiajs/vue3`) | 3.8 / 3.11 |
| Frontend | Vue 3 (`<script setup>`, **JavaScript, no TypeScript**) | 3.5 |
| Estilos | Tailwind CSS 4 + daisyUI 5 | 4.3 + 5.8 |
| Íconos | `lucide-vue-next` | 1.0 |
| Rutas en JS | Ziggy (`tightenco/ziggy`) | 2.7 |
| Roles y permisos | `spatie/laravel-permission` | 8.6 |
| Build | Vite + `laravel-vite-plugin` (Node 24 en desarrollo) | 8.4 + 3.2 |
| Base de datos | MariaDB (driver `mariadb`) | 13 en desarrollo |
| Pruebas | Pest (SQLite en memoria) + GitHub Actions (`.github/workflows/tests.yml`, PHP 8.3–8.5) | 5.4 |
| Traducciones | `laravel-lang/common` (dev), archivos en `lang/es` | 20.3 |
| Exportar Excel | `phpoffice/phpspreadsheet` | 5.12 |
| Exportar PDF | `barryvdh/laravel-dompdf` (vistas en `resources/views/pdf/`) | 3.1 |

**No hay** Vue Router, Pinia, Axios, API REST ni el *starter kit* oficial (no hay shadcn-vue).
**No agregues** ninguno de ellos sin que el usuario lo pida.

## Arquitectura

Laravel resuelve las rutas, la autorización, la validación y los datos. Cada controlador responde
con `Inertia::render('carpeta/Pagina', [props])`, e Inertia monta el componente Vue
`resources/js/pages/carpeta/Pagina.vue` con esas props. La navegación usa `<Link>` y `router` de
Inertia, nunca Vue Router. `HandleInertiaRequests` comparte en todas las páginas `auth.user`
(`id`, `email`, `nombre`, `cargo`, `roles`, `permissions`) y el flash. `bootstrap/app.php` convierte el error
419 (página expirada) en un regreso (303) a la página anterior con un aviso.

### Dónde se aplica cada restricción (de afuera hacia adentro)

| Capa | Archivo | Qué controla |
|---|---|---|
| 1. Sesión | `routes/web.php` (grupos `guest` y `['auth', 'activo']`) | Sin sesión → `/login`; cuenta o personal inactivo → cierra la sesión |
| 2. Permiso | `middleware()` de cada controlador (`permission:modulo.accion`) | Sin permiso → 403. **Es la seguridad real** |
| 3. Súper administrador | `AppServiceProvider` (`Gate::before`) | El rol SUPER ADMINISTRADOR pasa todas las verificaciones |
| 4. Datos | Form Requests (`app/Http/Requests`) | Formato, obligatorios, únicos; mensajes en español |
| 5. Negocio | Controladores y modelos | Nivel 1 fijo, autodesactivación, último súper administrador, cascadas, gestión cerrada... |
| 6. Interfaz | `menu.js` + `can()` en Vue | Oculta menús y botones. **Solo visual**: nunca confiar solo en esto |

## Mapa de carpetas

```
app/Http/Controllers/          Controladores (uno por módulo; Auth/ para login)
app/Http/Controllers/Concerns/ PaginaListados (filtros y paginación), CambiaEstado (activar y desactivar) y GuardaArchivos (archivos subidos)
app/Http/Requests/             Form Requests de validación (Store*/Update*; Update* suele heredar de Store*)
app/Http/Requests/Concerns/    NormalizaTextos (limpieza y regex: SOLO_LETRAS, CI, NOMBRE_GENERAL), ValidaCorrelativo y PideConfirmacion
app/Http/Middleware/CabecerasSeguridad.php      Cabeceras de seguridad en todas las respuestas
app/Http/Middleware/VerificarUsuarioActivo.php  Alias `activo`: cierra la sesión de cuentas desactivadas
app/Http/Middleware/HandleInertiaRequests.php   Props compartidas (auth.user + roles + permissions)
app/Models/                    SeguimientoDetalle, SeguimientoRegistro, CobroPartida, Comprobante, ComprobanteEscaneado, Cotizacion, DetalleComprobante, Cuenta, CuentaEstadoCuenta, DocumentoGeneral, DocumentoIdentidad, Entidad, Gestion, PartidaPorCobrar, Personal, Usuario (Spatie aporta Role y Permission)
app/Listeners/RegistrarAccesos.php              Registro de entradas, fallos, bloqueos y salidas
app/Support/                   Seguimiento (anota los cambios de comprobantes y gestiones), Montos (centavos enteros y total en letras), CotizacionesApi (dólar y UFV), Busqueda («contiene» sin comodines), EnlacesPartidas (comprobantes con sus deudas y cobros) y EtiquetasPermisos
app/Reportes/                  Cálculo de los reportes contables (Periodo, LibroDiario, LibroMayor, SumasYSaldos, SaldosCuentas, BalanceGeneral, EstadoResultados, EvolucionPatrimonio, FlujoEfectivo, EstadosFinancieros, EstadoCuenta)
app/Exports/                   Exportadores (CSV, Excel, PDF); Concerns/FormatoReporte tiene el formato común, Concerns/ExportaEstado el de los estados y Hojas/ sus hojas de Excel
app/Providers/AppServiceProvider.php            Gate::before → el rol SUPER ADMINISTRADOR puede todo; limitador del login
bootstrap/app.php              Registro de middleware (cabeceras, Inertia), alias de Spatie y `activo`, errores 413 y 419
config/empresa.php             Nombre, NIT, ciudad y logo para reportes
config/auth.php                Proveedor de usuarios → App\Models\Usuario
config/inertia.php             Historial cifrado (el resto, valores del paquete)
routes/web.php                 Todas las rutas (no hay routes/api.php)
routes/console.php             Comandos propios
database/migrations/           Migraciones (personal+usuarios+sessions, cache, jobs, permisos, plan_cuentas, entidades, comprobantes+detalle, comprobantes_escaneados, documentos_identidad_entidad, comprobantes_escaneados_historial, gestiones, cotizaciones, documentos_generales, seguimiento y partidas_por_cobrar+cobros+cuentas del reporte); una por tabla o módulo
database/seeders/              RolesPermisosSeeder, UsuariosSeeder, PlanCuentasSeeder, PersonalEntidadesSeeder (datos de ejemplo de personal sin usuario y entidades; los llama DatabaseSeeder)
database/seeders/data/         plan_cuentas_2026.csv (plan de cuentas inicial)
database/factories/            PersonalFactory, UsuarioFactory, EntidadFactory (solo para pruebas)
resources/views/app.blade.php  Plantilla raíz de Inertia (única vista Blade de las páginas) + script del tema
resources/views/pdf/           Vistas Blade solo para generar PDF con DomPDF
resources/css/app.css          Tailwind + daisyUI + temas "campoferial" (claro) y "campoferial-oscuro" (azul)
resources/js/app.js            createInertiaApp + ZiggyVue
resources/js/menu.js           Menú lateral (grupos, ítems con ruta, ícono y permiso, y submenús con `hijos`)
resources/js/pages/            Páginas (lo que renderiza Inertia::render) — solo páginas aquí
resources/js/layouts/          AppLayout.vue (menú lateral + cabecera + flash + modal), GuestLayout.vue (login)
resources/js/components/ui/    Componentes genéricos reutilizables (ver abajo)
resources/js/components/layout/ MenuLateral, BarraSuperior, MenuUsuario (los usa AppLayout)
resources/js/components/<modulo>/ Formularios y modales de un módulo (CuentaForm, EntidadForm, PersonalForm, RolForm, ModalRestablecerPassword, ComprobanteForm, SelectorTipo, LineaCaptura, SelectorCuenta, ModalAnular, ModalEscaneado, ModalDocumentoIdentidad, DocumentoGeneralForm, FiltroCorte, TablaEstado, ModalCuentasEstado, LineasSeguimiento, PartidaForm, RegistrarDeuda, ElegirDeudas)
resources/js/composables/      usePermission (can, hasRole), useTema, useConfirmacion, useGuardado (avisos que se confirman), useEliminarDocumento, usePartidas
resources/js/utils/            montos.js (centavos con BigInt, sin float), documentos.js (filtro y ayuda del CI) y coloresAcciones.js (color de los botones de acción de los índices)
public/images/logo.png         Logo vertical: reportes PDF, menú lateral e ícono de la pestaña (reemplazar el archivo para cambiarlo)
public/images/logo-horizontal.png  Logo horizontal del login (GuestLayout)
tests/Feature/                 Pruebas Pest (una por módulo)
.github/workflows/tests.yml    CI: ejecuta las pruebas en cada push a main
```

## Convenciones obligatorias

### Backend (PHP)
- **Modelos:** usa los atributos de Laravel 13: `#[Table('nombre_tabla', timestamps: false)]` y `#[Fillable([...])]`.
  Indica **siempre** la tabla con `#[Table]`, porque Laravel pluraliza en inglés
  (`Proveedor` → `proveedors`). **No** actives `Pluralizer::useLanguage('spanish')`: rompe otros nombres.
  Las listas fijas (tipos) van como constantes `valor => etiqueta` en el modelo (ver `Entidad::TIPOS_ENTIDAD`).
- **Controladores:** *resource controllers* que implementan `HasMiddleware`, con un permiso de Spatie por acción:
  ```php
  public static function middleware(): array
  {
      return [
          new Middleware('permission:cuentas.ver', only: ['index']),
          new Middleware('permission:cuentas.crear', only: ['create', 'store']),
          new Middleware('permission:cuentas.editar', only: ['edit', 'update']),
          new Middleware('permission:cuentas.eliminar', only: ['destroy']),
      ];
  }
  ```
- **Desactivar en lugar de eliminar** (personal, usuarios, entidades, cuentas con historia): método
  `cambiarEstado`, ruta `PATCH /{modulo}/{param}/estado` con nombre `{modulo}.estado`, permiso
  `{modulo}.desactivar`, y en Vue confirmación con `useConfirmacion` y fila atenuada (`opacity-60`) con badge.
- **Estado pedido, no contrario:** Vue envía `{ estado: true|false }` y `cambiarEstado` empieza con `yaTieneEstado()` (trait `Concerns\CambiaEstado`): desde una
  pantalla antigua, «Desactivar» no vuelve a activar.
- **Búsquedas:** `App\Support\Busqueda` (`enColumnas()`, o `condicion()` con `patron()`), nunca `'like', "%{$texto}%"`: `%` y `_` se buscan como texto.
- **Nombre de un usuario:** `Usuario::nombreVisible()`.
- **Listados:** trait `Concerns\PaginaListados` y `paginate($this->porPagina($cf3j_peticion))->withQueryString()`: 20 por
  defecto, 30 o 50 con `?por_pagina=` (`OPCIONES_POR_PAGINA`; otro valor vuelve a 20). Los filtros devueltos en la prop `filtros`
  incluyen `por_pagina` (`porPaginaElegido()`; las fechas se leen con `fechaFiltro()`) y cada Index lo reenvía al filtrar. En Vue, `CampoBusqueda` + `Paginacion` (con
  el selector «Mostrar 20/30/50» y `nombre-pagina` si el `pageName` no es `page`) y una columna **N°** = `datos.from + índice`
  (nunca el id). Así están comprobantes, entidades, personal, usuarios, roles y la tabla del Dashboard. El plan de cuentas es la excepción: envía el árbol completo y filtra en Vue.
- **Validación:** siempre en Form Requests. `authorize()` devuelve `true` porque el permiso ya lo valida el middleware.
  Limpia los textos en `prepareForValidation()` con el trait `NormalizaTextos` y escribe los mensajes en español
  (`messages()` y `attributes()`).
- **Rutas:** todas las rutas con sesión van en el grupo `['auth', 'activo']` de `routes/web.php`.
- **Respuestas:** `Inertia::render('modulo/Pagina', [...])` para mostrar; para guardar,
  `Inertia::flash('success'|'error', 'texto')` seguido de `to_route(...)` o `back()`.
  **No** uses `->with('success')`: el layout lee `usePage().flash` (flash nativo de Inertia 3).
- **Etiquetas de permisos:** `App\Support\EtiquetasPermisos` da el título, la descripción del módulo y el texto de cada acción
  que muestran `roles` (`RolForm`) y `usuarios/Show`; al crear un permiso, agrega aquí su texto.
- **Permisos:** nombre `{modulo}.{accion}` (`ver`, `crear`, `editar`, `eliminar`, `desactivar` y otros especiales como
  `comprobantes.anular`). Todo permiso nuevo va en la constante `PERMISOS` de `RolesPermisosSeeder`; el seeder
  borra los que ya no están en la lista (y a un CONTADOR que ya existe solo le agrega los nuevos, sin pisar lo que se cambió en Roles), así que renombrar uno se aplica con
  `php artisan db:seed --class=RolesPermisosSeeder` (sin `migrate:fresh`). Los módulos o permisos solo para el
  administrador van en `MODULOS_SOLO_ADMINISTRADOR` / `PERMISOS_SOLO_ADMINISTRADOR`.
- **Reportes:** todos en papel **carta** (`PlanCuentasExportador::PAPEL`); la orientación es de cada reporte (comprobante
  vertical, plan de cuentas horizontal).
- **Dinero:** columnas `decimal(15,2)` y cast `decimal:2`. Nunca `float`.
- **Contabilidad:** partida doble (debe = haber); la cabecera y el detalle se guardan en `DB::transaction`;
  los asientos aprobados se anulan, no se borran; las llaves foráneas contables usan `restrictOnDelete()` (sin excepciones).
- **Sin datos repetidos entre tablas:** si un dato ya está en la tabla relacionada, se lee de ella. Excepciones justificadas:
  `comprobantes.gestion` y `mes` (índice único del número), `plan_cuentas.nivel` y `acepta_movimiento` (los mantiene el controlador).
- **Migraciones:** **no** crees migraciones para alterar una tabla que ya existe: cambia la migración que la crea y vuelve a migrar
  (`php artisan migrate:fresh --seed`, que **borra todos los datos**: pide permiso y revisa antes si hay datos que no vuelvan con los seeders).
  Una migración nueva solo se crea para una tabla nueva.
- Formatea con `./vendor/bin/pint` antes de terminar.

### Frontend (Vue)
- `<script setup>` en JavaScript. Imports con el alias `@` → `resources/js`.
- Las páginas usan `<AppLayout titulo="..." subtitulo="...">` (o `GuestLayout` si no hay sesión). El layout
  pinta el título; los botones del encabezado van en `<template #acciones>`.
- Reutiliza los componentes de `components/ui/` antes de crear otros:
  `CampoFormulario` (fieldset + etiqueta + error + `ayuda`, que es una **prop**, no un slot), `CampoPassword`
  (contraseña con botón de ojo), `CampoBusqueda` (búsqueda con espera de 400 ms), `EncabezadoPagina`,
  `ModalConfirmacion` (vía `useConfirmacion().confirmar({...})`, **no** uses `window.confirm`; con `botones: [{ texto, valor, tipo }]` ofrece varias respuestas y devuelve el `valor` elegido), `MensajesFlash`,
  `SelectorTema`, `Logo`, `EnConstruccion`, `Paginacion` (de un `paginate()` de Laravel, con selector 20/30/50), `BotonExportar`
  (descarga CSV/Excel/PDF desde una ruta `{formato}`) y `CampoAutocompletar` (texto con sugerencias que guarda el id;
  filtra sin tildes, flechas/Enter/Esc).
- Montos de dinero en Vue: `@/utils/montos` (`aCentavos` con BigInt, `mostrarMonto`, `filtrarMonto`); nunca `parseFloat`.
- Colores: usa siempre los colores semánticos de daisyUI (`primary`, `base-100/200/300`, `base-content`,
  `success`, `error`...), nunca hex ni colores fijos de Tailwind (`bg-blue-600`): así funcionan en los dos temas.
  Tipografía del sistema, 14 px de base (definida en `app.css`).
- Para los formularios usa `useForm()` de `@inertiajs/vue3`; los errores llegan en `form.errors.campo`.
  Los formularios compartidos por Create/Edit van en `components/<modulo>/<Nombre>Form.vue` y reciben `form`.
- Los campos de texto filtran en vivo los caracteres no permitidos (ver `PersonalForm`, `EntidadForm`); es solo
  ayuda: el Form Request vuelve a validar.
- Las URLs siempre con `route('nombre.ruta', params)` de Ziggy; nunca escribas `/cuentas` a mano.
- Para la UI usa clases de **daisyUI 5** (`btn`, `card`, `table`, `fieldset`, `input`, `select`, `badge`,
  `menu-active`...) y utilidades de Tailwind. No agregues otra librería de componentes.
- Íconos: solo `lucide-vue-next` (`import { Plus } from 'lucide-vue-next'`, tamaño con `class="size-4"`).
- Para mostrar u ocultar según el permiso: `const { can } = usePermission()` y `v-if="can('cuentas.crear')"`.
  Es solo visual: el backend siempre debe validar.
- Los módulos nuevos se agregan a su grupo en `resources/js/menu.js`. Un ítem solo aparece si su ruta
  existe, el usuario tiene el permiso y, si el ítem indica `rol`, ese rol; un grupo sin ítems visibles se oculta.
- El tema (claro/oscuro) y el menú colapsado se guardan en `localStorage` (`tema`, `menuAbierto`).

### Nombres de variables
- Toda variable propia lleva el prefijo **`cf3j_`** seguido de un nombre descriptivo en camelCase:
  `$cf3j_cuentaPadre`, `$cf3j_peticion`, `cf3j_form`, `cf3j_props`, `(cf3j_cuenta) => ...`, `v-for="cf3j_rol in roles"`.
  Vale para PHP, Vue/JS, pruebas, seeders, migraciones y las vistas Blade del PDF. Nada de nombres cortos (`$q`, `c`, `$i`).
- **No** llevan el prefijo (cambiarlos rompe el sistema o la API entre capas):
  - Parámetros de acción enlazados a la ruta por su nombre: `Cuenta $cuenta`, `Personal $personal`, `Entidad $entidad`,
    `Usuario $usuario`, `Role $rol` y `string $formato` en los controladores (Laravel busca `{cuenta}` por el nombre).
  - Propiedades y constantes de clase (`$rootView`, `$model`, `static::$password`, `MAX_NOMBRE`), métodos, funciones
    (`const guardar = () => ...`, `can`, `confirmar`) y clases.
  - Columnas, campos de formulario y claves de arreglos u objetos: `['cuentas' => $cf3j_cuentas]`, `useForm({ email: '' })`,
    props y emits de Vue, `route('x', { padre: cf3j_cuenta.id })`. Si se desestructura, se renombra la variable y se
    conserva la clave: `const { esOscuro: cf3j_esOscuro } = useTema()`, `return { estado: cf3j_estado }`.
  - Variables que pone el framework: `$this`, `$errors`, `$loop`, `$slots`. En Blade del PDF, las claves de
    `loadView()` **sí** llevan el prefijo (`'cf3j_filas' => ...`), porque son las variables de la vista.
  - Los textos visibles y las claves de `localStorage` (`'menuAbierto'`, `'tema'`) no cambian.

### Comentarios
- Comenta el código con comentarios breves de **una sola línea**: `// descripción breve` (en español).
- Sin etiquetas como `[CONFIG]` o `[EJEMPLO]` y sin bloques `/** ... */` de varias líneas.
- En Vue, el comentario que describe el archivo va como primera línea de `<script setup>`.
- Donde `//` no es válido se usa el equivalente de una línea: `/* ... */` en CSS y `{{-- ... --}}` en Blade.

## Receta: nuevo módulo

1. `php artisan make:model Nombre -m -c -r -R` (y `-f` si necesitas fábrica para las pruebas)
2. Escribe la migración → el modelo (`#[Table]`, `#[Fillable]`, `casts()`, relaciones, constantes de tipos)
3. Las reglas en `StoreNombreRequest` (con `NormalizaTextos`) y `UpdateNombreRequest extends StoreNombreRequest`
4. El controlador con `HasMiddleware` y `Inertia::render('nombres/Index', ...)`
5. `Route::resource('nombres', NombreController::class)` dentro del grupo `['auth', 'activo']` de `routes/web.php`.
   Si el plural en español no es "palabra + s", fija el parámetro:
   `->parameters(['proveedores' => 'proveedor'])` (si no, Laravel lo llamaría `{proveedore}`).
   Corrige también el nombre de la tabla en la migración generada (`proveedors` → `proveedores`).
6. Los permisos en `RolesPermisosSeeder` (y `php artisan db:seed --class=RolesPermisosSeeder` con permiso del usuario)
7. Las páginas en `resources/js/pages/nombres/` y los componentes en `resources/js/components/nombres/`
8. El ítem en `resources/js/menu.js`
9. Las pruebas en `tests/Feature/NombresTest.php`
10. El diccionario de datos (`../DiccionarioDeDatos.md`) y avisar de los manuales

Referencias: `EntidadController` + `pages/entidades/*` (CRUD simple con estado, filtros y ficha) y
`CuentaController` + `pages/cuentas/*` (árbol, transacciones, exportación).

## Pruebas

- Una prueba por módulo en `tests/Feature/`: `ConfiguracionInicialTest`, `LoginTest`, `PlanCuentasTest`,
  `EntidadesTest`, `PersonalTest`, `UsuariosTest`, `RolesTest`, `RolesUsuariosTest` (seeders), `ComprobantesTest`
  (usa `travelTo()` para fijar la fecha), `EscaneadosTest`, `GestionesTest` (cierre manual, automático al iniciar sesión y reapertura, con `travelTo()`), `DocumentosIdentidadTest` y `DocumentosGeneralesTest` (`Storage::fake()` y `UploadedFile::fake()`),
  `SeguimientoTest` (también usa `Storage::fake()`), `CotizacionesTest` (`Http::fake()`; `TestCase` impide que una prueba salga a internet), `ReportesTest` (Libro Diario), `LibroMayorTest`, `SumasYSaldosTest`, `BalanceGeneralTest` (y la base `SaldosCuentas`), `EstadoResultadosTest`, `EvolucionPatrimonioTest`, `FlujoEfectivoTest`, `ArchivoSiatTest`, `PaginacionTest`, `EstadoCuentaTest` (deudas, cobros, reporte y cuentas elegidas), `SeguridadTest` (cabeceras, accesos, peticiones mal formadas, disco que falla, cambios simultáneos, pantallas antiguas y consultas repetidas) y `AvisosTest`
  (nombres, cheques y personas repetidas); `tests/Unit/MontosTest` prueba los centavos y el literal.
- Usan SQLite en memoria (`RefreshDatabase`); no tocan MariaDB. Para ir rápido, siembra solo
  `RolesPermisosSeeder` y `UsuariosSeeder`; `DatabaseSeeder` completo (459 cuentas) solo donde haga falta.
- No uses ids fijos (`route('x', 2)`) y, si partes la suite en grupos paralelos, deja juntas las pruebas con `Storage::fake()`:
  comparten carpeta.
- Fábricas: `Usuario::factory()` (crea su registro de personal; contraseña `password1`), `Personal::factory()->inactivo()`,
  `Entidad::factory()->persona()->otro()->inactiva()`.
- Inertia 3 guarda los errores de validación en la sesión como arreglo: usa `assertSessionHasErrors([...])`,
  no `session('errors')->first()`.
- Para revisar páginas: `->assertInertia(fn (Assert $page) => $page->component('modulo/Pagina')->where(...))`.

## Comandos

```bash
composer run dev          # servidor + Vite + cola + logs
php artisan test          # pruebas (SQLite en memoria, no necesitan MariaDB)
./vendor/bin/pint         # formato PHP
npm run build             # compilar frontend
php artisan route:list --except-vendor
php artisan permission:cache-reset
php artisan db:seed --class=RolesPermisosSeeder   # aplicar cambios de permisos sin borrar datos
php artisan personas:repetidas                    # CI repetidos entre Personal y Entidades (solo consulta)
composer audit && npm audit                       # fallos de seguridad conocidos en las dependencias
```

## Problemas conocidos

| Síntoma | Causa | Solución |
|---|---|---|
| 403 después de agregar un permiso | Caché de Spatie | `php artisan permission:cache-reset` |
| La página queda en blanco o carga recursos de `localhost:5173` | Quedó `public/hot` de un `npm run dev` cerrado | Borrar `public/hot` o levantar `npm run dev` |
| Un cambio en Vue no se ve | Falta compilar | `npm run build` (o `npm run dev` en desarrollo) |
| El PDF agota la memoria | DomPDF con fuentes TTF | Usar fuentes base (Helvetica/Courier) y `ini_set('memory_limit', '512M')`, como `PlanCuentasExportador::pdf()` |
| `DB_CONNECTION=sqlite php artisan serve` usa igual MariaDB | `artisan serve` descarta las variables de entorno si hay `.env` | Agregar `--no-reload` o usar `php -S`, y comprobar la base antes de entrar |
| MariaDB responde «1020 Record has changed since last read» | Se leyó una tabla antes de bloquear la fila en la transacción | Bloquear primero, como `Gestion::conBloqueo()` |
| `route('x')` falla en Vue | La ruta no existe o está en caché | `php artisan route:clear` y revisar el nombre en `route:list` |
| Mensajes de validación en inglés | Falta la traducción o el atributo | `lang/es/validation.php` y `attributes()` del Form Request |

## Reglas para agentes

- **No** ejecutes `migrate`, `migrate:fresh`, `db:seed` ni comandos que modifiquen la base de datos del
  usuario sin pedir permiso: el usuario administra MariaDB manualmente y levanta el servicio solo cuando programa.
- **No** levantes el servidor (`composer run dev`, `php artisan serve`) sin permiso; si hace falta (capturas,
  pruebas manuales), usa una base SQLite temporal aparte y apágalo al terminar.
- **No** modifiques ni muestres las credenciales del `.env`.
- **No** hagas commit ni push sin que te lo pidan.
- Verifica tus cambios con `php artisan test`, `npm run build` y `./vendor/bin/pint --test`.
- Si un requisito funcional no está claro, pregunta: el usuario tiene las especificaciones (esquema de BD,
  módulos y sus características) y se analizarán junto con él.

## Datos de desarrollo

Después de `php artisan migrate:fresh --seed`:
- `admin@campoferial3dejulio.com` / `admin123` → rol **SUPER ADMINISTRADOR** (los 63 permisos, `Gate::before` y el módulo Roles).
- `contador@campoferial3dejulio.com` / `contador123` → rol **CONTADOR** (50 permisos: todo menos usuarios,
  personal, seguimiento y `plan_cuentas.eliminar`; tampoco entra a Roles).
- Los usuarios iniciales y su personal están en la constante `USUARIOS` de `UsuariosSeeder` (contraseñas solo
  para desarrollo).
- Los nombres de los roles están en `Usuario::ROL_SUPER_ADMINISTRADOR` / `Usuario::ROL_CONTADOR`
  (y en `ROL_SUPER_ADMINISTRADOR` de `composables/usePermission.js`).

## Pendientes conocidos

- Comprobantes: el formato final del PDF según el cliente.
- No hay «Cambiar mi contraseña»: la restablece el administrador (decisión de la Auditoría 4).
- `UsuariosSeeder` reinicia contraseñas si se vuelve a ejecutar (Auditoría 2, hallazgo 4: diferido por el usuario).
- Manuales `.odt` (versión 1.4): falta describir comprobantes, gestiones, cotizaciones, documentos y reportes, y cambiar «Empleados» por «Personal». El Seguimiento ya está, con su
  nombre anterior («Auditoría»)
  (sus capturas: `../CF3J/fuentes/capturar_auditoria.sh`).
- `../CF3J/fuentes/tomar_capturas.sh`: `demo_datos.php` todavía usa el modelo `Empleado`, que ya no existe.
- Contenido del dashboard y el resto de módulos.
