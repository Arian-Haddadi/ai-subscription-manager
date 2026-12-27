# AI Subscription Manager

A small, self-hosted register for teams that need to answer three questions. Who requested a subscription? What recurring cost was approved? Which renewals or charges still need attention?

Built with PHP 8.3 and SQLite. The browser UI uses server-rendered HTML and CSS. No JavaScript build, external identity provider, email server, API key or paid account is required.

![Team dashboard with fictional subscriptions, annualized spending and upcoming renewals](docs/dashboard.png)

## Run locally with Docker

Clone the repository and start a local evaluation instance. Docker creates a named volume for the SQLite database. Choose an unused volume name if you already have one with this name.

```sh
git clone https://github.com/Arian-Haddadi/ai-subscription-manager.git
cd ai-subscription-manager
docker build -t ai-subscription-manager .
docker run -d --name subscriptions -p 127.0.0.1:8080:8080 -v subscription-data:/data ai-subscription-manager
docker exec -it subscriptions php bin/user.php alex member
docker exec -it subscriptions php bin/user.php sam manager
```

Enter a different password at each hidden prompt (12–72 bytes). There are no default logins. Open [the local dashboard](http://127.0.0.1:8080) and sign in as the member. Use another browser profile for the manager, or sign out between steps.

The image runs a PHP development server for local evaluation. Keep it on loopback. Read [SECURITY.md](SECURITY.md) before using real data.

## Try the workflow

1. **Request.** As Alex, request a monthly plan for USD 25.00 and state its business purpose.
2. **Review.** As Sam, open Pending and approve the request. Declining requires a reason.
3. **Record a purchase.** Choose a future renewal date. A purchase creates one unsettled charge for USD 25.00. The dashboard now shows USD 300.00 in annualized cost.
4. **Reconcile.** Mark the charge settled after checking an external receipt. This records a decision only. No funds move.
5. **Renew or cancel.** Renewal requires a later date and records another charge at the approved price. Canceling stops the recurring cost in the dashboard and retains past charges. For a price change, cancel the old entry and request a new plan.

| Capability | Member | Manager |
| --- | --- | --- |
| Submit and withdraw own pending requests | Yes | Yes |
| View records, activity and export CSV | Own only | All |
| Approve, decline, buy, renew, cancel or settle | No | Other owners only |

A manager who requests a subscription needs a second manager to process it. This release assumes a single trusted team per database.

## Reading the dashboard

- **Annualized cost** sums active monthly prices × 12 and active annual prices, separately for USD, EUR, GBP, CAD and AUD. There is no FX conversion. Amounts use integer minor units.
- **Due** includes active subscriptions overdue or due within the next 30 days in UTC. Dates are entered explicitly. There is no automatic renewal, cancellation or email.
- **Unsettled** includes canceled subscriptions with open charges. Settling a charge leaves the subscription state unchanged.
- **Export CSV** downloads the full set visible to the signed-in user, regardless of the selected dashboard filter. Review the file before sharing it.

## Run without Docker

Use a Linux terminal with PHP 8.3, PDO SQLite, mbstring, ctype and stty. Start in the repository root. The default data folder is `var/` outside the public directory. Set `DATA_DIR` consistently in every process to choose another private location.

```sh
php bin/user.php alex member
php bin/user.php sam manager
php -S 127.0.0.1:8080 -t public
```

## Tests

```sh
docker run --rm --network none ai-subscription-manager php tests/http.php
```

Or run `php tests/http.php` with the PHP cURL extension, process execution enabled and loopback port 18921 free. Tests use a fresh temporary database, randomly generated test credentials and a separate local server. They exercise login, session checks, role boundaries, invalid dates, repeated actions, settlement, output escaping and CSV behavior.

## Scope

Use this as a subscription register, not a password vault or payment system. Keep provider credentials, tokens, payment details, invoices and personal records out of the text fields. This edition has no corporate connectors, legacy imports, file uploads or provider-side account provisioning.

[Contributing](CONTRIBUTING.md) · [Security and operations](SECURITY.md) · [MIT license](LICENSE)
