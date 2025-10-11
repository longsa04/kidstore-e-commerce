# KidStore E-commerce

A full-stack online store and admin toolkit designed for children's apparel retailers.  
Built with native **PHP**, **MySQL**, **vanilla JavaScript**, and **Stripe integration**, this project shows how a custom storefront and admin console can share business logic while staying lightweight.

---

## Overview

KidStore E-commerce includes the following main parts:

### Storefront (PHP templates + JavaScript)
Dynamic catalog pages, product listings, and customer shopping flows built with reusable templates and modern client-side interactivity.

### Admin Dashboard (PHP)
A secure control panel for managing products, orders, and customer data. Includes authentication and role-based access control.

### Payments (Stripe API)
Implements Stripe Checkout and Payment Intent APIs for secure transactions, webhook validation, and smooth payment experiences.

### Database (MySQL)
A seeded schema (`kidstore.sql`) containing products, categories, customers, carts, orders, and supporting tables for quick testing and setup.

### Testing (PHPUnit)
Feature and unit tests ensure reliability across checkout, authentication, and backend functionality.

---

## Features

### 1. Storefront Shopping Journey
- Fully responsive pages for home, shop, product detail, and cart.
- Clear and consistent design for easy browsing and purchasing.
- Smooth navigation across all pages with dynamic content loading.

### 2. Persistent Cart and Checkout
- Cart data persists across sessions for signed-in users.  
- AJAX-powered cart updates and checkout validation.  
- Shipping, address, and order review pages keep buyers informed.

### 3. Stripe Payments Integration
- Supports both **Stripe Checkout** and **Payment Intent** flows.  
- Webhook processing for order confirmation and error handling.  
- Ensures secure payment without storing card data locally.

### 4. Catalog and Content Management
- Admins can add, update, or remove products and categories.  
- Manage pricing, stock, and product details in real time.  
- Supports image uploads and dynamic product publishing.

### 5. Order and Customer Operations
- Centralized dashboard for tracking new and completed orders.  
- Manage customer profiles, purchase history, and refunds.  
- Status-based filtering for efficient order management.

### 6. Configuration and Infrastructure Helpers
- Centralized environment setup for database, mail, and Stripe credentials.  
- Shared helpers for authentication, routing, and UI components.  
- Easy to extend and deploy on any PHP-compatible hosting.

## Project Structure

<details>
<summary><strong>Click to expand the full directory layout</strong></summary>

KidStore/
├── backend/                         # Admin dashboard (secure area)
│   ├── api/                         # REST endpoints for admin operations
│   ├── assets/                      # Admin CSS, JS, and media files
│   ├── auth/                        # Login controllers, session guards
│   ├── includes/                    # Shared utilities, templates, and partials
│   └── pages/                       # Admin views (products, orders, users, etc.)
│
├── config/                          # App configuration (DB, Stripe, environment)
│
├── frontend/                        # Storefront for customers
│   ├── actions/                     # Cart, checkout, Stripe session, and webhooks
│   ├── assets/                      # Public CSS, JS, and media
│   └── pages/                       # Store pages (home, shop, product, cart, checkout)
│
├── includes/                        # Global PHP helpers (auth, orders, utilities)
│
├── tests/                           # PHPUnit tests for backend & checkout
│
├── kidstore.sql                     # MySQL schema with sample data
│
└── README.md                        # Project documentation

</details>

## Getting Started

1. **Import the database**
   - Open your MySQL or phpMyAdmin.
   - Import the `kidstore.sql` file.

2. **Configure environment**
   - Copy files from `config/` and set your database, mail, and Stripe credentials.

3. **Run the project**
   - Serve both `frontend/` and `backend/` via PHP’s built-in server or any web server.
   - Example:
     ```bash
     php -S localhost:8080 -t frontend
     ```

4. **Install dependencies**
   - Run Composer to install PHP dependencies:
     ```bash
     composer install
     ```

5. **Test setup**
   - Run PHPUnit tests:
     ```bash
     vendor/bin/phpunit
     ```

---

## Tech Stack

- **Language:** PHP 8  
- **Database:** MySQL 8  
- **Frontend:** HTML, CSS, JavaScript  
- **Payments:** Stripe API  
- **Testing:** PHPUnit  

---
