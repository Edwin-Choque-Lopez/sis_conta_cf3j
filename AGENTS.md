# AGENTS.md — Sistema Contable "Campo Ferial 3 de Julio"

Guía para agentes de IA (y personas) que trabajen en este repositorio. Léela completa antes de hacer cambios.

## Qué es este proyecto

Sistema contable web para la empresa **Campo Ferial 3 de Julio**. Es un proyecto de grado.
Está en etapa inicial: la configuración base está lista y el esquema de base de datos aprobado se está
trasladando al código módulo por módulo. El primer módulo real es el **Plan de Cuentas** (tabla
`plan_cuentas`), que además sirve de referencia del patrón a seguir.

### Reglas del Plan de Cuentas
- Hasta 7 niveles; cada cuenta de nivel N cuelga de una de nivel N-1. Las de **nivel 1 son fijas**
  (no se crean, editan, desactivan ni eliminan).
- El código lo genera el sistema: código del padre + correlativo (`Cuenta::DIGITOS_POR_NIVEL`:
  1, +2, +2, +2, +3, +3, +3). Código, nivel y padre no se editan.
- Solo las hojas aceptan movimiento (`acepta_movimiento` lo mantiene el controlador).
- Se elimina solo sin subcuentas ni movimientos; si no, se desactiva (en cascada).
- Se exporta completo en CSV (`;` + BOM UTF-8), Excel y PDF con `App\Exports\PlanCuentasExportador`
  (permiso `plan_cuentas.exportar`).
- Los datos iniciales salen de `database/seeders/data/plan_cuentas_2026.csv` (`PlanCuentasSeeder`).
- El nombre se guarda en mayúsculas, sin espacios sobrantes y no se repite entre cuentas hermanas.
- `Cuenta::tieneMovimientos()` está pendiente de conectar con `detalle_comprobantes`.

### Reglas de empleados, usuarios y roles
- `empleados` (personal) y `usuarios` (cuenta de acceso: `empleado_id` único, `email`, `password_hash`,
  `estado`). El modelo de autenticación es `App\Models\Usuario` (no hay `User` ni tabla `users`); la
  contraseña está en `password_hash` (`$authPasswordName`) y no hay "recordarme".
- Login solo si `usuarios.estado` **y** `empleados.estado` son `true` (`Usuario::puedeIniciarSesion()`,
  `Auth::attemptWhen`). El middleware `activo` (`VerificarUsuarioActivo`) cierra la sesión si se desactivan.
- Empleados y usuarios no se eliminan: se desactivan. Un solo rol por usuario (`syncRoles([$rol])`).
- Nadie se desactiva ni se cambia el rol a sí mismo; siempre queda un SUPER ADMINISTRADOR activo
  (`Usuario::esUltimoSuperAdministrador()`). El rol SUPER ADMINISTRADOR no se edita ni se elimina.
- Textos de personas: solo letras y espacios (`NormalizaTextos::SOLO_LETRAS`), nombres y apellidos máx. 35.
  CI: `NormalizaTextos::CI` (5–10 dígitos y complemento opcional `-1B`).
- Contraseñas: mínimo 8, letras y números, escritas dos veces (`confirmed`); en Vue con `CampoPassword`.
- Diccionario de datos (fuera del repositorio): `../DiccionarioDeDatos.md`.

- Idioma del dominio, de la interfaz y de los comentarios: **español**. Usa nombres en español para modelos,
  tablas, rutas, permisos y textos (`Cuenta`, `cuentas.index`, `asientos.crear`).
- Los nombres de los frameworks y las APIs se mantienen en inglés (`index`, `store`, `useForm`...).

## Stack

| Capa | Tecnología | Versión |
|---|---|---|
| Lenguaje backend | PHP | ^8.3 (en desarrollo, 8.5 vía Herd Lite) |
| Framework | Laravel | 13 |
| Puente backend ↔ frontend | Inertia.js (`inertiajs/inertia-laravel`, `@inertiajs/vue3`) | 3 |
| Frontend | Vue 3 (`<script setup>`, **JavaScript, no TypeScript**) | 3.5 |
| Estilos | Tailwind CSS 4 + daisyUI 5 | — |
| Íconos | `lucide-vue-next` | 1.x |
| Rutas en JS | Ziggy (`tightenco/ziggy`) | 2 |
| Roles y permisos | `spatie/laravel-permission` | 8 |
| Build | Vite 8 + `laravel-vite-plugin` | — |
| Base de datos | MariaDB (driver `mariadb`) | — |
| Pruebas | Pest (SQLite en memoria) | — |
| Traducciones | `laravel-lang/common` (dev), archivos en `lang/es` | — |
| Exportar Excel | `phpoffice/phpspreadsheet` | 5 |
| Exportar PDF | `barryvdh/laravel-dompdf` (vistas en `resources/views/pdf/`) | 3 |

**No hay** Vue Router, Pinia, Axios, API REST ni el *starter kit* oficial (no hay shadcn-vue).
**No agregues** ninguno de ellos sin que el usuario lo pida.

## Arquitectura en una frase

