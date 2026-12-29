# Sistema Contable — Campo Ferial 3 de Julio

Sistema contable web desarrollado como proyecto de grado para la empresa **Campo Ferial 3 de Julio**.

**Stack:** Laravel 13 · Inertia.js 3 · Vue 3 · Tailwind CSS 4 · daisyUI 5 · Lucide Icons · Ziggy ·
Spatie Laravel Permission · MariaDB/MySQL · Pest

---

## Requisitos

| Herramienta | Versión mínima | Comprobar con |
|---|---|---|
| PHP | 8.3 (con `pdo_mysql`, `mbstring`, `bcmath`, `intl`, `zip`) | `php -v` y `php -m` |
| Composer | 2.x | `composer --version` |
| Node.js | 20.19 o 22.12+ | `node -v` |
| npm | 10+ | `npm -v` |
| MariaDB / MySQL | MariaDB 10.6+ / MySQL 8+ | `mariadb --version` |
| Git | — | `git --version` |

> En Linux, una forma rápida de tener PHP y Composer es [php.new](https://php.new). Node se puede
> instalar con [nvm](https://github.com/nvm-sh/nvm).

---

## Instalación

### 1. Clonar el repositorio

```bash
git clone https://github.com/Edwin-Choque-Lopez/sis_conta_cf3j.git
cd sis_conta_cf3j
```

### 2. Instalar las dependencias

```bash
composer install      # dependencias PHP (carpeta vendor/)
npm install           # dependencias JavaScript (carpeta node_modules/)
```

### 3. Crear el archivo de entorno

```bash
cp .env.example .env
php artisan key:generate
```

### 4. Preparar la base de datos

Inicia el servicio de base de datos (en Linux: `sudo systemctl start mariadb`) y crea la base y un usuario:

```sql
CREATE DATABASE campo_ferial_contable CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'campoferial'@'localhost' IDENTIFIED BY 'tu_clave';
GRANT ALL PRIVILEGES ON campo_ferial_contable.* TO 'campoferial'@'localhost';
FLUSH PRIVILEGES;
```

Configura la conexión en `.env`:

```dotenv
DB_CONNECTION=mariadb        # o mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=campo_ferial_contable
DB_USERNAME=campoferial
DB_PASSWORD=tu_clave
```

Revisa también `APP_TIMEZONE` (por defecto `America/La_Paz`).

### 5. Crear las tablas y los datos iniciales

```bash
php artisan migrate --seed
```

Esto crea las tablas, los permisos, los roles SUPER ADMINISTRADOR y CONTADOR, el plan de cuentas inicial, datos de
ejemplo de personal y entidades, y estos usuarios:

| Correo | Contraseña | Rol |
|---|---|---|
| `admin@campoferial3dejulio.com` | `admin123` | SUPER ADMINISTRADOR |
| `contador@campoferial3dejulio.com` | `contador123` | CONTADOR |

> ⚠️ Estas contraseñas son solo para desarrollo: cámbialas en cualquier otro entorno.

### 6. Ejecutar en desarrollo

```bash
composer run dev
```

Abre <http://localhost:8000>. Este comando levanta a la vez el servidor de Laravel y Vite (que recompila
al guardar). Para levantarlos por separado:

```bash
php artisan serve    # terminal 1
npm run dev          # terminal 2
```

---

## Instalación segura (servidor definitivo)

1. En `.env`: `APP_ENV=production`, `APP_DEBUG=false` y `APP_URL` con la dirección real. Con `APP_DEBUG=true`, un error
   muestra rutas, consultas y configuración a cualquiera.
2. Usa HTTPS y agrega `SESSION_SECURE_COOKIE=true`. Sin HTTPS, la contraseña viaja sin cifrar y el navegador no puede
   cifrar las páginas guardadas en su historial.
3. Conecta con un usuario propio de MariaDB (paso 4), nunca con `root`.
4. El servidor web debe publicar solo la carpeta `public/`. Los PDF están en `storage/app/private` y salen por el sistema.
5. `upload_max_filesize` y `post_max_size` de PHP: al menos `11M`, para aceptar escaneados de 10 MB. El archivo se ve con `php --ini`;
   en desarrollo suelen venir en `2M` y `8M`. Los reportes largos piden solos hasta 1 GB de memoria y 180 s.
6. El administrador cambia las contraseñas iniciales, una distinta por persona, antes de cargar datos reales, y no vuelvas a ejecutar `UsuariosSeeder`: las reinicia.
7. Ejecuta `composer install --no-dev --optimize-autoloader`, `npm run build` y `php artisan optimize`.
8. Respalda cada día la base de datos **y** `storage/app/private`: uno sin el otro no sirve.
9. Cada mes ejecuta `composer audit` y `npm audit`. Los accesos quedan en `storage/logs/seguridad-AAAA-MM-DD.log`.

---

## Comandos útiles

| Comando | Descripción |
|---|---|
| `php artisan test` | Ejecuta las pruebas (usan SQLite en memoria) |
| `npm run build` | Compila el frontend para producción |
| `./vendor/bin/pint` | Formatea el código PHP |
| `php artisan route:list --except-vendor` | Lista las rutas del sistema |
| `php artisan migrate:fresh --seed` | Reconstruye la base de datos (⚠️ borra todos los datos) |
| `php artisan permission:cache-reset` | Limpia la caché de roles y permisos |
| `php artisan personas:repetidas` | Lista a las personas que están en Personal y en Entidades (solo consulta) |
| `composer audit` y `npm audit` | Buscan fallos de seguridad conocidos en las dependencias |
| `php artisan optimize:clear` | Limpia todas las cachés |

---

## Estructura principal

```
app/Http/Controllers/     Controladores (lógica de cada módulo)
app/Http/Requests/        Validaciones
app/Models/               Modelos Eloquent
routes/web.php            Rutas
database/migrations/      Estructura de la base de datos
database/seeders/         Datos iniciales (roles, permisos, usuarios, plan de cuentas)
resources/views/app.blade.php   Plantilla raíz (única vista Blade)
resources/js/pages/       Páginas Vue (una carpeta por módulo)
resources/js/layouts/     Layouts (menú lateral, login)
resources/js/components/  Componentes reutilizables
resources/css/app.css     Tailwind + daisyUI + tema "campoferial"
```

La guía para agentes de IA y las convenciones del código están en [`AGENTS.md`](AGENTS.md).

---

## Problemas frecuentes

| Error | Solución |
|---|---|
| `SQLSTATE[HY000] [2002] Connection refused` | El servicio de BD está apagado: `sudo systemctl start mariadb` |
| `Access denied for user 'root'` | Usa un usuario propio (paso 4), no `root` |
| `Vite manifest not found` | Ejecuta `npm run dev` o `npm run build` |
| `There is no permission named ...` | `php artisan db:seed --class=RolesPermisosSeeder` y `php artisan permission:cache-reset` |
| Cambios en `.env` sin efecto | `php artisan config:clear` |
