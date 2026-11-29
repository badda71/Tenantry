# Bundled libraries

Tenantry needs no Composer. The two PHP libraries it uses for the bank connection (FinTS) are copied here unchanged:

| Folder | Library | Version | License |
|---|---|---|---|
| `php-fints/` | [nemiah/phpFinTS](https://github.com/nemiah/phpFinTS) (`src/` only) | 4.2.0 (commit c4685d6) | MIT |
| `psr-log/` | [php-fig/log](https://github.com/php-fig/log) (`src/` only) | 3.x (commit f16e1d5) | MIT |

`autoload.php` is a tiny PSR-4 loader for both. To update a library, replace its `src/` folder with the newer one.
