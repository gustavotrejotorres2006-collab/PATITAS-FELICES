# Patitas Felices

Sistema web de gestión para una clínica veterinaria: propietarios y mascotas, agenda, expediente clínico, quirófano y hospitalización, inventario, caja y ventas, y un portal para propietarios con citas y tienda en línea.

Sitio: <https://clinicaveterinaria.uptex.com.mx>

## Tecnologías

PHP 8.4, Laravel 13, Blade, Tailwind CSS 4, Alpine.js, Vite, MariaDB (producción), SQLite (desarrollo y pruebas), Pest.

## Perfiles

| Perfil | Funciones principales |
|---|---|
| Propietario | Cuenta y formas de entrar, mascotas, citas en línea, tienda, pedidos y asistente de preguntas frecuentes |
| Recepción | Clientes, agenda, caja, ventas y pedidos |
| Veterinario | Atenciones, expedientes, cirugías y hospitalización |
| Administrador | Lo de recepción, inventario, catálogos, personal y reportes |

## Puesta en marcha

```powershell
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
php artisan serve
```

## Documentación

- [Manual de usuario](Docs/MANUAL_DE_USUARIO.md)
- [Manual técnico](Docs/MANUAL_TECNICO.md)
- [Guía de estilos](Docs/README.md)
- [Memoria del proyecto (LaTeX)](Docs/plantilla_Memoria_6To/tesis.tex)

## Pruebas

```powershell
php artisan test --compact
```

Cada publicación ejecuta la suite completa y solo se despliega si pasa.

## Autores

Karina Rubi Ramírez Barajas, Alexandra Sarahi Rodríguez Ortiz y Gustavo Trejo Torres. Universidad Politécnica de Texcoco.