Laravel resuelve las rutas, la autorización, la validación y los datos. Cada controlador responde
con `Inertia::render('carpeta/Pagina', [props])`, e Inertia monta el componente Vue
`resources/js/pages/carpeta/Pagina.vue` con esas props. La navegación usa `<Link>` y `router` de
Inertia, nunca Vue Router.

## Mapa de carpetas

```
app/Http/Controllers/          Controladores (uno por módulo; Auth/ para login)
app/Http/Requests/             Form Requests de validación (Store*/Update*)
app/Http/Requests/Concerns/NormalizaTextos.php  Limpieza de textos y regex comunes (solo letras, CI, nombre de cuenta)
app/Http/Middleware/VerificarUsuarioActivo.php  Alias `activo`: cierra la sesión de cuentas desactivadas
app/Http/Middleware/HandleInertiaRequests.php   Props compartidas (auth.user + roles + permissions)
app/Models/                    Modelos Eloquent
app/Providers/AppServiceProvider.php            Gate::before → el rol SUPER ADMINISTRADOR puede todo
bootstrap/app.php              Registro de middleware (Inertia), alias de Spatie y `activo`
routes/web.php                 Todas las rutas (no hay routes/api.php)
database/migrations/           Migraciones
database/seeders/              RolesPermisosSeeder, UsuariosSeeder, PlanCuentasSeeder (los llama DatabaseSeeder)
resources/views/app.blade.php  Plantilla raíz de Inertia (única vista Blade de las páginas)
resources/views/pdf/           Vistas Blade solo para generar PDF con DomPDF
app/Exports/                   Exportadores (CSV, Excel, PDF) de cada listado
config/empresa.php             Nombre, NIT, ciudad y logo para reportes
resources/css/app.css          Tailwind + daisyUI + temas "campoferial" (claro) y "campoferial-oscuro" (azul)
resources/js/app.js            createInertiaApp + ZiggyVue
resources/js/menu.js           Menú lateral (grupos e ítems con ruta, ícono y permiso)
resources/js/pages/            Páginas (lo que renderiza Inertia::render) — solo páginas aquí
resources/js/layouts/          AppLayout.vue (menú lateral + cabecera + flash + modal), GuestLayout.vue (login)
resources/js/components/ui/    Componentes genéricos reutilizables (ver abajo)
resources/js/components/layout/ MenuLateral, BarraSuperior, MenuUsuario (los usa AppLayout)
resources/js/components/<modulo>/ Componentes propios de un módulo
resources/js/composables/      usePermission (can, hasRole), useTema, useConfirmacion
public/images/logo.png         Logo de la empresa (reemplazar el archivo para cambiarlo)
tests/Feature/                 Pruebas Pest
```

## Convenciones obligatorias

### Backend (PHP)
- **Modelos:** usa los atributos de Laravel 13: `#[Table('nombre_tabla')]` y `#[Fillable([...])]`.
  Indica **siempre** la tabla con `#[Table]`, porque Laravel pluraliza en inglés
  (`Proveedor` → `proveedors`). **No** actives `Pluralizer::useLanguage('spanish')`: rompe `User` → `useres`.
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
- **Validación:** siempre en Form Requests. `authorize()` devuelve `true` porque el permiso ya lo valida el middleware.
  Limpia los textos en `prepareForValidation()` con el trait `NormalizaTextos` y escribe los mensajes en español.
- **Rutas:** todas las rutas con sesión van en el grupo `['auth', 'activo']` de `routes/web.php`.
- **Respuestas:** `Inertia::render('modulo/Pagina', [...])` para mostrar; para guardar,
  `Inertia::flash('success'|'error', 'texto')` seguido de `to_route(...)` o `back()`.
  **No** uses `->with('success')`: el layout lee `usePage().flash` (flash nativo de Inertia 3).
- **Permisos:** nombre `{modulo}.{accion}` (`ver`, `crear`, `editar`, `eliminar` y otros especiales como
  `activos_fijos.dar_baja`). Todo permiso nuevo va en la constante `PERMISOS` de `RolesPermisosSeeder`.
- **Dinero:** columnas `decimal(15,2)` y cast `decimal:2`. Nunca `float`.
- **Contabilidad:** partida doble (debe = haber); la cabecera y el detalle se guardan en `DB::transaction`;
  los asientos aprobados se anulan, no se borran; las llaves foráneas contables usan `restrictOnDelete()`.
- Formatea con `./vendor/bin/pint` antes de terminar.

### Frontend (Vue)
- `<script setup>` en JavaScript. Imports con el alias `@` → `resources/js`.
- Las páginas usan `<AppLayout titulo="..." subtitulo="...">` (o `GuestLayout` si no hay sesión). El layout
  pinta el título; los botones del encabezado van en `<template #acciones>`.
