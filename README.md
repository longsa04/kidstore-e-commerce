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

Below is the directory structure of the KidStore project:

- backend/: Contains the admin dashboard, JSON APIs, authentication, and protected pages.
    - api/: AJAX/REST endpoints for admin operations.
    - assets/: CSS, JavaScript, and media files for the admin interface.
    - auth/: Login controllers, guards, and session management.
    - includes/: Shared utilities and layout fragments for the admin dashboard.
    - pages/: Admin pages for managing products, categories, orders, and customers.
- config/: Configuration files for environment setup, database connection, and Stripe settings.
- frontend/: Customer-facing templates, scripts, and assets.
    - actions/: Scripts for cart, checkout, and Stripe payment interactions.
    - assets/: Public CSS, JavaScript, and media files for the storefront.
    - pages/: Storefront pages including home, shop, product, and cart.
- includes/: Common PHP helper functions for products, orders, and authentication.
- tests/: PHPUnit test cases for backend and checkout functionality.
- kidstore.sql: MySQL schema with seed data for the database.
  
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
