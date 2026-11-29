# Indo Japan Horologicals — Official Website

Production URL: https://www.indojapan.in

## Structure

- `index.html` — Full website (6 pages in one SPA-style HTML file)
- `upload.php` — PHP admin backend (file uploads, datasheets, tenants, customers)
- `config.php.example` — Credentials template (copy to `config.php` on server)
- `.htaccess` — Apache rewrite rules
- `data/` — JSON data files (managed on server)
- `assets/` — Uploaded assets (datasheets, property images, tenant logos, etc.)

## Pages

1. **Home** — Company overview, two divisions, customer logos
2. **Indo Japan LED** — LED products, certifications, customers
3. **Indo Japan Holdings** — Commercial rental properties
4. **About** — Company history and timeline
5. **Contact** — Contact form, addresses, maps
6. **Datasheets** — Technical product datasheets (PDF downloads)

## Setup

1. Copy `config.php.example` to `config.php` and set admin credentials
2. Upload all files to HostGator `public_html/`
3. Ensure `data/` and `assets/` directories are writable by PHP

## Important

- `config.php` contains credentials and must NEVER be committed to Git
- Email hosting (MX records) must not be touched during deployment
