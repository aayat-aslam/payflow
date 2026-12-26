![PayFlow: payments, subscriptions and refunds with Stripe and Razorpay](docs/banner.png)

# PayFlow

PayFlow is a payment and subscription management app. Customers buy one-time products and monthly or yearly plans with Stripe or Razorpay. Administrators follow revenue, manage customers and send refunds.

It has two parts: a Laravel API in `backend/` and a React app in `frontend/`. Everything runs in Docker, so you don't need PHP, Node or PostgreSQL on your computer.

- [Features](#features)
- [Tech stack](#tech-stack)
- [Run the project](#run-the-project)
- [Set up payments](#set-up-payments)
- [How it works](#how-it-works)
- [Project structure](#project-structure)
- [API](#api)
- [Everyday commands](#everyday-commands)
- [Troubleshooting](#troubleshooting)
- [Current limits](#current-limits)

## Features

**Customers**

- Register, sign in, browse products and place orders
- Pay by Stripe or Razorpay on a checkout page or in a pop-up
- See the payment status change live, and retry a failed payment
- View orders, payments and subscriptions, and print invoices or save them as PDF

**Administrators** (at `/admin`)

- Revenue per currency over 7 days to 12 months, with best-selling products
- Search and filter all payments, refunds, invoices, subscriptions and customers
- Full and partial refunds, with the reason and the administrator recorded
- Block and unblock customers

## Tech stack

| Area | Technology |
| --- | --- |
| Backend | PHP 8.4, Laravel 13 |
| Login | JWT (`php-open-source-saver/jwt-auth`) |
| Frontend | React 19, React Router 7, Vite 8, Tailwind CSS 4, Axios |
| Database | PostgreSQL 16 |
| Queue and cache | Redis 7 |
| Payments | Stripe, Razorpay |
| Live updates | Pusher, Laravel Echo |
| Web server | Nginx |
| Tests and code style | PHPUnit 12, Laravel Pint, Oxlint |
| Local setup | Docker Compose |

## Run the project

You need [Git](https://git-scm.com) and [Docker Desktop](https://www.docker.com/products/docker-desktop/), or Docker Engine with the Compose plugin. Ports 8080, 5173, 8081 and 5432 must be free.

### 1. Get the code

```bash
git clone https://github.com/aayat-aslam/payflow.git
cd payflow
git checkout develop
```

`develop` has the latest work.

### 2. Create the settings files

```bash
cp .env.example .env
cp backend/.env.example backend/.env
cp frontend/.env.example frontend/.env
```

The defaults work as they are. These files hold secrets later on, so Git ignores them.

### 3. Create the app keys

Do this before starting the containers, because they read the keys when they are created. The first run also builds the backend image, which takes a few minutes.

```bash
docker compose run --rm --no-deps backend php artisan key:generate
docker compose run --rm --no-deps backend php artisan jwt:secret
```

### 4. Start everything

```bash
docker compose up -d --build
```

### 5. Create the tables and sample data

```bash
docker compose exec backend php artisan migrate --seed
```

### 6. Open the app

| What | Address |
| --- | --- |
| Store and admin dashboard | http://localhost:5173 |
| API health check | http://localhost:8080/api/v1/health |
| Adminer (database viewer) | http://localhost:8081 |

The store may need a minute the first time while its packages install.

Sample accounts, both with the password `password`:

| Account | Email |
| --- | --- |
| Administrator | `admin@example.com` |
| Customer | `customer@example.com` |

These accounts are for local use only. The seeder refuses to run in production.

To sign in to Adminer, choose **PostgreSQL**, enter `postgres` as the server, and use the database name, user and password from the `.env` file in the project root.

### Get later updates

```bash
git pull
docker compose up -d --build
docker compose exec backend composer install
docker compose exec backend php artisan migrate
docker compose restart queue scheduler nginx
```

## Set up payments

You can browse and place orders without this, but paying needs at least one provider. Use **test mode** keys.

1. Add the keys to `backend/.env`:

   | Provider | Settings |
   | --- | --- |
   | Stripe | `STRIPE_SECRET_KEY`, `STRIPE_PUBLISHABLE_KEY`, `STRIPE_WEBHOOK_SECRET` |
   | Razorpay | `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET` |

2. Add a webhook in each provider's dashboard:

   | Provider | Address | Events |
   | --- | --- | --- |
   | Stripe | `https://<your-domain>/api/webhooks/stripe` | `payment_intent.succeeded`, `payment_intent.payment_failed`, `payment_intent.canceled`, `refund.created`, `refund.updated`, `refund.failed` |
   | Razorpay | `https://<your-domain>/api/webhooks/razorpay` | `payment.captured`, `payment.failed`, `order.paid`, `refund.created`, `refund.processed`, `refund.failed` |

   Providers can't reach `localhost`, so local webhooks need a tunnel such as ngrok. Without one, payments are still confirmed, because the app also asks the provider directly.

3. Optional, for live updates: create a [Pusher Channels](https://pusher.com/channels) app.
   - In `backend/.env`, set `BROADCAST_CONNECTION=pusher`, `PUSHER_APP_ID`, `PUSHER_APP_KEY`, `PUSHER_APP_SECRET` and `PUSHER_APP_CLUSTER`.
   - In `frontend/.env`, set `VITE_PUSHER_APP_KEY` and `VITE_PUSHER_APP_CLUSTER`.
   - The cluster is the region shown in Pusher, such as `ap2`, not the app's name.

4. Load the new settings:

   ```bash
   docker compose up -d --force-recreate backend queue scheduler frontend
   docker compose restart nginx
   ```

## How it works

```mermaid
flowchart LR
    Browser["React app"] -->|API requests| Nginx --> API["Laravel API"]
    API --> DB[(PostgreSQL)]
    API -->|jobs| Redis[(Redis)]
    API -->|create, check, refund| Pay["Stripe / Razorpay"]
    Browser -->|card or UPI details| Pay
    Pay -->|webhooks| Nginx
    Redis --> Queue["Queue worker"]
    Queue --> DB
    Queue -->|status changed| Pusher -->|live update| Browser
    Scheduler -->|check open payments and refunds| Pay
```

### Paying for an order

1. The customer places an order, which starts as **awaiting payment**. The API calculates the price; the browser can't set it.
2. The API creates a payment with the chosen provider.
3. The customer pays in the provider's own form. Card details never reach PayFlow.
4. The provider confirms the payment with a signed webhook. PayFlow checks the signature, amount and currency.
5. The payment becomes **paid**, the order becomes **completed**, and the open page updates.

An order is never completed because the browser says so, only after the provider confirms it.

### Protection against problems

| Problem | What happens |
| --- | --- |
| Double click or lost connection | Requests carry an idempotency key, so repeating one doesn't create a second order, payment or refund |
| Two payments for one order | The database allows only one open payment per order |
| Webhook never arrives | The payment page and the scheduler ask the provider directly |
| Webhook arrives twice | The second one is ignored |
| Card is declined | The same payment stays open so the customer can try again |
| Checkout is abandoned | It expires after 30 minutes and can be reopened |

### Subscriptions and invoices

- A subscription is worked out from the paid orders for a monthly or yearly plan. Buying the plan again before it ends adds the new period to the end.
- Every paid order has an invoice.

### Refunds

An administrator opens a payment and chooses **Refund**. The refund is saved before the provider is contacted. If the provider doesn't answer, it stays **pending** until the scheduler finds out what happened. Refunds made in the provider's own dashboard also appear, through webhooks. A full refund ends the time bought with that payment.

### Scheduled tasks

| Task | How often | Purpose |
| --- | --- | --- |
| `payments:sync --hours=24` | 5 minutes | Confirms payments whose webhook didn't arrive |
| `payments:expire-checkouts` | 5 minutes | Closes abandoned checkouts |
| `refunds:sync` | 10 minutes | Finishes pending refunds |

## Project structure

```text
payflow/
├── backend/                  Laravel API
│   ├── app/
│   │   ├── Console/Commands/     Scheduled tasks
│   │   ├── Http/Controllers/     API endpoints
│   │   ├── Jobs/                 Webhook processing
│   │   ├── Models/
│   │   └── Services/             Orders, subscriptions and revenue
│   │       └── Payments/         Stripe, Razorpay, refunds and webhooks
│   ├── config/payments.php       Payment provider settings
│   ├── database/                 Migrations, factories and sample data
│   ├── routes/api.php            All API addresses
│   └── tests/
├── frontend/                 React app
│   └── src/
│       ├── components/
│       ├── hooks/
│       ├── pages/                One file per page; admin pages in admin/
│       └── services/api.js       API client
├── docker/nginx/             Web server settings
└── docker-compose.yml
```

Docker services: `backend`, `nginx`, `frontend`, `postgres`, `redis`, `queue`, `scheduler` and `adminer`.

## API

Addresses start with `http://localhost:8080/api/v1`. Send the token from the login response as `Authorization: Bearer <token>`. Amounts are whole numbers in the smallest unit, so `49900` means ₹499.00.

| Method | Address | Purpose |
| --- | --- | --- |
| POST | `/auth/register`, `/auth/login`, `/auth/refresh`, `/auth/logout` | Accounts |
| GET | `/auth/me` | Signed-in user |
| GET | `/products`, `/products/{slug}` | Products, no login needed |
| POST, PUT, DELETE | `/products`, `/products/{id}` | Manage products, administrators only |
| GET, POST | `/orders`, `/orders/{id}` | List, view and place orders |
| GET, POST | `/orders/{id}/payments` | List and start payments |
| POST | `/orders/{id}/payments/retry` | Retry a failed payment |
| GET | `/payments`, `/payments/{id}`, `/payments/{id}/checkout` | Payment history, status and unfinished checkout |
| POST | `/payments/{id}/sync` | Check a payment with the provider |
| GET | `/invoices`, `/invoices/{orderId}`, `/subscriptions` | Billing |

Administrators also have, under `/admin`:

| Method | Address | Purpose |
| --- | --- | --- |
| GET | `/analytics` | Revenue figures |
| GET | `/payments`, `/refunds`, `/invoices`, `/subscriptions`, `/customers` | Searchable lists |
| POST | `/payments/{id}/refunds` | Refund a payment |
| POST | `/payments/{id}/sync` | Check a payment and its refunds |
| POST, DELETE | `/customers/{id}/block` | Block or unblock a customer |

Placing an order, starting a payment and refunding need an `Idempotency-Key` header with a unique value.

## Everyday commands

```bash
# Start, stop and view logs
docker compose up -d
docker compose down
docker compose logs -f backend queue

# Run the tests. The first line is needed only once.
docker compose exec postgres sh -c 'createdb -U "$POSTGRES_USER" payflow_test'
docker compose exec backend php artisan test

# Check code style
docker compose exec backend ./vendor/bin/pint --test
docker compose exec frontend npm run lint

# Check unfinished payments with the provider now
docker compose exec backend php artisan payments:sync
```

The tests use the separate `payflow_test` database and refuse to run on any other, so your data is safe.

`docker compose down -v` also deletes the database. Leave out `-v` to keep your data.

## Troubleshooting

| Problem | Solution |
| --- | --- |
| `could not translate host name "postgres"` | Run Artisan inside Docker: `docker compose exec backend php artisan ...` |
| "Port is already allocated" | Change `APP_PORT`, `VITE_PORT` or `ADMINER_PORT` in `.env`. If you change `APP_PORT`, also change `VITE_API_URL` in `frontend/.env`. If you change `VITE_PORT`, also change `FRONTEND_URL` in `backend/.env`. |
| `502 Bad Gateway` | Run `docker compose restart nginx`. This is needed after the backend container is recreated. |
| A change in `.env` has no effect | Recreate the containers with the commands in [Set up payments](#set-up-payments), step 4 |
| Webhook or queue code changes have no effect | Run `docker compose restart queue` |
| Paid, but the order still awaits payment | Run `docker compose exec backend php artisan payments:sync` |
| Live updates don't arrive | Check that both cluster settings hold the Pusher region and that `queue` is running |
| "Permission denied" for `storage` on Linux | Run `docker compose exec backend chown -R www-data:www-data storage bootstrap/cache` |

## Current limits

- Plans don't renew automatically. Customers renew them by hand.
- Tax is always zero, and invoices don't show seller or GST details.
- Products can only be managed through the API.
- No emails are sent.
- The Docker setup is for development, not production.
