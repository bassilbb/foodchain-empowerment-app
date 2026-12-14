<?php

namespace App\Console\Commands;

use App\Services\Marketplace\FumiPriceUpdater;
use Illuminate\Console\Command;

class UpdateFumiPrices extends Command
{
    protected $signature = 'marketplace:update-fumi-prices
        {--file= : Path to the Fumi price snapshot JSON (defaults to database/data/fumi-price-list-2026-12.json)}
        {--apply : Apply the updates. Without this flag the command is a dry-run}
        {--json : Also print the full report as JSON}';

    protected $description = 'Update Fumi Store (existing vendor slug: fumi-store) product prices, member prices and per-state prices from the Dec-2026 retail price list. Dry-run by default.';

    public function handle(FumiPriceUpdater $updater): int
    {
        $file = $this->option('file') ?: database_path('data/fumi-price-list-2026-12.json');
        $apply = (bool) $this->option('apply');

        $this->info($apply
            ? 'MODE: APPLY - matched products, member prices and per-state prices will be written.'
            : 'MODE: DRY-RUN - no database changes. Re-run with --apply to write.');
        $this->line('Source: '.$file);

        $report = $updater->run($file, $apply);

        if (! empty($report['errors'])) {
            foreach ($report['errors'] as $error) {
                $this->error($error);
            }
        }

        if ($report['vendor']) {
            $email = $report['vendor']['email'] ?? 'NULL';
            $slug = $report['vendor']['slug'] ?? 'n/a';
            $this->line("Vendor: {$report['vendor']['name']} (#{$report['vendor']['id']}, slug: {$slug}) <{$email}>");
        } else {
            return self::FAILURE;
        }

        $this->newLine();
        $this->table(['Snapshot entries', 'Unique names', 'Products matched', 'Entries without product'], [[
            $report['snapshot_entries'],
            $report['unique_entries'],
            $report['products_matched'],
            $report['entries_without_product'],
        ]]);

        if ($apply) {
            $this->table(['Products updated', 'Unchanged', 'State price rows written', 'Failed'], [[
                $report['products_updated'],
                $report['products_unchanged'],
                $report['state_prices_written'],
                count($report['failed']),
            ]]);
        } else {
            $this->line('Proposed updates: '.count($report['proposed']));
        }

        if (! empty($report['failed'])) {
            $this->newLine();
            $this->error('Failed updates:');
            $this->table(['Product', 'Error'], array_map(
                fn ($row) => [$row['product_name'], $row['error']],
                $report['failed']
            ));
        }

        if (! empty($report['missing_products'])) {
            $this->newLine();
            $this->warn('Snapshot entries with no matching product in this environment:');
            $this->table(['Product name', 'Excel SKU', 'New price'], array_map(
                fn ($row) => [$row['product_name'], $row['excel_sku'], $row['new_price']],
                $report['missing_products']
            ));
        }

        if (! empty($report['unmatched'])) {
            $this->newLine();
            $this->warn(sprintf('%d Fumi product(s) have no price in the list and were left unchanged:', count($report['unmatched'])));
            $this->table(['Product', 'Current price'], array_map(
                fn ($row) => [$row['name'], $row['current_price']],
                $report['unmatched']
            ));
        }

        if ($this->option('json')) {
            $this->newLine();
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        return empty($report['errors']) && empty($report['failed']) ? self::SUCCESS : self::FAILURE;
    }
}
