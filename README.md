# Tenantry

A small rental manager for one landlord: tenants, rental objects (garages, apartments, land, gardens), contracts, payments, balances and bank CSV import. PHP and SQLite, no framework, no build step. The interface is available in English and German.

## Features

- **Tenants and former tenants**, with all payments and a running balance per tenant.
- **Objects** with rental history and vacancy status, and **contracts** with rent changes from a given date.
- **Payments** and **overview ledgers** that show who is behind and who is settled.
- **Year table** (Payments → Year): the payments of one calendar year with objects as rows and months as columns, filterable by free text and source. Payments made in the last days of a month count for the next month (configurable under Settings); a payment that belongs to a tenant but to no contract is divided among the tenant’s objects. Months whose rent is not (fully) paid yet are shown in yellow; a later payment that makes up for them turns them back to normal.
- **Bank import** from the CSV of your online banking: column profiles, matching by regular expressions, review of everything unclear before booking, undo, and automatic ignore rules. When entries need a decision, the card lists the tenant and contract patterns that matched them, so a pattern that matched wrongly (several tenants match, or an entry went to the wrong tenant) can be edited or removed right there. Patterns are PHP (PCRE) regular expressions; the check under each pattern uses the same engine as the matching, so what it shows is what will happen (note that a lookbehind such as `(?<!Anteil.*)` of unlimited length is not possible in PHP: the check says so and suggests the equivalent `^(?:(?!Anteil).)*…`). The page lists the latest past imports; **Show all past imports** opens the full history with search, source and status filters.
- **Fetch from your bank (FinTS)**: set up a connection per bank (Bank import → Bank connection; find your bank by name, bank code or IBAN and its FinTS address is filled in, see *Bank list* below) and test it once; the test also chooses the TAN method. Then tick the accounts to import (each gets a label that becomes the “Source” of its payments) and click **Fetch new bookings** on the Bank import page. The PIN is typed each time and never stored; the TAN is asked for where the bank wants one (including photoTAN pictures). The bookings go through the same check as a CSV file, and nothing is booked until you click “Book”. A fetch starts one week before the last completed one (the first time 30 days back; an optional start date overrides this). The Bank import page shows the date of the last completed fetch: a fetch whose import you undid or discarded does not count, and the next fetch asks for its period again. Bookings that were fetched or imported before are skipped, and a booking that looks like a payment already booked, for example from a CSV, is held back for your decision.
- **Excel / CSV import** for tenants, objects, contracts and payments (English and German column headers).
- Searchable drop-downs; a contract chosen in a form sets its tenant, and a tenant limits the contracts offered.
- Works on phones, in light and dark mode.

## Requirements

PHP 7.4 or newer with PDO SQLite, and any web server that runs PHP (XAMPP works). The bank connection (FinTS) additionally needs PHP 8.0 or newer with the `curl` and `mbstring` extensions and a FinTS product registration number from Die Deutsche Kreditwirtschaft, which you enter in `config.php` as `fints_product` (it is not shown in the app); without them the rest of the app works as before.

## Bank list

To find the FinTS address of a bank, Tenantry needs a bank list. The official FinTS bank list of Die Deutsche Kreditwirtschaft is only handed out to registered FinTS products, so it is not part of Tenantry: download it once and load it under **Bank import → Bank connection → Bank list**. It is read as downloaded (CSV, any of `;` `,` or tab, Windows-1252 or UTF-8), or as a JSON list with `blz`, `name` and `pinTanURL`. Only banks with a PIN/TAN address are used. Loading a new file replaces the list. Without a list you can still enter the bank code and address by hand.

## Install

1. Copy `index.php`, `bank.php`, `fints.php`, `lang_de.php` and the folder `lib` to a folder on the server (`fints.php` and `lib` are only needed for the bank connection).
2. Copy `config.sample.php` to `config.php`.
3. Open the app in the browser, enter the password you want and paste the hash it shows into `config.php` (`password_hash`).
4. The database (`data/rentals.sqlite`) is created on the first start. If your host allows it, point `db` in `config.php` to a folder outside the web root.

The language is set under **Settings**.

## Update

1. Copy `data/rentals.sqlite` somewhere safe.
2. Replace `index.php`, `bank.php`, `fints.php`, `lang_de.php` and the folder `lib`. Keep your own `config.php`.
3. Upgrades of the database are additive and run automatically; older versions of the scripts keep working on the upgraded database.

## Files

| File | Purpose |
| --- | --- |
| `index.php` | The application |
| `bank.php` | Bank import (included by `index.php`) |
| `fints.php` | Bank connection through FinTS: connections, bank list lookup, test and fetch of new bookings (included by `index.php`) |
| `lib/` | Bundled libraries for it, no Composer needed: [phpFinTS](https://github.com/nemiah/phpFinTS) and [psr/log](https://github.com/php-fig/log), both MIT, see `lib/README.md` |
| `lang_de.php` | German texts; without it the app stays in English |
| `config.sample.php` | Template for `config.php` (user name, password hash, database path, currency) |

`config.php` and the `data/` folder hold your password hash and your data. They are listed in `.gitignore` and must not be committed.

## License

MIT, see [LICENSE](LICENSE). The libraries in `lib/` are MIT-licensed as well; their licenses are in their folders.
