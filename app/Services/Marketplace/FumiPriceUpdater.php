<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Product;
use App\Models\Marketplace\ProductPriceHistory;
use App\Models\Marketplace\ProductStatePrice;
use App\Models\Marketplace\Vendor;
use App\Models\NigerianState;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Applies the Fumi Store retail price list to the vendor's products.
 *
 * The source snapshot is a committed JSON file (database/data) rather than the
 * spreadsheet itself, so production can re-run the update without the .xlsx.
 * Product rows are matched by exact product name because IDs differ per
 * environment; duplicate names (same product seeded twice) are all updated.
 *
 * Besides the base price, every per-state price row is refreshed so the
 * storefront price (mp_price() -> MarketplacePricingService::priceFor()) moves
 * with the update.
 */
class FumiPriceUpdater
{
    /** The existing production vendor. Matched by slug; email may be null. */
    public const VENDOR_SLUG = 'fumi-store';

    /** Member price is kept 10% below the retail price. */
    public const MEMBER_DISCOUNT = 0.10;

    public function run(string $snapshotPath, bool $apply = false): array
    {
        $report = [
            'vendor' => null,
            'snapshot_path' => $snapshotPath,
            'apply' => $apply,
            'snapshot_entries' => 0,
            'unique_entries' => 0,
            'products_matched' => 0,
            'products_updated' => 0,
            'products_unchanged' => 0,
            'state_prices_written' => 0,
            'entries_without_product' => 0,
            'unmatched_products' => 0,
            'proposed' => [],
            'updated' => [],
            'failed' => [],
            'unmatched' => [],
            'missing_products' => [],
            'errors' => [],
        ];

        if (! is_file($snapshotPath)) {
            $report['errors'][] = 'Snapshot not found: '.$snapshotPath;

            return $report;
        }

        $payload = json_decode((string) file_get_contents($snapshotPath), true);
        if (! is_array($payload) || ! isset($payload['entries']) || ! is_array($payload['entries'])) {
            $report['errors'][] = 'Snapshot is not valid JSON or has no entries: '.$snapshotPath;

            return $report;
        }

        $vendor = Vendor::where('slug', self::VENDOR_SLUG)->first();
        if (! $vendor) {
            $report['errors'][] = 'Vendor not found for slug: '.self::VENDOR_SLUG;

            return $report;
        }

        $report['vendor'] = [
            'id' => $vendor->id,
            'name' => $vendor->business_name ?: $vendor->name,
            'slug' => $vendor->slug,
            'email' => $vendor->email,
        ];

        $entries = $payload['entries'];
        $report['snapshot_entries'] = count($entries);

        // Collapse duplicate names into one price (two seeded products can share
        // the same display name). Conflicting prices for a name are an error.
        $priceByName = [];
        foreach ($entries as $entry) {
            $name = $this->normalizeName((string) ($entry['product_name'] ?? ''));
            $price = $entry['price'] ?? null;

            if ($name === '' || ! is_numeric($price) || (float) $price <= 0) {
                $report['errors'][] = 'Skipped snapshot entry: '.json_encode($entry, JSON_UNESCAPED_UNICODE);

                continue;
            }

            $price = round((float) $price, 2);

            if (isset($priceByName[$name]) && abs($priceByName[$name]['price'] - $price) >= 0.01) {
                $report['errors'][] = "Conflicting prices for '{$name}': {$priceByName[$name]['price']} vs {$price}";

                continue;
            }

            $priceByName[$name] = ['price' => $price, 'excel_sku' => $entry['excel_sku'] ?? null];
        }
        $report['unique_entries'] = count($priceByName);

        $states = NigerianState::active()->ordered()->get(['id', 'name', 'region']);
        if ($states->isEmpty()) {
            $report['errors'][] = 'No active Nigerian states found; cannot refresh per-state prices.';

            return $report;
        }

        $factors = $states->mapWithKeys(fn ($state) => [
            $state->id => MarketplacePricingService::REGION_FACTORS[strtolower((string) $state->region)] ?? 1.0,
        ]);

        $products = Product::where('vendor_id', $vendor->id)
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'price', 'member_price']);

        $matchedNames = [];

        foreach ($products as $product) {
            $name = $this->normalizeName((string) $product->name);

            if (! isset($priceByName[$name])) {
                $report['unmatched_products']++;
                $report['unmatched'][] = [
                    'id' => $product->id,
                    'name' => $product->name,
                    'current_price' => $this->formatPrice($product->price),
                ];

                continue;
            }

            $matchedNames[$name] = true;
            $report['products_matched']++;

            $oldPrice = round((float) $product->price, 2);
            $newPrice = $priceByName[$name]['price'];
            $oldMember = $product->member_price !== null ? round((float) $product->member_price, 2) : null;
            $newMember = round($newPrice * (1 - self::MEMBER_DISCOUNT), 2);

            $change = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'excel_sku' => $priceByName[$name]['excel_sku'],
                'old_price' => $this->formatPrice($oldPrice),
                'new_price' => $this->formatPrice($newPrice),
                'old_member_price' => $oldMember === null ? null : $this->formatPrice($oldMember),
                'new_member_price' => $this->formatPrice($newMember),
            ];
            $report['proposed'][] = $change;

            if (! $apply) {
                continue;
            }

            try {
                $stateRows = $this->applyProductUpdate($product->id, $vendor->id, $newPrice, $newMember, $states, $factors, $priceByName[$name]['excel_sku']);

                if (abs($newPrice - $oldPrice) >= 0.01) {
                    $report['products_updated']++;
                    $report['updated'][] = $change;
                } else {
                    $report['products_unchanged']++;
                }

                $report['state_prices_written'] += $stateRows;
            } catch (Throwable $exception) {
                $report['failed'][] = $change + ['error' => $exception->getMessage()];
            }
        }

        foreach (array_keys($priceByName) as $name) {
            if (! isset($matchedNames[$name])) {
                $report['entries_without_product']++;
                $report['missing_products'][] = [
                    'product_name' => $name,
                    'excel_sku' => $priceByName[$name]['excel_sku'],
                    'new_price' => $this->formatPrice($priceByName[$name]['price']),
                ];
            }
        }

        return $report;
    }

    protected function applyProductUpdate(
        int $productId,
        int $vendorId,
        float $newPrice,
        float $newMember,
        $states,
        $factors,
        ?string $excelSku
    ): int {
        return DB::transaction(function () use ($productId, $vendorId, $newPrice, $newMember, $states, $factors, $excelSku) {
            $product = Product::where('id', $productId)
                ->where('vendor_id', $vendorId)
                ->lockForUpdate()
                ->firstOrFail();

            $oldPrice = round((float) $product->price, 2);

            $product->price = $newPrice;
            $product->member_price = $newMember;
            $product->save();

            $now = now();
            $rows = [];
            foreach ($states as $state) {
                $rows[] = [
                    'product_id' => $product->id,
                    'state_id' => $state->id,
                    'price' => round($newPrice * (float) ($factors[$state->id] ?? 1.0), 2),
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows) {
                ProductStatePrice::query()->upsert($rows, ['product_id', 'state_id'], ['price', 'is_active', 'updated_at']);
            }

            if (abs($newPrice - $oldPrice) >= 0.01) {
                ProductPriceHistory::create([
                    'product_id' => $product->id,
                    'vendor_id' => $product->vendor_id,
                    'admin_user_id' => null,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'source' => ProductPriceHistory::SOURCE_BULK_IMPORT,
                    'old_price' => $oldPrice,
                    'new_price' => $newPrice,
                    'difference' => round($newPrice - $oldPrice, 2),
                    'percent_change' => $oldPrice > 0 ? round((($newPrice - $oldPrice) / $oldPrice) * 100, 2) : null,
                    'status' => ProductPriceHistory::STATUS_APPLIED,
                    'note' => trim('Fumi Store Dec-2026 retail price list'.($excelSku ? " (SKU: {$excelSku})" : '')),
                ]);
            }

            return count($rows);
        });
    }

    protected function normalizeName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    protected function formatPrice($value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
