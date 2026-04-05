# Laravel Export Engine

[![Latest Version on Packagist](https://img.shields.io/packagist/v/zakariadev000/laravel-export-engine.svg?style=flat-square)](https://packagist.org/packages/zakariadev000/laravel-export-engine)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg?style=flat-square)](LICENSE)
[![PHP Version](https://img.shields.io/badge/php-%5E8.2-8892BF.svg?style=flat-square)](https://php.net)
[![Laravel](https://img.shields.io/badge/laravel-12.x%20%7C%2013.x-FF2D20.svg?style=flat-square)](https://laravel.com)

Export any Eloquent model to **CSV**, **Excel (XLSX)**, or **PDF** with a clean fluent API. Columns, filters, formatters, relations, streaming, queue support — all built-in.

## Installation

```bash
composer require zakariadev000/laravel-export-engine
```

The service provider is auto-discovered. To publish the config and PDF template:

```bash
php artisan vendor:publish --tag=export-engine-config
php artisan vendor:publish --tag=export-engine-views
```

## Quick Start

```php
use ZakariaDev\ExportEngine\Facades\Export;

// CSV
Export::from(User::class)->toCSV();

// Excel
Export::from(User::class)->toExcel();

// PDF
Export::from(User::class)->toPDF();
```

## Fluent API

### Columns

```php
// Array of column names (headers auto-generated)
Export::from(User::class)
    ->columns(['id', 'name', 'email', 'created_at'])
    ->toCSV();

// Custom headers
Export::from(User::class)
    ->columns([
        'id' => 'ID',
        'name' => 'Nom complet',
        'email' => 'Adresse email',
        'created_at' => 'Date inscription',
    ])
    ->toExcel();
```

### Filters

```php
Export::from(Order::class)
    ->where('status', 'paid')
    ->where('total', '>', 1000)
    ->dateRange('created_at', '2026-01-01', '2026-03-31')
    ->toCSV();
```

### Search

```php
Export::from(Product::class)
    ->search('name', 'iPhone')
    ->toExcel();
```

### Relations

```php
Export::from(User::class)
    ->with('orders')
    ->columns(['name', 'email', 'orders.count' => 'Total commandes'])
    ->toCSV();
```

### Formatters

Built-in formatters: `date`, `currency`, `boolean`.

```php
Export::from(Invoice::class)
    ->columns(['id', 'amount', 'is_paid', 'due_date'])
    ->format('amount', 'currency', ['currency' => 'XOF'])
    ->format('is_paid', 'boolean', ['true' => 'Oui', 'false' => 'Non'])
    ->format('due_date', 'date', ['format' => 'd/m/Y'])
    ->toExcel();
```

### Sort & Limit

```php
Export::from(User::class)
    ->sortBy('created_at', 'desc')
    ->limit(100)
    ->toCSV();
```

### Custom Query

```php
Export::query(User::where('active', true)->with('roles'))
    ->columns(['name', 'email'])
    ->toExcel();
```

### Download (HTTP Response)

```php
// In a controller
return Export::from(User::class)->download('users.xlsx');
```

### Stream (Memory Efficient)

```php
return Export::from(User::class)->stream('users.csv');
```

### Queue (Background Job)

```php
Export::from(User::class)
    ->queue('exports/users.xlsx')
    ->notify('admin@example.com');
```

The export runs in the background. An email with the file attached is sent when done.

### PDF with Custom Template

```php
Export::from(Invoice::class)
    ->find(123)
    ->template('invoices.show')
    ->toPDF();
```

Publish the default template to customize it:

```bash
php artisan vendor:publish --tag=export-engine-views
```

## Exportable Trait

Add the trait to any model for a shortcut:

```php
use ZakariaDev\ExportEngine\Traits\Exportable;

class User extends Model
{
    use Exportable;

    protected array $exportable = ['id', 'name', 'email', 'created_at'];
    protected array $exportFormatters = [
        'created_at' => ['date', ['format' => 'd/m/Y']],
    ];
}
```

Then:

```php
User::export()->toCSV();
User::export()->where('active', true)->toExcel();
```

## API Endpoint

Enable in config:

```php
// config/export-engine.php
'api' => [
    'enabled' => true,
    'prefix' => 'api/export',
    'middleware' => ['api', 'auth:sanctum'],
    'models' => [
        'users' => \App\Models\User::class,
        'orders' => \App\Models\Order::class,
    ],
],
```

Usage:

```
GET /api/export/users?format=csv&columns=name,email&sort=name&order=asc
GET /api/export/orders?format=xlsx&status=paid&date_from=2026-01-01&date_to=2026-03-31
```

Only whitelisted models can be exported.

## Custom Formatters

Implement `FormatterInterface` and register:

```php
use ZakariaDev\ExportEngine\Contracts\FormatterInterface;

class PhoneFormatter implements FormatterInterface
{
    public function format(mixed $value, array $options = []): string
    {
        return '+' . preg_replace('/\D/', '', (string) $value);
    }
}

// In a service provider
ExportBuilder::registerFormatter('phone', PhoneFormatter::class);

// Use it
Export::from(User::class)
    ->format('phone', 'phone')
    ->toCSV();
```

## Custom Exporters

Implement `ExporterInterface` and register:

```php
ExportBuilder::registerExporter('tsv', TsvExporter::class);
```

## Configuration

| Key | Default | Description |
|-----|---------|-------------|
| `default_format` | `csv` | Default export format |
| `csv.delimiter` | `,` | CSV field delimiter |
| `csv.bom` | `true` | UTF-8 BOM for Excel |
| `excel.sheet_name` | `Export` | Default sheet name |
| `pdf.paper` | `a4` | Paper size |
| `pdf.orientation` | `landscape` | Paper orientation |
| `pdf.template` | `export-engine::pdf.default` | Blade template |
| `queue.connection` | `default` | Queue connection |
| `queue.queue` | `exports` | Queue name |
| `storage.disk` | `local` | Storage disk |
| `storage.path` | `exports` | Storage path |
| `chunk_size` | `1000` | Records per chunk |

## Requirements

- PHP 8.2+
- Laravel 12.x or 13.x
- [openspout/openspout](https://github.com/openspout/openspout) ^4.0 (Excel)
- [barryvdh/laravel-dompdf](https://github.com/barryvdh/laravel-dompdf) ^3.0 (PDF)

## License

MIT. See [LICENSE](LICENSE).