- Reutiliza los componentes de `components/ui/` antes de crear otros:
  `CampoFormulario` (fieldset + etiqueta + error + ayuda), `CampoPassword` (contraseña con botón de ojo),
  `CampoBusqueda` (búsqueda con espera de 400 ms), `EncabezadoPagina`, `ModalConfirmacion` (vía
  `useConfirmacion().confirmar({...})`, **no** uses `window.confirm`), `MensajesFlash`, `SelectorTema`,
  `Logo`, `EnConstruccion`, `Paginacion` (de un `paginate()` de Laravel) y `BotonExportar` (descarga CSV/Excel/PDF desde una ruta `{formato}`).
- Colores: usa siempre los colores semánticos de daisyUI (`primary`, `base-100/200/300`, `base-content`,
  `success`, `error`...), nunca hex ni colores fijos de Tailwind (`bg-blue-600`): así funcionan en los dos temas.
  Tipografía del sistema, 14 px de base (definida en `app.css`).
- Para los formularios usa `useForm()` de `@inertiajs/vue3`; los errores llegan en `form.errors.campo`.
- Las URLs siempre con `route('nombre.ruta', params)` de Ziggy; nunca escribas `/cuentas` a mano.
- Para la UI usa clases de **daisyUI 5** (`btn`, `card`, `table`, `fieldset`, `input`, `select`, `badge`,
  `menu-active`...) y utilidades de Tailwind. No agregues otra librería de componentes.
- Íconos: solo `lucide-vue-next` (`import { Plus } from 'lucide-vue-next'`, tamaño con `class="size-4"`).
- Para mostrar u ocultar según el permiso: `const { can } = usePermission()` y `v-if="can('cuentas.crear')"`.
  Es solo visual: el backend siempre debe validar.
- Los módulos nuevos se agregan a su grupo en `resources/js/menu.js`. Un ítem solo aparece si su ruta
  existe y el usuario tiene el permiso; un grupo sin ítems visibles se oculta.

### Comentarios
- Comenta el código con comentarios breves de **una sola línea**: `// descripción breve` (en español).
- Sin etiquetas como `[CONFIG]` o `[EJEMPLO]` y sin bloques `/** ... */` de varias líneas.
- En Vue, el comentario que describe el archivo va como primera línea de `<script setup>`.
- Donde `//` no es válido se usa el equivalente de una línea: `/* ... */` en CSS y `{{-- ... --}}` en Blade.

## Receta: nuevo módulo

1. `php artisan make:model Nombre -m -c -r -R`
2. Escribe la migración → el modelo (`#[Table]`, `#[Fillable]`, `casts()`, relaciones)
3. Las reglas en `StoreNombreRequest` / `UpdateNombreRequest`
4. El controlador con `HasMiddleware` y `Inertia::render('nombres/Index', ...)`
5. `Route::resource('nombres', NombreController::class)` dentro del grupo `auth` de `routes/web.php`.
   Si el plural en español no es "palabra + s", fija el parámetro:
   `->parameters(['proveedores' => 'proveedor'])` (si no, Laravel lo llamaría `{proveedore}`).
   Corrige también el nombre de la tabla en la migración generada (`proveedors` → `proveedores`).
6. Los permisos en `RolesPermisosSeeder`
7. Las páginas en `resources/js/pages/nombres/` y los componentes en `resources/js/components/nombres/`
8. El ítem en `resources/js/menu.js`
9. Las pruebas en `tests/Feature/`

Referencia completa: `CuentaController`, `pages/cuentas/*`, `components/cuentas/CuentaForm.vue`.

## Comandos

```bash
composer run dev          # servidor + Vite + cola + logs
php artisan test          # pruebas (SQLite en memoria, no necesitan MariaDB)
./vendor/bin/pint         # formato PHP
npm run build             # compilar frontend
php artisan route:list --except-vendor
php artisan permission:cache-reset
```

## Reglas para agentes

- **No** ejecutes `migrate`, `migrate:fresh`, `db:seed` ni comandos que modifiquen la base de datos del
  usuario sin pedir permiso: el usuario administra MariaDB manualmente y levanta el servicio solo cuando programa.
- **No** modifiques las credenciales `DB_*` del `.env`.
- **No** hagas commit ni push sin que te lo pidan.
- Verifica tus cambios con `php artisan test`, `npm run build` y `./vendor/bin/pint --test`.
- Si un requisito funcional no está claro, pregunta: el usuario tiene las especificaciones (esquema de BD,
  módulos y sus características) y se analizarán junto con él.

## Datos de desarrollo

Después de `php artisan migrate:fresh --seed`:
- `admin@campoferial3dejulio.com` / `admin123` → rol **SUPER ADMINISTRADOR** (los 64 permisos y `Gate::before`).
- `contador@campoferial3dejulio.com` / `contador123` → rol **CONTADOR** (47 permisos: todo menos usuarios,
  roles, empleados, auditoría y `plan_cuentas.eliminar`).
- Los usuarios iniciales y sus empleados están en la constante `USUARIOS` de `UsuariosSeeder` (contraseñas solo
  para desarrollo).
- Los nombres de los roles están en `Usuario::ROL_SUPER_ADMINISTRADOR` / `Usuario::ROL_CONTADOR`.
- En las pruebas usa `Usuario::factory()` (crea también su empleado; contraseña `password1`) y `Empleado::factory()`.
