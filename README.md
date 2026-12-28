# eHishab CRM

POS sales, installation tracking, device challan, and engineer management CRM built with **Laravel 13**.

![PHP_8.2+](https://img.shields.io/badge/PHP_8.2+-18181b?style=flat-square) ![Laravel_13](https://img.shields.io/badge/Laravel_13-18181b?style=flat-square) ![Tailwind_CSS](https://img.shields.io/badge/Tailwind_CSS-18181b?style=flat-square) ![Vite](https://img.shields.io/badge/Vite-18181b?style=flat-square)

---

## Tech Stack

- **PHP 8.2+** & **Laravel 13**
- **Tailwind CSS** & **Vite**
- **MySQL / PostgreSQL**

## Local Setup

```bash
git clone https://github.com/nur949/ehishab-crm.git
cd ehishab-crm
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install && npm run build
php artisan serve
```

## Author

**Nur Jamal Babu** — [GitHub (@nur949)](https://github.com/nur949)
