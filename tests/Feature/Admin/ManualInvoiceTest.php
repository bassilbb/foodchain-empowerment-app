<?php

namespace Tests\Feature\Admin;

use App\Mail\ManualInvoiceMail;
use App\Models\AdminUser;
use App\Models\BankAccount;
use App\Models\ManualInvoice;
use App\Models\ManualInvoicePayment;
use App\Models\Marketplace\Category;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\Product;
use App\Models\Marketplace\Vendor;
use App\Models\User;
use Database\Seeders\AdminPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Manual invoices are an offline sales channel. These tests pin the money
 * arithmetic, permission boundaries and separation from marketplace orders.
 */
class ManualInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $superAdmin;

    private AdminUser $salesOfficer;

    private AdminUser $viewer;

    private Product $product;

    private Product $secondProduct;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(AdminPermissionSeeder::class);

        $this->superAdmin = $this->makeAdmin('super_admin', 'boss@example.com');
        $this->salesOfficer = $this->makeAdmin('sales_officer', 'sales@example.com');
        $this->viewer = $this->makeAdmin('customer_support', 'support@example.com');

        [$this->product, $this->secondProduct] = $this->makeProducts();
        $this->customer = User::factory()->create([
            'first_name' => 'Adaeze',
            'last_name' => 'Okafor',
            'phone' => '08030000001',
            'email' => 'adaeze@example.com',
            'address' => '12 Market Road',
            'city' => 'Lagos',
            'state' => 'Lagos',
        ]);
    }

    // ------------------------------------------------------------------
    // Access & listing
    // ------------------------------------------------------------------

    public function test_super_admin_and_permitted_officer_can_open_the_dashboard(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.manual-invoices.index'))
            ->assertOk()
            ->assertSee('Manual Invoices');

        $this->actingAs($this->salesOfficer, 'admin')
            ->get(route('admin.manual-invoices.index'))
            ->assertOk();
    }

    public function test_staff_without_the_view_permission_is_denied(): void
    {
        $this->actingAs($this->viewer, 'admin')
            ->get(route('admin.manual-invoices.index'))
            ->assertForbidden();
    }

    public function test_dashboard_stats_and_filters_are_accurate(): void
    {
        $overdue = $this->createInvoice($this->superAdmin, [
            'invoice_date' => now()->subDays(10)->toDateString(),
            'due_date' => now()->subDays(3)->toDateString(),
        ]);
        $paid = $this->createInvoice($this->superAdmin);
        $this->recordPayment($this->superAdmin, $paid, $paid->grand_total);

        $response = $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.manual-invoices.index', ['status' => 'overdue']))
            ->assertOk();

        $stats = $response->viewData('stats');
        $this->assertSame(2, $stats['total']);
        $this->assertSame(1, $stats['overdue']);
        $this->assertSame(1, $stats['paid']);

        $filtered = $response->viewData('invoices');
        $this->assertCount(1, $filtered);
        $this->assertSame($overdue->id, $filtered->first()->id);
    }

    // ------------------------------------------------------------------
    // Creation & arithmetic
    // ------------------------------------------------------------------

    public function test_invoice_numbers_are_sequential_and_formatted(): void
    {
        $first = $this->createInvoice($this->superAdmin);
        $second = $this->createInvoice($this->superAdmin);

        $year = now()->year;
        $this->assertSame(sprintf('FCM-INV-%d-000001', $year), $first->invoice_number);
        $this->assertSame(sprintf('FCM-INV-%d-000002', $year), $second->invoice_number);
    }

    public function test_server_embeds_the_charge_in_each_catalogue_line(): void
    {
        $invoice = $this->createInvoice($this->superAdmin, [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 2],
            ],
            'delivery_fee' => 250,
            'discount_type' => 'fixed',
            'discount_value' => 100,
            // A malicious client total must be ignored.
            'grand_total' => 1,
        ]);

        // Original price 1,000 attracts the 5% mid-band charge (50 per unit).
        // It is embedded in the 1,050 unit price, never added as a separate row.
        $item = $invoice->items->first();
        $this->assertSame('1050.00', (string) $item->unit_price);
        $this->assertSame('2100.00', (string) $invoice->subtotal);
        $this->assertSame('100.00', data_get($item->meta, 'service_charge.line_charge'));
        $this->assertSame('100.00', data_get($invoice->meta, 'service_charge.total_amount'));
        $this->assertSame('0.00', (string) $invoice->service_charge_amount);
        $this->assertSame('250.00', (string) $invoice->delivery_fee);
        $this->assertSame('100.00', (string) $invoice->discount_amount);
        $this->assertSame('2250.00', (string) $invoice->grand_total);
        $this->assertSame('2250.00', (string) $invoice->outstanding_balance);
    }

    public function test_embedded_charge_is_never_shown_on_the_invoice_documents(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);

        $pdfHtml = view(
            'admin.manual-invoices.pdf',
            app(\App\Services\ManualInvoicePdfService::class)->viewData($invoice, collect()),
        )->render();

        $signed = URL::temporarySignedRoute(
            'manual-invoices.public.show',
            now()->addDay(),
            ['token' => $invoice->public_token],
        );
        $publicHtml = $this->get($signed)->assertOk()->getContent();
        $adminHtml = $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.manual-invoices.show', $invoice))
            ->assertOk()
            ->getContent();

        foreach ([$pdfHtml, $publicHtml, $adminHtml] as $html) {
            $this->assertStringNotContainsString('<td>Service Charge', $html);
            $this->assertStringNotContainsString('<td>Service charge', $html);
            $this->assertStringNotContainsString('service_charge_amount', $html);
        }

        $this->assertStringContainsString('₦1,050.00', $pdfHtml);
        $this->assertStringContainsString('₦1,050.00', $publicHtml);
    }

    public function test_percentage_invoice_discount_only_applies_to_the_subtotal(): void
    {
        $invoice = $this->createInvoice($this->superAdmin, [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'delivery_fee' => 300,
            'discount_type' => 'percentage',
            'discount_value' => 10,
        ]);

        // 10% of the 1,050 subtotal (which already contains the embedded charge).
        $this->assertSame('105.00', (string) $invoice->discount_amount);
        $this->assertSame('1245.00', (string) $invoice->grand_total);
    }

    public function test_line_discount_reduces_the_line_and_subtotal(): void
    {
        $invoice = $this->createInvoice($this->superAdmin, [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 3, 'discount_amount' => 250],
            ],
            'delivery_fee' => 0,
            'discount_type' => 'fixed',
            'discount_value' => 0,
        ]);

        $item = $invoice->items->first();
        $this->assertSame('250.00', (string) $item->discount_amount);
        $this->assertSame('2900.00', (string) $item->line_total);
        $this->assertSame('2900.00', (string) $invoice->subtotal);
    }

    public function test_invoice_requires_at_least_one_product(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.store'), $this->payload(['items' => []]))
            ->assertSessionHasErrors('items');

        $this->assertSame(0, ManualInvoice::count());
    }

    public function test_manually_typed_products_can_be_invoiced_without_a_catalogue_id(): void
    {
        // The form posts an empty hidden product_id (or the browser's "null"
        // text) for lines that were typed in by hand.
        foreach (['', 'null', null, 0] as $productId) {
            $this->actingAs($this->superAdmin, 'admin')
                ->post(route('admin.manual-invoices.store'), $this->payload([
                    'items' => [[
                        'product_id' => $productId,
                        'product_name' => 'Custom Bag of Rice',
                        'product_sku' => 'CUSTOM-1',
                        'unit' => 'bag',
                        'quantity' => 2,
                        'unit_price' => 750,
                    ]],
                ]))
                ->assertSessionHasNoErrors();
        }

        $invoice = ManualInvoice::orderByDesc('id')->firstOrFail();
        $item = $invoice->items->first();

        $this->assertNull($item->product_id);
        $this->assertSame('Custom Bag of Rice', $item->product_name);
        $this->assertSame('CUSTOM-1', $item->product_sku);
        // 750 is the pre-charge price; the 5% charge is embedded in the unit
        // price rather than added to the document total.
        $this->assertSame('787.50', (string) $item->unit_price);
        $this->assertSame('1575.00', (string) $invoice->subtotal);
        $this->assertSame('1575.00', (string) $invoice->grand_total);
    }

    public function test_manual_lines_embed_the_charge_without_exposing_it(): void
    {
        // A sales officer may type a price, but the server still embeds the
        // product-based charge. No explicit charge field is accepted.
        $this->actingAs($this->salesOfficer, 'admin')
            ->post(route('admin.manual-invoices.store'), $this->payload([
                'items' => [[
                    'product_id' => '',
                    'product_name' => 'Hand-typed beans',
                    'quantity' => 2,
                    'base_price' => 800,
                ]],
            ]))
            ->assertSessionHasNoErrors();

        $invoice = ManualInvoice::orderByDesc('id')->firstOrFail();
        $item = $invoice->items->first();

        $this->assertSame('840.00', (string) $item->unit_price);
        $this->assertSame('1680.00', (string) $invoice->subtotal);
        $this->assertSame('80.00', data_get($item->meta, 'service_charge.line_charge'));
        $this->assertSame('80.00', data_get($invoice->meta, 'service_charge.total_amount'));
        $this->assertSame('0.00', (string) $invoice->service_charge_amount);
    }

    public function test_manual_product_line_still_requires_a_name(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.store'), $this->payload([
                'items' => [[
                    'product_id' => '',
                    'quantity' => 1,
                    'unit_price' => 500,
                ]],
            ]))
            ->assertSessionHasErrors('items.0.product_name');

        $this->assertSame(0, ManualInvoice::count());
    }

    public function test_quantities_and_discounts_are_validated(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.store'), $this->payload([
                'items' => [['product_id' => $this->product->id, 'quantity' => 0]],
            ]))
            ->assertSessionHasErrors('items.0.quantity');

        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.store'), $this->payload([
                'items' => [[
                    'product_id' => $this->product->id,
                    'quantity' => 1,
                    'discount_amount' => 99999,
                ]],
            ]))
            ->assertSessionHasErrors('items.0.discount_amount');
    }

    public function test_full_discount_can_produce_a_zero_total_invoice(): void
    {
        $invoice = $this->createInvoice($this->superAdmin, [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'delivery_fee' => 0,
            'discount_type' => 'percentage',
            'discount_value' => 100,
        ]);

        $this->assertSame('0.00', (string) $invoice->grand_total);
        $this->assertSame('unpaid', $invoice->payment_status);
    }

    // ------------------------------------------------------------------
    // Price manipulation protection
    // ------------------------------------------------------------------

    public function test_sales_officer_cannot_override_catalogue_prices_or_add_discounts(): void
    {
        $this->actingAs($this->salesOfficer, 'admin')
            ->post(route('admin.manual-invoices.store'), $this->payload([
                'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 10]],
            ]))
            ->assertSessionHasErrors('items.0.unit_price');

        $this->actingAs($this->salesOfficer, 'admin')
            ->post(route('admin.manual-invoices.store'), $this->payload([
                'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'discount_amount' => 50]],
            ]))
            ->assertSessionHasErrors('items.0.discount_amount');

        $this->assertSame(0, ManualInvoice::count());
    }

    public function test_editor_with_permission_can_override_price(): void
    {
        $editor = $this->makeAdmin('sales_officer', 'editor@example.com');
        DB::table('admin_role_permissions')->insert([
            'role' => 'sales_officer',
            'permission_id' => DB::table('admin_permissions')->where('slug', 'manual_invoice_edit')->value('id'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invoice = $this->createInvoice($editor, [
            'items' => [[
                'product_id' => $this->product->id,
                'quantity' => 2,
                'unit_price' => 900,
            ]],
        ]);

        $this->assertSame('900.00', (string) $invoice->items->first()->unit_price);
        $this->assertSame('1800.00', (string) $invoice->subtotal);
    }

    // ------------------------------------------------------------------
    // Payments
    // ------------------------------------------------------------------

    public function test_multiple_payments_track_status_and_never_exceed_the_balance(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);

        $this->recordPayment($this->superAdmin, $invoice, 400);
        $invoice->refresh();
        $this->assertSame('partial', $invoice->payment_status);
        $this->assertSame('650.00', (string) $invoice->outstanding_balance);

        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.payments.store', $invoice), [
                'amount' => 9999,
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
            ])
            ->assertSessionHas('error');

        $invoice->refresh();
        $this->assertSame('650.00', (string) $invoice->outstanding_balance);

        $this->recordPayment($this->superAdmin, $invoice, 650);
        $invoice->refresh();
        $this->assertSame('paid', $invoice->payment_status);
        $this->assertSame('0.00', (string) $invoice->outstanding_balance);
        $this->assertSame(2, $invoice->payments()->count());
    }

    public function test_reversing_a_payment_restores_the_outstanding_balance(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);
        $payment = $this->recordPayment($this->superAdmin, $invoice, 250);

        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.payments.reverse', $payment), [
                'reversal_reason' => 'Bank reversal',
            ])
            ->assertRedirect(route('admin.manual-invoices.show', $invoice));

        $invoice->refresh();
        $payment->refresh();
        $this->assertSame('reversed', $payment->status);
        $this->assertSame('0.00', (string) $invoice->amount_paid);
        $this->assertSame('1050.00', (string) $invoice->outstanding_balance);
        $this->assertSame('unpaid', $invoice->payment_status);
    }

    public function test_payment_requires_permission(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);

        $this->actingAs($this->viewer, 'admin')
            ->post(route('admin.manual-invoices.payments.store', $invoice), [
                'amount' => 100,
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_payment_date_cannot_be_in_the_future(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);

        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.payments.store', $invoice), [
                'amount' => 100,
                'payment_method' => 'cash',
                'payment_date' => now()->addDay()->toDateString(),
            ])
            ->assertSessionHasErrors('payment_date');
    }

    // ------------------------------------------------------------------
    // Cancellation, deletion, duplication
    // ------------------------------------------------------------------

    public function test_cancellation_requires_a_reason_and_retains_the_record(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);

        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.cancel', $invoice), ['cancellation_reason' => ''])
            ->assertSessionHasErrors('cancellation_reason');

        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.cancel', $invoice), ['cancellation_reason' => 'Customer withdrew'])
            ->assertRedirect(route('admin.manual-invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame('cancelled', $invoice->status);
        $this->assertSame('cancelled', $invoice->payment_status);
        $this->assertSame('Customer withdrew', $invoice->cancellation_reason);
        $this->assertNotNull($invoice->cancelled_at);
        $this->assertDatabaseHas('manual_invoices', ['id' => $invoice->id]);
        $this->assertDatabaseHas('manual_invoice_activity_logs', [
            'manual_invoice_id' => $invoice->id,
            'action' => 'cancelled',
        ]);
    }

    public function test_cancellation_is_blocked_while_payments_exist(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);
        $this->recordPayment($this->superAdmin, $invoice, 100);

        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.cancel', $invoice), ['cancellation_reason' => 'Test'])
            ->assertSessionHas('error');

        $this->assertSame('issued', $invoice->fresh()->status);
    }

    public function test_payments_are_blocked_on_cancelled_invoices(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.cancel', $invoice), ['cancellation_reason' => 'Duplicate']);

        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.payments.store', $invoice), [
                'amount' => 100,
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, ManualInvoicePayment::count());
    }

    public function test_duplicate_issues_a_new_number_without_payment_history(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);
        $this->recordPayment($this->superAdmin, $invoice, 300);

        $response = $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.duplicate', $invoice));

        $copy = ManualInvoice::orderByDesc('id')->first();
        $response->assertRedirect(route('admin.manual-invoices.show', $copy));

        $this->assertNotSame($invoice->invoice_number, $copy->invoice_number);
        $this->assertSame('0.00', (string) $copy->amount_paid);
        $this->assertSame(0, $copy->payments()->count());
        $this->assertCount($invoice->items()->count(), $copy->items);
    }

    public function test_delete_is_soft_and_only_allowed_before_payment(): void
    {
        $clean = $this->createInvoice($this->superAdmin);

        $this->actingAs($this->superAdmin, 'admin')
            ->delete(route('admin.manual-invoices.destroy', $clean))
            ->assertRedirect(route('admin.manual-invoices.index'));

        $this->assertSoftDeleted('manual_invoices', ['id' => $clean->id]);

        $paid = $this->createInvoice($this->superAdmin);
        $this->recordPayment($this->superAdmin, $paid, 100);

        $this->actingAs($this->superAdmin, 'admin')
            ->delete(route('admin.manual-invoices.destroy', $paid))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('manual_invoices', ['id' => $paid->id, 'deleted_at' => null]);
    }

    public function test_cancelled_invoices_cannot_be_deleted(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.cancel', $invoice), ['cancellation_reason' => 'Cancelled']);

        $this->actingAs($this->superAdmin, 'admin')
            ->delete(route('admin.manual-invoices.destroy', $invoice))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('manual_invoices', ['id' => $invoice->id, 'deleted_at' => null]);
    }

    public function test_sales_officer_cannot_cancel_or_delete(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);

        $this->actingAs($this->salesOfficer, 'admin')
            ->post(route('admin.manual-invoices.cancel', $invoice), ['cancellation_reason' => 'Nope'])
            ->assertForbidden();

        $this->actingAs($this->salesOfficer, 'admin')
            ->delete(route('admin.manual-invoices.destroy', $invoice))
            ->assertForbidden();
    }

    // ------------------------------------------------------------------
    // Editing rules
    // ------------------------------------------------------------------

    public function test_contact_details_can_still_be_edited_after_a_payment_but_financials_cannot(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);
        $this->recordPayment($this->superAdmin, $invoice, 100);

        // Changing quantity is a financial change and must be rejected.
        $this->actingAs($this->superAdmin, 'admin')
            ->put(route('admin.manual-invoices.update', $invoice), $this->payload([
                'items' => [['product_id' => $this->product->id, 'quantity' => 5, 'unit_price' => 1050]],
            ]))
            ->assertSessionHasErrors('items');

        // Contact-only change is allowed while the money stays identical.
        $payload = $this->payload([
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 1050]],
            'customer_name' => 'Adaeze O. Okafor',
            'delivery_address' => '99 New Road',
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        $this->actingAs($this->superAdmin, 'admin')
            ->put(route('admin.manual-invoices.update', $invoice), $payload)
            ->assertRedirect(route('admin.manual-invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame('Adaeze O. Okafor', $invoice->customer_name);
        $this->assertSame('99 New Road', $invoice->delivery_address);
        $this->assertSame('1050.00', (string) $invoice->grand_total);
    }

    public function test_fully_paid_invoices_are_read_only(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);
        $this->recordPayment($this->superAdmin, $invoice, 1050);

        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.manual-invoices.edit', $invoice))
            ->assertRedirect(route('admin.manual-invoices.show', $invoice))
            ->assertSessionHas('error');
    }

    // ------------------------------------------------------------------
    // Status derivation
    // ------------------------------------------------------------------

    public function test_overdue_is_derived_from_the_due_date(): void
    {
        $invoice = $this->createInvoice($this->superAdmin, [
            'invoice_date' => now()->subDays(10)->toDateString(),
            'due_date' => now()->subDay()->toDateString(),
        ]);

        $this->assertTrue($invoice->isOverdue());
        $this->assertSame('overdue', $invoice->effective_status);

        $invoice->update(['due_date' => now()->addDays(3)->toDateString()]);
        $this->assertFalse($invoice->fresh()->isOverdue());
    }

    // ------------------------------------------------------------------
    // Customer-facing document, PDF, email, WhatsApp
    // ------------------------------------------------------------------

    public function test_signed_public_link_shows_the_invoice_and_rejects_tampering(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);

        $signed = URL::temporarySignedRoute(
            'manual-invoices.public.show',
            now()->addDays(1),
            ['token' => $invoice->public_token],
        );

        $this->get($signed)
            ->assertOk()
            ->assertSee($invoice->invoice_number)
            ->assertSee($invoice->customer_name);

        $this->get(route('manual-invoices.public.show', ['token' => $invoice->public_token]))
            ->assertForbidden();

        $expired = URL::temporarySignedRoute(
            'manual-invoices.public.show',
            now()->subDay(),
            ['token' => $invoice->public_token],
        );

        $this->get($expired)->assertForbidden();
    }

    public function test_pdf_download_returns_a_pdf(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);

        $response = $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.manual-invoices.pdf', $invoice));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));
    }

    public function test_invoice_documents_carry_the_authorised_signature_and_date(): void
    {
        $invoice = $this->createInvoice($this->superAdmin, [
            'invoice_date' => '2026-01-15',
        ]);

        $this->assertNotNull(\App\Support\InvoiceSignature::dataUri());

        $url = URL::temporarySignedRoute(
            'manual-invoices.public.show',
            now()->addDay(),
            ['token' => $invoice->public_token],
        );

        $publicHtml = $this->get($url)
            ->assertOk()
            ->assertSee('Authorised signature')
            ->assertSee('15 Jan 2026')
            ->assertSee('data:image/png;base64,', false)
            ->getContent();
        $this->assertLessThan(
            strpos($publicHtml, '>Authorised signature</div>'),
            strpos($publicHtml, 'class="sign-rule"'),
            'public signature rule must print before its label',
        );

        $adminHtml = $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.manual-invoices.show', $invoice))
            ->assertOk()
            ->assertSee('data:image/png;base64,', false)
            ->assertSee('15 Jan 2026')
            ->getContent();
        $this->assertLessThan(
            strpos($adminHtml, '>Authorised signature</div>'),
            strpos($adminHtml, 'class="mi-sign-rule"'),
            'admin signature rule must print before its label',
        );
    }

    public function test_invoice_documents_show_the_company_logo_and_contact_details(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);

        $company = \App\Support\InvoiceBranding::companyDetails();
        $this->assertSame('+234 816 801 8123', $company['phone']);
        $this->assertSame('foodempower@gmail.com', $company['email']);
        $this->assertNotNull(\App\Support\InvoiceBranding::logoDataUri());

        $pdfHtml = view(
            'admin.manual-invoices.pdf',
            app(\App\Services\ManualInvoicePdfService::class)->viewData($invoice, collect()),
        )->render();
        $this->assertStringContainsString('Phone: +234 816 801 8123', $pdfHtml);
        $this->assertStringContainsString('Email: foodempower@gmail.com', $pdfHtml);
        $this->assertStringContainsString('data:image/png;base64,', $pdfHtml);
        $this->assertStringContainsString('signature-rule', $pdfHtml);
        $this->assertSame(2, substr_count($pdfHtml, 'class="signature-cell signature-rule-line"'));
        $this->assertLessThan(
            strpos($pdfHtml, '<td class="signature-cell">Authorised signature</td>'),
            strpos($pdfHtml, '<tr class="signature-rule">'),
            'signature rules must print before their labels',
        );

        $signed = URL::temporarySignedRoute(
            'manual-invoices.public.show',
            now()->addDay(),
            ['token' => $invoice->public_token],
        );

        $this->get($signed)
            ->assertOk()
            ->assertSee('Phone: +234 816 801 8123')
            ->assertSee('Email: foodempower@gmail.com')
            ->assertSee('FCCEILOGOr.png');

        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.manual-invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Phone: +234 816 801 8123')
            ->assertSee('Email: foodempower@gmail.com')
            ->assertSee('FCCEILOGOr.png');
    }

    public function test_invoice_branding_falls_back_when_company_contact_settings_are_empty(): void
    {
        \App\Models\Setting::updateOrCreate(
            ['key' => 'company_phone'],
            ['value' => null, 'type' => 'string', 'group' => 'general'],
        );
        \App\Models\Setting::updateOrCreate(
            ['key' => 'company_email'],
            ['value' => null, 'type' => 'string', 'group' => 'general'],
        );
        \App\Models\Setting::updateOrCreate(
            ['key' => 'contact_phone'],
            ['value' => '+234 800 000 0001', 'type' => 'string', 'group' => 'general'],
        );
        \App\Models\Setting::updateOrCreate(
            ['key' => 'contact_email'],
            ['value' => 'hello@example.com', 'type' => 'string', 'group' => 'general'],
        );
        \App\Models\Setting::flushMemo();

        $company = \App\Support\InvoiceBranding::companyDetails();

        $this->assertSame('+234 800 000 0001', $company['phone']);
        $this->assertSame('hello@example.com', $company['email']);
    }

    public function test_email_send_attaches_the_pdf_and_marks_the_invoice_sent(): void
    {
        Mail::fake();
        $invoice = $this->createInvoice($this->superAdmin);

        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.send', $invoice), [
                'channel' => 'email',
                'recipient' => 'customer@example.com',
            ])
            ->assertSessionHas('success');

        Mail::assertSent(ManualInvoiceMail::class, function (ManualInvoiceMail $mail) {
            return $mail->hasTo('customer@example.com')
                && count($mail->attachments()) === 1;
        });

        $invoice->refresh();
        $this->assertNotNull($invoice->sent_at);
        $this->assertSame('email', $invoice->last_sent_channel);
        $this->assertSame('customer@example.com', $invoice->last_sent_to);
    }

    public function test_whatsapp_send_redirects_to_wa_me_with_the_signed_link(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);

        $response = $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.send', $invoice), ['channel' => 'whatsapp']);

        $target = $response->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/'.$this->customer->phone.'?text=', $target);

        $invoice->refresh();
        $this->assertSame('whatsapp', $invoice->last_sent_channel);
        $this->assertNotNull($invoice->sent_at);
    }

    public function test_link_channel_returns_a_secure_expiring_url(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);

        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.manual-invoices.send', $invoice), ['channel' => 'link'])
            ->assertSessionHas('invoice_link');

        $link = session('invoice_link');
        $this->assertStringContainsString('/invoices/'.$invoice->public_token, $link);
        $this->assertStringContainsString('signature=', $link);
    }

    public function test_public_token_is_random_and_not_derived_from_the_id(): void
    {
        $first = $this->createInvoice($this->superAdmin);
        $second = $this->createInvoice($this->superAdmin);

        $this->assertSame(48, strlen($first->public_token));
        $this->assertNotSame($first->public_token, $second->public_token);
        // Not a deterministic transform of the sequential id, so guessing one
        // token does not reveal or predict another.
        $this->assertNotSame((string) $first->id, $first->public_token);
        $this->assertNotSame(md5((string) $first->id), $first->public_token);
        $this->assertNotSame(md5((string) $second->id), $second->public_token);
    }

    // ------------------------------------------------------------------
    // Reports & separation
    // ------------------------------------------------------------------

    public function test_reports_separate_invoiced_collected_and_outstanding_without_double_counting(): void
    {
        $first = $this->createInvoice($this->superAdmin);
        $second = $this->createInvoice($this->superAdmin);
        $this->recordPayment($this->superAdmin, $first, 400);

        $response = $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.manual-invoice-reports.index', [
                'date_from' => now()->startOfMonth()->toDateString(),
                'date_to' => now()->toDateString(),
            ]))
            ->assertOk();

        $stats = $response->viewData('stats');
        $this->assertSame(2, $stats['count']);
        $this->assertSame(2100.0, $stats['invoiced']);
        $this->assertSame(400.0, $stats['collected']);
        $this->assertSame(1700.0, $stats['outstanding']);

        $groups = $response->viewData('groups');
        $this->assertNotEmpty($groups);
        $this->assertSame(400.0, (float) $groups[0]['collected']);
    }

    public function test_reports_can_be_exported_as_csv(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);

        $response = $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.manual-invoice-reports.export', [
                'format' => 'csv',
                'date_from' => now()->startOfMonth()->toDateString(),
                'date_to' => now()->toDateString(),
            ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString($invoice->invoice_number, $response->streamedContent());
    }

    public function test_manual_invoices_do_not_create_marketplace_orders_or_touch_stock(): void
    {
        $stockBefore = $this->product->stock_quantity;

        $this->createInvoice($this->superAdmin, [
            'items' => [['product_id' => $this->product->id, 'quantity' => 4]],
        ]);

        $this->assertSame(0, Order::count());
        $this->assertSame($stockBefore, $this->product->fresh()->stock_quantity);
        $this->assertDatabaseHas('manual_invoices', ['source' => ManualInvoice::SOURCE]);
    }

    public function test_every_action_writes_an_activity_log_and_admin_audit_entry(): void
    {
        $invoice = $this->createInvoice($this->superAdmin);
        $this->recordPayment($this->superAdmin, $invoice, 100);

        $this->assertDatabaseHas('manual_invoice_activity_logs', [
            'manual_invoice_id' => $invoice->id,
            'action' => 'created',
        ]);
        $this->assertDatabaseHas('manual_invoice_activity_logs', [
            'manual_invoice_id' => $invoice->id,
            'action' => 'payment_recorded',
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'subject_type' => ManualInvoice::class,
            'subject_id' => $invoice->id,
            'action' => 'manual_invoice.created',
        ]);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function makeAdmin(string $role, string $email): AdminUser
    {
        return AdminUser::create([
            'name' => ucfirst(str_replace('_', ' ', $role)),
            'email' => $email,
            'password' => bcrypt('password'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    /**
     * @return array{0: Product, 1: Product}
     */
    private function makeProducts(): array
    {
        $vendor = Vendor::create([
            'name' => 'Opeyemi Foods',
            'slug' => 'opeyemi-foods',
            'business_name' => 'Opeyemi Foods Ltd',
            'status' => 'approved',
        ]);

        $category = Category::create([
            'name' => 'Cooking Oil',
            'slug' => 'cooking-oil',
        ]);

        $first = Product::create([
            'vendor_id' => $vendor->id,
            'category_id' => $category->id,
            'name' => 'Golden Terra Soya Oil 5L',
            'slug' => 'golden-terra-soya-oil-5l',
            'sku' => 'OPEY-0001',
            'unit' => '5L',
            'price' => 1000,
            'stock_quantity' => 40,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);

        $second = Product::create([
            'vendor_id' => $vendor->id,
            'category_id' => $category->id,
            'name' => 'Kings Vegetable Oil 3L',
            'slug' => 'kings-vegetable-oil-3l',
            'sku' => 'OPEY-0002',
            'unit' => '3L',
            'price' => 750,
            'stock_quantity' => 30,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);

        return [$first, $second];
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->first_name.' '.$this->customer->last_name,
            'customer_phone' => $this->customer->phone,
            'customer_email' => $this->customer->email,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
            ],
            'delivery_fee' => 0,
            'discount_type' => 'fixed',
            'discount_value' => 0,
        ], $overrides);
    }

    private function createInvoice(AdminUser $actor, array $overrides = []): ManualInvoice
    {
        $this->actingAs($actor, 'admin')
            ->post(route('admin.manual-invoices.store'), $this->payload($overrides))
            ->assertSessionHasNoErrors();

        return ManualInvoice::orderByDesc('id')->firstOrFail();
    }

    private function recordPayment(AdminUser $actor, ManualInvoice $invoice, float $amount): ManualInvoicePayment
    {
        $this->actingAs($actor, 'admin')
            ->post(route('admin.manual-invoices.payments.store', $invoice), [
                'amount' => $amount,
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        return $invoice->payments()->firstOrFail();
    }
}
