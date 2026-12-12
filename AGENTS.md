# AGENTS.md — Sistema Contable "Campo Ferial 3 de Julio"

Guía para agentes de IA (y personas) que trabajen en este repositorio. Léela completa antes de hacer cambios.

## Qué es este proyecto

Sistema contable web para la empresa **Campo Ferial 3 de Julio**. Es un proyecto de grado.
Está en etapa inicial: la configuración base está lista, pero **los requisitos funcionales y el esquema
de base de datos definitivo aún no se han trasladado al código**. El módulo "Plan de Cuentas" que existe
es solo un **ejemplo** del patrón a seguir.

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
app/Http/Middleware/HandleInertiaRequests.php   Props compartidas (auth.user + roles + permissions)
app/Models/                    Modelos Eloquent
app/Providers/AppServiceProvider.php            Gate::before → el rol Administrador puede todo
bootstrap/app.php              Registro de middleware (Inertia) y alias de Spatie
routes/web.php                 Todas las rutas (no hay routes/api.php)
database/migrations/           Migraciones
database/seeders/              RolesPermisosSeeder (roles/permisos) y DatabaseSeeder (admin)
resources/views/app.blade.php  ÚNICA vista Blade (plantilla raíz de Inertia)
resources/css/app.css          Tailwind + daisyUI + tema "campoferial"
resources/js/app.js            createInertiaApp + ZiggyVue
resources/js/pages/            Páginas (lo que renderiza Inertia::render) — solo páginas aquí
resources/js/layouts/          AppLayout.vue (menú + flash), GuestLayout.vue (login)
resources/js/components/       Componentes reutilizables (components/<modulo>/ para los de un módulo)
resources/js/composables/      usePermission.js (can, hasRole)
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
- **Respuestas:** `Inertia::render('modulo/Pagina', [...])` para mostrar; para guardar,
  `Inertia::flash('success'|'error', 'texto')` seguido de `to_route(...)` o `back()`.
  **No** uses `->with('success')`: el layout lee `usePage().flash` (flash nativo de Inertia 3).
- **Permisos:** nombre `{modulo}.{accion}` (`ver`, `crear`, `editar`, `eliminar` y otros especiales como
  `asientos.aprobar`). Todo permiso nuevo va en `RolesPermisosSeeder`.
- **Dinero:** columnas `decimal(15,2)` y cast `decimal:2`. Nunca `float`.
- **Contabilidad:** partida doble (debe = haber); la cabecera y el detalle se guardan en `DB::transaction`;
  los asientos aprobados se anulan, no se borran; las llaves foráneas contables usan `restrictOnDelete()`.
- Formatea con `./vendor/bin/pint` antes de terminar.

### Frontend (Vue)
- `<script setup>` en JavaScript. Imports con el alias `@` → `resources/js`.
- Las páginas usan `<AppLayout titulo="...">` (o `GuestLayout` si no hay sesión).
- Para los formularios usa `useForm()` de `@inertiajs/vue3`; los errores llegan en `form.errors.campo`.
- Las URLs siempre con `route('nombre.ruta', params)` de Ziggy; nunca escribas `/cuentas` a mano.
- Para la UI usa clases de **daisyUI 5** (`btn`, `card`, `table`, `fieldset`, `input`, `select`, `badge`,
  `menu-active`...) y utilidades de Tailwind. No agregues otra librería de componentes.
- Íconos: solo `lucide-vue-next` (`import { Plus } from 'lucide-vue-next'`, tamaño con `class="size-4"`).
- Para mostrar u ocultar según el permiso: `const { can } = usePermission()` y `v-if="can('cuentas.crear')"`.
  Es solo visual: el backend siempre debe validar.
- Los módulos nuevos se agregan al arreglo `menu` de `resources/js/layouts/AppLayout.vue`. Un ítem
  solo aparece si su ruta existe y el usuario tiene el permiso.

### Comentarios de configuración
Los archivos tocados durante la configuración llevan un comentario de una línea con `[CONFIG]`
(configuración base) o `[EJEMPLO]` (módulo de ejemplo Plan de Cuentas). Respeta esas marcas.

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
8. El ítem en el `menu` de `AppLayout.vue`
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

Después de `php artisan migrate --seed` (el usuario lo ejecuta):
- Usuario `admin@campoferial.test` / `password` con el rol Administrador.
- Roles: Administrador, Contador, Auxiliar contable, Consulta.
