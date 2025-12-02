# Genuka PHP Boilerplate

A vanilla PHP boilerplate for integrating Genuka OAuth authentication with the `genuka-php` SDK.

## Features

- OAuth 2.0 authentication with Genuka
- JWT Session Management (double cookie pattern)
- Integrated `genuka-php` SDK for API calls
- SQLite (default) or MySQL/MariaDB database support
- Simple architecture without heavy frameworks

## Requirements

- PHP 8.1+
- Composer
- PDO SQLite or PDO MySQL extension

## Installation

### 1. Clone the repository

```bash
git clone https://github.com/usegenuka/genuka-php-boilerplate.git
cd genuka-php-boilerplate
```

### 2. Install dependencies

```bash
composer install
```

### 3. Configure environment

```bash
cp .env.example .env
```

Edit `.env` with your Genuka credentials:

```env
GENUKA_URL=https://api.genuka.com
GENUKA_CLIENT_ID=your_client_id
GENUKA_CLIENT_SECRET=your_client_secret
GENUKA_REDIRECT_URI=http://localhost:8000/api/auth/callback
```

### 4. Start the server

```bash
composer serve
# or
php -S localhost:8000 -t public
```

Server available at `http://localhost:8000`.

## Project Structure

```
genuka-php-boilerplate/
├── config/
│   └── app.php              # Configuration
├── database/
│   └── database.sqlite      # Database (auto-created)
├── public/
│   └── index.php            # Entry point and router
├── src/
│   ├── Models/
│   │   └── Company.php      # Company model
│   └── Services/
│       ├── Database.php     # Database service
│       ├── OAuthService.php # OAuth service
│       └── SessionService.php # JWT session service
├── .env.example
├── composer.json
└── README.md
```

## API Endpoints

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/` | No | Home page with auth status |
| GET | `/health` | No | Health check |
| GET | `/api/auth/callback` | No | OAuth callback |
| GET | `/api/auth/check` | No | Check if authenticated |
| POST | `/api/auth/refresh` | No | Refresh session |
| GET | `/api/auth/me` | Yes | Get current company |
| POST | `/api/auth/logout` | Yes | Logout |
| POST | `/api/auth/webhook` | No | Webhook receiver |

## Database Configuration

### SQLite (Default)

No configuration needed. The database file is auto-created at `database/database.sqlite`.

```env
DB_DRIVER=sqlite
DB_PATH=database/database.sqlite
```

### MySQL/MariaDB

```env
DB_DRIVER=mysql
DB_HOST=localhost
DB_PORT=3306
DB_NAME=genuka_php
DB_USER=root
DB_PASSWORD=your_password
```

The `companies` table is auto-created on first connection.

## Authentication

### Double Cookie Security Pattern

This boilerplate uses a secure **double cookie pattern** for session management:

| Cookie | Duration | Purpose |
|--------|----------|---------|
| `session` | 7 hours | Access protected routes |
| `refresh_session` | 30 days | Securely refresh expired sessions |

Both cookies are **HTTP-only** (not accessible via JavaScript) and **signed JWT** (tamper-proof).

### Session Refresh

```
POST /api/auth/refresh
// No body required - the refresh_session cookie is sent automatically
```

### Using with genuka-php SDK

After authentication, you can use the `genuka-php` SDK:

```php
<?php

use Genuka\Genuka;
use App\Services\SessionService;

$sessionService = new SessionService();
$company = $sessionService->getAuthenticatedCompany();

if ($company) {
    // Initialize SDK with company token
    $genuka = Genuka::create([
        'token' => $company->access_token,
        'companyId' => $company->id,
    ]);

    // List products
    $products = $genuka->products()->list([
        'page' => 1,
        'limit' => 10,
    ]);

    // Create an order
    $order = $genuka->orders()->create([
        'customer' => [
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.com',
            'phone' => '+237699000000',
        ],
        'products' => [
            ['title' => 'Product', 'price' => 5000, 'quantity' => 1],
        ],
    ]);
}
```

### Handling 401 Errors (Frontend)

```javascript
async function fetchData() {
    const response = await fetch('/api/auth/me', {
        credentials: 'include',
    });

    if (response.status === 401) {
        // Try to refresh the session
        const refreshResponse = await fetch('/api/auth/refresh', {
            method: 'POST',
            credentials: 'include',
        });

        if (refreshResponse.ok) {
            // Retry the original request
            return await fetch('/api/auth/me', {
                credentials: 'include',
            });
        } else {
            // Redirect to reinstall
            window.location.href = '/install';
        }
    }

    return response.json();
}
```

## Webhooks

Supported webhook events:

| Event | Description |
|-------|-------------|
| `company.updated` | Company info updated |
| `company.deleted` | Company deleted |
| `order.created` | New order created |
| `order.updated` | Order updated |
| `product.created` | New product created |
| `product.updated` | Product updated |

To add custom handlers, edit the switch in `public/index.php`:

```php
case 'order.created':
    // Your logic here
    $orderId = $eventData['id'];
    // Send email, notify, etc.
    break;
```

## Environment Variables

| Variable | Description | Default |
|----------|-------------|---------|
| `APP_ENV` | Environment (local/production) | `local` |
| `APP_DEBUG` | Debug mode | `true` |
| `APP_URL` | Application URL | `http://localhost:8000` |
| `GENUKA_URL` | Genuka API URL | `https://api.genuka.com` |
| `GENUKA_CLIENT_ID` | OAuth Client ID | - |
| `GENUKA_CLIENT_SECRET` | OAuth Client Secret | - |
| `GENUKA_REDIRECT_URI` | OAuth Callback URI | - |
| `DB_DRIVER` | Database driver (sqlite/mysql) | `sqlite` |
| `DB_PATH` | SQLite database path | `database/database.sqlite` |
| `DB_HOST` | MySQL host | `localhost` |
| `DB_PORT` | MySQL port | `3306` |
| `DB_NAME` | MySQL database name | `genuka_php` |
| `DB_USER` | MySQL username | `root` |
| `DB_PASSWORD` | MySQL password | - |

## Production

For production:

1. Set `APP_ENV=production` and `APP_DEBUG=false`
2. Use a real web server (nginx, Apache)
3. Configure HTTPS
4. Cookies will automatically use `secure` mode

Example nginx configuration:

```nginx
server {
    listen 80;
    server_name yourdomain.com;
    root /var/www/genuka-php-boilerplate/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.1-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

## License

MIT
