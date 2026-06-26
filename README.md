# Sistem Pengelolaan Sewa Properti / Kontrakan

A web-based property rental management system built with PHP and MySQL.

## Features

- Multi-role authentication (Manajer, Pemilik, Penyewa, Teknisi)
- Property and contract management
- Tenant billing management
- Complaint and maintenance request system
- Technician task management

## Tech Stack

- **Language:** PHP
- **Database:** MySQL
- **Frontend:** HTML, CSS, JavaScript
- **Local Server:** XAMPP

## Project Structure
tapi aku belum bikin readme nya
06.13

Betul, README dulu sebelum push. Buat file README.md di folder utama KONTRAKAN, lalu isi dengan ini:
markdown

# Sistem Pengelolaan Sewa Properti / Kontrakan

A web-based property rental management system built with PHP and MySQL.

## Features

- Multi-role authentication (Manajer, Pemilik, Penyewa, Teknisi)
- Property and contract management
- Tenant billing management
- Complaint and maintenance request system
- Technician task management

## Tech Stack

- **Language:** PHP
- **Database:** MySQL
- **Frontend:** HTML, CSS, JavaScript
- **Local Server:** XAMPP

## Project Structure

kontrakan/
├── assets/ # CSS and JavaScript files
├── auth/ # Login and logout
├── config/ # Database configuration
├── includes/ # Reusable components (header, footer, sidebar)
├── pages/ # Pages per role
│ ├── manajer/ # Manager dashboard
│ ├── pemilik/ # Owner dashboard
│ ├── penyewa/ # Tenant dashboard
│ └── teknisi/ # Technician dashboard
└── index.php # Entry point

## Setup

1. Clone this repository : git clone https://github.com/sanne63/property-management.git
2. Copy `config/db_example.php` to `config/db.php`
3. Fill in your database credentials in `config/db.php`
4. Import the database schema (SQL file coming soon)
5. Run with XAMPP and open `localhost/kontrakan`

## Author

Moch. Ikhsan Abdillah  
[GitHub](https://github.com/sanne63) | [LinkedIn](https://linkedin.com/in/moch-ikhsan-abdillah)
